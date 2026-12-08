<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/**
 * What one account may use. An account without a row has no limits. The panel
 * sets it per user; for a customer of the billing system their plan does.
 */
class UserQuota extends Model
{
    public const MODE_REPORT = 'report';

    public const MODE_ENFORCE = 'enforce';

    public const BANDWIDTH_NOTIFY = 'notify';

    public const BANDWIDTH_BLOCK = 'block';

    /** The limits, with the same names as in a billing plan. */
    public const LIMITS = [
        'max_storage_mb', 'max_mailboxes', 'max_websites', 'max_databases', 'max_bandwidth_gb',
        'max_emails_per_hour', 'max_emails_per_day', 'max_cpu_percent', 'max_memory_mb', 'max_processes',
        'enforcement_mode', 'over_bandwidth_action', 'allow_forwarding', 'allow_aliases',
    ];

    protected $fillable = ['user_id', ...self::LIMITS];

    protected $casts = [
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
        'allow_forwarding' => 'boolean',
        'allow_aliases' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasResourceLimits(): bool
    {
        return $this->max_cpu_percent > 0 || $this->max_memory_mb > 0 || $this->max_processes > 0;
    }

    /**
     * Rules for the limits that both the user form and a billing plan send.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'max_storage_mb' => ['required', 'integer', 'min:1', 'max:1048576'],
            'max_mailboxes' => ['required', 'integer', 'min:1', 'max:99999'],
            'max_websites' => ['required', 'integer', 'min:0', 'max:99999'],
            'max_databases' => ['required', 'integer', 'min:0', 'max:99999'],
            'max_bandwidth_gb' => ['required', 'integer', 'min:0', 'max:1048576'],
            'max_emails_per_hour' => ['required', 'integer', 'min:0', 'max:1000000'],
            'max_emails_per_day' => ['required', 'integer', 'min:0', 'max:10000000'],
            'max_cpu_percent' => ['required', 'integer', 'min:0', 'max:6400'],
            'max_memory_mb' => ['required', 'integer', 'min:0', 'max:1048576'],
            'max_processes' => ['required', 'integer', 'min:0', 'max:100000'],
            'enforcement_mode' => ['required', Rule::in([self::MODE_REPORT, self::MODE_ENFORCE])],
            'over_bandwidth_action' => ['required', Rule::in([self::BANDWIDTH_NOTIFY, self::BANDWIDTH_BLOCK])],
        ];
    }
}
