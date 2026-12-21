<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToCompany;
use App\Services\Helpdesk\HelpdeskAccess;
use App\Support\ModuleFlags;
use App\Support\TransportPayables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Facturas de proveedores (2026-12-02, Turismo Cautivo, task #225): the basic Purchases forms -- invoices of services and
 * parts, their payments and the week's payment schedule in soles and dollars (Mayte's "PAGO DE PROVEEDORES" sheet).
 *
 *  GET    transport/payables?page&limit&SortField&SortType&search&status&currency&kind&vehicle&from&to   list (+ summary)
 *  GET    transport/payables/meta                      suppliers, buses, kinds, payment methods
 *  GET    transport/payables/schedule?to=YYYY-MM-DD    what is left to pay up to a date, by currency (her weekly sheet)
 *  GET    transport/payables/{id}                      one invoice with its payments
 *  POST   transport/payables                           new invoice
 *  PUT    transport/payables/{id}                      edit
 *  DELETE transport/payables/{id}                      remove (only without payments)
 *  POST   transport/payables/{id}/payments             pay (partial or total)
 *  DELETE transport/payables/payments/{pid}            remove a payment
 *  POST   transport/payables/import {file}             her weekly sheet pair (latest SOL + DOL)
 */
class TransportPayablesController extends Controller
{
    use ScopesToCompany;

