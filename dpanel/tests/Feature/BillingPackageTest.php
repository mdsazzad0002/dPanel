<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateWhmcsRequest;
use App\Models\PackagePlan;
use App\Models\User;
use App\Models\UserQuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingPackageTest extends TestCase
{
    use RefreshDatabase;

    private const LIMITS = [
        'slug' => 'billing_ab12', 'name' => 'Basic', 'max_storage_mb' => 5120, 'max_mailboxes' => 5, 'max_websites' => 1, 'max_databases' => 2, 'max_bandwidth_gb' => 100,
        'max_emails_per_hour' => 50, 'max_emails_per_day' => 0, 'max_cpu_percent' => 100, 'max_memory_mb' => 512, 'max_processes' => 0,
        'enforcement_mode' => 'enforce', 'over_bandwidth_action' => 'notify',
    ];

    private function savePlan(array $changes = [])
    {
        return $this->withoutMiddleware(AuthenticateWhmcsRequest::class)->postJson('/api/whmcs/v1/plans/save', [...self::LIMITS, ...$changes]);
    }

    public function test_a_plan_sets_the_quota_of_its_accounts_and_a_change_follows(): void
    {
        $this->savePlan()->assertOk()->assertJsonPath('plan.max_storage_mb', 5120);
        $plan = PackagePlan::query()->where('slug', 'billing_ab12')->sole();
        $this->withoutMiddleware(AuthenticateWhmcsRequest::class)
            ->postJson('/api/whmcs/v1/provision', ['external_id' => 'svc-1', 'name' => 'C', 'email' => 'c@example.com', 'plan_slug' => 'billing_ab12'])
            ->assertOk()->assertJsonPath('account.plan_slug', 'billing_ab12');
        $user = User::query()->where('email', 'c@example.com')->sole();
        $limits = array_diff_key(self::LIMITS, ['slug' => 0, 'name' => 0]);
        $this->assertEquals([...$limits, 'allow_forwarding' => true, 'allow_aliases' => false], $user->quota->only(UserQuota::LIMITS));
        $other = User::factory()->create();
        $other->setQuota(['max_storage_mb' => 7]);

        $this->savePlan(['name' => 'Basic 2', 'max_storage_mb' => 9000])->assertOk()->assertJsonPath('plan.id', $plan->id);

        $this->assertSame('Basic 2', $plan->fresh()->name);
        $this->assertSame(9000, $user->fresh()->quota->max_storage_mb);
        $this->assertSame(7, $other->fresh()->quota->max_storage_mb);
        $this->assertSame(2, UserQuota::query()->count());

        $this->savePlan(['slug' => 'billing_big', 'name' => 'Big', 'max_websites' => 20])->assertOk();
        $this->withoutMiddleware(AuthenticateWhmcsRequest::class)
            ->postJson('/api/whmcs/v1/account/change-plan', ['external_id' => 'svc-1', 'plan_slug' => 'billing_big'])
            ->assertOk()->assertJsonPath('account.plan_slug', 'billing_big');
        $this->assertSame(20, $user->fresh()->quota->max_websites);
    }

    public function test_billing_cannot_use_another_slug(): void
    {
        foreach (['starter', 'billing-basic', 'billing_', 'billing_a-b'] as $slug) {
            $this->savePlan(['slug' => $slug])->assertStatus(422);
        }
        $this->savePlan(['max_storage_mb' => 0])->assertStatus(422);
    }

    public function test_the_signature_is_needed(): void
    {
        config(['whmcs.secret' => '']);
        $this->postJson('/api/whmcs/v1/plans/save', self::LIMITS)->assertStatus(503);
        $this->assertFalse(PackagePlan::query()->where('slug', 'billing_ab12')->exists());
    }
}
