<?php

namespace App\Support\ItAdmin;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * IT Admin -> Monitoring (2026-12-20, from HTD-IT's App\Support\Nagios): a READ-ONLY client for the Nagios Core JSON CGIs
 * (statusjson.cgi / objectjson.cgi) of one of the company's Nagios servers (it_monitor_nagios). Used by the "nagios" mode of
 * the Monitoring screen (live state read from Nagios) and by the importer (NagiosImport). Never calls cmd.cgi.
 */
class Nagios
{
    public const HOST_STATUS = [1 => 'PENDING', 2 => 'UP', 4 => 'DOWN', 8 => 'UNREACHABLE'];

    public const SERVICE_STATUS = [1 => 'PENDING', 2 => 'OK', 4 => 'WARNING', 8 => 'UNKNOWN', 16 => 'CRITICAL'];

    public function __construct(private object $server)
    {
    }

    private function get(string $cgi, array $query): array
    {
        $s = $this->server;
        $pass = null;
        try {
            $pass = $s->password_enc ? Crypt::decryptString($s->password_enc) : null;
        } catch (\Throwable $e) {
            $pass = null;
        }
        $url = rtrim((string) $s->url, '/') . '/cgi-bin/' . $cgi;
        try {
            $req = Http::timeout(15)->acceptJson();
            if (! $s->verify_ssl) {
                $req = $req->withoutVerifying();
            }
            if ($s->username) {
                $req = $req->withBasicAuth($s->username, (string) $pass);
            }
            $res = $req->get($url, $query);
        } catch (\Throwable $e) {
            throw new RuntimeException('Nagios (' . parse_url((string) $s->url, PHP_URL_HOST) . ') cannot be reached: ' . mb_strimwidth($e->getMessage(), 0, 160, '...'));
        }
        if ($res->status() === 401) {
            throw new RuntimeException('Nagios rejected the login of ' . $s->username . ' (' . $s->name . ').');
        }
        if (! $res->successful()) {
            throw new RuntimeException('Nagios answered HTTP ' . $res->status() . ' (' . $cgi . ').');
        }
        $json = $res->json();
        if (! is_array($json) || ! isset($json['data'])) {
            throw new RuntimeException('Nagios sent an answer that is not JSON (' . $cgi . ').');
        }
        if (($json['result']['type_code'] ?? 0) !== 0) {
            throw new RuntimeException('Nagios: ' . ($json['result']['message'] ?? $json['result']['type_text'] ?? 'error') . ' (' . $cgi . ').');
        }

        return $json['data'];
    }

    private function cached(string $key, callable $fn)
    {
        return Cache::remember('itadmin.nagios.' . $this->server->id . '.' . $key, 60, $fn);
    }

    private static function time($ms): ?string
    {
        return $ms ? Carbon::createFromTimestampMs((int) $ms)->toDateTimeString() : null;
    }

    /** objectjson.cgi lists: hostlist / servicelist / commandlist / hostgrouplist. */
    public function objects(string $query): array
    {
        return $this->get('objectjson.cgi', ['query' => $query, 'details' => 'true'])[$query] ?? [];
    }

    /** Live host states. */
    public function hosts(): array
    {
        $status = $this->cached('hoststatus', fn () => $this->get('statusjson.cgi', ['query' => 'hostlist', 'details' => 'true'])['hostlist'] ?? []);
        $out = [];
        foreach ($status as $name => $s) {
            $out[] = ['server' => $this->server->name, 'host' => (string) $name, 'service' => null,
                'state' => self::HOST_STATUS[$s['status'] ?? 0] ?? 'UNKNOWN', 'output' => (string) ($s['plugin_output'] ?? ''),
                'last_check' => self::time($s['last_check'] ?? null), 'since' => self::time($s['last_state_change'] ?? null),
                'state_type' => ! empty($s['state_type']) ? 'HARD' : 'SOFT', 'attempt' => ($s['current_attempt'] ?? '?') . '/' . ($s['max_attempts'] ?? '?'),
                'acked' => (bool) ($s['problem_has_been_acknowledged'] ?? false), 'downtime' => (int) ($s['scheduled_downtime_depth'] ?? 0) > 0];
        }

        return $out;
    }

    /** Live service states. */
    public function services(): array
    {
        $list = $this->cached('services', fn () => $this->get('statusjson.cgi', ['query' => 'servicelist', 'details' => 'true'])['servicelist'] ?? []);
        $out = [];
        foreach ($list as $h => $svcs) {
            foreach ((array) $svcs as $name => $s) {
                $out[] = ['server' => $this->server->name, 'host' => (string) $h, 'service' => (string) ($s['description'] ?? $name),
                    'state' => self::SERVICE_STATUS[$s['status'] ?? 0] ?? 'UNKNOWN', 'output' => (string) ($s['plugin_output'] ?? ''),
                    'last_check' => self::time($s['last_check'] ?? null), 'since' => self::time($s['last_state_change'] ?? null),
                    'state_type' => ! empty($s['state_type']) ? 'HARD' : 'SOFT', 'attempt' => ($s['current_attempt'] ?? '?') . '/' . ($s['max_attempts'] ?? '?'),
                    'acked' => (bool) ($s['problem_has_been_acknowledged'] ?? false), 'downtime' => (int) ($s['scheduled_downtime_depth'] ?? 0) > 0];
            }
        }

        return $out;
    }

    /** archivejson.cgi alertlist states (HTD-IT's Nagios::ARCHIVE_STATE). */
    public const ARCHIVE_STATE = [1 => 'UP', 2 => 'DOWN', 4 => 'UNREACHABLE', 8 => 'OK', 16 => 'WARNING', 32 => 'CRITICAL', 64 => 'UNKNOWN'];

    /**
     * The alert archive (archivejson.cgi alertlist, READ ONLY) between two times (2026-12-24, HTD-IT v340): [time, kind host|service,
     * host, service, state, state_type HARD|SOFT, output]. Not cached: the history import reads each month once.
     */
    public function alerts(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $data = $this->get('archivejson.cgi', ['query' => 'alertlist', 'starttime' => $from->getTimestamp(), 'endtime' => min($to->getTimestamp(), time())]);
        $out = [];
        foreach ((array) ($data['alertlist'] ?? []) as $a) {
            $out[] = ['time' => self::time($a['timestamp'] ?? null), 'kind' => ($a['object_type'] ?? 1) == 2 ? 'service' : 'host',
                'host' => (string) ($a['host_name'] ?? $a['name'] ?? ''), 'service' => (string) ($a['description'] ?? ''),
                'state' => self::ARCHIVE_STATE[$a['state'] ?? 0] ?? 'UNKNOWN', 'state_type' => ($a['state_type'] ?? 2) == 1 ? 'SOFT' : 'HARD',
                'output' => (string) ($a['plugin_output'] ?? '')];
        }

        return $out;
    }

    public function forget(): void
    {
        foreach (['hoststatus', 'services'] as $k) {
            Cache::forget('itadmin.nagios.' . $this->server->id . '.' . $k);
        }
    }
}
