<?php

namespace App\Models;

use App\Models\Scopes\HumanUserScope;
use App\Support\RolePermissions;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_suspended',
        'suspended_at',
        'suspended_with_reseller',
        'terminated_at',
        'purge_after',
        'resource_limits_applied',
        'role',
        'permissions',
        'denied_permissions',
        'reseller_id',
        'package_id',
        'two_factor_enabled',
        'two_factor_method',
        'two_factor_secret',
        'two_factor_telegram_chat_id',
        'ui_theme',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_telegram_start_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => 'array',
            'is_helper' => 'boolean',
            'denied_permissions' => 'array',
            'is_suspended' => 'boolean',
            'suspended_at' => 'datetime',
            'suspended_with_reseller' => 'boolean',
            'terminated_at' => 'datetime',
            'purge_after' => 'datetime',
            'two_factor_enabled' => 'boolean',
            'is_service_account' => 'boolean',
        ];
    }

    /** @var array{id: string, permissions: list<string>}|null */
    private ?array $sharedSite = null;

    /**
     * Extension service accounts (U7) are not people: they are left out of
     * every query, which also keeps them from signing in. Not fillable.
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new HumanUserScope);
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }

    public function managedUsers(): HasMany
    {
        return $this->hasMany(User::class, 'reseller_id');
    }

    public function quota(): HasOne
    {
        return $this->hasOne(UserQuota::class);
    }

    /** @param  array<string, mixed>|null  $limits  null takes the limits away */
    public function setQuota(?array $limits): void
    {
        $limits === null ? $this->quota()->delete() : $this->quota()->updateOrCreate([], $limits);
        $this->unsetRelation('quota');
    }

    /** The plan a billing system gave this account; its limits are copied to `quota`. */
    public function package(): BelongsTo
    {
        return $this->belongsTo(PackagePlan::class, 'package_id');
    }

    /**
     * Custom role/permission system (no Spatie). A user has a single
     * role name in the `role` column and their own permissions.
     */
    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    /**
     * @param array<int, string> $roles
     */
    public function hasAnyRole(array $roles): bool
    {
        return $this->role !== null && in_array($this->role, $roles, true);
    }

    /**
     * @return Collection<int, string>
     */
    public function getRoleNames(): Collection
    {
        return $this->role ? collect([$this->role]) : collect();
    }

    public function assignRole(?string $role): void
    {
        $this->role = $role;
        $this->save();
    }

    /**
     * @param array<int, string> $roles
     */
    public function syncRoles(array $roles): void
    {
        $this->assignRole($roles[0] ?? null);
    }

    /**
     * The most this user's billing plan allows; null when no plan decides it.
     *
     * @return list<string>|null
     */
    public function planPermissions(): ?array
    {
        $package = $this->package_id === null ? null : $this->loadMissing('package')->package;

        return $package?->isManagedByBilling() ? $package->permissions : null;
    }

    /** @return list<string> what this user may do */
    public function allPermissionNames(): array
    {
        if ($this->sharedSite !== null) {
            // On somebody else's website only what they allowed counts; every page of a website also asks for manage_websites.
            return array_values(array_unique([...array_diff($this->ownPermissionNames(), SiteShare::permissionNames()), ...$this->sharedSite['permissions'], 'manage_websites']));
        }

        return $this->ownPermissionNames();
    }

    /** A helper gets hosting of their own. The customer who made the login knows its password, so that ends. */
    public function becomeCustomer(): void
    {
        $this->forceFill(['is_helper' => false, 'permissions' => null, 'password' => Str::password(40), 'remember_token' => null])->save();
        foreach ([PanelSession::class, ApiToken::class, McpAccessToken::class] as $access) {
            $access::query()->where('user_id', $this->id)->delete();
        }
        $this->setQuota(null);
    }

    /** For this request only; see SiteShare::open(). @param list<string> $permissions */
    public function openSharedSite(string $websiteId, array $permissions): void
    {
        $this->sharedSite = ['id' => $websiteId, 'permissions' => $permissions];
    }

    public function sharedSiteId(): ?string
    {
        return $this->sharedSite['id'] ?? null;
    }

    /** @return list<string> without those for a shared website */
    public function ownPermissionNames(): array
    {
        if ($this->role === 'admin') {
            return RolePermissions::PERMISSIONS;
        }
        $plan = $this->planPermissions();
        $permissions = $plan === null
            ? ($this->permissions ?? RolePermissions::forRole($this->role))
            : array_diff($plan, $this->denied_permissions ?? []);

        return $this->role === null ? [] : array_values(array_intersect(RolePermissions::assignable($this->role), $permissions));
    }

    /**
     * Gives the user exactly these. Under a billing plan only what is taken
     * away is kept, so the plan stays the most they can have.
     *
     * @param  list<string>  $permissions
     */
    public function setPermissions(array $permissions): void
    {
        $plan = $this->planPermissions();
        $this->update($plan === null
            ? ['permissions' => array_values($permissions)]
            : ['denied_permissions' => array_values(array_diff($plan, $permissions))]);
    }

    /**
     * @return Collection<int, array{name: string}>
     */
    public function getAllPermissions(): Collection
    {
        return collect($this->allPermissionNames())->map(fn (string $name): array => ['name' => $name]);
    }

    public function hasAccess(string $permission): bool
    {
        return in_array($permission, $this->allPermissionNames(), true);
    }
}
