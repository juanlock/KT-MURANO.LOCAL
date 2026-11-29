<?php

namespace App\Http\Controllers\ItAdmin;

use App\Support\ItAdmin\ItAssetTypes;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin -> IT Dashboard (2026-11-29, from HTD-IT's command board): everything of the acting company, active records only.
 *   kpis       big numbers on top
 *   devices    devices per location by category (stacked bars)
 *   bandwidth  internet download per location, primary vs backup
 *   renewals   what ends in each of the next 12 months, by kind (licenses, IT services, ISP lines, providers, warranties)
 *   health     per location, a few checks as good / warning / critical
 *
 *  GET itadmin/dashboard
 */
class ItDashboardController extends ItAdminController
{
    private const CATS = ['computers' => ['Computers', ['Computer']], 'phones' => ['Phones', ['Phone']], 'printers' => ['Printers', ['Printer']],
        'network' => ['Network & firewalls', ['Firewall', 'Router', 'Switch', 'Access Point']], 'servers' => ['Servers', ['Server']],
        'mobiles' => ['Mobiles', ['Tablet', 'Mobile Phone']], 'devices' => ['Other devices', null]];

    public function index(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $today = Carbon::today();
        $active = fn ($q) => $q->where(fn ($w) => $w->whereNull('status')->orWhereNotIn('status', ['Inactive', 'Retired', 'Expired']));
        $locations = DB::table('it_locations')->where('company_id', $cid)->where(fn ($w) => $w->whereNull('status')->orWhere('status', '<>', 'Inactive'))
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);
        $assets = DB::table('it_assets')->where('company_id', $cid)->where(fn ($w) => $w->whereNull('status')->orWhere('status', '<>', 'Retired'))
            ->get(['id', 'type', 'location_id', 'warranty_end', 'ip_address', 'ip_network_id']);
        $isps = $active(DB::table('it_isp_connections')->where('company_id', $cid))->get(['id', 'location_id', 'role', 'bandwidth_down', 'contract_end', 'monthly_cost', 'name']);
        $listed = collect(self::CATS)->pluck(1)->filter()->flatten()->all();
        $catOf = function ($type) use ($listed) {
            foreach (self::CATS as $k => [, $types]) {
                if ($types && in_array($type, $types, true)) {
                    return $k;
                }
            }

            return 'devices';
        };

        // ---- devices per location by category
        $devices = [];
        foreach ($locations as $l) {
            $row = ['location' => $l->name];
            foreach (self::CATS as $k => $c) {
                $row[$k] = 0;
            }
            foreach ($assets->where('location_id', $l->id) as $a) {
                $row[$catOf($a->type)]++;
            }
            $devices[] = $row;
        }

        // ---- bandwidth per location
        $bandwidth = $locations->map(fn ($l) => ['location' => $l->name,
            'primary' => (int) $isps->where('location_id', $l->id)->where('role', 'Primary')->sum('bandwidth_down'),
            'backup' => (int) $isps->where('location_id', $l->id)->whereIn('role', ['Backup', 'Failover'])->sum('bandwidth_down')])->values();

        // ---- renewals: next 12 months
        $from = $today->copy()->startOfMonth();
        $to = $from->copy()->addMonths(12)->subDay();
        $months = [];
        for ($m = $from->copy(); $m->lte($to); $m->addMonth()) {
            $months[$m->format('Y-m')] = ['month' => $m->format('Y-m'), 'licenses' => 0, 'services' => 0, 'isp' => 0, 'providers' => 0, 'warranties' => 0];
        }
        $items = [];
        $add = function ($kind, $date, $name, $link) use (&$months, &$items, $from, $to) {
            if (! $date) {
                return;
            }
            $d = Carbon::parse($date);
            if ($d->lt($from) || $d->gt($to)) {
                return;
            }
            $months[$d->format('Y-m')][$kind]++;
            $items[] = ['kind' => $kind, 'date' => $d->toDateString(), 'name' => $name, 'link' => $link];
        };
        foreach ($active(DB::table('it_licenses')->where('company_id', $cid))->get(['product', 'expiration_date']) as $x) {
            $add('licenses', $x->expiration_date, $x->product, '/itadmin/licenses');
        }
        foreach ($active(DB::table('it_services')->where('company_id', $cid))->get(['name', 'contract_end']) as $x) {
            $add('services', $x->contract_end, $x->name, '/itadmin/services');
        }
        foreach ($isps as $x) {
            $add('isp', $x->contract_end, $x->name, '/itadmin/isp');
        }
        foreach ($active(DB::table('it_providers')->where('company_id', $cid))->get(['name', 'contract_end']) as $x) {
            $add('providers', $x->contract_end, $x->name, '/itadmin/providers');
        }
        $tags = DB::table('it_assets')->where('company_id', $cid)->pluck('asset_tag', 'id');
        foreach ($assets as $a) {
            $add('warranties', $a->warranty_end, $tags[$a->id] ?? '', '/itadmin/assets?open=' . $a->id);
        }
        usort($items, fn ($a, $b) => $a['date'] <=> $b['date']);

        // ---- health per location
        $scans = DB::table('it_network_scans as s')->join('it_networks as n', 'n.id', '=', 's.network_id')->where('s.company_id', $cid)->whereNotNull('s.uploaded_at')
            ->select('n.location_id', DB::raw('MAX(s.uploaded_at) as last'), DB::raw("SUM(s.status = 'uploaded') as pending"))->groupBy('n.location_id')->get()->keyBy('location_id');
        $dups = [];
        foreach (DB::table('it_assets')->where('company_id', $cid)->whereNotNull('ip_address')->select('location_id', 'ip_address', DB::raw('count(*) c'))
            ->groupBy('location_id', 'ip_address')->having('c', '>', 1)->get() as $d) {
            $dups[$d->location_id] = ($dups[$d->location_id] ?? 0) + 1;
        }
        $health = $locations->map(function ($l) use ($assets, $isps, $scans, $dups, $today) {
            $mine = $assets->where('location_id', $l->id);
            $s = $scans[$l->id] ?? null;
            $age = $s ? Carbon::parse($s->last)->diffInDays($today) : null;
            $noNet = $mine->filter(fn ($a) => $a->ip_address && ! $a->ip_network_id)->count();
            $warranty = $mine->filter(fn ($a) => $a->warranty_end && Carbon::parse($a->warranty_end)->lt($today))->count();
            $lines = $isps->where('location_id', $l->id);
            $lvl = fn ($bad, $warn) => $bad ? 'critical' : ($warn ? 'warning' : 'good');

            return ['location' => $l->name, 'location_id' => $l->id, 'checks' => [
                'scan' => ['level' => $age === null ? 'warning' : ($age > 30 ? 'critical' : ($age > 7 ? 'warning' : 'good')), 'value' => $age === null ? null : $age,
                    'link' => '/itadmin/scans'],
                'pending' => ['level' => $lvl(false, ($s->pending ?? 0) > 0), 'value' => (int) ($s->pending ?? 0), 'link' => '/itadmin/scans'],
                'duplicates' => ['level' => $lvl(($dups[$l->id] ?? 0) > 0, false), 'value' => (int) ($dups[$l->id] ?? 0), 'link' => '/itadmin/networks?location_id=' . $l->id],
                'no_network' => ['level' => $lvl(false, $noNet > 0), 'value' => $noNet, 'link' => '/itadmin/assets'],
                'warranty' => ['level' => $lvl(false, $warranty > 0), 'value' => $warranty, 'link' => '/itadmin/assets'],
                'backup_line' => ['level' => $lines->isEmpty() ? 'critical' : ($lines->whereIn('role', ['Backup', 'Failover'])->isEmpty() ? 'warning' : 'good'),
                    'value' => $lines->count(), 'link' => '/itadmin/isp'],
            ]];
        })->values();

        // ---- KPIs
        $kpis = [
            ['key' => 'devices', 'value' => $assets->count(), 'link' => '/itadmin/assets'],
            ['key' => 'locations', 'value' => $locations->count(), 'link' => '/itadmin/locations'],
            ['key' => 'networks', 'value' => DB::table('it_networks')->where('company_id', $cid)->where(fn ($w) => $w->whereNull('status')->orWhere('status', '<>', 'Inactive'))->count(), 'link' => '/itadmin/networks'],
            ['key' => 'isp', 'value' => $isps->count(), 'link' => '/itadmin/isp'],
            ['key' => 'licenses', 'value' => $active(DB::table('it_licenses')->where('company_id', $cid))->count(), 'link' => '/itadmin/licenses'],
            ['key' => 'services', 'value' => $active(DB::table('it_services')->where('company_id', $cid))->count(), 'link' => '/itadmin/services'],
            ['key' => 'warranty', 'value' => $assets->filter(fn ($a) => $a->warranty_end && Carbon::parse($a->warranty_end)->lt($today))->count(), 'link' => '/itadmin/assets', 'bad' => true],
            ['key' => 'renewals90', 'value' => count(array_filter($items, fn ($i) => Carbon::parse($i['date'])->lte($today->copy()->addDays(90)))), 'link' => null, 'warn' => true],
            ['key' => 'monthly', 'value' => round((float) $isps->sum('monthly_cost') + (float) $active(DB::table('it_licenses')->where('company_id', $cid))->sum('monthly_cost'), 2), 'money' => true],
        ];

        return response()->json(['kpis' => $kpis, 'devices' => $devices, 'categories' => collect(self::CATS)->map(fn ($c, $k) => ['key' => $k, 'label' => $c[0]])->values(),
            'bandwidth' => $bandwidth, 'renewals' => array_values($months), 'renewal_items' => array_slice($items, 0, 40), 'health' => $health]);
    }
}
