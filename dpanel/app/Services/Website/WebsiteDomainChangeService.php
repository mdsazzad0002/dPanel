<?php

namespace App\Services\Website;

use App\Jobs\IssueWebsiteSslJob;
use App\Jobs\RewriteWebsiteUrlsJob;
use App\Models\CronJob;
use App\Models\DatabaseRequest;
use App\Models\Domain;
use App\Models\SslCertificate;
use App\Models\Website;
use App\Services\Dns\WebsiteDnsProvisionService;
use App\Services\PathService;
use App\Services\Ssl\SslLifecycleService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Moves a website to another domain, or its files to another folder of the
 * same account, without touching the Linux user or the files themselves.
 *
 * A domain change also renames what is named after the domain: its www
 * alias, its subdomains (blog.old.test becomes blog.new.test), the
 * managed-domain record, cron jobs and database records. Certificates of the
 * old names are dropped and new ones are requested in the background.
 */
class WebsiteDomainChangeService
{
    public function __construct(
        private readonly SslLifecycleService $ssl,
        private readonly WebsiteDnsProvisionService $dns,
    ) {}

    /**
     * Every website renamed by moving $website to $newDomain, keyed by ID,
     * with its new name. The www alias always follows; subdomains on request.
     *
     * @return array<string, array{website: Website, from: string, to: string}>
     */
    public function plan(Website $website, string $newDomain, bool $withSubdomains): array
    {
        $oldDomain = strtolower(trim((string) $website->domain));
        $newDomain = strtolower(trim($newDomain));
        $plan = [(string) $website->id => ['website' => $website, 'from' => $oldDomain, 'to' => $newDomain]];

        if ((string) $website->type !== 'primary') {
            return $plan;
        }

        $children = Website::query()->where('parent_id', (string) $website->id)->get();
        foreach ($children as $child) {
            $childDomain = strtolower((string) $child->domain);
            $isAlias = in_array((string) $child->type, ['alis', 'alias'], true);
            if ($isAlias && $childDomain === 'www.'.$oldDomain) {
                // An IP gets no www alias; the old one goes with the old name.
                if (filter_var($newDomain, FILTER_VALIDATE_IP) === false) {
                    $plan[(string) $child->id] = ['website' => $child, 'from' => $childDomain, 'to' => 'www.'.$newDomain];
                }

                continue;
            }
            if ($withSubdomains && ! $isAlias && str_ends_with($childDomain, '.'.$oldDomain)) {
                $label = substr($childDomain, 0, -strlen('.'.$oldDomain));
                $plan[(string) $child->id] = ['website' => $child, 'from' => $childDomain, 'to' => $label.'.'.$newDomain];
            }
        }

        return $plan;
    }

    /**
     * The names in the plan another website or managed domain already has.
     *
     * @param  array<string, array{website: Website, from: string, to: string}>  $plan
     * @return list<string>
     */
    public function conflicts(array $plan, ?int $ownerId): array
    {
        $ids = array_keys($plan);
        $taken = [];
        foreach ($plan as $entry) {
            $name = $entry['to'];
            if ($name === $entry['from']) {
                continue;
            }
            $site = Website::query()->whereRaw('LOWER(domain) = ?', [$name])->whereNotIn('id', $ids)->exists();
            // A DNS-only domain of another account is not free to take either.
            $managed = Domain::query()->where('name', $name)
                ->whereNotNull('assigned_user_id')
                ->when($ownerId !== null, fn ($q) => $q->where('assigned_user_id', '!=', $ownerId))
                ->exists();
            if ($site || $managed) {
                $taken[] = $name;
            }
        }

        return $taken;
    }

