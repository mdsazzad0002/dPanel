<?php

namespace App\Services\PanelLink;

use App\Http\Controllers\DnsController;
use App\Models\DnsZone;
use App\Models\IpAddress;
use App\Models\MailDomain;
use App\Models\MailIp;
use App\Models\User;
use App\Models\Website;
use App\Services\Dns\DnsRecordContent;
use App\Services\Dns\DnsRecordService;
use App\Services\Dns\DnsSecondaryServers;
use App\Services\Mail\MailDnsRecords;
use App\Services\Network\IpPool;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * A DNS zone as a package for another dPanel: its records, and which values
 * in them are this server's own (addresses, mail host). The receiving panel
 * puts its own values in their place, so the zone is right as soon as the
 * domain's nameservers change. The nameservers and SOA are never copied, and
 * neither is this server's DKIM key: the new server signs with its own.
 */
class DnsPackageService
{
    private const FORMAT = 1;

    /** Where a name can answer only one way, so what the new server has there wins as a whole. */
    private const SINGLE = ['A', 'AAAA', 'CNAME', 'MX'];

    public function __construct(
        private readonly DnsRecordService $records,
        private readonly DnsRecordContent $content,
        private readonly MailDnsRecords $mail,
        private readonly IpPool $pool,
    ) {}

    public function zone(User $actor, string $domain): ?DnsZone
    {
        return DnsZone::query()->visibleTo($actor)->whereNotNull('powerdns_domain_id')->where('domain', strtolower(trim($domain)))->first();
    }

