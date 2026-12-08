<?php

namespace Tests\Feature\PanelLink;

use App\Jobs\BuildPanelPackageJob;
use App\Models\DnsZone;
use App\Models\IpAddress;
use App\Models\Mailbox;
use App\Models\MailboxAutoresponder;
use App\Models\MailDomain;
use App\Models\MailForwarder;
use App\Models\User;
use App\Services\Dns\DnsRecordService;
use App\Services\Mail\Backend\MailBackend;
use App\Services\Mail\MailDnsRecords;
use App\Services\PanelLink\DnsPackageService;
use App\Services\PanelLink\MailPackageService;
use App\Services\PanelLink\PanelPackageImporter;
use App\Services\PanelLink\PanelPackageStore;
use App\Support\MailPasswordHash;
use App\Support\Platform\ProcessIdentity;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use RuntimeException;
use Tests\Feature\PublicApi\PublicApiTestCase;

/** The `mail` and `dns` packages of the dPanel ⇄ dPanel migration API. */
class MailAndDnsPackageTest extends PublicApiTestCase
{
    private string $storageRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storageRoot = sys_get_temp_dir().'/dpanel-test-storage-'.bin2hex(random_bytes(6));
        foreach (['app', 'framework/views', 'framework/cache/data', 'logs'] as $directory) {
            File::ensureDirectoryExists($this->storageRoot.'/'.$directory);
        }
        $this->app->useStoragePath($this->storageRoot);
        config(['view.compiled' => $this->storageRoot.'/framework/views', 'dpanel.execution_api_base_url' => 'http://drust.test', 'dpanel.execution_api_token' => 'secret']);
        $this->seed(RolePermissionSeeder::class);
        $this->app->instance(ProcessIdentity::class, new class extends ProcessIdentity
        {
            public function account(string $name): ?array
            {
                return ['name' => $name, 'uid' => 1500, 'gid' => 1500];
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storageRoot);
        parent::tearDown();
    }

    public function test_the_inventory_says_which_domains_have_mail_and_lists_the_zones(): void
    {
        $owner = $this->user();
        foreach (['shop.test', 'forward.test', 'plain.test'] as $domain) {
            $this->website($owner, $domain);
        }
        $this->mailbox('info@shop.test', $owner);
        MailForwarder::query()->create(['address' => 'a@forward.test', 'domain' => 'forward.test', 'destinations' => 'x@else.test']);
        $this->zone($owner, 'parked.test');
        $plain = $this->token($this->user('admin'), ['migration:read']);

        $this->assertContains('mail', $this->api($plain, 'GET', '/migration/handshake')->json('data.kinds'));
        $inventory = $this->api($plain, 'GET', '/migration/inventory')->assertOk()->json('data');

        $this->assertSame(['forward.test' => true, 'plain.test' => false, 'shop.test' => true], array_column($inventory['websites'], 'has_mail', 'domain'));
        $this->assertSame([['domain' => 'parked.test', 'owner_id' => $owner->id]], $inventory['dns_zones']);
    }

    public function test_a_mail_export_hands_drust_the_accounts_with_hashes_only(): void
    {
        Queue::fake();
        $owner = $this->user();
        $this->website($owner, 'shop.test');
        $hash = MailPasswordHash::make('secret-1');
        $info = $this->mailbox('info@shop.test', $owner, ['password' => $hash, 'client_password' => 'secret-1', 'forwarding_to' => 'me@else.test', 'quota_mb' => 700]);
        $this->mailbox('old@shop.test', $owner, ['password' => '{PLAIN}readable-1']);
        $this->mailbox('info@theirs.test', $owner);
        MailboxAutoresponder::query()->create(['mailbox_id' => $info->id, 'enabled' => true, 'subject' => 'Away', 'body' => 'Back soon', 'interval_days' => 2, 'starts_on' => '2026-12-01']);
        MailForwarder::query()->create(['address' => 'sales@shop.test', 'domain' => 'shop.test', 'destinations' => 'x@else.test', 'status' => 'active']);
        MailDomain::query()->create(['domain' => 'shop.test', 'catch_all_to' => 'info@shop.test']);
        Http::fake(function (Request $request) {
            File::put($request['archive'], 'package');

            return Http::response(['success' => true, 'data' => ['messages' => 4, 'skipped' => 1]]);
        });

        $id = $this->api($this->token($this->user('admin'), ['migration:read']), 'POST', '/migration/exports', ['kind' => 'mail', 'domain' => 'shop.test'])->assertStatus(202)->json('data.id');
        $this->app->call([new BuildPanelPackageJob($id), 'handle']);

        $meta = app(PanelPackageStore::class)->find($id);
        $this->assertSame('ready', $meta['status'], $meta['message'] ?? '');
        $this->assertStringContainsString('1 mail files', $meta['warning']);
        Http::assertSent(function (Request $request) use ($hash) {
            [$info, $old] = $request['manifest']['mailboxes'];
            $this->assertSame('pack', $request['action']);
            $this->assertStringNotContainsString('secret-1', $request->body());
            $this->assertStringNotContainsString('readable-1', $request->body());
            $this->assertSame([$hash, 700, 'me@else.test', '2026-12-01'], [$info['password'], $info['quota_mb'], $info['forwarding_to'], $info['autoresponder']['starts_on']]);
            $this->assertTrue(MailPasswordHash::verify('readable-1', $old['password']));
            $this->assertSame('sales@shop.test', $request['manifest']['forwarders'][0]['address']);
            $this->assertSame('info@shop.test', $request['manifest']['catch_all_to']);
            $this->assertSame(['info', 'old'], array_column($request['mailboxes'], 'name'));

            return $request->hasHeader('Authorization', 'Bearer secret') && str_ends_with($request->url(), '/api/v1/mail-package');
        });
    }

    public function test_a_mail_package_makes_the_customers_mailboxes_and_can_be_imported_again(): void
    {
        $owner = $this->user();
        $website = $this->website($owner, 'shop.test', ['site_owner' => 'shop']);
        $admin = $this->user('admin');
        $mail = $this->mailBackend();
        $mail->shouldReceive('setAutoresponder')->once();
        $hash = MailPasswordHash::make('secret-1');
        $manifest = ['format' => 1, 'domain' => 'shop.test', 'catch_all_to' => 'info@shop.test',
            'mailboxes' => [['name' => 'info', 'password' => $hash, 'quota_mb' => 700, 'forwarding_to' => 'me@else.test', 'status' => 'active', 'delivery_mode' => 'live',
                'autoresponder' => ['enabled' => true, 'subject' => 'Away', 'body' => 'Back soon', 'interval_days' => 2]]],
            'forwarders' => [['address' => 'sales@shop.test', 'destinations' => 'x@else.test', 'status' => 'active']]];
        $this->drustHolds($manifest);

        $result = app(PanelPackageImporter::class)->import($admin, 'mail', '/package.tar.gz', ['domain' => 'shop.test']);

        $this->assertSame([1, 4, []], [$result['mailboxes'], $result['messages'], $result['warnings']]);
        $mailbox = Mailbox::query()->sole();
        $this->assertSame([$hash, null, 700, 'me@else.test'], [$mailbox->password, $mailbox->client_password, (int) $mailbox->quota_mb, $mailbox->forwarding_to]);
        $this->assertSame($owner->id, (int) $mailbox->created_by);
        $this->assertSame(1500, (int) $mailbox->mail_uid);
        $this->assertStringEndsWith('/mail/shop.test/info/Maildir', $mailbox->mail_home);
        $this->assertSame($owner->id, (int) MailForwarder::query()->sole()->created_by);
        Http::assertSent(fn (Request $request) => $request['action'] === 'unpack' && $request['mailboxes'] === [['name' => 'info', 'mail_home' => $mailbox->mail_home, 'site_owner' => 'shop']]);

        // The customer changed the password on the old server meanwhile.
        $mailbox->forceFill(['client_password' => 'secret-1'])->save();
        $manifest['mailboxes'][0]['password'] = $newer = MailPasswordHash::make('secret-2');
        $manifest['mailboxes'][0]['autoresponder'] = null;
        $this->drustHolds($manifest);
        app(MailPackageService::class)->import($admin, $website, '/package.tar.gz');

        $this->assertSame([$newer, null], [Mailbox::query()->sole()->password, Mailbox::query()->sole()->client_password]);
        $this->assertSame(1, MailForwarder::query()->count());
    }

    public function test_a_mail_package_of_another_domain_or_with_a_readable_password_is_refused(): void
    {
        $website = $this->website($this->user(), 'shop.test');
        $this->mailBackend();
        $account = ['name' => 'info', 'password' => 'readable', 'quota_mb' => 1];
        foreach ([['format' => 1, 'domain' => 'theirs.test'], ['format' => 1, 'domain' => 'shop.test', 'mailboxes' => [$account]], ['format' => 1, 'domain' => 'shop.test', 'mailboxes' => [['name' => '../x'] + $account]]] as $manifest) {
            $this->drustHolds($manifest);
            try {
                app(MailPackageService::class)->import($this->user('admin'), $website, '/package.tar.gz');
                $this->fail('It was imported.');
            } catch (RuntimeException) {
                $this->assertSame(0, Mailbox::query()->count());
            }
        }
    }

    public function test_a_mail_upload_needs_the_website_but_a_dns_upload_does_not(): void
    {
        $plain = $this->token($this->user('admin'), ['migration:write']);
        $upload = ['size' => 5, 'total' => 1, 'sha256' => str_repeat('a', 64), 'site' => ['domain' => 'shop.test']];

        $this->api($plain, 'POST', '/migration/uploads', ['kind' => 'mail'] + $upload)->assertUnprocessable();
        $this->api($plain, 'POST', '/migration/uploads', ['kind' => 'dns'] + $upload)->assertCreated();
    }

    public function test_a_zone_moves_with_this_servers_addresses_and_names_in_it(): void
    {
        $owner = $this->user();
        $admin = $this->user('admin');
        $this->serverIs('198.51.100.1', 'old.host.test');
        $zone = $this->zone($owner, 'shop.test');
        MailDomain::query()->create(['domain' => 'shop.test', 'dkim_selector' => 'default', 'dkim_public_key' => 'OLDKEY']);
        foreach ([
            ['A', '@', '198.51.100.1'], ['CNAME', 'www', 'shop.test'], ['A', 'crm', '203.0.113.50'],
            ['MX', '@', 'old.host.test', 10], ['NS', '@', 'ns1.old.test'], ['TXT', '@', 'google-site-verification=abc'],
            ['TXT', '@', 'v=spf1 ip4:198.51.100.1 include:_spf.google.com ~all'],
            ['TXT', 'default._domainkey', 'v=DKIM1; k=rsa; p=OLDKEY'], ['TXT', 'google._domainkey', 'v=DKIM1; k=rsa; p=GOOGLE'],
        ] as $record) {
            $this->record($zone, ...$record);
        }
        $path = $this->storageRoot.'/package.json';
        $this->assertSame('', app(DnsPackageService::class)->export($zone, $path));

        // The same database plays the new server, without the zone.
        $this->dropZone($zone);
        $this->serverIs('192.0.2.9', 'new.host.test');
        $result = app(PanelPackageImporter::class)->import($admin, 'dns', $path, ['domain' => 'shop.test', 'owner_email' => $owner->email]);

        $this->assertSame([], $result['warnings']);
        $this->assertSame([
            '@ A 192.0.2.9', '@ MX new.host.test', '@ TXT google-site-verification=abc', '@ TXT v=spf1 ip4:192.0.2.9 include:_spf.google.com ~all',
            'crm A 203.0.113.50', 'google._domainkey TXT v=DKIM1; k=rsa; p=GOOGLE', 'www CNAME shop.test',
        ], $this->records('shop.test'));
        $made = DnsZone::query()->where('domain', 'shop.test')->sole();
        $this->assertSame($owner->id, (int) $made->owner_user_id);

        // A second copy brings back nothing that was changed here.
        $mx = collect(app(DnsRecordService::class)->list($made->powerdns_domain_id))->firstWhere('type', 'MX');
        app(DnsRecordService::class)->update($mx['id'], $made->powerdns_domain_id, $made->powerdns_domain_id, 'shop.test', ['content' => 'mx.else.test'] + $mx);
        $again = app(DnsPackageService::class)->import($admin, $owner, $path, ['domain' => 'shop.test']);
        $this->assertSame(0, $again['added']);
        $this->assertContains('@ MX mx.else.test', $this->records('shop.test'));
    }

    public function test_a_zone_of_another_account_is_not_filled_and_dnssec_is_warned_about(): void
    {
        $this->serverIs('198.51.100.1', 'old.host.test');
        $zone = $this->zone($this->user(), 'shop.test');
        $zone->forceFill(['dnssec_enabled' => true])->save();
        $path = $this->storageRoot.'/package.json';
        $this->assertStringContainsString('DS record', app(DnsPackageService::class)->export($zone, $path));

        $this->expectExceptionMessage('belongs to another account');
        app(DnsPackageService::class)->import($this->user('admin'), $this->user(), $path, ['domain' => 'shop.test']);
    }

    /** @param array<string, mixed> $attributes */
    private function mailbox(string $email, User $owner, array $attributes = []): Mailbox
    {
        [$local, $domain] = explode('@', $email);

        return Mailbox::query()->create($attributes + [
            'id' => (string) Str::uuid(), 'domain' => $domain, 'mailbox' => $local, 'email' => $email, 'password' => MailPasswordHash::make('x'),
            'quota_mb' => 100, 'status' => 'active', 'created_by' => $owner->id, 'site_owner' => 'shop', 'mail_home' => "/home/shop/mail/{$domain}/{$local}/Maildir",
        ]);
    }

    private function mailBackend(): MockInterface
    {
        $mail = $this->mock(MailBackend::class);
        $mail->shouldReceive('ensureMailbox', 'ensureForwarder', 'setCatchAll');
        $mail->shouldReceive('ensureDomain')->andReturn(['ok' => true, 'messages' => []]);

        return $mail;
    }

    /** @param array<string, mixed> $manifest */
    private function drustHolds(array $manifest): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(fn (Request $request) => Http::response(['success' => true, 'data' => $request['action'] === 'manifest' ? ['manifest' => $manifest] : ['messages' => 4]]));
    }

