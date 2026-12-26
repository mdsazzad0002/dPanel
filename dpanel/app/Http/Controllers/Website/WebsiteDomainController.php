<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Website\WebsiteManage\MainWebsiteController;
use App\Models\Website;
use App\Services\ActivityLogService;
use App\Services\EdgeGatewayReloader;
use App\Services\Filemanager\FilemanagerService;
use App\Services\Website\WebsiteAccessService;
use App\Services\Website\WebsiteDomainChangeService;
use App\Services\Website\WebsiteMigrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Change a website's domain (migrate it to another domain) or the folder its
 * files are served from. The Linux account and the files stay as they are.
 */
class WebsiteDomainController extends Controller
{
    public function __construct(
        private readonly WebsiteDomainChangeService $changes,
        private readonly WebsiteAccessService $access,
        private readonly FilemanagerService $files,
        private readonly ActivityLogService $activity,
        private readonly WebsiteMigrationService $migration,
    ) {}

    /**
     * Whether the site can move to an account of its own and, for the domain
     * in ?domain= (or its own), which account and folder that would be.
     */
    public function show(Request $request, string $token, string $id): JsonResponse
    {
        $website = $this->authorizedWebsite($request, $id);
        if ($website instanceof JsonResponse) {
            return $website;
        }
        $eligible = $this->migration->migratesToNewAccount($website);
        $domain = strtolower(trim((string) $request->query('domain', ''))) ?: strtolower((string) $website->domain);
        $valid = preg_match(MainWebsiteController::DOMAIN_OR_IP_REGEX, $domain) === 1;
        $moves = $eligible && $valid && $this->migration->changesAccount($website, $domain);

        return response()->json([
            'mode' => $eligible ? 'migrate' : 'rename',
            'target' => $moves ? $this->migration->target($domain) : null,
            'refusal' => $moves ? $this->migration->refusal($website, $domain) : null,
        ]);
    }

    public function update(Request $request, string $token, string $id): JsonResponse
    {
        $website = $this->authorizedWebsite($request, $id);
        if ($website instanceof JsonResponse) {
            return $website;
        }

        $validated = $request->validate([
            'domain' => ['nullable', 'string', 'max:253', 'regex:'.MainWebsiteController::DOMAIN_OR_IP_REGEX],
            'root_path' => ['nullable', 'string', 'max:255'],
            'include_subdomains' => ['boolean'],
            'rewrite_urls' => ['boolean'],
            'own_account' => ['boolean'],
        ]);

        $isAlias = in_array((string) $website->type, ['alis', 'alias'], true);
        $oldDomain = strtolower(trim((string) $website->domain));
        $newDomain = strtolower(trim((string) ($validated['domain'] ?? ''))) ?: $oldDomain;
        $oldRoot = rtrim((string) $website->root_path, '/');
        $requestedRoot = trim((string) ($validated['root_path'] ?? ''));

        // A subdomain, or a main site without subdomains, gets an account of
        // its own whenever its domain changes, or when asked (also by typing
        // that account's folder).
        $eligible = ! $isAlias && $this->migration->migratesToNewAccount($website);
        $target = $this->migration->target($newDomain);
        $wantsOwn = (bool) ($validated['own_account'] ?? false) || $newDomain !== $oldDomain
            || ($requestedRoot !== '' && rtrim(\App\Services\PathService::normalizeAbsolutePath($requestedRoot), '/') === $target['root_path']);
        if ($wantsOwn && ! $eligible && (bool) ($validated['own_account'] ?? false)) {
            return $this->error('This website shares its account with its subdomains, so it stays in it.', 'root_path');
        }
        $movesAccount = $wantsOwn && $eligible && $this->migration->changesAccount($website, $newDomain);
        if ($movesAccount && ($refusal = $this->migration->refusal($website, $newDomain)) !== null) {
            return $this->error($refusal, 'domain');
        }

        // The folder is chosen by the move then, not typed.
        $newRoot = $movesAccount || $requestedRoot === '' ? $oldRoot : $this->changes->validRootPath($website, $requestedRoot);

        if ($newRoot === null) {
            return $this->error('The folder must be inside '.\App\Services\PathService::siteHome((string) $website->site_owner).'/, for example '.\App\Services\PathService::siteHome((string) $website->site_owner).'/public_html.', 'root_path');
        }
        if ($isAlias && $newRoot !== $oldRoot) {
            return $this->error('An alias serves its main website\'s folder. Change the folder on the main website.', 'root_path');
        }

        $plan = $this->changes->plan($website, $newDomain, (bool) ($validated['include_subdomains'] ?? true));
        $ownerId = $website->assigned_user_id !== null ? (int) $website->assigned_user_id : null;
        $taken = $this->changes->conflicts($plan, $ownerId);
        if ($taken !== []) {
            return $this->error('Already in use: '.implode(', ', $taken).'.', 'domain');
        }

        if ($newDomain === $oldDomain && $newRoot === $oldRoot && ! $movesAccount) {
            return response()->json(['type' => 'success', 'message' => 'Nothing changed.', 'website' => $website]);
        }

        $messages = [];
        if ($newRoot !== $oldRoot) {
            $check = $this->files->ensureWebsiteFoldersExist($request, $newRoot, (string) $website->project_root, 'update', true, (string) $website->site_owner);
            if ($check instanceof JsonResponse) {
                return $check;
            }
            $this->moveRoot($website, $newRoot);
            $messages[] = "Files are now served from {$newRoot}.";
        }

        $result = ['renamed' => [], 'ssl_queued' => false, 'dns' => [], 'rewrite_queued' => false];
        if ($newDomain !== $oldDomain) {
            $result = $this->changes->rename($plan, (bool) ($validated['rewrite_urls'] ?? false));
            $list = implode(', ', array_map(static fn (string $from, string $to): string => "{$from} → {$to}", array_keys($result['renamed']), $result['renamed']));
            $messages[] = "Moved {$list}.";
            if ($result['ssl_queued']) {
                $messages[] = 'New SSL certificates are being requested; the site is served over HTTP until the new domain points to this server.';
            }
            if ($result['rewrite_queued']) {
                $messages[] = 'WordPress addresses are being rewritten in the background.';
            }
            if (\App\Models\RedisConfigRevision::query()->where('website_id', (string) $website->id)->exists()) {
                $messages[] = 'Apply the Redis Cache configuration again so the site uses the new key prefix.';
            }
        }

        $moving = false;
        if ($movesAccount) {
            try {
                $this->migration->startMove($website->fresh(), $request->user());
                $moving = true;
                $messages[] = "The files are being moved to {$target['root_path']} (account {$target['owner']}). Notifications show when it is done.";
            } catch (\Throwable $e) {
                report($e);
                $messages[] = 'The account '.$target['owner'].' could not be created, so the site stays in its current account: '.$e->getMessage();
            }
        }

        $this->activity->log('website.domain_changed', $website, [
            'from_domain' => $oldDomain,
            'to_domain' => $newDomain,
            'from_root' => $oldRoot,
            'to_root' => $movesAccount ? $target['root_path'] : $newRoot,
            'to_account' => $movesAccount ? $target['owner'] : null,
            'renamed' => $result['renamed'],
        ], $request);

        return response()->json([
            'type' => 'success',
            'mode' => $moving ? 'move' : 'rename',
            'message' => implode(' ', $messages),
            'renamed' => $result['renamed'],
            'dns' => $result['dns'],
            'website' => $website->fresh(),
        ]);
    }

