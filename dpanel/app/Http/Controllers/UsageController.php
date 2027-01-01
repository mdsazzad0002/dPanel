<?php

namespace App\Http\Controllers;

use App\Models\AccountUsageSample;
use App\Models\Website;
use App\Models\UsageAlert;
use App\Models\User;
use App\Services\AccountUsage;
use App\Services\DiskUsageService;
use App\Services\PathService;
use App\Services\Platform\AccountLimitsClient;
use App\Services\Website\WebsiteResolverService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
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

    /** What an account's disk use is made of: each system user's home, opened folder by folder. */
    public function disk(Request $request, AccountUsage $usage, DiskUsageService $disk, string $token, string $id): Response
    {
        $user = $this->account($request, $id);
        $owners = $this->homes($request, $user, $disk);
        $websites = Website::query()->whereIn('site_owner', $owners)
            ->where(fn (Builder $q) => $q->where('assigned_user_id', $user->id)->when($this->seesOwnerless($request, $user), fn (Builder $q) => $q->orWhereNull('assigned_user_id')))
            ->whereNotIn('type', ['alias', 'alis'])->orderBy('domain')->get(['id', 'domain', 'site_owner'])->groupBy('site_owner');

        return Inertia::render('Usage/Disk', [
            'account' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
            'disk' => collect($usage->resources($user, $usage->latest([$user->id])[$user->id] ?? []))->firstWhere('key', 'disk'),
            'owners' => array_map(fn (string $owner) => [
                'name' => $owner,
                'websites' => collect($websites->get($owner, []))->map(fn (Website $website) => ['id' => $website->id, 'domain' => $website->domain])->values()->all(),
            ], $owners),
        ]);
    }

    /** One folder of one system user's home. Counting walks the files, so it is kept for ten minutes. */
    public function diskFolder(Request $request, DiskUsageService $disk, AccountLimitsClient $limits, string $token, string $id, string $owner): JsonResponse
    {
        abort_unless(in_array($owner, $this->homes($request, $this->account($request, $id), $disk), true), 404);

        return $this->folder($request, $limits, $owner);
    }

    /** The storage of one website, linked from its Manage page: its home, opened at the website's own folder. */
    public function websiteDisk(Request $request, WebsiteResolverService $resolver, string $token, string $id): Response
    {
        $website = $this->measuredWebsite($request, $resolver, $id);

        return Inertia::render('Usage/Disk', [
            'website' => ['id' => $website->id, 'domain' => $website->domain],
            'owners' => [[
                'name' => $website->site_owner,
                'websites' => [['id' => $website->id, 'domain' => $website->domain]],
                // A subdomain shares the home of its main website, so it starts at its own folder.
                'path' => $website->type !== 'primary' ? (string) $this->folderInHome($website) : '',
            ]],
        ]);
    }

    public function websiteDiskFolder(Request $request, WebsiteResolverService $resolver, AccountLimitsClient $limits, string $token, string $id): JsonResponse
    {
        $website = $this->measuredWebsite($request, $resolver, $id);
        // `scope=site` is the website's own folder, whatever its place in the home.
        $path = null;
        if ($request->query('scope') === 'site') {
            $path = $this->folderInHome($website);
            abort_if($path === null, 422, "The website's folder is not in its system user's home.");
        }

        return $this->folder($request, $limits, (string) $website->site_owner, $path);
    }

    private function folderInHome(Website $website): ?string
    {
        $home = PathService::siteHome((string) $website->site_owner).'/';
        $root = rtrim((string) $website->root_path, '/');

        return str_starts_with($root, $home) ? substr($root, strlen($home)) : null;
    }

    /** A website the actor may open, with a system user of its own to measure. */
    private function measuredWebsite(Request $request, WebsiteResolverService $resolver, string $id): Website
    {
        $resolver->findAuthorizedWebsiteOrFail($id, $request->user());
        $website = Website::query()->findOrFail($id);
        abort_unless($website->isMeasured(), 404);

        return $website;
    }

    private function folder(Request $request, AccountLimitsClient $limits, string $owner, ?string $path = null): JsonResponse
    {
        $path ??= trim((string) ($request->validate(['path' => ['nullable', 'string', 'max:4096']])['path'] ?? ''), '/');
        abort_if(in_array('..', explode('/', $path), true), 422, 'The folder must be inside the account\'s home.');

        $key = 'usage:disk-folder:'.sha1($owner."\0".$path);
        if ($request->boolean('refresh')) {
            Cache::forget($key);
        }
        try {
            $details = Cache::remember($key, now()->addMinutes(10), fn () => [...$limits->details($owner, $path), 'measured_at' => now()->toIso8601String()]);
        } catch (\RuntimeException|\Illuminate\Http\Client\ConnectionException $e) {
            report($e);

            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json(['path' => $path, ...$details]);
    }

    /**
     * An admin's own page also opens the homes of websites without an owner:
     * they are in no account's figure, so nowhere else shows them.
     *
     * @return list<string>
     */
    private function homes(Request $request, User $user, DiskUsageService $disk): array
    {
        return array_values(array_unique([
            ...$disk->systemAccounts($user),
            ...($this->seesOwnerless($request, $user) ? $disk->ownerlessSystemAccounts() : []),
        ]));
    }

    private function seesOwnerless(Request $request, User $user): bool
    {
        return $request->user()->is($user) && $user->hasRole('admin');
    }

    private function account(Request $request, string $id): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $this->accounts($actor)->with('quota')->whereKey($id)->firstOrFail();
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
