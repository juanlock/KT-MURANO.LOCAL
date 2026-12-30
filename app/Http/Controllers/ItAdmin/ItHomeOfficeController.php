<?php

namespace App\Http\Controllers\ItAdmin;

use App\Support\ItAdmin\IpCalc;
use App\Support\ItAdmin\ItTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * IT Admin -> Home Networks, as HTD-IT's HomeOfficesController (2026-12-13): the list of home offices (LAN-HOME networks) and
 * ONE form for someone working from home -- the person, the home address, the home's internet line (+ its portal login in the
 * vault), the home router and its Wi-Fi, the devices on the home network (ticked join it, unticked leave it), an optional
 * firewall at home and the person's client VPN user on it. Save creates / links it all.
 */
class ItHomeOfficeController extends ItAdminController
{
    /** Usual home internet providers, offered as you type (besides the registered providers). */
    public const HOME_ISPS = ['Verizon Fios', 'Comcast Xfinity', 'Optimum', 'Spectrum', 'AT&T', 'Dish', 'T-Mobile Home Internet', 'Frontier', 'Cox'];

    private const EMP_NAME = "TRIM(CONCAT(COALESCE(e.firstname,''),' ',COALESCE(e.lastname,'')))";

    /** The list (HTD-IT home-offices/index): Person · Location · Address · Home network · Router IP · Router · Internet · # Devices · Devices · VPN user. */
    public function index(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $on = '(a.ip_network_id = n.id) AND a.id <> COALESCE(n.managed_by_asset_id, 0)';
        $person = "COALESCE(n.home_employee_id, r.employee_id, (SELECT a.employee_id FROM it_assets a WHERE $on AND a.employee_id IS NOT NULL LIMIT 1))";
        $q = DB::table('it_networks as n')->where('n.company_id', $cid)->where('n.type', 'LAN-HOME')
            ->leftJoin('it_locations as l', 'l.id', '=', 'n.location_id')
            ->leftJoin('it_assets as r', 'r.id', '=', 'n.managed_by_asset_id')
            ->when($request->filled('location_id'), fn ($w) => $w->where('n.location_id', (int) $request->location_id));
        $cols = [
            'person' => ['sql' => "COALESCE((SELECT " . self::EMP_NAME . " FROM employees e WHERE e.id = $person), n.name)"],
            'location' => ['sql' => 'l.name'],
            'home_address' => ['sql' => 'n.home_address'],
            'range' => ['sql' => "CONCAT(n.network_address, '/', n.cidr)", 'ip' => true],
            'gateway' => ['sql' => 'n.gateway', 'ip' => true],
            'router' => ['sql' => "CONCAT_WS(' · ', r.asset_tag, r.model)"],
            'isp' => ['sql' => "COALESCE((SELECT GROUP_CONCAT(i.name ORDER BY i.name SEPARATOR ', ') FROM it_isp_connections i WHERE i.home_network_id = n.id), n.home_isp, r.manufacturer)"],
            'devices_count' => ['sql' => "(SELECT COUNT(*) FROM it_assets a WHERE $on AND (a.status IS NULL OR a.status NOT IN ('Retired','Inactive')))", 'type' => 'num'],
            'devices' => ['sql' => "(SELECT GROUP_CONCAT(CONCAT(a.asset_tag, ' · ', a.type) ORDER BY a.type, a.asset_tag SEPARATOR ', ') FROM it_assets a WHERE $on)"],
            'vpn' => ['sql' => "(SELECT GROUP_CONCAT(CONCAT(u.username, ' @ ', COALESCE(f.asset_tag, '?'), IF(u.status <> 'Active', ' (off)', '')) SEPARATOR ', ')"
                . " FROM it_vpn_users u LEFT JOIN it_assets f ON f.id = u.firewall_asset_id WHERE u.company_id = n.company_id AND u.employee_id = $person)"],
            'name' => ['sql' => 'n.name'],
            'home_phone' => ['sql' => 'n.home_phone'],
            'home_billing_address' => ['sql' => 'n.home_billing_address'],
            'notes' => ['sql' => 'n.notes'],
            'source_note' => ['sql' => 'n.source_note'],
            'created_at' => ['sql' => 'n.created_at', 'type' => 'date'],
            'id' => ['sql' => 'n.id', 'type' => 'num'],
        ];
        $select = ['n.id', 'n.status', 'n.location_id'];
        foreach (['address', 'city'] as $f) {
            $select[] = DB::raw("(SELECT e.$f FROM employees e WHERE e.id = $person) as person_$f");
        }
        foreach ($cols as $k => $c) {
            if ($k !== 'id') {
                $select[] = DB::raw("{$c['sql']} as `$k`");
            }
        }

        return ItTable::respond($request, $q, $cols, ['select' => $select, 'countKey' => 'n.id', 'status' => "n.status = 'Active'", 'defaultSort' => ['person', 'asc'],
            'after' => fn ($rows) => $rows->each(function ($r) {   // "Name (City)", HTD-IT v360
                $r->city = self::cityFromAddress($r->home_address) ?: ($r->person_city ?: self::cityFromAddress($r->person_address));
                unset($r->person_address, $r->person_city);
            })]);
    }

