<?php

namespace App\Jobs;

use App\Models\Website;
use App\Services\Wordpress\WpCliClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * After a website moved to another domain, a WordPress site's database still
 * names the old address. Rewrites it with `wp search-replace`, keeping the
 * scheme, port and path; does nothing for a site without WordPress or one
 * whose address names neither domain (nor its www.).
 */
class RewriteWebsiteUrlsJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public string $websiteId, public string $fromDomain, public string $toDomain)
    {
        $this->onQueue('heavy');
    }

    public function handle(WpCliClient $wp): void
    {
        $website = Website::query()->find($this->websiteId);
        if ($website === null) {
            return;
        }

        try {
            $home = trim((string) ($wp->run($website, 'home_url')['home']['output'] ?? ''));
        } catch (\RuntimeException $e) {
            // Not a WordPress site (or wp-cli is unavailable): nothing to rewrite.
            Log::info('Domain change: no WordPress address to rewrite', ['website_id' => $this->websiteId, 'error' => $e->getMessage()]);

            return;
        }

        foreach (self::replacements($home, $this->fromDomain, $this->toDomain) as [$from, $to]) {
            try {
                $wp->run($website, 'search_replace', ['from' => $from, 'to' => $to]);
            } catch (\RuntimeException $e) {
                Log::warning('Domain change: WordPress address rewrite failed', [
                    'website_id' => $this->websiteId,
                    'from' => $from,
                    'to' => $to,
                    'error' => $e->getMessage(),
                ]);

                return;
            }
        }
    }

    /**
     * The address pairs to rewrite: the site's own address under both
     * schemes, so stray http:// links move along with https:// ones.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function replacements(string $home, string $fromDomain, string $toDomain): array
    {
        $parts = parse_url(trim($home));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $fromDomain = strtolower($fromDomain);
        $toDomain = strtolower($toDomain);
        // The address may still name the old domain, or already the new one
        // (a copy into a new account sets siteurl/home itself).
        [$oldHost, $newHost] = match ($host) {
            $fromDomain, $toDomain => [$fromDomain, $toDomain],
            'www.'.$fromDomain, 'www.'.$toDomain => ['www.'.$fromDomain, 'www.'.$toDomain],
            default => [null, null],
        };
        if ($newHost === null || $host === '') {
            return [];
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        $scheme = ($parts['scheme'] ?? 'https') === 'http' ? 'http' : 'https';
        $pairs = [];
        foreach ([$scheme, $scheme === 'https' ? 'http' : 'https'] as $each) {
            $pairs[] = ["{$each}://{$oldHost}{$port}{$path}", "{$each}://{$newHost}{$port}{$path}"];
        }

        return $pairs;
    }
}
