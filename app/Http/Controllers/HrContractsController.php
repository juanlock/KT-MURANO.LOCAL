<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToCompany;
use App\Services\Helpdesk\HelpdeskAccess;
use App\Support\CompanyFiles;
use App\Support\EmployeeTabs;
use App\Support\HrContracts;
use App\Support\ModuleFlags;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * RRHH contracts (2026-12-02, Turismo): the "Personal" board, contract models, create / print / upload contracts, and the
 * employee tabs "Información general" and "Contratos".
 *
 *  GET    hr/board                                   cards, alerts, contracts about to end (hr_board)
 *  GET    hr/contract-templates                      the models to print
 *  GET    hr/contracts-list                          HRM -> Contratos de empleados (every contract, its state today)
 *  GET    hr/contract-templates/manage | POST hr/contract-templates | PUT/DELETE hr/contract-templates/{key}
 *  POST   hr/contract-templates/preview {body}       HRM -> Plantillas de contratos
 *  POST   hr/contracts/create {employee_ids, template_key, months}   next contract of each one + printable HTML
 *  POST   hr/contracts/print  {contract_ids, template_key?}           printable HTML
 *  GET    hr/salary-scales | POST hr/salary-scales | PUT hr/salary-scales/{id}
 *  GET    employees/{id}/hr                          general data + contracts + scales
 *  PUT    employees/{id}/hr                          general data (DNI, position, sede, joining date, pay parts, scale)
 *  POST   employees/{id}/contracts                   a contract typed by hand
 *  DELETE hr/contracts/{id}
 *  POST   hr/contracts/{id}/file {file}              the signed contract (private file)
 *  GET    hr/contracts/{id}/file
 */
class HrContractsController extends Controller
{
    use ScopesToCompany;

    private function company(Request $request, ?string $perm = null): int
    {
        if ($perm) {
            abort_unless(HelpdeskAccess::can($request->user('api'), $perm), 403, __('You do not have permission for this.'));
        }
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, __('Pick a company in the header first.'));
        ModuleFlags::abortUnlessEnabled($cid, 'hrm');

