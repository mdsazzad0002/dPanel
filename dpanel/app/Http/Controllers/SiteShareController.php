<?php

namespace App\Http\Controllers;

use App\Models\PanelSession;
use App\Models\SiteShare;
use App\Models\User;
use App\Models\UserQuota;
use App\Models\Website;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A customer shares the care of their websites; the package stays theirs. */
class SiteShareController extends Controller
{
    private const MAX_PEOPLE = 20;

    public function index(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->hasAnyRole(['general', 'general_user'])) {
            return redirect()->route('dashboard')->with('error', 'Shared access is for user accounts. Admins and resellers already manage their websites directly.');
        }

        return Inertia::render('Shares/Index', [
            'canShare' => ! $user->is_helper,
            'systems' => $user->is_helper ? [] : $this->systems(SiteShare::shareable($user)->orderBy('domain')->get(['id', 'domain', 'type', 'site_owner'])),
            'permissions' => $this->grantable($user),
            'people' => SiteShare::query()->with('user')->where('owner_id', $user->id)->get()->map(fn (SiteShare $share) => [
                'id' => $share->id, 'name' => $share->user->name, 'email' => $share->user->email, 'systems' => $share->systems, 'permissions' => $share->permissions,
            ])->values(),
            'shared' => SiteShare::query()->with('owner')->where('user_id', $user->id)->get()->map(fn (SiteShare $share) => [
                'id' => $share->id, 'owner' => $share->owner->name, 'permissions' => $permissions = $share->openPermissions(),
                'websites' => $permissions === [] ? [] : $share->websites()->whereNotIn('type', ['alias', 'alis'])->orderBy('domain')->get(['id', 'domain']),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        abort_if($owner->is_helper, 403);
        $data = $request->validate([...$this->rules($owner), 'email' => ['required', 'string', 'lowercase', 'email', 'max:255']]);
        if (SiteShare::query()->where('owner_id', $owner->id)->count() >= self::MAX_PEOPLE) {
            throw ValidationException::withMessages(['email' => 'You can share with at most '.self::MAX_PEOPLE.' people.']);
        }

        $new = null;
        $person = User::query()->where('email', $data['email'])->first();
        if ($person === null) {
            // One account for each person: a new one only for an email the panel does not know.
            $new = $request->validate(['name' => ['required', 'string', 'max:255'], 'password' => ['required', 'confirmed', Password::defaults()]]);
        } elseif ($person->is($owner) || ! $person->hasAnyRole(['general', 'general_user'])) {
            throw ValidationException::withMessages(['email' => 'You cannot share with this account.']);
        } elseif (SiteShare::query()->where(['owner_id' => $owner->id, 'user_id' => $person->id])->exists()) {
            throw ValidationException::withMessages(['email' => 'You already share with this person.']);
        }

        DB::transaction(function () use ($owner, $person, $data, $new): void {
            $person ??= $this->helper($owner, $data['email'], $new['name'], $new['password']);
            SiteShare::query()->create(['owner_id' => $owner->id, 'user_id' => $person->id, 'systems' => $data['systems'], 'permissions' => $data['permissions']]);
        });

        return redirect()->route('shares.index')->with('success', 'Access given.');
    }

    public function update(Request $request, string $token, int $share): RedirectResponse
    {
        $this->own($request, $share)->update($request->validate($this->rules($request->user())));

        return redirect()->route('shares.index')->with('success', 'Access changed.');
    }

    public function destroy(Request $request, string $token, int $share): RedirectResponse
    {
        $share = $this->own($request, $share);
        DB::transaction(function () use ($share): void {
            $person = $share->user;
            $share->delete();
            if ($person->is_helper && ! SiteShare::query()->where('user_id', $person->id)->exists()) {
                PanelSession::query()->where('user_id', $person->id)->delete();
                $person->delete();
            }
        });

        return redirect()->route('shares.index')->with('success', 'Access removed.');
    }

    private function own(Request $request, int $share): SiteShare
    {
        return SiteShare::query()->where('owner_id', $request->user()->id)->findOrFail($share);
    }

    /** A login without hosting: nothing of its own, until they buy a package themselves. */
    private function helper(User $owner, string $email, string $name, string $password): User
    {
        $person = User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($password), 'email_verified_at' => now(), 'reseller_id' => $owner->reseller_id]);
        $person->syncRoles(['general']);
        $person->forceFill(['is_helper' => true, 'permissions' => []])->save();
        $person->setQuota([
            ...array_fill_keys(array_filter(UserQuota::LIMITS, fn (string $name) => str_starts_with($name, 'max_')), 0),
            'enforcement_mode' => UserQuota::MODE_REPORT, 'over_bandwidth_action' => UserQuota::BANDWIDTH_NOTIFY, 'allow_forwarding' => false, 'allow_aliases' => false,
        ]);

        return $person;
    }

    /** @return array<string, list<mixed>> */
    private function rules(User $owner): array
    {
        return [
            'systems' => ['required', 'array', 'list', 'min:1'],
            'systems.*' => ['string', 'distinct', Rule::in(SiteShare::shareable($owner)->distinct()->pluck('site_owner')->all())],
            'permissions' => ['required', 'array', 'list', 'min:1'],
            'permissions.*' => ['string', 'distinct', Rule::in($this->grantable($owner))],
        ];
    }

    /** @return list<string> */
    private function grantable(User $owner): array
    {
        return array_values(array_intersect(SiteShare::permissionNames(), $owner->allPermissionNames()));
    }

    /**
     * Websites on the same system account can only be shared together.
     *
     * @param  Collection<int, Website>  $websites
     * @return list<array{key: string, domains: list<string>}>
     */
    private function systems(Collection $websites): array
    {
        return $websites->groupBy('site_owner')->map(fn (Collection $sites, string $key) => [
            'key' => $key,
            'domains' => $sites->sortBy(fn (Website $site) => in_array($site->type, ['alias', 'alis'], true))->pluck('domain')->values()->all(),
        ])->values()->all();
    }
}
