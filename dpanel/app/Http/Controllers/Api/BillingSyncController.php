<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Website\WebsiteManage\MainWebsiteController;
use App\Models\DatabaseRequest;
use App\Models\DnsZone;
use App\Models\MailDomain;
use App\Models\PackagePlan;
use App\Models\User;
use App\Models\Website;
use App\Models\WhmcsAccount;
use App\Services\AccountSuspensionService;
use App\Services\AccountTerminationService;
use App\Services\AccountUsage;
use App\Services\ResourceQuotaService;
use App\Services\Website\WebsiteOwnership;
use App\Support\UserAccessCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What was made in the panel, for the billing system to take over or to
 * remove. Administrators are never in it. Each change names what the billing
 * system saw (email, domain), so an old page cannot hit something else.
 */
class BillingSyncController extends ApiController
{
    private const ALIASES = ['alias', 'alis'];

    public function __construct(private readonly WebsiteOwnership $ownership) {}

    public function inventory(Request $request): JsonResponse
    {
        $websites = Website::query()->orderBy('domain')->get(['id', 'domain', 'type', 'parent_id', 'assigned_user_id', 'created_at']);
        $ids = $websites->pluck('id')->flip();
        // An alias goes with its website; one that lost it stands alone.
        [$aliases, $sites] = $websites->partition(fn (Website $site) => in_array($site->type, self::ALIASES, true) && $site->parent_id !== null && $ids->has($site->parent_id));
        $aliases = $aliases->groupBy('parent_id');
        $external = WhmcsAccount::query()->pluck('external_id', 'user_id');
        $protected = $this->protectedWebsites($request);

        return $this->ok([
            'accounts' => User::query()->whereNot(fn ($query) => $query->whereNotNull('role')->where('role', 'admin'))
                // Somebody who only helps a customer is not an account to bill.
                ->where('is_helper', false)->with('package:id,slug')->orderBy('email')->get()->map(fn (User $user) => [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->hasRole('reseller') ? 'reseller' : 'general',
                'external_id' => $external->get($user->id),
                'plan_slug' => $user->package?->slug,
                'status' => $user->purge_after !== null ? 'closed' : ($user->is_suspended ? 'suspended' : 'active'),
                'delete_after' => $user->purge_after?->toIso8601String(),
                'websites' => $sites->where('assigned_user_id', $user->id)->count(),
            ])->values(),
            'websites' => $sites->map(fn (Website $site) => [
                'id' => (string) $site->id,
                'domain' => (string) $site->domain,
                'type' => in_array($site->type, self::ALIASES, true) ? 'alias' : (in_array($site->type, ['sub', 'subdomain'], true) ? 'sub' : 'main'),
                'aliases' => $aliases->get($site->id, collect())->pluck('domain')->values(),
                'owner_id' => $site->assigned_user_id,
                'protected' => $protected->contains((string) $site->id),
            ])->values(),
            'plans' => PackagePlan::query()->whereNull('owner_user_id')->withCount('users')->orderBy('name')->get()->map(fn (PackagePlan $plan) => [
                'slug' => $plan->slug, 'name' => $plan->name, 'accounts' => $plan->users_count,
            ])->values(),
        ]);
    }