    /** The website, if the actor may change its domain; otherwise the error to answer with. */
    private function authorizedWebsite(Request $request, string $id): Website|JsonResponse
    {
        $actor = $request->user();
        $website = Website::query()->visibleTo($actor)->firstWhere('id', $id);
        abort_if($website === null, 404);
        abort_unless($this->access->actorCanAccessWebsite($website->toArray(), $actor), 403);

        // Shared access lets someone work on a site, not move it away from its owner.
        if (! $actor->hasAnyRole(['admin', 'reseller']) && (int) $website->assigned_user_id !== (int) $actor->id) {
            return $this->error('Only the website owner can change its domain or folder.', 'domain', 403);
        }
        if ((string) $website->id === '1' || (string) $website->scope === 'system') {
            return $this->error('The domain of a system website cannot be changed here.', 'domain', 422);
        }

        return $website;
    }

    /** Point the website and its aliases at another folder, then restart what runs from it. */
    private function moveRoot(Website $website, string $newRoot): void
    {
        $domains = [];
        DB::transaction(function () use ($website, $newRoot, &$domains): void {
            $website->forceFill(['root_path' => $newRoot])->save();
            $aliases = Website::query()->where('parent_id', (string) $website->id)->whereIn('type', ['alis', 'alias'])->get();
            foreach ($aliases as $alias) {
                $alias->forceFill(['root_path' => $newRoot])->save();
                $domains[] = (string) $alias->domain;
            }
        });
        app(EdgeGatewayReloader::class)->reloadDomains([(string) $website->domain, ...$domains]);

        if ($website->isPythonRuntime()) {
            \App\Jobs\StartPythonProcessJob::dispatch((string) $website->id);
        }
        if ($website->isDockerRuntime() && ! $website->usesDockerPort()) {
            \App\Jobs\StartDockerSiteJob::dispatch((string) $website->id);
        }
    }

    private function error(string $message, string $field, int $status = 422): JsonResponse
    {
        return response()->json(['type' => 'error', 'message' => $message, 'errors' => [$field => [$message]]], $status);
    }
}
