<?php

namespace Tests\Unit;

use App\Services\Redis\WebsiteRedisAcl;
use App\Services\Redis\WebsiteRedisExplorer;
use Illuminate\Support\Facades\Redis;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class WebsiteRedisAclTest extends TestCase
{
    /** @var array{id:string,domain:string} */
    private array $website = ['id' => '7', 'domain' => 'Shop.Example.com'];

    private function acl(): WebsiteRedisAcl
    {
        return new WebsiteRedisAcl($this->app->make(WebsiteRedisExplorer::class));
    }

    /** The connection the service is expected to talk to. */
    private function connection(): Mockery\MockInterface
    {
        $connection = Mockery::mock();
        Redis::shouldReceive('connection')->andReturn($connection);

        return $connection;
    }

    public function test_the_user_name_is_the_key_prefix_without_its_separator(): void
    {
        $this->assertSame('sp_shop_example_com_7', $this->acl()->usernameFor($this->website));
    }

    public function test_provisioning_limits_the_user_to_its_own_keys_and_channels(): void
    {
        $captured = null;
        $this->connection()->shouldReceive('command')
            ->once()
            ->with('acl', Mockery::capture($captured))
            ->andReturn(true);

        $result = $this->acl()->provision($this->website);

        $this->assertSame('sp_shop_example_com_7', $result['username']);
        $this->assertSame(48, strlen($result['password']));

        $this->assertSame('setuser', $captured[0]);
        $this->assertSame('sp_shop_example_com_7', $captured[1]);
        // reset first, so reapplying cannot leave an older, wider rule in place.
        $this->assertSame('reset', $captured[2]);
        $this->assertContains('on', $captured);
        $this->assertContains('>'.$result['password'], $captured);
        $this->assertContains('~sp_shop_example_com_7_*', $captured);
        $this->assertContains('resetchannels', $captured);
        $this->assertContains('&sp_shop_example_com_7_*', $captured);
        // FLUSHDB and KEYS would reach every other website in the database.
        $this->assertContains('-@dangerous', $captured);
        $this->assertContains('-@admin', $captured);
    }

    public function test_each_apply_issues_a_different_password(): void
    {
        $this->connection()->shouldReceive('command')->twice()->andReturn(true);
        $acl = $this->acl();

        $this->assertNotSame(
            $acl->provision($this->website)['password'],
            $acl->provision($this->website)['password'],
        );
    }

    public function test_a_refused_user_is_reported_rather_than_silently_skipped(): void
    {
        $this->connection()->shouldReceive('command')
            ->with('acl', Mockery::on(fn (array $args) => $args[0] === 'setuser'))
            ->andThrow(new \Exception('NOPERM'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Redis refused the per-website user');
        $this->acl()->provision($this->website);
    }

    public function test_revoking_a_user_on_an_unreachable_redis_does_not_throw(): void
    {
        $this->connection()->shouldReceive('command')->andThrow(new \Exception('down'));

        $this->assertFalse($this->acl()->revoke($this->website));
    }

    public function test_only_frameworks_that_can_send_a_user_name_are_isolated(): void
    {
        $acl = $this->acl();

        $this->assertTrue($acl->supportsFramework('laravel'));
        $this->assertTrue($acl->supportsFramework('wordpress'));
        // Both take a password but no user name, so an ACL user would lock
        // them out of their own cache.
        $this->assertFalse($acl->supportsFramework('codeigniter3'));
        $this->assertFalse($acl->supportsFramework('codeigniter4'));
        $this->assertFalse($acl->supportsFramework('unknown'));
    }

    public function test_status_reports_a_redis_without_acl_support_as_unisolated(): void
    {
        $this->connection()->shouldReceive('command')->with('acl', ['whoami'])
            ->andThrow(new \Exception('unknown command ACL'));

        $status = $this->acl()->status($this->website, 'laravel');

        $this->assertFalse($status['supported']);
        $this->assertFalse($status['provisioned']);
        $this->assertTrue($status['framework_supported']);
    }

    public function test_status_reports_an_existing_user_as_isolated(): void
    {
        $connection = $this->connection();
        $connection->shouldReceive('command')->with('acl', ['whoami'])->andReturn('default');
        $connection->shouldReceive('command')->with('acl', ['getuser', 'sp_shop_example_com_7'])
            ->andReturn(['flags' => ['on']]);

        $status = $this->acl()->status($this->website, 'laravel');

        $this->assertTrue($status['supported']);
        $this->assertTrue($status['provisioned']);
        $this->assertSame('sp_shop_example_com_7', $status['username']);
    }

    public function test_status_reports_codeigniter_as_unsupported_by_its_framework(): void
    {
        $connection = $this->connection();
        $connection->shouldReceive('command')->with('acl', ['whoami'])->andReturn('default');
        $connection->shouldReceive('command')->with('acl', ['getuser', 'sp_shop_example_com_7'])
            ->andReturn(null);

        $status = $this->acl()->status($this->website, 'codeigniter4');

        $this->assertTrue($status['supported']);
        $this->assertFalse($status['framework_supported']);
        $this->assertFalse($status['provisioned']);
    }
}
