<?php

namespace App\Support\ItAdmin;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin -> Monitoring (2026-12-20, from HTD-IT's App\Support\Monitor\NagiosImport): reads one of the company's Nagios
 * servers (objectjson, READ ONLY) and creates / updates Murano checks with the same checks, intervals and attempts -- into
 * it_monitor_checks, no tables of its own. Each Nagios host = a PING check (the host check), each service = a check of the
 * mapped type (ping / nt / printer / qnap / ssh / tcp). Re-runnable: key = company + source "nagios:<server id>" + Nagios host
 * + service; what the user changed here (enabled, intervals, notify, runner) is kept, only the check definition is refreshed.
 * Devices are matched by IP in it_assets (company only) -> asset + location; a ping of a matched device goes to the location's
 * agent, the rest to the server runner. Secrets in the Nagios command lines go encrypted to the company's Monitoring settings
 * (NSClient password, printers' SNMP community; only when empty) or to the check's own secret (a QNAP's community).
 * Checks that ran inside the Nagios Linux box (check_local_*, ...) are not imported, only counted.
 */
class NagiosImport
{
    private ?string $hpjdCommunity = null;

    public function __construct(private object $server, private int $userId = 0)
    {
    }

    /** @return array report: counts + lines */
    public function run(bool $apply): array
    {
        $n = new Nagios($this->server);
        $hosts = $n->objects('hostlist');
        $services = $n->objects('servicelist');
        $commands = $n->objects('commandlist');
        $groups = $n->objects('hostgrouplist');
        $r = ['hosts_new' => 0, 'hosts_updated' => 0, 'services_new' => 0, 'services_updated' => 0, 'unsupported' => 0, 'unsupported_list' => [], 'secrets' => []];
        $do = function () use (&$r, $hosts, $services, $commands, $groups, $apply) {
            $this->import($r, $hosts, $services, $commands, $groups, $apply);
        };
        $apply ? DB::transaction($do) : $do();
        if ($apply) {
            DB::table('it_monitor_nagios')->where('id', $this->server->id)->update(['last_import_at' => now()]);
        }
        $r['unsupported_list'] = array_slice($r['unsupported_list'], 0, 50);

        return $r;
    }

    private function import(array &$r, array $hosts, array $services, array $commands, array $groups, bool $apply): void
    {
        $cid = (int) $this->server->company_id;
        $src = 'nagios:' . $this->server->id;
        $nagiosIp = parse_url((string) $this->server->url, PHP_URL_HOST) ?: null;

        $nt = $this->option($commands['check_nt']['command_line'] ?? '', '-s');
        if ($nt !== null) {
            $r['secrets'][] = $this->companySecret($cid, 'nsclient_password_enc', $nt, 'NSClient password', $apply);
        }
        $qnapCommunity = [];
        foreach (['check_qnap', 'check_qnap2', 'check_qnap3'] as $q) {
            $cl = $commands[$q]['command_line'] ?? '';
            $com = $this->option($cl, '-C');
            if ($com !== null) {
                $qnapCommunity[$q] = $com;
            }
        }
        $groupOf = [];
        foreach ($groups as $g => $o) {
            foreach ((array) ($o['members'] ?? []) as $m) {
                $groupOf[$m][] = $g;
            }
        }
        $assets = DB::table('it_assets')->where('company_id', $cid)->whereNotNull('ip_address')->where('ip_address', '<>', '')->get(['id', 'ip_address', 'location_id'])->keyBy('ip_address');
        $agentLocs = DB::table('it_monitor_agents')->where('company_id', $cid)->where('status', 'active')->pluck('location_id')->flip();

        foreach ($hosts as $name => $o) {
            $address = (string) ($o['address'] ?? '');
            if (in_array($address, ['127.0.0.1', 'localhost', '::1'], true) && $nagiosIp) {
                $address = $nagiosIp;   // the Nagios box itself: ping it by its real address
            }
            $a = $assets[$address] ?? null;
            $base = ['company_id' => $cid, 'location_id' => $a->location_id ?? null, 'asset_id' => $a->id ?? null,
                'host_group' => isset($groupOf[$name]) ? mb_substr(implode(', ', $groupOf[$name]), 0, 191) : null, 'target' => mb_substr($address, 0, 255),
                'source' => $src, 'nagios_host' => mb_substr((string) $name, 0, 120)];
            $hostCheck = $base + ['name' => mb_substr((string) $name . ' - PING', 0, 150), 'nagios_service' => null, 'type' => 'ping',
                'check_command' => mb_substr((string) ($o['check_command'] ?? 'check-host-alive'), 0, 500),
                'params' => json_encode(['warnLoss' => 80, 'critLoss' => 100]), 'warn_ms' => 3000, 'crit_ms' => 5000];
            $this->upsert($r, 'hosts', $hostCheck, [
                'runner' => $a && $a->location_id && isset($agentLocs[$a->location_id]) ? 'agent' : 'server',
                'interval_min' => max(1, (int) ($o['check_interval'] ?? 5)), 'retry_min' => max(1, (int) ($o['retry_interval'] ?? 1)),
                'max_attempts' => min(10, max(1, (int) ($o['max_attempts'] ?? 3)))], $apply);

            foreach ((array) ($services[$name] ?? []) as $desc => $s) {
                $cmd = (string) ($s['check_command'] ?? '');
                [$type, $params, $secret] = $this->mapCheck($cmd, $commands, $qnapCommunity);
                $svcName = (string) ($s['description'] ?? $desc);
                if ($type === null) {
                    $r['unsupported']++;
                    $r['unsupported_list'][] = "$name / $svcName ($cmd)";
                    continue;
                }
                $addr = $params['address'] ?? $address;
                unset($params['address']);
                $row = $base + ['name' => mb_substr($svcName, 0, 150), 'nagios_service' => mb_substr($svcName, 0, 150), 'type' => $type, 'target' => mb_substr((string) $addr, 0, 255),
                    'check_command' => mb_substr($cmd, 0, 500), 'params' => json_encode($params), 'port' => $params['port'] ?? null];
                if ($type === 'ping') {
                    $row['warn_ms'] = (int) ($params['warnRta'] ?? 3000);
                    $row['crit_ms'] = (int) ($params['critRta'] ?? 5000);
                }
                if ($secret !== null) {
                    $row['secret_enc'] = Crypt::encryptString($secret);
                }
                $this->upsert($r, 'services', $row, [
                    'runner' => $type === 'ping' && $a && $a->location_id && isset($agentLocs[$a->location_id]) ? 'agent' : 'server',
                    'interval_min' => max(1, (int) ($s['check_interval'] ?? 5)), 'retry_min' => max(1, (int) ($s['retry_interval'] ?? 1)),
                    'max_attempts' => min(10, max(1, (int) ($s['max_attempts'] ?? 3)))], $apply);
            }
        }
        if ($this->hpjdCommunity !== null) {
            $r['secrets'][] = $this->companySecret($cid, 'snmp_community_enc', $this->hpjdCommunity, 'SNMP community (printers)', $apply);
        }
        $r['secrets'] = array_values(array_unique($r['secrets']));
    }

    /** Insert, or refresh the definition of the existing check (keeps enabled / notify / intervals / runner / asset the user set). */
    private function upsert(array &$r, string $kind, array $def, array $onlyNew, bool $apply): void
    {
        $q = DB::table('it_monitor_checks')->where('company_id', $def['company_id'])->where('source', $def['source'])->where('nagios_host', $def['nagios_host']);
        $def['nagios_service'] === null ? $q->whereNull('nagios_service') : $q->where('nagios_service', $def['nagios_service']);
        $old = $q->first();
        if ($old) {
            $r[$kind . '_updated']++;
            if ($apply) {
                $upd = $def;
                $upd['asset_id'] = $old->asset_id ?: $def['asset_id'];
                $upd['location_id'] = $old->location_id ?: $def['location_id'];
                $upd['name'] = $old->name;
                if (($def['type'] !== $old->type) || ($def['target'] !== $old->target)) {
                    $upd += ['state' => null, 'hard_state' => null, 'attempt' => 0, 'state_type' => 'hard', 'last_output' => null];
                }
                DB::table('it_monitor_checks')->where('id', $old->id)->update($upd + ['updated_at' => now()]);
            }

            return;
        }
        $r[$kind . '_new']++;
        if ($apply) {
            if ($onlyNew['runner'] === 'agent' && empty($def['location_id'])) {
                $onlyNew['runner'] = 'server';
            }
            DB::table('it_monitor_checks')->insert($def + $onlyNew + ['enabled' => 1, 'notify' => 1, 'created_by' => $this->userId ?: null, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function companySecret(int $cid, string $col, string $value, string $what, bool $apply): string
    {
        $row = DB::table('it_monitor_settings')->where('company_id', $cid)->first();
        if ($row && $row->{$col}) {
            return "$what (already set)";
        }
        if ($apply) {
            $row ? DB::table('it_monitor_settings')->where('id', $row->id)->update([$col => Crypt::encryptString($value), 'updated_at' => now()])
                : DB::table('it_monitor_settings')->insert(['company_id' => $cid, $col => Crypt::encryptString($value), 'created_at' => now(), 'updated_at' => now()]);
            Monitor::forgetSettings();
        }

        return "$what (new)";
    }

    /** A Nagios check_command -> [our type | null = not supported, params, own secret | null]. */
    private function mapCheck(string $cmd, array $commands, array $qnapCommunity): array
    {
        $args = $this->splitArgs($cmd);
        $name = array_shift($args);
        $pingPair = function (?string $v): array {   // "200.0,20%" -> [200, 20]
            [$rta, $loss] = array_map(fn ($x) => (float) str_replace('%', '', trim($x)), explode(',', (string) $v) + [1 => '100']);

            return [$rta, $loss];
        };
        switch ($name) {
            case 'check_ping':
            case 'check_ping2':
                [$wr, $wl] = $pingPair($args[0] ?? '3000,80%');
                [$cr, $cl] = $pingPair($args[1] ?? '5000,100%');

                return ['ping', ['warnRta' => $wr, 'warnLoss' => $wl, 'critRta' => $cr, 'critLoss' => $cl, 'packets' => 5], null];
            case 'check_nt':
                $p = ['variable' => strtoupper((string) ($args[0] ?? ''))];
                $opts = $this->options(implode(' ', array_slice($args, 1)));
                foreach (['l', 'w', 'c', 'd'] as $k) {
                    if (isset($opts[$k])) {
                        $p[$k] = $opts[$k];
                    }
                }
                $port = $this->option($commands['check_nt']['command_line'] ?? '', '-p');
                if ($port) {
                    $p['port'] = (int) $port;
                }

                return ['nt', $p, null];
            case 'check_hpjd':
                $com = $this->options(implode(' ', $args))['C'] ?? null;
                if ($com !== null) {
                    $this->hpjdCommunity = $com;
                }

                return ['printer', ['snmpVersion' => 1], null];
            case 'check_qnap':
            case 'check_qnap2':
            case 'check_qnap3':
                $cl = $commands[$name]['command_line'] ?? '';
                $what = strtolower((string) ($args[0] ?? ''));
                $p = ['what' => $what, 'snmpVersion' => 1];
                if ($ip = $this->option($cl, '-H')) {
                    $p['address'] = $ip;
                }
                if (in_array($what, ['cputemp', 'systemp', 'hdtemp'], true)) {
                    $p += ['unit' => $args[1] ?? 'C', 'w' => $args[2] ?? null, 'c' => $args[3] ?? null];
                } elseif ($what === 'fan') {
                    $p += ['max' => $args[1] ?? null, 'min' => $args[2] ?? null];
                }

                return ['qnap', $p, $qnapCommunity[$name] ?? null];
            case 'check_ssh':
                $opts = $this->options((string) ($args[0] ?? ''));

                return ['ssh', ['port' => (int) ($opts['p'] ?? 22)], null];
            case 'check_tcp':
                $port = (int) (preg_replace('/\D/', '', (string) ($args[0] ?? '')) ?: 0);

                return $port ? ['tcp', ['port' => $port], null] : [null, [], null];
        }

        return [null, [], null];
    }

    /** "check_nt!USEDDISKSPACE!-l c -w 80" -> ['check_nt', 'USEDDISKSPACE', '-l c -w 80'] (a "\!" is a literal !). */
    private function splitArgs(string $cmd): array
    {
        return array_map(fn ($a) => str_replace("\x01", '!', $a), explode('!', str_replace('\\!', "\x01", $cmd)));
    }

    private function options(string $s): array
    {
        $out = [];
        preg_match_all('/-(\w)\s+("[^"]*"|\S+)/', $s, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            $v = $x[2];
            if (str_starts_with($v, '"')) {
                $v = str_replace('\\\\', '\\', substr($v, 1, -1));
            }
            $out[$x[1]] = $v;
        }

        return $out;
    }

    private function option(string $commandLine, string $flag): ?string
    {
        return preg_match('/(?:^|\s)' . preg_quote($flag, '/') . '\s+(\S+)/', $commandLine, $m) && ! str_starts_with($m[1], '$') ? $m[1] : null;
    }
}
