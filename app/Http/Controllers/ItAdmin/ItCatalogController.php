<?php

namespace App\Http\Controllers\ItAdmin;

use App\Support\CompanyFiles;
use App\Support\ItAdmin\IpCalc;
use App\Support\ItAdmin\ItCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * IT Admin phase 2 (2026-11-29, from HTD-IT): the list + form kinds of ItCatalog (providers, rooms, ISP connections, VPN tunnels,
 * VPN users, IT services by area), the gallery of each location (private photos) and the network map of a location. The acting
 * company only; itadmin_view to read, itadmin_manage to write.
 *
 *  GET itadmin/c/{kind}?location_id&area&status&search   GET itadmin/c/{kind}/{id}   POST / PUT / DELETE itadmin/c/{kind}[/{id}]
 *  GET itadmin/photos?location_id   POST itadmin/photos (files[])   PUT / DELETE itadmin/photos/{id}   GET itadmin/photos/{id}/file
 *  GET itadmin/network-map?location_id
 */
class ItCatalogController extends ItAdminController
{
    private function kind(string $kind): array
    {
        $k = ItCatalog::kinds()[$kind] ?? null;
        abort_unless($k, 404);

        return $k;
    }

    /** Laravel rules without our 'ref:' rule, and the ref columns => table. */
    private function rules(array $fields, string $prefix = ''): array
    {
        $rules = $refs = [];
        foreach ($fields as $f => $r) {
            $parts = array_map(function ($p) use (&$refs, $f) {
                if (str_starts_with($p, 'ref:')) {
                    $refs[$f] = substr($p, 4);

                    return 'integer';
                }

                return $p;
            }, explode('|', $r));
            $rules[$prefix . $f] = implode('|', $parts);
        }

        return [$rules, $refs];
    }

    private function checkRefs(int $cid, array $refs, array $data, string $prefix = ''): void
    {
        foreach ($refs as $f => $table) {
            if (! empty($data[$f]) && ! DB::table($table)->where('company_id', $cid)->where('id', $data[$f])->exists()) {
                throw ValidationException::withMessages([$prefix . $f => __('Not found in this company.')]);
            }
        }
    }

    public function index(Request $request, string $kind)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $k = $this->kind($kind);
        $t = $k['table'];
        // Purchases keep their status in `state` (the old filter read a column that does not exist).
        $statusCol = isset($k['fields']['status']) ? 'status' : (isset($k['fields']['state']) ? 'state' : null);
        $q = ($kind === 'services' && ($request->filled('itt') || $request->has('colFilters') || $request->filled('_colValues'))
            ? DB::query()->fromSub($this->servicesUnion($cid), 'r') : DB::table("$t as r"))->where('r.company_id', $cid)
            // Licenses: "Expired" also means an expiration date already past.
            ->when($request->filled('status') && $statusCol && ! ($kind === 'licenses' && $request->status === 'Expired'), fn ($q) => $q->where("r.$statusCol", $request->status))
            ->when($kind === 'licenses' && $request->status === 'Expired', fn ($q) => $q->where(fn ($w) => $w->where('r.status', 'Expired')
                ->orWhere(fn ($x) => $x->whereNotNull('r.expiration_date')->where('r.expiration_date', '<', now()->toDateString()))))
            // IT Dashboard indicators (as HTD's ?filters[expires] / [contractEnd]): licenses expired / within 60 days; contracts by end date (90 d).
            ->when($kind === 'licenses' && in_array($request->expires, ['expired', '60'], true), fn ($q) => $request->expires === 'expired'
                ? $q->where('r.expiration_date', '<', now()->toDateString())
                : $q->whereBetween('r.expiration_date', [now()->toDateString(), now()->addDays(60)->toDateString()]))
            ->when(isset($k['fields']['contract_end']) && in_array($request->contract_end, ['active', 'expiring', 'expired', 'none'], true), function ($q) use ($request) {
                $t = now()->toDateString();
                $lim = now()->addDays(90)->toDateString();
                match ($request->contract_end) {
                    'none' => $q->whereNull('r.contract_end'),
                    'expired' => $q->where('r.contract_end', '<', $t),
                    'expiring' => $q->whereBetween('r.contract_end', [$t, $lim]),
                    default => $q->where('r.contract_end', '>', $lim),
                };
            })
            ->when($request->filled('search'), fn ($q) => $q->where(function ($w) use ($k, $request) {
                foreach ($k['search'] as $c) {
                    $w->orWhere("r.$c", 'like', "%{$request->search}%");
                }
            }));
        if ($kind === 'purchases') {
            // HTD-IT's two filters (both on by default in the screen): State and Kind (devices / accessories & supplies).
            $q->when($request->filled('pstate'), fn ($w) => $w->where('r.state', $request->pstate))
                ->when(in_array($request->pkind, ['devices', 'other'], true), fn ($w) => $w->where('r.is_device', $request->pkind === 'devices' ? 1 : 0));
        }
        if ($request->filled('location_id')) {
            $loc = (int) $request->location_id;
            if ($kind === 'vpn') {
                $q->where(fn ($w) => $w->where('r.a_location_id', $loc)->orWhere('r.b_location_id', $loc));
            } elseif ($kind === 'vpn-users') {
                // A VPN user belongs to the location of its firewall.
                $q->whereIn('r.firewall_asset_id', DB::table('it_assets')->where('company_id', $cid)->where('location_id', $loc)->select('id'));
            } elseif ($kind === 'purchases') {
                // A purchase belongs to the locations of the devices it bought.
                $q->whereIn('r.id', DB::table('it_purchase_assets as pa')->join('it_assets as a', 'a.id', '=', 'pa.asset_id')
                    ->where('a.company_id', $cid)->where('a.location_id', $loc)->select('pa.purchase_id'));
            } elseif ($kind === 'applications') {
                // An application belongs to a location through its licenses there.
                $q->whereIn('r.id', DB::table('it_licenses')->where('company_id', $cid)->where('location_id', $loc)->whereNotNull('application_id')->select('application_id'));
            } elseif (isset($k['fields']['location_id'])) {
                $q->where('r.location_id', $loc);
            }
        }
        if ($kind === 'providers' && $request->boolean('multi')) {
            // Providers Multi-Location (HTD-IT 2026-12-09): a tab at 2+ locations (home + another, or two others), active only.
            $q->whereRaw('((r.location_id IS NOT NULL AND EXISTS (SELECT 1 FROM it_provider_branches pb WHERE pb.provider_id = r.id AND pb.location_id <> r.location_id))
                OR (SELECT COUNT(DISTINCT pb2.location_id) FROM it_provider_branches pb2 WHERE pb2.provider_id = r.id) >= 2)')
                ->where(fn ($w) => $w->whereNull('r.status')->orWhere('r.status', '<>', 'Inactive'));
        }
        if ($kind === 'services' && $request->filled('area')) {
            $q->where('r.area', $request->area);
        }
        if ($kind === 'vpn-users' && $request->filled('firewall_asset_id')) {
            $q->where('r.firewall_asset_id', (int) $request->firewall_asset_id);
        }
        // HTD-IT table standard (ItTable.vue): filters = columns, several sorts, column suggestions.
        if ($request->filled('itt') || $request->has('colFilters') || $request->filled('_colValues')) {
            $cols = [];
            foreach ($k['fields'] as $f => $rule) {
                if (in_array($f, $k['encrypted'] ?? [], true)) {
                    continue;
                }
                $type = str_contains($rule, 'date') ? 'date' : (str_contains($rule, 'boolean') ? 'bool'
                    : (str_contains($rule, 'numeric') || str_contains($rule, 'integer') ? 'num' : 'text'));
                $cols[$f] = ['sql' => "r.$f", 'type' => $type];
            }
            if (isset($k['fields']['location_id'])) {
                $q->leftJoin('it_locations as l', 'l.id', '=', 'r.location_id');
                $cols['location'] = ['sql' => 'l.name'];
            }
            if (isset($k['fields']['provider_id'])) {
                $q->leftJoin('it_providers as p', 'p.id', '=', 'r.provider_id');
                $cols['provider'] = ['sql' => 'p.name'];
            }
            if ($kind === 'isp') {
                // HTD-IT's composite columns: "down / up", "WAN ip/prefix gw gateway", "static block/prefix", networks on the line.
                $cols['bandwidth'] = ['sql' => "CONCAT(COALESCE(r.bandwidth_down,''),' / ',COALESCE(r.bandwidth_up,''))"];
                $cols['wan'] = ['sql' => "CONCAT(COALESCE(r.wan_ip,''),'/',COALESCE(r.wan_cidr,''),' gw ',COALESCE(r.wan_gateway,''))"];
                $cols['static'] = ['sql' => "CONCAT(COALESCE(r.static_block,''),'/',COALESCE(r.static_block_cidr,''))"];
                $cols['networks_count'] = ['sql' => '(SELECT COUNT(*) FROM it_networks n WHERE n.isp_id = r.id)', 'type' => 'num'];
                foreach (['firewall_asset_id' => 'firewall', 'router_asset_id' => 'router'] as $c => $as) {
                    $cols[$as] = ['sql' => "(SELECT a.asset_tag FROM it_assets a WHERE a.id = r.$c)"];
                }
            }
            if ($kind === 'applications') {
                $cols['logins'] = ['sql' => "(SELECT COUNT(*) FROM it_credentials c WHERE c.application_id = r.id AND c.status = 'Active')", 'type' => 'num'];
                $cols['source_note'] = ['sql' => 'r.source_note'];
                $cols['created_at'] = ['sql' => 'r.created_at', 'type' => 'date'];
            }
            if ($kind === 'providers') {
                $case = collect(\App\Support\ItAdmin\ItDroplists::areas($cid, 'provider_types'))->map(fn ($a, $t) => 'WHEN ' . DB::getPdo()->quote($t) . ' THEN ' . DB::getPdo()->quote($a))->implode(' ');
                $cols['area'] = ['sql' => "CASE r.service_type $case ELSE 'building' END"];
                // Location: its home + its other locations; several = MultiOffice (HTD-IT).
                $cols['locations'] = ['sql' => "CONCAT_WS(', ', l.name, (SELECT GROUP_CONCAT(DISTINCT bl.name ORDER BY bl.name SEPARATOR ', ') FROM it_provider_branches pb JOIN it_locations bl ON bl.id = pb.location_id WHERE pb.provider_id = r.id AND (r.location_id IS NULL OR pb.location_id <> r.location_id)))"];
                $cols['source_note'] = ['sql' => 'r.source_note'];
                $cols['created_at'] = ['sql' => 'r.created_at', 'type' => 'date'];
            }
            if ($kind === 'services') {
                $cols['it_kind'] = ['sql' => 'r.it_kind'];
                $cols['ticket'] = ['sql' => "COALESCE(NULLIF(r.ticket_url, ''), r.portal_url)"];
                $cols['source_note'] = ['sql' => 'r.source_note'];
                $cols['created_at'] = ['sql' => 'r.created_at', 'type' => 'date'];
                $cols['area'] = ['sql' => 'r.area'];
            }
            if ($kind === 'licenses') {
                $cols['people_names'] = ['sql' => "(SELECT GROUP_CONCAT(TRIM(CONCAT(COALESCE(e.firstname,''),' ',COALESCE(e.lastname,''))) SEPARATOR ', ') FROM it_license_people lp JOIN employees e ON e.id = lp.employee_id WHERE lp.license_id = r.id)"];
                $cols['application'] = ['sql' => '(SELECT ap.name FROM it_applications ap WHERE ap.id = r.application_id)'];
                $cols['source_note'] = ['sql' => 'r.source_note'];
            }
            if ($kind === 'purchases') {
                $cols['linked'] = ['sql' => "(SELECT GROUP_CONCAT(a.asset_tag ORDER BY a.asset_tag SEPARATOR ' ') FROM it_purchase_assets pa JOIN it_assets a ON a.id = pa.asset_id WHERE pa.purchase_id = r.id)"];
                $cols['provider'] = ['sql' => '(SELECT p.name FROM it_providers p WHERE p.id = r.provider_id)'];
                foreach (['asin', 'class', 'source', 'handled_by', 'category', 'part_number', 'order_id'] as $c) {
                    $cols[$c] = ['sql' => "r.$c"];
                }
                $cols['is_device'] = ['sql' => 'r.is_device', 'type' => 'bool'];
                foreach (['received_date', 'handled_at', 'created_at'] as $c) {
                    $cols[$c] = ['sql' => "r.$c", 'type' => 'date'];
                }
            }
            if ($kind === 'rooms') {
                $cols['assets_count'] = ['sql' => "(SELECT COUNT(*) FROM it_assets a WHERE a.room_id = r.id AND a.status <> 'Retired')", 'type' => 'num'];
                $cols['notes'] = ['sql' => 'r.notes'];
                $cols['created_at'] = ['sql' => 'r.created_at', 'type' => 'date'];
            }
            if ($kind === 'vpn-users') {
                $cols['firewall'] = ['sql' => '(SELECT a.asset_tag FROM it_assets a WHERE a.id = r.firewall_asset_id)'];
                $cols['person'] = ['sql' => "COALESCE((SELECT TRIM(CONCAT(COALESCE(e.firstname,''),' ',COALESCE(e.lastname,''))) FROM employees e WHERE e.id = r.employee_id), r.name, r.username)"];
                $cols['ip'] = ['sql' => "IF(r.ip_mode = 'static', r.ip_address, 'DHCP')"];
                $cols['created_at'] = ['sql' => 'r.created_at', 'type' => 'date'];
            }
            if ($kind === 'vpn') {
                // HTD-IT's columns: "location · firewall · public IP" per side, "A ↔ B" locations, each side's ISP connection.
                $loc = fn ($s) => "(SELECT l.name FROM it_locations l WHERE l.id = r.{$s}_location_id)";
                $fw = fn ($s) => "(SELECT a.asset_tag FROM it_assets a WHERE a.id = r.{$s}_firewall_asset_id)";
                foreach (['a', 'b'] as $s) {
                    $cols["side_$s"] = ['sql' => "CONCAT_WS(' · ', COALESCE({$loc($s)}, '—'), COALESCE({$fw($s)}, 'no firewall'), r.{$s}_public_ip)"];
                    $cols["{$s}_isp"] = ['sql' => "(SELECT i.name FROM it_isp_connections i WHERE i.id = r.{$s}_isp_id)"];
                }
                $cols['locations'] = ['sql' => "CONCAT(COALESCE({$loc('a')}, '—'), ' ↔ ', COALESCE({$loc('b')}, '—'))"];
                $cols['source_note'] = ['sql' => 'r.source_note'];
                $cols['created_at'] = ['sql' => 'r.created_at', 'type' => 'date'];
            }
            $cols['id'] = ['sql' => 'r.id', 'type' => 'num'];

            return \App\Support\ItAdmin\ItTable::respond($request, $q, $cols, [
                'select' => ['r.*'], 'countKey' => $kind === 'services' ? 'r.uid' : 'r.id', 'status' => isset($k['fields']['status']) ? "r.status = 'Active'" : null, 'defaultSort' => [$kind === 'purchases' ? 'order_date' : $k['order'], $kind === 'purchases' ? 'desc' : 'asc'],
                'after' => fn ($rows) => $this->labels($cid, $kind, $rows),
                'extra' => $kind === 'services' ? ['area_counts' => DB::query()->fromSub($this->servicesUnion($cid), 'u')
                    ->select('area', DB::raw('count(*) c'))->groupBy('area')->pluck('c', 'area')] : [],
            ]);
        }
        $total = (clone $q)->count();
        $sortable = array_merge(array_keys($k['fields']), ['id']);
        $sort = in_array($request->SortField, $sortable, true) ? 'r.' . $request->SortField : 'r.' . $k['order'];
        $limit = (int) ($request->limit ?: 20);
        $rows = $q->orderBy($sort, $request->SortType === 'desc' ? 'desc' : 'asc')
            ->offset(max(0, ((int) $request->page - 1) * $limit))->limit($limit > 0 ? $limit : 100000)->get(['r.*']);
        $this->labels($cid, $kind, $rows);
        $extra = [];
        if ($kind === 'services') {
            $extra['area_counts'] = DB::table('it_services')->where('company_id', $cid)->select('area', DB::raw('count(*) c'))->groupBy('area')->pluck('c', 'area');
        }

