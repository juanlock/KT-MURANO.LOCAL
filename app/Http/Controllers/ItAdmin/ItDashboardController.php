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
 *  GET itadmin/dashboard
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
        // Monitoring (2026-12-13): current problems of the enabled checks (WARNING / CRITICAL / UNKNOWN).
        $mon = DB::table('it_monitor_checks')->where('company_id', $cid)->where('enabled', 1)->selectRaw('COUNT(*) n, SUM(state > 0) bad, SUM(state = 2) crit')->first();
        [$monChecks, $monProblems, $monCrit] = [(int) ($mon->n ?? 0), (int) ($mon->bad ?? 0), (int) ($mon->crit ?? 0)];
        $kpis = [
            ['key' => 'devices', 'value' => $assets->count(), 'link' => '/itadmin/assets', 'status' => null, 'note' => ['computers, phones, network…', 'computadoras, teléfonos, red…']],
            ['key' => 'people', 'value' => $empCount, 'link' => '/itadmin/employees', 'status' => null, 'note' => ['active', 'activos']],
            ['key' => 'isp', 'value' => $isps->count(), 'link' => '/itadmin/isp', 'status' => null, 'mbps' => (int) $isps->sum('bandwidth_down')],
            ['key' => 'renew', 'value' => $renew60, 'link' => null, 'status' => $renew60 ? 'warning' : 'good', 'note' => ['contracts & licenses', 'contratos y licencias']],
            ['key' => 'warranty', 'value' => $warrantyGone, 'link' => '/itadmin/assets?warranty=expired', 'status' => $warrantyGone ? 'serious' : 'good',
                'note' => ['computers, servers, network, printers', 'computadoras, servidores, red, impresoras']],
            ['key' => 'alerts', 'value' => $monProblems, 'link' => '/itadmin/monitoring?src=services', 'status' => $monCrit ? 'serious' : ($monProblems ? 'warning' : 'good'),
                'note' => ["$monCrit critical · $monChecks checks", "$monCrit críticos · $monChecks chequeos"]],
            ['key' => 'cost', 'value' => round($costIsp + $costLic + $costSvc), 'link' => null, 'status' => null, 'money' => true,
                'parts' => ['licenses' => round($costLic), 'internet' => round($costIsp), 'services' => round($costSvc)]],
        ];

        return response()->json([
            'kpis' => $kpis, 'rows' => $rows, 'months' => array_values($months), 'indicators' => $this->indicators($cid, $licenses, $isps, $providers, $services, $today),
            'deviceSeries' => collect(self::DEVICE_SERIES)->map(fn ($s, $k) => ['key' => $k, 'label' => $s[0]])->values(),
            'renewalSeries' => collect(self::RENEWAL_SERIES)->map(fn ($l, $k) => ['key' => $k, 'label' => $l])->values(),
        ]);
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
