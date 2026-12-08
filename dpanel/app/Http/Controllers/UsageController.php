<?php

namespace App\Http\Controllers;

use App\Models\AccountUsageSample;
use App\Models\Website;
use App\Models\UsageAlert;
use App\Models\User;
use App\Services\AccountUsage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Backlog P6: each account's use against its quota, from the
 * samples the limit checks keep (disk hourly, bandwidth every 15 minutes,
 * CPU and memory every five), with a week of history per account.
 */
class UsageController extends Controller
{
    public function index(Request $request, AccountUsage $usage): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $users = $this->accounts($actor)->with('quota')->orderBy('name')->get();
        $latest = $usage->latest($users->pluck('id')->all());
        $alerts = UsageAlert::query()->whereIn('user_id', $users->pluck('id'))->get()->groupBy('user_id');

        return Inertia::render('Usage/Index', [
            'scope' => match (true) {
                $actor->hasRole('admin') => 'Every account with a quota or a website',
                $actor->hasRole('reseller') => 'You and your customers',
                default => 'Your account',
            },
            'accounts' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'resources' => $usage->resources($user, $latest[$user->id] ?? []),
                'alerts' => collect($alerts->get($user->id, []))
                    ->mapWithKeys(fn (UsageAlert $alert) => [$alert->resource => $alert->level])->all(),
            ])->values(),
            // Use is counted per account, so a website with no owner is in no row.
            'unassignedWebsites' => $actor->hasRole('admin')
                ? Website::query()->whereNull('assigned_user_id')->whereIn('type', ['primary', 'main'])
                    ->where('site_owner', '!=', 'system')->whereKeyNot('1')->count()
                : 0,
        ]);
    }

    public function history(Request $request, string $token, string $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $user = $this->accounts($actor)->whereKey($id)->first();
        abort_if($user === null, 404);

        $samples = AccountUsageSample::query()
            ->where('user_id', $user->id)
            ->where('sampled_at', '>=', now()->subDays(7))
            ->orderBy('sampled_at')
            ->get(['sampled_at', ...AccountUsage::METRICS]);

        return response()->json([
            'series' => collect(AccountUsage::METRICS)->mapWithKeys(fn (string $metric) => [$metric => $this->hourly($samples, $metric)])->all(),
        ]);
    }

    /** Accounts the actor may see: everyone for an admin, a reseller's own customers, else only themselves. */
    private function accounts(User $actor): Builder
    {
        $query = User::query();
        if ($actor->hasRole('admin')) {
            return $query->where(fn (Builder $q) => $q->whereHas('quota')
                ->orWhereIn('id', Website::query()->whereNotNull('assigned_user_id')->select('assigned_user_id')));
        }
        if ($actor->hasRole('reseller')) {
            return $query->where(fn (Builder $q) => $q->whereKey($actor->id)->orWhere('reseller_id', $actor->id));
        }

        return $query->whereKey($actor->id);
    }

    /**
     * One point per hour (the average), so a week stays small.
     *
     * @param  Collection<int, AccountUsageSample>  $samples
     * @return list<array{0: string, 1: float}>
     */
    private function hourly(Collection $samples, string $metric): array
    {
        return $samples->filter(fn (AccountUsageSample $sample) => $sample->{$metric} !== null)
            ->groupBy(fn (AccountUsageSample $sample) => $sample->sampled_at->copy()->utc()->format('Y-m-d\TH:00:00\Z'))
            ->map(fn (Collection $hour, string $at) => [$at, round((float) $hour->avg($metric), 1)])
            ->values()->all();
    }
}
