<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Theme extends Model
{
    public const BUILTIN_DEFAULT = 'default';

    public const SUPPORTED_API_VERSION = 1;

    protected $fillable = [
        'slug',
        'name',
        'version',
        'description',
        'author',
        'homepage',
        'api_version',
        'manifest',
        'checksum',
        'is_builtin',
        'is_default',
        'enabled',
        'installed_by',
        'last_error',
        'last_error_at',
    ];

    protected function casts(): array
    {
        return [
            'api_version' => 'integer',
            'manifest' => 'array',
            'is_builtin' => 'boolean',
            'is_default' => 'boolean',
            'enabled' => 'boolean',
            'last_error_at' => 'datetime',
        ];
    }

    public function installer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'installed_by');
    }

    public function isBuiltinDefault(): bool
    {
        return $this->is_builtin || $this->slug === self::BUILTIN_DEFAULT;
    }

    public function entryCss(): ?string
    {
        $path = $this->manifest['entry']['css'] ?? null;

        return is_string($path) && trim($path) !== '' ? ltrim(trim($path), '/') : null;
    }

    public function entryJs(): ?string
    {
        $path = $this->manifest['entry']['js'] ?? null;

        return is_string($path) && trim($path) !== '' ? ltrim(trim($path), '/') : null;
    }

    public function screenshotPath(): ?string
    {
        $path = $this->manifest['screenshot'] ?? null;

        return is_string($path) && trim($path) !== '' ? ltrim(trim($path), '/') : null;
    }

    public function panelConstraint(): ?string
    {
        $panel = $this->manifest['panel'] ?? null;

        return is_string($panel) && trim($panel) !== '' ? trim($panel) : null;
    }

    /** @return list<string> */
    public function colorModes(): array
    {
        $modes = $this->manifest['color_modes'] ?? ['light', 'dark'];
        if (! is_array($modes)) {
            return ['light', 'dark'];
        }
        $filtered = array_values(array_unique(array_filter(
            $modes,
            fn ($mode): bool => in_array($mode, ['light', 'dark'], true),
        )));

        return $filtered !== [] ? $filtered : ['light', 'dark'];
    }

    /** @return list<string> */
    public function provides(): array
    {
        $provides = $this->manifest['provides'] ?? [];
        if (! is_array($provides)) {
            return [];
        }

        return array_values(array_unique(array_filter($provides, 'is_string')));
    }

    /**
     * Immutable release segment `{version}-{checksum8}` used in asset URLs so
     * re-uploading the same semver with changed files immediately busts caches.
     */
    public function releaseTag(): string
    {
        $suffix = is_string($this->checksum) && strlen($this->checksum) >= 8
            ? substr($this->checksum, 0, 8)
            : substr(sha1((string) ($this->updated_at?->timestamp ?? '1')), 0, 8);

        return $this->version.'-'.$suffix;
    }
}
