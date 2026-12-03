<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToCompany;
use App\Services\Helpdesk\HelpdeskAccess;
use App\Support\ModuleFlags;
use App\Support\TransportPayables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Proveedores (user, 2026-12-02, Turismo Cautivo: "el formulario básico que me permita ver el proveedor, sus facturas emitidas,
 * pendientes por pagar"): the company's suppliers with their supplier-invoice figures, one supplier with its invoices, and the
 * MERGE of suppliers that are the same one spelled differently (Mayte's sheet: "SCANIA DEL PERU SA" / "SCANIA DEL PERÚ S.A.").
 * A merge re-points every row of the company's tables with a provider_id from the merged supplier to the kept one and removes
 * the merged one, in one transaction; provider_merges keeps what moved, so the IT Admin (transport_supplier_merges) can see
 * every merge and undo it.
 *
 *  GET  transport/suppliers?page&limit&SortField&SortType&search&with=open|all   list
 *  GET  transport/suppliers/{id}                     one supplier + its invoices
 *  PUT  transport/suppliers/{id}                     edit its basic data
 *  POST transport/suppliers/merge {keep_id, ids[]}   merge ids into keep_id
 *  GET  transport/suppliers/merges                   merge history (IT Admin)
 *  POST transport/suppliers/merges/{id}/revert       undo one merge (IT Admin)
 */
class TransportSuppliersController extends Controller
{
    use ScopesToCompany;

    private function company(Request $request, string $perm = 'transport_payables'): int
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), $perm), 403, __('You do not have permission for this.'));
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, __('Pick a company in the header first.'));
        ModuleFlags::abortUnlessEnabled($cid, 'transport');

        return $cid;
    }

    /** Supplier-invoice figures per supplier, in soles (dollars at each invoice's rate). */
    private function stats(int $cid)
    {
        $soles = 'CASE WHEN p.currency_id = '.TransportPayables::USD.' THEN COALESCE(NULLIF(p.exchange_rate, 0), 3.75) ELSE 1 END';

        return DB::table('purchases as p')->where('p.company_id', $cid)->whereNull('p.deleted_at')->whereNotNull('p.expense_kind')
            ->groupBy('p.provider_id')->selectRaw("p.provider_id, COUNT(*) n, SUM(p.GrandTotal * $soles) billed,
                SUM((p.GrandTotal - p.paid_amount) * $soles) open_amount, SUM(p.payment_statut != 'paid') n_open,
                SUM(p.payment_statut != 'paid' AND p.due_date < CURDATE()) n_overdue, MAX(p.date) last_date");
    }

    public function index(Request $request)
    {
        $cid = $this->company($request);
        $q = DB::table('providers as v')->leftJoinSub($this->stats($cid), 's', 's.provider_id', '=', 'v.id')
            ->where('v.company_id', $cid)->whereNull('v.deleted_at');
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('v.name', 'like', "%$s%")->orWhere('v.tax_number', 'like', "%$s%"));
        }
        if ($request->input('with') === 'open') {
            $q->where('s.n_open', '>', 0);
        } elseif ($request->input('with') === 'overdue') {
            $q->where('s.n_overdue', '>', 0);
        } elseif ($request->input('with') === 'invoices') {
            $q->where('s.n', '>', 0);
        }
        // By type of expense (2026-12-02): suppliers with at least one invoice of that kind.
        $kind = (string) $request->input('kind');
        if (isset(TransportPayables::KINDS[$kind])) {
            $q->whereExists(fn ($w) => $w->from('purchases as k')->whereColumn('k.provider_id', 'v.id')->where('k.company_id', $cid)
                ->whereNull('k.deleted_at')->where('k.expense_kind', $kind));
        }
        $total = (clone $q)->count();
        $sortable = ['name' => 'v.name', 'tax_number' => 'v.tax_number', 'n' => 's.n', 'billed' => 's.billed', 'open_amount' => 's.open_amount', 'last_date' => 's.last_date'];
        $field = $sortable[$request->input('SortField')] ?? 's.billed';
        $dir = strtolower((string) $request->input('SortType')) === 'asc' ? 'asc' : 'desc';
        $limit = max(1, min(500, (int) $request->input('limit', 30)));
        $rows = $q->orderByRaw("$field IS NULL")->orderBy($field, $dir)->orderBy('v.name')->forPage(max(1, (int) $request->input('page', 1)), $limit)
            ->get(['v.id', 'v.name', 'v.tax_number', 'v.phone', 'v.email', 'v.adresse', 'v.code',
                DB::raw('COALESCE(s.n,0) n'), DB::raw('COALESCE(s.billed,0) billed'), DB::raw('COALESCE(s.open_amount,0) open_amount'),
                DB::raw('COALESCE(s.n_open,0) n_open'), DB::raw('COALESCE(s.n_overdue,0) n_overdue'), 's.last_date']);
        // possible duplicates: the same name once accents, punctuation and the company form (SA, SAC, EIRL...) are taken away
        $keys = [];
        foreach (DB::table('providers')->where('company_id', $cid)->whereNull('deleted_at')->get(['id', 'name']) as $p) {
            $keys[self::nameKey($p->name)][] = $p->id;
        }
        // Each supplier's type = the kind of most of its invoices (2026-12-02).
        $kinds = DB::table('purchases')->where('company_id', $cid)->whereNull('deleted_at')->whereNotNull('expense_kind')
            ->whereIn('provider_id', $rows->pluck('id')->all() ?: [0])->selectRaw('provider_id, expense_kind, COUNT(*) n')
            ->groupBy('provider_id', 'expense_kind')->orderByDesc('n')->get()->groupBy('provider_id');
        foreach ($rows as $r) {
            $twins = array_values(array_diff($keys[self::nameKey($r->name)] ?? [], [$r->id]));
            $r->twins = $twins;
            $r->kind = optional($kinds[$r->id] ?? null)->first()->expense_kind ?? null;
        }

        return response()->json(['rows' => $rows, 'totalRows' => $total,
            'duplicates' => count(array_filter($keys, fn ($ids) => count($ids) > 1)), 'cards' => $this->cards($cid)]);
    }

    /** The indicators on top of the list and the suppliers per type (2026-12-02). */
    private function cards(int $cid): array
    {
        $s = DB::table('providers as v')->leftJoinSub($this->stats($cid), 's', 's.provider_id', '=', 'v.id')
            ->where('v.company_id', $cid)->whereNull('v.deleted_at')
            ->selectRaw('COUNT(*) total, SUM(COALESCE(s.n,0) > 0) with_invoices, SUM(COALESCE(s.n_open,0) > 0) owed,
                SUM(COALESCE(s.n_overdue,0) > 0) overdue, SUM(COALESCE(s.open_amount,0)) open_amount, SUM(COALESCE(s.billed,0)) billed,
                SUM(COALESCE(s.n_open,0)) n_open, SUM(COALESCE(s.n_overdue,0)) n_overdue')->first();
        $byKind = DB::table('purchases')->where('company_id', $cid)->whereNull('deleted_at')->whereNotNull('expense_kind')
            ->selectRaw('expense_kind, COUNT(DISTINCT provider_id) n')->groupBy('expense_kind')->pluck('n', 'expense_kind');
        $kinds = [];
        foreach (TransportPayables::KINDS as $k => [$en, $es]) {
            if ((int) ($byKind[$k] ?? 0) > 0) {
                $kinds[] = ['key' => $k, 'en' => $en, 'es' => $es, 'n' => (int) $byKind[$k]];
            }
        }

        return ['total' => (int) $s->total, 'with_invoices' => (int) $s->with_invoices, 'owed' => (int) $s->owed, 'overdue' => (int) $s->overdue,
            'open_amount' => round((float) $s->open_amount, 2), 'billed' => round((float) $s->billed, 2), 'n_open' => (int) $s->n_open,
            'n_overdue' => (int) $s->n_overdue, 'kinds' => $kinds];
    }

    /** "SCANIA DEL PERÚ S.A.C." and "Scania del Peru SAC" -> "SCANIADELPERU". */
    public static function nameKey(string $name): string
    {
        $s = mb_strtoupper(trim($name));
        $s = strtr($s, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
        $s = preg_replace('/[^A-Z0-9 ]/', ' ', $s);
        $s = preg_replace('/\b(S\s?A\s?C|S\s?A\s?A|S\s?A|E\s?I\s?R\s?L|S\s?R\s?L|SOCIEDAD ANONIMA( CERRADA)?|EMPRESA|CIA|THE)\b/', ' ', $s);

        return preg_replace('/\s+/', '', $s);
    }

    public function show(Request $request, int $id)
    {
        $cid = $this->company($request);
        $v = DB::table('providers')->where('company_id', $cid)->where('id', $id)->whereNull('deleted_at')
            ->first(['id', 'name', 'tax_number', 'phone', 'email', 'adresse', 'city', 'country', 'code', 'contact_name', 'contact_phone', 'contact_email', 'logo']);
        abort_unless($v, 404);
        $v->logo_url = $v->logo && is_file(public_path($v->logo)) ? url($v->logo) : null;
        $v->stats = $this->stats($cid)->where('p.provider_id', $id)->first();
        $v->invoices = DB::table('purchases as p')->leftJoin('vehicles as b', 'b.id', '=', 'p.vehicle_id')->where('p.company_id', $cid)->where('p.provider_id', $id)
            ->whereNull('p.deleted_at')->whereNotNull('p.expense_kind')->orderByDesc('p.date')->orderByDesc('p.id')->limit(500)
            ->get(['p.id', 'p.Ref', 'p.supplier_invoice', 'p.date', 'p.due_date', 'p.concept', 'p.expense_kind', 'p.currency_id', 'p.exchange_rate',
                'p.GrandTotal', 'p.paid_amount', 'p.payment_statut', 'p.vehicle_id', 'p.vehicle_ids', 'b.name as bus',
                DB::raw('(SELECT MAX(y.date) FROM payment_purchases y WHERE y.purchase_id = p.id AND y.deleted_at IS NULL) as paid_on')])
            ->map(function ($r) {
                $r->currency = (int) $r->currency_id === TransportPayables::USD ? 'USD' : 'PEN';
                $r->left = round((float) $r->GrandTotal - (float) $r->paid_amount, 2);
                $r->overdue = $r->left > 0 && $r->due_date && $r->due_date < now()->toDateString();

                return $r;
            });

        return response()->json($v);
    }

    public function update(Request $request, int $id)
    {
        $cid = $this->company($request);
        abort_unless(DB::table('providers')->where('company_id', $cid)->where('id', $id)->whereNull('deleted_at')->exists(), 404);
        $d = $request->validate(['name' => 'required|string|max:190', 'tax_number' => 'nullable|string|max:30', 'phone' => 'nullable|string|max:60',
            'email' => 'nullable|email|max:190', 'adresse' => 'nullable|string|max:190', 'city' => 'nullable|string|max:120',
            // the contact person (2026-12-02, the supplier's card)
            'contact_name' => 'nullable|string|max:190', 'contact_phone' => 'nullable|string|max:60', 'contact_email' => 'nullable|email|max:190']);
        DB::table('providers')->where('id', $id)->update(array_intersect_key($d, $request->all()) + ['name' => $d['name'], 'updated_at' => now()]);

        return $this->show($request, $id);
    }

    /** POST transport/suppliers/{id}/logo (file) -- the supplier's logo, in files/company_{id}/suppliers/ (2026-12-02). */
    public function logo(Request $request, int $id)
    {
        $cid = $this->company($request);
        abort_unless(DB::table('providers')->where('company_id', $cid)->where('id', $id)->whereNull('deleted_at')->exists(), 404);
        $request->validate(['file' => 'required|image|max:4096']);
        $path = \App\Support\CompanyFiles::putUpload($cid, 'suppliers', $request->file('file'));
        DB::table('providers')->where('id', $id)->update(['logo' => $path, 'updated_at' => now()]);

        return $this->show($request, $id);
    }

    /** The company's tables that point to a supplier (provider_id), except the merges' own log. */
    private static function providerTables(): array
    {
        $db = DB::getDatabaseName();

        return collect(DB::select("SELECT TABLE_NAME t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND COLUMN_NAME = 'provider_id'", [$db]))
            ->pluck('t')->reject(fn ($t) => in_array($t, ['provider_merges'], true))->filter(fn ($t) => Schema::hasColumn($t, 'id'))->values()->all();
    }

    /** POST transport/suppliers/merge {keep_id, ids[]}: the ids become keep_id (their invoices, maintenance, payments...). */
    public function merge(Request $request)
    {
        $cid = $this->company($request);
        $d = $request->validate(['keep_id' => 'required|integer', 'ids' => 'required|array|min:1|max:50', 'ids.*' => 'integer']);
        $keep = DB::table('providers')->where('company_id', $cid)->where('id', $d['keep_id'])->whereNull('deleted_at')->first();
        abort_unless($keep, 404);
        $ids = array_values(array_diff(array_unique($d['ids']), [$keep->id]));
        abort_unless($ids, 422, __('Pick at least one other supplier to merge.'));
        $tables = self::providerTables();
        $done = 0;
        DB::transaction(function () use ($cid, $keep, $ids, $tables, $request, &$done) {
            foreach ($ids as $mid) {
                $m = DB::table('providers')->where('company_id', $cid)->where('id', $mid)->whereNull('deleted_at')->lockForUpdate()->first();
                if (! $m) {
                    continue;
                }
                $moved = [];
                foreach ($tables as $t) {
                    $q = DB::table($t)->where('provider_id', $mid);
                    if (Schema::hasColumn($t, 'company_id')) {
                        $q->where(fn ($w) => $w->where('company_id', $cid)->orWhereNull('company_id'));
                    }
                    $rowIds = $q->pluck('id')->all();
                    if ($rowIds) {
                        DB::table($t)->whereIn('id', $rowIds)->update(['provider_id' => $keep->id]);
                        $moved[$t] = $rowIds;
                    }
                }
                // the kept supplier takes what it lacks (RUC, phone, email, address)
                $fill = [];
                $before = [];
                $kept = DB::table('providers')->where('id', $keep->id)->first();
                foreach (['tax_number', 'phone', 'email', 'adresse', 'city'] as $f) {
                    if (empty($kept->$f) && ! empty($m->$f)) {
                        $fill[$f] = $m->$f;
                        $before[$f] = $kept->$f;
                    }
                }
                if ($fill) {
                    DB::table('providers')->where('id', $keep->id)->update($fill + ['updated_at' => now()]);
                }
                DB::table('providers')->where('id', $mid)->update(['deleted_at' => now(), 'updated_at' => now()]);
                DB::table('provider_merges')->insert(['company_id' => $cid, 'kept_id' => $keep->id, 'merged_id' => $mid, 'kept_name' => $keep->name,
                    'merged_name' => $m->name, 'merged_row' => json_encode($m), 'moved' => json_encode($moved), 'kept_before' => $fill ? json_encode($before) : null,
                    'user_id' => $request->user('api')->id, 'created_at' => now(), 'updated_at' => now()]);
                $done++;
            }
        });

        return ['merged' => $done, 'supplier' => $this->show($request, (int) $keep->id)->getData()];
    }

    public function merges(Request $request)
    {
        $cid = $this->company($request, 'transport_supplier_merges');

        return DB::table('provider_merges as g')->leftJoin('users as u', 'u.id', '=', 'g.user_id')->leftJoin('users as r', 'r.id', '=', 'g.reverted_by')
            ->where('g.company_id', $cid)->orderByDesc('g.id')->limit(300)
            ->get(['g.id', 'g.kept_id', 'g.merged_id', 'g.kept_name', 'g.merged_name', 'g.moved', 'g.kept_before', 'g.created_at', 'g.reverted_at',
                'u.username as user', 'r.username as reverted_user'])
            ->map(function ($g) {
                $moved = json_decode($g->moved, true) ?: [];
                $g->counts = array_map('count', $moved);
                $g->invoices = count($moved['purchases'] ?? []);
                $g->filled = array_keys(json_decode((string) $g->kept_before, true) ?: []);
                unset($g->moved, $g->kept_before);

                return $g;
            });
    }

    /** Undo a merge: the merged supplier comes back with its rows; what the kept one took from it is given back. */
    public function revert(Request $request, int $id)
    {
        $cid = $this->company($request, 'transport_supplier_merges');
        $g = DB::table('provider_merges')->where('company_id', $cid)->where('id', $id)->whereNull('reverted_at')->first();
        abort_unless($g, 404);
        DB::transaction(function () use ($g, $request) {
            foreach (json_decode($g->moved, true) ?: [] as $t => $rowIds) {
                if (Schema::hasTable($t)) {
                    // only rows still pointing to the kept supplier (one later re-assigned by hand stays as it is)
                    DB::table($t)->whereIn('id', $rowIds)->where('provider_id', $g->kept_id)->update(['provider_id' => $g->merged_id]);
                }
            }
            DB::table('providers')->where('id', $g->merged_id)->update(['deleted_at' => null, 'updated_at' => now()]);
            $before = json_decode((string) $g->kept_before, true) ?: [];
            if ($before) {
                DB::table('providers')->where('id', $g->kept_id)->update($before + ['updated_at' => now()]);
            }
            DB::table('provider_merges')->where('id', $g->id)->update(['reverted_at' => now(), 'reverted_by' => $request->user('api')->id, 'updated_at' => now()]);
        });

        return ['ok' => true];
    }
}
