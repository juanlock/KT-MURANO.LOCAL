<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToCompany;
use App\Services\Helpdesk\HelpdeskAccess;
use App\Services\TransportFuelBoard;
use App\Support\CompanyFiles;
use App\Support\ModuleFlags;
use App\Support\RepsolFuelImport;
use App\Support\TransportFuel;
use App\Traits\ScopesWarehouseAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Integración -> Combustible Repsol (2026-11-30): the fleet card files uploaded by hand (Repsol has no connector), their
 * loads, and the dashboard board "Combustible".
 *
 *  GET    transport/fuel?page&limit&SortField&SortType&search        the files, newest first (+ summary of the loads held)
 *  POST   transport/fuel {file}                                       upload one Excel
 *  GET    transport/fuel/loads?page&limit&search&from&to&vehicle&flag the loads (standard table)
 *  GET    transport/fuel/{id}/file                                    the Excel as uploaded
 *  DELETE transport/fuel/{id}                                         remove an upload
 *  POST   transport/fuel/allocate                                     share the loads among the departures again
 *  GET    transport/fuel/board?from&to                                the board (transport_profit + dashtab transport_fuel)
 */
class TransportFuelController extends Controller
{
    use ScopesToCompany, ScopesWarehouseAccess;

    private function company(Request $request, string $perm = 'transport_fuel_import'): int
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), $perm), 403, __('You do not have permission for this.'));
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, __('Pick a company in the header first.'));
        ModuleFlags::abortUnlessEnabled($cid, 'transport');

        return $cid;
    }

    public function index(Request $request)
    {
        $cid = $this->company($request);
        $sortable = ['created_at', 'original_name', 'period_from', 'period_to', 'rows_total', 'rows_new', 'amount'];
        $field = in_array($request->input('SortField'), $sortable, true) ? $request->input('SortField') : 'created_at';
        $dir = strtolower((string) $request->input('SortType')) === 'asc' ? 'asc' : 'desc';
        $q = DB::table('transport_fuel_imports as i')->leftJoin('users as u', 'u.id', '=', 'i.created_by')->where('i.company_id', $cid)
            ->when(trim((string) $request->input('search')) !== '', fn ($q) => $q->where('i.original_name', 'like', '%'.trim($request->input('search')).'%'));
        $total = (clone $q)->count();
        $limit = max(1, min(200, (int) $request->input('limit', 20)));
        $rows = $q->orderBy('i.'.$field, $dir)->orderByDesc('i.id')->forPage(max(1, (int) $request->input('page', 1)), $limit)
            ->get(['i.id', 'i.original_name', 'i.period_from', 'i.period_to', 'i.rows_total', 'i.rows_new', 'i.rows_updated', 'i.rows_same', 'i.rows_skipped',
                'i.gallons', 'i.amount', 'i.created_at', 'u.username as uploaded_by']);
        $held = DB::table('transport_fuel_loads')->where('company_id', $cid)
            ->selectRaw('count(*) n, min(loaded_at) d1, max(loaded_at) d2, coalesce(sum(gallons),0) gallons, coalesce(sum(amount),0) amount,
                sum(vehicle_id is null) no_bus, sum(trips = 0) idle')->first();
        $trips = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereNotNull('fuel_validated')->count();

        return response()->json(['rows' => $rows, 'totalRows' => $total, 'held' => $held, 'validated_trips' => $trips]);
    }

    public function store(Request $request)
    {
        $cid = $this->company($request);
        $request->validate(['file' => 'required|file|max:20480|mimes:xlsx,xls']);
        try {
            $import = RepsolFuelImport::run($cid, $request->file('file'), $request->user('api')?->id);
        } catch (\RuntimeException $e) {
            abort(422, $e->getMessage());
        } catch (\PhpOffice\PhpSpreadsheet\Exception $e) {
            abort(422, __('The file could not be read as Excel.'));
        }

        return response()->json($import);
    }

    public function loads(Request $request)
    {
        $cid = $this->company($request);
        $sortable = ['loaded_at', 'plate', 'city', 'station', 'gallons', 'unit_price', 'amount', 'odometer', 'trips', 'billing_status'];
        $field = in_array($request->input('SortField'), $sortable, true) ? $request->input('SortField') : 'loaded_at';
        $dir = strtolower((string) $request->input('SortType')) === 'asc' ? 'asc' : 'desc';
        $s = trim((string) $request->input('search'));
        $q = DB::table('transport_fuel_loads as l')->leftJoin('vehicles as v', 'v.id', '=', 'l.vehicle_id')->where('l.company_id', $cid)
            ->when($request->filled('from'), fn ($q) => $q->where('l.loaded_at', '>=', $request->input('from').' 00:00:00'))
            ->when($request->filled('to'), fn ($q) => $q->where('l.loaded_at', '<=', $request->input('to').' 23:59:59'))
            ->when($request->filled('vehicle'), fn ($q) => $request->input('vehicle') === 'none' ? $q->whereNull('l.vehicle_id') : $q->where('l.vehicle_id', (int) $request->input('vehicle')))
            ->when($request->input('flag') === 'idle', fn ($q) => $q->where('l.trips', 0))
            ->when($request->input('flag') === 'big', fn ($q) => $q->where('l.gallons', '>', TransportFuelBoard::BIG_GALLONS))
            ->when($request->input('flag') === 'unbilled', fn ($q) => $q->where('l.billing_status', 'like', 'No%'))
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('l.plate', 'like', "%$s%")->orWhere('v.name', 'like', "%$s%")->orWhere('l.station', 'like', "%$s%")
                ->orWhere('l.city', 'like', "%$s%")->orWhere('l.dispatch_note', 'like', "%$s%")->orWhere('l.invoice', 'like', "%$s%")));
        $total = (clone $q)->count();
        $sum = (clone $q)->selectRaw('coalesce(sum(l.gallons),0) gallons, coalesce(sum(l.amount),0) amount')->first();
        $limit = max(1, min(500, (int) $request->input('limit', 50)));
        $rows = $q->orderBy('l.'.$field, $dir)->orderByDesc('l.id')->forPage(max(1, (int) $request->input('page', 1)), $limit)
            ->get(['l.id', 'l.loaded_at', 'l.plate', 'v.name as bus', 'l.city', 'l.station', 'l.product', 'l.gallons', 'l.unit_price', 'l.amount',
                'l.dispatch_note', 'l.invoice', 'l.billing_status', 'l.cost_center', 'l.odometer', 'l.trips']);
        $vehicles = DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')
            ->whereIn('id', DB::table('transport_fuel_loads')->where('company_id', $cid)->whereNotNull('vehicle_id')->select('vehicle_id'))->orderBy('name')->get(['id', 'name', 'plate_number']);

        return response()->json(['rows' => $rows, 'totalRows' => $total, 'sum' => $sum, 'vehicles' => $vehicles]);
    }

    public function file(Request $request, int $id)
    {
        $cid = $this->company($request);
        $i = DB::table('transport_fuel_imports')->where('company_id', $cid)->where('id', $id)->first();
        abort_unless($i && CompanyFiles::owns($i->file, $cid, 'transport/fuel'), 404);

        return CompanyFiles::download($i->file, $i->original_name);
    }

    public function destroy(Request $request, int $id)
    {
        $cid = $this->company($request);
        abort_unless(DB::table('transport_fuel_imports')->where('company_id', $cid)->where('id', $id)->exists(), 404);
        RepsolFuelImport::remove($cid, $id);

        return response()->json(['ok' => true]);
    }

    public function allocate(Request $request)
    {
        $cid = $this->company($request);
        RepsolFuelImport::relinkPlates($cid);

        return response()->json(TransportFuel::allocate($cid));
    }

    public function board(Request $request)
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), 'transport_profit'), 403, __('You do not have permission for this.'));
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $to = min($request->input('to') ?: now()->toDateString(), now()->toDateString());
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();

        return response()->json(TransportFuelBoard::compute($cid, $from, $to, $this->warehouseScopeIds()));
    }
}