    /** An account that was made here belongs to the billing system from now on. Can be repeated. */
    public function adopt(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'], 'email' => ['required', 'string'],
            'external_id' => ['required', 'string', 'max:191'], 'plan_slug' => ['required', 'string', 'max:100'],
        ]);
        $plan = PackagePlan::query()->whereNull('owner_user_id')->where('slug', $data['plan_slug'])->first();
        if (! $plan) {
            return $this->error('Unknown plan slug.', 422);
        }

        $user = DB::transaction(function () use ($data, $plan, $request): User|string {
            $user = $this->account($data, lock: true);
            if (is_string($user)) {
                return $user;
            }
            $account = WhmcsAccount::query()->where('user_id', $user->id)->orWhere('external_id', $data['external_id'])->lockForUpdate()->get();
            if ($account->contains(fn (WhmcsAccount $account) => $account->user_id !== $user->id || $account->external_id !== $data['external_id'])) {
                return 'This account already belongs to another order.';
            }
            $account = $account->first() ?? new WhmcsAccount(['external_id' => $data['external_id'], 'user_id' => $user->id]);
            $plan->applyTo($user);
            $account->fill(['status' => $user->is_suspended && $user->purge_after === null ? 'suspended' : 'active', 'last_request_id' => $request->attributes->get('whmcs_request_id')])->save();

            return $user;
        }, 3);
        if (is_string($user)) {
            return $this->error($user, 409);
        }
        // To keep an account that was being closed cancels its deletion.
        if ($user->purge_after !== null) {
            app(AccountSuspensionService::class)->unsuspend($user);
        }
        UserAccessCache::invalidate();

        return $this->ok(['account' => ['user_id' => $user->id, 'external_id' => $data['external_id'], 'suspended' => (bool) $user->fresh()->is_suspended]]);
    }

    /** What the accounts of the billing system use now; without `external_ids` all of them. */
    public function usage(Request $request, AccountUsage $usage): JsonResponse
    {
        $data = $request->validate(['external_ids' => ['nullable', 'array', 'list', 'max:500'], 'external_ids.*' => ['string', 'max:191']]);
        $accounts = WhmcsAccount::query()->when(isset($data['external_ids']), fn ($query) => $query->whereIn('external_id', $data['external_ids']))
            ->with('user.quota')->get()->filter(fn (WhmcsAccount $account) => $account->user !== null);
        $report = $usage->report($accounts->pluck('user')->values());

        return $this->ok(['accounts' => $accounts->map(fn (WhmcsAccount $account) => ['external_id' => $account->external_id, ...$report[$account->user_id]])->values()]);
    }

    /** Closes an account nobody pays for. It can be opened again until `delete_after`. */
    public function close(Request $request, AccountTerminationService $termination): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer'], 'email' => ['required', 'string'], 'external_id' => ['present', 'nullable', 'string']]);
        $user = $this->account($data);
        if (is_string($user)) {
            return $this->error($user, 409);
        }
        $account = WhmcsAccount::query()->where('user_id', $user->id)->first();
        if ($account?->external_id !== $data['external_id']) {
            return $this->error('This account belongs to an order of the billing system. Terminate that order.', 409);
        }
        // Its customers are suspended with a reseller.
        $owners = [$user->id, ...$user->managedUsers()->pluck('id')];
        if (Website::query()->whereIn('assigned_user_id', $owners)->whereIn('id', $this->protectedWebsites($request))->exists()) {
            return $this->error('This account has the website of the panel or of the billing system.', 409);
        }
        $termination->terminate($user);
        $account?->update(['status' => 'terminated']);

        return $this->ok(['delete_after' => $user->fresh()->purge_after?->toIso8601String()]);
    }

    /** Gives a website to an account, with its subdomains, aliases, databases, DNS zones and mail domains. */
    public function websiteOwner(Request $request, ResourceQuotaService $quota): JsonResponse
    {
        $data = $request->validate(['website_id' => ['required', 'string'], 'domain' => ['required', 'string'], 'user_id' => ['required', 'integer']]);
        $website = $this->website($data);
        $owner = User::query()->find($data['user_id']);
        if ($website === null) {
            return $this->error('This website changed or is gone. Load the list again.', 409);
        }
        if (! $owner?->hasAnyRole(['general', 'general_user'])) {
            return $this->error('A website can only be given to a customer account.', 422);
        }
        if ($owner->is_suspended) {
            return $this->error('This account is suspended.', 409);
        }
        if ($website->parent_id !== null && (int) Website::query()->whereKey($website->parent_id)->value('assigned_user_id') !== $owner->id) {
            return $this->error('A subdomain goes with its main website. Give that one to the account.', 422);
        }
        if ((int) $website->assigned_user_id !== $owner->id) {
            $quota->assertWebsiteAllowed($owner);
            DB::transaction(function () use ($website, $owner): void {
                $ids = $this->ownership->assign($website, $owner->id, $owner->reseller_id);
                $domains = Website::query()->whereIn('id', $ids)->pluck('domain')->all();
                DatabaseRequest::query()->whereIn('domain', $domains)->update(['assigned_user_id' => $owner->id]);
                DnsZone::query()->whereIn('domain', $domains)->update(['owner_user_id' => $owner->id, 'assigned_user_id' => $owner->id, 'assigned_reseller_id' => $owner->reseller_id, 'transferred_at' => now()]);
                MailDomain::query()->whereIn('domain', $domains)->update(['assigned_user_id' => $owner->id]);
            });
        }

        return $this->ok();
    }

    /** To the trash, in the background, the same way as in the panel. Its databases stay. */
    public function removeWebsite(Request $request): JsonResponse
    {
        $data = $request->validate(['website_id' => ['required', 'string'], 'domain' => ['required', 'string']]);
        $website = $this->website($data);
        if ($website === null) {
            return $this->error('This website changed or is gone. Load the list again.', 409);
        }
        if ($this->protectedWebsites($request)->contains((string) $website->id)) {
            return $this->error('This is the website of the panel or of the billing system.', 409);
        }
        $admin = User::query()->where('role', 'admin')->where('is_suspended', false)->orderBy('id')->first();
        if ($admin === null) {
            return $this->error('The panel has no administrator to do this.', 409);
        }
        $request->setUserResolver(fn () => $admin);
        $response = app(MainWebsiteController::class)->destroy($this->panelRequest($request, [], 'DELETE'), '', (string) $website->id);
        $answer = $response instanceof JsonResponse ? (array) $response->getData(true) : [];
        if ($response->getStatusCode() >= 300 || ($answer['type'] ?? '') === 'error') {
            return $this->error((string) ($answer['message'] ?? 'The website could not be removed.'), 422);
        }

        return $this->ok(['queued' => (bool) ($answer['queued'] ?? false)]);
    }

    public function deletePlan(Request $request): JsonResponse
    {
        $data = $request->validate(['slug' => ['required', 'string', 'max:100']]);

        return DB::transaction(function () use ($data): JsonResponse {
            $plan = PackagePlan::query()->whereNull('owner_user_id')->where('slug', $data['slug'])->lockForUpdate()->first();
            if ($plan?->users()->exists()) {
                return $this->error('Accounts still have this package. Give them another one first.', 409);
            }
            $plan?->delete();

            return $this->ok();
        });
    }

    /** @param array{user_id: int, email: string} $data */
    private function account(array $data, bool $lock = false): User|string
    {
        $user = User::query()->when($lock, fn ($query) => $query->lockForUpdate())->find($data['user_id']);

        return match (true) {
            $user === null, strcasecmp($user->email, $data['email']) !== 0 => 'This account changed or is gone. Load the list again.',
            $user->is_helper => 'This login only helps a customer. It has no hosting of its own.',
            $user->hasRole('admin') => 'An administrator of the panel cannot be changed from here.',
            default => $user,
        };
    }

    /** @param array{website_id: string, domain: string} $data */
    private function website(array $data): ?Website
    {
        return Website::query()->whereKey($data['website_id'])->where('domain', $data['domain'])->first();
    }

    /**
     * The websites that the panel and the billing system run on, and those
     * they belong to: without them nobody could undo anything.
     *
     * @return Collection<int, string>
     */
    private function protectedWebsites(Request $request): Collection
    {
        $hosts = array_filter(array_map(fn ($host) => strtolower((string) $host), [
            parse_url((string) config('app.url'), PHP_URL_HOST), config('dpanel.panel_domain'), $request->getHost(), $request->attributes->get('whmcs_domain'),
        ]));
        $found = collect();
        $next = Website::query()->whereIn('domain', $hosts)->get(['id', 'parent_id']);
        while ($next->isNotEmpty()) {
            $found = $found->merge($next->pluck('id')->map(fn ($id) => (string) $id));
            $next = Website::query()->whereIn('id', $next->pluck('parent_id')->filter())->whereNotIn('id', $found)->get(['id', 'parent_id']);
        }

        return $found->unique()->values();
    }

    private function ok(array $data = []): JsonResponse
    {
        return response()->json(['ok' => true, ...$data])->header('Cache-Control', 'no-store');
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], $status)->header('Cache-Control', 'no-store');
    }
}