    /** @return string a warning for whoever moves it, or nothing */
    public function export(DnsZone $zone, string $path): string
    {
        $domain = strtolower((string) $zone->domain);
        $backend = DB::table('domains')->where('id', $zone->powerdns_domain_id)->first();
        $secondary = strtoupper((string) ($backend->type ?? '')) === 'SLAVE';
        $mailDomain = MailDomain::query()->where('domain', $domain)->first();
        $selector = (string) ($mailDomain?->dkim_selector ?: config('dpanel.mail.dkim_selector', 'default') ?: 'default');

        File::put($path, json_encode([
            'format' => self::FORMAT,
            'domain' => $domain,
            'primaries' => $secondary ? (string) ($backend->master ?? '') : null,
            'records' => $secondary ? [] : array_map(fn (array $row): array => [
                'name' => DnsRecordService::relativeName($row['name'], $domain),
                'type' => $row['type'],
                'content' => $row['type'] === 'TXT' ? $this->content->unquoteTxt($row['content']) : $row['content'],
                'ttl' => $row['ttl'],
                'priority' => $row['priority'],
                'status' => $row['status'],
            ], $this->records->list((int) $zone->powerdns_domain_id)),
            'own' => [
                'ips' => $this->ownIps(),
                'mail_host' => $this->mail->forDomain($domain)->mailHost(),
                'panel_host' => $this->panelHost(),
                'spf' => $this->mail->forDomain($domain)->spf(),
                'dkim' => [$selector.'._domainkey', preg_replace('/\s+/', '', (string) $mailDomain?->dkim_public_key)],
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return $zone->dnssec_enabled
            ? "DNSSEC is on for {$domain}: remove its DS record at the registrar before the nameservers change, or the domain stops answering."
            : '';
    }

    /**
     * @param  array<string, mixed>  $site  domain, owner_email
     * @return array{message: string, added: int, warnings: list<string>}
     */
    public function import(User $actor, ?User $owner, string $path, array $site): array
    {
        $package = json_decode((string) File::get($path), true);
        $domain = strtolower(trim((string) ($site['domain'] ?? '')));
        if (! is_array($package) || ($package['format'] ?? null) !== self::FORMAT || ($package['domain'] ?? null) !== $domain || ! is_array($package['records'] ?? null)) {
            throw new RuntimeException('This is not a DNS package of '.$domain.'.');
        }
        $website = Website::query()->visibleTo($actor)->where('domain', $domain)->first();
        $primaries = is_string($package['primaries'] ?? null) ? $package['primaries'] : '';
        $zone = $this->targetZone($actor, $website, $owner, $domain, $primaries);
        if ($primaries !== '') {
            return [
                'message' => "{$domain} is a secondary zone here too.",
                'added' => 0,
                'warnings' => ["{$domain} copies its records from {$primaries}: allow this server to transfer the zone there."],
            ];
        }

        $warnings = [];
        $incoming = $this->translate($package, $website, $domain, $warnings);
        $added = $this->add($zone, $domain, $incoming, $warnings);

        return ['message' => "{$domain}: {$added} DNS records added.", 'added' => $added, 'warnings' => $warnings];
    }

    private function targetZone(User $actor, ?Website $website, ?User $owner, string $domain, string $primaries): DnsZone
    {
        $ownerId = $website?->assigned_user_id ?? $owner?->id;
        $zone = DnsZone::query()->where('domain', $domain)->whereNotNull('powerdns_domain_id')->first();
        if ($zone instanceof DnsZone) {
            if ($ownerId !== null && (int) $zone->owner_user_id !== (int) $ownerId) {
                throw new RuntimeException("{$domain} already has a DNS zone here that belongs to another account.");
            }

            return $zone;
        }
        if ($ownerId === null) {
            throw new RuntimeException("{$domain} has no owner on this panel: copy its website first, or make the user.");
        }
        // Left by "manage DNS" on a website whose nameservers were elsewhere: a row without a zone behind it.
        $empty = DnsZone::query()->where('domain', $domain)->whereNull('powerdns_domain_id')->pluck('id');
        DB::table('dns_records')->whereIn('dns_zone_id', $empty)->delete();
        DnsZone::query()->whereIn('id', $empty)->delete();

        $addresses = array_map(fn (string $address) => DnsSecondaryServers::normalize($address), preg_split('/[\s,;]+/', $primaries, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        if (in_array(null, $addresses, true)) {
            throw new RuntimeException("The primary servers of {$domain} are not valid addresses.");
        }
        $request = new Request;
        $request->setUserResolver(fn () => $actor);
        app(DnsController::class)->createZone($request, $domain, [
            'type' => $addresses === [] ? 'master' : 'slave', 'primary' => $addresses === [] ? null : implode(',', $addresses), 'email' => null,
            'refresh' => 3600, 'retry' => 600, 'expire' => 1209600, 'minimum_ttl' => 3600, 'status' => 'active',
        ]);
        $zone = DnsZone::query()->where('domain', $domain)->whereNotNull('powerdns_domain_id')->first()
            ?? throw new RuntimeException("The DNS zone of {$domain} was not created.");
        $zone->forceFill(['owner_user_id' => $ownerId, 'assigned_user_id' => $ownerId])->save();

        return $zone;
    }

    /**
     * The other server's records with this server's addresses and names.
     *
     * @param  array<string, mixed>  $package
     * @param  list<string>  $warnings
     * @return list<array{type: string, name: string, content: string, ttl: int, priority: ?int, status: string}>
     */
    private function translate(array $package, ?Website $website, string $domain, array &$warnings): array
    {
        $own = (array) ($package['own'] ?? []);
        $oldIps = array_values(array_filter((array) ($own['ips'] ?? []), fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false));
        $new = $this->addressesFor($website);
        $mail = $this->mail->forDomain($domain);
        $hosts = [];
        foreach ([[$own['panel_host'] ?? '', $this->panelHost()], [$own['mail_host'] ?? '', $mail->mailHost()]] as [$old, $host]) {
            $old = strtolower((string) $old);
            // A name inside this zone moves with its own address record.
            if ($old !== '' && $old !== $domain && ! str_ends_with($old, '.'.$domain)) {
                $hosts[$old] = $host;
            }
        }
        [$dkimName, $dkimKey] = array_pad(array_map('strval', array_values((array) ($own['dkim'] ?? []))), 2, '');

        $records = [];
        foreach ($package['records'] as $record) {
            $type = strtoupper((string) ($record['type'] ?? ''));
            $name = strtolower((string) ($record['name'] ?? '@'));
            $content = (string) ($record['content'] ?? '');
            if ($type === 'SOA' || ($type === 'NS' && $name === '@')) {
                continue;
            }
            if ($type === 'TXT' && $dkimKey !== '' && $name === $dkimName && str_contains((string) preg_replace('/\s+/', '', $content), 'p='.$dkimKey)) {
                continue;
            }
            if (in_array($type, ['A', 'AAAA'], true) && in_array($content, $oldIps, true)) {
                $content = $new[$type === 'A' ? 4 : 6];
                if ($content === '') {
                    $warnings[] = "{$type} {$name} was not copied: this server has no public ".($type === 'A' ? 'IPv4' : 'IPv6').' address that it knows of.';

                    continue;
                }
            }
            $host = strtolower(rtrim($content, '.'));
            if (in_array($type, ['MX', 'CNAME'], true) && array_key_exists($host, $hosts)) {
                $content = $hosts[$host];
                if ($content === '') {
                    $warnings[] = "{$type} {$name} was not copied: it named the old server, and this server has no mail host name yet.";

                    continue;
                }
            }
            if ($type === 'TXT' && $this->isSpf($content)) {
                $content = $content === ($own['spf'] ?? null) ? $mail->spf() : $this->translateSpf($content, $oldIps, $new, $hosts);
            }
            $row = [
                'type' => $type, 'name' => $name, 'content' => $content,
                'ttl' => max(60, min(86400, (int) ($record['ttl'] ?? 3600))),
                'priority' => isset($record['priority']) ? (int) $record['priority'] : null,
                'status' => ($record['status'] ?? 'active') === 'disabled' ? 'disabled' : 'active',
            ];
            $records[implode('|', [$type, $name, $content, $row['priority']])] = $row;
        }

        return array_values($records);
    }

    /**
     * @param  list<string>  $oldIps
     * @param  array{4: string, 6: string}  $new
     * @param  array<string, string>  $hosts
     */
    private function translateSpf(string $content, array $oldIps, array $new, array $hosts): string
    {
        $parts = [];
        foreach (preg_split('/\s+/', trim($content)) ?: [] as $part) {
            if (preg_match('/^([+?~-]?)(ip4|ip6):(.+)$/i', $part, $match) === 1 && in_array($match[3], $oldIps, true)) {
                $address = $new[strtolower($match[2]) === 'ip4' ? 4 : 6];
                $part = $address === '' ? '' : "{$match[1]}{$match[2]}:{$address}";
            } elseif (preg_match('/^([+?~-]?a:)(.+)$/i', $part, $match) === 1 && ($hosts[strtolower($match[2])] ?? '') !== '') {
                $part = $match[1].$hosts[strtolower($match[2])];
            }
            if ($part !== '' && ! in_array($part, $parts, true)) {
                $parts[] = $part;
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Adds what is missing, so a second copy changes nothing that is here.
     * A set this server filled itself (its own MX, SPF or DKIM) stays as it is.
     *
     * @param  list<array{type: string, name: string, content: string, ttl: int, priority: ?int, status: string}>  $incoming
     * @param  list<string>  $warnings
     */
    private function add(DnsZone $zone, string $domain, array $incoming, array &$warnings): int
    {
        $here = [];
        foreach ($this->records->list((int) $zone->powerdns_domain_id) as $row) {
            $here[$row['name']][] = ['set' => $this->set($row['type'], $row['name'], $row['content']), 'content' => $this->plain($row['type'], $row['content']), 'type' => $row['type']];
        }
        $ready = [];
        foreach ($incoming as $record) {
            try {
                $fqdn = DnsRecordService::fqdn($record['name'], $domain);
                $content = $this->content->normalize($record['type'], $record['content'], $record['priority'], $domain)['content'];
                $ready[] = ['record' => $record, 'fqdn' => $fqdn, 'set' => $this->set($record['type'], $fqdn, $content), 'content' => $this->plain($record['type'], $content)];
            } catch (\InvalidArgumentException $e) {
                $warnings[] = "{$record['type']} {$record['name']} was not copied: {$e->getMessage()}";
            }
        }
        $theirs = [];
        foreach ($ready as $row) {
            $theirs[$row['fqdn'].'|'.$row['set']][] = $row['content'];
        }

        $added = 0;
        foreach ($ready as $row) {
            $present = array_filter($here[$row['fqdn']] ?? [], fn (array $other) => $other['set'] === $row['set']);
            if (in_array($row['content'], array_column($present, 'content'), true)) {
                continue;
            }
            $keepsOurs = $row['set'] !== $row['record']['type'] || in_array($row['record']['type'], self::SINGLE, true);
            if ($keepsOurs && array_diff(array_column($present, 'content'), $theirs[$row['fqdn'].'|'.$row['set']]) !== []) {
                continue;
            }
            try {
                $this->records->add((int) $zone->powerdns_domain_id, $domain, $row['record']);
                $added++;
            } catch (ValidationException $e) {
                $warnings[] = "{$row['record']['type']} {$row['record']['name']} was not copied: ".collect($e->errors())->flatten()->first();
            }
        }

        return $added;
    }

    /** SPF, DKIM and DMARC are one record each; other TXT records stand side by side. */
    private function set(string $type, string $fqdn, string $content): string
    {
        return match (true) {
            $type !== 'TXT' => $type,
            $this->isSpf($this->plain($type, $content)) => 'SPF',
            str_contains($fqdn, '._domainkey.') => 'DKIM',
            str_starts_with($fqdn, '_dmarc.') => 'DMARC',
            default => $type,
        };
    }

    private function plain(string $type, string $content): string
    {
        return $type === 'TXT' ? $this->content->unquoteTxt($content) : strtolower(rtrim($content, '.'));
    }

    private function isSpf(string $text): bool
    {
        return str_starts_with(strtolower(ltrim($text)), 'v=spf1');
    }

    /** @return list<string> every address DNS records may hold because they mean this server */
    private function ownIps(): array
    {
        return IpAddress::query()->get()->map(fn (IpAddress $address) => $address->dnsAddress())
            ->merge(MailIp::query()->pluck('ip'))
            ->push($this->mail->serverIp(), $this->mail->serverIpv6())
            ->map(fn ($ip) => trim((string) $ip))->filter()->unique()->values()->all();
    }

    /** @return array{4: string, 6: string} */
    private function addressesFor(?Website $website): array
    {
        $address = ($website ? $this->pool->addressOf($website) : $this->pool->main())?->dnsAddress() ?? '';
        $isV6 = str_contains($address, ':');

        return [
            4 => $address !== '' && ! $isV6 ? $address : $this->mail->serverIp(),
            6 => $isV6 ? $address : $this->mail->serverIpv6(),
        ];
    }

    private function panelHost(): string
    {
        return strtolower((string) parse_url((string) config('app.url', ''), PHP_URL_HOST));
    }
}
