<?php

namespace App\Services\Bandwidth;

use App\Models\AccountUsageSample;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\Website;
use App\Services\EdgeGatewayReloader;
use App\Services\UsageAlertService;

/**
 * Task P3: the account's monthly bandwidth limit. Going over sends one notice
 * a month; with `block` the account's websites are served a 503 until the
 * count resets with the new month (the gateway starts a new file each month).
 * Only `over_limit` sites go back on, so a suspended site stays suspended.
 */
class BandwidthLimitService
{
    public function __construct(
        private readonly BandwidthUsageService $usage,
        private readonly UsageAlertService $alerts,
        private readonly EdgeGatewayReloader $gateway,
    ) {}

    /** @return array{checked: int, over: int} */
    public function checkAll(?string $month = null): array
    {
        $month ??= now()->format('Y-m');
        $result = ['checked' => 0, 'over' => 0];
        // Every account with a quota or a website: use is shown even without a limit.
        User::query()
            ->where(fn ($query) => $query->whereHas('quota')
                ->orWhereIn('id', Website::query()->whereNotNull('assigned_user_id')->select('assigned_user_id')))
            ->with('quota')->orderBy('id')->get()
            ->each(function (User $user) use ($month, &$result): void {
                $over = $this->check($user, $month);
                if ($over !== null) {
                    $result['checked']++;
                    $result['over'] += $over ? 1 : 0;
                }
            });

        return $result;
    }

    /** @return bool|null null when the quota sets no limit */
    public function check(User $user, string $month): ?bool
    {
        $quota = $user->loadMissing('quota')->quota;
        $bytes = $this->usage->bytesForUser($user, $month);
        if ($quota === null || (int) $quota->max_bandwidth_gb <= 0) {
            // No limit: only the reading, and nothing stays blocked.
            AccountUsageSample::query()->create(['user_id' => $user->id, 'sampled_at' => now(), 'bandwidth_mb' => intdiv($bytes, 1024 ** 2)]);
            $this->setServingState($user, 'over_limit', 'active');

            return null;
        }

        $limitBytes = (int) $quota->max_bandwidth_gb * 1024 ** 3;
        AccountUsageSample::query()->create([
            'user_id' => $user->id, 'sampled_at' => now(), 'bandwidth_mb' => intdiv($bytes, 1024 ** 2),
        ]);

        $over = $bytes >= $limitBytes;
        $this->notify($user, $quota, $bytes, $month);

        $block = $over && $quota->over_bandwidth_action === UserQuota::BANDWIDTH_BLOCK;
        $block
            ? $this->setServingState($user, 'active', 'over_limit')
            : $this->setServingState($user, 'over_limit', 'active');

        return $over;
    }

    private function setServingState(User $user, string $from, string $to): void
    {
        $websites = Website::query()->where('assigned_user_id', $user->id)->where('serving_state', $from);
        $domains = $websites->pluck('domain')->all();
        if ($domains === []) {
            return;
        }
        $websites->update(['serving_state' => $to]);
        $this->gateway->reloadDomains($domains);
    }

    private function notify(User $user, UserQuota $quota, int $bytes, string $month): void
    {
        $used = round($bytes / 1024 ** 3, 2);
        $blocked = $quota->over_bandwidth_action === UserQuota::BANDWIDTH_BLOCK;
        $this->alerts->record(
            $user, 'bandwidth', $bytes, (int) $quota->max_bandwidth_gb * 1024 ** 3,
            "{$used} GB of {$quota->max_bandwidth_gb} GB this month",
            period: $month,
            note: $blocked ? 'Their websites are paused until the month ends.' : '',
            data: ['bytes' => $bytes, 'limit_gb' => (int) $quota->max_bandwidth_gb, 'blocked' => $blocked],
        );
    }
}
