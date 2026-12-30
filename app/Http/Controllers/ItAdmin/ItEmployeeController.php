<?php

namespace App\Http\Controllers\ItAdmin;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin -> the employee at a glance, as HTD-IT's employees/summary (2026-12-13): banner + navigator with Contact ·
 * Home address · Devices · Licenses · Home office · Passwords · Attendance. Contact / address / home office are edited
 * right here. Passwords never carry a secret (the vault's logged reveal shows it) and need itadmin_passwords.
 */
class ItEmployeeController extends ItAdminController
{
    private function employee(int $cid, int $id): object
    {
        $e = DB::table('employees as e')->leftJoin('designations as g', 'g.id', '=', 'e.designation_id')->leftJoin('departments as d', 'd.id', '=', 'e.department_id')
            ->where('e.company_id', $cid)->where('e.id', $id)->whereNull('e.deleted_at')
            ->first(['e.id', 'e.firstname', 'e.lastname', 'e.email', 'e.phone', 'e.address', 'e.city', 'e.province', 'e.zipcode', 'e.country', 'e.avatar',
                'e.joining_date', 'e.leaving_date', 'e.position_title', 'g.designation', 'd.department']);
        abort_unless($e, 404);

        return $e;
    }

    /**
     * HTD-IT's Employees list (employees/index, 2026-12-14): Photo · Name · Email · Designation · Gender · Ext · Group · Main office
     * number · At work · Status. Ext = their own, else their desk phone's; the office = the location of their devices.
     */
    public function index(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $q = DB::table('employees as e')->leftJoin('designations as d', 'd.id', '=', 'e.designation_id')
            ->leftJoin('it_employee_info as i', 'i.employee_id', '=', 'e.id')->where('e.company_id', $cid)->whereNull('e.deleted_at');
        $loc = "(SELECT x.location_id FROM it_assets x WHERE x.employee_id = e.id AND x.location_id IS NOT NULL ORDER BY (x.type = 'Phone') DESC, x.id LIMIT 1)";
        $phoneExt = "(SELECT JSON_UNQUOTE(JSON_EXTRACT(x.details, '$.extension')) FROM it_assets x WHERE x.employee_id = e.id AND x.type = 'Phone' AND x.details IS NOT NULL LIMIT 1)";
        $months = 'TIMESTAMPDIFF(MONTH, e.joining_date, COALESCE(e.leaving_date, CURDATE()))';
        $cols = [
            'name' => ['sql' => "TRIM(CONCAT(COALESCE(e.firstname,''),' ',COALESCE(e.lastname,'')))"], 'email' => ['sql' => 'e.email'],
            'designation' => ['sql' => 'd.designation'], 'gender' => ['sql' => 'e.gender'],
            'ext' => ['sql' => "COALESCE(NULLIF(i.ext, ''), $phoneExt)"], 'ring_groups' => ['sql' => 'i.ring_groups'],
            'main_phone' => ['sql' => "(SELECT l.main_phone FROM it_locations l WHERE l.id = $loc)", 'type' => 'phone'],
            'location' => ['sql' => "(SELECT l.name FROM it_locations l WHERE l.id = $loc)"],
            'at_work' => ['sql' => "IF(e.joining_date IS NULL, NULL, TRIM(CONCAT(IF(FLOOR($months / 12) = 0, '', CONCAT(FLOOR($months / 12), ' y ')), IF(MOD($months, 12) = 0, '', CONCAT(MOD($months, 12), ' m')))))"],
            'mobile' => ['sql' => 'e.phone', 'type' => 'phone'], 'did_phone' => ['sql' => 'i.did_phone', 'type' => 'phone'],
            'home_phone' => ['sql' => 'i.home_phone', 'type' => 'phone'], 'ad_username' => ['sql' => 'i.ad_username'],
            'joining_date' => ['sql' => 'e.joining_date', 'type' => 'date'], 'id' => ['sql' => 'e.id', 'type' => 'num'],
        ];
        $select = ['e.id', 'e.avatar', DB::raw("IF(e.leaving_date IS NOT NULL AND e.leaving_date <= CURDATE(), 'Inactive', 'Active') as status")];
        foreach ($cols as $k => $c) {
            if ($k !== 'id') {
                $select[] = DB::raw("{$c['sql']} as `$k`");
            }
        }

        return \App\Support\ItAdmin\ItTable::respond($request, $q, $cols, ['select' => $select, 'countKey' => 'e.id',
            'status' => '(e.leaving_date IS NULL OR e.leaving_date > CURDATE())', 'defaultSort' => ['name', 'asc']]);
    }

    /** Inline editing of the list (HTD-IT): Ext and Group (it_employee_info). */
    public function inline(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $this->employee($cid, $id);
        $rules = ['ext' => 'nullable|string|max:20', 'ring_groups' => 'nullable|string|max:2000'];
        $field = (string) $request->input('field');
        abort_unless(isset($rules[$field]), 422, __('This field cannot be edited here.'));
        $value = trim((string) $request->input('value')) ?: null;
        validator([$field => $value], [$field => $rules[$field]])->validate();
        DB::table('it_employee_info')->updateOrInsert(['employee_id' => $id], ['company_id' => $cid, $field => $value, 'updated_at' => now()]);

        return response()->json(['success' => true, 'value' => $value]);
    }

    private const FREE_MAIL = ['gmail.com', 'hotmail.com', 'outlook.com', 'yahoo.com', 'icloud.com', 'live.com'];

    /** The company's own mail domain (its e-mail's), or null when it uses a free mailbox. */
    private function mailDomain(int $cid): ?string
    {
        $dom = strtolower((string) \Illuminate\Support\Str::after((string) DB::table('companies')->where('id', $cid)->value('email'), '@'));

        return $dom !== '' && ! in_array($dom, self::FREE_MAIL, true) ? $dom : null;
    }

    /** The location's default password for company mailboxes: its vault entry "Branch email default" (HTD-IT). */
    private function branchDefault(int $cid, $locationId): ?object
    {
        return $locationId ? DB::table('it_credentials')->where('company_id', $cid)->where('category', 'Branch email default')->where('status', 'Active')
            ->where('location_id', $locationId)->whereNotNull('password')->first(['id', 'password']) : null;
    }

    /** GET itadmin/employees-quick?location_id= : what the quick "New employee" form needs (HTD-IT v359, from the Home office form). */
    public function quickOptions(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $this->allow($request, 'add_employee');
        $cid = $this->company($request);
        $vault = $this->can($request, 'itadmin_passwords');

        return response()->json([
            'designations' => DB::table('designations as g')->join('departments as d', 'd.id', '=', 'g.department_id')->where('g.company_id', $cid)->where('d.company_id', $cid)
                ->whereNull('g.deleted_at')->whereNull('d.deleted_at')->orderBy('g.designation')->get(['g.id', 'g.designation', 'd.department']),
            'domain' => $this->mailDomain($cid), 'passwords' => $vault, 'has_branch_default' => $vault && $this->branchDefault($cid, $request->integer('location_id')) !== null,
        ]);
    }

    /**
     * POST itadmin/employees-quick: a new employee with only the basics (name, gender, designation). The login is provisioned by the
     * Employee model as for any employee. The personal e-mail and the company mailbox go to the Passwords vault, linked to the person.
     */
    public function quickStore(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $this->allow($request, 'add_employee');
        $cid = $this->company($request);
        $d = $request->validate(['firstname' => 'required|string|max:60', 'lastname' => 'required|string|max:60', 'gender' => 'required|in:male,female', 'designation_id' => 'required|integer',
            'location_id' => 'nullable|integer', 'personal_email' => 'nullable|email|max:191', 'personal_password' => 'nullable|string|max:1000',
            'company_login' => 'nullable|string|max:191', 'company_password' => 'nullable|string|max:1000']);
        $fail = fn (string $f, string $m) => throw \Illuminate\Validation\ValidationException::withMessages([$f => $m]);
        $des = DB::table('designations as g')->join('departments as d', 'd.id', '=', 'g.department_id')->where('g.company_id', $cid)->where('d.company_id', $cid)
            ->whereNull('g.deleted_at')->whereNull('d.deleted_at')->where('g.id', $d['designation_id'])->first(['g.id', 'g.department_id']);
        $des || $fail('designation_id', __('Pick the designation.'));
        [$first, $last] = [trim($d['firstname']), trim($d['lastname'])];
        $dup = DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')->whereRaw("LOWER(TRIM(CONCAT(firstname, ' ', COALESCE(lastname, '')))) = ?", [mb_strtolower("$first $last")])->value('id');
        $dup && $fail('firstname', __(':name is already an employee of this company.', ['name' => "$first $last"]));
        $shift = DB::table('office_shifts')->where('company_id', $cid)->whereNull('deleted_at')->orderBy('id')->value('id');
        $shift || $fail('firstname', __('The company has no office shift yet: create one in Human Resources first.'));

        $logins = [];
        if ($this->can($request, 'itadmin_passwords')) {
            $enc = fn (?string $v) => trim((string) $v) !== '' ? Crypt::encryptString($v) : null;
            if (! empty($d['personal_email'])) {
                $logins[] = ['name' => 'Personal email', 'username' => $d['personal_email'], 'password' => $enc($d['personal_password'] ?? null)];
            }
            if ($login = trim((string) ($d['company_login'] ?? ''))) {
                if (! str_contains($login, '@')) {
                    $dom = $this->mailDomain($cid) ?: $fail('company_login', __('Type the whole e-mail address.'));
                    $login .= '@' . $dom;
                }
                filter_var($login, FILTER_VALIDATE_EMAIL) || $fail('company_login', __('This e-mail address is not valid.'));
                $logins[] = ['name' => 'Company email', 'username' => $login, 'password' => $enc($d['company_password'] ?? null) ?: ($this->branchDefault($cid, $d['location_id'] ?? null)->password ?? null)];
            }
        }
        $uid = $request->user('api')->id;
        $id = DB::transaction(function () use ($cid, $first, $last, $d, $des, $shift, $logins, $uid, $request) {
            $e = \App\Models\Employee::create(['firstname' => $first, 'lastname' => $last, 'username' => "$first $last", 'gender' => $d['gender'], 'company_id' => $cid,
                'department_id' => $des->department_id, 'designation_id' => $des->id, 'office_shift_id' => $shift, 'joining_date' => now()->toDateString()]);
            \App\Models\EmployeePosition::create(['employee_id' => $e->id, 'department_id' => $des->department_id, 'designation_id' => $des->id, 'is_primary' => true]);
            foreach ($logins as $l) {
                $lid = DB::table('it_credentials')->insertGetId($l + ['company_id' => $cid, 'category' => 'E-mail', 'employee_id' => $e->id, 'status' => 'Active',
                    'created_by' => $uid, 'updated_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('it_credential_logs')->insert(['company_id' => $cid, 'credential_id' => $lid, 'credential_name' => $l['name'], 'user_id' => $uid,
                    'action' => 'Created from the quick New employee form', 'ip' => $request->ip(), 'created_at' => now()]);
            }

            return $e->id;
        });

        return response()->json(['id' => $id, 'name' => "$first $last"]);
    }

    /** GET itadmin/phone-directory?category=&branch= (2026-12-29, HTD-IT's Phone Directory). */
    public function phoneDirectory(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $rows = (new \App\Support\ItAdmin\PhoneDirectory($this->company($request)))->rows();
        if ($c = $request->input('category')) {
            $rows = $rows->where('kind', $c);
        }
        if ($b = $request->input('branch')) {
            $rows = $rows->filter(fn ($r) => in_array($b, explode(', ', $r['branch']), true));
        }

        return \App\Support\ItAdmin\ItTable::respondRows($request, $rows, ['name', 'category', 'detail', 'branch', ...\App\Support\ItAdmin\PhoneDirectory::COLUMNS]);
    }

    public function show(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $e = $this->employee($cid, $id);
        $info = DB::table('it_employee_info')->where('employee_id', $id)->first();
        $live = fn ($q, $col, $off) => $q->where(fn ($w) => $w->whereNull($col)->orWhereNotIn($col, (array) $off));

        $assets = $live(DB::table('it_assets as a')->leftJoin('it_locations as l', 'l.id', '=', 'a.location_id')->where('a.company_id', $cid)->where('a.employee_id', $id), 'a.status', ['Retired'])
            ->orderBy('a.type')->orderBy('a.asset_tag')->get(['a.id', 'a.asset_tag', 'a.type', 'a.manufacturer', 'a.model', 'a.ip_address', 'a.location_id', 'a.details', 'a.work_mode', 'l.name as location']);
        // the location: where most of the person's devices are
        $locId = $assets->whereNotNull('location_id')->countBy('location_id')->sortDesc()->keys()->first();
        $loc = $locId ? DB::table('it_locations')->where('id', $locId)->first(['id', 'name', 'code', 'main_phone']) : null;
        // ext: the person's own, else the extension of their desk phone
        $ext = $info->ext ?? null;
        if (! $ext) {
            foreach ($assets->where('type', 'Phone') as $p) {
                $ext = json_decode((string) $p->details, true)['extension'] ?? null;
                if ($ext) {
                    break;
                }
            }
        }

        $licenses = DB::table('it_license_people as lp')->join('it_licenses as l', 'l.id', '=', 'lp.license_id')->leftJoin('it_applications as a', 'a.id', '=', 'l.application_id')
            ->where('l.company_id', $cid)->where('lp.employee_id', $id)->orderBy('l.license_code')
            ->get(['l.id', 'l.license_code', 'l.product', 'l.type', 'l.serial_number', 'l.account', 'lp.assigned_on', 'l.expiration_date', 'l.status', 'a.name as application'])->unique('id')->values();

        // Home office(s): LAN-HOME networks of this person, or that their devices are on / their router manages
        $mine = $assets->pluck('id')->all() ?: [0];
        $netIds = DB::table('it_assets')->whereIn('id', $mine)->get(['ip_network_id', 'wifi_network_id'])->flatMap(fn ($a) => [$a->ip_network_id, $a->wifi_network_id])->filter()->unique()->all() ?: [0];
        $homes = $live(DB::table('it_networks as n')->leftJoin('it_assets as r', 'r.id', '=', 'n.managed_by_asset_id')->where('n.company_id', $cid)->where('n.type', 'LAN-HOME')
            ->where(fn ($q) => $q->where('n.home_employee_id', $id)->orWhereIn('n.id', $netIds)->orWhereIn('n.managed_by_asset_id', $mine)), 'n.status', ['Inactive'])
            ->get(['n.id', 'n.name', 'n.network_address', 'n.cidr', 'n.gateway', 'n.home_address', 'n.home_phone', 'n.home_billing_address', 'n.managed_by_asset_id',
                'r.asset_tag as router_tag', 'r.model as router_model', 'r.manufacturer as router_make'])
            ->map(function ($n) use ($cid) {
                $n->isps = DB::table('it_isp_connections as i')->leftJoin('it_providers as p', 'p.id', '=', 'i.provider_id')->where('i.company_id', $cid)->where('i.home_network_id', $n->id)
                    ->get(['i.id', 'i.name', 'p.name as provider', 'i.bandwidth_down']);
                $n->devices = DB::table('it_assets')->where('company_id', $cid)->where(fn ($q) => $q->where('ip_network_id', $n->id)->orWhere('wifi_network_id', $n->id))
                    ->where('id', '<>', $n->managed_by_asset_id ?? 0)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '<>', 'Retired'))
                    ->orderBy('asset_tag')->get(['id', 'asset_tag', 'type']);

                return $n;
            });
        $homeComputers = $assets->where('type', 'Computer')->where('work_mode', 'Home')->count();
        $vpn = DB::table('it_vpn_users as v')->leftJoin('it_assets as f', 'f.id', '=', 'v.firewall_asset_id')->where('v.company_id', $cid)->where('v.employee_id', $id)
            ->get(['v.id', 'v.username', 'v.ip_mode', 'v.ip_address', 'v.status', 'f.asset_tag as firewall']);

        $passwords = null;
        if ($this->can($request, 'itadmin_passwords')) {
            $passwords = DB::table('it_credentials as c')->leftJoin('it_assets as a', 'a.id', '=', 'c.asset_id')->leftJoin('it_applications as p', 'p.id', '=', 'c.application_id')
                ->where('c.company_id', $cid)->where('c.employee_id', $id)->orderByRaw("c.status = 'Inactive'")->orderBy('c.name')
                ->get(['c.id', 'c.name', 'c.category', 'c.username', 'c.url', 'c.status', 'c.created_at', 'a.asset_tag as asset', 'p.name as application']);
        }

        return response()->json([
            'employee' => $e, 'info' => [
                'ext' => $ext, 'own_ext' => $info->ext ?? null, 'ring_groups' => $info->ring_groups ?? null, 'did_phone' => $info->did_phone ?? null, 'home_phone' => $info->home_phone ?? null,
                'emergency_phone' => $info->emergency_phone ?? null, 'ad_username' => $info->ad_username ?? null,
            ],
            'location' => $loc, 'devices' => $assets->map(fn ($a) => collect($a)->except('details')->all())->values(),
            'licenses' => $licenses, 'homes' => $homes, 'home_computers' => $homeComputers, 'vpn' => $vpn, 'passwords' => $passwords,
            'attendance' => $this->attendance($cid, $id, (int) $request->query('year', now()->year)),
            'can' => ['manage' => $this->can($request, 'itadmin_manage'), 'passwords' => $passwords !== null, 'hr' => $this->can($request, 'edit_employee')],
        ]);
    }

    /** The year's attendance: present days, approved days off by type (one line per leave), pending requests, scheduled after the year. */
    private function attendance(int $cid, int $id, int $year): array
    {
        $types = DB::table('leave_types')->pluck('title', 'id');
        $present = DB::table('attendances')->where('company_id', $cid)->where('employee_id', $id)->whereYear('date', $year)->where('status', 'present')->whereNull('deleted_at')->count();
        $leaves = DB::table('leaves')->where('company_id', $cid)->where('employee_id', $id)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereYear('start_date', $year)->orWhereYear('end_date', $year)->orWhere(fn ($w) => $year >= now()->year ? $w->where('start_date', '>', "$year-12-31") : $w->whereRaw('1 = 0')))
            ->orderByDesc('start_date')->get(['id', 'start_date', 'end_date', 'days', 'reason', 'status', 'leave_type_id', 'half_day']);
        $row = fn ($l) => ['from' => $l->start_date, 'to' => $l->end_date ?: $l->start_date, 'days' => (float) ($l->days ?: ($l->half_day ? 0.5 : Carbon::parse($l->start_date)->diffInDays(Carbon::parse($l->end_date ?: $l->start_date)) + 1)),
            'type' => $types[$l->leave_type_id] ?? 'Absent', 'reason' => $l->reason, 'scheduled' => Carbon::parse($l->start_date)->isFuture()];
        $approved = $leaves->where('status', 'approved')->map($row)->values();
        $byType = $approved->where('scheduled', false)->groupBy('type')->map(fn ($g) => $g->sum('days'))->sortDesc();

        return [
            'year' => $year, 'present' => $present, 'off_total' => $approved->where('scheduled', false)->sum('days'), 'by_type' => $byType,
            'leaves' => $approved, 'pending' => $leaves->where('status', 'pending')->map($row)->values(),
        ];
    }

    /** Edit here: contact (IT data + e-mail / mobile with edit_employee), home address, or a home office's address / phone / billing. */
    public function save(Request $request, int $id, string $section)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $this->employee($cid, $id);
        if ($section === 'contact') {
            $d = $request->validate(['ext' => 'nullable|string|max:20', 'ring_groups' => 'nullable|string|max:2000', 'did_phone' => 'nullable|string|max:150', 'home_phone' => 'nullable|string|max:150',
                'emergency_phone' => 'nullable|string|max:150', 'ad_username' => 'nullable|string|max:100', 'email' => 'nullable|email|max:191', 'phone' => 'nullable|string|max:150']);
            DB::table('it_employee_info')->updateOrInsert(['employee_id' => $id],
                ['company_id' => $cid, 'ext' => $d['ext'] ?? null, 'ring_groups' => $d['ring_groups'] ?? null, 'did_phone' => $d['did_phone'] ?? null, 'home_phone' => $d['home_phone'] ?? null,
                    'emergency_phone' => $d['emergency_phone'] ?? null, 'ad_username' => $d['ad_username'] ?? null, 'updated_at' => now()]);
            if ($this->can($request, 'edit_employee')) {
                DB::table('employees')->where('id', $id)->update(['email' => $d['email'] ?? null, 'phone' => $d['phone'] ?? null, 'updated_at' => now()]);
            }
        } elseif ($section === 'address') {
            abort_unless($this->can($request, 'edit_employee'), 403, __('You do not have permission for this.'));
            $d = $request->validate(['address' => 'nullable|string|max:300', 'city' => 'nullable|string|max:100', 'province' => 'nullable|string|max:100', 'zipcode' => 'nullable|string|max:20']);
            DB::table('employees')->where('id', $id)->update($d + ['updated_at' => now()]);
        } else {
            abort_unless(preg_match('/^home(\d+)$/', $section, $m), 404);
            $d = $request->validate(['home_address' => 'nullable|string|max:1000', 'home_phone' => 'nullable|string|max:150', 'home_billing_address' => 'nullable|string|max:1000']);
            abort_unless(DB::table('it_networks')->where('company_id', $cid)->where('id', (int) $m[1])->where('type', 'LAN-HOME')->update($d + ['updated_at' => now()]) !== false, 404);
        }

        return response()->json(['success' => true]);
    }
}
