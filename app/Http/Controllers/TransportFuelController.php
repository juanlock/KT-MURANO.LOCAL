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

    /** Who may see the fleet board's fuel (Flota tab); [company id, shows money]. */
    private function fleetCompany(Request $request): array
    {
        $user = $request->user('api');
        abort_unless(collect(['transport_fleet_board', 'transport_monitor', 'transport_profit', 'transport_manage'])->contains(fn ($p) => HelpdeskAccess::can($user, $p)), 403, __('You do not have permission for this.'));
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, __('Pick a company in the header first.'));

        return [$cid, HelpdeskAccess::can($user, 'transport_profit')];
    }

    /** The pilots of some departures: trip id => [names]. */
    private static function pilotsOf(array $tripIds): array
    {
        $out = [];
        foreach (DB::table('transport_trip_crew as c')->join('employees as e', 'e.id', '=', 'c.employee_id')->whereIn('c.trip_id', $tripIds ?: [0])
            ->whereIn('c.role', ['pilot', 'copilot', 'driver'])->get(['c.trip_id', 'e.firstname', 'e.lastname']) as $c) {
            $out[$c->trip_id][] = trim($c->firstname.' '.$c->lastname);
        }

        return $out;
    }

    /**
     * Flota tab (2026-11-30): per bus, the last N days' Repsol loads (count, gallons, soles) and its drivers (the pilots of its
     * departures). GET transport/fuel/fleet?days=30
     */
    public function fleet(Request $request)
    {
        [$cid, $money] = $this->fleetCompany($request);
        $since = now()->subDays(max(1, min(366, (int) $request->input('days', 30))))->startOfDay();
        $loads = DB::table('transport_fuel_loads')->where('company_id', $cid)->whereNotNull('vehicle_id')->where('loaded_at', '>=', $since)
            ->groupBy('vehicle_id')->selectRaw('vehicle_id, count(*) n, sum(gallons) gal, sum(amount) amount, max(loaded_at) last')->get()->keyBy('vehicle_id');
        $trips = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->where('status', '<>', 'cancelled')
            ->where('departure_at', '>=', $since)->get(['id', 'vehicle_id']);
        $pilots = self::pilotsOf($trips->pluck('id')->all());
        $out = [];
        foreach ($trips->groupBy('vehicle_id') as $vid => $g) {
            $names = collect($g)->flatMap(fn ($t) => $pilots[$t->id] ?? [])->countBy()->sortDesc();
            $out[$vid] = ['drivers' => $names->keys()->values()->all(), 'drivers_n' => $names->count()];
        }
        foreach ($loads as $vid => $l) {
            $out[$vid] = ($out[$vid] ?? ['drivers' => [], 'drivers_n' => 0]) + ['loads' => (int) $l->n, 'gallons' => round((float) $l->gal, 1),
                'amount' => $money ? round((float) $l->amount, 2) : null, 'last_load' => $l->last];
        }

        return response()->json(['since' => $since->toDateString(), 'money' => $money, 'buses' => $out,
            'has_loads' => DB::table('transport_fuel_loads')->where('company_id', $cid)->exists()]);
    }

    /**
     * One bus's Repsol loads (Flota -> click on a bus): each load with its station, who served it, QR / card, odometer and the
     * driver (Repsol's, else the pilots of the departures it fed); cards with the km run, km per gallon and the odometer.
     * GET transport/fuel/vehicle/{id}?days=30
     */
    public function vehicle(Request $request, int $id)
    {
        [$cid, $money] = $this->fleetCompany($request);
        $bus = DB::table('vehicles')->where('company_id', $cid)->where('id', $id)->first(['id', 'name', 'plate_number', 'model', 'seats', 'odometer']);
        abort_unless($bus, 404);
        $since = now()->subDays(max(1, min(366, (int) $request->input('days', 30))))->startOfDay();
        $loads = DB::table('transport_fuel_loads')->where('company_id', $cid)->where('vehicle_id', $id)->where('loaded_at', '>=', $since)->orderBy('loaded_at')
            ->get(['id', 'loaded_at', 'city', 'station', 'station_type', 'product', 'gallons', 'unit_price', 'amount', 'dispatch_note', 'invoice', 'billing_status',
                'seller', 'identification', 'channel', 'odometer', 'driver', 'trips', 'card']);
        $next = DB::table('transport_fuel_loads')->where('company_id', $cid)->where('vehicle_id', $id)->where('loaded_at', '>', $loads->last()->loaded_at ?? now())->min('loaded_at');
        $trips = DB::table('transport_trips as t')->leftJoin('transport_routes as r', 'r.id', '=', 't.route_id')
            ->leftJoin('transport_locations as o', 'o.id', '=', 'r.origin_id')->leftJoin('transport_locations as d', 'd.id', '=', 'r.destination_id')
            ->where('t.company_id', $cid)->where('t.vehicle_id', $id)->whereNull('t.deleted_at')->where('t.status', '<>', 'cancelled')
            ->where('t.departure_at', '>=', $since->copy()->subHours(3))->orderBy('t.departure_at')
            ->get(['t.id', 't.departure_at', 't.fuel_validated', 't.fuel_validated_gal', 'r.distance_km', 'o.name as origin', 'd.name as destination']);
        $pilots = self::pilotsOf($trips->pluck('id')->all());
        $rows = [];
        $list = $loads->values();
        foreach ($list as $i => $l) {
            $start = date('Y-m-d H:i:s', strtotime($l->loaded_at) - 3 * 3600);
            $endAt = $list[$i + 1]->loaded_at ?? $next ?? date('Y-m-d H:i:s', strtotime($l->loaded_at) + 4 * 86400);
            $end = date('Y-m-d H:i:s', strtotime($endAt) - 3 * 3600);
            $fed = $trips->filter(fn ($t) => $t->departure_at >= $start && $t->departure_at < $end)->values();
            $prev = $list[$i - 1] ?? null;
            $hours = $prev ? round((strtotime($l->loaded_at) - strtotime($prev->loaded_at)) / 3600, 1) : null;
            $why = array_values(array_filter([
                $hours !== null && $hours < TransportFuelBoard::CLOSE_HOURS ? 'close' : null,
                (float) $l->gallons > TransportFuelBoard::BIG_GALLONS ? 'big' : null,
                $l->trips !== null && (int) $l->trips === 0 && strtotime($l->loaded_at) < time() - 2 * 86400 ? 'idle' : null,
            ]));
            $drivers = trim((string) $l->driver) !== '' ? [trim($l->driver)] : $fed->flatMap(fn ($t) => $pilots[$t->id] ?? [])->unique()->values()->all();
            $rows[] = ['id' => $l->id, 'at' => $l->loaded_at, 'city' => $l->city, 'station' => $l->station, 'station_type' => $l->station_type, 'product' => $l->product,
                'gallons' => round((float) $l->gallons, 3), 'unit_price' => $money ? (float) $l->unit_price : null, 'amount' => $money ? round((float) $l->amount, 2) : null,
                'dispatch_note' => $l->dispatch_note, 'invoice' => $l->invoice, 'billing_status' => $l->billing_status, 'seller' => $l->seller,
                'identification' => $l->identification, 'channel' => $l->channel, 'odometer' => $l->odometer !== null ? (float) $l->odometer : null,
                'driver_from' => trim((string) $l->driver) !== '' ? 'repsol' : ($drivers ? 'trips' : null), 'drivers' => $drivers,
                'trips' => $fed->map(fn ($t) => ['at' => $t->departure_at, 'route' => trim($t->origin.' → '.$t->destination), 'km' => $t->distance_km !== null ? (float) $t->distance_km : null])->all(),
                'hours' => $hours, 'why' => $why];
        }
        // Cards: km run (the routes' km of its departures in the period), km per gallon, the odometer Repsol recorded.
        $inP = $trips->filter(fn ($t) => $t->departure_at >= $since->toDateTimeString());
        $kmRun = (float) $inP->sum(fn ($t) => (float) $t->distance_km);
        $val = $inP->whereNotNull('fuel_validated_gal');
        $galVal = (float) $val->sum('fuel_validated_gal');
        $kmVal = (float) $val->sum(fn ($t) => (float) $t->distance_km);
        // The odometer readings that make sense: growing, and not a typing slip (no jump over 6,000 km between two loads:
        // a round trip is ~1,540 km, a load may be missing).
        $odo = $loads->pluck('odometer')->filter(fn ($v) => $v !== null && $v > 1)->values();
        $clean = [];
        foreach ($odo as $v) {
            $last = end($clean);
            if ($last === false || ($v > $last && $v - $last < 6000)) {
                $clean[] = (float) $v;
            }
        }
        $odoKm = count($clean) > 1 ? end($clean) - $clean[0] : null;

        return response()->json([
            'bus' => $bus, 'since' => $since->toDateString(), 'money' => $money, 'rows' => array_reverse($rows),
            'cards' => [
                'loads' => $loads->count(), 'gallons' => round((float) $loads->sum('gallons'), 1), 'amount' => $money ? round((float) $loads->sum('amount'), 2) : null,
                'trips' => $inP->count(), 'km_run' => round($kmRun), 'km_gal' => $galVal > 0 ? round($kmVal / $galVal, 2) : null,
                'per_km' => $money && $kmVal > 0 ? round((float) $val->sum('fuel_validated') / $kmVal, 2) : null,
                'odo_last' => $clean ? end($clean) : null, 'odo_km' => $odoKm, 'odo_ok' => count($clean), 'odo_total' => $loads->count(),
                'qr' => $loads->where('identification', 'QR')->count(), 'manual' => $loads->where('channel', 'Manual')->count(),
                'drivers_known' => collect($rows)->filter(fn ($r) => $r['drivers'])->count(),
                'anomalies' => collect($rows)->filter(fn ($r) => $r['why'])->count(),
            ],
        ]);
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
