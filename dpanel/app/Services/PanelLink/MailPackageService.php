<?php

namespace App\Services\PanelLink;

use App\Http\Controllers\EmailController;
use App\Models\Mailbox;
use App\Models\MailboxAutoresponder;
use App\Models\MailDomain;
use App\Models\MailForwarder;
use App\Models\User;
use App\Models\Website;
use App\Services\Mail\Backend\MailBackend;
use App\Services\Mail\Backend\MailBackendException;
use App\Services\Mail\MailDnsRecords;
use App\Services\Mail\MailDnsZoneWriter;
use App\Support\MailPasswordHash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A domain's mail as a package for another dPanel: its mailboxes with their
 * password hash, quota, forwarding and automatic reply, its forwarders and
 * catch-all, and all mail. dRust packs and unpacks the Maildirs
 * (/api/v1/mail-package), as each site's own system user.
 *
 * Only the hash travels, never the readable password this panel keeps for
 * its webmail. Mail programs go on with the same password; the webmail button
 * on the new panel works after the password is set there once.
 *
 * Package limits are not checked: an admin moves what is there already.
 */
class MailPackageService
{
    private const FORMAT = 1;

    public function __construct(private readonly MailBackend $mail) {}

    /** @return string a warning, or nothing */
    public function export(Website $website, string $path): string
    {
        $domain = strtolower((string) $website->domain);
        $mailboxes = Mailbox::query()->whereRaw('LOWER(domain) = ?', [$domain])->orderBy('email')->get();
        $replies = MailboxAutoresponder::query()->whereIn('mailbox_id', $mailboxes->modelKeys())->get()->keyBy('mailbox_id');
        foreach ($mailboxes as $mailbox) {
            if (trim((string) $mailbox->mail_home) === '' || trim((string) $mailbox->site_owner) === '') {
                throw new RuntimeException("{$mailbox->email} has no mail folder on record; run 'php artisan mail:migrate-dovecot-sql' on this panel first.");
            }
        }

        $data = $this->drust('pack', $path, [
            'manifest' => [
                'format' => self::FORMAT,
                'domain' => $domain,
                'mailboxes' => $mailboxes->map(fn (Mailbox $mailbox): array => [
                    'name' => strtolower((string) $mailbox->mailbox),
                    'password' => $this->hash((string) $mailbox->password),
                    'quota_mb' => (int) $mailbox->quota_mb,
                    'forwarding_to' => (string) $mailbox->forwarding_to,
                    'status' => (string) $mailbox->status,
                    'delivery_mode' => (string) ($mailbox->delivery_mode ?: Mailbox::MODE_LIVE),
                    'autoresponder' => $this->reply($replies->get($mailbox->id)),
                ])->all(),
                'forwarders' => MailForwarder::query()->where('domain', $domain)->orderBy('address')->get()
                    ->map(fn (MailForwarder $forwarder): array => $forwarder->only(['address', 'destinations', 'status']))->all(),
                'catch_all_to' => MailDomain::query()->where('domain', $domain)->value('catch_all_to'),
            ],
            'mailboxes' => $this->places($mailboxes),
        ]);
        $skipped = (int) ($data['skipped'] ?? 0);

        return $skipped > 0 ? "{$skipped} mail files of {$domain} could not be read and were left out." : '';
    }