        return response()->json(['rows' => $rows, 'totalRows' => $total] + $extra);
    }

    /**
     * HTD-IT's Services list = it_services ∪ the ISP connections (not the home ones): what a location receives. Each row says
     * where it comes from (src service | isp, uid unique); an ISP line is the "Internet" area, always IT.
     */
    private function servicesUnion(int $cid)
    {
        $itCats = array_keys(array_filter(\App\Support\ItAdmin\ItDroplists::areas($cid, 'service_categories'), fn ($a) => $a !== 'building'));
        $quoted = implode(',', array_map(fn ($c) => DB::getPdo()->quote($c), $itCats)) ?: "''";
        $svc = DB::table('it_services')->where('company_id', $cid)->selectRaw("id, CONCAT('s', id) as uid, 'service' as src, company_id, location_id, provider_id, name, category, area,
            IF(category IN ($quoted), 'IT', 'Other') as it_kind, description, support_phone, support_email, ticket_url, portal_url, account_number, account_phone,
            cost, billing_frequency, contract_start, contract_end, contract_term, auto_renew, cancellation_notice, contract_number, notes, source_note, status, created_at");
        $isp = DB::table('it_isp_connections')->where('company_id', $cid)->whereNull('home_network_id')->selectRaw("id, CONCAT('i', id) as uid, 'isp' as src, company_id, location_id, provider_id, name,
            COALESCE(connection_type, 'Internet') as category, 'internet' as area, 'IT' as it_kind, NULL as description,
            (SELECT p.support_phone FROM it_providers p WHERE p.id = it_isp_connections.provider_id) as support_phone, NULL as support_email, NULL as ticket_url, portal_url,
            account_number, account_phone, monthly_cost as cost, 'Monthly' as billing_frequency, install_date as contract_start, contract_end, contract_term,
            NULL as auto_renew, NULL as cancellation_notice, circuit_id as contract_number, notes, source_note, status, created_at");

        return $svc->unionAll($isp);
    }

    /** Names for the ids of the rows (location, provider, devices, employee...). */
    private function labels(int $cid, string $kind, $rows): void
    {
        $ids = fn ($col) => $rows->pluck($col)->filter()->unique()->values()->all();
        $locs = DB::table('it_locations')->where('company_id', $cid)->pluck('name', 'id');
        $provs = DB::table('it_providers')->where('company_id', $cid)->whereIn('id', array_merge($ids('provider_id')))->pluck('name', 'id');
        $assetCols = array_values(array_intersect(['firewall_asset_id', 'router_asset_id', 'a_firewall_asset_id', 'b_firewall_asset_id'], array_keys((array) ($rows->first() ?? []))));
        $assetIds = collect($assetCols)->flatMap(fn ($c) => $ids($c))->unique()->all();
        $assets = DB::table('it_assets')->where('company_id', $cid)->whereIn('id', $assetIds ?: [0])->pluck('asset_tag', 'id');
        $emps = DB::table('employees')->whereIn('id', $ids('employee_id') ?: [0])->get(['id', 'firstname', 'lastname'])->mapWithKeys(fn ($e) => [$e->id => trim($e->firstname . ' ' . $e->lastname)]);
        $isps = DB::table('it_isp_connections')->where('company_id', $cid)->pluck('name', 'id');
        foreach ($rows as $r) {
            foreach (['location_id' => 'location', 'a_location_id' => 'a_location', 'b_location_id' => 'b_location'] as $c => $as) {
                if (property_exists($r, $c)) {
                    $r->$as = $locs[$r->$c] ?? null;
                }
            }
            if (property_exists($r, 'provider_id')) {
                $r->provider = $provs[$r->provider_id] ?? null;
            }
            foreach ($assetCols as $c) {
                $r->{str_replace('_asset_id', '', $c)} = $assets[$r->$c] ?? null;
            }
            if (property_exists($r, 'employee_id')) {
                $r->employee = $emps[$r->employee_id] ?? null;
            }
            foreach (['a_isp_id' => 'a_isp', 'b_isp_id' => 'b_isp'] as $c => $as) {
                if (property_exists($r, $c)) {
                    $r->$as = $isps[$r->$c] ?? null;
                }
            }
            foreach (['a_network_ids', 'b_network_ids'] as $c) {
                if (property_exists($r, $c)) {
                    $r->$c = json_decode((string) $r->$c, true) ?: [];
                }
            }
            if ($kind === 'isp') {
                $r->ips = DB::table('it_isp_ips')->where('isp_id', $r->id)->orderBy('id')->get(['id', 'ip', 'label', 'asset_id']);
                $r->wan_mask = $r->wan_cidr !== null ? IpCalc::mask((int) $r->wan_cidr) : null;
                $r->bandwidth = ($r->bandwidth_down || $r->bandwidth_up) ? ($r->bandwidth_down ?: '—') . ' / ' . ($r->bandwidth_up ?: '—') : null;
                $r->wan = $r->wan_ip ? $r->wan_ip . ($r->wan_cidr !== null ? '/' . $r->wan_cidr : '') . ($r->wan_gateway ? ' gw ' . $r->wan_gateway : '') : null;
                $r->static = $r->static_block ? $r->static_block . ($r->static_block_cidr !== null ? '/' . $r->static_block_cidr : '') : null;
                $r->networks_count = DB::table('it_networks')->where('isp_id', $r->id)->count();
            }
            if ($kind === 'services' && ($r->src ?? 'service') === 'service') {
                $r->contacts = DB::table('it_service_contacts')->where('service_id', $r->id)->orderBy('sort_order')->get(['id', 'name', 'role', 'phone', 'ivr', 'email']);
            }
            if ($kind === 'providers') {
                $r->area = \App\Support\ItAdmin\ItDroplists::areas($cid, 'provider_types')[$r->service_type] ?? 'building';
                $other = DB::table('it_provider_branches as pb')->join('it_locations as bl', 'bl.id', '=', 'pb.location_id')->where('pb.provider_id', $r->id)
                    ->when($r->location_id, fn ($w) => $w->where('pb.location_id', '<>', $r->location_id))->distinct()->orderBy('bl.name')->pluck('bl.name');
                $r->locations = collect([$r->location ?? null])->merge($other)->filter()->implode(', ');
                $r->used = DB::table('it_isp_connections')->where('provider_id', $r->id)->count() + DB::table('it_services')->where('provider_id', $r->id)->count();
                $r->branches = DB::table('it_provider_branches')->where('provider_id', $r->id)->orderBy('id')->get(['id', 'location_id', 'account_number', 'circuit_id', 'bandwidth', 'monthly_cost', 'contract_end', 'support_phone', 'notes']);
                $r->contacts = DB::table('it_provider_contacts')->where('provider_id', $r->id)->orderBy('id')->get(['id', 'location_id', 'name', 'role', 'phone', 'ext', 'mobile', 'email', 'notes']);
            }
            if ($kind === 'licenses') {
                $r->people = DB::table('it_license_people')->where('license_id', $r->id)->orderBy('id')->get(['id', 'employee_id', 'asset_id', 'assigned_on']);
                $r->used_seats = count($r->people);
                $names = DB::table('employees')->whereIn('id', $r->people->pluck('employee_id')->filter()->all() ?: [0])->get(['firstname', 'lastname'])
                    ->map(fn ($e) => trim($e->firstname . ' ' . $e->lastname));
                $r->people_names = $names->implode(', ');
                $r->application = $r->application_id ? DB::table('it_applications')->where('id', $r->application_id)->value('name') : null;
            }
            if ($kind === 'applications') {
                $r->links = json_decode((string) $r->links, true) ?: [];
                $r->contacts = DB::table('it_application_contacts')->where('application_id', $r->id)->orderBy('sort_order')->get(['id', 'kind', 'name', 'role', 'phone', 'ivr', 'email']);
                $r->licenses = DB::table('it_licenses')->where('company_id', $cid)->where('application_id', $r->id)->count();
                $r->logo_url = $r->logo ? '/' . ltrim($r->logo, '/') : null;
                $r->logins = DB::table('it_credentials')->where('application_id', $r->id)->where('status', 'Active')->count();
            }
            if ($kind === 'purchases') {
                $r->assets = DB::table('it_purchase_assets as pa')->join('it_assets as a', 'a.id', '=', 'pa.asset_id')->where('pa.purchase_id', $r->id)->get(['pa.asset_id', 'a.asset_tag']);
                $r->linked = $r->assets->pluck('asset_tag')->implode(' ');
            }
            if ($kind === 'rooms') {
                $r->assets_count = DB::table('it_assets')->where('room_id', $r->id)->where('status', '<>', 'Retired')->count();
            }
            // Encrypted fields: never in a list; the record (show) decrypts them for whoever may edit.
            foreach (ItCatalog::kinds()[$kind]['encrypted'] ?? [] as $f) {
                $r->{"has_$f"} = (bool) $r->$f;
                $r->$f = null;
            }
        }
    }

    public function show(Request $request, string $kind, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $k = $this->kind($kind);
        $rows = DB::table($k['table'])->where('company_id', $cid)->where('id', $id)->get();
        abort_unless($rows->count(), 404);
        $raw = (array) $rows->first();
        $this->labels($cid, $kind, $rows);
        $row = $rows->first();
        if (! empty($k['encrypted']) && $this->can($request, 'itadmin_manage')) {
            foreach ($k['encrypted'] as $f) {
                $row->$f = $raw[$f] ? rescue(fn () => \Illuminate\Support\Facades\Crypt::decryptString($raw[$f]), null, false) : null;
            }
        }

        if ($kind === 'vpn' && $this->can($request, 'itadmin_passwords')) {
            // The pre-shared key, plain to whoever opens the vault (as HTD-IT shows it to the Super Admin); the view is logged.
            $cred = DB::table('it_credentials')->where('company_id', $cid)->where('vpn_id', $id)->where('category', 'VPN')->orderBy('id')->first();
            $row->preshared_key = $cred && $cred->password ? rescue(fn () => \Illuminate\Support\Facades\Crypt::decryptString($cred->password), null, false) : null;
            if ($row->preshared_key !== null) {
                $this->vaultLog($request, $cid, $cred, 'Viewed the pre-shared key from the VPN tunnel');
            }
        }

        return response()->json(['row' => $row]);
    }

    private function vaultLog(Request $request, int $cid, object $cred, string $action): void
    {
        DB::table('it_credential_logs')->insert(['company_id' => $cid, 'credential_id' => $cred->id, 'credential_name' => $cred->name,
            'user_id' => $request->user('api')->id, 'action' => $action, 'ip' => $request->ip(), 'created_at' => now()]);
    }

    /** VPN tunnel: the pre-shared key into the Passwords vault (one entry per tunnel, category VPN); the old key goes to its history. */
    private function savePsk(Request $request, int $cid, int $id, string $name): void
    {
        if (! $request->has('preshared_key') || ! $this->can($request, 'itadmin_passwords')) {
            return;
        }
        $psk = trim((string) $request->input('preshared_key'));
        $cred = DB::table('it_credentials')->where('company_id', $cid)->where('vpn_id', $id)->where('category', 'VPN')->orderBy('id')->first();
        $old = $cred && $cred->password ? rescue(fn () => \Illuminate\Support\Facades\Crypt::decryptString($cred->password), null, false) : null;
        if ($psk === (string) $old) {
            return;
        }
        $enc = $psk === '' ? null : \Illuminate\Support\Facades\Crypt::encryptString($psk);
        $uid = $request->user('api')->id;
        if ($cred) {
            if ($cred->password) {
                DB::table('it_credential_history')->insert(['credential_id' => $cred->id, 'field' => 'password', 'value' => $cred->password, 'changed_by' => $uid, 'created_at' => now()]);
            }
            DB::table('it_credentials')->where('id', $cred->id)->update(['password' => $enc, 'updated_by' => $uid, 'updated_at' => now()]);
        } elseif ($enc) {
            $cid2 = DB::table('it_credentials')->insertGetId(['company_id' => $cid, 'name' => mb_substr("$name — pre-shared key", 0, 191), 'category' => 'VPN',
                'password' => $enc, 'vpn_id' => $id, 'status' => 'Active', 'created_by' => $uid, 'updated_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);
            $cred = DB::table('it_credentials')->where('id', $cid2)->first();
        }
        if ($cred) {
            $this->vaultLog($request, $cid, $cred, 'Changed the pre-shared key from the VPN tunnel');
        }
    }

    /**
     * Firewall VPN user: its vault entry (category "VPN client", asset = the firewall, the person) kept in step with the user;
     * the password is set / changed only by whoever opens the vault, blank = keep (HTD-IT VpnClientsController::savePassword).
     */
    public function vpnUserPassword(Request $request, int $cid, int $id): void
    {
        $u = DB::table('it_vpn_users')->where('id', $id)->first();
        $name = $u->employee_id ? (DB::table('employees')->where('id', $u->employee_id)->selectRaw("TRIM(CONCAT(COALESCE(firstname,''),' ',COALESCE(lastname,''))) n")->value('n') ?: $u->username) : ($u->name ?: $u->username);
        $cred = $u->credential_id ? DB::table('it_credentials')->where('company_id', $cid)->where('id', $u->credential_id)->first() : null;
        $sync = ['name' => mb_substr($name, 0, 191), 'username' => $u->username, 'status' => $u->status, 'employee_id' => $u->employee_id, 'asset_id' => $u->firewall_asset_id];
        if ($cred) {
            DB::table('it_credentials')->where('id', $cred->id)->update($sync + ['updated_at' => now()]);
        }
        $pw = (string) $request->input('password', '');
        if (trim($pw) === '' || ! $this->can($request, 'itadmin_passwords')) {
            return;
        }
        $uid = $request->user('api')->id;
        $enc = \Illuminate\Support\Facades\Crypt::encryptString($pw);
        if ($cred) {
            $old = $cred->password ? rescue(fn () => \Illuminate\Support\Facades\Crypt::decryptString($cred->password), null, false) : null;
            if ($old === $pw) {
                return;
            }
            if ($cred->password) {
                DB::table('it_credential_history')->insert(['credential_id' => $cred->id, 'field' => 'password', 'value' => $cred->password, 'changed_by' => $uid, 'created_at' => now()]);
            }
            DB::table('it_credentials')->where('id', $cred->id)->update(['password' => $enc, 'updated_by' => $uid, 'updated_at' => now()]);
            $this->vaultLog($request, $cid, (object) ['id' => $cred->id, 'name' => $sync['name']], 'Changed the password from the firewall VPN user');

            return;
        }
        $locId = DB::table('it_assets')->where('id', $u->firewall_asset_id)->value('location_id');
        $credId = DB::table('it_credentials')->insertGetId($sync + ['company_id' => $cid, 'category' => 'VPN client', 'password' => $enc, 'location_id' => $locId,
            'created_by' => $uid, 'updated_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('it_vpn_users')->where('id', $id)->update(['credential_id' => $credId]);
        $this->vaultLog($request, $cid, (object) ['id' => $credId, 'name' => $sync['name']], 'Created from the firewall VPN user');
    }

    public function save(Request $request, string $kind, ?int $id = null)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $k = $this->kind($kind);
        [$rules, $refs] = $this->rules($k['fields']);
        $childRefs = [];
        foreach ($k['jsonrows'] ?? [] as $name => $jf) {
            foreach ($jf as $f => $r) {
                $rules["$name.*.$f"] = $r;
            }
            $rules[$name] = 'nullable|array|max:50';
        }
        foreach ($k['children'] ?? [] as $name => $c) {
            // An empty line of the form (nothing typed) is not a row.
            if (is_array($request->input($name))) {
                $request->merge([$name => array_values(array_filter($request->input($name), fn ($r) => is_array($r)
                    && array_filter(array_intersect_key($r, $c['fields']), fn ($v) => $v !== null && $v !== '')))]);
            }
            [$cr, $crefs] = $this->rules($c['fields'], "$name.*.");
            $rules += [$name => 'nullable|array'] + $cr;
            $childRefs[$name] = $crefs;
        }
        $d = $request->validate($rules);
        $this->checkRefs($cid, $refs, $d);
        foreach ($childRefs as $name => $crefs) {
            foreach ((array) ($d[$name] ?? []) as $i => $row) {
                $this->checkRefs($cid, $crefs, $row, "$name.$i.");
            }
        }
        if ($id && ! DB::table($k['table'])->where('company_id', $cid)->where('id', $id)->exists()) {
            abort(404);
        }
        $row = array_intersect_key($d, $k['fields']);
        foreach (array_keys($k['fields']) as $f) {
            if (str_contains($k['fields'][$f], 'boolean')) {
                $row[$f] = ! empty($d[$f]);
            }
        }
        foreach ($k['json'] ?? [] as $f) {
            $row[$f] = json_encode(array_values(array_map('intval', (array) ($d[$f] ?? []))));
        }
        if (array_key_exists('status', $k['fields'])) {
            $row['status'] = $d['status'] ?? 'Active';
        }
        if ($kind === 'services') {
            $row['area'] = ItCatalog::areaOf($d['category'] ?? null, null, $cid);
        }
        foreach ($k['jsonrows'] ?? [] as $name => $jf) {
            if (array_key_exists($name, $d)) {
                $row[$name] = json_encode(array_values(array_filter(array_map(fn ($x) => array_intersect_key((array) $x, $jf), (array) $d[$name]),
                    fn ($x) => array_filter($x, fn ($v) => $v !== null && $v !== ''))), JSON_UNESCAPED_UNICODE);
            }
        }
        foreach ($k['encrypted'] ?? [] as $f) {
            $v = $d[$f] ?? null;
            if ($v !== null && $v !== '') {
                $row[$f] = \Illuminate\Support\Facades\Crypt::encryptString($v);
            } elseif ($id && ! $request->boolean("clear_$f")) {
                unset($row[$f]);                                           // blank on an edit = keep the stored one
            } else {
                $row[$f] = null;
            }
        }
        if ($kind === 'purchases') {
            $linked = count((array) ($d['assets'] ?? []));
            $row['state'] = ($d['state'] ?? null) === 'non_inventory' ? 'non_inventory' : ($linked && $linked >= (int) ($d['quantity'] ?? 1) ? 'assets' : 'pending');
            $row['quantity'] = $d['quantity'] ?? 1;
        }
        if ($kind === 'isp' && ! empty($d['wan_ip']) && isset($d['wan_cidr']) && ! empty($d['wan_gateway']) && ! IpCalc::contains($d['wan_ip'], (int) $d['wan_cidr'], $d['wan_gateway'])) {
            throw ValidationException::withMessages(['wan_gateway' => __('The gateway is not inside the WAN network.')]);
        }
        if ($kind === 'providers' && array_key_exists('other_service_types', $row)) {
            // "Also provides" (HTD-IT 2026-12-18): pills of the Service type list; a type typed there joins the list.
            $known = collect(\App\Support\ItAdmin\ItDroplists::all($cid, 'service_types'))->keys()->mapWithKeys(fn ($v) => [mb_strtolower($v) => (string) $v]);
            $types = [];
            foreach (\App\Support\ItAdmin\ItDroplists::splitTypes($row['other_service_types']) as $t) {
                if (! isset($known[mb_strtolower($t)])) {
                    DB::table('it_droplist_options')->insertOrIgnore(['company_id' => $cid, 'list' => 'service_types', 'value' => $t, 'area' => 'building', 'active' => 1,
                        'sort_order' => (int) DB::table('it_droplist_options')->where('company_id', $cid)->where('list', 'service_types')->max('sort_order') + 1,
                        'created_at' => now(), 'updated_at' => now()]);
                    $known[mb_strtolower($t)] = $t;
                }
                $types[] = $known[mb_strtolower($t)];
            }
            $types = array_values(array_unique(array_diff($types, [(string) ($row['service_type'] ?? '')])));
            $row['other_service_types'] = $types ? mb_substr(implode(', ', $types), 0, 255) : null;
            \App\Support\ItAdmin\ItDroplists::forget();
        }
        if ($kind === 'providers') {
            // Code: the next free PRV-#### of the company when empty; never two providers with the same code.
            $code = trim((string) ($d['provider_code'] ?? ''));
            if ($code === '') {
                $max = DB::table('it_providers')->where('company_id', $cid)->where('provider_code', 'like', 'PRV-%')->pluck('provider_code')->map(fn ($c) => (int) substr($c, 4))->max() ?? 0;
                $code = sprintf('PRV-%04d', $max + 1);
            } elseif (DB::table('it_providers')->where('company_id', $cid)->where('provider_code', $code)->where('id', '<>', $id ?? 0)->exists()) {
                throw ValidationException::withMessages(['provider_code' => __('Another provider already has the code :code.', ['code' => $code])]);
            }
            $row['provider_code'] = $code;
        }
        if ($kind === 'licenses') {
            // License ID: the next free LIC-#### of the company when empty; never two licenses with the same ID.
            $code = trim((string) ($d['license_code'] ?? ''));
            if ($code === '') {
                $max = DB::table('it_licenses')->where('company_id', $cid)->where('license_code', 'like', 'LIC-%')->pluck('license_code')->map(fn ($c) => (int) substr($c, 4))->max() ?? 0;
                $code = sprintf('LIC-%04d', $max + 1);
            } elseif (DB::table('it_licenses')->where('company_id', $cid)->where('license_code', $code)->where('id', '<>', $id ?? 0)->exists()) {
                throw ValidationException::withMessages(['license_code' => __('Another license already has the ID :code.', ['code' => $code])]);
            }
            $row['license_code'] = $code;
        }
        if ($kind === 'vpn-users') {
            // As HTD-IT VpnClientsController::save: an employee takes the name from the employee, no name = the username; DHCP has
            // no IP; a static IP must be a usable host of the firewall's VPN pool(s) and nobody else's; one username per firewall.
            $fw = (int) $d['firewall_asset_id'];
            if (DB::table('it_vpn_users')->where('company_id', $cid)->where('firewall_asset_id', $fw)->where('username', $d['username'])->where('id', '<>', $id ?? 0)->exists()) {
                throw ValidationException::withMessages(['username' => __('This firewall already has a VPN user with that username.')]);
            }
            $row['name'] = ! empty($d['employee_id']) ? null : (trim((string) ($d['name'] ?? '')) ?: $d['username']);
            if ($d['ip_mode'] !== 'static') {
                $row['ip_address'] = null;
            } else {
                $ip = $d['ip_address'];
                $pools = DB::table('it_networks')->where('company_id', $cid)->where('type', 'VPN')->where('linked_asset_id', $fw)->get(['network_address', 'cidr']);
                if ($pools->isNotEmpty() && ! $pools->contains(fn ($p) => IpCalc::network($ip, (int) $p->cidr) === $p->network_address
                    && $ip !== $p->network_address && $ip !== IpCalc::broadcast($p->network_address, (int) $p->cidr))) {
                    throw ValidationException::withMessages(['ip_address' => __('Not a usable IP of the VPN pool (:pools).', ['pools' => $pools->map(fn ($p) => "$p->network_address/$p->cidr")->join(', ')])]);
                }
                $taken = DB::table('it_vpn_users')->where('company_id', $cid)->where('firewall_asset_id', $fw)->where('ip_mode', 'static')->where('ip_address', $ip)->where('id', '<>', $id ?? 0)->value('username');
                if ($taken) {
                    throw ValidationException::withMessages(['ip_address' => __(':ip is already the static IP of :user.', ['ip' => $ip, 'user' => $taken])]);
                }
            }
        }
        if ($kind === 'vpn') {
            // Each side's location = its firewall's (HTD-IT: the tunnel belongs to both locations).
            foreach (['a', 'b'] as $s) {
                $fw = $d["{$s}_firewall_asset_id"] ?? null;
                $row["{$s}_location_id"] = $fw ? DB::table('it_assets')->where('id', $fw)->value('location_id') : null;
            }
        }
        $row['updated_at'] = now();

        $id = DB::transaction(function () use ($k, $cid, $id, $row, $d) {
            if ($id) {
                DB::table($k['table'])->where('id', $id)->update($row);
            } else {
                $id = DB::table($k['table'])->insertGetId($row + ['company_id' => $cid, 'created_at' => now()]);
            }
            foreach ($k['children'] ?? [] as $name => $c) {
                if (! array_key_exists($name, $d)) {
                    continue;                                              // children not sent: left as they are
                }
                DB::table($c['table'])->where($c['fk'], $id)->delete();
                foreach (array_values((array) $d[$name]) as $i => $child) {
                    $vals = array_intersect_key($child, $c['fields']);
                    if (! array_filter($vals, fn ($v) => $v !== null && $v !== '')) {
                        continue;
                    }
                    if (\Illuminate\Support\Facades\Schema::hasColumn($c['table'], 'sort_order')) {
                        $vals['sort_order'] = $i;
                    }
                    DB::table($c['table'])->insert($vals + [$c['fk'] => $id, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            if ($k['table'] === 'it_purchases') {
                // Each device it bought gets the purchase date / provider when it has none, and the order in its Source.
                $p = DB::table('it_purchases')->where('id', $id)->first();
                foreach (DB::table('it_purchase_assets')->where('purchase_id', $id)->pluck('asset_id') as $aid) {
                    $a = DB::table('it_assets')->where('id', $aid)->first();
                    $set = array_filter(['purchase_date' => $a->purchase_date ? null : $p->order_date, 'provider_id' => $a->provider_id ? null : $p->provider_id]);
                    $note = 'Purchase ' . ($p->order_id ?: '#' . $p->id) . ($p->order_date ? " ({$p->order_date})" : '') . ': ' . mb_substr($p->title, 0, 80);
                    if (! str_contains((string) $a->source_note, $note)) {
                        $set['source_note'] = trim(trim((string) $a->source_note) . "\n" . $note);
                    }
                    if ($set) {
                        DB::table('it_assets')->where('id', $aid)->update($set + ['updated_at' => now()]);
                    }
                }
            }

            return $id;
        });
        if ($kind === 'vpn') {
            $this->savePsk($request, $cid, $id, $d['name']);
        }
        if ($kind === 'vpn-users') {
            $this->vpnUserPassword($request, $cid, $id);
        }
        if ($kind === 'providers') {
            // A MultiBranch provider gets its application (HTD-IT 2026-12-17).
            \App\Support\ItAdmin\ProviderApplication::sync($cid, $id);
        }

        return response()->json(['success' => true, 'id' => $id]);
    }

    /** The Status switch of the list (HTD-IT table standard): Active <-> Inactive in place. */
    /**
     * HTD-IT's inline editing of the lists (htd-table.js): one field at a time, with the kind's own rules.
     * POST itadmin/c/{kind}/{id}/inline { field, value }. Never an encrypted field (keys, passwords).
     */
    public function inline(Request $request, string $kind, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $k = $this->kind($kind);
        $field = (string) $request->input('field');
        abort_unless(isset($k['fields'][$field]) && ! in_array($field, $k['encrypted'] ?? [], true)
            && ! preg_match('/password|secret|psk|_key$/', $field), 422, __('This field cannot be edited here.'));
        abort_unless(DB::table($k['table'])->where('company_id', $cid)->where('id', $id)->exists(), 404);
        $value = $request->input('value');
        $value = is_string($value) ? trim($value) : $value;
        $value = $value === '' ? null : $value;
        [$rules, $refs] = $this->rules([$field => $k['fields'][$field]]);
        $data = validator([$field => $value], $rules)->validate();
        $this->checkRefs($cid, $refs, $data);
        DB::table($k['table'])->where('id', $id)->update([$field => $data[$field] ?? null, 'updated_at' => now()]);

        return response()->json(['success' => true, 'message' => __('Saved')]);
    }

    public function status(Request $request, string $kind, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $k = $this->kind($kind);
        abort_unless(isset($k['fields']['status']), 404);
        $n = DB::table($k['table'])->where('company_id', $cid)->where('id', $id)
            ->update(['status' => $request->boolean('active') ? 'Active' : 'Inactive', 'updated_at' => now()]);
        abort_unless($n, 404);
        if ($kind === 'vpn-users') {
            // Its vault entry is switched on / off with it (HTD-IT).
            $credId = DB::table('it_vpn_users')->where('id', $id)->value('credential_id');
            $credId && DB::table('it_credentials')->where('company_id', $cid)->where('id', $credId)->update(['status' => $request->boolean('active') ? 'Active' : 'Inactive', 'updated_at' => now()]);
        }

        return response()->json(['success' => true]);
    }

    public function destroy(Request $request, string $kind, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $k = $this->kind($kind);
        abort_unless(DB::table($k['table'])->where('company_id', $cid)->where('id', $id)->exists(), 404);
        if ($kind === 'providers') {
            $used = DB::table('it_isp_connections')->where('provider_id', $id)->count() + DB::table('it_services')->where('provider_id', $id)->count();
            abort_if($used, 422, __('This provider has :n internet lines or services: change them first.', ['n' => $used]));
        }
        if ($kind === 'rooms') {
            DB::table('it_assets')->where('company_id', $cid)->where('room_id', $id)->update(['room_id' => null]);
            DB::table('it_photos')->where('company_id', $cid)->where('room_id', $id)->update(['room_id' => null]);
        }
        if ($kind === 'vpn-users') {
            // The vault keeps its password, switched off (HTD-IT).
            $credId = DB::table('it_vpn_users')->where('company_id', $cid)->where('id', $id)->value('credential_id');
            $credId && DB::table('it_credentials')->where('company_id', $cid)->where('id', $credId)->update(['status' => 'Inactive', 'updated_at' => now()]);
        }
        if ($kind === 'isp') {
            DB::table('it_networks')->where('company_id', $cid)->where('isp_id', $id)->update(['isp_id' => null]);
        }
        DB::transaction(function () use ($k, $id) {
            foreach ($k['children'] ?? [] as $c) {
                DB::table($c['table'])->where($c['fk'], $id)->delete();
            }
            DB::table($k['table'])->where('id', $id)->delete();
        });

        return response()->json(['success' => true]);
    }

    /** An application's logo (public: only a picture). */
    /**
     * The application's info modal (HTD-IT Applications Cards): General (open it, support, contacts, links, notes), its Logins
     * (vault entries, never a password: revealed one by one through the vault, logged; only with the vault permission) and its
     * Procedures (Knowledge Base articles of the application).
     */
    public function appInfo(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $rows = DB::table('it_applications')->where('company_id', $cid)->where('id', $id)->get();
        abort_unless($rows->count(), 404);
        $this->labels($cid, 'applications', $rows);
        $app = $rows->first();
        $app->provider_support = $app->provider_id ? DB::table('it_providers')->where('id', $app->provider_id)->value('support_phone') : null;
        $logins = $this->can($request, 'itadmin_passwords')
            ? DB::table('it_credentials as c')->leftJoin('it_locations as l', 'l.id', '=', 'c.location_id')->where('c.company_id', $cid)->where('c.application_id', $id)
                ->orderByRaw("c.status = 'Inactive'")->orderBy('l.name')->orderBy('c.name')
                ->get(['c.id', 'c.name', 'c.username', 'c.url', 'c.status', 'l.name as location', DB::raw('c.password IS NOT NULL as has_password')])
            : null;
        $procedures = DB::table('it_kb_articles')->where('company_id', $cid)->where('status', 'Active')   // a procedure can be about several apps (it_kb_article_applications)
            ->whereIn('id', DB::table('it_kb_article_applications')->where('application_id', $id)->select('article_id'))
            ->orderBy('number')->get(['id', 'number', 'title', 'subtitle', 'category']);

        // HTD-IT v323/v326 (2026-12-22): the app's own licenses for its Licenses tab (hidden when none).
        $licenses = DB::table('it_licenses as x')->leftJoin('it_locations as l', 'l.id', '=', 'x.location_id')
            ->where('x.company_id', $cid)->where('x.application_id', $id)
            ->orderByRaw("x.status = 'Inactive'")->orderBy('l.name')->orderBy('x.account')
            ->get(['x.id', 'x.product', 'x.type', 'x.account', 'x.serial_number', 'x.seats', 'x.expiration_date', 'x.status', 'x.location_id', 'l.name as location']);
        $categories = DB::table('it_droplist_options')->where('company_id', $cid)->where('list', 'app_categories')->where('active', 1)
            ->orderBy('value')->pluck('value');

        return response()->json(['app' => $app, 'logins' => $logins, 'procedures' => $procedures, 'licenses' => $licenses, 'categories' => $categories]);
    }

    /**
     * POST applications/{id}/category (HTD-IT v325, 2026-12-22): the Category in the app modal's header, editable with
     * add-new -- a value not in the list yet becomes an `app_categories` droplist option of the company.
     */
    public function appCategory(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        abort_unless(DB::table('it_applications')->where('company_id', $cid)->where('id', $id)->exists(), 404);
        $request->validate(['value' => 'nullable|string|max:100']);
        $value = trim((string) $request->input('value'));
        if ($value !== '' && ! DB::table('it_droplist_options')->where('company_id', $cid)->where('list', 'app_categories')->where('value', $value)->exists()) {
            DB::table('it_droplist_options')->insert(['company_id' => $cid, 'list' => 'app_categories', 'value' => $value, 'active' => 1,
                'sort_order' => (int) DB::table('it_droplist_options')->where('company_id', $cid)->where('list', 'app_categories')->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('it_applications')->where('id', $id)->update(['category' => $value === '' ? null : $value, 'updated_at' => now()]);

        return response()->json(['success' => true, 'message' => __('Saved')]);
    }

    /**
     * POST providers/quick (HTD-IT v328, 2026-12-22): a provider added from a form's Provider field (name, website, phone)
     * without leaving the form. Returns {id, name} for the select.
     */
    public function providerQuick(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['name' => 'required|string|max:150', 'website' => 'nullable|string|max:255', 'phone' => 'nullable|string|max:60',
            'location_id' => 'nullable|integer']);
        $name = trim($d['name']);
        $existing = DB::table('it_providers')->where('company_id', $cid)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first(['id', 'name']);
        if ($existing) {
            return response()->json(['id' => $existing->id, 'name' => $existing->name, 'existing' => true]);
        }
        $loc = ! empty($d['location_id']) && DB::table('it_locations')->where('company_id', $cid)->where('id', $d['location_id'])->exists() ? (int) $d['location_id'] : null;
        $id = DB::table('it_providers')->insertGetId(['company_id' => $cid, 'name' => $name, 'website' => $d['website'] ?? null, 'phone' => $d['phone'] ?? null,
            'location_id' => $loc, 'all_locations' => $loc ? 0 : 1, 'status' => 'Active', 'source_note' => 'Quick add', 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['id' => $id, 'name' => $name, 'existing' => false]);
    }

    /**
     * GET providers/{id}/summary?location_id= (HTD-IT v317/v321/v322, 2026-12-21/22): the provider's quick view --
     * General, one tab per LOCATION it serves (its home location = its own account fields, the others = it_provider_branches,
     * or a location where it gives a service), and Logins. Opened from a location: the client starts on that tab and hides
     * the others behind "All locations (N)". Read-only; Edit opens the provider form.
     */
    public function providerSummary(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $p = DB::table('it_providers')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($p, 404);
        $locNames = DB::table('it_locations')->where('company_id', $cid)->pluck('name', 'id');
        $acct = ['account_number', 'circuit_id', 'bandwidth', 'static_ip_block', 'service_description', 'monthly_cost', 'contract_start',
            'contract_end', 'auto_renew', 'contract_status', 'account_rep', 'rep_phone', 'sla'];
        $pick = fn ($src, array $keys) => collect($keys)->mapWithKeys(fn ($k) => [$k => $src->{$k} ?? null])
            ->filter(fn ($v) => $v !== null && $v !== '')->all();

        // services at each location (IT services + internet lines), null location = general
        $svc = DB::table('it_services')->where('company_id', $cid)->where('provider_id', $id)
            ->get(['id', 'name', 'category', 'location_id', 'account_number', 'cost', 'contract_start', 'contract_end', 'contract_term', 'status'])
            ->map(fn ($r) => ['kind' => 'service', 'id' => $r->id, 'name' => $r->name, 'what' => $r->category, 'acct' => $r->account_number,
                'cost' => $r->cost, 'start' => $r->contract_start, 'end' => $r->contract_end, 'term' => $r->contract_term, 'status' => $r->status, 'location_id' => $r->location_id]);
        $isp = DB::table('it_isp_connections')->where('company_id', $cid)->where('provider_id', $id)->whereNull('home_network_id')
            ->get(['id', 'name', 'connection_type', 'location_id', 'account_number', 'monthly_cost', 'contract_end', 'contract_term', 'status'])
            ->map(fn ($r) => ['kind' => 'isp', 'id' => $r->id, 'name' => $r->name, 'what' => $r->connection_type, 'acct' => $r->account_number,
                'cost' => $r->monthly_cost, 'start' => null, 'end' => $r->contract_end, 'term' => $r->contract_term, 'status' => $r->status, 'location_id' => $r->location_id]);
        $services = $svc->concat($isp)->sortBy('name')->values();
        $contacts = DB::table('it_provider_contacts')->where('provider_id', $id)->orderBy('name')
            ->get(['id', 'location_id', 'name', 'role', 'phone', 'ext', 'mobile', 'email']);

        $tabs = [];
        $add = function (int $lid, array $fields, bool $home, ?string $notes = null, ?string $support = null) use (&$tabs, $locNames, $services, $contacts) {
            if (isset($tabs[$lid]) || ! isset($locNames[$lid])) {
                return;
            }
            $tabs[$lid] = ['key' => 'loc' . $lid, 'location_id' => $lid, 'name' => $locNames[$lid], 'home' => $home,
                'fields' => $fields + array_filter(['support_phone' => $support]), 'notes' => $notes,
                'services' => $services->where('location_id', $lid)->values(), 'contacts' => $contacts->where('location_id', $lid)->values()];
        };
        if ($p->location_id && ! $p->all_locations) {
            $add((int) $p->location_id, $pick($p, $acct), true);
        }
        foreach (DB::table('it_provider_branches')->where('provider_id', $id)->get() as $b) {
            $add((int) $b->location_id, $pick($b, ['account_number', 'circuit_id', 'bandwidth', 'monthly_cost', 'contract_end']), false, $b->notes, $b->support_phone);
        }
        foreach ($services->pluck('location_id')->filter()->unique() as $lid) {
            $add((int) $lid, [], false);
        }
        uasort($tabs, fn ($a, $b) => [! $a['home'], $a['name']] <=> [! $b['home'], $b['name']]);
        $homeShown = $p->location_id && ! $p->all_locations && isset($tabs[(int) $p->location_id]);

        $general = $pick($p, ['service_type', 'other_service_types', 'phone', 'main_phone', 'email', 'website', 'support_phone', 'support_email',
            'portal_url', 'address', 'billing_address', 'billing_phone', 'billing_email']);
        if (! $homeShown) { // no office of its own: its account / contract show in General (HTD 2026-11-12)
            $general += $pick($p, $acct);
        }
        $logins = $this->can($request, 'itadmin_passwords')
            ? DB::table('it_credentials as c')->leftJoin('it_locations as l', 'l.id', '=', 'c.location_id')->where('c.company_id', $cid)->where('c.provider_id', $id)
                ->orderByRaw("c.status = 'Inactive'")->orderBy('l.name')->orderBy('c.name')
                ->get(['c.id', 'c.name', 'c.username', 'c.status', 'c.location_id', 'l.name as location', DB::raw('c.password IS NOT NULL as has_password')])
            : null;

        return response()->json([
            'provider' => ['id' => $p->id, 'name' => $p->name, 'code' => $p->provider_code, 'status' => $p->status ?: 'Active',
                'service_type' => $p->service_type, 'all_locations' => (bool) $p->all_locations, 'notes' => $p->notes],
            'general' => $general,
            'general_services' => $services->whereNull('location_id')->values(),
            'general_contacts' => $contacts->whereNull('location_id')->values(),
            'locations' => array_values($tabs),
            'logins' => $logins,
        ]);
    }

    public function appLogo(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $app = DB::table('it_applications')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($app, 404);
        $request->validate(['file' => 'required|file|image|max:4096']);
        $path = CompanyFiles::putPhoto($cid, 'itadmin/apps', (string) file_get_contents($request->file('file')->getRealPath()), $app->name . '.jpg');
        abort_unless($path, 422, __('That file is not a picture.'));
        if ($app->logo && CompanyFiles::owns($app->logo, $cid, 'itadmin')) {
            @unlink(public_path($app->logo));
        }
        DB::table('it_applications')->where('id', $id)->update(['logo' => $path, 'updated_at' => now()]);

        return response()->json(['success' => true, 'logo_url' => '/' . $path]);
    }

    // ------------------------------------------------------------------ gallery (as HTD-IT, 2026-12-13)

    private const GAL_IMAGES = ['jpg', 'jpeg', 'png', 'webp'];

    private const GAL_VIDEOS = ['mp4', 'mov', 'm4v', 'webm'];

    /** Documents a device's / home office's "Photos & files" also takes (HTD-IT asset files); they never show in the gallery. */
    private const GAL_DOCS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'zip', 'msg', 'eml'];

    /** Gallery index: one card per location with its photos / videos and whether it has a Main photo. */
    public function galleryLocations(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $counts = DB::table('it_photos')->where('company_id', $cid)->groupBy('location_id')
            ->get(['location_id', DB::raw("SUM(media_type = 'image') as images"), DB::raw("SUM(media_type = 'video') as videos"), DB::raw("SUM(kind = 'main') as main")])->keyBy('location_id');
        $rows = DB::table('it_locations')->where('company_id', $cid)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '<>', 'Inactive'))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'images' => (int) ($counts[$l->id]->images ?? 0), 'videos' => (int) ($counts[$l->id]->videos ?? 0), 'main' => (int) ($counts[$l->id]->main ?? 0) > 0]);

        return response()->json(['rows' => $rows]);
    }

    /** Photos of a location / room / asset / network; ?sort= newest | oldest | name | name_desc (Gallery page). */
    public function photos(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $q = DB::table('it_photos as p')->leftJoin('it_locations as l', 'l.id', '=', 'p.location_id')->leftJoin('it_rooms as r', 'r.id', '=', 'p.room_id')
            ->leftJoin('it_assets as a', 'a.id', '=', 'p.asset_id')->where('p.company_id', $cid)
            ->when($request->filled('location_id'), fn ($q) => $q->where('p.location_id', (int) $request->location_id))
            ->when($request->filled('room_id'), fn ($q) => $q->where('p.room_id', (int) $request->room_id))
            ->when($request->filled('asset_id'), fn ($q) => $q->where('p.asset_id', (int) $request->asset_id))
            ->when($request->filled('network_id'), fn ($q) => $q->where('p.network_id', (int) $request->network_id))
            ->when(! $request->filled('asset_id') && ! $request->filled('network_id'), fn ($q) => $q->where('p.media_type', '!=', 'file'));
        $name = "COALESCE(p.file_name, SUBSTRING_INDEX(p.path, '/', -1))";
        match ((string) $request->query('sort')) {
            'oldest' => $q->orderBy('p.created_at')->orderBy('p.id'),
            'name' => $q->orderByRaw("$name asc"),
            'name_desc' => $q->orderByRaw("$name desc"),
            default => $q->orderByDesc('p.created_at')->orderByDesc('p.id'),
        };
        $rows = $q->limit(1000)->get(['p.id', 'p.location_id', 'p.room_id', 'p.asset_id', 'p.network_id', 'p.caption', 'p.kind', 'p.media_type', 'p.updated_at', 'p.created_at',
            DB::raw("$name as file_name"), 'l.name as location', 'r.name as room', 'a.asset_tag as asset', 'a.type as asset_type']);

        return response()->json(['rows' => $rows, 'max_mb' => (int) floor(\Illuminate\Http\UploadedFile::getMaxFilesize() / 1048576)]);
    }

    /**
     * Upload: images and videos stored as uploaded (no resize: floor plans need their full resolution), private. The same
     * file (SHA-1) is never added twice to a location. kind = main makes the (last) image the location's Main photo.
     */
    public function uploadPhotos(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $max = (int) floor(\Illuminate\Http\UploadedFile::getMaxFilesize() / 1024);
        $d = $request->validate(['location_id' => 'required|integer', 'room_id' => 'nullable|integer', 'asset_id' => 'nullable|integer', 'network_id' => 'nullable|integer',
            'caption' => 'nullable|string|max:191', 'kind' => 'nullable|in:photo,main',
            'files' => 'required|array|max:30', 'files.*' => 'file|max:' . $max . '|mimes:' . implode(',', array_merge(self::GAL_IMAGES, self::GAL_VIDEOS,
                $request->filled('asset_id') || $request->filled('network_id') ? self::GAL_DOCS : []))],
            ['files.*.mimes' => __('Only JPG, PNG, WEBP images and MP4, MOV, M4V, WEBM videos are allowed.'), 'files.*.uploaded' => __('The file is larger than the server upload limit.')]);
        abort_unless(DB::table('it_locations')->where('company_id', $cid)->where('id', $d['location_id'])->exists(), 422, __('Location not found in this company.'));
        $made = 0;
        $dups = [];
        foreach ($request->file('files') as $file) {
            $hash = sha1_file($file->getRealPath());
            if (DB::table('it_photos')->where('company_id', $cid)->where('location_id', $d['location_id'])->where('hash', $hash)->exists()) {
                $dups[] = $file->getClientOriginalName();
                continue;
            }
            $video = in_array(strtolower($file->getClientOriginalExtension()), self::GAL_VIDEOS, true) || str_starts_with((string) $file->getMimeType(), 'video/');
            $doc = in_array(strtolower($file->getClientOriginalExtension()), self::GAL_DOCS, true);
            $kind = ! $video && ! $doc && ($d['kind'] ?? 'photo') === 'main' ? 'main' : 'photo';
            if ($kind === 'main') {
                DB::table('it_photos')->where('company_id', $cid)->where('location_id', $d['location_id'])->where('kind', 'main')->update(['kind' => 'photo']);
            }
            $name = $file->getClientOriginalName();
            $path = CompanyFiles::putUpload($cid, 'itadmin/gallery', $file, true);
            DB::table('it_photos')->insert(['company_id' => $cid, 'location_id' => $d['location_id'], 'room_id' => $d['room_id'] ?? null, 'asset_id' => $d['asset_id'] ?? null,
                'network_id' => $d['network_id'] ?? null, 'path' => $path, 'kind' => $kind, 'media_type' => $doc ? 'file' : ($video ? 'video' : 'image'), 'file_name' => mb_substr($name, 0, 191),
                'caption' => $d['caption'] ?? null, 'hash' => $hash, 'uploaded_by' => $request->user('api')->id, 'created_at' => now(), 'updated_at' => now()]);
            $made++;
        }
        CompanyFiles::protect(public_path(CompanyFiles::dir($cid, 'itadmin', true)));
        if ($dups && ! $made) {
            abort(422, __('Already in this gallery:') . ' ' . implode(', ', $dups));
        }

        return response()->json(['success' => true, 'saved' => $made, 'repeated' => count($dups)]);
    }

    public function updatePhoto(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['caption' => 'nullable|string|max:191', 'room_id' => 'nullable|integer', 'asset_id' => 'nullable|integer']);
        abort_unless(DB::table('it_photos')->where('company_id', $cid)->where('id', $id)->update($d + ['updated_at' => now()]) !== false, 404);

        return response()->json(['success' => true]);
    }

    /** Assign the chosen photos (one or a selection) to an asset of their location -- or unassign them (no asset_id). */
    public function assignPhotos(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['location_id' => 'required|integer', 'photo_ids' => 'required|array|min:1', 'photo_ids.*' => 'integer', 'asset_id' => 'nullable|integer']);
        $tag = null;
        if (! empty($d['asset_id'])) {
            $tag = DB::table('it_assets')->where('company_id', $cid)->where('id', $d['asset_id'])->value('asset_tag');
            abort_unless($tag !== null, 422, __('Asset not found in this company.'));
        }
        $n = DB::table('it_photos')->where('company_id', $cid)->where('location_id', $d['location_id'])->whereIn('id', $d['photo_ids'])
            ->update(['asset_id' => $d['asset_id'] ?? null, 'updated_at' => now()]);

        return response()->json(['success' => true, 'count' => $n, 'asset' => $tag]);
    }

    /** Assets of a location (not retired) for "Assign to asset", searched by tag / hostname / model / serial. */
    public function galleryAssets(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $term = trim((string) $request->query('q'));
        $rows = DB::table('it_assets')->where('company_id', $cid)->where('location_id', (int) $request->query('location_id'))
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '<>', 'Retired'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('asset_tag', 'like', "%$term%")->orWhere('details->hostname', 'like', "%$term%")
                ->orWhere('model', 'like', "%$term%")->orWhere('serial_number', 'like', "%$term%")))
            ->orderBy('asset_tag')->limit(40)->get(['id', 'asset_tag', 'type', 'model']);

        return response()->json(['rows' => $rows->map(fn ($a) => ['id' => $a->id, 'label' => $a->asset_tag . ' — ' . $a->type . ($a->model ? ' · ' . $a->model : '')])]);
    }

    /** Rotate a photo 90° left / right and keep it (the file is rewritten, upright from its EXIF first). */
    public function rotatePhoto(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $dir = $request->validate(['dir' => 'required|in:left,right'])['dir'];
        $p = DB::table('it_photos')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($p && CompanyFiles::owns($p->path, $cid, 'itadmin'), 404);
        abort_unless(($p->media_type ?? 'image') === 'image', 422, __('Only photos can be rotated.'));
        $path = public_path($p->path);
        $type = @exif_imagetype($path);
        $img = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };
        abort_unless($img, 422, __('This image format cannot be rotated.'));
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $fix = [3 => 180, 6 => -90, 8 => 90][(int) (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1)] ?? 0;
            if ($fix) {
                $img = imagerotate($img, $fix, 0);
            }
        }
        $img = imagerotate($img, $dir === 'left' ? 90 : -90, 0);
        if ($type !== IMAGETYPE_JPEG) {
            imagesavealpha($img, true);
        }
        $ok = match ($type) {
            IMAGETYPE_JPEG => imagejpeg($img, $path, 92),
            IMAGETYPE_PNG => imagepng($img, $path),
            IMAGETYPE_WEBP => imagewebp($img, $path, 92),
        };
        abort_unless($ok, 500, __('Could not save the rotated photo.'));
        DB::table('it_photos')->where('id', $id)->update(['hash' => sha1_file($path), 'updated_at' => now()]);

        return response()->json(['success' => true]);
    }

    /** Make a photo the location's Main (or Front) photo -- one per location; ?remove=1 on front = back to a normal photo. */
    public function setPhotoKind(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $kind = $request->validate(['kind' => 'required|in:main,front,photo'])['kind'];
        $p = DB::table('it_photos')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($p, 404);
        abort_if($kind !== 'photo' && ($p->media_type ?? 'image') === 'video', 422, __('A video cannot be the main photo.'));
        DB::transaction(function () use ($cid, $p, $kind, $id) {
            if ($kind !== 'photo') {
                DB::table('it_photos')->where('company_id', $cid)->where('location_id', $p->location_id)->where('kind', $kind)->update(['kind' => 'photo']);
            }
            DB::table('it_photos')->where('id', $id)->update(['kind' => $kind, 'updated_at' => now()]);
        });

        return response()->json(['success' => true]);
    }

    /**
     * "Replace main / front photo" from the location's General: the uploaded image becomes it (the previous one stays in
     * the Gallery as a normal photo); a file already in this gallery is just switched. kind=front&remove=1 = no front photo.
     */
    public function replaceLocationPhoto(Request $request, int $id, string $kind)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        abort_unless(in_array($kind, ['main', 'front'], true), 404);
        abort_unless(DB::table('it_locations')->where('company_id', $cid)->where('id', $id)->exists(), 404);
        $mine = fn () => DB::table('it_photos')->where('company_id', $cid)->where('location_id', $id);
        if ($request->boolean('remove')) {
            $mine()->where('kind', $kind)->update(['kind' => 'photo']);

            return response()->json(['success' => true]);
        }
        $request->validate(['photo' => 'required|file|max:' . (int) floor(\Illuminate\Http\UploadedFile::getMaxFilesize() / 1024) . '|mimes:' . implode(',', self::GAL_IMAGES)],
            ['photo.mimes' => __('Only JPG, PNG or WEBP images can be the main photo.')]);
        $file = $request->file('photo');
        $hash = sha1_file($file->getRealPath());
        $existing = $mine()->where('hash', $hash)->first();
        $mine()->where('kind', $kind)->update(['kind' => 'photo']);
        if ($existing) {
            DB::table('it_photos')->where('id', $existing->id)->update(['kind' => $kind, 'updated_at' => now()]);
        } else {
            $name = $file->getClientOriginalName();
            $path = CompanyFiles::putUpload($cid, 'itadmin/gallery', $file, true);
            DB::table('it_photos')->insert(['company_id' => $cid, 'location_id' => $id, 'path' => $path, 'kind' => $kind, 'media_type' => 'image', 'file_name' => mb_substr($name, 0, 191),
                'hash' => $hash, 'uploaded_by' => $request->user('api')->id, 'created_at' => now(), 'updated_at' => now()]);
            CompanyFiles::protect(public_path(CompanyFiles::dir($cid, 'itadmin', true)));
        }

        return response()->json(['success' => true]);
    }

    public function deletePhoto(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $p = DB::table('it_photos')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($p, 404);
        if (CompanyFiles::owns($p->path, $cid, 'itadmin')) {
            @unlink(public_path($p->path));
        }
        DB::table('it_photos')->where('id', $id)->delete();

        return response()->json(['success' => true]);
    }

    /** A private photo / video, served only to whoever may see IT Admin of that company (videos can seek: Range). */
    /** HTD-IT's model photo: one of the device's pictures becomes the photo of its manufacturer + model (a copy), shown by every
     *  device of that model without a picture of its own. POST itadmin/assets/{id}/model-photo/{photo} */
    public function setModelPhoto(Request $request, int $id, int $photo)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $a = DB::table('it_assets')->where('company_id', $cid)->where('id', $id)->first(['id', 'manufacturer', 'model']);
        abort_unless($a, 404);
        abort_if(trim((string) $a->model) === '', 422, __('Give the device a model first.'));
        $p = DB::table('it_photos')->where('company_id', $cid)->where('asset_id', $id)->where('id', $photo)->first();
        abort_unless($p && $p->media_type === 'image' && CompanyFiles::owns($p->path, $cid, 'itadmin'), 422, __('Only a photo can be the model photo.'));
        $man = trim((string) $a->manufacturer);
        $model = trim((string) $a->model);
        $dir = CompanyFiles::dir($cid, 'itadmin/models', true);
        \Illuminate\Support\Facades\File::ensureDirectoryExists(public_path($dir));
        $name = \Illuminate\Support\Str::slug(trim("$man $model")) . '-' . \Illuminate\Support\Str::random(5) . '.' . strtolower(pathinfo($p->path, PATHINFO_EXTENSION));
        copy(public_path($p->path), public_path("$dir/$name"));
        $old = DB::table('it_model_photos')->where('company_id', $cid)->where('manufacturer', $man)->where('model', $model)->value('path');
        if ($old && CompanyFiles::owns($old, $cid, 'itadmin') && is_file(public_path($old))) {
            @unlink(public_path($old));
        }
        DB::table('it_model_photos')->updateOrInsert(['company_id' => $cid, 'manufacturer' => $man, 'model' => $model],
            ['path' => "$dir/$name", 'updated_at' => now(), 'created_at' => now()]);
        CompanyFiles::protect(public_path(CompanyFiles::dir($cid, 'itadmin', true)));
        $n = DB::table('it_assets')->where('company_id', $cid)->where('manufacturer', $a->manufacturer)->where('model', $a->model)->count();

        return response()->json(['success' => true, 'message' => __('Model photo set for :n device(s) :m.', ['n' => $n, 'm' => trim("$man $model")])]);
    }

    /** The model photo of a device (404 when its model has none). GET itadmin/assets/{id}/model-photo */
    public function modelPhoto(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $a = DB::table('it_assets')->where('company_id', $cid)->where('id', $id)->first(['manufacturer', 'model']);
        abort_unless($a && trim((string) $a->model) !== '', 404);
        $path = DB::table('it_model_photos')->where('company_id', $cid)->where('manufacturer', trim((string) $a->manufacturer))->where('model', trim((string) $a->model))->value('path');
        abort_unless($path && CompanyFiles::owns($path, $cid, 'itadmin') && is_file(public_path($path)), 404);
        $mime = ['png' => 'image/png', 'webp' => 'image/webp'][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'image/jpeg';

        return response()->file(public_path($path), ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=3600']);
    }

    public function photoFile(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $p = DB::table('it_photos')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($p && CompanyFiles::owns($p->path, $cid, 'itadmin'), 404);
        $mime = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
            'mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm', 'pdf' => 'application/pdf', 'txt' => 'text/plain', 'csv' => 'text/csv',
        ][strtolower(pathinfo($p->path, PATHINFO_EXTENSION))] ?? ($p->media_type === 'file' ? 'application/octet-stream' : 'image/jpeg');
        $head = ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=86400'];
        if ($p->media_type === 'file') {
            $head['Content-Disposition'] = ($mime === 'application/pdf' ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', (string) ($p->file_name ?: basename($p->path))) . '"';
        }

        return response()->file(public_path($p->path), $head);
    }

    // -------------------------------------------------------------- network map

    /** One location's network, in the flow order: ISP lines -> firewalls -> networks -> network devices (uplinks) -> device counts. */
    public function networkMap(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $loc = (int) $request->query('location_id');
        $location = DB::table('it_locations')->where('company_id', $cid)->where('id', $loc)->first();
        abort_unless($location, 404);
        $assets = DB::table('it_assets')->where('company_id', $cid)->where('location_id', $loc)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '<>', 'Retired'))
            ->get(['id', 'asset_tag', 'type', 'model', 'ip_address', 'ip_network_id', 'wifi_network_id', 'wan_ip_address', 'mgmt_ip_address', 'uplink_asset_id', 'uplink_medium', 'details']);
        $nets = DB::table('it_networks')->where('company_id', $cid)->where('location_id', $loc)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '<>', 'Inactive'))
            ->orderByRaw("FIELD(type, 'WAN', 'LAN', 'GUEST', 'VPN', 'LAN-HOME')")->orderBy('name')->get();
        $isps = DB::table('it_isp_connections as i')->leftJoin('it_providers as p', 'p.id', '=', 'i.provider_id')->where('i.company_id', $cid)->where('i.location_id', $loc)
            ->where(fn ($q) => $q->whereNull('i.status')->orWhere('i.status', '<>', 'Inactive'))->orderByRaw("FIELD(i.role, 'Primary', 'Backup', 'Failover')")
            ->get(['i.id', 'i.name', 'i.role', 'i.connection_type', 'i.bandwidth_down', 'i.bandwidth_up', 'i.public_ip', 'i.firewall_asset_id', 'i.router_asset_id', 'p.name as provider']);
        $netDevices = ['Firewall', 'Router', 'Switch', 'Access Point', 'Server'];
        $byNet = [];
        foreach ($assets as $a) {
            foreach (array_unique(array_filter([$a->ip_network_id, $a->wifi_network_id])) as $nid) {
                $byNet[$nid][$a->type] = ($byNet[$nid][$a->type] ?? 0) + 1;
            }
        }

        return response()->json([
            'location' => ['id' => $location->id, 'name' => $location->name],
            'isps' => $isps,
            'firewalls' => $assets->where('type', 'Firewall')->values()->map(fn ($a) => ['id' => $a->id, 'tag' => $a->asset_tag, 'model' => $a->model, 'ip' => $a->ip_address, 'wan' => $a->wan_ip_address]),
            'networks' => $nets->map(fn ($n) => ['id' => $n->id, 'name' => $n->name, 'type' => $n->type, 'cidr' => "{$n->network_address}/{$n->cidr}", 'vlan' => $n->vlan,
                'gateway' => $n->gateway, 'wifi' => (bool) $n->is_wifi, 'ssids' => array_values(array_filter([$n->wifi24_ssid, $n->wifi5_ssid, $n->wifi6_ssid])),
                'linked' => $n->linked_asset_id, 'isp' => $n->isp_id, 'devices' => $byNet[$n->id] ?? []]),
            'devices' => $assets->whereIn('type', $netDevices)->values()->map(fn ($a) => ['id' => $a->id, 'tag' => $a->asset_tag, 'type' => $a->type, 'model' => $a->model,
                'ip' => $a->ip_address ?: $a->mgmt_ip_address, 'uplink' => $a->uplink_asset_id, 'medium' => $a->uplink_medium, 'network' => $a->ip_network_id]),
            'counts' => $assets->groupBy('type')->map->count(),
            'unlinked' => $assets->filter(fn ($a) => $a->ip_address && ! $a->ip_network_id)->count(),
        ]);
    }

    /**
     * Location summary (HTD-IT's location page): General + the 4 areas (1 Internet, 2 Telephony, 3 Network & Systems,
     * 4 Services / Providers) + Employees, everything of one location in one answer.
     */
    public function locationSummary(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $l = DB::table('it_locations as l')->leftJoin('employees as e', 'e.id', '=', 'l.manager_employee_id')
            ->where('l.company_id', $cid)->where('l.id', $id)->first(['l.*', DB::raw("TRIM(CONCAT(COALESCE(e.firstname,''),' ',COALESCE(e.lastname,''))) as manager")]);
        abort_unless($l, 404);
        $live = fn ($q, $col = 'status', $off = 'Inactive') => $q->where(fn ($w) => $w->whereNull($col)->orWhere($col, '<>', $off));
        $assets = $live(DB::table('it_assets as a')->leftJoin('employees as e', 'e.id', '=', 'a.employee_id')
            ->where('a.company_id', $cid)->where('a.location_id', $id), 'a.status', 'Retired')
            ->orderBy('a.type')->orderBy('a.asset_tag')
            ->get(['a.id', 'a.asset_tag', 'a.type', 'a.manufacturer', 'a.model', 'a.ip_address', 'a.mgmt_ip_address', 'a.wifi_ip_address', 'a.no_ip', 'a.employee_id', 'a.assigned_note',
                'a.status', 'a.details', 'a.serial_number', 'a.notes', 'e.phone as employee_phone', 'e.email as employee_email',
                DB::raw("TRIM(CONCAT(COALESCE(e.firstname,''),' ',COALESCE(e.lastname,''))) as employee")]);
        // Each device's logins from the vault (HTD's area rows: Logins / VPN client), names only -- the password is revealed
        // on demand through vault/{id}/reveal (logged), and only to who has itadmin_passwords.
        $canPins = $this->can($request, 'itadmin_passwords');
        $logins = $assets->isEmpty() ? collect() : DB::table('it_credentials')->where('company_id', $cid)->whereIn('asset_id', $assets->pluck('id'))
            ->where(fn ($w) => $w->whereNull('status')->orWhere('status', '<>', 'Inactive'))->orderBy('name')
            ->get(['id', 'asset_id', 'name', 'category', 'username', 'url', DB::raw('password IS NOT NULL as has_password')])->groupBy('asset_id');
        $assets->each(function ($a) use ($logins, $canPins) {
            $a->logins = ($logins[$a->id] ?? collect())->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'category' => $c->category,
                'username' => $canPins ? $c->username : null, 'url' => $c->url, 'has_password' => (bool) $c->has_password])->values();
        });
        $area = ['Firewall' => 'internet', 'Router' => 'internet', 'Modem' => 'internet', 'Phone' => 'telephony', 'Mobile Phone' => 'telephony', 'Tablet' => 'telephony'];
        $isps = $live(DB::table('it_isp_connections as i')->leftJoin('it_providers as p', 'p.id', '=', 'i.provider_id')
            ->where('i.company_id', $cid)->where('i.location_id', $id), 'i.status')->orderByRaw("FIELD(i.role, 'Primary', 'Backup', 'Failover')")
            ->get(['i.id', 'i.name', 'i.role', 'i.connection_type', 'i.bandwidth_down', 'i.bandwidth_up', 'i.public_ip', 'i.wan_ip', 'i.wan_gateway', 'i.dns1', 'i.dns2',
                'i.account_number', 'i.account_phone', 'i.circuit_id', 'i.portal_url', 'i.monthly_cost', 'i.contract_end', 'i.notes', 'i.firewall_asset_id',
                'p.name as provider', 'p.id as provider_id', 'p.support_phone']);
        // The location's own services first, then the shared ones (no location) -- as HTD-IT (deptID null = every office).
        $services = $live(DB::table('it_services as s')->leftJoin('it_providers as p', 'p.id', '=', 's.provider_id')
            ->where('s.company_id', $cid)->where(fn ($w) => $w->where('s.location_id', $id)->orWhereNull('s.location_id')), 's.status')
            ->orderByRaw('s.location_id IS NULL')->orderBy('s.name')
            ->get(['s.id', 's.name', 's.category', 's.area', 's.location_id', 's.account_number', 's.account_phone', 's.contract_number', 's.cost', 's.billing_frequency', 's.contract_end',
                's.portal_url', 's.ticket_url', 's.support_email', 's.description', 's.notes',
                DB::raw('COALESCE(s.support_phone, p.support_phone) as support_phone'), 'p.name as provider', 'p.id as provider_id']);
        $providerIds = $isps->pluck('provider_id')->merge($services->pluck('provider_id'))
            ->merge(DB::table('it_provider_branches')->where('location_id', $id)->pluck('provider_id'))->filter()->unique();
        // Providers of this location (own, linked with a branch tab, or used by its lines / services) and the ones serving every
        // location; each gets its IT area from its service type (HTD-IT: ItAreas) and this location's branch data.
        $branches = DB::table('it_provider_branches')->where('location_id', $id)->get()->keyBy('provider_id');
        $providers = DB::table('it_providers')->where('company_id', $cid)->where(fn ($w) => $w->whereIn('id', $providerIds)->orWhere('location_id', $id)->orWhere('all_locations', 1))
            ->where(fn ($w) => $w->whereNull('status')->orWhere('status', '<>', 'Inactive'))->orderBy('name')
            ->get(['id', 'provider_code', 'location_id', 'all_locations', 'name', 'service_type', 'phone', 'support_phone', 'support_email', 'email', 'account_number',
                'circuit_id', 'website', 'portal_url', 'account_rep', 'rep_phone', 'address', 'billing_phone', 'billing_email'])
            ->each(function ($p) use ($branches, $id, $providerIds, $cid) {
                $p->area = \App\Support\ItAdmin\ItDroplists::areas($cid, 'provider_types')[$p->service_type] ?? 'building';
                $p->shared = $p->all_locations && (int) $p->location_id !== $id && ! isset($branches[$p->id]) && ! $providerIds->contains($p->id);
                if ($b = $branches[$p->id] ?? null) {
                    foreach (['account_number', 'circuit_id', 'support_phone'] as $k) { $p->{$k} = $b->{$k} ?: $p->{$k}; }
                }
            })->values();
        // Providers that could be linked here (HTD-IT's "Link a provider to <location>"): active, not every-location, not here yet.
        $linkable = DB::table('it_providers')->where('company_id', $cid)->where(fn ($w) => $w->whereNull('all_locations')->orWhere('all_locations', 0))
            ->where(fn ($w) => $w->whereNull('status')->orWhere('status', '<>', 'Inactive'))->whereNotIn('id', $providers->pluck('id'))
            ->orderBy('name')->get(['id', 'name', 'service_type']);
        $allNets = $live(DB::table('it_networks')->where('company_id', $cid)->where('location_id', $id))
            ->orderByRaw("FIELD(type, 'WAN', 'LAN', 'GUEST', 'VPN', 'LAN-HOME')")->orderBy('name')
            ->get(['id', 'name', 'type', 'network_address', 'cidr', 'vlan', 'gateway', 'dns1', 'dns2', 'is_wired', 'is_wifi', 'wifi24_enabled', 'wifi24_ssid', 'wifi5_enabled', 'wifi5_ssid',
                'wifi6_enabled', 'wifi6_ssid', 'dhcp_enabled', 'dhcp_start', 'dhcp_end', 'dhcp_server_asset_id', 'managed_by_asset_id', 'isp_id', 'isp_mode', 'notes',
                'home_employee_id', 'home_address', 'home_isp', 'linked_asset_id']);
        // Names for the network rows (firewall / managed by / DHCP server / ISP line).
        $tagOf = DB::table('it_assets')->where('company_id', $cid)->whereIn('id', $allNets->pluck('linked_asset_id')->merge($allNets->pluck('managed_by_asset_id'))
            ->merge($allNets->pluck('dhcp_server_asset_id'))->filter()->unique())->pluck('asset_tag', 'id');
        $ispOf = DB::table('it_isp_connections')->where('company_id', $cid)->whereIn('id', $allNets->pluck('isp_id')->filter()->unique())->pluck('name', 'id');
        $allNets->each(function ($n) use ($tagOf, $ispOf) {
            $n->linked_tag = $tagOf[$n->linked_asset_id] ?? null;
            $n->managed_tag = $tagOf[$n->managed_by_asset_id] ?? null;
            $n->dhcp_server_tag = $tagOf[$n->dhcp_server_asset_id] ?? null;
            $n->isp_name = $ispOf[$n->isp_id] ?? null;
        });
        $networks = $allNets->where('type', '<>', 'LAN-HOME')->values();
        $homes = $allNets->where('type', 'LAN-HOME')->values()->map(function ($n) {
            $e = $n->home_employee_id ? DB::table('employees')->where('id', $n->home_employee_id)->first(['firstname', 'lastname', 'phone']) : null;
            $n->person = $e ? trim($e->firstname . ' ' . $e->lastname) : null;
            $n->person_phone = $e?->phone;
            $n->devices = DB::table('it_assets')->where('ip_network_id', $n->id)->pluck('asset_tag');

            return $n;
        });
        $vpns = $live(DB::table('it_vpn_tunnels')->where('company_id', $cid)->where(fn ($w) => $w->where('a_location_id', $id)->orWhere('b_location_id', $id)))
            ->orderBy('name')->get(['id', 'name', 'tunnel_type', 'a_location_id', 'b_location_id', 'a_public_ip', 'b_public_ip', 'status']);
        $locNames = DB::table('it_locations')->where('company_id', $cid)->pluck('name', 'id');
        $vpns->each(fn ($v) => $v->other = $locNames[(int) $v->a_location_id === $id ? $v->b_location_id : $v->a_location_id] ?? null);
        // People of the location: whoever has a device here; their ext = the Phone assigned to them (details.extension).
        $people = $assets->whereNotNull('employee_id')->groupBy('employee_id')->map(function ($g) {
            $phone = $g->firstWhere('type', 'Phone');
            $e = DB::table('employees')->where('id', $g[0]->employee_id)->first(['email', 'phone', 'position_title']);

            return ['id' => $g[0]->employee_id, 'name' => $g[0]->employee, 'ext' => $phone ? (json_decode((string) ($phone->details ?? ''), true)['extension'] ?? null) : null,
                'email' => $e?->email, 'phone' => $e?->phone, 'title' => $e?->position_title,
                'devices' => $g->map(fn ($a) => ['id' => $a->id, 'tag' => $a->asset_tag, 'type' => $a->type])->values()];
        })->sortBy(fn ($p) => mb_strtolower((string) $p['name']))->values();
        $q = '?location_id=' . $id;
        $count = fn (string $t, string $col = 'location_id') => $live(DB::table($t)->where('company_id', $cid)->where($col, $id))->count();
        // General's tiles (HTD's quick links): label, icon, color, link (opens in the frame modal), active count -- shown A->Z.
        $tiles = [
            ['Computers', 'fa-desktop', '#0078d4', "/itadmin/assets/computers$q", $assets->where('type', 'Computer')->count()],
            ['Firewalls', 'fa-shield-halved', '#d13438', "/itadmin/assets/firewalls$q", $assets->where('type', 'Firewall')->count()],
            ['Network devices', 'fa-network-wired', '#ca5010', "/itadmin/assets/network$q", $assets->whereIn('type', ['Switch', 'Access Point', 'Router'])->count()],
            ['Servers', 'fa-server', '#5c2d91', "/itadmin/assets/servers$q", $assets->where('type', 'Server')->count()],
            ['Printers', 'fa-print', '#038387', "/itadmin/assets/printers$q", $assets->where('type', 'Printer')->count()],
            ['Phones', 'fa-phone', '#107c10', "/itadmin/assets/phones$q", $assets->where('type', 'Phone')->count()],
            ['Mobiles', 'fa-mobile-screen', '#107c10', "/itadmin/assets/mobiles$q", $assets->whereIn('type', ['Mobile Phone', 'Tablet'])->count()],
            ['Networks IP', 'fa-sitemap', '#5c2d91', "/itadmin/networks$q", $networks->count()],
            ['IP Address', 'fa-location-crosshairs', '#038387', "/itadmin/ip-addresses$q", $assets->filter(fn ($a) => ! empty($a->ip_address))->count()],
            ['Scans', 'fa-satellite-dish', '#5c2d91', "/itadmin/scans$q", DB::table('it_location_scans')->where('company_id', $cid)->where('location_id', $id)->count()],
            ['ISP', 'fa-globe', '#0078d4', "/itadmin/isp$q", $isps->count()],
            ['Services', 'fa-headset', '#038387', "/itadmin/services$q", $services->where('location_id', $id)->count()],
            ['Providers', 'fa-truck-field', '#8764b8', '/itadmin/providers', $providers->count()],
            ['Licenses', 'fa-key', '#5c2d91', "/itadmin/licenses$q", $count('it_licenses')],
            ['Rooms', 'fa-door-open', '#038387', "/itadmin/rooms$q", $count('it_rooms')],
            ['VPN tunnels', 'fa-route', '#ca5010', "/itadmin/vpn$q", $vpns->count()],
            ['Gallery', 'fa-images', '#e3008c', "/itadmin/gallery$q", DB::table('it_photos')->where('company_id', $cid)->where('location_id', $id)->count()],
            // WIFI (as HTD-IT): every SSID per band of the location's Wi-Fi networks + the vault's Wi-Fi entries
            ['WIFI', 'fa-wifi', '#0063b1', "/itadmin/wifi$q", ItVaultController::wifiNetworks($cid, $id)->sum(fn ($n) => collect(['24', '5', '6'])->filter(fn ($b) => trim((string) $n->{"wifi{$b}_ssid"}) !== '')->count())],
        ];
        // Applications (HTD-IT 2026-12-17: in the "Services & Providers" folder), company-wide.
        $tiles[] = ['Applications', 'fa-grip', '#0891b2', '/itadmin/applications', $live(DB::table('it_applications')->where('company_id', $cid))->count()];
        if ($this->can($request, 'itadmin_passwords')) {
            $tiles[] = ['Passwords', 'fa-lock', '#ca5010', "/itadmin/passwords$q", $count('it_credentials')];
        }

        // Devices IP (HTD-IT 2026-12-17): the location's devices with their LAN IP, one group per network (LAN / WIFI / WAN) so the
        // first octets are not repeated -- the group shows the prefix (192.168.101.) and each device only its host part.
        $netOf = $allNets->keyBy('id');
        $prefixOf = function ($ip, $cidr) {
            $o = explode('.', (string) $ip);
            if (count($o) !== 4) {
                return [(string) $ip, (string) $ip];
            }
            $cidr = (int) ($cidr ?: 24);
            $keep = $cidr >= 24 ? 3 : ($cidr >= 16 ? 2 : 1);

            return [implode('.', array_slice($o, 0, $keep)) . '.', implode('.', array_slice($o, $keep))];
        };
        $homeNetIds = $allNets->where('type', 'LAN-HOME')->pluck('id')->all();
        $homeRouters = $allNets->where('type', 'LAN-HOME')->pluck('managed_by_asset_id')->filter()->all();
        $netIdOf = DB::table('it_assets')->where('company_id', $cid)->whereIn('id', $assets->pluck('id')->all() ?: [0])->pluck('ip_network_id', 'id');
        $groups = [];
        foreach ($assets->filter(fn ($a) => trim((string) $a->ip_address) !== '' && ! in_array($a->id, $homeRouters))->sortBy(fn ($a) => ip2long((string) $a->ip_address) ?: PHP_INT_MAX) as $a) {
            $nid = $netIdOf[$a->id] ?? null;
            if ($nid && in_array($nid, $homeNetIds)) {
                continue;
            }
            $n = $nid ? ($netOf[$nid] ?? null) : null;
            $cat = $n && $n->is_wifi && ! $n->is_wired ? 'WIFI' : (strtoupper((string) ($n->type ?? '')) === 'WAN' ? 'WAN' : 'LAN');
            [$pfx, $host] = $prefixOf($a->ip_address, $n->cidr ?? null);
            $g = $n ? 'n' . $n->id : 'p' . $pfx;
            $groups[$g] ??= ['cat' => $cat, 'name' => $n->name ?? null, 'prefix' => $pfx, 'devices' => []];
            $host_ = json_decode((string) $a->details, true)['hostname'] ?? null;
            $groups[$g]['devices'][] = ['id' => $a->id, 'label' => $host_ ?: $a->asset_tag, 'type' => $a->type, 'employee' => $a->employee ?: null,
                'ip' => $a->ip_address, 'host' => $host];
        }
        $catOrder = ['LAN' => 0, 'WIFI' => 1, 'WAN' => 2];
        uasort($groups, fn ($x, $y) => [$catOrder[$x['cat']], $x['prefix']] <=> [$catOrder[$y['cat']], $y['prefix']]);
        // Wi-Fi passwords (HTD-IT 2026-12-17): SSID + password per band, only to who may open Passwords.
        $wifi = [];
        if ($canPins) {
            foreach (ItVaultController::wifiNetworks($cid, $id) as $n) {
                $bands = [];
                foreach (['24' => '2.4 GHz', '5' => '5 GHz', '6' => '6 GHz'] as $b => $label) {
                    if (trim((string) $n->{"wifi{$b}_ssid"}) === '') {
                        continue;
                    }
                    try {
                        $pw = $n->{"wifi{$b}_password"} ? \Illuminate\Support\Facades\Crypt::decryptString($n->{"wifi{$b}_password"}) : null;
                    } catch (\Throwable $e) {
                        $pw = null;
                    }
                    $bands[] = ['band' => $label, 'ssid' => $n->{"wifi{$b}_ssid"}, 'password' => $pw];
                }
                if ($bands) {
                    $wifi[] = ['name' => $n->name, 'bands' => $bands];
                }
            }
        }

        // The Gallery's Main (featured) and Front (building) photos, shown in General (2026-12-13, as HTD-IT).
        $pics = DB::table('it_photos')->where('company_id', $cid)->where('location_id', $id)->whereIn('kind', ['main', 'front'])->get(['id', 'kind', 'updated_at'])->keyBy('kind');

        return response()->json([
            'location' => $l,
            'main_photo' => $pics['main'] ?? null,
            'front_photo' => $pics['front'] ?? null,
            'areas' => [
                'internet' => ['isps' => $isps, 'devices' => $assets->filter(fn ($a) => ($area[$a->type] ?? null) === 'internet')->values(),
                    'services' => $services->where('area', 'internet')->values(), 'vpns' => $vpns],
                'telephony' => ['devices' => $assets->where('type', 'Phone')->values(), 'mobiles' => $assets->whereIn('type', ['Mobile Phone', 'Tablet'])->values(),
                    'services' => $services->where('area', 'telephony')->values()],
                'systems' => ['networks' => $networks, 'devices' => $assets->filter(fn ($a) => ! isset($area[$a->type]))->values(),
                    'services' => $services->where('area', 'systems')->values()],
                'building' => ['services' => $services->where('area', 'building')->values()],
                'services' => ['services' => $services->values(), 'providers' => $providers, 'linkable' => $linkable],
            ],
            'employees' => $people, 'homes' => $homes, 'tiles' => $tiles, 'device_nets' => array_values($groups), 'wifi' => $wifi,
        ]);
    }

    /**
     * Providers & Services (HTD-IT 2026-12-17): one tree -- each provider a parent row that expands into its services (internet
     * lines + IT services). GET itadmin/provider-services?location&q&inactive. A location shows its own providers, the ones
     * with a branch there and the MultiBranch ones (all_locations), as the location summary.
     */
    /** A new service with a provider: the services it already has (HTD-IT 2026-12-18) -- so no duplicate is created. */
    public function servicesOfProvider(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);

        return response()->json(['rows' => DB::table('it_services as s')->leftJoin('it_locations as l', 'l.id', '=', 's.location_id')
            ->where('s.company_id', $cid)->where('s.provider_id', $id)
            ->orderByRaw("s.status = 'Inactive'")->orderBy('s.name')
            ->get(['s.id', 's.name', 's.category', 's.status', 'l.name as location'])]);
    }

    public function providerServices(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $loc = (int) $request->input('location') ?: null;
        $q = trim((string) $request->input('q', ''));
        $inactive = $request->boolean('inactive');
        $live = fn ($x, $col = 'status') => $inactive ? $x : $x->where(fn ($w) => $w->whereNull($col)->orWhere($col, '<>', 'Inactive'));
        $providers = $live(DB::table('it_providers as p')->leftJoin('it_locations as l', 'l.id', '=', 'p.location_id')->where('p.company_id', $cid), 'p.status')
            ->when($loc, fn ($x) => $x->where(fn ($w) => $w->where('p.location_id', $loc)->orWhereNull('p.location_id')->orWhere('p.all_locations', 1)
                ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('it_provider_branches as b')->whereColumn('b.provider_id', 'p.id')->where('b.location_id', $loc))))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('p.name', 'like', "%{$q}%")->orWhere('p.provider_code', 'like', "%{$q}%")
                ->orWhere('p.service_type', 'like', "%{$q}%")->orWhere('p.main_phone', 'like', "%{$q}%")->orWhere('p.support_phone', 'like', "%{$q}%")))
            ->orderBy('p.name')
            ->get(['p.id', 'p.name', 'p.provider_code', 'p.service_type', 'p.location_id', 'l.name as location', 'p.all_locations', 'p.main_phone', 'p.phone', 'p.support_phone', 'p.status', 'p.other_service_types']);
        $ids = $providers->pluck('id')->all() ?: [0];
        $branched = DB::table('it_provider_branches')->whereIn('provider_id', $ids)->distinct()->pluck('provider_id')->flip();
        $isp = $live(DB::table('it_isp_connections as i')->leftJoin('it_locations as l', 'l.id', '=', 'i.location_id')->where('i.company_id', $cid)->whereIn('i.provider_id', $ids), 'i.status')
            ->orderBy('i.name')->get(['i.id', 'i.provider_id', 'i.name', 'i.role', 'i.location_id', 'l.name as location', 'i.account_phone as phone', 'i.status'])->groupBy('provider_id');
        $its = $live(DB::table('it_services as s')->leftJoin('it_locations as l', 'l.id', '=', 's.location_id')->where('s.company_id', $cid)->whereIn('s.provider_id', $ids), 's.status')
            ->orderBy('s.name')->get(['s.id', 's.provider_id', 's.name', 's.category', 's.location_id', 'l.name as location', DB::raw('COALESCE(s.support_phone, s.account_phone) as phone'), 's.status'])
            ->groupBy('provider_id');
        // The provider's equipment (devices whose provider is this one, HTD-IT 2026-12-18): service or equipment at a glance.
        $devs = DB::table('it_assets as a')->leftJoin('it_locations as l', 'l.id', '=', 'a.location_id')->where('a.company_id', $cid)->whereIn('a.provider_id', $ids)
            ->when(! $inactive, fn ($x) => $x->whereNotIn('a.status', ['Retired', 'Inactive']))
            ->orderBy('a.asset_tag')->get(['a.id', 'a.provider_id', 'a.asset_tag', 'a.type', 'a.model', 'a.location_id', 'l.name as location', 'a.status'])->groupBy('provider_id');
        $rows = $providers->map(function ($p) use ($isp, $its, $branched, $devs) {
            $kids = collect($isp[$p->id] ?? [])->map(fn ($s) => ['kind' => 'isp', 'id' => $s->id, 'name' => $s->name, 'type' => 'Internet' . ($s->role ? ' · ' . $s->role : ''),
                'location' => $s->location, 'phone' => $s->phone, 'active' => strcasecmp((string) $s->status, 'Inactive') !== 0])
                ->concat(collect($its[$p->id] ?? [])->map(fn ($s) => ['kind' => 'service', 'id' => $s->id, 'name' => $s->name, 'type' => $s->category ?: 'Service',
                    'location' => $s->location, 'phone' => $s->phone, 'active' => strcasecmp((string) $s->status, 'Inactive') !== 0]))
                ->concat(collect($devs[$p->id] ?? [])->map(fn ($a) => ['kind' => 'device', 'id' => $a->id, 'name' => $a->asset_tag . ($a->model ? ' · ' . $a->model : ''),
                    'type' => $a->type, 'location' => $a->location, 'phone' => null, 'active' => ! in_array($a->status, ['Retired', 'Inactive'], true)]))->values();

            return ['id' => $p->id, 'name' => $p->name, 'code' => $p->provider_code, 'type' => $p->service_type,
                'location' => ($p->all_locations || ! $p->location_id || isset($branched[$p->id])) ? 'MultiOffice' : $p->location,
                'phone' => $p->main_phone ?: ($p->support_phone ?: $p->phone), 'multi' => (bool) $p->all_locations,
                'also' => \App\Support\ItAdmin\ItDroplists::splitTypes($p->other_service_types),
                'active' => strcasecmp((string) $p->status, 'Inactive') !== 0, 'services' => $kids];
        });

        return response()->json(['providers' => $rows, 'services' => $rows->sum(fn ($r) => collect($r['services'])->where('kind', '<>', 'device')->count()),
            'devices' => $rows->sum(fn ($r) => collect($r['services'])->where('kind', 'device')->count())]);
    }

    /** MultiBranch on / off from the tree (HTD-IT): on = shown in every location and listed in Applications. */
    public function providerMultiBranch(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $n = DB::table('it_providers')->where('company_id', $cid)->where('id', $id)->update(['all_locations' => $request->boolean('on'), 'updated_at' => now()]);
        abort_unless($n, 404);
        $app = $request->boolean('on') ? \App\Support\ItAdmin\ProviderApplication::sync($cid, $id) : null;

        return response()->json(['success' => true, 'application_id' => $app]);
    }

    /** Link a provider to a location (a branch tab of the provider), as HTD-IT's "Link a provider to <location>". */
    public function linkProvider(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        abort_unless(DB::table('it_locations')->where('company_id', $cid)->where('id', $id)->exists(), 404);
        $pid = (int) $request->input('provider_id');
        abort_unless(DB::table('it_providers')->where('company_id', $cid)->where('id', $pid)->exists(), 404);
        if (! DB::table('it_provider_branches')->where('provider_id', $pid)->where('location_id', $id)->exists()) {
            DB::table('it_provider_branches')->insert(['provider_id' => $pid, 'location_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return response()->json(['message' => __('Linked')]);
    }
}
