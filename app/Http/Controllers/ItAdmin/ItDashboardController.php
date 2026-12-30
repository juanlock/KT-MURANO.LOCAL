<?php

namespace App\Http\Controllers\ItAdmin;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin -> IT Dashboard, identical to HTD-IT's (App\Support\ItDashboard + LocationsController::dashboardIndicators,
 * 2026-12-09; rebuilt here 2026-12-12). Active records of the acting company:
 *   rows        one per location: color, devices by kind, primary / backup Mbps, health checks with the link each opens
 *   kpis        [key, value, link, status, note] -- devices, employees, internet lines, renewals <= 60 d, warranties, monthly cost
 *   months      renewals of the next 12 months by kind (isp, providers, services, licenses, warranties)
 *   indicators  licenses tiles + contracts (ISP / providers / services: not ended, ends <= 90 d, ended, no end)
 * Not here yet (HTD has them): Open tickets (no tickets in IT Admin) and Nagios alerts (module `nagios`, plan section 5).
 *
 *  GET itadmin/dashboard   POST itadmin/dashboard/ping {ip} (HTD-IT v346: the IP cells' menu)
 */
class ItDashboardController extends ItAdminController
{
    public const DEVICE_SERIES = [
        'computers' => ['Computers', ['Computer']],
        'phones' => ['Phones', ['Phone']],
        'printers' => ['Printers', ['Printer']],
        'network' => ['Network & firewalls', ['Firewall', 'Router', 'Switch', 'Access Point']],
        'servers' => ['Servers', ['Server']],
        'mobiles' => ['Mobiles', ['Tablet', 'Mobile Phone']],
        'devices' => ['Other devices', null],
    ];

    public const RENEWAL_SERIES = ['isp' => 'Internet contracts', 'providers' => 'Provider contracts', 'services' => 'Service contracts',
        'licenses' => 'Licenses', 'warranties' => 'Warranties'];

    /** HTD-IT's location palette (CompanyScope::LOCATION_PALETTES['HTD']), by button order. */
    private const PALETTE = ['#0078d4', '#d13438', '#8764b8', '#107c10', '#038387', '#e3008c', '#5c2d91', '#65a30d'];

    private const CONTRACT_DAYS = 90;

    public function index(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $today = Carbon::today();
        $notOff = fn ($q, $col = 'status') => $q->where(fn ($w) => $w->whereNull($col)->orWhere($col, '<>', 'Inactive'));
        $locations = $notOff(DB::table('it_locations')->where('company_id', $cid))->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code']);
        $locIds = $locations->pluck('id')->all() ?: [0];
        $assetsOn = fn () => DB::table('it_assets')->where('company_id', $cid)->whereIn('location_id', $locIds)
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['Retired', 'Inactive']));
        $homeNets = DB::table('it_networks')->where('company_id', $cid)->where('type', 'LAN-HOME')->pluck('id')->all();
        $assets = $assetsOn()->get(['id', 'type', 'location_id', 'warranty_end', 'ip_address', 'ip_network_id', 'details'])
            ->reject(fn ($a) => $a->ip_network_id && in_array($a->ip_network_id, $homeNets, false))->values();
        $isps = $notOff(DB::table('it_isp_connections')->where('company_id', $cid))->get(['id', 'location_id', 'role', 'bandwidth_down', 'contract_end', 'monthly_cost']);
        $services = $notOff(DB::table('it_services')->where('company_id', $cid))->get(['id', 'location_id', 'contract_end', 'cost', 'billing_frequency']);
        $branches = DB::table('it_provider_branches as b')->join('it_providers as p', 'p.id', '=', 'b.provider_id')->where('p.company_id', $cid)->get(['b.location_id', 'b.contract_end']);
        $listed = collect(self::DEVICE_SERIES)->pluck(1)->filter()->flatten()->all();

        // ---------- per location ----------
        $rows = [];
        // HTD-IT's Alerts column: current problems of the enabled monitoring checks of each location.
        $monLoc = DB::table('it_monitor_checks')->where('company_id', $cid)->where('enabled', 1)->whereNotNull('location_id')
            ->groupBy('location_id')->selectRaw('location_id, SUM(state > 0) bad, SUM(state = 2) crit')->get()->keyBy('location_id');
        foreach ($locations as $i => $l) {
            $mine = $assets->where('location_id', $l->id);
            $dev = [];
            foreach (self::DEVICE_SERIES as $k => [, $types]) {
                $dev[$k] = $types === null ? $mine->whereNotIn('type', $listed)->count() : $mine->whereIn('type', $types)->count();
            }
            $lines = $isps->where('location_id', $l->id);
            $firewalls = $mine->where('type', 'Firewall');
            $ha = $firewalls->contains(fn ($f) => (json_decode((string) $f->details, true)['ha_role'] ?? null) === 'Primary');
            $ends = $lines->pluck('contract_end')->merge($services->where('location_id', $l->id)->pluck('contract_end'))
                ->merge($branches->where('location_id', $l->id)->pluck('contract_end'))->filter()->map(fn ($d) => Carbon::parse($d));
            $netIds = $notOff(DB::table('it_networks')->where('company_id', $cid)->where('location_id', $l->id))->where('type', '<>', 'LAN-HOME')->pluck('id');
            $lastScan = $netIds->isEmpty() ? null : DB::table('it_network_scans')->whereIn('network_id', $netIds)->whereNotNull('scanned_at')->max('scanned_at');
            $withIp = $mine->filter(fn ($a) => (string) $a->ip_address !== '');
            $ipTotal = $withIp->count();
            $ipLinked = $withIp->whereNotNull('ip_network_id')->count();
            $ipUnlinked = $withIp->whereNull('ip_network_id')->pluck('id')->all();
            $q = '?location_id=' . $l->id;
            $expired = $ends->filter(fn ($d) => $d->lt($today))->count();
            $p = $ipTotal ? (int) floor($ipLinked * 100 / $ipTotal) : 100;
            $scanAt = $lastScan ? Carbon::parse($lastScan) : null;
            $rows[] = [
                'id' => $l->id, 'name' => $l->name, 'slug' => $l->code ?: $l->name, 'color' => self::PALETTE[$i % count(self::PALETTE)],
                'devices' => $dev, 'deviceTotal' => array_sum($dev),
                'primaryMbps' => (int) $lines->filter(fn ($x) => ($x->role ?: 'Primary') === 'Primary')->sum('bandwidth_down'),
                'backupMbps' => (int) $lines->whereIn('role', ['Backup', 'Failover'])->sum('bandwidth_down'),
                'links' => [
                    'backup' => '/itadmin/isp' . $q, 'firewall' => '/itadmin/assets/firewalls' . $q, 'ha' => '/itadmin/assets/firewalls' . $q,
                    'contracts' => '/itadmin/services' . $q, 'scan' => '/itadmin/scans' . $q,
                    'alerts' => '/itadmin/monitoring' . $q . '&src=services',
                    'ipnet' => $ipUnlinked ? '/itadmin/assets?linked=' . implode(',', $ipUnlinked) : '/itadmin/assets' . $q,
                ],
                'health' => [
                    'backup' => $lines->count() >= 2 ? ['good', $lines->count() . ' lines'] : ($lines->count() === 1 ? ['warning', 'only 1 line'] : ['critical', 'no line']),
                    'firewall' => $firewalls->isNotEmpty() ? ['good', $firewalls->count() . ' active'] : ['critical', 'none'],
                    'ha' => $ha ? ['good', 'HA pair'] : ($firewalls->isNotEmpty() ? ['warning', 'single'] : ['critical', 'none']),
                    'contracts' => $expired ? ['critical', $expired . ' expired']
                        : ($ends->contains(fn ($d) => $d->lte($today->copy()->addDays(60))) ? ['warning', 'ends ≤ 60 d'] : ['good', $ends->isEmpty() ? 'none dated' : 'current']),
                    'scan' => $scanAt === null ? ['warning', 'never']
                        : ($scanAt->gte($today->copy()->subDays(30)) ? ['good', $scanAt->format('m/d')]
                            : ($scanAt->gte($today->copy()->subDays(90)) ? ['warning', $scanAt->format('m/d')] : ['critical', $scanAt->format('m/d/y')])),
                    'alerts' => ($ml = $monLoc[$l->id] ?? null) && $ml->bad ? [$ml->crit ? 'critical' : 'warning', (int) $ml->bad . ' open'] : ['good', 'none'],
                    'ipnet' => $ipTotal === 0 ? ['good', '—'] : ($p >= 95 ? ['good', "$p%"] : ($p >= 80 ? ['warning', "$p%"] : ['critical', "$p%"])),
                ],
            ];
        }

        // ---------- renewals: next 12 months ----------
        $from = $today->copy()->startOfMonth();
        $to = $from->copy()->addMonths(12);
        $months = [];
        for ($m = $from->copy(); $m->lt($to); $m->addMonth()) {
            $months[$m->format('Y-m')] = ['label' => $m->format('M'), 'year' => $m->format('Y'), 'n' => array_fill_keys(array_keys(self::RENEWAL_SERIES), 0)];
        }
        $add = function ($kind, $dates) use (&$months) {
            foreach ($dates as $d) {
                if ($d && isset($months[$k = Carbon::parse($d)->format('Y-m')])) {
                    $months[$k]['n'][$kind]++;
                }
            }
        };
        $providers = $notOff(DB::table('it_providers')->where('company_id', $cid))->get(['contract_end']);
        $licenses = DB::table('it_licenses')->where('company_id', $cid)->get(['status', 'expiration_date', 'monthly_cost']);
        $licOn = $licenses->filter(fn ($x) => $x->status !== 'Inactive');
        $add('isp', $isps->pluck('contract_end'));
        $add('providers', $providers->pluck('contract_end')->merge($branches->pluck('contract_end')));
        $add('services', $services->pluck('contract_end'));
        $add('licenses', $licOn->pluck('expiration_date'));
        $add('warranties', $assets->pluck('warranty_end'));

        // ---------- KPIs ----------
        $in60 = fn ($d) => $d && Carbon::parse($d)->between($today, $today->copy()->addDays(60));
        $renew60 = $isps->filter(fn ($x) => $in60($x->contract_end))->count() + $providers->filter(fn ($x) => $in60($x->contract_end))->count()
            + $branches->filter(fn ($x) => $in60($x->contract_end))->count() + $services->filter(fn ($x) => $in60($x->contract_end))->count()
            + $licOn->filter(fn ($x) => $in60($x->expiration_date))->count();
        $costIsp = (float) $isps->sum('monthly_cost');
        $costLic = (float) $licOn->sum('monthly_cost');
        $costSvc = (float) $services->whereNotNull('cost')->sum(fn ($s) => self::perMonth((float) $s->cost, (string) $s->billing_frequency));
        $empCount = DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('leaving_date')->orWhere('leaving_date', '>', $today->toDateString()))->count();
        $warrantyGone = $assets->whereIn('type', ['Computer', 'Server', 'Firewall', 'Switch', 'Router', 'Access Point', 'Printer'])
            ->filter(fn ($a) => $a->warranty_end && $a->warranty_end < $today->toDateString())->count();
        // Monitoring split by address (HTD-IT v339, 2026-12-23): Devices = local LAN, Services = external.
        $mon = $this->monitorHosts($cid);
        $devHosts = array_values(array_filter($mon, fn ($h) => $h['group'] === 'devices'));
        $svcHosts = array_values(array_filter($mon, fn ($h) => $h['group'] === 'services'));
        // Totals beside the active numbers (HTD v339): every device of the locations (any status), every employee of the company.
        $devTotal = DB::table('it_assets')->where('company_id', $cid)->whereIn('location_id', $locIds)
            ->when($homeNets, fn ($q) => $q->where(fn ($w) => $w->whereNull('ip_network_id')->orWhereNotIn('ip_network_id', $homeNets)))->count();
        $empTotal = DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')->count();
        $phones = $assets->where('type', 'Phone')->count();
        $kpis = [
            ['key' => 'devices', 'value' => $assets->count(), 'link' => '/itadmin/assets', 'status' => null,
                'note' => ['of ' . number_format($devTotal) . ' total', 'de ' . number_format($devTotal) . ' en total']],
            ['key' => 'people', 'value' => $empCount, 'link' => '/itadmin/employees', 'status' => null,
                'note' => ['active · of ' . number_format($empTotal) . ' total', 'activos · de ' . number_format($empTotal) . ' en total']],
            ['key' => 'isp', 'value' => $isps->count(), 'link' => '/itadmin/isp', 'status' => null, 'mbps' => (int) $isps->sum('bandwidth_down'), 'phones' => $phones],
            self::alertKpi('ngDevices', $devHosts),
            // HTD's "Contracts / Leases" card: renewals <= 60 d with the expired warranties in its note (no lease field in Murano).
            ['key' => 'renew', 'value' => $renew60, 'link' => '/itadmin/assets?warranty=expired', 'status' => ($renew60 || $warrantyGone) ? 'warning' : 'good',
                'note' => ["$renew60 renew ≤ 60 d · $warrantyGone warranties expired", "$renew60 renuevan ≤ 60 d · $warrantyGone garantías vencidas"]],
            ['key' => 'cost', 'value' => round($costIsp + $costLic + $costSvc), 'link' => null, 'status' => null, 'money' => true,
                'parts' => ['services' => round($costSvc + $costIsp), 'licenses' => round($costLic)]],
            self::alertKpi('ngServices', $svcHosts),
        ];
        $status = fn (array $list) => ['total' => count($list), 'problems' => count(array_filter($list, fn ($h) => $h['severity'] !== 'ok')),
            'items' => array_map(fn ($h) => array_diff_key($h, ['checkIds' => 1]), $list)];

        return response()->json([
            'kpis' => $kpis, 'deviceStatus' => $status($devHosts), 'serviceStatus' => $status($svcHosts), 'rows' => $rows, 'months' => array_values($months), 'indicators' => $this->indicators($cid, $licenses, $isps, $providers, $services, $today),
            'deviceSeries' => collect(self::DEVICE_SERIES)->map(fn ($s, $k) => ['key' => $k, 'label' => $s[0]])->values(),
            'renewalSeries' => collect(self::RENEWAL_SERIES)->map(fn ($l, $k) => ['key' => $k, 'label' => $l])->values(),
        ]);
    }

    // ================= monitor: hosts split Devices (local LAN) / Services (external) -- HTD-IT v339, 2026-12-23 =================
    // Murano's monitor has no host table: a "host" is the checks grouped as the Monitoring page's Hosts tab does
    // (asset_id, else nagios_host, else target). Its address = the ping check's target, else the asset's IP, else the target's host.

    public const ALERT_PERIODS = ['day' => ['Today', 'Hoy'], 'week' => ['This week', 'Esta semana'], 'month' => ['This month', 'Este mes'],
        'year' => ['This year', 'Este año'], 'all' => ['All', 'Todo']];

    /** A private / local address (10/8, 172.16/12, 192.168/16, 127/8). */
    public static function isPrivateIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        $n = ip2long($ip);
        foreach ([['10.0.0.0', 8], ['172.16.0.0', 12], ['192.168.0.0', 16], ['127.0.0.0', 8]] as [$net, $bits]) {
            if (($n & (-1 << (32 - $bits))) === (ip2long($net) & (-1 << (32 - $bits)))) {
                return true;
            }
        }

        return false;
    }

    private static function hostOf(string $target): string
    {
        $t = trim($target);
        if (str_contains($t, '://')) {
            $t = (string) parse_url($t, PHP_URL_HOST);
        }

        return preg_replace('/:\d+$/', '', $t);
    }

    /** The company's monitored hosts: key => [name, ip, group devices|services, type, branch, checks (enabled), assetId, locationId]. */
    private function monitorHosts(int $cid): array
    {
        $checks = DB::table('it_monitor_checks')->where('company_id', $cid)->where('enabled', 1)
            ->get(['id', 'location_id', 'asset_id', 'isp_connection_id', 'name', 'type', 'target', 'nagios_host', 'state', 'state_type', 'hard_state',
                'last_output', 'last_change_at', 'last_check_at', 'ack_at', 'downtime_until']);
        if ($checks->isEmpty()) {
            return [];
        }
        $assets = DB::table('it_assets')->whereIn('id', $checks->pluck('asset_id')->filter()->unique()->all() ?: [0])->get(['id', 'asset_tag', 'type', 'ip_address', 'location_id'])->keyBy('id');
        $locs = DB::table('it_locations')->where('company_id', $cid)->get(['id', 'name', 'code'])->keyBy('id');
        $hosts = [];
        foreach ($checks as $c) {
            $key = $c->asset_id ? 'a' . $c->asset_id : 't' . ($c->nagios_host ?: $c->target);
            $a = $c->asset_id ? ($assets[$c->asset_id] ?? null) : null;
            if (! isset($hosts[$key])) {
                $hosts[$key] = ['key' => $key, 'name' => $a->asset_tag ?? ($c->nagios_host ?: self::hostOf($c->target)), 'ip' => null, 'asset' => $a,
                    'isp' => $c->isp_connection_id, 'locationId' => $c->location_id ?: ($a->location_id ?? null), 'checks' => []];
            }
            $h = &$hosts[$key];
            $h['checks'][] = $c;
            if ($c->type === 'ping' && ! $h['ip']) {
                $h['ip'] = self::hostOf($c->target);
            }
            $h['locationId'] = $h['locationId'] ?: $c->location_id;
            unset($h);
        }
        $now = now();
        foreach ($hosts as $k => $h) {
            $a = $h['asset'];
            $ip = $h['ip'] ?: (($a && $a->ip_address) ? $a->ip_address : self::hostOf($h['checks'][0]->target));
            // Devices = a local LAN address, or a hostname of a device we have; Services = anything external.
            $group = self::isPrivateIp($ip) || ($a && ! filter_var($ip, FILTER_VALIDATE_IP)) ? 'devices' : 'services';
            $open = $handled = [];
            foreach ($h['checks'] as $c) {
                if ($c->state_type === 'hard' && (int) $c->state > 0 && $c->state !== null) {
                    if ($c->ack_at || ($c->downtime_until && $now->lt(Carbon::parse($c->downtime_until)))) {
                        $handled[] = $c;
                    } else {
                        $open[] = $c;
                    }
                }
            }
            $worst = collect($open)->sortBy(fn ($c) => [(int) $c->state === 1 ? 1 : 0, -(int) $c->state])->first();
            $sev = $worst ? ((int) $worst->state === 1 ? 'warn' : 'crit') : 'ok';
            $loc = $h['locationId'] ? ($locs[$h['locationId']] ?? null) : null;
            $typeOf = fn ($t) => match (true) {
                in_array($t, ['Computer'], true) => 'Computer', $t === 'Printer' => 'Printer', $t === 'Server' => 'Server', $t === 'Firewall' => 'Firewall',
                in_array($t, ['Router', 'Switch', 'Access Point'], true) => 'Network', $t === 'Phone' => 'Phone',
                in_array($t, ['Tablet', 'Mobile Phone'], true) => 'Mobile', default => 'Device' };
            $hosts[$k] = [
                'key' => $k, 'name' => (string) $h['name'], 'ip' => (string) $ip, 'group' => $group,
                'type' => $a ? $typeOf($a->type) : ($h['isp'] ? 'Firewall' : ($group === 'services' ? 'Web' : 'Device')),
                'branch' => $loc->name ?? '—', 'branchSlug' => $loc ? ($loc->code ?: $loc->name) : '—', 'locationId' => $h['locationId'],
                'severity' => $sev, 'open' => count($open), 'handled' => count($handled), 'checks' => count($h['checks']),
                'state' => $worst ? [1 => 'WARNING', 2 => 'CRITICAL', 3 => 'UNKNOWN'][(int) $worst->state] ?? 'CRITICAL' : 'OK',
                'info' => (string) ($worst->last_output ?? ''), 'since' => ($worst && $worst->last_change_at) ? Carbon::parse($worst->last_change_at)->diffForHumans(null, true) : '—',
                'panel' => '/itadmin/monitoring/host?' . http_build_query($a ? ['asset_id' => $a->id] : ['host' => substr((string) $k, 1)]),
                'checkIds' => collect($h['checks'])->pluck('id')->all(),
                'url' => $a ? '/itadmin/assets?open=' . $a->id : '/itadmin/monitoring?src=hosts' . ($h['locationId'] ? '&location_id=' . $h['locationId'] : ''),
            ];
        }
        $order = ['crit' => 0, 'warn' => 1, 'ok' => 2];
        uasort($hosts, fn ($x, $y) => [$order[$x['severity']], strtolower($x['name'])] <=> [$order[$y['severity']], strtolower($y['name'])]);

        return $hosts;
    }

    /** Ping one monitored address from the server (a browser cannot). Only an address the company monitors -- never any host typed in. */
    public function ping(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $ip = (string) $request->validate(['ip' => 'required|string|max:191'])['ip'];
        abort_unless(in_array($ip, array_column($this->monitorHosts($this->company($request)), 'ip'), true), 422, __('This address is not monitored.'));
        $r = rescue(fn () => \App\Support\ItAdmin\MonitorChecks::pingMany([$ip], 3)[$ip] ?? null, null, false);
        $ok = $r && $r['rta'] !== null;
        $note = $ok ? null : (self::isPrivateIp($ip) ? __('No answer. The server may not be on this local network: the local agent\'s result is the one that counts.')
            : (! $r || ! empty($r['error']) ? __('The server cannot ping this address.') : __('No answer.')));

        return response()->json(['ok' => $ok, 'rta' => $r['rta'] ?? null, 'loss' => $r['loss'] ?? 100, 'note' => $note]);
    }

    /** One KPI card for a group: hosts with an open (not acknowledged) HARD problem; red when any is critical. */
    private static function alertKpi(string $key, array $hosts): array
    {
        $prob = array_filter($hosts, fn ($h) => $h['severity'] !== 'ok');
        $crit = count(array_filter($prob, fn ($h) => $h['severity'] === 'crit'));
        $warn = count($prob) - $crit;
        $handled = count(array_filter($hosts, fn ($h) => $h['severity'] === 'ok' && $h['handled']));

        return ['key' => $key, 'value' => count($prob), 'link' => null, 'chart' => $key === 'ngDevices' ? 'devices' : 'services',
            'status' => $crit ? 'critical' : ($warn ? 'warning' : 'good'),
            'note' => $prob ? ["$crit critical · $warn warning", "$crit críticos · $warn advertencias"]
                : ($handled ? ["all clear · $handled acknowledged", "todo bien · $handled reconocidos"] : ['all clear · ' . count($hosts) . ' monitored', 'todo bien · ' . count($hosts) . ' monitoreados'])];
    }

    private static function periodStart(string $period): ?Carbon
    {
        return match ($period) {
            'day' => now()->startOfDay(), 'week' => now()->startOfWeek(Carbon::MONDAY), 'year' => now()->startOfYear(), 'all' => null, default => now()->startOfMonth(),
        };
    }

    /**
     * GET itadmin/dashboard/alerts?group=devices|services&period=day|week|month|year|all -- HTD's "most alerts" chart: top 15 hosts
     * of the group by HARD problem alerts (it_monitor_events kind alert, state > 0) in the period, split critical / warning,
     * each with its current status (pending = an open problem stands; fixed = recovered or acknowledged).
     */
    public function alerts(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $group = $request->query('group') === 'services' ? 'services' : 'devices';
        $period = array_key_exists($p = (string) $request->query('period'), self::ALERT_PERIODS) ? $p : 'month';
        $hosts = array_filter($this->monitorHosts($cid), fn ($h) => $h['group'] === $group);
        $byCheck = [];
        foreach ($hosts as $h) {
            foreach ($h['checkIds'] as $id) {
                $byCheck[$id] = $h['key'];
            }
        }
        $from = self::periodStart($period);
        $ev = $byCheck ? DB::table('it_monitor_events')->where('company_id', $cid)->whereIn('check_id', array_keys($byCheck))
            ->where('kind', 'alert')->where('state_type', 'hard')->where('state', '>', 0)
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->groupBy('check_id')->selectRaw('check_id, COUNT(*) n, SUM(state <> 1) crit')->get() : collect();
        $agg = [];
        foreach ($ev as $e) {
            $k = $byCheck[$e->check_id];
            $agg[$k] = ['n' => ($agg[$k]['n'] ?? 0) + (int) $e->n, 'crit' => ($agg[$k]['crit'] ?? 0) + (int) $e->crit];
        }
        uasort($agg, fn ($x, $y) => $y['n'] <=> $x['n']);
        $items = [];
        foreach (array_slice($agg, 0, 15, true) as $k => $a) {
            $h = $hosts[$k];
            $items[] = ['key' => $k, 'host' => $h['name'], 'ip' => $h['ip'], 'branch' => $h['branchSlug'], 'count' => $a['n'], 'critical' => $a['crit'], 'warning' => $a['n'] - $a['crit'],
                'status' => $h['severity'] === 'ok' ? 'fixed' : 'pending',
                'statusNote' => $h['severity'] !== 'ok' ? [$h['open'] . ' open problem(s)', $h['open'] . ' problema(s) abierto(s)']
                    : ($h['handled'] ? ['Handled — ' . $h['handled'] . ' acknowledged', 'Atendido — ' . $h['handled'] . ' reconocido(s)'] : ['Recovered — no open problems', 'Recuperado — sin problemas abiertos'])];
        }

        return response()->json(['group' => $group, 'period' => $period, 'periods' => self::ALERT_PERIODS, 'items' => $items,
            'max' => max(1, (int) collect($items)->max('count')), 'total' => (int) collect($items)->sum('count')]);
    }

    /** GET itadmin/dashboard/alert-events?key=&period= -- the HARD problem events of one host in the period (the chart bar's modal). */
    public function alertEvents(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $h = $this->monitorHosts($cid)[(string) $request->query('key')] ?? null;
        abort_unless($h, 404);
        $period = array_key_exists($p = (string) $request->query('period'), self::ALERT_PERIODS) ? $p : 'month';
        $from = self::periodStart($period);
        $names = DB::table('it_monitor_checks')->whereIn('id', $h['checkIds'])->pluck('name', 'id');
        $rows = DB::table('it_monitor_events')->where('company_id', $cid)->whereIn('check_id', $h['checkIds'])
            ->where('kind', 'alert')->where('state_type', 'hard')->where('state', '>', 0)
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))->orderByDesc('created_at')->limit(500)
            ->get(['check_id', 'state', 'output', 'created_at'])
            ->map(fn ($e) => ['at' => (string) $e->created_at, 'day' => substr((string) $e->created_at, 0, 10), 'check' => $names[$e->check_id] ?? '#' . $e->check_id,
                'state' => [1 => 'WARNING', 2 => 'CRITICAL', 3 => 'UNKNOWN'][(int) $e->state] ?? 'CRITICAL', 'output' => (string) $e->output]);

        return response()->json(['host' => ['name' => $h['name'], 'ip' => $h['ip'], 'branch' => $h['branch'], 'url' => $h['url']], 'period' => $period, 'events' => $rows]);
    }

    /** HTD's Indicators: Licenses (5 tiles) and Contracts (ISP / Providers / Services x not ended / ends <= 90 d / ended / no end). */
    private function indicators(int $cid, $licenses, $isps, $providers, $services, Carbon $today): array
    {
        $t = $today->toDateString();
        $d60 = $today->copy()->addDays(60)->toDateString();
        $out = ['licenses' => ['total' => $licenses->count(), 'link' => '/itadmin/licenses', 'tiles' => [
            ['assigned', $licenses->where('status', 'Active')->count(), '/itadmin/licenses?status=Active', 'green'],
            ['available', $licenses->where('status', 'Available')->count(), '/itadmin/licenses?status=Available', 'blue'],
            ['expired', $licenses->filter(fn ($x) => $x->expiration_date && $x->expiration_date < $t)->count(), '/itadmin/licenses?expires=expired', 'red'],
            ['exp60', $licenses->filter(fn ($x) => $x->expiration_date && $x->expiration_date >= $t && $x->expiration_date <= $d60)->count(), '/itadmin/licenses?expires=60', 'amber'],
            ['inactive', $licenses->where('status', 'Inactive')->count(), '/itadmin/licenses?status=Inactive', 'gray'],
        ]]];
        $limit = $today->copy()->addDays(self::CONTRACT_DAYS)->toDateString();
        $state = fn ($d) => ! $d ? 'none' : ($d < $t ? 'expired' : ($d <= $limit ? 'expiring' : 'active'));
        $rows = [];
        foreach (['isp' => [$isps, '/itadmin/isp'], 'providers' => [$providers, '/itadmin/providers'], 'services' => [$services, '/itadmin/services']] as $key => [$list, $url]) {
            $c = array_fill_keys(['active', 'expiring', 'expired', 'none'], 0);
            foreach ($list as $x) {
                $c[$state($x->contract_end)]++;
            }
            $rows[] = ['key' => $key, 'cells' => [['active', $c['active'], "$url?contract_end=active", 'green'], ['expiring', $c['expiring'], "$url?contract_end=expiring", 'amber'],
                ['expired', $c['expired'], "$url?contract_end=expired", 'red'], ['none', $c['none'], "$url?contract_end=none", 'gray']]];
        }
        $out['contracts'] = ['total' => collect($rows)->sum(fn ($r) => $r['cells'][0][1] + $r['cells'][2][1]), 'days' => self::CONTRACT_DAYS, 'rows' => $rows];

        return $out;
    }

    /** A cost in its billing frequency -> per month (HTD's ItDashboard::perMonth). */
    public static function perMonth(float $cost, string $freq): float
    {
        $f = strtolower($freq);
        if (str_contains($f, 'year') || str_contains($f, 'annual')) {
            return $cost / 12;
        }
        if (str_contains($f, 'quarter')) {
            return $cost / 3;
        }
        if (str_contains($f, 'week')) {
            return $cost * 52 / 12;
        }
        if (str_contains($f, 'one') || str_contains($f, 'once')) {
            return 0;
        }

        return $cost;
    }
}