    /** The city of a free-text US address ("street, City, State ZIP"); null when it can't be told. */
    public static function cityFromAddress(?string $addr): ?string
    {
        $s = preg_replace('/\s+/', ' ', preg_replace('/\s*[\r\n]+\s*/', ', ', trim((string) $addr)));

        return preg_match("/,\s*([\p{L}][\p{L}.'\- ]*?)\s*,\s*[\p{L}][\p{L}. ]*?\s+\d{5}(?:-\d{4})?\s*$/u", $s, $m) ? trim($m[1]) : null;
    }

    /**
     * Logins tab (HTD-IT v358): every vault entry of this home -- its internet lines, its devices and the person's own. A login of a
     * device that is not in this home (the person's office PC) stays out. Never a password here (the vault's logged reveal shows it).
     */
    private function logins(int $cid, ?object $n, int $empId): array
    {
        $isps = $n ? DB::table('it_isp_connections')->where('company_id', $cid)->where('home_network_id', $n->id)->pluck('id')->all() : [];
        $assets = $n ? DB::table('it_assets')->where('company_id', $cid)->where(fn ($q) => $q->where('ip_network_id', $n->id)->orWhere('id', $n->managed_by_asset_id ?? 0))->pluck('id')->all() : [];
        if (! $isps && ! $assets && ! $empId) {
            return [];
        }

        return DB::table('it_credentials as c')->leftJoin('it_assets as a', 'a.id', '=', 'c.asset_id')->where('c.company_id', $cid)
            ->where(fn ($q) => $q->whereIn('c.isp_id', $isps ?: [0])->orWhereIn('c.asset_id', $assets ?: [0])->when($empId, fn ($w) => $w->orWhere('c.employee_id', $empId)))
            ->where(fn ($q) => $q->whereNull('c.asset_id')->orWhereIn('c.asset_id', $assets ?: [0]))
            ->orderByRaw("c.status = 'Inactive'")->orderBy('c.name')
            ->get(['c.id', 'c.name', 'c.category', 'c.username', 'c.phone', 'c.status', 'c.isp_id', 'c.asset_id', 'a.asset_tag', 'a.type as asset_type',
                DB::raw('(c.password IS NOT NULL OR c.secret IS NOT NULL OR c.extra_passwords IS NOT NULL) as has_secret')])
            ->map(fn ($c) => (array) $c + ['group' => $c->isp_id && in_array($c->isp_id, $isps) ? 'isp' : ($c->asset_id ? 'device' : 'person')])->all();
    }

