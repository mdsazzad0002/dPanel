<?php

namespace App\Services\Redis;

use App\Models\Website;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

/**
 * Per-website Redis credentials, so one website's code cannot read, write or
 * flush another website's cache.
 *
 * Every website shares one Redis database (REDIS_CACHE_DB, 1 by default) and
 * is kept apart only by a key prefix. A prefix is a naming convention, not a
 * boundary: with no password on Redis, any website's PHP can connect to
 * 127.0.0.1:6379 and read every other website's cache and sessions, or wipe
 * the lot with FLUSHDB -- the panel's own queues in database 0 included. This
 * gives each website its own ACL user, limited to keys and channels under its
 * own prefix, and hands those credentials to the website's config file.
 *
 * What this does NOT fix: Redis does not filter SCAN or KEYS output by ACL, so
 * the key *names* of other websites stay listable. Their values, and every
 * write, are denied.
 *
 * The panel itself keeps connecting as the unrestricted `default` user, which
 * is how Redis Explorer and "Clear cache" still see every website's keys.
 */
class WebsiteRedisAcl
{
    /**
     * Everything a cache client needs, minus the commands that reach beyond
     * its own keys. -@admin drops CONFIG, ACL and REPLICAOF; -@dangerous drops
     * FLUSHDB, FLUSHALL, KEYS, INFO and SHUTDOWN. A website that wants its
     * whole cache gone uses the panel's Clear cache button, which deletes by
     * prefix instead of flushing the shared database.
     */
    private const RULES = ['+@all', '-@admin', '-@dangerous'];

    /**
     * The frameworks whose Redis config can carry a user name as well as a
     * password. CodeIgniter 3 and 4 take a password only, which authenticates
     * as the shared `default` user, so an ACL user would simply lock them out
     * of their own cache.
     */
    private const CREDENTIAL_FRAMEWORKS = ['laravel', 'wordpress'];

    private ?bool $supported = null;

    public function __construct(private readonly WebsiteRedisExplorer $explorer) {}

    /**
     * Whether this Redis can carry per-website users at all: ACL arrived in
     * Redis 6. On anything older, websites stay on the shared connection.
     */
    public function supported(): bool
    {
        if ($this->supported !== null) {
            return $this->supported;
        }

        try {
            $this->command(['whoami']);

            return $this->supported = true;
        } catch (Throwable) {
            return $this->supported = false;
        }
    }

    /** Whether a framework can authenticate as a per-website Redis user. */
    public function supportsFramework(string $framework): bool
    {
        return in_array($framework, self::CREDENTIAL_FRAMEWORKS, true);
    }

    /** The ACL user name for a website: its key prefix without the separator. */
    public function usernameFor(Website|array $website): string
    {
        return rtrim($this->explorer->prefixFor($website), '_');
    }

    /**
     * Create or reset the website's user with a fresh password, which only the
     * website's own config file then holds. Called on every apply, so a
     * reapply rotates the password.
     *
     * @return array{username:string,password:string}
     *
     * @throws \RuntimeException when Redis has ACL support but refuses the user
     */
    public function provision(Website|array $website): array
    {
        $username = $this->usernameFor($website);
        $password = Str::random(48);
        $pattern = $this->explorer->prefixFor($website).'*';

        try {
            $this->command(array_merge(
                ['setuser', $username, 'reset', 'on', '>'.$password, '~'.$pattern, 'resetchannels', '&'.$pattern],
                self::RULES,
            ));
        } catch (Throwable $e) {
            throw new \RuntimeException('Redis refused the per-website user: '.$e->getMessage(), 0, $e);
        }

        return ['username' => $username, 'password' => $password];
    }

    /**
     * Drop the website's user. Best effort: a Redis outage must not stop a
     * rollback or a deletion, and a leftover user can reach only keys that are
     * themselves being deleted.
     */
    public function revoke(Website|array $website): bool
    {
        try {
            $this->command(['deluser', $this->usernameFor($website)]);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Whether the website's user currently exists on the server. */
    public function provisioned(Website|array $website): bool
    {
        try {
            return $this->command(['getuser', $this->usernameFor($website)]) !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * What the Redis Cache page shows about isolation.
     *
     * @return array{supported:bool,framework_supported:bool,provisioned:bool,username:string}
     */
    public function status(Website|array $website, string $framework = ''): array
    {
        $supported = $this->supported();

        return [
            'supported' => $supported,
            'framework_supported' => $framework === '' || $this->supportsFramework($framework),
            'provisioned' => $supported && $this->provisioned($website),
            'username' => $this->usernameFor($website),
        ];
    }

    /**
     * @param  list<string>  $arguments
     */
    private function command(array $arguments): mixed
    {
        return Redis::connection($this->explorer->connectionName())->command('acl', $arguments);
    }
}