    private function serverIs(string $ip, string $mailHost): void
    {
        config(['dpanel.mail.server_ip' => $ip, 'app.url' => "https://{$mailHost}"]);
        IpAddress::query()->delete();
        IpAddress::query()->create(['address' => $ip, 'mode' => 'shared', 'is_main' => true]);
        $this->partialMock(MailDnsRecords::class, function (MockInterface $mock) use ($ip, $mailHost): void {
            $mock->shouldReceive('forDomain')->andReturnSelf();
            $mock->shouldReceive('mailHost')->andReturn($mailHost);
            $mock->shouldReceive('serverIp')->andReturn($ip);
            $mock->shouldReceive('serverIpv6')->andReturn('');
        });
        $this->app->forgetInstance(DnsPackageService::class);
    }

    private function zone(User $owner, string $domain): DnsZone
    {
        $id = DB::table('domains')->insertGetId(['name' => $domain, 'type' => 'NATIVE']);
        DB::table('records')->insert(['domain_id' => $id, 'name' => $domain, 'type' => 'SOA', 'ttl' => 3600, 'disabled' => 0, 'content' => "ns1.panel.test hostmaster.{$domain} 2026010101 3600 600 1209600 3600"]);

        return DnsZone::query()->create(['id' => (string) Str::uuid(), 'domain' => $domain, 'powerdns_domain_id' => $id, 'owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id, 'status' => 'active']);
    }

    private function record(DnsZone $zone, string $type, string $name, string $content, ?int $priority = null): void
    {
        app(DnsRecordService::class)->add($zone->powerdns_domain_id, $zone->domain, ['type' => $type, 'name' => $name, 'content' => $content, 'ttl' => 300, 'priority' => $priority, 'status' => 'active']);
    }

    private function dropZone(DnsZone $zone): void
    {
        DB::table('records')->where('domain_id', $zone->powerdns_domain_id)->delete();
        DB::table('domains')->where('id', $zone->powerdns_domain_id)->delete();
        DB::table('dns_records')->where('dns_zone_id', $zone->id)->delete();
        $zone->delete();
    }

    /** @return list<string> */
    private function records(string $domain): array
    {
        $zone = DnsZone::query()->where('domain', $domain)->sole();

        return collect(app(DnsRecordService::class)->list($zone->powerdns_domain_id))->where('type', '!=', 'NS')
            ->map(fn (array $row) => DnsRecordService::relativeName($row['name'], $domain).' '.$row['type'].' '.trim($row['content'], '"'))->sort()->values()->all();
    }
}
