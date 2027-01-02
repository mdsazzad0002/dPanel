<?php

namespace App\Services\Themes;

use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Inspects and safely extracts an uploaded `.zip` theme package into a staging
 * directory. Never uses ZipArchive::extractTo(): every entry is validated for
 * traversal, symlinks, forbidden extensions, zip-bomb ratios and dangerous file
 * contents, then streamed out with a hard byte cap.
 */
class ThemePackageInspector
{
    private const ALLOWED_EXTENSIONS = [
        'json', 'css', 'js', 'mjs', 'map',
        'png', 'jpg', 'jpeg', 'webp', 'gif', 'avif', 'svg', 'ico',
        'woff', 'woff2', 'ttf', 'otf',
        'txt', 'md',
    ];

    private const ALLOWED_EXTENSIONLESS = [
        'license',
        'readme',
        'notice',
        'changelog',
    ];

    /** Blocked if present in ANY dot-separated segment (catches shell.php.png). */
    private const BLOCKED_SEGMENTS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'phps', 'inc',
        'sh', 'bash', 'zsh', 'ksh', 'csh', 'fish',
        'bat', 'cmd', 'ps1', 'vbs',
        'exe', 'dll', 'so', 'dylib', 'bin', 'msi', 'com',
        'py', 'pyc', 'pl', 'rb', 'cgi', 'fcgi',
        'asp', 'aspx', 'jsp', 'jspx', 'cfm',
        'htaccess', 'htpasswd',
    ];

    private const TEXT_EXTENSIONS = ['json', 'css', 'js', 'mjs', 'map', 'svg', 'txt', 'md', ''];

    /**
     * Validate and extract a theme `.zip` into `$stagingDir`.
     *
     * @return array{manifest: ThemeManifest, checksum: string, file_count: int, total_bytes: int}
     *
     * @throws ValidationException
     */
    public function inspectAndStage(string $zipPath, string $stagingDir, ?string $panelVersion = null): array
    {
        if (! is_file($zipPath) || ! is_readable($zipPath)) {
            throw $this->fail('The uploaded theme archive could not be read.');
        }

        $maxZipBytes = (int) config('dpanel.themes.max_zip_bytes', 20 * 1024 * 1024);
        $maxExtractedBytes = (int) config('dpanel.themes.max_extracted_bytes', 100 * 1024 * 1024);
        $maxFiles = (int) config('dpanel.themes.max_files', 2000);
        $maxRatio = (int) config('dpanel.themes.max_compression_ratio', 100);
        $maxScreenshotBytes = (int) config('dpanel.themes.max_screenshot_bytes', 1024 * 1024);

        $zipSize = filesize($zipPath);
        if ($zipSize === false || $zipSize <= 0) {
            throw $this->fail('The uploaded theme archive is empty.');
        }
        if ($zipSize > $maxZipBytes) {
            throw $this->fail('Theme archive exceeds the maximum allowed size ('.round($maxZipBytes / (1024 * 1024), 1).' MB).');
        }

        $checksum = hash_file('sha256', $zipPath);
        if (! is_string($checksum) || $checksum === '') {
            throw $this->fail('Failed to compute archive checksum.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw $this->fail('The uploaded file is not a valid ZIP archive.');
        }

        try {
            $entries = $this->collectAndValidateEntries($zip, $maxFiles, $maxExtractedBytes, $maxRatio);

            if (! is_dir($stagingDir) && ! mkdir($stagingDir, 0755, true) && ! is_dir($stagingDir)) {
                throw new \RuntimeException('Could not create theme staging directory.');
            }
            $realStaging = realpath($stagingDir);
            if ($realStaging === false) {
                throw new \RuntimeException('Could not resolve theme staging directory.');
            }

            $totalWritten = 0;
            $fileCount = 0;
            foreach ($entries as $entry) {
                $relative = $entry['relative'];
                $targetPath = $realStaging.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
                $parentDir = dirname($targetPath);

                if (! is_dir($parentDir) && ! mkdir($parentDir, 0755, true) && ! is_dir($parentDir)) {
                    throw new \RuntimeException('Could not create directory inside theme staging.');
                }

                $realParent = realpath($parentDir);
                if ($realParent === false || ! $this->isPathInside($realParent, $realStaging)) {
                    throw $this->fail("Unsafe path detected in theme archive: {$relative}.");
                }

                $bytes = $this->streamEntryToFile($zip, $entry['index'], $targetPath, $maxExtractedBytes - $totalWritten);
                $totalWritten += $bytes;
                $fileCount++;

                @chmod($targetPath, 0644);

                if (is_link($targetPath)) {
                    throw $this->fail("Symbolic links are not allowed in theme archives: {$relative}.");
                }

                $realTarget = realpath($targetPath);
                if ($realTarget === false || ! $this->isPathInside($realTarget, $realStaging)) {
                    throw $this->fail("Extracted file escaped staging directory: {$relative}.");
                }

                $this->inspectExtractedFile($realTarget, $relative);
            }

            $manifestPath = $realStaging.DIRECTORY_SEPARATOR.'theme.json';
            if (! is_file($manifestPath)) {
                throw $this->fail('theme.json was not found at the root of the theme archive.');
            }

            $manifestJson = (string) file_get_contents($manifestPath);
            $manifest = ThemeManifest::parse($manifestJson, $panelVersion ?? (string) config('app.version', ''));

            $this->verifyManifestFilesExist($realStaging, $manifest, $maxScreenshotBytes);

            return [
                'manifest' => $manifest,
                'checksum' => $checksum,
                'file_count' => $fileCount,
                'total_bytes' => $totalWritten,
            ];
        } catch (\Throwable $e) {
            self::deleteDirectory($stagingDir);
            throw $e;
        } finally {
            $zip->close();
        }
    }

    /**
     * Scan every entry in the ZIP before touching disk, strip an optional single
     * wrapper folder, and verify traversal/symlink/extension/zip-bomb constraints.
     *
     * @return list<array{index: int, relative: string, size: int}>
     */
    private function collectAndValidateEntries(ZipArchive $zip, int $maxFiles, int $maxExtractedBytes, int $maxRatio): array
    {
        if ($zip->numFiles === 0) {
            throw $this->fail('The theme archive contains no files.');
        }

        $rawFiles = [];
        $declaredTotal = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $rawName = $zip->getNameIndex($i);
            if (! is_string($rawName) || $rawName === '') {
                continue;
            }

            if ($this->isSymlinkEntry($zip, $i)) {
                throw $this->fail("Symbolic links are not allowed in theme archives ({$rawName}).");
            }

            if ($this->isMacOsMetadata($rawName)) {
                continue;
            }

            $isDirectory = str_ends_with($rawName, '/');
            $trimmed = rtrim($rawName, '/');
            if ($trimmed === '') {
                continue;
            }

            $normalized = ThemeManifest::sanitizeRelativePath($trimmed);
            if ($normalized === null) {
                throw $this->fail("Unsafe or invalid path in theme archive: {$rawName}.");
            }

            if ($isDirectory) {
                $this->validateDirectorySegments($normalized);

                continue;
            }

            $stat = $zip->statIndex($i);
            $uncompressed = (int) ($stat['size'] ?? 0);
            $compressed = (int) ($stat['comp_size'] ?? 0);

            if ($uncompressed < 0 || $compressed < 0) {
                throw $this->fail("Invalid archive entry metadata for {$normalized}.");
            }

            if ($uncompressed > 1024 * 1024 && $maxRatio > 0 && ($uncompressed / max($compressed, 1)) > $maxRatio) {
                throw $this->fail("Suspicious compression ratio detected (possible zip bomb) in {$normalized}.");
            }

            $declaredTotal += $uncompressed;
            if ($declaredTotal > $maxExtractedBytes) {
                throw $this->fail('Extracted theme contents exceed the maximum allowed size ('.round($maxExtractedBytes / (1024 * 1024), 1).' MB).');
            }

            $rawFiles[] = [
                'index' => $i,
                'path' => $normalized,
                'size' => $uncompressed,
            ];

            if (count($rawFiles) > $maxFiles) {
                throw $this->fail("Theme archive exceeds the maximum file limit ({$maxFiles} files).");
            }
        }

        if ($rawFiles === []) {
            throw $this->fail('The theme archive contains no installable files.');
        }

        $prefix = $this->detectWrapperPrefix($rawFiles);
        $entries = [];
        $seen = [];

        foreach ($rawFiles as $item) {
            $relative = $prefix !== '' ? substr($item['path'], strlen($prefix)) : $item['path'];
            $relative = ThemeManifest::sanitizeRelativePath($relative);
            if ($relative === null) {
                throw $this->fail("Unsafe path after unwrapping archive: {$item['path']}.");
            }

            $this->validateFilePath($relative);

            $lowerKey = strtolower($relative);
            if (isset($seen[$lowerKey])) {
                throw $this->fail("Duplicate file path detected in theme archive: {$relative}.");
            }
            $seen[$lowerKey] = true;

            $entries[] = [
                'index' => $item['index'],
                'relative' => $relative,
                'size' => $item['size'],
            ];
        }

        return $entries;
    }

    /**
     * If `theme.json` is not at the root but every entry shares a single top-level
     * directory that directly contains `theme.json`, strip that wrapper prefix.
     *
     * @param  list<array{index: int, path: string, size: int}>  $files
     */
    private function detectWrapperPrefix(array $files): string
    {
        foreach ($files as $file) {
            if ($file['path'] === 'theme.json') {
                return '';
            }
        }

        $roots = [];
        foreach ($files as $file) {
            $slash = strpos($file['path'], '/');
            if ($slash === false) {
                return '';
            }
            $roots[substr($file['path'], 0, $slash)] = true;
            if (count($roots) > 1) {
                return '';
            }
        }

        $singleRoot = (string) array_key_first($roots);
        $prefix = $singleRoot.'/';

        foreach ($files as $file) {
            if ($file['path'] === $prefix.'theme.json') {
                return $prefix;
            }
        }

        return '';
    }

    private function isSymlinkEntry(ZipArchive $zip, int $index): bool
    {
        $opsys = 0;
        $attr = 0;
        if (! $zip->getExternalAttributesIndex($index, $opsys, $attr)) {
            return false;
        }
        if ($opsys === ZipArchive::OPSYS_UNIX) {
            $mode = ($attr >> 16) & 0170000;

            return $mode === 0120000; // S_IFLNK
        }

        return false;
    }

    private function isMacOsMetadata(string $rawName): bool
    {
        if (str_starts_with($rawName, '__MACOSX/') || $rawName === '__MACOSX') {
            return true;
        }
        $base = basename(rtrim($rawName, '/'));

        return $base === '.DS_Store' || str_starts_with($base, '._');
    }

    private function validateDirectorySegments(string $path): void
    {
        foreach (explode('/', $path) as $segment) {
            if (str_starts_with($segment, '.')) {
                throw $this->fail("Hidden directories or dotfiles are not allowed in theme archives: {$path}.");
            }
        }
    }

    private function validateFilePath(string $relative): void
    {
        $segments = explode('/', $relative);
        foreach ($segments as $segment) {
            if (str_starts_with($segment, '.')) {
                throw $this->fail("Hidden files or dotfiles are not allowed in theme archives: {$relative}.");
            }
        }

        $filename = end($segments);
        $lowerName = strtolower((string) $filename);

        if (! str_contains($lowerName, '.')) {
            if (! in_array($lowerName, self::ALLOWED_EXTENSIONLESS, true)) {
                throw $this->fail("File type is not allowed in theme archives: {$relative}.");
            }

            return;
        }

        $dotParts = explode('.', $lowerName);
        $ext = (string) array_pop($dotParts);

        // Check EVERY segment after the base name, plus the final extension, to catch double extensions like shell.php.png.
        foreach (array_slice($dotParts, 1) as $midPart) {
            if (in_array($midPart, self::BLOCKED_SEGMENTS, true) || preg_match('/^php\d*$/', $midPart)) {
                throw $this->fail("Blocked executable or server-side script filename in theme archive: {$relative}.");
            }
        }
        if (in_array($ext, self::BLOCKED_SEGMENTS, true) || preg_match('/^php\d*$/', $ext)) {
            throw $this->fail("Blocked executable or server-side script file in theme archive: {$relative}.");
        }
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw $this->fail("Unsupported file extension \".{$ext}\" in theme archive: {$relative}.");
        }
    }

    private function streamEntryToFile(ZipArchive $zip, int $index, string $targetPath, int $remainingBytes): int
    {
        $stream = $zip->getStreamIndex($index);
        if ($stream === false) {
            throw $this->fail('Could not read an entry from the theme archive.');
        }

        $out = fopen($targetPath, 'wb');
        if ($out === false) {
            fclose($stream);
            throw new \RuntimeException('Could not open target file for theme extraction.');
        }

        $written = 0;
        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 65536);
                if ($chunk === false) {
                    throw $this->fail('Failed reading data from the theme archive.');
                }
                if ($chunk === '') {
                    continue;
                }
                $written += strlen($chunk);
                if ($written > $remainingBytes) {
                    throw $this->fail('Extracted theme contents exceed the maximum allowed size.');
                }
                if (fwrite($out, $chunk) === false) {
                    throw new \RuntimeException('Failed writing extracted theme file.');
                }
            }
        } finally {
            fclose($stream);
            fclose($out);
        }

        return $written;
    }

    private function inspectExtractedFile(string $absolutePath, string $relative): void
    {
        $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        $isText = in_array($ext, self::TEXT_EXTENSIONS, true);

        $sample = $isText
            ? (string) file_get_contents($absolutePath)
            : (string) file_get_contents($absolutePath, false, null, 0, 8192);

        if (preg_match('/<\?(?:php\b|=)/i', $sample)) {
            throw $this->fail("PHP code tags are forbidden inside theme files: {$relative}.");
        }

        if (str_starts_with($sample, '#!')) {
            throw $this->fail("Shell script shebangs are forbidden inside theme files: {$relative}.");
        }

        if ($ext === 'svg') {
            if (preg_match('/<\s*script\b/i', $sample)
                || preg_match('/<\s*foreignObject\b/i', $sample)
                || preg_match('/\bon[a-z]+\s*=/i', $sample)
                || preg_match('/(?:javascript|vbscript)\s*:/i', $sample)) {
                throw $this->fail("Active scripts or event handlers are forbidden inside SVG files: {$relative}.");
            }
        }
    }

    private function verifyManifestFilesExist(string $realStaging, ThemeManifest $manifest, int $maxScreenshotBytes): void
    {
        $paths = array_filter([
            'entry.css' => $manifest->entryCss,
            'entry.js' => $manifest->entryJs,
            'screenshot' => $manifest->screenshot,
        ]);

        foreach ($paths as $label => $rel) {
            $full = $realStaging.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
            $resolved = realpath($full);
            if ($resolved === false || ! is_file($resolved) || ! $this->isPathInside($resolved, $realStaging)) {
                throw $this->fail("{$label}: declared file \"{$rel}\" does not exist inside the theme archive.");
            }
            if ($label === 'screenshot' && filesize($resolved) > $maxScreenshotBytes) {
                throw $this->fail('screenshot: image exceeds the maximum allowed size ('.round($maxScreenshotBytes / (1024 * 1024), 1).' MB).');
            }
        }
    }

    private function isPathInside(string $resolvedPath, string $realRoot): bool
    {
        return $resolvedPath === $realRoot
            || str_starts_with($resolvedPath, rtrim($realRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR);
    }

    private function fail(string $message): ValidationException
    {
        return ValidationException::withMessages(['theme' => [$message]]);
    }

    public static function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $path = $item->getPathname();
            if ($item->isLink() || $item->isFile()) {
                @unlink($path);
            } elseif ($item->isDir()) {
                @rmdir($path);
            }
        }
        @rmdir($dir);
    }
}
