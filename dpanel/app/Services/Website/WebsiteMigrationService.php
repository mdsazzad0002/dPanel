<?php

namespace App\Services\Website;

use App\Jobs\MoveWebsiteToOwnAccountJob;
use App\Models\User;
use App\Models\Website;
use App\Services\Filemanager\FilemanagerService;
use App\Services\NotificationService;
use App\Services\PathService;

/**
 * Gives a website an account of its own: a new Linux user named after its
 * domain, with the site's folder moved (not copied) to
 * /home/<new user>/public_html by MoveWebsiteToOwnAccountJob.
 *
 * Offered to a subdomain and to a main website without subdomains; a main
 * website with subdomains shares its account with them and stays in it.
 */
class WebsiteMigrationService
{
    public function __construct(
        private readonly PathService $paths,
        private readonly FilemanagerService $files,
    ) {}

    /** Whether $website may move to an account of its own. */
    public function migratesToNewAccount(Website $website): bool
    {
        $type = (string) $website->type;
        if ($type === 'subdomain') {
            return true;
        }

        return $type === 'primary'
            && ! Website::query()->where('parent_id', (string) $website->id)->where('type', 'subdomain')->exists();
    }

    /** The Linux user and folder of the account a site on $domain gets. */
    public function target(string $domain): array
    {
        $owner = $this->paths->normalizeSiteOwnerFromDomain($domain);

        return ['owner' => $owner, 'root_path' => PathService::siteHome($owner).'/public_html'];
    }

    /** Whether the site on $domain would end up in another account than it is in now. */
    public function changesAccount(Website $website, string $domain): bool
    {
        return $this->target($domain)['owner'] !== (string) $website->site_owner;
    }

    /** Why $website cannot get the account named after $domain, or null. */
    public function refusal(Website $website, string $domain): ?string
    {
        if (! in_array((string) ($website->runtime ?: 'php'), ['php', ''], true)) {
            return 'Only PHP websites can move to an account of their own.';
        }
        if ($domain !== strtolower((string) $website->domain)
            && Website::query()->whereRaw('LOWER(domain) = ?', [$domain])->exists()) {
            return "{$domain} is already a website on this server.";
        }
        $target = $this->target($domain);
        $user = Website::query()->where('site_owner', $target['owner'])->value('domain');
        if ($user !== null) {
            return "The account {$target['owner']} is already used by {$user}.";
        }
        // A home no website uses is fine (e.g. left by a move that failed):
        // drust only ever moves into an empty public_html.

        return null;
    }

    /**
     * Create the account named after the site's domain and queue the move.
     * Its progress is a notification, updated when the move ends.
     */
    public function startMove(Website $website, User $actor): void
    {
        $owner = $this->target((string) $website->domain)['owner'];
        $this->files->createAccountHome($owner);

        $notification = app(NotificationService::class)->notifyUser(
            actor: $actor,
            type: 'website_move',
            status: 'processing',
            title: "Moving {$website->domain} to its own account",
            message: "Moving {$website->root_path} to ".PathService::siteHome($owner).'/public_html (account '.$owner.').',
            subject: $website,
        );
        MoveWebsiteToOwnAccountJob::dispatch((string) $notification->id, (string) $website->id, (int) $actor->id, $owner);
    }
}