    /** One home office for the form (id 0 = a new one: ?employee_id= fills the person's devices). */
    public function show(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $manage = $this->can($request, 'itadmin_manage');
        $vault = $this->can($request, 'itadmin_passwords');
        $n = $id ? DB::table('it_networks')->where('company_id', $cid)->where('id', $id)->where('type', 'LAN-HOME')->first() : null;
        abort_if($id && ! $n, 404);
        $router = $n && $n->managed_by_asset_id ? DB::table('it_assets')->where('id', $n->managed_by_asset_id)->first() : null;
        $empId = (int) ($request->query('employee_id') ?: ($n ? $this->personOf($n, $router) : 0));
        $emp = $empId ? DB::table('employees')->where('id', $empId)->first(['id', 'firstname', 'lastname', 'phone', 'address', 'email']) : null;

        // Devices that may be ticked: the person's and those already on this home network (never its router / home firewall).
        $devices = DB::table('it_assets as a')->where('a.company_id', $cid)
            ->where(fn ($w) => $w->when($empId, fn ($x) => $x->where('a.employee_id', $empId))->when($n, fn ($x) => $x->orWhere('a.ip_network_id', $n->id))->when(! $empId && ! $n, fn ($x) => $x->whereRaw('0')))
            ->when($router, fn ($w) => $w->where('a.id', '<>', $router->id))
            ->orderBy('a.type')->orderBy('a.asset_tag')
            ->get(['a.id', 'a.asset_tag', 'a.type', 'a.model', 'a.ip_address', 'a.ip_network_id', 'a.status']);
        $homeFws = $devices->where('type', 'Firewall')->filter(fn ($a) => $n && (int) $a->ip_network_id === (int) $n->id)->values();
        $devices = $devices->reject(fn ($a) => $a->type === 'Firewall' && $n && (int) $a->ip_network_id === (int) $n->id)
            ->map(fn ($a) => (object) ((array) $a + ['on' => $n && (int) $a->ip_network_id === (int) $n->id]))->values();

        $isp = $n ? DB::table('it_isp_connections')->where('company_id', $cid)->where('home_network_id', $n->id)->orderBy('id')->first() : null;
        $login = $isp ? DB::table('it_credentials')->where('company_id', $cid)->where('isp_id', $isp->id)->where('category', 'Portal')->orderBy('id')->first() : null;
        $dec = fn ($v) => $v ? rescue(fn () => Crypt::decryptString($v), null, false) : null;
        $vpn = $empId && $homeFws->count()
            ? DB::table('it_vpn_users')->where('company_id', $cid)->where('employee_id', $empId)->whereIn('firewall_asset_id', $homeFws->pluck('id'))->orderBy('id')->first() : null;
        $wifi = [];
        foreach (['24', '5', '6'] as $b) {
            $wifi[$b] = ['ssid' => $n->{"wifi{$b}_ssid"} ?? null, 'has_password' => (bool) ($n->{"wifi{$b}_password"} ?? null),
                'password' => $manage && $n ? $dec($n->{"wifi{$b}_password"}) : null];
        }

        return response()->json([
            'network' => $n ? ['id' => $n->id, 'name' => $n->name, 'location_id' => $n->location_id, 'network_address' => $n->network_address, 'cidr' => $n->cidr,
                'gateway' => $n->gateway, 'home_address' => $n->home_address, 'home_phone' => $n->home_phone, 'home_billing_address' => $n->home_billing_address,
                'notes' => $n->notes, 'source_note' => $n->source_note, 'status' => $n->status] : null,
            'employee' => $emp ? ['id' => $emp->id, 'name' => trim($emp->firstname . ' ' . $emp->lastname), 'phone' => $emp->phone, 'address' => $emp->address, 'email' => $emp->email] : null,
            'router' => $router ? ['id' => $router->id, 'asset_tag' => $router->asset_tag, 'model' => $router->model, 'manufacturer' => $router->manufacturer, 'provider_id' => $router->provider_id] : null,
            'wifi' => $wifi,
            'logins' => $vault ? $this->logins($cid, $n, $empId) : null,
            'devices' => $devices,
            'firewalls' => $homeFws->map(fn ($a) => ['id' => $a->id, 'asset_tag' => $a->asset_tag, 'model' => $a->model])->values(),
            'vpn' => $vpn ? ['firewall_id' => $vpn->firewall_asset_id, 'username' => $vpn->username, 'status' => $vpn->status, 'has_password' => (bool) $vpn->credential_id] : null,
            'isp' => $isp ? (array) $isp + ['login_user' => $login->username ?? null, 'has_login_password' => (bool) ($login->password ?? null),
                'login_password' => $vault && $login ? $dec($login->password) : null, 'login_secret' => $vault && $login ? $dec($login->secret) : null] : null,
            'home_isps' => \App\Support\ItAdmin\ItDroplists::values($cid, 'home_isp'),
        ]);
    }

    /** Whose home: the network's person, else the router's, else a device's on it. */
    private function personOf(object $n, ?object $router): ?int
    {
        return $n->home_employee_id ?: ($router->employee_id ?? null)
            ?: DB::table('it_assets')->where('ip_network_id', $n->id)->whereNotNull('employee_id')->where('id', '<>', $n->managed_by_asset_id ?? 0)->value('employee_id');
    }