    /**
     * Safe to run again: accounts are brought in line with the old server and
     * only mail that is not here yet is added.
     *
     * @return array{message: string, website_id: string, mailboxes: int, messages: int, warnings: list<string>}
     */
    public function import(User $actor, Website $website, string $path): array
    {
        $domain = strtolower((string) $website->domain);
        $manifest = (array) ($this->drust('manifest', $path)['manifest'] ?? []);
        if (($manifest['format'] ?? null) !== self::FORMAT || ($manifest['domain'] ?? null) !== $domain) {
            throw new RuntimeException("This is not a mail package of {$domain}.");
        }
        // As if the customer had made them: they see what `created_by` says is theirs.
        $owner = $website->assigned_user_id ? User::query()->find($website->assigned_user_id) : null;
        $ownership = ['created_by' => $owner?->id ?? $actor->id, 'assigned_reseller_id' => $website->assigned_reseller_id];

        $warnings = [];
        $mailboxes = collect();
        foreach ((array) ($manifest['mailboxes'] ?? []) as $account) {
            $mailbox = $this->account($domain, (array) $account, $ownership + ['plan_id' => $owner?->package_id]);
            $mailboxes->push($mailbox);
            try {
                $this->autoresponder($mailbox, is_array($account['autoresponder'] ?? null) ? $account['autoresponder'] : null);
            } catch (MailBackendException $e) {
                $warnings[] = "The automatic reply of {$mailbox->email} was not set: {$e->getMessage()}";
            }
        }
        foreach ((array) ($manifest['forwarders'] ?? []) as $forwarder) {
            $this->forwarder($domain, (array) $forwarder, $ownership);
        }

        $messages = $mailboxes->isEmpty() ? 0 : (int) ($this->drust('unpack', $path, ['mailboxes' => $this->places($mailboxes)])['messages'] ?? 0);

        $prepared = $this->mail->ensureDomain($domain);
        if (! $prepared['ok']) {
            array_push($warnings, ...$prepared['messages']);
        }
        $catchAll = strtolower(trim((string) ($manifest['catch_all_to'] ?? '')));
        if ($catchAll !== '' && filter_var($catchAll, FILTER_VALIDATE_EMAIL) !== false) {
            $this->mail->setCatchAll(MailDomain::query()->firstOrCreate(['domain' => $domain]), $catchAll);
        }
        $this->publishDkim($actor, $domain);

        return [
            'website_id' => (string) $website->id,
            'mailboxes' => $mailboxes->count(),
            'messages' => $messages,
            'warnings' => $warnings,
            'message' => "{$domain}: {$mailboxes->count()} mailboxes copied, {$messages} messages added.",
        ];
    }

    /**
     * @param  array<string, mixed>  $account
     * @param  array<string, mixed>  $ownership
     */
    private function account(string $domain, array $account, array $ownership): Mailbox
    {
        $name = strtolower((string) ($account['name'] ?? ''));
        $password = (string) ($account['password'] ?? '');
        if (preg_match('/^[a-z0-9._-]{1,64}$/', $name) !== 1 || in_array($name, ['.', '..'], true)) {
            throw new RuntimeException("The mail package has a mailbox name that is not valid: {$name}");
        }
        if (strlen($password) > 255 || preg_match('/^(\{[A-Z0-9.-]+\})?\$[^\s]+$/i', $password) !== 1) {
            throw new RuntimeException("The password of {$name}@{$domain} in the mail package is not a hash this panel knows.");
        }
        $settings = [
            'password' => $password,
            'quota_mb' => max(1, (int) ($account['quota_mb'] ?? 1024)),
            'forwarding_to' => $this->addresses((string) ($account['forwarding_to'] ?? '')),
            'status' => mb_substr((string) ($account['status'] ?? 'active'), 0, 16) ?: 'active',
            'delivery_mode' => in_array($account['delivery_mode'] ?? null, Mailbox::DELIVERY_MODES, true) ? $account['delivery_mode'] : Mailbox::MODE_LIVE,
        ];

        $mailbox = Mailbox::query()->whereRaw('LOWER(email) = ?', ["{$name}@{$domain}"])->first();
        if ($mailbox instanceof Mailbox) {
            // The readable copy belongs to the old hash; mail:repair-dovecot-auth would put that back.
            if ((string) $mailbox->password !== $password) {
                $settings['client_password'] = null;
            }
            $mailbox->forceFill($settings)->save();
            $this->mail->ensureMailbox($mailbox);

            return $mailbox;
        }

        $mailbox = Mailbox::query()->create([
            'id' => (string) Str::uuid(),
            'domain' => $domain,
            'mailbox' => $name,
            'email' => "{$name}@{$domain}",
            ...$settings,
            ...app(EmailController::class)->storageAttributes($domain, $name),
            ...$ownership,
        ]);
        try {
            $this->mail->ensureMailbox($mailbox);
        } catch (MailBackendException $e) {
            $mailbox->delete();
            throw new RuntimeException("{$name}@{$domain} was not created: {$e->getMessage()}", 0, $e);
        }

        return $mailbox;
    }

    /** @param array<string, mixed>|null $reply */
    private function autoresponder(Mailbox $mailbox, ?array $reply): void
    {
        if ($reply === null) {
            return;
        }
        $row = MailboxAutoresponder::query()->firstOrNew(['mailbox_id' => $mailbox->id]);
        $row->fill([
            'enabled' => (bool) ($reply['enabled'] ?? false),
            'subject' => mb_substr(str_replace(["\r", "\n"], ' ', (string) ($reply['subject'] ?? '')), 0, 200),
            'body' => mb_substr((string) ($reply['body'] ?? ''), 0, 10000),
            'interval_days' => max(1, min(30, (int) ($reply['interval_days'] ?? 1))),
            'starts_on' => $reply['starts_on'] ?? null,
            'ends_on' => $reply['ends_on'] ?? null,
        ]);
        if ($row->enabled) {
            $this->mail->setAutoresponder($mailbox, $row->data());
        }
        $row->save();
    }