    private function company(Request $request): int
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), 'transport_payables'), 403, __('You do not have permission for this.'));
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, __('Pick a company in the header first.'));
        ModuleFlags::abortUnlessEnabled($cid, 'transport');

        return $cid;
    }

    private function base(int $cid)
    {
        return DB::table('purchases as p')->leftJoin('providers as v', 'v.id', '=', 'p.provider_id')->leftJoin('vehicles as b', 'b.id', '=', 'p.vehicle_id')
            ->where('p.company_id', $cid)->whereNull('p.deleted_at')->whereNotNull('p.expense_kind');
    }

    private const COLS = ['p.id', 'p.Ref', 'p.supplier_invoice', 'p.date', 'p.due_date', 'p.concept', 'p.expense_kind', 'p.vehicle_id', 'p.currency_id',
        'p.exchange_rate', 'p.exchange_rate_assumed', 'p.GrandTotal', 'p.paid_amount', 'p.payment_statut', 'p.notes', 'p.import_note', 'p.vehicle_ids', 'p.provider_id', 'p.maintenance_id', 'p.created_at',
        'v.name as provider', 'v.tax_number as provider_ruc', 'b.name as bus'];

    /** Last payment date of each invoice (the "Pagado" column: amount paid and when). */
    private const PAID_ON = '(SELECT MAX(y.date) FROM payment_purchases y WHERE y.purchase_id = p.id AND y.deleted_at IS NULL) as paid_on';

    private static array $busNames = [];

    private function shape($r): object
    {
        $r->currency = (int) $r->currency_id === TransportPayables::USD ? 'USD' : 'PEN';
        $r->left = round((float) $r->GrandTotal - (float) $r->paid_amount, 2);
        $r->overdue = $r->left > 0 && $r->due_date && $r->due_date < now()->toDateString();
        // several buses: "230, 200, 220, 270"
        $ids = TransportPayables::busIds($r);
        $r->vehicle_ids = $ids;
        $missing = array_diff($ids, array_keys(self::$busNames));
        if ($missing) {
            self::$busNames += DB::table('vehicles')->whereIn('id', $missing)->pluck('name', 'id')->all();
        }
        $r->buses = implode(', ', array_map(fn ($id) => preg_replace('/^Bus\s+/i', '', (string) (self::$busNames[$id] ?? $id)), $ids));

        return $r;
    }

    /** The list's filters, shared by the list and the multi-pay (status, currency, kind, supplier, bus, period, search, ids). */
    private function filtered(Request $request, int $cid)
    {
        $q = $this->base($cid);
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('v.name', 'like', "%$s%")->orWhere('p.concept', 'like', "%$s%")->orWhere('p.supplier_invoice', 'like', "%$s%")->orWhere('p.Ref', 'like', "%$s%"));
        }
        $status = $request->input('status');
        if ($status === 'open') $q->where('p.payment_statut', '!=', 'paid');
        elseif ($status === 'paid') $q->where('p.payment_statut', 'paid');
        elseif ($status === 'overdue') $q->where('p.payment_statut', '!=', 'paid')->where('p.due_date', '<', now()->toDateString());
        elseif ($status === 'nodate') $q->where('p.payment_statut', '!=', 'paid')->whereNull('p.due_date');
        if (in_array($request->input('currency'), ['PEN', 'USD'], true)) $q->where('p.currency_id', $request->input('currency') === 'USD' ? TransportPayables::USD : TransportPayables::PEN);
        if ($k = $request->input('kind')) $q->whereIn('p.expense_kind', explode(',', (string) $k));
        if ($pv = $request->input('provider')) $q->where('p.provider_id', (int) $pv);
        if ($ids = $request->input('ids')) $q->whereIn('p.id', array_map('intval', explode(',', (string) $ids)));
        if ($vid = $request->input('vehicle')) {
            $vid === 'none' ? $q->whereNull('p.vehicle_id')
                : $q->where(fn ($w) => $w->where('p.vehicle_id', (int) $vid)->orWhereRaw('JSON_CONTAINS(p.vehicle_ids, ?)', [(string) (int) $vid]));
        }
        if ($request->input('from')) $q->where('p.date', '>=', $request->input('from'));
        if ($request->input('to')) $q->where('p.date', '<=', $request->input('to'));
        // one day, inside the period above (user, 2026-12-07: the table's own filters, beside Moneda / Rubro / Bus)
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('date_on'))) $q->where('p.date', $request->input('date_on'));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('due_on'))) $q->where('p.due_date', $request->input('due_on'));
        if ($request->input('due_from')) $q->where('p.due_date', '>=', $request->input('due_from'));
        if ($request->input('due_to')) $q->where('p.due_date', '<=', $request->input('due_to'));
        if ($request->input('paid_from') || $request->input('paid_to')) {
            $q->whereExists(fn ($w) => $w->from('payment_purchases as y')->whereColumn('y.purchase_id', 'p.id')->whereNull('y.deleted_at')
                ->when($request->input('paid_from'), fn ($x, $v) => $x->where('y.date', '>=', $v))->when($request->input('paid_to'), fn ($x, $v) => $x->where('y.date', '<=', $v)));
        }

        return $q;
    }

    public function index(Request $request)
    {
        $cid = $this->company($request);
        $q = $this->filtered($request, $cid);

        $sum = (clone $q)->selectRaw('p.currency_id, SUM(p.GrandTotal) total, SUM(p.GrandTotal - p.paid_amount) open_amount, COUNT(*) n,
            SUM(p.payment_statut != "paid") n_open, SUM(p.payment_statut != "paid" AND p.due_date < CURDATE()) n_overdue,
            SUM(IF(p.payment_statut != "paid" AND p.due_date < CURDATE(), p.GrandTotal - p.paid_amount, 0)) overdue_amount')->groupBy('p.currency_id')->get()
            ->mapWithKeys(fn ($r) => [((int) $r->currency_id === TransportPayables::USD ? 'USD' : 'PEN') => $r]);
        $total = (clone $q)->count();
        $sortable = ['date' => 'p.date', 'due_date' => 'p.due_date', 'provider' => 'v.name', 'GrandTotal' => 'p.GrandTotal', 'left' => DB::raw('p.GrandTotal - p.paid_amount'), 'Ref' => 'p.id', 'bus' => 'b.name',
            'paid_amount' => 'p.paid_amount', 'paid_on' => 'paid_on'];
        $field = $sortable[$request->input('SortField')] ?? 'p.id';
        $dir = strtolower((string) $request->input('SortType')) === 'asc' ? 'asc' : 'desc';
        $limit = max(1, min(200, (int) $request->input('limit', 30)));
        if ($field === 'p.due_date') {
            $q->orderByRaw('p.due_date IS NULL');   // the ones without a due date last
        }
        $rows = $q->select(self::COLS)->selectRaw(self::PAID_ON)->orderBy($field, $dir)->orderByDesc('p.id')
            ->forPage(max(1, (int) $request->input('page', 1)), $limit)->get()->map(fn ($r) => $this->shape($r));

        return response()->json(['rows' => $rows, 'totalRows' => $total, 'summary' => $sum]);
    }

    public function meta(Request $request)
    {
        $cid = $this->company($request);
        $kinds = [];
        foreach (TransportPayables::KINDS as $k => [$en, $es, $type]) {
            $kinds[] = ['key' => $k, 'en' => $en, 'es' => $es, 'bus' => (bool) $type];
        }

        return [
            'providers' => DB::table('providers')->where('company_id', $cid)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'tax_number']),
            'vehicles' => DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'plate_number']),
            'kinds' => $kinds,
            'methods' => DB::table('payment_methods')->whereNull('deleted_at')->whereIn('id', [2, 3, 6, 11, 13])->get(['id', 'name']),
            'usd_rate' => TransportPayables::USD_ASSUMED,
        ];
    }

    public function show(Request $request, int $id)
    {
        $cid = $this->company($request);
        $r = $this->base($cid)->where('p.id', $id)->select(self::COLS)->selectRaw(self::PAID_ON)->first();
        abort_unless($r, 404);
        $r = $this->shape($r);
        $r->payments = DB::table('payment_purchases as y')->leftJoin('payment_methods as m', 'm.id', '=', 'y.payment_method_id')->leftJoin('users as u', 'u.id', '=', 'y.user_id')
            ->where('y.purchase_id', $id)->whereNull('y.deleted_at')->orderBy('y.date')->orderBy('y.id')
            ->get(['y.id', 'y.date', 'y.montant', 'y.notes', 'm.name as method', 'u.username as user', 'y.created_at']);
        $r->files = DB::table('payable_files as f')->leftJoin('users as u', 'u.id', '=', 'f.uploaded_by')->where('f.purchase_id', $id)->whereNull('f.deleted_at')
            ->orderByDesc('f.id')->get(['f.id', 'f.name', 'f.mime', 'f.size', 'f.note', 'f.created_at', 'u.username as user']);

        return response()->json($r);
    }

    /**
     * GET transport/payables/board?from&to -- the "Facturación" board (2026-12-02): key figures, monthly spend split into
     * fuel / maintenance / services, what falls due in the next 8 weeks (with the invoices), spend by supplier and the
     * maintenance by bus. Dollars counted in soles at each invoice's exchange rate.
     */
    /**
     * A new invoice's supplier by its RUC (user, 2026-12-02: "como en Hordex, solo pones el RUC y sale su información"): the
     * company's supplier with that RUC when it already exists, else SUNAT's data (RucLookup) to create it on save.
     */
    public function ruc(Request $request, string $ruc)
    {
        $cid = $this->company($request);
        $known = DB::table('providers')->where('company_id', $cid)->whereNull('deleted_at')->where('tax_number', $ruc)->first(['id', 'name']);
        try {
            $out = \App\Support\RucLookup::find($ruc);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if (! $known) {
                throw $e;
            }
            $out = ['ruc' => $ruc, 'name' => $known->name, 'state' => null, 'condition' => null, 'address' => null];
        }

        return response()->json($out + ['provider_id' => $known->id ?? null, 'provider_name' => $known->name ?? null]);
    }

    /**
     * GET transport/payables/suppliers-board?from&to -- the "Proveedores" board (user, 2026-12-03; Director, Manager, IT Admin):
     * cards, the most used suppliers, who is owed the most, the spend per day / week / month (by the filter) and suppliers vs
     * types of service. Amounts in soles (dollars at each invoice's rate); what is owed is as of today.
     */
    public function suppliersBoard(Request $request)
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), 'transport_suppliers_board'), 403, __('You do not have permission for this.'));
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, __('Pick a company in the header first.'));
        ModuleFlags::abortUnlessEnabled($cid, 'transport');
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('from')) ? $request->input('from') : now()->startOfYear()->toDateString();
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('to')) ? $request->input('to') : now()->toDateString();
        $today = now()->toDateString();
        $soles = TransportPayables::solesSql(); // a dollar invoice without rate: USD_ASSUMED, flagged by 'no_rate'
        $base = fn () => DB::table('purchases as p')->where('p.company_id', $cid)->whereNull('p.deleted_at')->whereNotNull('p.expense_kind');
        $inPeriod = fn () => $base()->whereBetween('p.date', [$from, $to]);
        $withName = fn ($q) => $q->leftJoin('providers as v', 'v.id', '=', 'p.provider_id');

        $k = $inPeriod()->selectRaw("COUNT(DISTINCT p.provider_id) n, COALESCE(SUM(p.GrandTotal * $soles),0) amount, COUNT(*) inv")->first();
        $owed = $base()->where('p.payment_statut', '!=', 'paid')->selectRaw("COUNT(DISTINCT p.provider_id) n, COALESCE(SUM((p.GrandTotal - p.paid_amount) * $soles),0) amount,
            COUNT(DISTINCT IF(p.due_date < ?, p.provider_id, NULL)) n_late, COALESCE(SUM(IF(p.due_date < ?, (p.GrandTotal - p.paid_amount) * $soles, 0)),0) late", [$today, $today])->first();
        $firsts = $base()->selectRaw('p.provider_id, MIN(p.date) d')->groupBy('p.provider_id');
        $new = DB::query()->fromSub($firsts, 'f')->whereBetween('f.d', [$from, $to])->count();

        // the most used: what was billed in the period
        $top = $withName($inPeriod())->selectRaw("p.provider_id, v.name, COUNT(*) n, SUM(p.GrandTotal * $soles) amount")
            ->groupBy('p.provider_id', 'v.name')->orderByDesc('amount')->limit(10)->get();
        // who is owed the most: today, whatever the period
        $debt = $withName($base()->where('p.payment_statut', '!=', 'paid'))->selectRaw("p.provider_id, v.name, COUNT(*) n,
            SUM((p.GrandTotal - p.paid_amount) * $soles) amount, SUM(IF(p.due_date < ?, (p.GrandTotal - p.paid_amount) * $soles, 0)) late", [$today])
            ->groupBy('p.provider_id', 'v.name')->orderByDesc('amount')->limit(10)->get();
        // spend per bar: a week -> days, a month -> weeks (Monday), longer -> months; and how many suppliers in each
        $days = \Carbon\Carbon::parse($from)->diffInDays(\Carbon\Carbon::parse($to)) + 1;
        $unit = $days <= 10 ? 'day' : ($days <= 45 ? 'week' : 'month');
        $bucket = ['day' => 'DATE(p.date)', 'week' => 'DATE(DATE_SUB(p.date, INTERVAL WEEKDAY(p.date) DAY))', 'month' => "DATE_FORMAT(p.date, '%Y-%m')"][$unit];
        $series = $inPeriod()->selectRaw("$bucket m, SUM(p.GrandTotal * $soles) amount, COUNT(DISTINCT p.provider_id) providers, COUNT(*) n")
            ->groupBy('m')->orderBy('m')->get();
        // suppliers vs types of service: per type, how many suppliers, how much, and the main one with its share
        $pairs = $withName($inPeriod())->selectRaw("p.expense_kind kind, p.provider_id, v.name, SUM(p.GrandTotal * $soles) amount")
            ->groupBy('p.expense_kind', 'p.provider_id', 'v.name')->get();
        $kinds = $pairs->groupBy('kind')->map(function ($g, $kind) {
            $tot = (float) $g->sum('amount');
            $main = $g->sortByDesc('amount')->first();

            return ['kind' => $kind, 'providers' => $g->count(), 'amount' => round($tot, 2), 'main' => $main->name, 'main_id' => $main->provider_id,
                'main_share' => $tot > 0 ? round($main->amount / $tot * 100) : 0];
        })->sortByDesc('amount')->values();

        return [
            'from' => $from, 'to' => $to, 'unit' => $unit,
            'cards' => ['providers' => (int) $k->n, 'amount' => round((float) $k->amount, 2), 'invoices' => (int) $k->inv,
                'avg' => $k->n ? round((float) $k->amount / $k->n, 2) : 0, 'new' => $new,
                'owed_n' => (int) $owed->n, 'owed' => round((float) $owed->amount, 2), 'late_n' => (int) $owed->n_late, 'late' => round((float) $owed->late, 2)],
            'top' => $top, 'debt' => $debt, 'series' => $series, 'kinds' => $kinds,
            'no_rate' => TransportPayables::noRate($inPeriod()),
        ];
    }

    public function board(Request $request)
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), 'transport_payables_board') || HelpdeskAccess::can($request->user('api'), 'transport_payables'), 403, __('You do not have permission for this.'));
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, __('Pick a company in the header first.'));
        ModuleFlags::abortUnlessEnabled($cid, 'transport');
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('from')) ? $request->input('from') : now()->startOfYear()->toDateString();
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('to')) ? $request->input('to') : now()->toDateString();
        $today = now()->toDateString();
        $soles = TransportPayables::solesSql(); // a dollar invoice without rate: USD_ASSUMED, flagged by 'no_rate'
        $group = "CASE WHEN p.expense_kind = 'combustible' THEN 'fuel' WHEN p.expense_kind IN ('mantenimiento','reparacion','repuestos','llantas') THEN 'maintenance' ELSE 'services' END";
        $base = fn () => DB::table('purchases as p')->where('p.company_id', $cid)->whereNull('p.deleted_at')->whereNotNull('p.expense_kind');
        $inPeriod = fn () => $base()->whereBetween('p.date', [$from, $to]);

        $k = $inPeriod()->selectRaw("COUNT(*) n, COALESCE(SUM(p.GrandTotal * $soles),0) billed, COUNT(DISTINCT p.provider_id) providers")->first();
        $paid = (float) DB::table('payment_purchases as y')->join('purchases as p', 'p.id', '=', 'y.purchase_id')->where('p.company_id', $cid)->whereNull('p.deleted_at')
            ->whereNotNull('p.expense_kind')->whereNull('y.deleted_at')->whereBetween('y.date', [$from, $to])->sum(DB::raw("y.montant * $soles"));
        $open = $base()->where('p.payment_statut', '!=', 'paid')->selectRaw('p.currency_id, SUM(p.GrandTotal - p.paid_amount) amount, COUNT(*) n,
            SUM(IF(p.due_date < ?, p.GrandTotal - p.paid_amount, 0)) overdue, SUM(p.due_date < ?) n_overdue', [$today, $today])->groupBy('p.currency_id')->get()
            ->keyBy(fn ($r) => (int) $r->currency_id === TransportPayables::USD ? 'USD' : 'PEN');
        $weekEnd = now()->endOfWeek()->toDateString();
        $thisWeek = (float) $base()->where('p.payment_statut', '!=', 'paid')->whereBetween('p.due_date', [$today, $weekEnd])->sum(DB::raw("(p.GrandTotal - p.paid_amount) * $soles"));

        // spend by group (invoice date), its bar follows the filter (user, 2026-12-03): a week -> per day, a month -> per
        // week (Monday), longer -> per month. `month` keeps the bucket's key (yyyy-mm, or the day / Monday as yyyy-mm-dd).
        $days = \Carbon\Carbon::parse($from)->diffInDays(\Carbon\Carbon::parse($to)) + 1;
        $unit = $days <= 10 ? 'day' : ($days <= 45 ? 'week' : 'month');
        $bucket = ['day' => 'DATE(p.date)', 'week' => 'DATE(DATE_SUB(p.date, INTERVAL WEEKDAY(p.date) DAY))', 'month' => "DATE_FORMAT(p.date, '%Y-%m')"][$unit];
        $monthly = [];
        foreach ($inPeriod()->selectRaw("$bucket m, $group g, SUM(p.GrandTotal * $soles) amount")->groupBy('m', 'g')->orderBy('m')->get() as $r) {
            $monthly[$r->m] = ($monthly[$r->m] ?? ['month' => $r->m, 'fuel' => 0, 'maintenance' => 0, 'services' => 0]);
            $monthly[$r->m][$r->g] = round((float) $r->amount, 2);
        }
        // paid / still to pay of what was billed in each bar (user, 2026-12-03: "pagado y por pagar")
        $paidSplit = $inPeriod()->selectRaw("$bucket m, SUM(p.paid_amount * $soles) paid, SUM((p.GrandTotal - p.paid_amount) * $soles) open, COUNT(*) n, SUM(p.payment_statut != 'paid') n_open")
            ->groupBy('m')->orderBy('m')->get()->map(fn ($r) => ['key' => $r->m, 'paid' => round((float) $r->paid, 2), 'open' => round((float) $r->open, 2), 'n' => (int) $r->n, 'n_open' => (int) $r->n_open]);
        // Every bar of the period, also the empty ones, up to today (user, 2026-12-03: "estamos jueves y solo veo una barra").
        $keys = [];
        $c = \Carbon\Carbon::parse($from ?: $today);
        $end = \Carbon\Carbon::parse(min($to, $today));
        $c = $unit === 'week' ? $c->startOfWeek() : ($unit === 'month' ? $c->startOfMonth() : $c);
        while ($from && $to && $c->lte($end) && count($keys) < 400) {
            $keys[] = $unit === 'month' ? $c->format('Y-m') : $c->toDateString();
            $unit === 'week' ? $c->addWeek() : ($unit === 'month' ? $c->addMonth() : $c->addDay());
        }
        if ($keys) {
            $split = $paidSplit->keyBy('key');
            $full = [];
            foreach (array_unique(array_merge($keys, array_keys($monthly))) as $m) {
                $full[$m] = $monthly[$m] ?? ['month' => $m, 'fuel' => 0, 'maintenance' => 0, 'services' => 0];
            }
            ksort($full);
            $monthly = $full;
            $paidSplit = collect(array_keys($full))->map(fn ($m) => $split[$m] ?? ['key' => $m, 'paid' => 0, 'open' => 0, 'n' => 0, 'n_open' => 0])->values();
        }
        $byGroup = ['fuel' => 0, 'maintenance' => 0, 'services' => 0];
        foreach ($monthly as $m) {
            foreach ($byGroup as $g => $v) $byGroup[$g] += $m[$g];
        }

        // due in the next 8 weeks (Monday to Sunday) + overdue + without a due date, each with its invoices
        $rows = fn ($q) => $q->leftJoin('providers as v', 'v.id', '=', 'p.provider_id')->leftJoin('vehicles as b', 'b.id', '=', 'p.vehicle_id')
            ->orderBy('p.due_date')->get(['p.id', 'p.Ref', 'p.date', 'p.due_date', 'p.concept', 'p.expense_kind', 'p.currency_id', 'p.exchange_rate', 'p.exchange_rate_assumed', 'p.GrandTotal', 'p.paid_amount',
                DB::raw("(p.GrandTotal - p.paid_amount) * $soles as left_soles"), 'v.name as provider', 'b.name as bus'])
            ->map(function ($r) {
                $r->currency = (int) $r->currency_id === TransportPayables::USD ? 'USD' : 'PEN';
                $r->left = round((float) $r->GrandTotal - (float) $r->paid_amount, 2);

                return $r;
            });
        $weeks = [];
        $mon = now()->startOfWeek();
        $weeks[] = ['key' => 'overdue', 'from' => null, 'to' => $today, 'items' => $rows($base()->where('p.payment_statut', '!=', 'paid')->where('p.due_date', '<', $today))];
        // a month's filter -> only the next 4 weeks (user, 2026-12-03), otherwise 8
        for ($i = 0; $i < ($unit === 'week' ? 4 : 8); $i++) {
            $a = $mon->copy()->addWeeks($i);
            $b = $a->copy()->addDays(6);
            $weeks[] = ['key' => 'w'.$i, 'from' => max($a->toDateString(), $today), 'to' => $b->toDateString(),
                'items' => $rows($base()->where('p.payment_statut', '!=', 'paid')->whereBetween('p.due_date', [max($a->toDateString(), $today), $b->toDateString()]))];
        }
        $weeks[] = ['key' => 'nodate', 'from' => null, 'to' => null, 'items' => $rows($base()->where('p.payment_statut', '!=', 'paid')->whereNull('p.due_date'))];
        // every bar: what is owed in soles and in dollars, and both together in soles at today's rate (user, 2026-12-03)
        $rate = TransportPayables::todayRate($cid);
        foreach ($weeks as &$w) {
            $items = collect($w['items']);
            $w['pen'] = round((float) $items->where('currency', 'PEN')->sum('left'), 2);
            $w['usd'] = round((float) $items->where('currency', 'USD')->sum('left'), 2);
            $w['amount'] = round($w['pen'] + $w['usd'] * $rate['rate'], 2);
            $w['n'] = count($w['items']);
        }
        unset($w);

        // by supplier (period)
        $providers = $inPeriod()->leftJoin('providers as v', 'v.id', '=', 'p.provider_id')
            ->selectRaw("p.provider_id, v.name, COUNT(*) n, SUM(p.GrandTotal * $soles) amount, SUM((p.GrandTotal - p.paid_amount) * $soles) open_amount")
            ->groupBy('p.provider_id', 'v.name')->orderByDesc('amount')->limit(15)->get();
        // maintenance by bus (period)
        $buses = $inPeriod()->join('vehicles as b', 'b.id', '=', 'p.vehicle_id')->whereIn('p.expense_kind', ['mantenimiento', 'reparacion', 'repuestos', 'llantas'])
            ->selectRaw("b.id, b.name, COUNT(*) n, SUM(p.GrandTotal * $soles) amount")->groupBy('b.id', 'b.name')->orderByDesc('amount')->limit(19)->get();
        // by type of service (period, user 2026-12-03): every expense kind, with what is still owed
        $kinds = $inPeriod()->selectRaw("p.expense_kind kind, COUNT(*) n, SUM(p.GrandTotal * $soles) amount, SUM((p.GrandTotal - p.paid_amount) * $soles) open_amount")
            ->groupBy('p.expense_kind')->orderByDesc('amount')->get();

        return [
            'from' => $from, 'to' => $to,
            'cards' => ['received' => (int) $k->n, 'billed' => round((float) $k->billed, 2), 'paid' => round($paid, 2), 'providers' => (int) $k->providers,
                'avg' => $k->n ? round((float) $k->billed / $k->n, 2) : 0, 'open' => $open, 'due_week' => round($thisWeek, 2)],
            'monthly' => array_values($monthly), 'by_group' => $byGroup, 'weeks' => $weeks, 'providers' => $providers, 'buses' => $buses, 'kinds' => $kinds,
            'unit' => $unit, 'rate' => $rate, 'paid_split' => $paidSplit,
            'no_rate' => TransportPayables::noRate($inPeriod()),
        ];
    }

    /** POST transport/payables/{id}/files {file, note?} -- an attachment (the invoice's PDF / XML / photo, a voucher...). */
    public function addFile(Request $request, int $id)
    {
        $cid = $this->company($request);
        abort_unless(DB::table('purchases')->where('id', $id)->where('company_id', $cid)->whereNull('deleted_at')->exists(), 404);
        $request->validate(['file' => 'required|file|max:20480|mimes:pdf,xml,jpg,jpeg,png,webp,heic,doc,docx,xls,xlsx,zip', 'note' => 'nullable|string|max:255']);
        $f = $request->file('file');
        $name = mb_substr($f->getClientOriginalName(), 0, 250);
        $mime = $f->getClientMimeType();
        $size = (int) $f->getSize();   // read before putUpload moves the temporary file away
        $path = \App\Support\CompanyFiles::putUpload($cid, 'payables', $f, true);
        DB::table('payable_files')->insert(['company_id' => $cid, 'purchase_id' => $id, 'name' => $name, 'path' => $path,
            'mime' => $mime, 'size' => $size, 'note' => $request->input('note'), 'uploaded_by' => $request->user('api')->id,
            'created_at' => now(), 'updated_at' => now()]);

        return $this->show($request, $id);
    }

    private function fileRow(Request $request, int $fid): object
    {
        $cid = $this->company($request);
        $f = DB::table('payable_files')->where('id', $fid)->where('company_id', $cid)->whereNull('deleted_at')->first();
        abort_unless($f && \App\Support\CompanyFiles::owns($f->path, $cid, 'payables'), 404);

        return $f;
    }

    /** GET transport/payables/files/{fid}?inline=1 -- download (or view) an attachment. */
    public function file(Request $request, int $fid)
    {
        $f = $this->fileRow($request, $fid);
        if ($request->boolean('inline')) {
            return response()->file(public_path($f->path), ['Content-Type' => $f->mime ?: 'application/octet-stream', 'Content-Disposition' => 'inline; filename="'.addslashes($f->name).'"']);
        }

        return \App\Support\CompanyFiles::download($f->path, $f->name);
    }

    public function removeFile(Request $request, int $fid)
    {
        $f = $this->fileRow($request, $fid);
        DB::table('payable_files')->where('id', $f->id)->update(['deleted_at' => now(), 'updated_at' => now()]);

        return $this->show($request, (int) $f->purchase_id);
    }

    private function valid(Request $request, int $cid): array
    {
        $d = $request->validate([
            'provider_id' => 'nullable|integer', 'provider_name' => 'nullable|string|max:190', 'supplier_invoice' => 'nullable|string|max:60',
            'date' => 'required|date', 'due_date' => 'nullable|date', 'currency' => 'required|in:PEN,USD', 'exchange_rate' => 'nullable|numeric|min:0.1|max:20',
            'amount' => 'required|numeric|min:0.01', 'concept' => 'required|string|max:255', 'kind' => 'required|in:'.implode(',', array_keys(TransportPayables::KINDS)),
            'vehicle_id' => 'nullable|integer', 'vehicle_ids' => 'nullable|array', 'vehicle_ids.*' => 'integer', 'notes' => 'nullable|string|max:2000',
            'provider_ruc' => 'nullable|digits:11', 'provider_address' => 'nullable|string|max:255',
        ]);
        foreach ($d['vehicle_ids'] ?? [] as $vid) {
            abort_unless(DB::table('vehicles')->where('id', $vid)->where('company_id', $cid)->exists(), 422, __('Vehicle not found.'));
        }
        if (empty($d['provider_id'])) {
            abort_unless(trim((string) ($d['provider_name'] ?? '')) !== '', 422, __('Pick or type the supplier.'));
            $d['provider_id'] = TransportPayables::providerId($cid, $d['provider_name'], $d['provider_ruc'] ?? null, $d['provider_address'] ?? null);
        }
        unset($d['provider_ruc'], $d['provider_address']);
        abort_unless(DB::table('providers')->where('id', $d['provider_id'])->where('company_id', $cid)->exists(), 422, __('Supplier not found.'));
        if (! empty($d['vehicle_id'])) {
            abort_unless(DB::table('vehicles')->where('id', $d['vehicle_id'])->where('company_id', $cid)->exists(), 422, __('Vehicle not found.'));
        }

        return $d;
    }

    public function store(Request $request)
    {
        $cid = $this->company($request);
        $id = TransportPayables::save($cid, (int) $request->user('api')->id, $this->valid($request, $cid));

        return $this->show($request, $id);
    }

    public function update(Request $request, int $id)
    {
        $cid = $this->company($request);
        TransportPayables::save($cid, (int) $request->user('api')->id, $this->valid($request, $cid), $id);

        return $this->show($request, $id);
    }

    public function destroy(Request $request, int $id)
    {
        $cid = $this->company($request);
        $p = DB::table('purchases')->where('id', $id)->where('company_id', $cid)->whereNull('deleted_at')->whereNotNull('expense_kind')->first();
        abort_unless($p, 404);
        abort_if(DB::table('payment_purchases')->where('purchase_id', $id)->whereNull('deleted_at')->exists(), 422, __('Remove its payments first.'));
        DB::transaction(function () use ($id) {
            DB::table('purchases')->where('id', $id)->update(['deleted_at' => now(), 'updated_at' => now()]);
            TransportPayables::syncMaintenance($id);
        });

        return ['ok' => true];
    }

    public function pay(Request $request, int $id)
    {
        $cid = $this->company($request);
        abort_unless(DB::table('purchases')->where('id', $id)->where('company_id', $cid)->whereNull('deleted_at')->exists(), 404);
        $d = $request->validate(['amount' => 'required|numeric|min:0.01', 'date' => 'required|date', 'method_id' => 'nullable|integer', 'bank' => 'nullable|string|max:60', 'reference' => 'nullable|string|max:120']);
        TransportPayables::pay($id, (int) $request->user('api')->id, $d);

        return $this->show($request, $id);
    }

    /** POST transport/payables/pay-many {ids[], date, method_id, bank, reference} -- pay what is left of several invoices at once. */
    public function payMany(Request $request)
    {
        $cid = $this->company($request);
        $d = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer', 'date' => 'required|date', 'method_id' => 'nullable|integer',
            'bank' => 'nullable|string|max:60', 'reference' => 'nullable|string|max:120']);
        $ids = $d['ids'];
        unset($d['ids']);

        return TransportPayables::payMany($cid, (int) $request->user('api')->id, $ids, $d);
    }

    public function unpay(Request $request, int $pid)
    {
        $cid = $this->company($request);
        $y = DB::table('payment_purchases as y')->join('purchases as p', 'p.id', '=', 'y.purchase_id')->where('y.id', $pid)->where('p.company_id', $cid)->whereNull('y.deleted_at')->first(['y.id', 'y.purchase_id']);
        abort_unless($y, 404);
        DB::transaction(function () use ($y) {
            DB::table('payment_purchases')->where('id', $y->id)->update(['deleted_at' => now(), 'updated_at' => now()]);
            TransportPayables::refreshStatus((int) $y->purchase_id);
        });

        return $this->show($request, (int) $y->purchase_id);
    }

    /** The week's schedule (her sheet): every invoice left to pay that falls due up to `to` (or has no due date), by currency. */
    public function schedule(Request $request)
    {
        $cid = $this->company($request);
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('to')) ? $request->input('to') : now()->endOfWeek()->toDateString();
        $rows = $this->base($cid)->where('p.payment_statut', '!=', 'paid')
            ->where(fn ($w) => $w->whereNull('p.due_date')->orWhere('p.due_date', '<=', $to))
            ->orderByRaw('p.due_date IS NULL, p.due_date')->orderBy('v.name')->select(self::COLS)->selectRaw(self::PAID_ON)->get()->map(fn ($r) => $this->shape($r));
        $out = ['to' => $to, 'PEN' => ['rows' => [], 'total' => 0], 'USD' => ['rows' => [], 'total' => 0]];
        foreach ($rows as $r) {
            $out[$r->currency]['rows'][] = $r;
            $out[$r->currency]['total'] = round($out[$r->currency]['total'] + $r->left, 2);
        }
        // The payment days (2026-12-02: Mayte pays on Wednesdays): every unpaid invoice falls on the Wednesday on or after its
        // due date; per Wednesday, how many and how much in each currency (for the calendar on top of the schedule).
        $cal = [];
        foreach ($this->base($cid)->where('p.payment_statut', '!=', 'paid')->whereNotNull('p.due_date')->select(self::COLS)->get()->map(fn ($r) => $this->shape($r)) as $r) {
            $d = \Carbon\Carbon::parse($r->due_date);
            $wed = $d->copy()->addDays((3 - $d->dayOfWeek + 7) % 7)->toDateString();
            $cal[$wed] ??= ['date' => $wed, 'n' => 0, 'PEN' => 0, 'USD' => 0, 'overdue' => 0];
            $cal[$wed]['n']++;
            $cal[$wed][$r->currency] = round($cal[$wed][$r->currency] + $r->left, 2);
            $cal[$wed]['overdue'] += $r->overdue ? 1 : 0;
        }
        ksort($cal);
        $out['calendar'] = array_values($cal);
        $out['rate'] = TransportPayables::todayRate($cid);   // the day's dollar, SUNAT (2026-12-03)

        return $out;
    }

    public function import(Request $request)
    {
        $cid = $this->company($request);
        $request->validate(['file' => 'required|file|max:40960|mimes:xlsx,xls', 'rate' => 'nullable|numeric|min:0.1|max:20']);
        @set_time_limit(600);
        @ini_set('memory_limit', '2048M');
        $f = $request->file('file');

        $out = TransportPayables::import($cid, (int) $request->user('api')->id, $f->getRealPath(), null, $request->filled('rate') ? (float) $request->input('rate') : null)
            + ['file' => $f->getClientOriginalName()];
        // every weekly sheet kept as it is, for the "Programación de pagos" modal (2026-12-07)
        $out['sheets_kept'] = TransportPayables::snapshotSheets($cid, $f->getRealPath());

        return $out;
    }

    /** GET transport/payables/sheets: the weekly sheets kept, newest first, with their totals per currency (2026-12-07). */
    public function sheets(Request $request)
    {
        $cid = $this->company($request);

        return DB::table('transport_payable_sheet_lines')->where('company_id', $cid)
            ->selectRaw('sheet_date, currency, COUNT(*) n, ROUND(SUM(COALESCE(to_pay, 0)), 2) to_pay, ROUND(SUM(COALESCE(owed, 0)), 2) owed')
            ->groupBy('sheet_date', 'currency')->orderByDesc('sheet_date')->get()
            ->groupBy('sheet_date')->map(fn ($g, $d) => ['date' => $d] + $g->keyBy('currency')->map(fn ($r) => ['n' => (int) $r->n, 'to_pay' => (float) $r->to_pay, 'owed' => (float) $r->owed])->all())
            ->values();
    }

    /** GET transport/payables/sheet?date: one weekly sheet as the Excel has it, soles and dollars (2026-12-07). */
    public function sheet(Request $request)
    {
        $cid = $this->company($request);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('date')) ? $request->input('date')
            : DB::table('transport_payable_sheet_lines')->where('company_id', $cid)->max('sheet_date');
        $rows = DB::table('transport_payable_sheet_lines')->where('company_id', $cid)->where('sheet_date', $date)->orderBy('line')->get()->groupBy('currency');
        $out = ['date' => $date];
        foreach (['PEN', 'USD'] as $c) {
            $list = $rows->get($c, collect());
            $out[$c] = ['rows' => $list->values(), 'name' => $list->first()->sheet_name ?? null,
                'to_pay' => round((float) $list->sum('to_pay'), 2), 'paid' => round((float) $list->sum('paid'), 2), 'owed' => round((float) $list->sum('owed'), 2)];
        }

        return $out;
    }
}