    public function save(Request $request, ?int $id = null)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $network = $id ? DB::table('it_networks')->where('company_id', $cid)->where('id', $id)->where('type', 'LAN-HOME')->first() : null;
        abort_if($id && ! $network, 404);
        $d = $request->validate([
            'location_id' => [$network ? 'nullable' : 'required', 'integer'],
            'employee_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:191'],
            'network_address' => ['required', 'ipv4'], 'cidr' => ['required', 'integer', 'between:16,30'], 'gateway' => ['required', 'ipv4'],
            'router_model' => ['nullable', 'string', 'max:100'],
            'new_firewall' => ['nullable', 'boolean'], 'firewall_model' => ['nullable', 'string', 'max:100'],
            'devices' => ['array'], 'devices.*' => ['integer'], 'new_printer' => ['nullable', 'boolean'], 'new_phone' => ['nullable', 'boolean'],
            'vpn' => ['nullable', 'in:yes,no'],
            'firewall_id' => ['nullable', 'required_if:vpn,yes', 'integer'], 'vpn_username' => ['nullable', 'required_if:vpn,yes', 'string', 'max:191'],
            'vpn_password' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'], 'home_address' => ['nullable', 'string', 'max:1000'], 'home_phone' => ['nullable', 'string', 'max:150'],
            'home_billing_address' => ['nullable', 'string', 'max:1000'],
            'wifi' => ['nullable', 'array'], 'wifi.*.ssid' => ['nullable', 'string', 'max:100'], 'wifi.*.password' => ['nullable', 'string', 'max:200'],
            'emp_phone' => ['nullable', 'string', 'max:150'], 'emp_copy_address' => ['nullable', 'boolean'],
            'isp' => ['nullable', 'array'],
            'isp.provider_id' => ['nullable', 'integer'], 'isp.connection_type' => ['nullable', 'string', 'max:50'], 'isp.status' => ['nullable', 'in:Active,Inactive'],
            'isp.account_number' => ['nullable', 'string', 'max:191'], 'isp.account_phone' => ['nullable', 'string', 'max:150'], 'isp.account_email' => ['nullable', 'email', 'max:191'],
            'isp.bandwidth_down' => ['nullable', 'integer', 'min:0', 'max:100000'], 'isp.bandwidth_up' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'isp.dynamic_ip' => ['nullable', 'boolean'],
            'isp.public_ip' => ['nullable', 'regex:/^\d{1,3}(\.\d{1,3}){3}(\s*-\s*(\d{1,3}(\.\d{1,3}){3}|\d{1,3}))?$/'],
            'isp.wan_cidr' => ['nullable', 'integer', 'between:16,32'], 'isp.wan_gateway' => ['nullable', 'ipv4'], 'isp.dns1' => ['nullable', 'ipv4'], 'isp.dns2' => ['nullable', 'ipv4'],
            'isp.portal_url' => ['nullable', 'string', 'max:255'], 'isp.monthly_cost' => ['nullable', 'numeric', 'min:0'], 'isp.contract_end' => ['nullable', 'date'],
            'isp.notes' => ['nullable', 'string', 'max:5000'],
            'isp.login_user' => ['nullable', 'string', 'max:191'], 'isp.login_password' => ['nullable', 'string', 'max:500'], 'isp.login_secret' => ['nullable', 'string', 'max:1000'],
        ], [
            'firewall_id.required_if' => __('VPN: pick the firewall.'), 'vpn_username.required_if' => __('VPN: type the username.'),
            'isp.public_ip.regex' => __('Internet line: public IPs = one IP (73.12.34.56) or a range (75.150.235.97-101).'),
        ]);

        // The home range: the network address of its block; the router a usable host of it.
        $net = $d['network_address'];
        $cidr = (int) $d['cidr'];
        if (IpCalc::network($net, $cidr) !== $net) {
            throw ValidationException::withMessages(['network_address' => __(':ip is not the network address of a /:cidr (it would be :net).', ['ip' => $net, 'cidr' => $cidr, 'net' => IpCalc::network($net, $cidr)])]);
        }
        $inRange = fn ($ip) => $ip && IpCalc::network($ip, $cidr) === $net && $ip !== $net && $ip !== IpCalc::broadcast($net, $cidr);
        if (! $inRange($d['gateway'])) {
            throw ValidationException::withMessages(['gateway' => __('The router IP must be a usable host of :net.', ['net' => "$net/$cidr"])]);
        }
        $locId = $network ? (int) $network->location_id : (int) $d['location_id'];
        abort_unless(DB::table('it_locations')->where('company_id', $cid)->where('id', $locId)->exists(), 422, __('Location not found in this company.'));
        $emp = DB::table('employees')->where('id', $d['employee_id'])->where(fn ($w) => $w->where('company_id', $cid)->orWhereNull('company_id'))->first();
        abort_unless($emp, 422, __('Employee not found.'));
        $empName = trim($emp->firstname . ' ' . $emp->lastname);
        $router = $network && $network->managed_by_asset_id ? DB::table('it_assets')->where('id', $network->managed_by_asset_id)->first() : null;

        $onNetwork = $network ? DB::table('it_assets')->where('company_id', $cid)->where('ip_network_id', $network->id)->where('id', '<>', $router->id ?? 0)->get() : collect();
        $ticked = array_map('intval', $d['devices'] ?? []);
        $devices = DB::table('it_assets')->where('company_id', $cid)->whereIn('id', $ticked ?: [0])
            ->where(fn ($w) => $w->where('employee_id', $emp->id)->orWhereIn('id', $onNetwork->pluck('id')->all() ?: [0]))->get();
        // its firewall is not a tick box of Devices: it never "leaves" by not being ticked
        $leaving = $onNetwork->reject(fn ($a) => in_array((int) $a->id, $ticked, true) || $a->type === 'Firewall');
        $homeFwIds = $onNetwork->where('type', 'Firewall')->pluck('id')->all();
        $vpnMode = $homeFwIds ? ($d['vpn'] ?? null) : null;
        $fw = null;
        if ($vpnMode === 'yes') {
            abort_unless(in_array((int) $d['firewall_id'], array_map('intval', $homeFwIds), true), 422, __('VPN: pick the firewall.'));
            $fw = DB::table('it_assets')->where('id', $d['firewall_id'])->first();
            $taken = DB::table('it_vpn_users')->where('company_id', $cid)->where('firewall_asset_id', $fw->id)->where('username', $d['vpn_username'])->first();
            if ($taken && (int) $taken->employee_id !== (int) $emp->id) {
                throw ValidationException::withMessages(['vpn_username' => __(':fw already has a VPN user ":user".', ['fw' => $fw->asset_tag, 'user' => $d['vpn_username']])]);
            }
        }
        $last = Str::upper(Str::slug($emp->lastname ?: Str::afterLast($empName, ' '))) ?: 'USER';
        $day = now()->format('Y-m-d');
        $source = ($network ? 'Edited' : 'Created') . " by the Home office form on $day for $empName.";
        $ispIn = $d['isp'] ?? [];
        $providerId = ! empty($ispIn['provider_id']) ? (int) DB::table('it_providers')->where('company_id', $cid)->where('id', $ispIn['provider_id'])->value('id') : null;
        $providerName = $providerId ? DB::table('it_providers')->where('id', $providerId)->value('name') : null;
        $uid = $request->user('api')->id;
        $vault = $this->can($request, 'itadmin_passwords');

        $summary = DB::transaction(function () use ($cid, $d, $network, $router, $net, $cidr, $inRange, $locId, $emp, $empName, $devices, $leaving, $fw, $vpnMode, $homeFwIds, $last, $day, $source, $ispIn, $providerId, $providerName, $uid, $vault, $request) {
            $done = [];
            $tag = function (string $base) use ($cid) {
                $t = $base;
                for ($i = 2; DB::table('it_assets')->where('company_id', $cid)->where('asset_tag', $t)->exists(); $i++) {
                    $t = "$base-$i";
                }

                return $t;
            };
            $addSource = fn (?string $old, string $line) => trim(trim((string) $old) . "\n" . $line);
            // The employee's phone (Employee tab) and, when they have none, the home address as theirs.
            $empSet = [];
            if ($request->has('emp_phone') && (string) ($d['emp_phone'] ?? '') !== (string) $emp->phone) {
                $empSet['phone'] = $d['emp_phone'] ?: null;
            }
            if (! empty($d['emp_copy_address']) && trim((string) $emp->address) === '' && trim((string) ($d['home_address'] ?? '')) !== '') {
                $empSet['address'] = trim($d['home_address']);
            }
            if ($empSet) {
                DB::table('employees')->where('id', $emp->id)->update($empSet + ['updated_at' => now()]);
                $done[] = "phone / address of $empName";
            }
            // The router: kept (its internet / model follow the form) or created.
            $routerAttrs = ['manufacturer' => $providerName ?: ($router->manufacturer ?? null), 'model' => $d['router_model'] ?? null, 'provider_id' => $providerId ?: ($router->provider_id ?? null), 'employee_id' => $emp->id];
            if ($router) {
                DB::table('it_assets')->where('id', $router->id)->update($routerAttrs + ['updated_at' => now()]);
            } else {
                $rid = DB::table('it_assets')->insertGetId($routerAttrs + ['company_id' => $cid, 'location_id' => $locId, 'type' => 'Router', 'asset_tag' => $tag('RTR-HOME-' . $last),
                    'status' => 'Active', 'notes' => "Home router of $empName" . ($providerName ? " — internet: $providerName" : '') . '.', 'source_note' => $source,
                    'created_at' => now(), 'updated_at' => now()]);
                $router = DB::table('it_assets')->where('id', $rid)->first();
                $done[] = "new router {$router->asset_tag}";
            }
            $netAttrs = ['name' => $d['name'], 'network_address' => $net, 'cidr' => $cidr, 'gateway' => $d['gateway'], 'home_employee_id' => $emp->id,
                'managed_by_asset_id' => $router->id, 'dhcp_server_asset_id' => ($network->dhcp_server_asset_id ?? null) ?: $router->id,
                'notes' => $d['notes'] ?? null, 'home_address' => trim((string) ($d['home_address'] ?? '')) ?: null,
                'home_phone' => trim((string) ($d['home_phone'] ?? '')) ?: null, 'home_billing_address' => trim((string) ($d['home_billing_address'] ?? '')) ?: null,
                'home_isp' => $providerName ?: ($network->home_isp ?? null)];
            // its Wi-Fi (only when the form sends it): a band with an SSID is on; blank password = keep
            if (isset($d['wifi'])) {
                $any = false;
                foreach (['24', '5', '6'] as $b) {
                    $ssid = trim((string) ($d['wifi'][$b]['ssid'] ?? ''));
                    $netAttrs["wifi{$b}_ssid"] = $ssid ?: null;
                    $netAttrs["wifi{$b}_enabled"] = $ssid !== '';
                    $any = $any || $ssid !== '';
                    if (trim((string) ($d['wifi'][$b]['password'] ?? '')) !== '') {
                        $netAttrs["wifi{$b}_password"] = Crypt::encryptString($d['wifi'][$b]['password']);
                    }
                }
                $netAttrs['is_wifi'] = $any || (bool) ($network->is_wifi ?? true);
            }
            if ($network) {
                $netAttrs['source_note'] = str_contains((string) $network->source_note, $source) ? $network->source_note : $addSource($network->source_note, $source);
                DB::table('it_networks')->where('id', $network->id)->update($netAttrs + ['updated_at' => now()]);
                $netId = $network->id;
            } else {
                $netId = DB::table('it_networks')->insertGetId($netAttrs + ['company_id' => $cid, 'location_id' => $locId, 'type' => 'LAN-HOME', 'is_wired' => 1,
                    'is_wifi' => $netAttrs['is_wifi'] ?? 1, 'dhcp_enabled' => 1, 'status' => 'Active', 'source_note' => $source, 'created_at' => now(), 'updated_at' => now()]);
            }
            $done[] = "home network $net/$cidr";
            DB::table('it_assets')->where('id', $router->id)->update(['ip_address' => $d['gateway'], 'ip_network_id' => $netId]);
            // Ticked devices join the home network; an IP outside its range is removed.
            foreach ($devices as $a) {
                $set = ['ip_network_id' => $netId, 'no_ip' => 0];
                if ($a->ip_address && ! $inRange($a->ip_address)) {
                    $set['ip_address'] = null;
                    $set['source_note'] = $addSource($a->source_note, "Home office form on $day: on the home network {$d['name']}; its IP {$a->ip_address} (outside $net/$cidr) was removed.");
                }
                if ($a->type === 'Computer') {
                    $set['work_mode'] = 'Home';
                }
                if ((int) $a->ip_network_id !== (int) $netId || count($set) > 2) {
                    $done[] = $a->asset_tag;
                }
                DB::table('it_assets')->where('id', $a->id)->update($set + ['updated_at' => now()]);
            }
            // Unticked devices leave it (no network, no IP of it).
            foreach ($leaving as $a) {
                DB::table('it_assets')->where('id', $a->id)->update(['ip_network_id' => null, 'ip_address' => null, 'updated_at' => now(),
                    'source_note' => $addSource($a->source_note, "Home office form on $day: taken off the home network {$d['name']}.")]);
                $done[] = "{$a->asset_tag} left it";
            }
            foreach (['new_printer' => ['Printer', 'PRN-HOME-'], 'new_phone' => ['Phone', 'PHN-HOME-']] as $f => [$type, $pre]) {
                if (! empty($d[$f])) {
                    $t = $tag($pre . $last);
                    DB::table('it_assets')->insert(['company_id' => $cid, 'location_id' => $locId, 'type' => $type, 'asset_tag' => $t, 'ip_network_id' => $netId,
                        'employee_id' => $emp->id, 'status' => 'Active', 'notes' => 'Home ' . strtolower($type) . " of $empName.", 'source_note' => $source, 'created_at' => now(), 'updated_at' => now()]);
                    $done[] = "new $t";
                }
            }
            // A firewall at home, behind the router: a separate device on this home network, plugged into the router.
            if (! empty($d['new_firewall']) && ! DB::table('it_assets')->where('ip_network_id', $netId)->where('type', 'Firewall')->exists()) {
                $t = $tag('FW-HOME-' . $last);
                DB::table('it_assets')->insert(['company_id' => $cid, 'location_id' => $locId, 'type' => 'Firewall', 'asset_tag' => $t, 'ip_network_id' => $netId,
                    'model' => $d['firewall_model'] ?? null, 'employee_id' => $emp->id, 'uplink_asset_id' => $router->id, 'status' => 'Active',
                    'notes' => "Firewall at the home of $empName (behind {$router->asset_tag}).", 'source_note' => $source, 'created_at' => now(), 'updated_at' => now()]);
                $done[] = "new firewall $t";
            }
            // The home's internet line (Internet tab).
            if (isset($d['isp']) && ($providerId || DB::table('it_isp_connections')->where('home_network_id', $netId)->exists())) {
                $done = array_merge($done, $this->saveIspLine($request, $cid, $netId, $locId, $d['name'], $ispIn, $providerId, $providerName, $emp->id, $source, $uid, $vault));
            }
            // Client VPN on the home firewall: the person's user (password -> vault), IP by DHCP.
            if ($fw) {
                $u = DB::table('it_vpn_users')->where('company_id', $cid)->where('firewall_asset_id', $fw->id)->where('employee_id', $emp->id)->first();
                $vals = ['username' => $d['vpn_username'], 'status' => 'Active', 'updated_at' => now()];
                if ($u) {
                    DB::table('it_vpn_users')->where('id', $u->id)->update($vals);
                    $vid = $u->id;
                } else {
                    $vid = DB::table('it_vpn_users')->insertGetId($vals + ['company_id' => $cid, 'firewall_asset_id' => $fw->id, 'employee_id' => $emp->id, 'ip_mode' => 'dhcp',
                        'notes' => "Home office: {$d['name']}.", 'created_at' => now()]);
                }
                $request->merge(['password' => $d['vpn_password'] ?? '']);
                app(ItCatalogController::class)->vpnUserPassword($request, $cid, $vid);
                $done[] = "VPN user {$d['vpn_username']} on {$fw->asset_tag}";
            } elseif ($vpnMode === 'no') {
                // VPN access off: the person's VPN users on the home firewall(s) are switched off
                $off = DB::table('it_vpn_users')->where('company_id', $cid)->where('employee_id', $emp->id)->whereIn('firewall_asset_id', $homeFwIds)->where('status', 'Active');
                foreach ((clone $off)->get() as $u) {
                    $done[] = "VPN user {$u->username} turned off";
                    $u->credential_id && DB::table('it_credentials')->where('id', $u->credential_id)->update(['status' => 'Inactive']);
                }
                $off->update(['status' => 'Inactive', 'updated_at' => now()]);
            }

            return ['id' => $netId, 'done' => implode(', ', $done)];
        });

        return response()->json(['success' => true, 'id' => $summary['id'], 'summary' => $summary['done']]);
    }

    /** The home's internet line (+ its portal login in the vault, blank password = keep); returns what changed. */
    private function saveIspLine(Request $request, int $cid, int $netId, int $locId, string $name, array $in, ?int $providerId, ?string $providerName, int $empId, string $source, int $uid, bool $vault): array
    {
        $isp = DB::table('it_isp_connections')->where('company_id', $cid)->where('home_network_id', $netId)->orderBy('id')->first();
        $static = isset($in['dynamic_ip']) && ! $in['dynamic_ip'] && ! empty($in['public_ip']);
        // "75.150.235.97-101" (or one IP): the first IP is the one given to the equipment
        $first = $static ? trim(explode('-', (string) $in['public_ip'])[0]) : null;
        if ($first && ! filter_var($first, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw ValidationException::withMessages(['isp.public_ip' => __('Internet line: :ip is not a valid IP.', ['ip' => $first])]);
        }
        $vals = ['home_network_id' => $netId, 'location_id' => $locId, 'handoff_mode' => null, 'firewall_asset_id' => null, 'provider_id' => $providerId,
            'name' => $isp->name ?? trim(($providerName ? "$providerName — " : '') . $name), 'role' => $isp->role ?? 'Primary',
            'connection_type' => $in['connection_type'] ?? null, 'status' => ($in['status'] ?? null) ?: 'Active',
            'account_number' => $in['account_number'] ?? null, 'account_phone' => $in['account_phone'] ?? null, 'account_email' => $in['account_email'] ?? null,
            'bandwidth_down' => $in['bandwidth_down'] ?? null, 'bandwidth_up' => $in['bandwidth_up'] ?? null,
            'dynamic_ip' => ! $static, 'public_ip' => $first, 'wan_ip' => $first, 'wan_cidr' => $static ? (int) (($in['wan_cidr'] ?? null) ?: 32) : null,
            'wan_gateway' => $static ? ($in['wan_gateway'] ?? null) : null, 'dns1' => $in['dns1'] ?? null, 'dns2' => $in['dns2'] ?? null,
            'portal_url' => $in['portal_url'] ?? null, 'monthly_cost' => ($in['monthly_cost'] ?? '') !== '' ? $in['monthly_cost'] : null,
            'contract_end' => $in['contract_end'] ?? null, 'notes' => $in['notes'] ?? null, 'updated_at' => now()];
        $done = [];
        if ($isp) {
            DB::table('it_isp_connections')->where('id', $isp->id)->update($vals);
            $ispId = $isp->id;
            $done[] = 'internet line ' . ($providerName ?: $isp->name);
        } else {
            $ispId = DB::table('it_isp_connections')->insertGetId($vals + ['company_id' => $cid, 'source_note' => $source, 'created_at' => now()]);
            $done[] = 'new internet line ' . ($providerName ?: $vals['name']);
        }
        // the portal login -> Passwords vault (category Portal), linked to the line
        $user = $in['login_user'] ?? '';
        $pw = $in['login_password'] ?? '';
        $secret = $in['login_secret'] ?? '';
        if ($vault && ($user !== '' || $pw !== '' || $secret !== '')) {
            $login = DB::table('it_credentials')->where('company_id', $cid)->where('isp_id', $ispId)->where('category', 'Portal')->orderBy('id')->first();
            $set = ['username' => $user ?: ($login->username ?? null), 'url' => $in['portal_url'] ?? null, 'updated_by' => $uid, 'updated_at' => now()];
            if ($pw !== '') {
                $set['password'] = Crypt::encryptString($pw);
            }
            if ($secret !== '') {
                $set['secret'] = Crypt::encryptString($secret);
            }
            if ($login) {
                if ($pw !== '' && $login->password) {
                    DB::table('it_credential_history')->insert(['credential_id' => $login->id, 'field' => 'password', 'value' => $login->password, 'changed_by' => $uid, 'created_at' => now()]);
                }
                DB::table('it_credentials')->where('id', $login->id)->update($set);
                $lid = $login->id;
                $action = 'Changed from the Home office form';
            } else {
                $lid = DB::table('it_credentials')->insertGetId($set + ['company_id' => $cid, 'name' => mb_substr(($providerName ?: 'ISP') . " portal — $name", 0, 191), 'category' => 'Portal',
                    'status' => 'Active', 'isp_id' => $ispId, 'provider_id' => $providerId, 'location_id' => $locId, 'employee_id' => $empId, 'created_by' => $uid, 'created_at' => now()]);
                $action = 'Created from the Home office form';
            }
            DB::table('it_credential_logs')->insert(['company_id' => $cid, 'credential_id' => $lid, 'credential_name' => DB::table('it_credentials')->where('id', $lid)->value('name'),
                'user_id' => $uid, 'action' => $action, 'ip' => $request->ip(), 'created_at' => now()]);
            $done[] = 'portal login (vault)';
        }

        return $done;
    }

    /** Delete a home office: its network goes; its devices stay, without that network (HTD-IT keeps the people's devices). */
    public function destroy(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $n = DB::table('it_networks')->where('company_id', $cid)->where('id', $id)->where('type', 'LAN-HOME')->first();
        abort_unless($n, 404);
        DB::transaction(function () use ($n) {
            DB::table('it_assets')->where('ip_network_id', $n->id)->update(['ip_network_id' => null, 'ip_address' => null]);
            DB::table('it_isp_connections')->where('home_network_id', $n->id)->update(['home_network_id' => null]);
            DB::table('it_photos')->where('network_id', $n->id)->update(['network_id' => null]);
            DB::table('it_networks')->where('id', $n->id)->delete();
        });

        return response()->json(['success' => true]);
    }
}
