<?php

namespace App\Services;

use App\Models\AccountUsageSample;
use App\Models\DatabaseRequest;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Collection;

/** What accounts use of their quota, from the samples that the limit checks keep. */
class AccountUsage
{
    public const METRICS = ['disk_mb', 'bandwidth_mb', 'cpu_percent', 'memory_mb'];

    /**
     * The same rows as on the usage page, with what is counted instead of
     * measured, for the billing system. `sampled_at` is the newest reading.
     *
     * @param  Collection<int, User>  $users  with `quota`
     * @return array<int, array{resources: list<array<string, mixed>>, sampled_at: string|null}>
     */
    public function report(Collection $users): array
    {
        $ids = $users->pluck('id')->all();
        $latest = $this->latest($ids);
        $sampledAt = AccountUsageSample::query()->whereIn('user_id', $ids)->groupBy('user_id')->selectRaw('user_id, MAX(sampled_at) as at')->toBase()->pluck('at', 'user_id');
        $count = fn ($query) => $query->whereIn('assigned_user_id', $ids)->groupBy('assigned_user_id')->selectRaw('assigned_user_id, COUNT(*) as total')->toBase()->pluck('total', 'assigned_user_id');
        $websites = $count(Website::query()->whereNotIn('type', ['alias', 'alis']));
        $databases = $count(DatabaseRequest::query());

        return $users->mapWithKeys(fn (User $user) => [$user->id => [
            'resources' => [
                ...$this->resources($user, $latest[$user->id] ?? []),
                $this->counted('websites', 'Websites', (int) $websites->get($user->id, 0), $user->quota?->max_websites),
                $this->counted('databases', 'Databases', (int) $databases->get($user->id, 0), $user->quota?->max_databases),
            ],
            'sampled_at' => ($at = $sampledAt->get($user->id)) === null ? null : \Illuminate\Support\Carbon::parse($at)->toIso8601String(),
        ]])->all();
    }

    /** @return array<string, mixed> here a limit of 0 is none at all */
    private function counted(string $key, string $label, int $used, ?int $limit): array
    {
        return ['key' => $key, 'label' => $label, 'used' => $used, 'limit' => $limit, 'unit' => '', 'percent' => $limit ? (int) min(999, round($used / $limit * 100)) : null];
    }

    /**
     * The newest reading of each metric per account (each check writes only its own).
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, float|int>>
     */
    public function latest(array $userIds): array
    {
        $latest = [];
        foreach (self::METRICS as $metric) {
            $query = AccountUsageSample::query()->whereIn('user_id', $userIds)->whereNotNull($metric);
            if ($metric === 'bandwidth_mb') {
                // Bandwidth counts from the first of the month.
                $query->where('sampled_at', '>=', now('UTC')->startOfMonth());
            }
            $ids = $query->selectRaw('MAX(id) as id')->groupBy('user_id')->pluck('id');
            AccountUsageSample::query()->whereIn('id', $ids)->get(['user_id', $metric])
                ->each(function (AccountUsageSample $sample) use (&$latest, $metric): void {
                    $latest[$sample->user_id][$metric] = $metric === 'cpu_percent' ? (float) $sample->{$metric} : (int) $sample->{$metric};
                });
        }

        return $latest;
    }

    /**
     * @param  array<string, float|int>  $latest
     * @return list<array{key: string, label: string, used: float|int|null, limit: int|null, unit: string, percent: int|null}>
     */
    public function resources(User $user, array $latest): array
    {
        $quota = $user->quota;
        $rows = [
            ['key' => 'disk', 'label' => 'Disk', 'metric' => 'disk_mb', 'limit' => $quota?->max_storage_mb, 'unit' => 'MB'],
            ['key' => 'bandwidth', 'label' => 'Bandwidth (month)', 'metric' => 'bandwidth_mb', 'limit' => $quota ? $quota->max_bandwidth_gb * 1024 : null, 'unit' => 'MB'],
            ['key' => 'memory', 'label' => 'Memory', 'metric' => 'memory_mb', 'limit' => $quota?->max_memory_mb, 'unit' => 'MB'],
            ['key' => 'cpu', 'label' => 'CPU', 'metric' => 'cpu_percent', 'limit' => $quota?->max_cpu_percent, 'unit' => '%'],
        ];

        return array_map(function (array $row) use ($latest): array {
            $used = $latest[$row['metric']] ?? null;
            $limit = ($row['limit'] ?? 0) > 0 ? (int) $row['limit'] : null;

            return [
                'key' => $row['key'],
                'label' => $row['label'],
                'used' => $used,
                'limit' => $limit,
                'unit' => $row['unit'],
                'percent' => $used !== null && $limit !== null ? (int) min(999, round($used / $limit * 100)) : null,
            ];
        }, $rows);
    }
}