    /**
     * @param  array<string, mixed>  $forwarder
     * @param  array<string, mixed>  $ownership
     */
    private function forwarder(string $domain, array $forwarder, array $ownership): void
    {
        $address = strtolower((string) ($forwarder['address'] ?? ''));
        $destinations = $this->addresses((string) ($forwarder['destinations'] ?? ''));
        if (! str_ends_with($address, '@'.$domain) || filter_var($address, FILTER_VALIDATE_EMAIL) === false || $destinations === '') {
            throw new RuntimeException("The mail package has a forwarder that is not valid: {$address}");
        }
        $row = MailForwarder::query()->firstOrNew(['address' => $address]);
        $row->fill(['domain' => $domain, 'destinations' => $destinations, 'status' => ($forwarder['status'] ?? 'active') === 'active' ? 'active' : 'disabled']);
        if (! $row->exists) {
            $row->fill($ownership);
        }
        $row->save();
        $this->mail->ensureForwarder($row);
    }

    /** This server signs with its own key, so its zone must hold that key. */
    private function publishDkim(User $actor, string $domain): void
    {
        $writer = app(MailDnsZoneWriter::class);
        $zone = $writer->zoneFor($actor, $domain);
        $mailDomain = MailDomain::query()->where('domain', $domain)->first();
        $key = preg_replace('/\s+/', '', (string) $mailDomain?->dkim_public_key);
        if ($zone === null || $key === '') {
            return;
        }
        $selector = (string) ($mailDomain->dkim_selector ?: 'default');
        $records = array_filter(
            app(MailDnsRecords::class)->records($domain, $selector, $key),
            fn (array $record) => $record['name'] === $selector.'._domainkey',
        );
        $writer->apply($zone, $domain, array_values($records));
    }

    /** Old rows may hold a readable password, which must not leave this panel. */
    private function hash(string $stored): string
    {
        if (str_starts_with($stored, '{PLAIN}')) {
            return MailPasswordHash::make(substr($stored, 7));
        }

        return MailPasswordHash::isHash($stored) ? $stored : MailPasswordHash::make($stored);
    }

    /** @return array<string, mixed>|null */
    private function reply(?MailboxAutoresponder $reply): ?array
    {
        return $reply === null ? null : [
            'enabled' => $reply->enabled,
            'subject' => (string) $reply->subject,
            'body' => (string) $reply->body,
            'interval_days' => (int) $reply->interval_days,
            'starts_on' => $reply->starts_on?->format('Y-m-d'),
            'ends_on' => $reply->ends_on?->format('Y-m-d'),
        ];
    }

    private function addresses(string $list): string
    {
        return collect(explode(',', $list))->map(fn ($address) => strtolower(trim($address)))
            ->filter(fn ($address) => filter_var($address, FILTER_VALIDATE_EMAIL) !== false)->unique()->implode(',');
    }

    /**
     * @param  iterable<Mailbox>  $mailboxes
     * @return list<array{name: string, mail_home: string, site_owner: string}>
     */
    private function places(iterable $mailboxes): array
    {
        return collect($mailboxes)->map(fn (Mailbox $mailbox): array => [
            'name' => strtolower((string) $mailbox->mailbox),
            'mail_home' => (string) $mailbox->mail_home,
            'site_owner' => (string) $mailbox->site_owner,
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function drust(string $action, string $path, array $payload = []): array
    {
        // Gigabytes of mail take a while; the job around this may run an hour.
        $request = Http::acceptJson()->asJson()->timeout(3500);
        $token = trim((string) config('dpanel.execution_api_token', ''));
        if ($token !== '') {
            $request = $request->withToken($token);
        }
        $response = $request->post(rtrim((string) config('dpanel.execution_api_base_url'), '/').'/api/v1/mail-package', ['action' => $action, 'archive' => $path] + $payload);
        if ($response->status() === 404) {
            throw new RuntimeException('dRust on this server is too old to copy mail; update it first.');
        }
        $json = (array) $response->json();
        if (! $response->successful() || ! ($json['success'] ?? false)) {
            throw new RuntimeException('Mail package: '.($json['message'] ?? ($response->body() ?: 'dRust did not answer.')));
        }

        return (array) ($json['data'] ?? []);
    }
}
