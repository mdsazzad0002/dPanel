<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A plan of the billing system. The panel itself has no packages: limits are in UserQuota. */
class PackagePlan extends Model
{
    protected $fillable = [
        'id',
        'owner_user_id',
        'name',
        'role',
        'permissions',
        'slug',
        'max_storage_mb',
        'max_mailboxes',
        'max_websites',
        'max_databases',
        'max_bandwidth_gb',
        'max_emails_per_hour',
        'max_emails_per_day',
        'max_cpu_percent',
        'max_memory_mb',
        'max_processes',
        'enforcement_mode',
        'over_bandwidth_action',
        'allow_forwarding',
        'allow_aliases',
        'priority_support',
        'sort_order',
    ];

    /** Older plans were made in the panel; a slug from a name never has an underscore. */
    public const BILLING_PREFIX = 'billing_';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $casts = [
        'permissions' => 'array',
        'allow_forwarding' => 'boolean',
        'allow_aliases' => 'boolean',
        'priority_support' => 'boolean',
        'max_storage_mb' => 'integer',
        'max_mailboxes' => 'integer',
        'max_websites' => 'integer',
        'max_databases' => 'integer',
        'max_bandwidth_gb' => 'integer',
        'max_emails_per_hour' => 'integer',
        'max_emails_per_day' => 'integer',
        'max_cpu_percent' => 'integer',
        'max_memory_mb' => 'integer',
        'max_processes' => 'integer',
        'sort_order' => 'integer',
    ];

    /** The billing system sets its limits; here they are only shown. */
    public function isManagedByBilling(): bool
    {
        return str_starts_with((string) $this->slug, self::BILLING_PREFIX);
    }

    /** Gives the account this plan, its limits and its kind of account. */
    public function applyTo(User $user): void
    {
        // A plan that says nothing only takes back what the last plan gave.
        $role = $this->role ?? ($user->package?->role === null ? null : 'general');
        $user->update(['package_id' => $this->id, ...($role === null || $user->hasRole('admin') ? [] : ['role' => $role])]);
        $user->unsetRelation('package');
        $user->setQuota($this->only(UserQuota::LIMITS));
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'package_id');
    }
}
