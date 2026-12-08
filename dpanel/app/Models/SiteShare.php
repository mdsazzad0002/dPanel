<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer lets another user help with some of their websites. The websites
 * stay theirs, and so does everything they use of the package.
 *
 * `systems` are system accounts, not websites: whoever has the files or the
 * terminal of one website reaches all websites on the same account.
 */
class SiteShare extends Model
{
    /** Start of the route name => the permission that opens it. Nothing else of a shared website opens. */
    public const ROUTES = [
        'websites.filemanager' => 'use_file_manager',
        'websites.ssl' => 'manage_ssl',
        'websites.cronjobs.' => 'manage_cron_jobs',
        'websites.redis-' => 'manage_redis',
        'websites.git.' => 'manage_git',
        'websites.terminal.' => 'use_terminal',
        'websites.logs.' => 'manage_websites',
        'websites.edge-cache.' => 'manage_websites',
    ];

    /** Accounts of the panel itself are never shared. */
    private const NEVER = ['', 'system', 'root'];

    protected $fillable = ['owner_id', 'user_id', 'systems', 'permissions'];

    protected $casts = ['systems' => 'array', 'permissions' => 'array'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return list<string> */
    public static function permissionNames(): array
    {
        return array_values(array_unique(self::ROUTES));
    }

    /** The websites an owner can share: their own, not on an account of somebody else too. */
    public static function shareable(User $owner): Builder
    {
        return Website::query()->where('assigned_user_id', $owner->id)->whereNotIn('site_owner', self::NEVER)
            ->whereNotIn('site_owner', Website::query()->whereNotNull('site_owner')
                ->where(fn (Builder $query) => $query->whereNull('assigned_user_id')->orWhere('assigned_user_id', '!=', $owner->id))
                ->whereNotIn('type', ['alias', 'alis'])->select('site_owner'));
    }

    /** The websites of this share as it is now. */
    public function websites(): Builder
    {
        return self::shareable($this->owner)->whereIn('site_owner', $this->systems);
    }

    /** @return list<string> never more than the owner may do; nothing while the owner is suspended */
    public function openPermissions(): array
    {
        return $this->owner === null || $this->owner->is_suspended || ! $this->owner->hasAnyRole(['general', 'general_user']) ? []
            : array_values(array_intersect(self::permissionNames(), $this->permissions, $this->owner->allPermissionNames()));
    }

    /** Opens one shared website for this one request, if the route is allowed. */
    public static function open(User $user, string $routeName, string $websiteId): bool
    {
        if (! $user->hasAnyRole(['general', 'general_user'])) {
            return false;
        }
        $website = Website::query()->whereKey($websiteId)->first(['id', 'assigned_user_id']);
        if ($website?->assigned_user_id === null || (int) $website->assigned_user_id === $user->id) {
            return false;
        }
        $share = self::query()->with('owner')->where(['owner_id' => $website->assigned_user_id, 'user_id' => $user->id])->first();
        $permissions = $share?->openPermissions() ?? [];
        foreach (self::ROUTES as $prefix => $permission) {
            if (str_starts_with($routeName, $prefix)) {
                if (! in_array($permission, $permissions, true) || ! $share->websites()->whereKey($websiteId)->exists()) {
                    return false;
                }
                $user->openSharedSite((string) $website->id, $permissions);

                return true;
            }
        }

        return false;
    }
}