        return $cid;
    }

    /**
     * The company of the employees / contracts a request is about (2026-12-02): a SuperAdmin on AdminSystem (999) works on
     * an employee of any company, so the company comes from the records, never from the header pick. Others: their own.
     */
    private function companyOf(Request $request): int
    {
        $u = $request->user('api');
        $empId = (int) ($request->input('employee_ids.0') ?: $request->input('employee_id'));
        if (! $empId && ($cId = (int) $request->input('contract_ids.0'))) {
            $empId = (int) DB::table('employee_contracts')->where('id', $cId)->value('employee_id');
        }
        if ($empId) {
            $cid = (int) DB::table('employees')->where('id', $empId)->value('company_id');
            abort_unless($cid, 404);
            if (strcasecmp((string) $u->type, 'SuperAdmin') !== 0) {
                abort_unless($cid === (int) $u->company_id, 403);
            }
            ModuleFlags::abortUnlessEnabled($cid, 'hrm');

            return $cid;
        }

        return $this->company($request);
    }

    private function canContracts(Request $request): bool
    {
        $u = $request->user('api');

        return HelpdeskAccess::can($u, 'hr_contracts') || EmployeeTabs::can($u, 'contracts', 'edit');
    }

    public function board(Request $request)
    {
        return HrContracts::board($this->company($request, 'hr_board'));
    }

    public function templates(Request $request)
    {
        $cid = $this->companyOf($request);

        return HrContracts::templates($cid)->map(fn ($t) => ['key' => $t->key, 'name' => $t->name, 'modality' => $t->modality])->values();
    }

    public function create(Request $request)
    {
        $cid = $this->companyOf($request);
        abort_unless($this->canContracts($request), 403, __('You do not have permission for this.'));
        $d = $request->validate(['employee_ids' => 'required|array|min:1', 'employee_ids.*' => 'integer', 'template_key' => 'required|string|max:40', 'months' => 'required|integer|min:1|max:36']);
        $ids = HrContracts::createNext($cid, $d['employee_ids'], $d['template_key'], (int) $d['months'], (int) $request->user('api')->id);

        return ['ids' => $ids, 'html' => HrContracts::render($cid, $ids, $d['template_key'])];
    }

    /** The contracts "Crear contrato" would make, rendered but NOT saved (2026-12-02: "ver el documento antes de imprimir"). */
    public function preview(Request $request)
    {
        $cid = $this->companyOf($request);
        abort_unless($this->canContracts($request), 403, __('You do not have permission for this.'));
        $d = $request->validate(['employee_ids' => 'required|array|min:1', 'employee_ids.*' => 'integer', 'template_key' => 'required|string|max:40', 'months' => 'required|integer|min:1|max:36']);
        DB::beginTransaction();
        try {
            $ids = HrContracts::createNext($cid, $d['employee_ids'], $d['template_key'], (int) $d['months'], (int) $request->user('api')->id);
            $html = HrContracts::render($cid, $ids, $d['template_key']);
        } finally {
            DB::rollBack();   // nothing is kept
        }

        return ['html' => $html];
    }

    public function print(Request $request)
    {
        $cid = $this->companyOf($request);
        abort_unless($this->canContracts($request) || EmployeeTabs::can($request->user('api'), 'contracts', 'view'), 403);
        $d = $request->validate(['contract_ids' => 'required|array|min:1', 'contract_ids.*' => 'integer', 'template_key' => 'nullable|string|max:40']);

        return ['html' => HrContracts::render($cid, $d['contract_ids'], $d['template_key'] ?? null)];
    }

    /**
     * GET hr/contracts-list (2026-12-07, HRM -> Contratos de empleados; replaces the old empty "contracts" screen): every
     * contract of employee_contracts, one row each, with its state today. Filters: status (active | expiring | expired |
     * renewed | future), modality, from / to (contracts in force at some point of the range), search (name, DNI, position,
     * sede). AdminSystem: every company. { contracts, totalRows, counts }.
     */
    public function list(Request $request)
    {
        $u = $request->user('api');
        abort_unless($this->canContracts($request) || EmployeeTabs::can($u, 'contracts', 'view') || HelpdeskAccess::can($u, 'hr_board'), 403, __('You do not have permission for this.'));
        $cid = $this->listCompanyId($request);
        abort_if($cid === null && strcasecmp((string) $u->type, 'SuperAdmin') !== 0, 403);
        if ($cid) {
            ModuleFlags::abortUnlessEnabled($cid, 'hrm');
        }
        $today = now()->toDateString();
        $soon = now()->addDays(HrContracts::SOON_DAYS)->toDateString();
        $renewed = 'exists (select 1 from employee_contracts n where n.employee_id = c.employee_id and n.deleted_at is null and n.start_date > c.start_date)';
        $status = "case when c.start_date > '$today' then 'future'
            when c.end_date is not null and c.end_date < '$today' then (case when $renewed then 'renewed' else 'expired' end)
            when c.end_date is not null and c.end_date <= '$soon' then 'expiring' else 'active' end";
        $q = DB::table('employee_contracts as c')->join('employees as e', 'e.id', '=', 'c.employee_id')->leftJoin('companies as co', 'co.id', '=', 'c.company_id')
            ->whereNull('c.deleted_at')->whereNull('e.deleted_at')->when($cid, fn ($q) => $q->where('c.company_id', $cid));
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where(DB::raw("concat(e.lastname, ' ', e.firstname)"), 'like', "%$s%")->orWhere(DB::raw("concat(e.firstname, ' ', e.lastname)"), 'like', "%$s%")
                ->orWhere('e.dni', 'like', "%$s%")->orWhere('c.position_title', 'like', "%$s%")->orWhere('c.sede', 'like', "%$s%"));
        }
        if ($m = $request->input('modality')) {
            $q->where('c.modality', $m);
        }
        if ($from = $request->input('from')) {
            $q->where(fn ($w) => $w->whereNull('c.end_date')->orWhere('c.end_date', '>=', $from));
        }
        if ($to = $request->input('to')) {
            $q->where('c.start_date', '<=', $to);
        }
        $counts = (clone $q)->selectRaw("$status as st, count(*) n")->groupBy('st')->pluck('n', 'st');
        if ($st = $request->input('status')) {
            $q->whereRaw("($status) = ?", [$st]);
        }
        $total = (clone $q)->count();
        $sort = ['name' => 'e.lastname', 'dni' => 'e.dni', 'position_title' => 'c.position_title', 'sede' => 'c.sede', 'modality' => 'c.modality', 'start_date' => 'c.start_date',
            'end_date' => 'c.end_date', 'salary_contract' => 'c.salary_contract', 'real_salary' => 'c.real_salary', 'company_name' => 'co.name'][$request->input('SortField')] ?? 'c.end_date';
        $dir = strtolower((string) $request->input('SortType')) === 'asc' ? 'asc' : 'desc';
        $limit = (int) $request->input('limit', 25);
        $rows = $q->orderBy($sort, $dir)->orderBy('e.lastname')
            ->when($limit > 0, fn ($w) => $w->offset(max(0, ((int) $request->input('page', 1) - 1) * $limit))->limit($limit))
            ->get(['c.id', 'c.company_id', 'co.name as company_name', 'c.employee_id', DB::raw("concat(e.lastname, ' ', e.firstname) as name"), 'e.dni', 'c.modality', 'c.accounting_type',
                'c.start_date', 'c.end_date', 'c.period_label', 'c.position_title', 'c.sede', 'c.salary_contract', 'c.real_salary', 'c.template_key', 'c.source',
                DB::raw('c.signed_file is not null as signed'), DB::raw("$status as status"), DB::raw("datediff(c.end_date, '$today') as days_left")]);

        return ['contracts' => $rows, 'totalRows' => $total, 'counts' => $counts, 'modalities' => HrContracts::MODALITIES];
    }

    /**
     * Contract templates (2026-12-07, HRM -> Plantillas de contratos): GET the company's templates with their text and the
     * placeholders; PUT hr/contract-templates/{key} saves the company's own copy (editing a general model never changes it
     * for the other companies); POST a new one; DELETE removes the company's copy (a general model comes back as it was).
     */
    public function manageTemplates(Request $request)
    {
        $cid = $this->templatesCompany($request);
        $own = $cid ? DB::table('hr_contract_templates')->where('company_id', $cid)->whereNull('deleted_at')->pluck('key')->all() : [];
        $global = DB::table('hr_contract_templates')->whereNull('company_id')->whereNull('deleted_at')->pluck('key')->all();
        $used = DB::table('employee_contracts')->when($cid, fn ($q) => $q->where('company_id', $cid))->whereNull('deleted_at')->whereNotNull('template_key')
            ->selectRaw('template_key, count(*) n')->groupBy('template_key')->pluck('n', 'template_key');

        $list = $this->templateRows($cid)->map(fn ($t) => ['id' => $t->id, 'key' => $t->key, 'name' => $t->name, 'modality' => $t->modality, 'body' => $t->body,
            'own' => in_array($t->key, $own, true), 'general' => in_array($t->key, $global, true), 'used' => (int) ($used[$t->key] ?? 0), 'updated_at' => $t->updated_at])->sortBy('name')->values();

        // scope: 'general' = AdminSystem edits the models every company starts with; 'company' = that company's own copies.
        return ['templates' => $list, 'totalRows' => $list->count(), 'scope' => $cid ? 'company' : 'general',
            'placeholders' => HrContracts::PLACEHOLDERS, 'modalities' => HrContracts::MODALITIES];
    }

    public function saveTemplate(Request $request, ?string $key = null)
    {
        $cid = $this->templatesCompany($request);
        $d = $request->validate(['name' => 'required|string|max:120', 'modality' => 'required|in:'.implode(',', array_keys(HrContracts::MODALITIES)), 'body' => 'required|string|max:60000']);
        $d['body'] = HrContracts::cleanBody($d['body']);
        if (! $key) {
            $key = mb_substr(trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(\Illuminate\Support\Str::ascii($d['name']))), '_'), 0, 34) ?: 'plantilla';
            $base = $key;
            for ($i = 2; $this->templateRows($cid)->contains('key', $key); $i++) {
                $key = $base.'_'.$i;
            }
        }
        abort_unless(preg_match('/^[a-z0-9_]{1,40}$/', $key), 422);
        $row = DB::table('hr_contract_templates')->where('company_id', $cid)->where('key', $key)->first();   // where(null) = whereNull
        if ($row) {
            DB::table('hr_contract_templates')->where('id', $row->id)->update($d + ['deleted_at' => null, 'updated_at' => now()]);
        } else {
            DB::table('hr_contract_templates')->insert($d + ['company_id' => $cid, 'key' => $key, 'created_at' => now(), 'updated_at' => now()]);
        }

        return ['ok' => true, 'key' => $key];
    }

    public function deleteTemplate(Request $request, string $key)
    {
        $cid = $this->templatesCompany($request);
        $n = DB::table('hr_contract_templates')->where('company_id', $cid)->where('key', $key)->whereNull('deleted_at')->update(['deleted_at' => now(), 'updated_at' => now()]);
        abort_unless($n, 404);

        return ['ok' => true];
    }

    /** POST hr/contract-templates/preview {body} -- the text with a sample employee's data, to check it before saving. */
    public function previewTemplate(Request $request)
    {
        $cid = $this->templatesCompany($request);
        $d = $request->validate(['name' => 'nullable|string|max:120', 'body' => 'required|string|max:60000']);
        $c = DB::table('employee_contracts')->when($cid, fn ($q) => $q->where('company_id', $cid))->whereNull('deleted_at')->orderByDesc('start_date')->first(['id', 'company_id']);

        return ['html' => HrContracts::renderBody($c ? (int) $c->company_id : (int) ($cid ?: 1), $c ? (int) $c->id : null, $d['name'] ?? 'Plantilla', HrContracts::cleanBody($d['body']))];
    }

    /** The templates the screen works on: a company's (its copies + the general ones), or the general ones (null). */
    private function templateRows(?int $cid)
    {
        return $cid ? HrContracts::templates($cid) : DB::table('hr_contract_templates')->whereNull('company_id')->whereNull('deleted_at')->get();
    }

    /**
     * The company whose templates are edited; null = the general models (2026-12-07: a SuperAdmin on AdminSystem saw an
     * empty screen -- "Pick a company" -- instead of the models the module uses).
     */
    private function templatesCompany(Request $request): ?int
    {
        $u = $request->user('api');
        abort_unless(HelpdeskAccess::can($u, 'hr_contracts'), 403, __('You do not have permission for this.'));
        if (strcasecmp((string) $u->type, 'SuperAdmin') === 0 && (int) $this->resolveActingCompanyId($request) === 999) {
            return null;
        }

        return $this->company($request);
    }

    public function scales(Request $request)
    {
        $cid = $this->companyOf($request);

        return DB::table('salary_scales')->where('company_id', $cid)->whereNull('deleted_at')->orderBy('name')->get();
    }

    public function saveScale(Request $request, ?int $id = null)
    {
        $cid = $this->company($request);
        abort_unless($this->canContracts($request), 403);
        $d = $request->validate(['name' => 'required|string|max:80', 'applies_to' => 'nullable|string|max:120', 'salary_contract' => 'required|numeric|min:0',
            'mobility' => 'nullable|numeric|min:0', 'work_condition' => 'nullable|numeric|min:0', 'internal_bonus' => 'nullable|numeric|min:0', 'notes' => 'nullable|string|max:255']);
        $row = array_map(fn ($v) => $v ?? 0, array_intersect_key($d, array_flip(['salary_contract', 'mobility', 'work_condition', 'internal_bonus'])))
            + ['name' => $d['name'], 'applies_to' => $d['applies_to'] ?? null, 'notes' => $d['notes'] ?? null, 'updated_at' => now()];
        if ($id) {
            abort_unless(DB::table('salary_scales')->where('id', $id)->where('company_id', $cid)->exists(), 404);
            DB::table('salary_scales')->where('id', $id)->update($row);
        } else {
            $id = DB::table('salary_scales')->insertGetId($row + ['company_id' => $cid, 'created_at' => now()]);
        }

        return DB::table('salary_scales')->find($id);
    }

    private function employeeData(int $id): array
    {
        $e = DB::table('employees')->where('id', $id)->first(['id', 'firstname', 'lastname', 'dni', 'position_title', 'sede', 'joining_date', 'avatar', 'basic_salary',
            'salary_contract', 'salary_mobility', 'salary_condition', 'salary_bonus', 'family_allowance', 'salary_scale_id', 'cts_bank', 'company_id']);
        $contracts = DB::table('employee_contracts')->where('employee_id', $id)->whereNull('deleted_at')->orderByDesc('start_date')->orderByDesc('id')->get()
            ->map(function ($c) {
                $c->signed_file = $c->signed_file ? true : false;   // never the private path

                return $c;
            });

        return ['employee' => $e, 'contracts' => $contracts,
            'scales' => DB::table('salary_scales')->where('company_id', $e->company_id)->whereNull('deleted_at')->orderBy('name')->get(),
            'templates' => HrContracts::templates((int) $e->company_id)->map(fn ($t) => ['key' => $t->key, 'name' => $t->name, 'modality' => $t->modality])->values(),
            'can' => null];
    }

    public function show(Request $request, int $id)
    {
        $e = EmployeeTabs::employee($request, $id);
        $u = $request->user('api');
        abort_unless(EmployeeTabs::can($u, 'general', 'view') || EmployeeTabs::can($u, 'contracts', 'view'), 403);
        $out = $this->employeeData($e->id);
        $out['can'] = ['general_edit' => EmployeeTabs::can($u, 'general', 'edit'), 'contracts_edit' => EmployeeTabs::can($u, 'contracts', 'edit') || HelpdeskAccess::can($u, 'hr_contracts')];

        return $out;
    }

    public function update(Request $request, int $id)
    {
        $e = EmployeeTabs::employee($request, $id);
        EmployeeTabs::abortUnless($request->user('api'), 'general', 'edit');
        $d = $request->validate(['dni' => 'nullable|string|max:20', 'position_title' => 'nullable|string|max:120', 'sede' => 'nullable|string|max:80',
            'joining_date' => 'nullable|date', 'salary_scale_id' => 'nullable|integer', 'salary_contract' => 'nullable|numeric|min:0', 'salary_mobility' => 'nullable|numeric|min:0',
            'salary_condition' => 'nullable|numeric|min:0', 'salary_bonus' => 'nullable|numeric|min:0', 'family_allowance' => 'nullable|numeric|min:0', 'cts_bank' => 'nullable|string|max:40']);
        if (! empty($d['salary_scale_id'])) {
            $s = DB::table('salary_scales')->where('id', $d['salary_scale_id'])->where('company_id', $e->company_id)->whereNull('deleted_at')->first();
            abort_unless($s, 422, __('Salary scale not found.'));
            // the scale sets the parts (the user, 2026-12-02: "Conductor tipo A / tipo B y el detalle que los diferencia")
            $d = array_merge($d, ['salary_contract' => $s->salary_contract, 'salary_mobility' => $s->mobility, 'salary_condition' => $s->work_condition, 'salary_bonus' => $s->internal_bonus]);
        }
        $d['basic_salary'] = round((float) ($d['salary_contract'] ?? 0) + (float) ($d['salary_mobility'] ?? 0) + (float) ($d['salary_condition'] ?? 0) + (float) ($d['salary_bonus'] ?? 0), 2);
        DB::table('employees')->where('id', $e->id)->update($d + ['updated_at' => now()]);

        return $this->show($request, $id);
    }

    public function store(Request $request, int $id)
    {
        $e = EmployeeTabs::employee($request, $id);
        abort_unless($this->canContracts($request), 403);
        $d = $request->validate(['modality' => 'required|in:'.implode(',', array_keys(HrContracts::MODALITIES)), 'start_date' => 'required|date', 'end_date' => 'nullable|date|after_or_equal:start_date',
            'period_label' => 'nullable|string|max:30', 'template_key' => 'nullable|string|max:40', 'notes' => 'nullable|string|max:500', 'accounting_type' => 'nullable|string|max:80']);
        DB::table('employee_contracts')->insert($d + ['company_id' => $e->company_id, 'employee_id' => $e->id, 'position_title' => $e->position_title, 'sede' => $e->sede,
            'salary_contract' => (float) ($e->salary_contract ?: $e->basic_salary), 'mobility' => (float) $e->salary_mobility, 'work_condition' => (float) $e->salary_condition,
            'internal_bonus' => (float) $e->salary_bonus, 'real_salary' => (float) $e->basic_salary, 'source' => 'manual', 'created_by' => $request->user('api')->id,
            'created_at' => now(), 'updated_at' => now()]);

        return $this->show($request, $id);
    }

    private function contract(Request $request, int $id): object
    {
        $c = DB::table('employee_contracts')->where('id', $id)->whereNull('deleted_at')->first();
        abort_unless($c, 404);
        EmployeeTabs::employee($request, $c->employee_id);   // company boundary

        return $c;
    }

    public function destroy(Request $request, int $id)
    {
        $c = $this->contract($request, $id);
        abort_unless($this->canContracts($request), 403);
        DB::table('employee_contracts')->where('id', $c->id)->update(['deleted_at' => now(), 'updated_at' => now()]);

        return ['ok' => true];
    }

    /**
     * POST employees/{id}/badge {regenerate?} -- the ID card's code (2026-12-02): 14 characters A-Z / 2-9 without
     * look-alikes, unique, made the first time; "regenerate" gives a new one (the old card stops working).
     */
    public function badge(Request $request, int $id)
    {
        $e = EmployeeTabs::employee($request, $id);
        $u = $request->user('api');
        abort_unless(EmployeeTabs::can($u, 'general', 'edit') || EmployeeTabs::can($u, 'basic', 'edit'), 403, __('You do not have permission for this.'));
        $code = DB::table('employees')->where('id', $e->id)->value('badge_code');
        if (! $code || $request->boolean('regenerate')) {
            $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
            do {
                $code = '';
                for ($i = 0; $i < 14; $i++) {
                    $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }
            } while (DB::table('employees')->where('badge_code', $code)->exists());
            DB::table('employees')->where('id', $e->id)->update(['badge_code' => $code, 'badge_issued_at' => now(), 'updated_at' => now()]);
        }

        return ['code' => $code];
    }

    /**
     * POST employees/{id}/whatsapp-link (2026-12-02, the employees list's Action): a new one-device sign-in link for the
     * employee's login (App\Support\LoginLinks, like Company logins -> Link móvil; the previous one stops working), with
     * the phone and name for the WhatsApp message. Who may: the HR contracts permission or Company logins.
     */
    public function whatsappLink(Request $request, int $id)
    {
        $e = EmployeeTabs::employee($request, $id);
        $u = $request->user('api');
        abort_unless(HelpdeskAccess::can($u, 'hr_contracts') || HelpdeskAccess::can($u, 'company_logins_view') || strcasecmp((string) $u->type, 'SuperAdmin') === 0,
            403, __('You do not have permission for this.'));
        abort_unless($e->user_id, 422, __('This employee has no login.'));
        $target = DB::table('users')->where('id', $e->user_id)->whereNull('deleted_at')->first();
        abort_unless($target, 422, __('This employee has no login.'));
        abort_unless(\App\Support\LoginLinks::allowedFor($target), 422, __('Only staff logins (employees, sales agents, suppliers) can have a link.'));
        abort_unless((int) $target->statut === 1, 422, __('That login is disabled.'));
        $url = \App\Support\LoginLinks::create($target, $u);
        \App\Support\LoginSecurity::event($target, $target->email, 'web', 'link_created', $request, 'by '.trim($u->firstname.' '.$u->lastname).' (Employees)');

        return ['url' => $url, 'phone' => $e->phone ?: $target->phone, 'name' => trim($e->firstname.' '.$e->lastname), 'username' => $target->username];
    }

    public function upload(Request $request, int $id)
    {
        $c = $this->contract($request, $id);
        abort_unless($this->canContracts($request), 403);
        $request->validate(['file' => 'required|file|max:20480|mimes:pdf,jpg,jpeg,png,webp,doc,docx']);
        $f = $request->file('file');
        $path = CompanyFiles::putUpload((int) $c->company_id, 'hr-contracts', $f, true);
        DB::table('employee_contracts')->where('id', $c->id)->update(['signed_file' => $path, 'signed_name' => mb_substr($f->getClientOriginalName(), 0, 250), 'updated_at' => now()]);

        return ['ok' => true, 'name' => $f->getClientOriginalName()];
    }

    public function file(Request $request, int $id)
    {
        $c = $this->contract($request, $id);
        abort_unless($c->signed_file && CompanyFiles::owns($c->signed_file, (int) $c->company_id, 'hr-contracts'), 404);

        return CompanyFiles::download($c->signed_file, $c->signed_name ?: basename($c->signed_file));
    }
}