    /**
     * Apply a rename plan. Returns what happened after the database change,
     * for the response.
     *
     * @param  array<string, array{website: Website, from: string, to: string}>  $plan
     * @return array{renamed: array<string, string>, ssl_queued: bool, dns: array<string, mixed>, rewrite_queued: bool}
     */
    public function rename(array $plan, bool $rewriteUrls): array
    {
        $plan = array_filter($plan, static fn (array $entry): bool => $entry['from'] !== $entry['to']);
        if ($plan === []) {
            return ['renamed' => [], 'ssl_queued' => false, 'dns' => [], 'rewrite_queued' => false];
        }

        DB::transaction(function () use ($plan): void {
            foreach ($plan as $id => $entry) {
                $this->renameRecords((string) $id, $entry['from'], $entry['to']);
            }
            foreach ($plan as $entry) {
                $site = $entry['website'];
                $sslWanted = (bool) $site->enable_ssl && ! SslLifecycleService::isReservedSslDomain($entry['to']);
                // Saved through the model so the gateway reloads both names.
                $site->forceFill([
                    'domain' => $entry['to'],
                    'hostname' => $entry['to'],
                    'enable_ssl' => $sslWanted,
                    // The old certificate does not cover the new name, a custom one included.
                    'ssl_mode' => $sslWanted ? 'letsencrypt' : 'none',
                    'ssl_wildcard' => false,
                ])->save();
            }
        });

        // Certificate files of the old names are of no further use.
        foreach ($plan as $entry) {
            try {
                $this->ssl->removeCertificateFiles($entry['from']);
            } catch (\Throwable $e) {
                Log::info('Old certificate files were not removed', ['domain' => $entry['from'], 'error' => $e->getMessage()]);
            }
        }

        // DNS before SSL, so the CA can resolve the new names.
        $dns = [];
        foreach ($plan as $id => $entry) {
            $site = Website::query()->find($id);
            if ($site === null || ! $site->manage_dns || (string) $site->type !== 'primary') {
                continue;
            }
            try {
                $dns[$entry['to']] = $this->dns->syncWebsite($site, true);
            } catch (\Throwable $e) {
                Log::warning('DNS sync after domain change failed', ['website_id' => $id, 'error' => $e->getMessage()]);
                $dns[$entry['to']] = ['managed' => false, 'error' => $e->getMessage()];
            }
        }

        $sslJobs = [];
        foreach ($plan as $id => $entry) {
            $site = Website::query()->find($id);
            if ($site !== null && $site->enable_ssl) {
                // Until the new name points here the site keeps working over HTTP.
                $sslJobs[] = new IssueWebsiteSslJob((string) $id, disableSslOnFailure: true);
            }
        }
        if ($sslJobs !== []) {
            Bus::chain($sslJobs)->dispatch();
        }

        $rewriteQueued = false;
        if ($rewriteUrls) {
            foreach ($plan as $id => $entry) {
                $site = $entry['website'];
                if (! in_array((string) $site->type, ['alis', 'alias'], true)) {
                    RewriteWebsiteUrlsJob::dispatch((string) $id, $entry['from'], $entry['to']);
                    $rewriteQueued = true;
                }
            }
        }

        return [
            'renamed' => array_map(static fn (array $entry): string => $entry['to'], array_column($plan, null, 'from')),
            'ssl_queued' => $sslJobs !== [],
            'dns' => $dns,
            'rewrite_queued' => $rewriteQueued,
        ];
    }

    /**
     * The document root a website may be moved to: a folder below its
     * owner's home, never the home itself and never through "..".
     */
    public function validRootPath(Website $website, string $rootPath): ?string
    {
        $path = rtrim(PathService::normalizeAbsolutePath($rootPath), '/');
        $home = rtrim(PathService::siteHome((string) $website->site_owner), '/');
        if ($path === '' || ! PathService::isAbsolutePath($path)) {
            return null;
        }
        if (preg_match('#(^|/)\.\.?(/|$)#', $path) === 1 || preg_match('#//#', $path) === 1) {
            return null;
        }
        if (! PathService::pathStartsWith($path, $home.'/')) {
            return null;
        }

        return $path;
    }

    private function renameRecords(string $websiteId, string $from, string $to): void
    {
        $managed = Domain::query()->where('name', $from)->first();
        if ($managed !== null) {
            if (Domain::query()->where('name', $to)->exists()) {
                $managed->delete();
            } else {
                $managed->forceFill([
                    'name' => $to,
                    'ssl_enabled' => false,
                    'ssl_status' => 'disabled',
                    'ssl_expires_at' => null,
                    'ssl_checked_at' => now(),
                ])->save();
            }
        }

        SslCertificate::query()->where('domain', $from)->delete();

        CronJob::query()->where('website_id', $websiteId)->update(['domain' => $to]);

        DatabaseRequest::query()->where('domain', $from)->update(['domain' => $to]);
    }
}
