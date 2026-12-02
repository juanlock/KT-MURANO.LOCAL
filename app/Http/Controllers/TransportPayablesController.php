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
        'p.exchange_rate', 'p.GrandTotal', 'p.paid_amount', 'p.payment_statut', 'p.notes', 'p.provider_id', 'p.maintenance_id', 'p.created_at',
        'v.name as provider', 'v.tax_number as provider_ruc', 'b.name as bus'];

    private function shape($r): object
    {
        $r->currency = (int) $r->currency_id === TransportPayables::USD ? 'USD' : 'PEN';
        $r->left = round((float) $r->GrandTotal - (float) $r->paid_amount, 2);
        $r->overdue = $r->left > 0 && $r->due_date && $r->due_date < now()->toDateString();

        return $r;
    }

    public function index(Request $request)
    {
        $cid = $this->company($request);
        $q = $this->base($cid);
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('v.name', 'like', "%$s%")->orWhere('p.concept', 'like', "%$s%")->orWhere('p.supplier_invoice', 'like', "%$s%")->orWhere('p.Ref', 'like', "%$s%"));
        }
        $status = $request->input('status');
        if ($status === 'open') $q->where('p.payment_statut', '!=', 'paid');
        elseif ($status === 'paid') $q->where('p.payment_statut', 'paid');
        elseif ($status === 'overdue') $q->where('p.payment_statut', '!=', 'paid')->where('p.due_date', '<', now()->toDateString());
        if (in_array($request->input('currency'), ['PEN', 'USD'], true)) $q->where('p.currency_id', $request->input('currency') === 'USD' ? TransportPayables::USD : TransportPayables::PEN);
        if ($k = $request->input('kind')) $q->where('p.expense_kind', $k);
        if ($vid = $request->input('vehicle')) $vid === 'none' ? $q->whereNull('p.vehicle_id') : $q->where('p.vehicle_id', (int) $vid);
        if ($request->input('from')) $q->where('p.date', '>=', $request->input('from'));
        if ($request->input('to')) $q->where('p.date', '<=', $request->input('to'));

        $sum = (clone $q)->selectRaw('p.currency_id, SUM(p.GrandTotal) total, SUM(p.GrandTotal - p.paid_amount) open_amount, COUNT(*) n,
            SUM(p.payment_statut != "paid") n_open, SUM(p.payment_statut != "paid" AND p.due_date < CURDATE()) n_overdue,
            SUM(IF(p.payment_statut != "paid" AND p.due_date < CURDATE(), p.GrandTotal - p.paid_amount, 0)) overdue_amount')->groupBy('p.currency_id')->get()
            ->mapWithKeys(fn ($r) => [((int) $r->currency_id === TransportPayables::USD ? 'USD' : 'PEN') => $r]);
        $total = (clone $q)->count();
        $sortable = ['date' => 'p.date', 'due_date' => 'p.due_date', 'provider' => 'v.name', 'GrandTotal' => 'p.GrandTotal', 'left' => DB::raw('p.GrandTotal - p.paid_amount'), 'Ref' => 'p.id', 'bus' => 'b.name'];
        $field = $sortable[$request->input('SortField')] ?? 'p.id';
        $dir = strtolower((string) $request->input('SortType')) === 'asc' ? 'asc' : 'desc';
        $limit = max(1, min(200, (int) $request->input('limit', 30)));
        if ($field === 'p.due_date') {
            $q->orderByRaw('p.due_date IS NULL');   // the ones without a due date last
        }
        $rows = $q->orderBy($field, $dir)->orderByDesc('p.id')->forPage(max(1, (int) $request->input('page', 1)), $limit)->get(self::COLS)->map(fn ($r) => $this->shape($r));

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
            'usd_rate' => 3.75,
        ];
    }

    public function show(Request $request, int $id)
    {
        $cid = $this->company($request);
        $r = $this->base($cid)->where('p.id', $id)->first(self::COLS);
        abort_unless($r, 404);
        $r = $this->shape($r);
        $r->payments = DB::table('payment_purchases as y')->leftJoin('payment_methods as m', 'm.id', '=', 'y.payment_method_id')->leftJoin('users as u', 'u.id', '=', 'y.user_id')
            ->where('y.purchase_id', $id)->whereNull('y.deleted_at')->orderBy('y.date')->orderBy('y.id')
            ->get(['y.id', 'y.date', 'y.montant', 'y.notes', 'm.name as method', 'u.username as user', 'y.created_at']);

        return response()->json($r);
    }

    private function valid(Request $request, int $cid): array
    {
        $d = $request->validate([
            'provider_id' => 'nullable|integer', 'provider_name' => 'nullable|string|max:190', 'supplier_invoice' => 'nullable|string|max:60',
            'date' => 'required|date', 'due_date' => 'nullable|date', 'currency' => 'required|in:PEN,USD', 'exchange_rate' => 'nullable|numeric|min:0.1|max:20',
            'amount' => 'required|numeric|min:0.01', 'concept' => 'required|string|max:255', 'kind' => 'required|in:'.implode(',', array_keys(TransportPayables::KINDS)),
            'vehicle_id' => 'nullable|integer', 'notes' => 'nullable|string|max:2000',
        ]);
        if (empty($d['provider_id'])) {
            abort_unless(trim((string) ($d['provider_name'] ?? '')) !== '', 422, __('Pick or type the supplier.'));
            $d['provider_id'] = TransportPayables::providerId($cid, $d['provider_name']);
        }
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
            ->orderByRaw('p.due_date IS NULL, p.due_date')->orderBy('v.name')->get(self::COLS)->map(fn ($r) => $this->shape($r));
        $out = ['to' => $to, 'PEN' => ['rows' => [], 'total' => 0], 'USD' => ['rows' => [], 'total' => 0]];
        foreach ($rows as $r) {
            $out[$r->currency]['rows'][] = $r;
            $out[$r->currency]['total'] = round($out[$r->currency]['total'] + $r->left, 2);
        }

        return $out;
    }

    public function import(Request $request)
    {
        $cid = $this->company($request);
        $request->validate(['file' => 'required|file|max:40960|mimes:xlsx,xls', 'rate' => 'nullable|numeric|min:0.1|max:20']);
        @set_time_limit(600);
        @ini_set('memory_limit', '2048M');
        $f = $request->file('file');

        return TransportPayables::import($cid, (int) $request->user('api')->id, $f->getRealPath(), null, (float) ($request->input('rate') ?: 3.75))
            + ['file' => $f->getClientOriginalName()];
    }
}
