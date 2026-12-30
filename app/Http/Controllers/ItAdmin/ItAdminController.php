<?php

namespace App\Http\Controllers\ItAdmin;

use App\Http\Controllers\Concerns\ScopesToCompany;
use App\Http\Controllers\Controller;
use App\Services\Helpdesk\HelpdeskAccess;
use App\Support\ItAdmin\IpCalc;
use App\Support\ItAdmin\IpHistory;
use App\Support\ItAdmin\ItAssets;
use App\Support\ItAdmin\ItAssetTypes;
use App\Support\ItAdmin\MacVendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * IT Admin, phase 1 (2026-11-28, from HTD-IT): locations, IP networks (subnet calculator, the IP list with assign / unassign and
 * each IP's history) and IT assets by category (type fields, MACs, the four IP rows + additional IPs). The acting company only;
 * itadmin_view to read, itadmin_manage to write. The scans are NetworkScanController.
 *
 *  GET itadmin/options                 GET itadmin/locations       POST / PUT / DELETE itadmin/locations[/{id}]
 *  GET itadmin/networks                GET itadmin/networks/{id}   POST / PUT / DELETE itadmin/networks[/{id}]
 *  GET itadmin/networks-calc?network   GET itadmin/networks/{id}/ips   POST itadmin/networks/{id}/ips/assign | unassign
 *  GET itadmin/networks/{id}/ips/history?ip
 *  GET itadmin/assets?category&location_id&status   GET itadmin/assets/{id}   POST / PUT / DELETE itadmin/assets[/{id}]
 */
class ItAdminController extends Controller
{
    use ScopesToCompany;

    public const NETWORK_TYPES = ['LAN', 'WAN', 'GUEST', 'LAN-HOME', 'VPN'];

    protected function allow(Request $request, string $perm): void
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), $perm), 403, __('You do not have permission for this.'));
    }

    protected function can(Request $request, string $perm): bool
    {
        return HelpdeskAccess::can($request->user('api'), $perm);
    }

    protected function company(Request $request): int
    {
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if(! $cid || $cid === 999, 422, __('Pick a company in the header first.'));

        return $cid;
    }

    private function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    // ------------------------------------------------------------------ options

    public function options(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);

        return response()->json([
            'locations' => DB::table('it_locations')->where('company_id', $cid)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code', 'status', 'main_phone']),
            'networks' => DB::table('it_networks')->where('company_id', $cid)->orderBy('name')->get(['id', 'name', 'location_id', 'network_address', 'cidr', 'type', 'is_wired', 'is_wifi', 'status']),
            'employees' => DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')->orderBy('firstname')
                ->get(['id', DB::raw("TRIM(CONCAT(firstname, ' ', COALESCE(lastname, ''))) as name")]),
            'warehouses' => DB::table('warehouses')->where('company_id', $cid)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
            'types' => ItAssetTypes::forScreen(),
            'categories' => collect(ItAssetTypes::CATEGORIES)->map(fn ($c, $k) => ['key' => $k, 'label' => $c[0], 'types' => $c[1]])->values(),
            'network_types' => self::NETWORK_TYPES, 'statuses' => ItAssetTypes::STATUSES, 'work_modes' => ItAssetTypes::WORK_MODES,
            'uplink_media' => \App\Support\ItAdmin\ItDroplists::values($cid, 'uplink_media'), 'requires_ip' => ItAssetTypes::REQUIRES_IP,
            // Phase 2 (2026-11-29): providers, ISP lines, rooms, the drop lists and the 4 areas.
            'providers' => DB::table('it_providers')->where('company_id', $cid)->orderBy('name')->get(['id', 'name', 'service_type', 'status', 'support_phone']),
            'isps' => DB::table('it_isp_connections')->where('company_id', $cid)->orderBy('name')->get(['id', 'name', 'location_id', 'role', 'firewall_asset_id']),
            'rooms' => DB::table('it_rooms')->where('company_id', $cid)->orderBy('name')->get(['id', 'name', 'location_id', 'kind']),
            'devices' => DB::table('it_assets')->where('company_id', $cid)->orderBy('asset_tag')->get(['id', 'asset_tag', 'type', 'location_id']),
            // Droplists as HTD-IT (2026-12-14): the editable lists of the acting company (room_kinds stays fixed: the code keys on it).
            'lists' => \App\Support\ItAdmin\ItDroplists::forScreen($cid) + ['room_kinds' => \App\Support\ItAdmin\ItCatalog::LISTS['room_kinds']],
            'areas' => \App\Support\ItAdmin\ItCatalog::AREAS,
            'can' => ['manage' => $this->can($request, 'itadmin_manage'), 'lists' => $this->can($request, 'itadmin_lists'), 'scan' => $this->can($request, 'itadmin_scan'), 'passwords' => $this->can($request, 'itadmin_passwords')],
            'vpns' => DB::table('it_vpn_tunnels')->where('company_id', $cid)->orderBy('name')->get(['id', 'name']),
            'services' => DB::table('it_services')->where('company_id', $cid)->orderBy('name')->get(['id', 'name']),
            'applications' => DB::table('it_applications')->where('company_id', $cid)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    // ---------------------------------------------------------------- locations

    public function locations(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $q = DB::table('it_locations as l')->where('l.company_id', $cid)
            ->when(! $request->filled('itt') && ! $request->has('colFilters') && ! $request->filled('_colValues') && $request->filled('search'),
                fn ($q) => $q->where(fn ($w) => $w->where('l.name', 'like', "%{$request->search}%")->orWhere('l.code', 'like', "%{$request->search}%")));
        if ($request->filled('itt') || $request->has('colFilters') || $request->filled('_colValues')) {
            // HTD-IT's list (locations/index): Name · Slug (= code) · Order · Manager · Main phone · Service address · the counts
            // (active records only) · Created; Billing address and Other phone hidden. Murano has no departments per location,
            // so Employees = people with a device at the location.
            $cnt = fn ($t, $extra = '') => "(SELECT COUNT(*) FROM $t x WHERE x.location_id = l.id$extra)";
            $asset = fn ($type = null) => $cnt('it_assets', " AND (x.status IS NULL OR x.status <> 'Retired')" . ($type ? " AND x.type = '$type'" : ''));
            $live = " AND (x.status IS NULL OR x.status <> 'Inactive')";
            $cols = ['name' => ['sql' => 'l.name'], 'code' => ['sql' => 'l.code'], 'sort_order' => ['sql' => 'l.sort_order', 'type' => 'num'],
                'manager' => ['sql' => "(SELECT TRIM(CONCAT(COALESCE(e.firstname,''),' ',COALESCE(e.lastname,''))) FROM employees e WHERE e.id = l.manager_employee_id)"],
                'main_phone' => ['sql' => 'l.main_phone', 'type' => 'phone'], 'address' => ['sql' => 'l.address'],
                'employees_count' => ['sql' => "(SELECT COUNT(DISTINCT x.employee_id) FROM it_assets x WHERE x.location_id = l.id AND x.employee_id IS NOT NULL AND (x.status IS NULL OR x.status <> 'Retired'))", 'type' => 'num'],
                'assets_count' => ['sql' => $asset(), 'type' => 'num'], 'printers_count' => ['sql' => $asset('Printer'), 'type' => 'num'],
                'servers_count' => ['sql' => $asset('Server'), 'type' => 'num'], 'phones_count' => ['sql' => $asset('Phone'), 'type' => 'num'],
                'licenses_count' => ['sql' => $cnt('it_licenses', $live), 'type' => 'num'], 'providers_count' => ['sql' => $cnt('it_providers', $live), 'type' => 'num'],
                'isp_count' => ['sql' => $cnt('it_isp_connections', $live), 'type' => 'num'], 'networks_count' => ['sql' => $cnt('it_networks', $live), 'type' => 'num'],
                'created_at' => ['sql' => 'l.created_at', 'type' => 'date'],
                'billing_address' => ['sql' => 'l.billing_address'], 'phone' => ['sql' => 'l.phone', 'type' => 'phone'], 'id' => ['sql' => 'l.id', 'type' => 'num']];
            if ($this->can($request, 'itadmin_passwords')) {
                $cols['passwords_count'] = ['sql' => $cnt('it_credentials', $live), 'type' => 'num'];
            }
            $select = ['l.id', 'l.status', 'l.manager_employee_id'];
            foreach ($cols as $k => $c) {
                if ($k !== 'id') {
                    $select[] = DB::raw("{$c['sql']} as `$k`");
                }
            }

            return \App\Support\ItAdmin\ItTable::respond($request, $q, $cols, ['select' => $select, 'countKey' => 'l.id', 'status' => "l.status = 'Active'",
                'defaultSort' => ['sort_order', 'asc']]);
        }
        $total = (clone $q)->count();
        $rows = $q->leftJoin('employees as e', 'e.id', '=', 'l.manager_employee_id')->leftJoin('warehouses as w', 'w.id', '=', 'l.warehouse_id')
            ->orderBy('l.sort_order')->orderBy('l.name')->get(['l.*', DB::raw("TRIM(CONCAT(e.firstname, ' ', COALESCE(e.lastname, ''))) as manager"), 'w.name as warehouse']);
        $nets = DB::table('it_networks')->where('company_id', $cid)->select('location_id', DB::raw('count(*) c'))->groupBy('location_id')->pluck('c', 'location_id');
        $assets = DB::table('it_assets')->where('company_id', $cid)->select('location_id', DB::raw('count(*) c'))->groupBy('location_id')->pluck('c', 'location_id');
        foreach ($rows as $r) {
            $r->networks = (int) ($nets[$r->id] ?? 0);
            $r->assets = (int) ($assets[$r->id] ?? 0);
        }

        return response()->json(['locations' => $rows, 'totalRows' => $total]);
    }

    public function saveLocation(Request $request, ?int $id = null)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['name' => 'required|string|max:191', 'code' => 'nullable|string|max:20|regex:/^[A-Za-z0-9.\-]*$/',
            'address' => 'nullable|string', 'billing_address' => 'nullable|string', 'phone' => 'nullable|string|max:40', 'main_phone' => 'nullable|string|max:40', 'manager_employee_id' => 'nullable|integer', 'warehouse_id' => 'nullable|integer',
            'sort_order' => 'nullable|integer|min:0|max:65000', 'status' => 'nullable|in:Active,Inactive', 'notes' => 'nullable|string']);
        if (! empty($d['manager_employee_id']) && ! DB::table('employees')->where('company_id', $cid)->where('id', $d['manager_employee_id'])->exists()) {
            $this->fail('manager_employee_id', __('Employee not found in this company.'));
        }
        if (! empty($d['warehouse_id']) && ! DB::table('warehouses')->where('company_id', $cid)->where('id', $d['warehouse_id'])->exists()) {
            $this->fail('warehouse_id', __('Location not found in this company.'));
        }
        $d['sort_order'] = $d['sort_order'] ?? 100;
        $d['status'] = $d['status'] ?? 'Active';
        $d['updated_at'] = now();
        if ($id) {
            abort_unless(DB::table('it_locations')->where('company_id', $cid)->where('id', $id)->update($d) !== false
                && DB::table('it_locations')->where('company_id', $cid)->where('id', $id)->exists(), 404);
        } else {
            $id = DB::table('it_locations')->insertGetId($d + ['company_id' => $cid, 'created_at' => now()]);
        }

        return response()->json(['success' => true, 'id' => $id]);
    }

    /**
     * HTD-IT's inline editing of the locations list (LocationsController::inlineUpdate): one field at a time.
     * POST itadmin/locations/{id}/inline { field, value }.
     */
    public function locationInline(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $loc = DB::table('it_locations')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($loc, 404);
        $rules = ['name' => 'required|string|max:191', 'code' => 'nullable|string|max:20|regex:/^[A-Za-z0-9.\-]*$/',
            'sort_order' => 'required|integer|min:0|max:65000', 'manager_employee_id' => 'nullable|integer', 'main_phone' => 'nullable|string|max:40',
            'phone' => 'nullable|string|max:40', 'address' => 'nullable|string|max:1000', 'billing_address' => 'nullable|string|max:1000',
            'status' => 'required|in:Active,Inactive'];
        $field = (string) $request->input('field');
        abort_unless(isset($rules[$field]), 422, __('This field cannot be edited here.'));
        $value = $request->input('value');
        $value = is_string($value) ? trim($value) : $value;
        $value = $value === '' ? null : $value;
        validator(['value' => $value], ['value' => $rules[$field]], ['value.regex' => __('Code: letters, numbers, dots and dashes only, no spaces.')])->validate();
        if ($field === 'name' && DB::table('it_locations')->where('company_id', $cid)->where('name', $value)->where('id', '<>', $id)->exists()) {
            $this->fail('value', __('Another location already uses this name.'));
        }
        if ($field === 'manager_employee_id' && $value && ! DB::table('employees')->where('company_id', $cid)->where('id', $value)->exists()) {
            $this->fail('value', __('Employee not found in this company.'));
        }
        DB::table('it_locations')->where('id', $id)->update([$field => $value, 'updated_at' => now()]);

        return response()->json(['success' => true, 'message' => __('Saved')]);
    }

    /** HTD-IT's Status switch in the locations list. */
    public function locationStatus(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $n = DB::table('it_locations')->where('company_id', $this->company($request))->where('id', $id)
            ->update(['status' => $request->boolean('active') ? 'Active' : 'Inactive', 'updated_at' => now()]);
        abort_unless($n, 404);

        return response()->json(['success' => true]);
    }

    public function deleteLocation(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $nets = DB::table('it_networks')->where('company_id', $cid)->where('location_id', $id)->count();
        $assets = DB::table('it_assets')->where('company_id', $cid)->where('location_id', $id)->count();
        abort_if($nets || $assets, 422, __('This location still has :n networks and :a devices: move or delete them first.', ['n' => $nets, 'a' => $assets]));
        abort_unless(DB::table('it_locations')->where('company_id', $cid)->where('id', $id)->delete(), 404);

        return response()->json(['success' => true]);
    }

    // ----------------------------------------------------------------- networks

    public function networks(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $q = DB::table('it_networks as n')->leftJoin('it_locations as l', 'l.id', '=', 'n.location_id')->where('n.company_id', $cid)
            ->when($request->filled('location_id'), fn ($q) => $q->where('n.location_id', (int) $request->location_id))
            ->when($request->filled('type'), fn ($q) => $q->where('n.type', $request->type))
            ->when($request->query('exclude_home'), fn ($q) => $q->where(fn ($w) => $w->whereNull('n.type')->orWhere('n.type', '<>', 'LAN-HOME')))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('n.name', 'like', "%{$request->search}%")
                ->orWhere('n.network_address', 'like', "%{$request->search}%")->orWhere('n.vlan', 'like', "%{$request->search}%")->orWhere('l.name', 'like', "%{$request->search}%")));
        // HTD-IT table standard (ItTable.vue): HTD's columns (Network range, Usable range, Firewall, Medium...), filters = columns.
        if ($request->filled('itt') || $request->filled('_colValues')) {
            $tag = fn ($c) => "(SELECT x.asset_tag FROM it_assets x WHERE x.id = n.$c)";
            $q->leftJoin('employees as he', 'he.id', '=', 'n.home_employee_id');
            $cols = ['name' => ['sql' => 'n.name'], 'location' => ['sql' => 'l.name'], 'home_employee' => ['sql' => "TRIM(CONCAT(COALESCE(he.firstname, ''), ' ', COALESCE(he.lastname, '')))"],
                'home_address' => ['sql' => 'n.home_address'], 'home_isp' => ['sql' => 'n.home_isp'],
                'range' => ['sql' => "CONCAT(n.network_address, '/', n.cidr)", 'sort' => ['INET_ATON(n.network_address)', 'n.cidr']],
                'gateway' => ['sql' => 'n.gateway', 'sort' => 'INET_ATON(n.gateway)'], 'vlan' => ['sql' => 'n.vlan'], 'dhcp_enabled' => ['sql' => 'n.dhcp_enabled', 'type' => 'bool'],
                'firewall' => ['sql' => $tag('linked_asset_id')], 'type' => ['sql' => 'n.type'],
                'medium' => ['sql' => "TRIM(BOTH ' + ' FROM CONCAT(IF(n.is_wired, 'Wired', ''), IF(n.is_wired AND n.is_wifi, ' + ', ''), IF(n.is_wifi, 'Wi-Fi', '')))"],
                'network_address' => ['sql' => 'n.network_address'], 'cidr' => ['sql' => 'n.cidr', 'type' => 'num'],
                'dhcp_start' => ['sql' => 'n.dhcp_start'], 'dhcp_end' => ['sql' => 'n.dhcp_end'], 'dhcp_options' => ['sql' => 'n.dhcp_options'],
                'dhcp_server' => ['sql' => $tag('dhcp_server_asset_id')], 'managed_by' => ['sql' => $tag('managed_by_asset_id')],
                'isp' => ['sql' => '(SELECT i.name FROM it_isp_connections i WHERE i.id = n.isp_id)'], 'isp_mode' => ['sql' => 'n.isp_mode'],
                'is_wired' => ['sql' => 'n.is_wired', 'type' => 'bool'], 'is_wifi' => ['sql' => 'n.is_wifi', 'type' => 'bool'],
                'notes' => ['sql' => 'n.notes'], 'source_note' => ['sql' => 'n.source_note'], 'created_at' => ['sql' => 'n.created_at', 'type' => 'date'],
                'status' => ['sql' => 'n.status'], 'id' => ['sql' => 'n.id', 'type' => 'num']];

            return \App\Support\ItAdmin\ItTable::respond($request, $q, $cols, [
                'select' => ['n.*', 'l.name as location', DB::raw("TRIM(CONCAT(COALESCE(he.firstname, ''), ' ', COALESCE(he.lastname, ''))) as home_employee")],
                'countKey' => 'n.id', 'defaultSort' => ['location', 'asc'], 'status' => "(n.status IS NULL OR n.status <> 'Inactive')",
                'after' => function ($rows) {
                    $ids = $rows->flatMap(fn ($r) => [$r->linked_asset_id, $r->managed_by_asset_id, $r->dhcp_server_asset_id])->filter()->unique()->all();
                    $tags = DB::table('it_assets')->whereIn('id', $ids ?: [0])->pluck('asset_tag', 'id');
                    $isps = DB::table('it_isp_connections')->whereIn('id', $rows->pluck('isp_id')->filter()->all() ?: [0])->pluck('name', 'id');
                    foreach ($rows as $r) {
                        foreach (['wifi24_password', 'wifi5_password', 'wifi6_password'] as $pw) {
                            unset($r->$pw);
                        }
                        $r->range = "{$r->network_address}/{$r->cidr}";
                        $r->usable_range = IpCalc::usableHosts((int) $r->cidr) > 0 ? IpCalc::firstHost($r->network_address, (int) $r->cidr) . ' – ' . IpCalc::lastHost($r->network_address, (int) $r->cidr) : '';
                        $r->firewall = $tags[$r->linked_asset_id] ?? null;
                        $r->managed_by = $tags[$r->managed_by_asset_id] ?? null;
                        $r->dhcp_server = $tags[$r->dhcp_server_asset_id] ?? null;
                        $r->isp = $isps[$r->isp_id] ?? null;
                        $r->medium = trim(($r->is_wired ? 'Wired' : '') . ($r->is_wired && $r->is_wifi ? ' + ' : '') . ($r->is_wifi ? 'Wi-Fi' : ''));
                    }
                },
            ]);
        }
        $total = (clone $q)->count();
        $sort = in_array($request->SortField, ['name', 'network_address', 'type', 'vlan', 'status'], true) ? 'n.' . $request->SortField : 'l.sort_order';
        $rows = $q->orderBy($sort, $request->SortType === 'desc' ? 'desc' : 'asc')->orderBy('n.name')
            ->offset(max(0, ((int) $request->page - 1) * (int) ($request->limit ?: 20)))->limit((int) ($request->limit ?: 20) > 0 ? (int) ($request->limit ?: 20) : 100000)
            ->leftJoin('employees as he', 'he.id', '=', 'n.home_employee_id')
            ->get(['n.id', 'n.name', 'n.location_id', 'l.name as location', 'n.network_address', 'n.cidr', 'n.type', 'n.is_wired', 'n.is_wifi', 'n.vlan', 'n.gateway',
                'n.dhcp_enabled', 'n.status', 'n.wifi24_ssid', 'n.wifi5_ssid', 'n.wifi6_ssid', 'n.home_address', 'n.home_phone', 'n.home_isp',
                DB::raw("TRIM(CONCAT(he.firstname, ' ', COALESCE(he.lastname, ''))) as home_employee")]);
        $ids = $rows->pluck('id')->all();
        $used = [];
        foreach (IpHistory::ROWS as [$ipCol, $netCol]) {
            foreach (DB::table('it_assets')->where('company_id', $cid)->whereIn($netCol, $ids ?: [0])->whereNotNull($ipCol)->get([$ipCol, $netCol]) as $a) {
                $used[$a->$netCol][$a->$ipCol] = true;
            }
        }
        foreach (DB::table('it_asset_extra_ips')->whereIn('network_id', $ids ?: [0])->get(['network_id', 'ip_address']) as $x) {
            $used[$x->network_id][$x->ip_address] = true;
        }
        $lastScan = DB::table('it_network_scans')->whereIn('network_id', $ids ?: [0])->whereNotNull('uploaded_at')
            ->select('network_id', DB::raw('MAX(uploaded_at) as at'))->groupBy('network_id')->pluck('at', 'network_id');
        $toReview = DB::table('it_network_scans')->whereIn('network_id', $ids ?: [0])->where('status', 'uploaded')
            ->select('network_id', DB::raw('count(*) c'))->groupBy('network_id')->pluck('c', 'network_id');
        foreach ($rows as $r) {
            $r->mask = IpCalc::mask((int) $r->cidr);
            $r->usable = IpCalc::usableHosts((int) $r->cidr);
            $r->used = count($used[$r->id] ?? []);
            $r->last_scan = $lastScan[$r->id] ?? null;
            $r->scans_to_review = (int) ($toReview[$r->id] ?? 0);
        }

        return response()->json(['networks' => $rows, 'totalRows' => $total]);
    }

    public function network(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $n = DB::table('it_networks')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($n, 404);
        $manage = $this->can($request, 'itadmin_manage');
        foreach (['24', '5', '6'] as $b) {
            $col = "wifi{$b}_password";
            $n->{"wifi{$b}_has_password"} = (bool) $n->$col;
            // The Wi-Fi passwords are shown to whoever may edit the network only.
            $n->$col = $manage && $n->$col ? rescue(fn () => Crypt::decryptString($n->$col), null, false) : null;
        }
        $n->summary = IpCalc::summary($n->network_address, (int) $n->cidr);

        return response()->json(['network' => $n]);
    }

    public function calc(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $p = IpCalc::parse((string) $request->query('network', ''));

        return response()->json($p ? ['ok' => true] + IpCalc::summary($p[0], $p[1]) + ['cidr' => $p[1]] : ['ok' => false]);
    }

    /** HTD-IT's network flow of one record (ItNetFlow): GET itadmin/netflow/{isp|firewall|network|device}/{id}. */
    public function netFlow(Request $request, string $type, int $id)
    {
        $this->allow($request, 'itadmin_view');

        return response()->json(\App\Support\ItAdmin\ItNetFlow::linked($this->company($request), $type, $id));
    }

    /** HTD-IT's record merge (App\Support\ItAdmin\ItMerge). GET itadmin/merge/{kind}/{id}/search?q= */
    public function mergeSearch(Request $request, string $kind, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $this->mergeVault($request, $kind);

        return response()->json(['rows' => \App\Support\ItAdmin\ItMerge::search($this->company($request), $kind, $id, (string) $request->query('q', ''))]);
    }

    /** GET itadmin/merge/{kind}/{id}/{other} -- the differing fields and what moves */
    public function mergePreview(Request $request, string $kind, int $id, int $other)
    {
        $this->allow($request, 'itadmin_manage');
        $this->mergeVault($request, $kind);

        return response()->json(\App\Support\ItAdmin\ItMerge::preview($this->company($request), $kind, $id, $other));
    }

    /** POST itadmin/merge/{kind}/{id}/{other} {take: [fields taken from the other]} -- the other is deleted */
    public function mergeRun(Request $request, string $kind, int $id, int $other)
    {
        $this->allow($request, 'itadmin_manage');
        $this->mergeVault($request, $kind);
        $take = array_values(array_filter((array) $request->input('take', []), 'is_string'));
        $u = $request->user('api');
        $kept = \App\Support\ItAdmin\ItMerge::merge($this->company($request), $kind, $id, $other, $take, (string) ($u->username ?? $u->name ?? 'user'));
        if ($kind === 'passwords') {
            DB::table('it_credential_logs')->insert(['company_id' => $this->company($request), 'credential_id' => $id, 'credential_name' => $kept['title'],
                'user_id' => $u->id ?? null, 'action' => 'Merged #' . $other . ' into this one', 'ip' => $request->ip(), 'created_at' => now()]);
        }

        return response()->json(['ok' => true, 'kept' => $kept]);
    }

    private function mergeVault(Request $request, string $kind): void
    {
        if ($kind === 'passwords') {
            $this->allow($request, 'itadmin_passwords');
        }
    }

    /** HTD-IT's global search ("Search everything…"): up to 6 hits per kind of record of the acting company, grouped; each hit
     *  opens its list with ?linked=<id>&qv=1 (the record's form). Passwords only with the vault permission, never a secret.
     *  GET itadmin/search?q= */
    public function globalSearch(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['groups' => []]);
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $per = 6;
        $t = fn ($table) => DB::table($table)->where('company_id', $cid);
        $any = fn ($query, array $cols) => $query->where(function ($w) use ($cols, $like) {
            foreach ($cols as $c) {
                $w->orWhere($c, 'like', $like);
            }
        });
        $groups = [];
        $add = function (string $key, array $label, string $icon, string $color, $rows, callable $map) use (&$groups) {
            if ($rows->count()) {
                $groups[] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'color' => $color, 'items' => $rows->map($map)->values()];
            }
        };
        $sub = fn (...$p) => implode(' · ', array_filter(array_map('strval', $p), fn ($x) => $x !== ''));
        $link = fn ($path, $id) => "/itadmin/{$path}?linked={$id}&qv=1";

        $rows = $any($t('it_assets'), ['asset_tag', 'serial_number', 'model', 'manufacturer', 'ip_address', 'wifi_ip_address', 'wan_ip_address', 'notes'])
            ->orderBy('asset_tag')->limit($per)->get(['id', 'asset_tag', 'type', 'model', 'ip_address']);
        $add('assets', ['Devices', 'Equipos'], 'fa-solid fa-cubes', '#0078d4', $rows, fn ($r) => ['title' => $r->asset_tag,
            'sub' => $sub($r->type, $r->model, $r->ip_address), 'to' => $link('assets', $r->id)]);

        $rows = DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')->where(function ($w) use ($like) {
            $w->where(DB::raw("CONCAT_WS(' ', firstname, lastname)"), 'like', $like)->orWhere('email', 'like', $like)->orWhere('username', 'like', $like)->orWhere('phone', 'like', $like);
        })->orderBy('firstname')->limit($per)->get(['id', 'firstname', 'lastname', 'email']);
        $add('employees', ['Employees', 'Empleados'], 'fa-solid fa-users', '#107c10', $rows, fn ($r) => ['title' => trim("{$r->firstname} {$r->lastname}"),
            'sub' => (string) $r->email, 'to' => "/itadmin/employees/{$r->id}"]);

        $rows = $any($t('it_networks'), ['name', 'network_address', 'gateway', 'type'])->orderBy('name')->limit($per)->get(['id', 'name', 'type', 'network_address', 'cidr']);
        $add('networks', ['Networks IP', 'Redes IP'], 'fa-solid fa-sitemap', '#5c2d91', $rows, fn ($r) => ['title' => $r->name,
            'sub' => $sub($r->type, "{$r->network_address}/{$r->cidr}"), 'to' => $link('networks', $r->id)]);

        $rows = $any($t('it_isp_connections'), ['name', 'account_number', 'account_email', 'account_phone', 'connection_type'])->orderBy('name')->limit($per)->get(['id', 'name', 'role', 'connection_type']);
        $add('isp', ['ISP connections', 'Conexiones ISP'], 'fa-solid fa-globe', '#0063b1', $rows, fn ($r) => ['title' => $r->name,
            'sub' => $sub($r->role, $r->connection_type), 'to' => $link('isp', $r->id)]);

        $rows = $any($t('it_vpn_tunnels'), ['name', 'tunnel_type', 'a_public_ip', 'a_label'])->orderBy('name')->limit($per)->get(['id', 'name', 'tunnel_type']);
        $add('vpn', ['VPN tunnels', 'Túneles VPN'], 'fa-solid fa-shield-halved', '#a21caf', $rows, fn ($r) => ['title' => $r->name,
            'sub' => (string) $r->tunnel_type, 'to' => $link('vpn', $r->id)]);

        $rows = $any($t('it_services'), ['name', 'category', 'description', 'support_phone', 'support_email', 'account_number'])->orderBy('name')->limit($per)->get(['id', 'name', 'category', 'support_phone']);
        $add('services', ['Services', 'Servicios'], 'fa-solid fa-headset', '#038387', $rows, fn ($r) => ['title' => $r->name,
            'sub' => $sub($r->category, $r->support_phone), 'to' => $link('services', $r->id)]);

        $rows = $any($t('it_providers'), ['name', 'provider_code', 'service_type', 'phone', 'email', 'support_phone', 'account_number'])->orderBy('name')->limit($per)->get(['id', 'name', 'service_type']);
        $add('providers', ['Providers', 'Proveedores'], 'fa-solid fa-network-wired', '#b45309', $rows, fn ($r) => ['title' => $r->name,
            'sub' => (string) $r->service_type, 'to' => $link('providers', $r->id)]);

        $rows = $any($t('it_applications'), ['name', 'category', 'url', 'description'])->orderBy('name')->limit($per)->get(['id', 'name', 'category']);
        $add('applications', ['Applications', 'Aplicaciones'], 'fa-solid fa-grip', '#8764b8', $rows, fn ($r) => ['title' => $r->name,
            'sub' => (string) $r->category, 'to' => $link('applications', $r->id)]);

        $rows = $any($t('it_kb_articles'), ['title', 'subtitle', 'category', 'content', 'number'])->orderBy('title')->limit($per)->get(['id', 'number', 'title', 'category']);
        $add('kb', ['Knowledge Base', 'Base de conocimiento'], 'fa-solid fa-book', '#0f766e', $rows, fn ($r) => ['title' => ($r->number ? "#{$r->number} " : '') . $r->title,
            'sub' => (string) $r->category, 'to' => "/itadmin/knowledge-base?article={$r->id}"]);

        $rows = $any($t('it_licenses'), ['product', 'license_code', 'type', 'account', 'notes'])->orderBy('product')->limit($per)->get(['id', 'product', 'license_code', 'type', 'account']);
        $add('licenses', ['Licenses', 'Licencias'], 'fa-solid fa-key', '#c2410c', $rows, fn ($r) => ['title' => $r->product ?: $r->license_code,
            'sub' => $sub($r->type, $r->account), 'to' => $link('licenses', $r->id)]);

        $rows = $any($t('it_locations'), ['name', 'code', 'address', 'main_phone', 'phone'])->orderBy('name')->limit($per)->get(['id', 'name', 'code', 'main_phone']);
        $add('locations', ['Locations', 'Ubicaciones'], 'fa-solid fa-building', '#475569', $rows, fn ($r) => ['title' => $r->name,
            'sub' => $sub($r->code, $r->main_phone), 'to' => "/itadmin/locations/{$r->id}"]);

        if ($this->can($request, 'itadmin_passwords')) {
            $rows = $any($t('it_credentials'), ['name', 'username', 'url', 'category'])->orderBy('name')->limit($per)->get(['id', 'name', 'category', 'username']);
            $add('passwords', ['Passwords', 'Contraseñas'], 'fa-solid fa-lock', '#d13438', $rows, fn ($r) => ['title' => $r->name,
                'sub' => $sub($r->category, $r->username), 'to' => $link('passwords', $r->id)]);
        }

        return response()->json(['groups' => $groups]);
    }

    /** HTD-IT's "How <location> is connected" strip on the ISP list: how many internet lines, firewalls, network devices,
     *  IP networks, servers and devices the location has (active ones). GET itadmin/locations/{id}/chain */
    public function locationChain(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $loc = DB::table('it_locations')->where('company_id', $cid)->where('id', $id)->first(['id', 'name']);
        abort_unless($loc, 404);
        $active = fn ($q, $t) => \Illuminate\Support\Facades\Schema::hasColumn($t, 'status') ? $q->where('status', '!=', 'Retired')->where('status', '!=', 'Inactive') : $q;
        $base = fn ($t) => $active(DB::table($t)->where('company_id', $cid)->where('location_id', $id), $t);
        $types = DB::table('it_assets')->where('company_id', $cid)->where('location_id', $id)->where('status', '!=', 'Retired')
            ->selectRaw('type, COUNT(*) n')->groupBy('type')->pluck('n', 'type');

        return response()->json([
            'location' => $loc->name,
            'isp' => $base('it_isp_connections')->count(),
            'firewall' => (int) ($types['Firewall'] ?? 0),
            'netdev' => (int) (($types['Router'] ?? 0) + ($types['Switch'] ?? 0) + ($types['Access Point'] ?? 0)),
            'network' => $base('it_networks')->count(),
            'server' => (int) ($types['Server'] ?? 0),
            'device' => (int) $types->sum(),
        ]);
    }

    /** HTD-IT's inline editing of the IP networks list (the address and the location stay in the form). POST itadmin/networks/{id}/inline */
    public function networkInline(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        \App\Support\ItAdmin\ItInline::apply($request, $cid, 'it_networks', $id, [
            'name' => 'required|string|max:191', 'type' => 'required|in:' . implode(',', self::NETWORK_TYPES), 'vlan' => 'nullable|string|max:50',
            'gateway' => 'nullable|ipv4', 'dhcp_enabled' => 'required|boolean', 'linked_asset_id' => 'nullable|integer',
        ], ['linked_asset_id' => 'it_assets']);

        return response()->json(['success' => true, 'message' => __('Saved')]);
    }

    public function saveNetwork(Request $request, ?int $id = null)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $ip = 'nullable|ipv4';
        $d = $request->validate(['name' => 'required|string|max:191', 'location_id' => 'required|integer', 'network' => 'required|string|max:40',
            'type' => 'required|in:' . implode(',', self::NETWORK_TYPES), 'is_wired' => 'boolean', 'is_wifi' => 'boolean', 'vlan' => 'nullable|string|max:50',
            'gateway' => $ip, 'dns1' => $ip, 'dns2' => $ip, 'dhcp_enabled' => 'boolean', 'dhcp_start' => $ip, 'dhcp_end' => $ip,
            'wifi24_enabled' => 'boolean', 'wifi24_ssid' => 'nullable|string|max:191', 'wifi24_password' => 'nullable|string|max:191',
            'wifi5_enabled' => 'boolean', 'wifi5_ssid' => 'nullable|string|max:191', 'wifi5_password' => 'nullable|string|max:191',
            'wifi6_enabled' => 'boolean', 'wifi6_ssid' => 'nullable|string|max:191', 'wifi6_password' => 'nullable|string|max:191',
            'linked_asset_id' => 'nullable|integer', 'notes' => 'nullable|string', 'status' => 'nullable|in:Active,Inactive',
            // Phase 2: the ISP line a WAN rides on; a home network (LAN-HOME): whose, address, phone, its ISP.
            'isp_id' => 'nullable|integer', 'home_employee_id' => 'nullable|integer', 'home_address' => 'nullable|string', 'home_phone' => 'nullable|string|max:60',
            'home_isp' => 'nullable|string|max:100',
            // HTD-IT (2026-12-12): Device linked, the DHCP server and options, Internet access through the firewall.
            'managed_by_asset_id' => 'nullable|integer', 'dhcp_server_asset_id' => 'nullable|integer', 'dhcp_options' => 'nullable|string|max:255',
            'isp_mode' => 'nullable|in:all,one,none']);
        foreach (['isp_id' => 'it_isp_connections', 'home_employee_id' => 'employees'] as $f => $t) {
            if (! empty($d[$f]) && ! DB::table($t)->where('company_id', $cid)->where('id', $d[$f])->exists()) {
                $this->fail($f, __('Not found in this company.'));
            }
        }
        abort_unless(DB::table('it_locations')->where('company_id', $cid)->where('id', $d['location_id'])->exists(), 422, __('Location not found in this company.'));
        $p = IpCalc::parse($d['network']) ?? $this->fail('network', __('Write the network as 192.168.1.0/24 or 192.168.1.0 255.255.255.0.'));
        [$addr, $cidr] = [IpCalc::network($p[0], $p[1]), $p[1]];
        foreach (['gateway', 'dhcp_start', 'dhcp_end'] as $f) {
            if (! empty($d[$f]) && ! IpCalc::contains($addr, $cidr, $d[$f])) {
                $this->fail($f, __(':ip is not inside :net.', ['ip' => $d[$f], 'net' => "$addr/$cidr"]));
            }
        }
        $dup = DB::table('it_networks')->where('company_id', $cid)->where('network_address', $addr)->where('cidr', $cidr)
            ->where('location_id', $d['location_id'])->when($id, fn ($q) => $q->where('id', '<>', $id))->value('name');
        if ($dup) {
            $this->fail('network', __(':net is already registered in this location (:name).', ['net' => "$addr/$cidr", 'name' => $dup]));
        }
        foreach (['linked_asset_id', 'managed_by_asset_id', 'dhcp_server_asset_id'] as $f) {
            if (! empty($d[$f]) && ! DB::table('it_assets')->where('company_id', $cid)->where('id', $d[$f])->exists()) {
                $this->fail($f, __('Device not found in this company.'));
            }
        }
        // "One ISP" needs the line; "all" / "none" keep no line (a WAN keeps its own ISP connection).
        if (($d['isp_mode'] ?? null) === 'one' && empty($d['isp_id'])) {
            $this->fail('isp_id', __('Pick the ISP connection.'));
        }
        if ($d['type'] !== 'WAN' && in_array($d['isp_mode'] ?? null, ['all', 'none'], true)) {
            $d['isp_id'] = null;
        }
        $old = $id ? DB::table('it_networks')->where('company_id', $cid)->where('id', $id)->first() : null;
        abort_if($id && ! $old, 404);
        $row = collect($d)->except(['network', 'wifi24_password', 'wifi5_password', 'wifi6_password'])->all();
        $row += ['network_address' => $addr, 'cidr' => $cidr, 'status' => $d['status'] ?? 'Active', 'updated_at' => now()];
        foreach (['24', '5', '6'] as $b) {
            // A password left empty on an edit keeps the stored one; "clear_wifiNN" removes it.
            $pw = $d["wifi{$b}_password"] ?? null;
            if ($pw !== null && $pw !== '') {
                $row["wifi{$b}_password"] = Crypt::encryptString($pw);
            } elseif (! $id || $request->boolean("clear_wifi{$b}")) {
                $row["wifi{$b}_password"] = null;
            }
        }
        if ($id) {
            DB::table('it_networks')->where('id', $id)->update($row);
        } else {
            $id = DB::table('it_networks')->insertGetId($row + ['company_id' => $cid, 'created_at' => now()]);
        }

        return response()->json(['success' => true, 'id' => $id]);
    }

    /** The list's Status switch (HTD-IT table standard): Active <-> Inactive. */
    public function networkStatus(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $n = DB::table('it_networks')->where('company_id', $cid)->where('id', $id)
            ->update(['status' => $request->boolean('active') ? 'Active' : 'Inactive', 'updated_at' => now()]);
        abort_unless($n, 404);

        return response()->json(['success' => true]);
    }

    public function deleteNetwork(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        abort_unless(DB::table('it_networks')->where('company_id', $cid)->where('id', $id)->exists(), 404);
        $using = 0;
        foreach (IpHistory::ROWS as [, $netCol]) {
            $using += DB::table('it_assets')->where('company_id', $cid)->where($netCol, $id)->count();
        }
        abort_if($using, 422, __(':n devices have an IP on this network: take them off first.', ['n' => $using]));
        DB::transaction(function () use ($id) {
            DB::table('it_asset_extra_ips')->where('network_id', $id)->delete();
            $scans = DB::table('it_network_scans')->where('network_id', $id)->pluck('id');
            DB::table('it_network_scan_results')->whereIn('scan_id', $scans)->delete();
            DB::table('it_network_scans')->whereIn('id', $scans)->delete();
            DB::table('it_networks')->where('id', $id)->delete();
        });

        return response()->json(['success' => true]);
    }

    /** Every host IP of the network, who has it (any interface or an additional IP), duplicates and the last time a scan saw it. */
    public function ips(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $n = DB::table('it_networks')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($n, 404);
        abort_if((int) $n->cidr < 20, 422, __('The IP list is shown for networks up to /20 (4,094 IPs).'));
        $holders = [];
        $assets = DB::table('it_assets')->where('company_id', $cid)->where(function ($q) use ($id) {
            foreach (IpHistory::ROWS as [, $netCol]) {
                $q->orWhere($netCol, $id);
            }
        })->get();
        ItAssets::hydrate($assets);
        foreach ($assets as $a) {
            foreach (IpHistory::ROWS as $iface => [$ipCol, $netCol]) {
                if ($a->$ipCol && (int) $a->$netCol === $id) {
                    $holders[$a->$ipCol][] = ['asset_id' => $a->id, 'tag' => $a->asset_tag, 'type' => $a->type, 'iface' => $iface, 'hostname' => $a->details['hostname'] ?? null,
                        'mac' => collect($a->macs)->first()->mac ?? null, 'modified' => $a->updated_at, 'notes' => $a->notes];
                }
            }
        }
        foreach (DB::table('it_asset_extra_ips as x')->join('it_assets as a', 'a.id', '=', 'x.asset_id')->where('x.network_id', $id)->get(['x.ip_address', 'x.label', 'x.updated_at', 'a.id', 'a.asset_tag', 'a.type']) as $x) {
            $holders[$x->ip_address][] = ['asset_id' => $x->id, 'tag' => $x->asset_tag, 'type' => $x->type, 'iface' => 'extra', 'hostname' => $x->label, 'mac' => null, 'modified' => $x->updated_at, 'notes' => $x->label];
        }
        $seen = DB::table('it_ip_history')->where('network_id', $id)->where('event', 'seen')->select('ip', DB::raw('MAX(last_at) as at'))->groupBy('ip')->pluck('at', 'ip');
        $hist = DB::table('it_ip_history')->where('network_id', $id)->distinct()->pluck('ip')->flip();
        $watched = array_flip(ItMonitorController::monitoredIps($cid, $n->location_id));   // "Add to Monitor" (HTD-IT v353)
        $rows = [];
        $from = IpCalc::toLong(IpCalc::firstHost($n->network_address, (int) $n->cidr));
        $to = IpCalc::toLong(IpCalc::lastHost($n->network_address, (int) $n->cidr));
        for ($l = $from; $l <= $to; $l++) {
            $ip = IpCalc::fromLong($l);
            $rows[] = ['ip' => $ip, 'holders' => $holders[$ip] ?? [], 'gateway' => $ip === $n->gateway,
                'dhcp' => $n->dhcp_enabled && $n->dhcp_start && $n->dhcp_end && $l >= IpCalc::toLong($n->dhcp_start) && $l <= IpCalc::toLong($n->dhcp_end),
                'last_seen' => $seen[$ip] ?? null, 'has_history' => isset($hist[$ip]), 'monitored' => isset($watched[$ip])];
        }

        return response()->json(['network' => ['id' => $n->id, 'name' => $n->name, 'network_address' => $n->network_address, 'cidr' => (int) $n->cidr, 'kinds' => ItAssets::kinds($n),
                'mask' => IpCalc::mask((int) $n->cidr), 'gateway' => $n->gateway, 'location_id' => $n->location_id],
            'rows' => $rows, 'used' => count($holders), 'duplicates' => count(array_filter($holders, fn ($h) => count($h) > 1))]);
    }

    public function ipHistory(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        abort_unless(DB::table('it_networks')->where('company_id', $cid)->where('id', $id)->exists(), 404);

        return response()->json(['rows' => DB::table('it_ip_history as h')->leftJoin('users as u', 'u.id', '=', 'h.user_id')
            ->where('h.network_id', $id)->where('h.ip', (string) $request->query('ip'))->orderByDesc('h.last_at')->limit(200)
            ->get(['h.event', 'h.asset_id', 'h.asset_tag', 'h.hostname', 'h.mac', 'h.interface', 'h.source', 'h.first_at', 'h.last_at', 'h.times_seen', 'u.username'])]);
    }

    /** Puts a device on an IP of this network (its LAN / Wi-Fi / WAN / MGMT row), same rules as the asset form. */
    public function assignIp(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['ip' => 'required|ipv4', 'asset_id' => 'required|integer', 'iface' => 'required|in:lan,wifi,wan,mgmt']);
        $n = DB::table('it_networks')->where('company_id', $cid)->where('id', $id)->first();
        $a = ItAssets::find($cid, (int) $d['asset_id']);
        abort_unless($n && $a, 404);
        if ((int) $a->location_id !== (int) $n->location_id) {
            $this->fail('asset_id', __('The device is in another location.'));
        }
        [$err] = ItAssets::resolveIp($cid, $d['ip'], $id, (int) $n->location_id);
        if ($err) {
            $this->fail('ip', $err);
        }
        [$ipCol, $netCol] = IpHistory::ROWS[$d['iface']];
        ItAssets::save($cid, $a->id, [$ipCol => $d['ip'], $netCol => $id] + ($d['iface'] === 'lan' ? ['no_ip' => false] : []));

        return response()->json(['success' => true]);
    }

    public function unassignIp(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['ip' => 'required|ipv4', 'asset_id' => 'required|integer']);
        $a = ItAssets::find($cid, (int) $d['asset_id']);
        abort_unless($a, 404);
        $data = [];
        foreach (IpHistory::ROWS as [$ipCol, $netCol]) {
            if ($a->$ipCol === $d['ip'] && (int) $a->$netCol === $id) {
                $data += [$ipCol => null, $netCol => null];
            }
        }
        $extra = DB::table('it_asset_extra_ips')->where('asset_id', $a->id)->where('ip_address', $d['ip'])->where('network_id', $id);
        if ($extra->exists()) {
            $extra->delete();
            IpHistory::record($cid, 'removed', $d['ip'], $id, $a, 'extra', 'IP list');
        }
        IpHistory::withSource('IP list', null, fn () => ItAssets::save($cid, $a->id, $data));

        return response()->json(['success' => true]);
    }

    // ------------------------------------------------------------------- assets

    public function assets(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $q = DB::table('it_assets as a')->leftJoin('it_locations as l', 'l.id', '=', 'a.location_id')->leftJoin('employees as e', 'e.id', '=', 'a.employee_id')
            ->leftJoin('it_providers as pv', 'pv.id', '=', 'a.provider_id')
            ->where('a.company_id', $cid)
            ->when($request->filled('location_id'), fn ($q) => $q->where('a.location_id', (int) $request->location_id))
            ->when($request->filled('status'), fn ($q) => $q->where('a.status', $request->status))
            // IT Dashboard links: warranties already ended / exactly the listed devices (HTD's ?linked=).
            ->when($request->warranty === 'expired', fn ($q) => $q->whereNotNull('a.warranty_end')->where('a.warranty_end', '<', now()->toDateString()))
            ->when($request->filled('linked'), fn ($q) => $q->whereIn('a.id', array_map('intval', explode(',', (string) $request->linked))))
            ->when($request->filled('type'), fn ($q) => $q->where('a.type', $request->type))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = "%{$request->search}%";
                $mac = MacVendor::normalize($request->search);
                $q->where(fn ($w) => $w->where('a.asset_tag', 'like', $s)->orWhere('a.model', 'like', $s)->orWhere('a.manufacturer', 'like', $s)->orWhere('a.serial_number', 'like', $s)
                    ->orWhere('a.ip_address', 'like', $s)->orWhere('a.wifi_ip_address', 'like', $s)->orWhere('a.details', 'like', $s)
                    ->orWhere(DB::raw("CONCAT(e.firstname, ' ', COALESCE(e.lastname, ''))"), 'like', $s)
                    ->orWhereExists(fn ($m) => $m->from('it_asset_macs as m')->whereColumn('m.asset_id', 'a.id')->where('m.mac', 'like', $mac ? $mac : $s)));
            });
        ItAssetTypes::applyCategory($q, $request->query('category'), 'a.type');
        $counts = [];
        foreach (array_keys(ItAssetTypes::CATEGORIES) as $k) {
            $c = DB::table('it_assets')->where('company_id', $cid);
            ItAssetTypes::applyCategory($c, $k);
            $counts[$k] = $c->count();
        }
        // HTD-IT table standard (ItTable.vue): every field is a column, the type's details as d_{key}, filters = columns.
        if ($request->filled('itt') || $request->filled('_colValues')) {
            $j = fn ($k) => "NULLIF(JSON_UNQUOTE(JSON_EXTRACT(a.details, '$.$k')), 'null')";
            $cols = ['asset_tag' => ['sql' => 'a.asset_tag'], 'hostname' => ['sql' => $j('hostname')], 'type' => ['sql' => 'a.type'],
                'manufacturer' => ['sql' => 'a.manufacturer'], 'model' => ['sql' => 'a.model'], 'serial_number' => ['sql' => 'a.serial_number'],
                'ip_address' => ['sql' => 'a.ip_address'], 'work_mode' => ['sql' => 'a.work_mode'], 'wifi_ip_address' => ['sql' => 'a.wifi_ip_address'],
                'wan_ip_address' => ['sql' => 'a.wan_ip_address'], 'macs_text' => ['sql' => '(SELECT GROUP_CONCAT(m.mac SEPARATOR \', \') FROM it_asset_macs m WHERE m.asset_id = a.id)'],
                'location' => ['sql' => 'l.name'], 'employee' => ['sql' => "TRIM(CONCAT(COALESCE(e.firstname, ''), ' ', COALESCE(e.lastname, '')))"],
                'purchase_date' => ['sql' => 'a.purchase_date', 'type' => 'date'], 'warranty_end' => ['sql' => 'a.warranty_end', 'type' => 'date'],
                'mgmt_ip_address' => ['sql' => 'a.mgmt_ip_address'], 'no_ip' => ['sql' => 'a.no_ip', 'type' => 'bool'],
                'uplink' => ['sql' => '(SELECT u.asset_tag FROM it_assets u WHERE u.id = a.uplink_asset_id)'], 'uplink_medium' => ['sql' => 'a.uplink_medium'],
                'room' => ['sql' => '(SELECT r.name FROM it_rooms r WHERE r.id = a.room_id)'], 'assigned_note' => ['sql' => 'a.assigned_note'],
                'notes' => ['sql' => 'a.notes'], 'source_note' => ['sql' => 'a.source_note'], 'created_at' => ['sql' => 'a.created_at', 'type' => 'date'],
                'status' => ['sql' => 'a.status'], 'id' => ['sql' => 'a.id', 'type' => 'num']];
            $detail = ItAssetTypes::detailColumns($request->query('category'));
            foreach ($detail as $k => $f) {
                $cols['d_' . $k] = ['sql' => $j($k), 'type' => $f['type'] === 'date' ? 'date' : ($f['type'] === 'number' ? 'num' : 'text')];
            }
            $dupIps = [];
            foreach (['ip_address', 'wifi_ip_address'] as $col) {
                foreach (DB::table('it_assets')->where('company_id', $cid)->whereNotNull($col)->where($col, '<>', '')->select($col, DB::raw('count(*) c'))->groupBy($col)->having('c', '>', 1)->pluck($col) as $ip) {
                    $dupIps[$ip] = true;
                }
            }

            return \App\Support\ItAdmin\ItTable::respond($request, $q, $cols, [
                'select' => ['a.*', 'l.name as location', 'pv.name as provider', DB::raw("TRIM(CONCAT(COALESCE(e.firstname, ''), ' ', COALESCE(e.lastname, ''))) as employee")],
                'countKey' => 'a.id', 'defaultSort' => ['asset_tag', 'asc'], 'status' => "a.status <> 'Retired'",
                'after' => function ($rows) use ($detail, $dupIps) {
                    ItAssets::hydrate($rows);
                    $rooms = DB::table('it_rooms')->whereIn('id', $rows->pluck('room_id')->filter()->all() ?: [0])->pluck('name', 'id');
                    $ups = DB::table('it_assets')->whereIn('id', $rows->pluck('uplink_asset_id')->filter()->all() ?: [0])->pluck('asset_tag', 'id');
                    foreach ($rows as $r) {
                        $r->hostname = $r->details['hostname'] ?? null;
                        foreach ($detail as $k => $f) {
                            $r->{'d_' . $k} = $r->details[$k] ?? null;
                        }
                        $r->duplicate_ip = isset($dupIps[$r->ip_address]) || isset($dupIps[$r->wifi_ip_address]);
                        $r->macs_text = collect($r->macs)->pluck('mac')->implode(', ');
                        $r->room = $rooms[$r->room_id] ?? null;
                        $r->uplink = $ups[$r->uplink_asset_id] ?? null;
                    }
                },
                'extra' => ['counts' => $counts, 'detail_cols' => $detail],
            ]);
        }
        $total = (clone $q)->count();
        $sort = in_array($request->SortField, ['asset_tag', 'type', 'model', 'ip_address', 'status', 'warranty_end'], true) ? 'a.' . $request->SortField : 'a.asset_tag';
        $limit = (int) ($request->limit ?: 20);
        $rows = $q->orderBy($sort, $request->SortType === 'desc' ? 'desc' : 'asc')
            ->offset(max(0, ((int) $request->page - 1) * $limit))->limit($limit > 0 ? $limit : 100000)
            ->get(['a.*', 'l.name as location', DB::raw("TRIM(CONCAT(e.firstname, ' ', COALESCE(e.lastname, ''))) as employee")]);
        ItAssets::hydrate($rows);
        $dups = [];
        foreach (['ip_address', 'wifi_ip_address'] as $col) {
            foreach (DB::table('it_assets')->where('company_id', $cid)->whereNotNull($col)->select($col, DB::raw('count(*) c'))->groupBy($col)->having('c', '>', 1)->pluck($col) as $ip) {
                $dups[$ip] = true;
            }
        }
        foreach ($rows as $r) {
            $r->hostname = $r->details['hostname'] ?? null;
            $r->duplicate_ip = isset($dups[$r->ip_address]) || isset($dups[$r->wifi_ip_address]);
            unset($r->source_note);
        }

        return response()->json(['assets' => $rows, 'totalRows' => $total, 'counts' => $counts]);
    }

    public function asset(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $a = ItAssets::find($this->company($request), $id);
        abort_unless($a, 404);
        // HTD-IT's read-only Antivirus / Remote access tabs (ItEndpointImport).
        $a->antivirus = DB::table('it_asset_antivirus')->where('asset_id', $id)->first();
        $a->remote_access = DB::table('it_asset_remote_access')->where('asset_id', $id)->orderBy('tool')->get();

        return response()->json(['asset' => $a]);
    }

    /**
     * Antivirus (SEP devices CSV) / Remote access (GoTo devices xlsx) export, as HTD-IT's imports: step 1 = check (dry run,
     * the file kept private under storage/), step 2 = import. POST itadmin/endpoint-import/{sep|goto}/check | run.
     */
    public function endpointCheck(Request $request, string $tool)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $request->validate(['file' => 'required|file|mimes:csv,txt,xlsx,xls|max:20480']);
        $f = $request->file('file');
        $token = (string) \Illuminate\Support\Str::uuid();
        $ext = strtolower($f->getClientOriginalExtension()) === 'csv' ? 'csv' : (strtolower($f->getClientOriginalExtension()) ?: 'csv');
        $dir = storage_path("app/itadmin-endpoint-import/$cid");
        is_dir($dir) || mkdir($dir, 0775, true);
        $f->move($dir, "$token.$ext");
        file_put_contents("$dir/$token.name", mb_substr($f->getClientOriginalName(), 0, 191));
        $r = \App\Support\ItAdmin\ItEndpointImport::run($cid, $tool, "$dir/$token.$ext", "x.$ext", false);
        if ($r['error']) {
            @unlink("$dir/$token.$ext");
            @unlink("$dir/$token.name");
            abort(422, $r['error']);
        }

        return response()->json(['token' => $token, 'name' => $f->getClientOriginalName()] + $r);
    }

    public function endpointRun(Request $request, string $tool)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $token = $request->validate(['token' => 'required|uuid'])['token'];
        $dir = storage_path("app/itadmin-endpoint-import/$cid");
        $path = collect(glob("$dir/$token.*"))->first(fn ($p) => ! str_ends_with($p, '.name'));
        abort_unless($path && is_file($path), 422, __('The file is gone — upload it again.'));
        $name = @file_get_contents("$dir/$token.name") ?: basename($path);
        $r = DB::transaction(fn () => \App\Support\ItAdmin\ItEndpointImport::run($cid, $tool, $path, $name, true));
        @unlink($path);
        @unlink("$dir/$token.name");

        return response()->json($r + ['success' => true]);
    }

    /**
     * HTD-IT's Status cell of the devices lists (AssetsController::condition): what the device is doing now -- Online (Active) /
     * Spare / In Storage / In Repair / Deactivated (Retired); Spare and In Storage say in which room of its location it is kept.
     * POST itadmin/assets/{id}/condition { status, room_id }.
     */
    public function assetCondition(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['status' => 'required|in:' . implode(',', ItAssetTypes::STATUSES), 'room_id' => 'nullable|integer']);
        $a = DB::table('it_assets')->where('company_id', $cid)->where('id', $id)->first(['id', 'location_id', 'room_id']);
        abort_unless($a, 404);
        $room = in_array($d['status'], ['Spare', 'In Storage'], true) ? ($d['room_id'] ?? null) : $a->room_id;
        if ($room && $room !== $a->room_id && ! DB::table('it_rooms')->where('company_id', $cid)->where('id', $room)->where('location_id', $a->location_id)->exists()) {
            $this->fail('room_id', __('That room is not in the location of this device.'));
        }
        DB::table('it_assets')->where('id', $id)->update(['status' => $d['status'], 'room_id' => $room, 'updated_at' => now()]);

        return response()->json(['success' => true]);
    }

    /** The list's Status switch: Active <-> Retired (HTD-IT table standard). */
    public function assetStatus(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $n = DB::table('it_assets')->where('company_id', $cid)->where('id', $id)
            ->update(['status' => $request->boolean('active') ? 'Active' : 'Retired', 'updated_at' => now()]);
        abort_unless($n, 404);

        return response()->json(['success' => true]);
    }

    /** HTD-IT's inline editing of the devices list: simple fields only (IPs, location, MACs stay in the form). POST itadmin/assets/{id}/inline */
    public function assetInline(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        \App\Support\ItAdmin\ItInline::apply($request, $cid, 'it_assets', $id, [
            'asset_tag' => 'required|string|max:60', 'type' => 'required|in:' . implode(',', array_keys(ItAssetTypes::types())),
            'manufacturer' => 'nullable|string|max:191', 'model' => 'nullable|string|max:191', 'serial_number' => 'nullable|string|max:191',
            'work_mode' => 'nullable|in:' . implode(',', ItAssetTypes::WORK_MODES), 'employee_id' => 'nullable|integer',
            'purchase_date' => 'nullable|date', 'warranty_end' => 'nullable|date', 'status' => 'required|in:' . implode(',', ItAssetTypes::STATUSES),
            'provider_id' => 'nullable|integer', // the device's provider (HTD-IT 2026-12-18: firewalls show their linked provider)
        ], ['employee_id' => 'employees', 'provider_id' => 'it_providers'], function ($f, $v) use ($cid, $id) {
            if ($f === 'asset_tag' && DB::table('it_assets')->where('company_id', $cid)->where('asset_tag', $v)->where('id', '<>', $id)->exists()) {
                $this->fail('value', __('Another device already has the tag :tag.', ['tag' => $v]));
            }
        });

        return response()->json(['success' => true, 'message' => __('Saved')]);
    }

    public function saveAsset(Request $request, ?int $id = null)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $types = array_keys(ItAssetTypes::types());
        $d = $request->validate(['asset_tag' => 'required|string|max:60', 'type' => 'required|in:' . implode(',', $types), 'location_id' => 'required|integer',
            'manufacturer' => 'nullable|string|max:191', 'model' => 'nullable|string|max:191', 'serial_number' => 'nullable|string|max:191',
            'ip_address' => 'nullable|string|max:45', 'ip_network_id' => 'nullable|integer', 'no_ip' => 'boolean',
            'wifi_ip_address' => 'nullable|string|max:45', 'wifi_network_id' => 'nullable|integer',
            'wan_ip_address' => 'nullable|string|max:45', 'wan_network_id' => 'nullable|integer',
            'mgmt_ip_address' => 'nullable|string|max:45', 'mgmt_network_id' => 'nullable|integer',
            'uplink_asset_id' => 'nullable|integer', 'uplink_medium' => 'nullable|string|max:20', 'room_id' => 'nullable|integer',
            'employee_id' => 'nullable|integer', 'assigned_note' => 'nullable|string|max:191', 'purchase_date' => 'nullable|date', 'warranty_end' => 'nullable|date',
            'provider_id' => 'nullable|integer',
            'status' => 'required|in:' . implode(',', ItAssetTypes::STATUSES), 'work_mode' => 'nullable|in:' . implode(',', ItAssetTypes::WORK_MODES),
            'notes' => 'nullable|string', 'details' => 'nullable|array',
            'macs' => 'nullable|array', 'macs.*.mac' => 'nullable|string|max:30', 'macs.*.label' => 'nullable|string|max:60',
            'extra_ips' => 'nullable|array', 'extra_ips.*.ip_address' => 'nullable|string|max:45', 'extra_ips.*.network_id' => 'nullable|integer', 'extra_ips.*.label' => 'nullable|string|max:100']);
        $loc = (int) $d['location_id'];
        abort_unless(DB::table('it_locations')->where('company_id', $cid)->where('id', $loc)->exists(), 422, __('Location not found in this company.'));
        if (DB::table('it_assets')->where('company_id', $cid)->where('asset_tag', $d['asset_tag'])->when($id, fn ($q) => $q->where('id', '<>', $id))->exists()) {
            $this->fail('asset_tag', __('Another device already has the tag :tag.', ['tag' => $d['asset_tag']]));
        }
        foreach (['employee_id' => 'employees', 'uplink_asset_id' => 'it_assets', 'room_id' => 'it_rooms', 'provider_id' => 'it_providers'] as $f => $t) {
            if (! empty($d[$f]) && ! DB::table($t)->where('company_id', $cid)->where('id', $d[$f])->exists()) {
                $this->fail($f, __('Not found in this company.'));
            }
        }
        $old = $id ? DB::table('it_assets')->where('company_id', $cid)->where('id', $id)->first() : null;
        abort_if($id && ! $old, 404);

        // The four IP rows: each inside a network of the location (WAN may be a public IP with no network registered).
        foreach (IpHistory::ROWS as $iface => [$ipCol, $netCol]) {
            [$err, $net] = ItAssets::resolveIp($cid, $d[$ipCol] ?? null, $d[$netCol] ?? null, $loc, $old->$ipCol ?? null, $old->$netCol ?? null, $iface !== 'wan');
            if ($err) {
                $this->fail($ipCol, $err);
            }
            // A device at home has no fixed IP: it stays on (or joins) the home network without one (2026-12-29).
            if (! $net && $iface === 'lan' && ! empty($d[$netCol]) && trim((string) ($d[$ipCol] ?? '')) === '') {
                $net = DB::table('it_networks')->where('company_id', $cid)->where('location_id', $loc)->where('id', $d[$netCol])->where('type', 'LAN-HOME')->value('id');
            }
            $d[$ipCol] = trim((string) ($d[$ipCol] ?? '')) ?: null;
            $d[$netCol] = $net;
        }
        if (in_array($d['type'], ItAssetTypes::REQUIRES_IP, true) && ! $d['ip_address'] && ! $d['wan_ip_address'] && empty($d['no_ip'])) {
            $this->fail('ip_address', __('A :type needs its IP.', ['type' => $d['type']]));
        }
        $macs = [];
        foreach ((array) ($d['macs'] ?? []) as $i => $m) {
            if (! trim((string) ($m['mac'] ?? ''))) {
                continue;
            }
            $mac = MacVendor::normalize($m['mac']) ?? $this->fail("macs.$i.mac", __('":mac" is not a MAC address.', ['mac' => $m['mac']]));
            $taken = DB::table('it_asset_macs as m')->join('it_assets as a', 'a.id', '=', 'm.asset_id')->where('a.company_id', $cid)->where('m.mac', $mac)
                ->when($id, fn ($q) => $q->where('a.id', '<>', $id))->value('a.asset_tag');
            if ($taken || isset($macs[$mac])) {
                $this->fail("macs.$i.mac", __(':mac is already registered on :tag.', ['mac' => $mac, 'tag' => $taken ?: $d['asset_tag']]));
            }
            $macs[$mac] = mb_substr(trim((string) ($m['label'] ?? '')), 0, 60) ?: null;
        }
        $own = array_filter([$d['ip_address'], $d['wifi_ip_address'], $d['wan_ip_address'], $d['mgmt_ip_address']]);
        $extras = [];
        foreach ((array) ($d['extra_ips'] ?? []) as $i => $x) {
            $ip = trim((string) ($x['ip_address'] ?? ''));
            if ($ip === '') {
                continue;
            }
            [$err, $net] = ItAssets::resolveIp($cid, $ip, $x['network_id'] ?? null, $loc);
            $err ??= in_array($ip, $own, true) ? __(':ip is already one of this device\'s main IPs.', ['ip' => $ip]) : (isset($extras[$ip]) ? __(':ip is listed twice.', ['ip' => $ip]) : null);
            if ($err) {
                $this->fail("extra_ips.$i.ip_address", $err);
            }
            $extras[$ip] = ['network_id' => $net, 'label' => mb_substr(trim((string) ($x['label'] ?? '')), 0, 100) ?: null];
        }
        // Only the type's own fields are kept in details.
        $fields = ItAssetTypes::types()[$d['type']];
        $details = array_filter(array_intersect_key((array) ($d['details'] ?? []), $fields), fn ($v) => $v !== null && $v !== '');
        $row = collect($d)->except(['macs', 'extra_ips', 'details'])->all() + ['details' => $details];
        $row['no_ip'] = ! empty($d['no_ip']);
        $row['work_mode'] = $d['work_mode'] ?? 'Office';

        $id = DB::transaction(function () use ($cid, $id, $row, $macs, $extras) {
            $id = ItAssets::save($cid, $id, $row);
            DB::table('it_asset_macs')->where('asset_id', $id)->whereNotIn('mac', array_keys($macs) ?: ['-'])->delete();
            foreach ($macs as $mac => $label) {
                DB::table('it_asset_macs')->updateOrInsert(['asset_id' => $id, 'mac' => $mac], ['label' => $label, 'updated_at' => now(), 'created_at' => now()]);
            }
            $asset = DB::table('it_assets')->where('id', $id)->first();
            foreach (DB::table('it_asset_extra_ips')->where('asset_id', $id)->get() as $x) {
                if (! isset($extras[$x->ip_address])) {
                    DB::table('it_asset_extra_ips')->where('id', $x->id)->delete();
                    IpHistory::record($cid, 'removed', $x->ip_address, $x->network_id, $asset, 'extra');
                } else {
                    DB::table('it_asset_extra_ips')->where('id', $x->id)->update($extras[$x->ip_address] + ['updated_at' => now()]);
                    unset($extras[$x->ip_address]);
                }
            }
            foreach ($extras as $ip => $x) {
                DB::table('it_asset_extra_ips')->insert($x + ['asset_id' => $id, 'ip_address' => $ip, 'created_at' => now(), 'updated_at' => now()]);
                IpHistory::record($cid, 'assigned', $ip, $x['network_id'], $asset, 'extra');
            }

            return $id;
        });

        return response()->json(['success' => true, 'id' => $id]);
    }

    public function deleteAsset(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        ItAssets::delete($this->company($request), $id);

        return response()->json(['success' => true]);
    }
}
