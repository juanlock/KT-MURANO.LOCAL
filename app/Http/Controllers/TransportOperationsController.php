<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToCompany;
use App\Services\Helpdesk\HelpdeskAccess;
use App\Services\TransportClaims;
use App\Services\TransportDepartures;
use App\Services\TransportIndicators;
use App\Services\TransportParcelAssign;
use App\Services\TransportParcelSale;
use App\Services\TransportProfit;
use App\Support\CompanyNames;
use App\Support\ModuleFlags;
use App\Support\TransportLegs;
use App\Traits\ScopesWarehouseAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transport's daily work (2026-11-04): the agency supervisor's departures (run, cancel or
 * reschedule a trip), parcels with their box measures against the bus's cargo limit,
 * tolls, and each trip's profit. Each user works on the trips that leave from their
 * locations (warehouseScopeIds; a Manager has all of them).
 * Permissions: transport_supervise, transport_parcels, transport_tolls, transport_profit.
 *
 *  GET  transport/today?date&warehouse_id      the day's departures of the agency
 *  POST transport/trips/{id}/decision          {action: confirm|cancel|reschedule, note, departure_at}
 *  GET  transport/trips/{id}/manifest          passengers and parcels of a trip
 *  GET|POST transport/parcels, PUT transport/parcels/{id}, POST transport/parcels/{id}/status
 *  GET  transport/parcels/meta                 agencies, prices per m³, estimate: the system picks the bus
 *  GET|POST transport/tolls, DELETE transport/tolls/{id}
 *  GET  transport/profit?from&to               TransportProfit
 *  GET  transport/indicators?from&to           TransportIndicators: profitability and risks, for charts
 *  GET  transport/departures?date&agency_id      TransportDepartures: the client's daily report, per agency
 *  GET  transport/claims?from&to               TransportClaims: the complaints book, counts only (needs Forms)
 *  GET  transport/contacts?from&to             TransportContacts: the website's contact messages (Contáctenos board)
 */
class TransportOperationsController extends Controller
{
    use ScopesToCompany, ScopesWarehouseAccess;

    public const PARCEL_STATUSES = ['received', 'on_board', 'delivered', 'cancelled'];

    /** Cargo type => the price per m³ multiplied (Turismo's two prices, 2026-11-04: boxes S/ 238 per m³, a television about S/ 875). */
    public const CARGO_TYPES = ['general' => 1.0, 'fragile' => 3.7];

    private function allow(Request $request, string ...$perms): void
    {
        $user = $request->user('api');
        foreach ($perms as $perm) {
            if (HelpdeskAccess::can($user, $perm)) {
                return;
            }
        }
        abort(403, __('You do not have permission for this.'));
    }

    /** The acting company (never AdminSystem), module on. */
    private function company(Request $request): int
    {
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, 'Pick a company in the header first.');
        ModuleFlags::abortUnlessEnabled($cid, 'transport');

        return $cid;
    }

    /** A trip of the company that leaves from one of the user's locations (404 otherwise). */
    private function ownTrip(int $id, int $cid): object
    {
        $scope = $this->warehouseScopeIds();
        $trip = DB::table('transport_trips as t')->join('transport_routes as r', 'r.id', '=', 't.route_id')
            ->join('transport_locations as o', 'o.id', '=', 'r.origin_id')
            ->where('t.id', $id)->where('t.company_id', $cid)->whereNull('t.deleted_at')
            ->when($scope !== null, fn ($q) => $this->onUsersPath($q, $scope))
            ->first(['t.*', 'o.warehouse_id as origin_warehouse', 'r.duration_min']);
        abort_unless($trip, 404);

        return $trip;
    }

    /** Trips of the company with route / bus names, from the user's locations. */
    private function tripQuery(int $cid)
    {
        $scope = $this->warehouseScopeIds();

        return DB::table('transport_trips as t')->join('transport_routes as r', 'r.id', '=', 't.route_id')
            ->join('transport_locations as o', 'o.id', '=', 'r.origin_id')->join('transport_locations as d', 'd.id', '=', 'r.destination_id')
            ->leftJoin('vehicles as v', 'v.id', '=', 't.vehicle_id')
            ->where('t.company_id', $cid)->whereNull('t.deleted_at')
            ->when($scope !== null, fn ($q) => $this->onUsersPath($q, $scope));
    }

    /** Trips that leave from or stop at one of the user's locations. */
    private function onUsersPath($q, array $scope)
    {
        return $q->where(fn ($w) => $w->whereIn('o.warehouse_id', $scope)->orWhereExists(fn ($e) => $e->from('transport_route_stops as s')
            ->join('transport_locations as l', 'l.id', '=', 's.location_id')->whereColumn('s.route_id', 't.route_id')->whereIn('l.warehouse_id', $scope)));
    }

    /** Where this user works on the route: the first place on its path among their locations (else the origin). */
    private function userStop(int $routeId): array
    {
        $path = TransportLegs::path($routeId);
        $scope = $this->warehouseScopeIds();
        if ($scope !== null) {
            $own = DB::table('transport_locations')->whereIn('id', array_column($path, 'location_id'))->whereIn('warehouse_id', $scope)->pluck('id')->map(fn ($v) => (int) $v)->all();
            foreach ($path as $stop) {
                if (in_array($stop['location_id'], $own, true)) {
                    return $stop;
                }
            }
        }

        return $path[0];
    }

    private const TRIP_COLUMNS = ['t.id', 't.route_id', 't.vehicle_id', 't.departure_at', 't.arrival_at', 't.status', 't.confirmed_at', 'r.parcel_rate_m3', 'o.name as origin', 'd.name as destination',
        'o.warehouse_id as origin_warehouse', 'v.name as vehicle', 'v.plate_number', 'v.seats', 'v.cargo_volume_m3', 'v.cargo_weight_kg'];

    /** [trip id => parcels, volume, weight] of the parcels a trip carries. */
    private function cargo(array $tripIds): array
    {
        return DB::table('transport_parcels')->whereIn('trip_id', $tripIds)->whereNull('deleted_at')->where('status', '!=', 'cancelled')
            ->selectRaw('trip_id, COUNT(*) n, SUM(volume_m3) volume, SUM(weight_kg) weight')->groupBy('trip_id')->get()->keyBy('trip_id')->all();
    }

    // ------------------------------------------------------------------ the day's departures

    public function today(Request $request)
    {
        $this->allow($request, 'transport_supervise');
        $cid = $this->company($request);
        $date = $request->input('date') ?: now()->toDateString();
        $q = $this->tripQuery($cid)->whereDate('t.departure_at', $date)
            ->when($request->filled('warehouse_id'), fn ($x) => $x->where('o.warehouse_id', (int) $request->input('warehouse_id')));
        $trips = $q->orderBy('t.departure_at')->get(self::TRIP_COLUMNS);
        $ids = $trips->pluck('id')->all();
        $scopeIds = $this->warehouseScopeIds();
        $sold = DB::table('transport_tickets')->whereIn('trip_id', $ids)->selectRaw('trip_id, COUNT(*) n')->groupBy('trip_id')->pluck('n', 'trip_id');
        $cargo = $this->cargo($ids);
        $tolls = DB::table('transport_tolls')->whereIn('trip_id', $ids)->whereNull('deleted_at')->selectRaw('trip_id, SUM(amount) s')->groupBy('trip_id')->pluck('s', 'trip_id');
        $crew = DB::table('transport_trip_crew as c')->join('employees as e', 'e.id', '=', 'c.employee_id')->whereIn('c.trip_id', $ids)
            ->orderBy('c.role')->get(['c.trip_id', 'c.role', 'e.firstname', 'e.lastname'])->groupBy('trip_id');
        $last = DB::table('transport_trip_decisions as x')->leftJoin('users as u', 'u.id', '=', 'x.user_id')->whereIn('x.trip_id', $ids)->orderBy('x.id')
            ->get(['x.trip_id', 'x.action', 'x.note', 'x.created_at', 'u.username'])->keyBy('trip_id');

        $scope = $this->warehouseScopeIds();
        $agencies = DB::table('transport_locations')->where('company_id', $cid)->whereNull('deleted_at')->where('kind', 'agency')->whereNotNull('warehouse_id')
            ->when($scope !== null, fn ($x) => $x->whereIn('warehouse_id', $scope))->tap(fn ($q) => \App\Support\TransportAgencies::lineOrder($q))->get(['name', 'warehouse_id']);

        return response()->json([
            'date' => $date,
            'agencies' => $agencies,
            'trips' => $trips->map(fn ($t) => [
                'id' => (int) $t->id, 'route' => $t->origin.' → '.$t->destination, 'arrival_at' => $t->arrival_at,
                // The time it leaves from this user's agency (a stop, on a longer route).
                'departure_at' => Carbon::parse($t->departure_at)->addMinutes($this->userStop((int) $t->route_id)['minutes'])->format('Y-m-d H:i:s'),
                'can_decide' => $scopeIds === null || in_array((int) $t->origin_warehouse, array_map('intval', $scopeIds), true),
                'status' => $t->status, 'confirmed' => (bool) $t->confirmed_at, 'vehicle' => trim(($t->vehicle ?? '').' '.($t->plate_number ? '('.$t->plate_number.')' : '')),
                'seats' => $t->seats ? (int) $t->seats : null, 'sold' => (int) ($sold[$t->id] ?? 0),
                'parcels' => (int) ($cargo[$t->id]->n ?? 0), 'cargo_volume' => round((float) ($cargo[$t->id]->volume ?? 0), 2), 'cargo_limit' => $t->cargo_volume_m3 !== null ? (float) $t->cargo_volume_m3 : null,
                'tolls' => round((float) ($tolls[$t->id] ?? 0), 2),
                'crew' => collect($crew[$t->id] ?? [])->map(fn ($c) => ['role' => $c->role, 'name' => trim($c->firstname.' '.$c->lastname)])->values(),
                'last_decision' => isset($last[$t->id]) ? ['action' => $last[$t->id]->action, 'note' => $last[$t->id]->note, 'by' => $last[$t->id]->username, 'at' => $last[$t->id]->created_at] : null,
            ])->values(),
        ]);
    }

    /**
     * The supervisor's call on a scheduled trip, one transaction and on record. Reschedule keeps the
     * tickets on the trip at its new time; cancel answers who is affected, for the agency to
     * attend (user's OK, 2026-11-04: no automatic refund, no email).
     */
    public function decision(Request $request, int $id)
    {
        $this->allow($request, 'transport_supervise');
        $cid = $this->company($request);
        $v = $request->validate([
            'action' => 'required|in:confirm,cancel,reschedule',
            'note' => 'nullable|string|max:500',
            'departure_at' => 'required_if:action,reschedule|nullable|date',
        ]);
        if ($v['action'] !== 'confirm' && trim((string) ($v['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'Write the reason.']);
        }
        $trip = $this->ownTrip($id, $cid);
        abort_unless($trip->status === 'scheduled', 422, 'Only a scheduled trip can be decided.');
        // The agency it leaves from decides; a stop along the way only sells on it.
        $scope = $this->warehouseScopeIds();
        abort_if($scope !== null && ! in_array((int) $trip->origin_warehouse, array_map('intval', $scope), true), 403, 'Only the agency this trip leaves from can decide.');

        $set = ['updated_at' => now()];
        $new = null;
        if ($v['action'] === 'confirm') {
            $set += ['confirmed_at' => now(), 'confirmed_by' => $request->user('api')->id];
        } elseif ($v['action'] === 'cancel') {
            $set += ['status' => 'cancelled'];
        } else {
            $new = Carbon::parse($v['departure_at']);
            if ($new->isPast()) {
                throw ValidationException::withMessages(['departure_at' => 'The new departure must be in the future.']);
            }
            $minutes = $trip->arrival_at ? Carbon::parse($trip->departure_at)->diffInMinutes(Carbon::parse($trip->arrival_at)) : (int) ($trip->duration_min ?: 240);
            $arrival = $new->copy()->addMinutes($minutes);
            $this->checkFree($cid, $trip, $new, $arrival);
            $set += ['departure_at' => $new, 'arrival_at' => $arrival, 'confirmed_at' => null, 'confirmed_by' => null];
        }
        DB::transaction(function () use ($id, $cid, $set, $v, $trip, $new, $request) {
            DB::table('transport_trips')->where('id', $id)->update($set);
            DB::table('transport_trip_decisions')->insert([
                'company_id' => $cid, 'trip_id' => $id, 'action' => $v['action'], 'note' => isset($v['note']) ? strip_tags($v['note']) : null,
                'old_departure_at' => $trip->departure_at, 'new_departure_at' => $new, 'user_id' => $request->user('api')->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        // A cancelled bus's parcels go on the next one with room.
        $affected = $v['action'] === 'cancel' ? $this->people($id) : null;
        if ($v['action'] === 'cancel') {
            TransportParcelAssign::releaseTrip($id);
        }

        return response()->json(['success' => true, 'affected' => $affected]);
    }

    /** Neither the bus nor a crew member may be on another trip at the new time. */
    private function checkFree(int $cid, object $trip, Carbon $from, Carbon $to): void
    {
        $overlap = fn ($q) => $q->where('t.company_id', $cid)->whereNull('t.deleted_at')->where('t.status', '!=', 'cancelled')->where('t.id', '!=', $trip->id)
            ->where('t.departure_at', '<', $to)
            ->whereRaw('COALESCE(t.arrival_at, DATE_ADD(t.departure_at, INTERVAL COALESCE((select duration_min from transport_routes where id = t.route_id), 240) MINUTE)) > ?', [$from]);
        if (DB::table('transport_trips as t')->where($overlap)->where('t.vehicle_id', $trip->vehicle_id)->exists()) {
            throw ValidationException::withMessages(['departure_at' => 'The bus is on another trip at that time.']);
        }
        $crew = DB::table('transport_trip_crew')->where('trip_id', $trip->id)->pluck('employee_id');
        $busy = DB::table('transport_trips as t')->join('transport_trip_crew as c', 'c.trip_id', '=', 't.id')->where($overlap)->whereIn('c.employee_id', $crew)
            ->join('employees as e', 'e.id', '=', 'c.employee_id')->get(['e.firstname', 'e.lastname']);
        if ($busy->isNotEmpty()) {
            throw ValidationException::withMessages(['departure_at' => 'Crew on another trip at that time: '.$busy->map(fn ($e) => trim($e->firstname.' '.$e->lastname))->unique()->implode(', ').'.']);
        }
    }

    public function manifest(Request $request, int $id)
    {
        $this->allow($request, 'transport_supervise');
        $cid = $this->company($request);
        $this->ownTrip($id, $cid);

        return response()->json($this->people($id));
    }

    private function people(int $tripId): array
    {
        return [
            'passengers' => DB::table('transport_tickets')->where('trip_id', $tripId)->orderBy('last_name')
                ->get(['id', 'doc_type', 'dni', 'first_name', 'last_name', 'passenger_type', 'luggage', 'sale_id', 'seat_number', 'is_vip', 'code', 'boarded_at']),
            'parcels' => DB::table('transport_parcels')->where('trip_id', $tripId)->whereNull('deleted_at')->where('status', '!=', 'cancelled')->orderBy('id')
                ->get(['id', 'number', 'sender_name', 'sender_phone', 'receiver_name', 'receiver_phone', 'description', 'volume_m3', 'weight_kg', 'status']),
        ];
    }

    // ------------------------------------------------------------------ parcels

    public function parcels(Request $request)
    {
        $this->allow($request, 'transport_parcels');
        $cid = $this->listCompanyId($request);
        $scope = $this->warehouseScopeIds();
        // Without a bus yet it is still a parcel: the trip's data is optional. The agency that received it and the one it goes to see it.
        $q = DB::table('transport_parcels as p')->leftJoin('transport_trips as t', 't.id', '=', 'p.trip_id')->leftJoin('vehicles as v', 'v.id', '=', 't.vehicle_id')
            ->leftJoin('transport_locations as a', 'a.id', '=', 'p.from_location_id')->leftJoin('transport_locations as b', 'b.id', '=', 'p.to_location_id')
            ->whereNull('p.deleted_at')
            ->when($cid !== null, fn ($x) => $x->where('p.company_id', $cid))
            ->when($scope !== null, fn ($x) => $x->where(fn ($w) => $w->whereIn('p.warehouse_id', $scope)->orWhereIn('b.warehouse_id', $scope)));
        if ($request->filled('status')) {
            $q->where('p.status', $request->input('status'));
        }
        if ($request->boolean('waiting')) {
            $q->whereNull('p.trip_id')->where('p.status', 'received');
        }
        if ($request->filled('from')) {
            $q->whereDate('p.received_on', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $q->whereDate('p.received_on', '<=', $request->input('to'));
        }
        if ($request->filled('search')) {
            $s = '%'.trim((string) $request->input('search')).'%';
            $q->where(fn ($x) => $x->where('p.number', 'like', $s)->orWhere('p.sender_name', 'like', $s)->orWhere('p.receiver_name', 'like', $s));
        }
        $total = (clone $q)->count();
        $per = max(5, min(200, (int) $request->input('limit', 20)));
        $rows = $q->orderByDesc('p.id')->forPage(max(1, (int) $request->input('page', 1)), $per)
            ->get(['p.*', 't.departure_at', 'v.name as vehicle', 'a.name as from_name', 'b.name as to_name'])
            ->map(fn ($p) => (array) $p)->all();

        return response()->json(['parcels' => CompanyNames::attach($rows), 'totalRows' => $total]);
    }

    /** What the parcel form needs: where from (the user's agencies), where to, the prices per m³, the estimate. */
    public function parcelMeta(Request $request)
    {
        $this->allow($request, 'transport_parcels');
        $cid = $this->company($request);
        $scope = $this->warehouseScopeIds();
        $agencies = DB::table('transport_locations')->where('company_id', $cid)->whereNull('deleted_at')->where('kind', 'agency')->where('active', 1)->tap(fn ($q) => \App\Support\TransportAgencies::lineOrder($q))->get(['id', 'name', 'warehouse_id']);
        $rates = [];
        foreach (DB::table('transport_routes')->where('company_id', $cid)->whereNull('deleted_at')->whereNotNull('parcel_rate_m3')->get(['origin_id', 'destination_id', 'parcel_rate_m3']) as $r) {
            $rates[$r->origin_id.'-'.$r->destination_id] = (float) $r->parcel_rate_m3;
        }

        return response()->json([
            'origins' => $agencies->filter(fn ($a) => $scope === null || in_array((int) $a->warehouse_id, array_map('intval', $scope), true))->map(fn ($a) => ['id' => (int) $a->id, 'name' => $a->name])->values(),
            'destinations' => $agencies->map(fn ($a) => ['id' => (int) $a->id, 'name' => $a->name])->values(),
            'rates' => (object) $rates, 'cargo_factors' => self::CARGO_TYPES, 'eta_days' => TransportParcelAssign::ETA_DAYS,
            'payment_methods' => DB::table('payment_methods')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Who registers doesn't choose the departure (user's rule, 2026-11-04): date, destination and measures; the system
     * puts it on the first bus with room, and with none yet it waits (transport:assign-parcels).
     */
    public function saveParcel(Request $request, ?int $id = null)
    {
        $this->allow($request, 'transport_parcels');
        $cid = $this->company($request);
        $v = $request->validate([
            'received_on' => 'required|date', 'from_location_id' => 'required|integer', 'to_location_id' => 'required|integer|different:from_location_id',
            'sender_name' => 'required|string|max:120', 'sender_phone' => 'nullable|string|max:40',
            'receiver_name' => 'required|string|max:120', 'receiver_phone' => 'nullable|string|max:40', 'description' => 'nullable|string|max:190',
            'cargo_type' => 'required|in:'.implode(',', array_keys(self::CARGO_TYPES)),
            'payment' => 'required|in:paid,collect', 'payment_method_id' => 'nullable|integer',
            'pieces' => 'required|integer|min:1|max:999', 'length_cm' => 'required|numeric|min:0.1|max:100000', 'width_cm' => 'required|numeric|min:0.1|max:100000',
            'height_cm' => 'required|numeric|min:0.1|max:100000', 'weight_kg' => 'nullable|numeric|min:0|max:1000000', 'price' => 'required|numeric|min:0|max:10000000',
        ]);
        $volume = round((float) $v['length_cm'] * (float) $v['width_cm'] * (float) $v['height_cm'] * (int) $v['pieces'] / 1000000, 4);
        $weight = (float) ($v['weight_kg'] ?? 0);
        $scope = $this->warehouseScopeIds();
        $from = DB::table('transport_locations')->where('id', $v['from_location_id'])->where('company_id', $cid)->whereNull('deleted_at')->first(['id', 'warehouse_id']);
        abort_unless($from, 422, 'Choose an origin agency of the company.');
        abort_if($scope !== null && ! in_array((int) $from->warehouse_id, array_map('intval', $scope), true), 403, 'You register parcels at your own agency.');
        abort_unless(DB::table('transport_locations')->where('id', $v['to_location_id'])->where('company_id', $cid)->whereNull('deleted_at')->exists(), 422, 'Choose a destination agency of the company.');
        if (! TransportLegs::routesPassing($cid, (int) $v['from_location_id'], (int) $v['to_location_id'])) {
            throw ValidationException::withMessages(['to_location_id' => 'No route goes from here to that destination.']);
        }
        // It waits for a bus with room, but a box no bus can carry would wait forever.
        if (TransportParcelAssign::neverFits($cid, $volume, $weight)) {
            throw ValidationException::withMessages(['length_cm' => sprintf('It does not fit in any bus: this parcel measures %.2f m³ and weighs %.1f kg.', $volume, $weight)]);
        }
        [$etaFrom, $etaTo] = TransportParcelAssign::eta($v['received_on']);

        $saved = DB::transaction(function () use ($v, $id, $cid, $volume, $weight, $from, $etaFrom, $etaTo, $request) {
            $set = ['received_on' => $v['received_on'], 'eta_from' => $etaFrom, 'eta_to' => $etaTo, 'warehouse_id' => $from->warehouse_id, 'from_location_id' => $v['from_location_id'], 'to_location_id' => $v['to_location_id'],
                'cargo_type' => $v['cargo_type'], 'payment' => $v['payment'], 'sender_name' => strip_tags($v['sender_name']), 'sender_phone' => isset($v['sender_phone']) ? strip_tags($v['sender_phone']) : null,
                'receiver_name' => strip_tags($v['receiver_name']), 'receiver_phone' => isset($v['receiver_phone']) ? strip_tags($v['receiver_phone']) : null,
                'description' => isset($v['description']) ? strip_tags($v['description']) : null, 'pieces' => $v['pieces'], 'length_cm' => $v['length_cm'], 'width_cm' => $v['width_cm'],
                'height_cm' => $v['height_cm'], 'weight_kg' => $weight, 'volume_m3' => $volume, 'price' => $v['price'], 'trip_id' => null, 'updated_at' => now()];
            if ($id) {
                $old = DB::table('transport_parcels')->where('id', $id)->where('company_id', $cid)->whereNull('deleted_at')->first();
                abort_unless($old, 404);
                abort_unless($old->status === 'received', 422, 'Only a parcel still at the agency can be changed.');
                DB::table('transport_parcels')->where('id', $id)->update($set);
                if ($old->sale_id) {
                    TransportParcelSale::reprice((int) $old->sale_id, (float) $v['price']);
                }
                TransportParcelAssign::assign(DB::table('transport_parcels')->where('id', $id)->first());

                return $id;
            }
            $newId = DB::table('transport_parcels')->insertGetId($set + ['company_id' => $cid, 'number' => '', 'status' => 'received', 'created_by' => $request->user('api')->id, 'created_at' => now()]);
            $count = DB::table('transport_parcels')->where('company_id', $cid)->where('id', '<=', $newId)->count();
            DB::table('transport_parcels')->where('id', $newId)->update(['number' => 'ENC-'.str_pad((string) $count, 6, '0', STR_PAD_LEFT), 'tracking_token' => bin2hex(random_bytes(12))]);
            $parcel = DB::table('transport_parcels')->where('id', $newId)->first();
            $sale = TransportParcelSale::create($parcel, (int) $request->user('api')->id, isset($v['payment_method_id']) ? (int) $v['payment_method_id'] : null);
            DB::table('transport_parcels')->where('id', $newId)->update(['sale_id' => $sale->id]);
            DB::table('transport_parcel_events')->insert(['parcel_id' => $newId, 'status' => 'received', 'user_id' => $request->user('api')->id, 'created_at' => now()]);
            TransportParcelAssign::assign($parcel);

            return $newId;
        });

        return response()->json(['id' => $saved, 'volume_m3' => $volume, 'number' => DB::table('transport_parcels')->where('id', $saved)->value('number'), 'parcel' => $this->parcelForPrint($saved)]);
    }

    public function parcelStatus(Request $request, int $id)
    {
        $this->allow($request, 'transport_parcels');
        $cid = $this->company($request);
        $v = $request->validate(['status' => 'required|in:'.implode(',', self::PARCEL_STATUSES), 'delivered_to' => 'required_if:status,delivered|nullable|string|max:120', 'payment_method_id' => 'nullable|integer']);
        $parcel = DB::table('transport_parcels')->where('id', $id)->where('company_id', $cid)->whereNull('deleted_at')->first();
        abort_unless($parcel, 404);
        $scope = $this->warehouseScopeIds();
        // The agency that received it, or the one it goes to.
        $destination = (int) DB::table('transport_locations')->where('id', (int) $parcel->to_location_id)->value('warehouse_id');
        abort_if($scope !== null && ! array_intersect([(int) $parcel->warehouse_id, $destination], array_map('intval', $scope)), 404);
        abort_if(in_array($parcel->status, ['delivered', 'cancelled'], true), 422, 'This parcel is already closed.');
        abort_if($v['status'] === 'on_board' && ! $parcel->trip_id, 422, 'This parcel has no bus yet.');
        DB::transaction(function () use ($id, $v, $parcel, $request) {
            DB::table('transport_parcels')->where('id', $id)->update([
                'status' => $v['status'], 'updated_at' => now(),
                'delivered_to' => $v['status'] === 'delivered' ? strip_tags((string) $v['delivered_to']) : null,
                'delivered_at' => $v['status'] === 'delivered' ? now() : null,
            ]);
            DB::table('transport_parcel_events')->insert(['parcel_id' => $id, 'status' => $v['status'], 'user_id' => $request->user('api')->id, 'created_at' => now()]);
            if ($parcel->sale_id && $v['status'] === 'cancelled') {
                TransportParcelSale::cancel((int) $parcel->sale_id);
            }
            // The receiver pays on delivery.
            if ($parcel->sale_id && $v['status'] === 'delivered' && $parcel->payment === 'collect' && ($sale = \App\Models\Sale::whereNull('deleted_at')->find($parcel->sale_id))) {
                TransportParcelSale::pay($sale, (int) $request->user('api')->id, $request->filled('payment_method_id') ? (int) $request->input('payment_method_id') : null);
            }
        });

        return response()->json(['success' => true]);
    }

    /** What the guide prints. */
    private function parcelForPrint(int $id): array
    {
        $p = DB::table('transport_parcels as p')->leftJoin('transport_trips as t', 't.id', '=', 'p.trip_id')->leftJoin('transport_locations as a', 'a.id', '=', 'p.from_location_id')
            ->leftJoin('transport_locations as b', 'b.id', '=', 'p.to_location_id')->leftJoin('vehicles as v', 'v.id', '=', 't.vehicle_id')->where('p.id', $id)
            ->first(['p.*', 't.departure_at', 'a.name as from_name', 'b.name as to_name', 'v.name as vehicle']);
        $row = (array) $p;
        $row['tracking_url'] = $p && $p->tracking_token ? rtrim(\App\Support\PublicUrl::base((int) $p->company_id), '/').'/encomienda/'.$p->tracking_token : null;

        return $row;
    }

    public function parcelPrint(Request $request, int $id)
    {
        $this->allow($request, 'transport_parcels');
        $cid = $this->company($request);
        abort_unless(DB::table('transport_parcels')->where('id', $id)->where('company_id', $cid)->whereNull('deleted_at')->exists(), 404);
        // A parcel made before tracking gets its link when first printed.
        DB::table('transport_parcels')->where('id', $id)->whereNull('tracking_token')->update(['tracking_token' => bin2hex(random_bytes(12))]);

        return response()->json(['parcel' => $this->parcelForPrint($id)]);
    }

    // ------------------------------------------------------------------ boarding passes

    /** GET transport/tickets?sale_id= or ?trip_id= : the boarding passes to print. */
    public function tickets(Request $request)
    {
        $this->allow($request, 'Pos_view', 'transport_boarding', 'transport_supervise');
        $cid = $this->company($request);
        abort_unless($request->filled('sale_id') || $request->filled('trip_id') || $request->filled('id'), 422);
        $rows = DB::table('transport_tickets as x')->join('transport_trips as t', 't.id', '=', 'x.trip_id')->leftJoin('vehicles as v', 'v.id', '=', 't.vehicle_id')
            ->leftJoin('transport_locations as a', 'a.id', '=', 'x.from_location_id')->leftJoin('transport_locations as b', 'b.id', '=', 'x.to_location_id')->where('x.company_id', $cid)
            ->when($request->filled('sale_id'), fn ($q) => $q->where('x.sale_id', (int) $request->input('sale_id')))
            ->when($request->filled('trip_id'), fn ($q) => $q->where('x.trip_id', (int) $request->input('trip_id')))
            ->when($request->filled('id'), fn ($q) => $q->where('x.id', (int) $request->input('id')))
            ->orderBy('x.id')->limit(100)->get(['x.id', 'x.code', 'x.seat_number', 'x.is_vip', 'x.first_name', 'x.last_name', 'x.doc_type', 'x.dni', 'x.luggage', 'x.from_location_id', 't.route_id', 't.departure_at', 'a.name as from_name', 'b.name as to_name', 'v.name as vehicle', 'v.seats_lower']);

        return response()->json(['tickets' => $rows->map(function ($r) {
            $stop = collect(TransportLegs::path((int) $r->route_id))->firstWhere('location_id', (int) $r->from_location_id);

            return (array) $r + ['boards_at' => Carbon::parse($r->departure_at)->addMinutes($stop['minutes'] ?? 0)->format('Y-m-d H:i:s'),
                'floor' => $r->seat_number && $r->seats_lower ? ((int) $r->seat_number <= (int) $r->seats_lower ? 1 : 2) : null];
        })->values()]);
    }

    /** GET transport/boarding?date= : the day's trips here; with trip_id: its passengers. */
    public function boarding(Request $request)
    {
        $this->allow($request, 'transport_boarding', 'transport_supervise');
        $cid = $this->company($request);
        if ($request->filled('trip_id')) {
            $this->ownTrip((int) $request->input('trip_id'), $cid);
            $rows = DB::table('transport_tickets as x')->leftJoin('transport_locations as a', 'a.id', '=', 'x.from_location_id')->leftJoin('transport_locations as b', 'b.id', '=', 'x.to_location_id')
                ->where('x.trip_id', (int) $request->input('trip_id'))->orderBy('x.seat_number')
                ->get(['x.id', 'x.code', 'x.seat_number', 'x.is_vip', 'x.first_name', 'x.last_name', 'x.dni', 'x.boarded_at', 'a.name as from_name', 'b.name as to_name']);

            return response()->json(['passengers' => $rows]);
        }
        $date = $request->input('date') ?: now()->toDateString();
        $trips = $this->tripQuery($cid)->where('t.status', '!=', 'cancelled')->whereDate('t.departure_at', $date)->orderBy('t.departure_at')->get(self::TRIP_COLUMNS);

        return response()->json(['trips' => $trips->map(fn ($t) => ['id' => (int) $t->id, 'status' => $t->status, 'label' => substr((string) $t->departure_at, 11, 5).' · '.$t->origin.' → '.$t->destination.($t->vehicle ? ' · '.$t->vehicle : '')])->values()]);
    }

    /** POST transport/boarding {trip_id, code}: the QR of the boarding pass, read at the door. */
    public function board(Request $request)
    {
        $this->allow($request, 'transport_boarding', 'transport_supervise');
        $cid = $this->company($request);
        $v = $request->validate(['trip_id' => 'required|integer', 'code' => 'required|string|max:40']);
        $trip = $this->ownTrip((int) $v['trip_id'], $cid);
        abort_if($trip->status === 'cancelled', 422, 'This trip was cancelled.');
        $code = strtoupper(trim($v['code']));
        $ticket = DB::table('transport_tickets')->where('company_id', $cid)->where('code', $code)->first();
        if (! $ticket) {
            throw ValidationException::withMessages(['code' => 'That boarding pass does not exist.']);
        }
        if ((int) $ticket->trip_id !== (int) $trip->id) {
            throw ValidationException::withMessages(['code' => 'This boarding pass is for another trip.']);
        }
        if ($error = \App\Support\TransportTickets::board($ticket, (int) $request->user('api')->id)) {
            throw ValidationException::withMessages(['code' => $error]);
        }

        return response()->json(['success' => true, 'passenger' => trim($ticket->first_name.' '.$ticket->last_name), 'seat' => $ticket->seat_number, 'vip' => (bool) $ticket->is_vip]);
    }

    // ------------------------------------------------------------------ tolls

    public function tolls(Request $request)
    {
        $this->allow($request, 'transport_tolls');
        $cid = $this->listCompanyId($request);
        $scope = $this->warehouseScopeIds();
        $q = DB::table('transport_tolls as x')->join('transport_trips as t', 't.id', '=', 'x.trip_id')->join('transport_routes as r', 'r.id', '=', 't.route_id')
            ->join('transport_locations as o', 'o.id', '=', 'r.origin_id')->join('transport_locations as d', 'd.id', '=', 'r.destination_id')->leftJoin('vehicles as v', 'v.id', '=', 't.vehicle_id')
            ->whereNull('x.deleted_at')
            ->when($cid !== null, fn ($w) => $w->where('x.company_id', $cid))
            ->when($scope !== null, fn ($w) => $w->whereIn('o.warehouse_id', $scope))
            ->when($request->filled('trip_id'), fn ($w) => $w->where('x.trip_id', (int) $request->input('trip_id')));
        if ($request->filled('from')) {
            $q->whereDate('x.paid_on', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $q->whereDate('x.paid_on', '<=', $request->input('to'));
        }
        $total = (clone $q)->count();
        $sum = (float) (clone $q)->sum('x.amount');
        $per = max(5, min(200, (int) $request->input('limit', 20)));
        $rows = $q->orderByDesc('x.paid_on')->orderByDesc('x.id')->forPage(max(1, (int) $request->input('page', 1)), $per)
            ->get(['x.*', 't.departure_at', 'o.name as origin', 'd.name as destination', 'v.name as vehicle'])
            ->map(fn ($r) => (array) $r + ['route' => $r->origin.' → '.$r->destination])->all();

        return response()->json(['tolls' => CompanyNames::attach($rows), 'totalRows' => $total, 'sum' => round($sum, 2)]);
    }

    /** Recent and coming trips to hang a toll on. */
    public function tollTrips(Request $request)
    {
        $this->allow($request, 'transport_tolls');
        $cid = $this->company($request);
        $trips = $this->tripQuery($cid)->where('t.status', '!=', 'cancelled')
            ->whereBetween('t.departure_at', [now()->subDays(14)->startOfDay(), now()->addDays(2)->endOfDay()])
            ->orderByDesc('t.departure_at')->limit(150)->get(self::TRIP_COLUMNS);

        return response()->json(['trips' => $trips->map(fn ($t) => ['id' => (int) $t->id, 'route' => $t->origin.' → '.$t->destination, 'departure_at' => $t->departure_at, 'vehicle' => $t->vehicle])->values()]);
    }

    public function saveToll(Request $request)
    {
        $this->allow($request, 'transport_tolls');
        $cid = $this->company($request);
        $v = $request->validate(['trip_id' => 'required|integer', 'place' => 'required|string|max:120', 'amount' => 'required|numeric|min:0.01|max:1000000',
            'paid_on' => 'required|date', 'note' => 'nullable|string|max:255']);
        $this->ownTrip((int) $v['trip_id'], $cid);
        $id = DB::table('transport_tolls')->insertGetId(['company_id' => $cid, 'trip_id' => $v['trip_id'], 'place' => strip_tags($v['place']), 'amount' => $v['amount'], 'paid_on' => $v['paid_on'],
            'note' => isset($v['note']) ? strip_tags($v['note']) : null, 'created_by' => $request->user('api')->id, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['id' => $id]);
    }

    public function deleteToll(Request $request, int $id)
    {
        $this->allow($request, 'transport_tolls');
        $cid = $this->company($request);
        $row = DB::table('transport_tolls')->where('id', $id)->where('company_id', $cid)->whereNull('deleted_at')->first();
        abort_unless($row, 404);
        $this->ownTrip((int) $row->trip_id, $cid);
        DB::table('transport_tolls')->where('id', $id)->update(['deleted_at' => now()]);

        return response()->json(['success' => true]);
    }

    // ------------------------------------------------------------------ profit

    public function profit(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->input('to') ?: now()->toDateString();

        return response()->json(TransportProfit::compute($cid, $from, $to, $this->warehouseScopeIds()));
    }

    /**
     * GET transport/expenses/detail?kind&from&to (user, 2026-12-01: "en Por rubro, ver el origen de los costos en un modal"):
     * where a kind's amount comes from -- per route and per bus (departures, km, total), plus: tolls by place, the staff
     * list for the payroll, the buses' value for depreciation, the maintenance records.
     */
    public function expensesDetail(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999 || ! ModuleFlags::enabled($cid, 'transport'), 422);
        $kind = (string) $request->input('kind');
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = min($request->input('to') ?: now()->toDateString(), now()->toDateString());
        $p = \App\Services\TransportProfit::compute($cid, $from, $to, $this->warehouseScopeIds());
        $trips = collect($p['routes'])->flatMap(fn ($r) => $r['trips'])->where('result', '!=', 'pending');
        $keys = ['payroll' => ['payroll', 'staff'], 'other' => ['maintenance', 'agency', 'meals']][$kind] ?? [$kind];
        $amt = fn ($t) => array_sum(array_map(fn ($k) => (float) ($t['costs'][$k] ?? 0), $keys));
        $group = fn ($by) => $trips->groupBy($by)->map(fn ($g, $k) => ['name' => $k ?: '—', 'departures' => $g->count(), 'km' => round($g->sum('km')),
            'amount' => round($g->sum($amt), 2), 'per_departure' => $g->count() ? round($g->sum($amt) / $g->count(), 2) : 0]
            // Fuel (2026-12-21, the user: "si es calculado debes mencionarlo en las tablas"): beside the board's figure, how
            // much of it is calculated (per km / estimated) and Repsol's real loads of the same departures.
            + ($kind === 'fuel' ? ['calculated' => round($g->whereIn('fuel_src', ['per_km', 'estimated'])->sum($amt), 2),
                'repsol' => round($g->sum(fn ($t) => (float) ($t['fuel_real'] ?? 0)), 2), 'with_repsol' => $g->whereNotNull('fuel_real')->count()] : []))
            ->sortByDesc('amount')->values()->all();
        $out = ['kind' => $kind, 'from' => $from, 'to' => $to, 'total' => round($trips->sum($amt), 2),
            'by_route' => $group('route'), 'by_bus' => $group('vehicle')];
        if ($kind === 'tolls') {
            // Where each toll comes from: the rows recorded (by place) and the departures that use the route's fixed toll.
            $ids = $trips->pluck('id')->all();
            $out['places'] = DB::table('transport_tolls')->whereIn('trip_id', $ids ?: [0])->whereNull('deleted_at')
                ->selectRaw("COALESCE(NULLIF(place, ''), '—') name, count(*) n, round(sum(amount), 2) amount")->groupBy('name')->orderByDesc('amount')->get();
            $recorded = DB::table('transport_tolls')->whereIn('trip_id', $ids ?: [0])->whereNull('deleted_at')->distinct()->pluck('trip_id')->flip();
            $est = $trips->filter(fn ($t) => ! isset($recorded[$t['id']]));
            $out['estimated'] = ['departures' => $est->count(), 'amount' => round($est->sum($amt), 2)];
            $out['route_tolls'] = DB::table('transport_routes as r')->join('transport_locations as o', 'o.id', '=', 'r.origin_id')->join('transport_locations as d', 'd.id', '=', 'r.destination_id')
                ->where('r.company_id', $cid)->whereNull('r.deleted_at')->whereNotNull('r.toll_cost')
                ->get([DB::raw("CONCAT(o.name, ' → ', d.name) route"), 'r.toll_cost', 'r.distance_km']);
        }
        if ($kind === 'payroll') {
            $out['staff'] = DB::table('employees as e')->leftJoin('designations as g', 'g.id', '=', 'e.designation_id')
                ->where('e.company_id', $cid)->whereNull('e.deleted_at')->orderBy('e.staff_type')->orderBy('e.firstname')
                ->get(['e.id', DB::raw("TRIM(CONCAT(e.firstname, ' ', COALESCE(e.lastname, ''))) name"), 'g.designation as position', 'e.staff_type', 'e.pay_type', 'e.basic_salary', 'e.trip_rate']);
        }
        if (in_array($kind, ['depreciation', 'maintenance'], true)) {
            $out['buses'] = $this->busValues($cid, $from, $to);
            $out['maintenances'] = $kind === 'maintenance' ? DB::table('vehicle_maintenances as m')->join('vehicles as v', 'v.id', '=', 'm.vehicle_id')
                ->where('v.company_id', $cid)->whereNull('m.deleted_at')->orderByDesc('m.id')->limit(50)->get(['v.name as bus', 'm.*']) : [];
        }

        return response()->json($out);
    }

    /**
     * Every bus with its value and depreciation (2026-12-01): per km (what the boards subtract: (value - residual) / useful
     * life km), the period's km and depreciation (TransportProfit's trips), and by years (10-year straight line): yearly
     * depreciation, age and book value today.
     */
    private function busValues(int $cid, ?string $from, ?string $to): \Illuminate\Support\Collection
    {
        $byBus = collect();
        if ($from && $to) {
            $p = \App\Services\TransportProfit::compute($cid, $from, $to, $this->warehouseScopeIds());
            $byBus = collect($p['routes'])->flatMap(fn ($r) => $r['trips'])->where('result', '!=', 'pending')->groupBy('vehicle_id')
                ->map(fn ($g) => ['km' => round($g->sum('km')), 'departures' => $g->count(), 'dep' => round($g->sum(fn ($t) => (float) ($t['costs']['depreciation'] ?? 0)), 2)]);
        }

        return DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')->orderBy('name')
            ->get(['id', 'name', 'model', 'make', 'year', 'seats', 'purchase_date', 'purchase_price', 'residual_value', 'useful_life_km', 'notes'])
            ->map(function ($v) use ($byBus) {
                $price = $v->purchase_price !== null ? (float) $v->purchase_price : null;
                $res = (float) ($v->residual_value ?? 0);
                $v->per_km = $price !== null && $v->useful_life_km ? round(max(0, $price - $res) / (int) $v->useful_life_km, 3) : null;
                $v->yearly = $price !== null ? round(max(0, $price - $res) / 10, 2) : null;
                $v->age = $v->purchase_date ? round(\Carbon\Carbon::parse($v->purchase_date)->floatDiffInYears(now()), 1) : null;
                $v->book_value = $price !== null && $v->age !== null ? round(max($res, $price - $v->yearly * $v->age), 2) : null;
                $v->estimated = (bool) preg_match('/estimad/i', (string) $v->notes);
                $b = $byBus[$v->id] ?? null;
                $v->km_period = $b['km'] ?? 0;
                $v->departures = $b['departures'] ?? 0;
                $v->dep_period = $b['dep'] ?? 0;

                return $v;
            });
    }

    /** GET transport/bus-values?from&to -- Flota -> Valor y depreciación de buses. */
    public function busValuesIndex(Request $request)
    {
        abort_unless(\App\Services\Helpdesk\HelpdeskAccess::can($request->user('api'), 'fleet_vehicles_edit'), 403);
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, 'Pick a company in the header first.');
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = min($request->input('to') ?: now()->toDateString(), now()->toDateString());

        return response()->json(['from' => $from, 'to' => $to, 'buses' => $this->busValues($cid, $from, $to)]);
    }

    /** PUT transport/bus-values/{id} {purchase_date, purchase_price, residual_value, useful_life_km} -- "estimado" leaves the notes. */
    public function busValuesSave(Request $request, int $id)
    {
        abort_unless(\App\Services\Helpdesk\HelpdeskAccess::can($request->user('api'), 'fleet_vehicles_edit'), 403);
        $cid = (int) $this->resolveActingCompanyId($request);
        $v = DB::table('vehicles')->where('id', $id)->where('company_id', $cid)->whereNull('deleted_at')->first();
        abort_unless($v, 404);
        $d = $request->validate(['purchase_date' => 'nullable|date', 'purchase_price' => 'nullable|numeric|min:0', 'residual_value' => 'nullable|numeric|min:0',
            'useful_life_km' => 'nullable|integer|min:1']);
        // A real price without the rest (user, 2026-12-03): the standard -- residual 20 % of the price, 1,500,000 km of life.
        if (($d['purchase_price'] ?? null) !== null) {
            $d['residual_value'] = $d['residual_value'] ?? round((float) $d['purchase_price'] * 0.2, 2);
            $d['useful_life_km'] = $d['useful_life_km'] ?? 1500000;
        }
        // Typed by hand = no longer the estimate.
        $notes = trim(preg_replace('/Valor estimado \(Jarvis[^\n]*/u', '', (string) $v->notes));
        DB::table('vehicles')->where('id', $id)->update($d + ['notes' => $notes ?: null, 'updated_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /**
     * GET transport/cost-gaps (2026-12-01): whether the staff payroll and the fleet maintenance have data, so the boards that
     * count them in Egresos can warn "FALTA INFORMACIÓN DE PERSONAL Y MANTENIMIENTO PARA ATERRIZAR CÁLCULOS".
     */
    public function costGaps(Request $request)
    {
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['payroll' => false, 'maintenance' => false, 'depreciation' => false]);
        }
        $payroll = (float) DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')->sum('basic_salary') > 0;
        $buses = DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')->pluck('id');
        $maintenance = $buses->isNotEmpty() && DB::table('vehicle_maintenances')->whereNull('deleted_at')->whereIn('vehicle_id', $buses)
            ->whereNotIn('status', ['scheduled', 'cancelled'])->where('created_at', '>=', now()->subYear())->exists();

        // Depreciation (user, 2026-12-03): a bus without its real cost counts 0 -- warn until every bus has it.
        $depreciation = DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('purchase_price')->orWhereNull('useful_life_km'))->exists();

        return response()->json(['payroll' => ! $payroll, 'maintenance' => ! $maintenance, 'depreciation' => $depreciation]);
    }

    /** GET transport/risks?from&to -- the "Riesgos" board, rebuilt (2026-12-01): ventas / operación / reclamos. */
    public function risks(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = min($request->input('to') ?: now()->toDateString(), now()->toDateString());

        return response()->json(\App\Services\TransportRisks::compute($cid, $from, $to, $this->warehouseScopeIds()));
    }

    public function indicators(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->input('to') ?: now()->toDateString();

        return response()->json(TransportIndicators::compute($cid, $from, $to, $this->warehouseScopeIds()));
    }

    public function departures(Request $request)
    {
        $this->allow($request, 'transport_profit', 'transport_departures_view');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }

        return response()->json($this->moneyOut($request, TransportDepartures::compute($cid, $request->input('date') ?: now()->toDateString(), $request->filled('agency_id') ? (int) $request->input('agency_id') : null, $this->warehouseScopeIds())));
    }

    /** "Producción por bus" (2026-11-23, Mayte's report as a board): per bus, or one bus's round trips with vehicle_id. */
    public function production(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->input('to') ?: now()->toDateString();
        if ($request->filled('vehicle_id')) {
            return response()->json(\App\Services\TransportProduction::busTrips($cid, (int) $request->input('vehicle_id'), $from, $to, $this->warehouseScopeIds()));
        }

        return response()->json(\App\Services\TransportProduction::byBus($cid, $from, $to, $this->warehouseScopeIds()));
    }

    /** "Ventas por punto de venta" (2026-11-24): AuraSoft's Liquidación General by branch, point of sale and cashier. */
    /**
     * GET transport/jelaf-freshness (user, 2026-12-16: "pon un mensaje abajo de cada tablero que no tiene la información al
     * momento"): when the latest Jelaf data arrived -- night = the server's 22:00 import (a backfill by day doesn't count),
     * bridge = Turismo's PC (Puente Jelaf, Liquidación General) for yesterday / today.
     */
    public function jelafFreshness(Request $request)
    {
        $cid = (int) $this->resolveActingCompanyId($request);
        $runs = fn () => \Illuminate\Support\Facades\DB::table('transport_jelaf_runs')->where('company_id', $cid)->whereIn('status', ['ok', 'nodata']);

        return response()->json([
            'night' => $runs()->where('trigger', 'night')->max('finished_at'),
            'bridge' => $runs()->where('trigger', 'bridge')->where('date_from', '>=', now('America/Lima')->subDay()->toDateString())->max('finished_at'),
            // Rol de salidas + advance sales, every hour 06:00-23:00 (2026-12-17).
            'hourly' => $runs()->whereIn('report', ['roster', 'ahead'])->max('finished_at'),
        ]);
    }

    public function pointSales(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->input('to') ?: now()->toDateString();

        return response()->json(\App\Services\TransportPointSales::compute($cid, $from, $to));
    }

    /** "Caja y clientes" (2026-11-24): AuraSoft's Liquidación Detallada -- cancellations, cash expenses, payments, customers. */
    public function cashbook(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->input('to') ?: now()->toDateString();

        return response()->json(\App\Services\TransportAuraBoards::cashbook($cid, $from, $to));
    }

    /** "Canales" and "Devoluciones" (2026-12-10): the rest of Jelaf's menu (App\Services\TransportJelafBoards). */
    public function jelafBoard(Request $request, string $board)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->input('to') ?: now()->toDateString();

        if ($board === 'detail') {
            $code = (string) $request->input('code');
            abort_unless(isset(\App\Support\JelafCatalogImport::MAP[$code]) || isset(\App\Support\JelafExtraImport::MAP[$code]) || $code === 'G04', 422);

            return response()->json(\App\Services\TransportJelafBoards::detail($cid, $code, $from, $to, (string) $request->input('field', 'all'), $request->input('value')));
        }

        // 2026-12-15: Caja's cobros y gastos (G03 / G04 / G09) and Liquidación por bus (GX34).
        return response()->json(match ($board) {
            'channels' => \App\Services\TransportJelafBoards::channels($cid, $from, $to),
            'cash-extras' => \App\Services\TransportJelafBoards::cashExtras($cid, $from, $to),
            'units' => \App\Services\TransportJelafBoards::units($cid, $from, $to),
            'roster' => \App\Services\TransportJelafBoards::roster($cid, $from, $to),
            default => \App\Services\TransportJelafBoards::refunds($cid, $from, $to),
        });
    }

    /** "Clientes" (2026-11-24): who buys, from the Liquidación Detallada's DNI / RUC. */
    public function customers(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->input('to') ?: now()->toDateString();

        return response()->json(\App\Services\TransportAuraBoards::customers($cid, $from, $to));
    }

    /**
     * Pasajeros -> Base de pasajeros (2026-11-24): transport_passengers, the standard table's paging / sorting / search.
     * kind = person | company | phone (with phone) | nodoc (known by name + phone only).
     */
    public function passengers(Request $request)
    {
        // Integración -> Base de pasajeros for whoever imports AuraSoft too (user, 2026-12-05: Operaciones sees the whole
        // Integración menu); without the money permission the amounts are not sent.
        $this->allow($request, 'transport_profit', 'transport_aurasoft_import');
        $money = HelpdeskAccess::can($request->user('api'), 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, __('Pick a company in the header first.'));
        ModuleFlags::abortUnlessEnabled($cid, 'transport');
        $sortable = array_values(array_diff(['name', 'doc', 'phone', 'first_purchase', 'last_purchase', 'purchases', 'tickets', 'parcels', 'amount', 'online_tickets'], $money ? [] : ['amount']));
        $field = in_array($request->input('SortField'), $sortable, true) ? $request->input('SortField') : 'last_purchase';
        $dir = strtolower((string) $request->input('SortType')) === 'asc' ? 'asc' : 'desc';
        $s = trim((string) $request->input('search'));
        $q = DB::table('transport_passengers')->where('company_id', $cid)
            ->when($request->input('kind') === 'person', fn ($q) => $q->where('is_company', 0)->whereNotNull('doc'))
            ->when($request->input('kind') === 'company', fn ($q) => $q->where('is_company', 1))
            ->when($request->input('kind') === 'phone', fn ($q) => $q->whereNotNull('phone'))
            ->when($request->input('kind') === 'nodoc', fn ($q) => $q->whereNull('doc'))
            // Pasajero / Encomienda / Ambos (2026-11-24: one record per DNI, whatever he did).
            ->when(in_array($request->input('type'), ['passenger', 'parcel', 'both'], true), fn ($q) => $q->where('kind', $request->input('type')))
            ->when($s !== '', fn ($q) => ctype_digit($s)
                ? $q->where(fn ($w) => $w->where('doc', 'like', "$s%")->orWhere('phone', 'like', "%$s%"))
                : $q->where(fn ($w) => $w->where('name', 'like', '%'.$s.'%')->orWhere('sunat_name', 'like', '%'.$s.'%')));
        $total = (clone $q)->count();
        $limit = max(1, min(500, (int) $request->input('limit', 50)));
        $rows = $q->orderByRaw("$field IS NULL")->orderBy($field, $dir)->orderBy('id')->forPage(max(1, (int) $request->input('page', 1)), $limit)
            // A company shows its SUNAT name (by RUC) once looked up; "aurasoft_name" = what the documents carried.
            ->get(['id', 'doc', DB::raw('COALESCE(sunat_name, name) as name'), 'name as aurasoft_name', 'sunat_name', 'is_company', 'kind', 'phone', 'phones', 'first_purchase', 'last_purchase', 'purchases', 'tickets', 'parcels', 'amount', 'online_tickets', 'last_online']);
        foreach ($rows as $r) {
            $r->phones = json_decode((string) $r->phones, true) ?: [];
            if (! $money) {
                $r->amount = null;
            }
        }
        $sum = DB::table('transport_passengers')->where('company_id', $cid)
            ->selectRaw("COUNT(*) n, SUM(is_company) companies, SUM(phone IS NOT NULL) with_phone, SUM(doc IS NULL) no_doc,
                SUM(kind = 'passenger') k_passenger, SUM(kind = 'parcel') k_parcel, SUM(kind = 'both') k_both")->first();
        $sum->to_verify = \Illuminate\Support\Facades\Cache::remember("tp_verify_n:$cid", 600, fn () => DB::query()->fromSub($this->verifyNames($cid), 'v')->count());

        return response()->json(['rows' => $rows, 'totalRows' => $total, 'summary' => $sum]);
    }

    /**
     * "Por verificar" (user, 2026-11-25): a name that AuraSoft's documents carry with more than one DNI / RUC ("M & M
     * Repuestos" on 54 RUCs). Read only -- the imported data is never changed (not authorized: boards only).
     */
    /** A name as typed, without AuraSoft's stray commas ("S.A.,,"), for grouping only. */
    private const VNAME = "TRIM(REPLACE(client, ',', ' '))";

    private function verifyNames(int $cid, string $search = '')
    {
        $valid = "client_doc REGEXP '^([0-9]{8}|[0-9]{11})$' AND client_doc NOT REGEXP '^0+$'";
        $live = "(status IS NULL OR status != 'ANULADO')";

        return DB::table('transport_aurasoft_movements')->where('company_id', $cid)->where('is_current', 1)
            ->whereIn('module', ['PAS_ING', 'VEN_ENC', 'VEN_EXE', 'COB_DES', 'ENC_PAG'])
            ->whereNotNull('client')->where('client', '!=', '')->whereRaw($valid)
            ->when($search !== '', fn ($q) => ctype_digit($search)
                ? $q->whereRaw(self::VNAME." IN (SELECT ".self::VNAME." FROM transport_aurasoft_movements WHERE company_id = ? AND is_current = 1 AND client_doc LIKE ?)", [$cid, "$search%"])
                : $q->where('client', 'like', '%'.$search.'%'))
            ->groupByRaw(self::VNAME)
            ->havingRaw('COUNT(DISTINCT client_doc) > 1')
            ->selectRaw("TRIM(REPLACE(client, ',', ' ')) name, COUNT(DISTINCT client_doc) docs,
                COUNT(DISTINCT CASE WHEN LENGTH(client_doc) = 8 THEN client_doc END) dnis,
                COUNT(DISTINCT CASE WHEN LENGTH(client_doc) = 11 THEN client_doc END) rucs,
                SUM($live) documents, SUM(CASE WHEN $live THEN income ELSE 0 END) amount, MAX(sale_date) last_purchase");
    }

    /** Pasajeros -> Base de pasajeros -> "Por verificar": the names, and under each one its DNI / RUC numbers. */
    public function passengersVerify(Request $request)
    {
        $this->allow($request, 'transport_profit', 'transport_aurasoft_import');
        $money = HelpdeskAccess::can($request->user('api'), 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, __('Pick a company in the header first.'));
        ModuleFlags::abortUnlessEnabled($cid, 'transport');
        $sortable = $money ? ['name', 'docs', 'dnis', 'rucs', 'documents', 'amount', 'last_purchase'] : ['name', 'docs', 'dnis', 'rucs', 'documents', 'last_purchase'];
        $field = in_array($request->input('SortField'), $sortable, true) ? $request->input('SortField') : 'docs';
        $dir = strtolower((string) $request->input('SortType')) === 'asc' ? 'asc' : 'desc';
        $q = DB::query()->fromSub($this->verifyNames($cid, trim((string) $request->input('search'))), 'v');
        $total = (clone $q)->count();
        $limit = max(1, min(200, (int) $request->input('limit', 50)));
        $rows = $q->orderBy($field, $dir)->orderBy('name')->forPage(max(1, (int) $request->input('page', 1)), $limit)->get();
        // Each name's numbers: how many documents and how much under it, and the name the base / SUNAT gives that number.
        $names = $rows->pluck('name')->all();
        $by = [];
        if ($names) {
            $docs = DB::table('transport_aurasoft_movements')->where('company_id', $cid)->where('is_current', 1)
                ->whereIn('module', ['PAS_ING', 'VEN_ENC', 'VEN_EXE', 'COB_DES', 'ENC_PAG'])
                ->whereRaw("client_doc REGEXP '^([0-9]{8}|[0-9]{11})$' AND client_doc NOT REGEXP '^0+$'")
                ->whereIn(DB::raw(self::VNAME), $names)
                ->groupByRaw(self::VNAME.", client_doc")
                ->selectRaw("TRIM(REPLACE(client, ',', ' ')) name, client_doc doc, SUM(status IS NULL OR status != 'ANULADO') documents,
                    SUM(CASE WHEN status IS NULL OR status != 'ANULADO' THEN income ELSE 0 END) amount, MIN(sale_date) first_purchase, MAX(sale_date) last_purchase")
                ->get();
            $base = DB::table('transport_passengers')->where('company_id', $cid)->whereIn('doc', $docs->pluck('doc')->unique()->all() ?: ['-'])
                ->get(['doc', 'name', 'sunat_name'])->keyBy('doc');
            foreach ($docs as $d) {
                $b = $base[$d->doc] ?? null;
                $d->base_name = $b->name ?? null;
                $d->sunat_name = $b->sunat_name ?? null;
                $by[mb_strtoupper($d->name)][] = $d;
            }
        }
        foreach ($rows as $r) {
            $list = $by[mb_strtoupper($r->name)] ?? [];
            usort($list, fn ($a, $b) => $b->documents <=> $a->documents ?: strcmp($a->doc, $b->doc));
            if (! $money) {
                $r->amount = null;
                foreach ($list as $x) {
                    $x->amount = null;
                }
            }
            $r->list = $list;
            $r->key = md5($r->name);
        }

        return response()->json(['rows' => $rows, 'totalRows' => $total]);
    }

    /** "Encomiendas AuraSoft" (2026-11-24): parcels still to deliver (kardex) and what is left to collect at destination. */
    public function auraParcels(Request $request)
    {
        $this->allow($request, 'transport_profit', 'transport_parcels');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }

        return response()->json($this->moneyOut($request, \App\Services\TransportAuraBoards::parcels($cid)));
    }

    /**
     * Salidas / Encomiendas for Operaciones (user, 2026-12-05): its group's boards without money -- whoever lacks
     * transport_profit gets the same figures with every amount nulled.
     */
    private const MONEY_KEYS = ['amount', 'low_amount', 'price', 'fuel', 'toll', 'to_collect_amount', 'income', 'cost', 'profit'];

    private function moneyOut(Request $request, $data)
    {
        if (HelpdeskAccess::can($request->user('api'), 'transport_profit')) {
            return $data;
        }
        $scrub = function ($v) use (&$scrub) {
            if (is_array($v) || is_object($v)) {
                $out = [];
                foreach ($v as $k => $x) {
                    $out[$k] = is_string($k) && in_array($k, self::MONEY_KEYS, true) ? null : $scrub($x);
                }

                return is_object($v) ? (object) $out : $out;
            }

            return $v;
        };

        return $scrub(json_decode(json_encode($data), true));
    }

    /**
     * Where each board's figures come from (user's request, 2026-11-25: "ponle títulos acorde a de dónde lo saca"): per AuraSoft
     * file kind, the latest file uploaded (name, when, who) and the dates the boards hold from it. GET transport/report-sources
     */
    public function reportSources(Request $request)
    {
        $this->allow($request, 'transport_profit', 'transport_monitor', 'transport_fleet_board', 'transport_agency_view', 'forms_view', 'dashboard');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $held = [
            'production' => DB::table('transport_aurasoft_rows')->where('company_id', $cid)->where('is_current', 1)->selectRaw('MIN(trip_date) d1, MAX(trip_date) d2')->first(),
            'liquidation' => DB::table('transport_aurasoft_liquidations')->where('company_id', $cid)->where('is_current', 1)->selectRaw('MIN(sale_date) d1, MAX(sale_date) d2')->first(),
            'detail' => DB::table('transport_aurasoft_movements')->where('company_id', $cid)->where('is_current', 1)->selectRaw('MIN(sale_date) d1, MAX(sale_date) d2')->first(),
            'parcels' => null,
        ];
        // Caja (2026-12-09): after the hand-uploaded Liquidación Detallada, Jelaf's Punto de Venta / Anulados carry it on.
        if (\Illuminate\Support\Facades\Schema::hasTable('transport_jelaf_cash')) {
            $j = DB::table('transport_jelaf_cash')->where('company_id', $cid)->selectRaw('MIN(day) d1, MAX(day) d2')->first();
            if ($j && $j->d2) {
                $d = $held['detail'];
                $held['detail'] = (object) ['d1' => $d && $d->d1 && $d->d1 < $j->d1 ? $d->d1 : $j->d1, 'd2' => $d && $d->d2 && $d->d2 > $j->d2 ? $d->d2 : $j->d2];
            }
        }
        // Caja's real coverage (user, 2026-12-10: "¿quiere decir que tenemos todo el año?"): the stretches of days held,
        // so the red band names the gaps, not only the first and last day.
        $cashDays = DB::table('transport_aurasoft_movements')->where('company_id', $cid)->where('is_current', 1)->distinct()->pluck('sale_date')->map(fn ($d) => substr((string) $d, 0, 10));
        if (\Illuminate\Support\Facades\Schema::hasTable('transport_jelaf_cash')) {
            $cashDays = $cashDays->merge(DB::table('transport_jelaf_cash')->where('company_id', $cid)->distinct()->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10)));
        }
        $runs = [];
        foreach ($cashDays->unique()->sort()->values() as $d) {
            if ($runs && date('Y-m-d', strtotime($runs[count($runs) - 1][1].' +1 day')) === $d) {
                $runs[count($runs) - 1][1] = $d;
            } else {
                $runs[] = [$d, $d];
            }
        }
        $out = [];
        foreach (array_keys($held) as $kind) {
            $last = DB::table('transport_aurasoft_imports as i')->leftJoin('users as u', 'u.id', '=', 'i.created_by')->where('i.company_id', $cid)
                ->where('i.kind', $kind)
                ->orderByDesc('i.id')->first(['i.original_name', 'i.created_at', 'i.period_from', 'i.period_to', 'u.username']);
            $out[$kind] = [
                'files' => $last ? 1 : 0,
                'last_name' => $last->original_name ?? null, 'last_at' => $last->created_at ?? null, 'last_by' => $last->username ?? null,
                'last_from' => $last->period_from ?? null, 'last_to' => $last->period_to ?? null,
                'from' => $held[$kind]->d1 ?? ($last->period_from ?? null), 'to' => $held[$kind]->d2 ?? ($last->period_to ?? null),
                'runs' => $kind === 'detail' ? $runs : null,
                // Every file's dates, oldest first: a gap between them = dates the boards fill from elsewhere (Mayte, 2026-11-25).
                'periods' => DB::table('transport_aurasoft_imports')->where('company_id', $cid)->where('kind', $kind)->orderBy('period_from')
                    ->get(['original_name as name', 'period_from as from', 'period_to as to']),
            ];
        }

        // The boards built on run departures (Gastos, Rentabilidad, Indicadores, Riesgos) end at the last completed one (2026-11-27).
        $out['trips'] = ['to' => substr((string) DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')
            ->where(fn ($w) => $w->where('status', 'completed')->orWhere(fn ($s) => $s->where('status', 'scheduled')->where('departure_at', '<=', now())))->max('departure_at'), 0, 10) ?: null];

        return response()->json(['enabled' => true, 'sources' => $out]);
    }

    /** "Reporte del día de ventas" (2026-11-23): a day, Lima's and Chiclayo's departures side by side. */
    public function daySales(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }

        return response()->json(\App\Services\TransportProduction::daySales($cid, $request->input('date') ?: now()->toDateString(), $this->warehouseScopeIds(), $request->boolean('costs'), $request->boolean('ahead')));
    }

    /**
     * GET transport/day-sales/passengers?trip_id (2026-12-03, the user: a click on "28/56" opens the people, tickets and
     * boarding): Jelaf's boarding control of the departure -- its own rows (trip_id), else the same bus that day within an hour.
     */
    public function daySalesPassengers(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        $trip = DB::table('transport_trips as t')->leftJoin('vehicles as v', 'v.id', '=', 't.vehicle_id')
            ->where('t.company_id', $cid)->whereNull('t.deleted_at')->where('t.id', (int) $request->input('trip_id'))
            ->first(['t.id', 't.vehicle_id', 't.departure_at', 't.reported_passengers', 'v.name as bus', 'v.seats']);
        abort_unless($trip, 404, __('Departure not found.'));
        $cols = ['programacion', 'departure_time', 'seat', 'passenger', 'ticket', 'amount', 'seller', 'sold_at', 'pax_origin', 'pax_destination',
            'boarding_point', 'alighting_point', 'boarded', 'manifest'];
        $rows = DB::table('transport_boardings')->where('company_id', $cid)->where('trip_id', $trip->id)->get($cols);
        if ($rows->isEmpty() && $trip->vehicle_id) {
            $day = substr($trip->departure_at, 0, 10);
            $at = strtotime($trip->departure_at);
            $prog = DB::table('transport_boardings')->where('company_id', $cid)->where('travel_date', $day)->where('vehicle_id', $trip->vehicle_id)
                ->get(['programacion', 'departure_time'])->unique('programacion')
                ->filter(fn ($b) => abs(strtotime($day.' '.$b->departure_time) - $at) <= 3600)
                ->sortBy(fn ($b) => abs(strtotime($day.' '.$b->departure_time) - $at))->first();
            if ($prog) {
                $rows = DB::table('transport_boardings')->where('company_id', $cid)->where('travel_date', $day)->where('programacion', $prog->programacion)->get($cols);
            }
        }
        $rows = $rows->sortBy(fn ($r) => [(int) $r->seat, $r->seat])->values();

        return response()->json(['bus' => $trip->bus, 'seats' => $trip->seats, 'at' => $trip->departure_at, 'aurasoft' => (int) $trip->reported_passengers,
            'programacion' => $rows->pluck('programacion')->unique()->implode(', '), 'rows' => $rows,
            'boarded' => $rows->where('boarded', 1)->count(), 'amount' => round((float) $rows->sum('amount'), 2)]);
    }

    /** GET transport/day-sales/period?from&to (2026-12-02): Ventas over a period, one row per day and direction. */
    public function daySalesPeriod(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        // ahead_to (2026-12-09): the end the user picked (the Dashboard cuts `to` at the last day with production);
        // the days after that come from what Jelaf says is sold so far.
        $d = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from', 'ahead_to' => 'nullable|date|after_or_equal:to']);
        abort_if(\Carbon\Carbon::parse($d['from'])->diffInDays(\Carbon\Carbon::parse($d['to'])) > 400, 422, __('Up to :n days at a time.', ['n' => 400]));

        return response()->json(\App\Services\TransportProduction::daySalesPeriod($cid, $d['from'], $d['to'], $this->warehouseScopeIds(), $d['ahead_to'] ?? null));
    }

    /** A round trip's fuel typed on Producción por bus (2026-11-24): {trip_ids: [out, back], amount}; shared half and half. */
    public function productionFuel(Request $request)
    {
        $this->allow($request, 'transport_departures_manage');
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999 || ! ModuleFlags::enabled($cid, 'transport'), 422, __('Pick a company in the header first.'));
        // Several round trips at once ("Completar el reporte"): {items: [{trip_ids, amount}]}, one transaction.
        if ($request->has('items')) {
            $data = $request->validate(['items' => 'required|array|min:1|max:500', 'items.*.trip_ids' => 'required|array|min:1|max:2',
                'items.*.trip_ids.*' => 'integer', 'items.*.amount' => 'nullable|numeric|min:0|max:100000']);
            DB::transaction(function () use ($cid, $data) {
                foreach ($data['items'] as $it) {
                    \App\Services\TransportProduction::saveFuel($cid, array_map('intval', $it['trip_ids']), isset($it['amount']) ? (float) $it['amount'] : null);
                }
            });

            return response()->json(['ok' => true, 'saved' => count($data['items'])]);
        }
        $data = $request->validate(['trip_ids' => 'required|array|min:1|max:2', 'trip_ids.*' => 'integer', 'amount' => 'nullable|numeric|min:0|max:100000']);
        \App\Services\TransportProduction::saveFuel($cid, array_map('intval', $data['trip_ids']), isset($data['amount']) ? (float) $data['amount'] : null);

        return response()->json(['ok' => true]);
    }

    /** "Completar el reporte" (2026-11-24): the period's round trips with what is missing. GET transport/production/pending?from&to */
    public function productionPending(Request $request)
    {
        $this->allow($request, 'transport_departures_manage');
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999 || ! ModuleFlags::enabled($cid, 'transport'), 422, __('Pick a company in the header first.'));
        $to = $request->input('to') ?: now()->toDateString();
        $from = $request->input('from') ?: $to;

        return response()->json(\App\Services\TransportProduction::pending($cid, $from, $to, $this->warehouseScopeIds()));
    }

    /**
     * Mayte's two files (2026-11-24): GET transport/production/export?kind=production|daysales&format=xlsx|pdf&from&to
     * (daysales pdf: the day `date`). Her own layout: PRODUCCION POR BUS (summary + one sheet per bus) and REPORTE DEL DIA
     * VENTAS (one sheet per day, Lima left, Chiclayo right).
     */
    public function productionExport(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999 || ! ModuleFlags::enabled($cid, 'transport'), 422, __('Pick a company in the header first.'));
        $kind = $request->input('kind') === 'daysales' ? 'daysales' : 'production';
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = min($request->input('to') ?: now()->toDateString(), now()->toDateString());
        $scope = $this->warehouseScopeIds();
        $P = \App\Services\TransportProduction::class;
        $stamp = date('d-m-Y', strtotime($from)).'_al_'.date('d-m-Y', strtotime($to));

        if ($request->input('format') === 'pdf') {
            if ($kind === 'daysales') {
                $day = $P::daySales($cid, $request->input('date') ?: $to, $scope);
                $source = $this->exportSource($request, $cid, 'Filtro: día '.date('d-m-Y', strtotime($day['date'])));
                $html = view('pdf.transport_production', ['kind' => 'daysales', 'day' => $day, 'company' => $this->companyName($cid), 'source' => $source])->render();
                $name = 'Reporte del dia ventas '.date('d-m-Y', strtotime($day['date'])).'.pdf';
            } else {
                $data = $P::byBus($cid, $from, $to, $scope);
                $source = $this->exportSource($request, $cid, 'Filtro: del '.date('d-m-Y', strtotime($from)).' al '.date('d-m-Y', strtotime($to)));
                $html = view('pdf.transport_production', ['kind' => 'production', 'data' => $data, 'company' => $this->companyName($cid), 'source' => $source])->render();
                $name = "Produccion por bus $stamp.pdf";
            }

            return response(\PDF::loadHTML($html)->setPaper('a4', 'landscape')->output(), 200, [
                'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
        }

        // Ventas del día: like the board (default, with the header / colour / cards options) or Mayte's own sheet (2026-12-01).
        $board = $kind === 'daysales' && $request->input('layout', 'board') === 'board';
        $book = $kind === 'daysales'
            ? ($board ? $P::daySalesBoardXlsx($cid, $from, $to, $scope, ['header' => $request->boolean('header', true), 'color' => $request->boolean('color', true),
                'cards' => $request->boolean('cards', true)], $this->companyName($cid)) : $P::daySalesXlsx($cid, $from, $to, $scope))
            : $P::productionXlsx($cid, $from, $to, $scope);
        // Where it comes from and the filter, in a "Fuente" sheet (her layout's sheets stay as they are).
        $src = $book->createSheet();
        $src->setTitle('Fuente');
        $lines = [
            [$kind === 'daysales' ? 'REPORTE DEL DIA VENTAS' : 'PRODUCCION POR BUS'],
            ['Empresa', $this->companyName($cid)],
            ['Fuente', self::SOURCE_TEXT],
            ['Archivos AuraSoft', $this->lastAuraFile($cid)],
            ['Filtro', 'del '.date('d-m-Y', strtotime($from)).' al '.date('d-m-Y', strtotime($to)).($kind === 'daysales' ? ' (una hoja por día)' : '')],
            ['Agencias', $scope ? 'las agencias del usuario' : 'todas'],
            ['Generado', now()->format('d-m-Y h:i A').' por '.($request->user('api')->username ?? '')],
        ];
        foreach ($lines as $i => $l) {
            $src->fromArray($l, null, 'A'.($i + 1));
        }
        $src->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $src->getStyle('A2:A'.count($lines))->getFont()->setBold(true);
        $src->getColumnDimension('A')->setWidth(18);
        $src->getColumnDimension('B')->setWidth(110);
        $book->setActiveSheetIndex(0);
        $name = ($kind === 'daysales' ? ($board ? 'VENTAS DEL DIA ' : 'REPORTE DEL DIA VENTAS ') : 'PRODUCCION POR BUS ').$stamp.'.xlsx';
        $tmp = tempnam(sys_get_temp_dir(), 'tpx');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($tmp);

        return response()->download($tmp, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);
    }

    private const SOURCE_TEXT = 'AuraSoft «Reporte producción por bus» (pasajeros, pasajes, encomiendas, exceso); en las fechas sin ese archivo, el reporte del día del cliente (solo pasajeros y monto, sin encomiendas ni exceso); combustible y peajes registrados en Murano';

    /** The source line under a PDF's title (2026-11-25): where the figures come from, the latest file, the filter, who made it. */
    private function exportSource(Request $request, int $cid, string $filter): string
    {
        return 'Fuente: '.self::SOURCE_TEXT.' · Archivos AuraSoft: '
            .$this->lastAuraFile($cid).' · '.$filter.' · Generado '.now()->format('d-m-Y h:i A').' por '.($request->user('api')->username ?? '');
    }

    private function lastAuraFile(int $cid): string
    {
        // Every production file with the dates it covers: dates without a file are the ones without parcels and excess.
        $files = DB::table('transport_aurasoft_imports')->where('company_id', $cid)->where('kind', 'production')->orderBy('period_from')
            ->get(['original_name', 'created_at', 'period_from', 'period_to']);

        return $files->isEmpty() ? 'ninguno' : $files->map(fn ($f) => $f->original_name.' (del '.date('d-m-Y', strtotime($f->period_from)).' al '
            .date('d-m-Y', strtotime($f->period_to)).', subido '.date('d-m-Y', strtotime($f->created_at)).')')->implode('; ');
    }

    private function companyName(int $cid): string
    {
        return (string) DB::table('companies')->where('id', $cid)->value('name');
    }

    /** The dashboard's "Gastos" tab (2026-11-11): what the business spends, by kind, with its trend. */
    public function expenses(Request $request)
    {
        $this->allow($request, 'transport_profit');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $to = min($request->input('to') ?: now()->toDateString(), now()->toDateString());
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $es = (string) DB::table('settings')->where('company_id', $cid)->whereNull('deleted_at')->value('default_language') !== 'en';

        return response()->json(\App\Services\TransportExpenses::compute($cid, $from, $to, $this->warehouseScopeIds(), $es));
    }

    /** The dashboard's Parcels tab (2026-11-09): attended / pending, per agency and route, what they are worth. */
    public function parcelsBoard(Request $request)
    {
        // A supervisor too (2026-11-11, "Mi agencia"): the board follows the agencies of their locations.
        $this->allow($request, 'transport_profit', 'transport_agency_view');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        // Never past today: "This month" would count parcels not received yet.
        $to = min($request->input('to') ?: now()->toDateString(), now()->toDateString());

        return response()->json(\App\Services\TransportParcelsBoard::compute($cid, $from, $to, $this->warehouseScopeIds(), $request->integer('agency') ?: null));
    }

    public function claims(Request $request)
    {
        $this->allow($request, 'forms_view', 'forms_manage');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport') || ! ModuleFlags::enabled($cid, 'forms')) {
            return response()->json(['enabled' => false]);
        }

        $out = TransportClaims::compute($cid, $request->input('from') ?: null, $request->input('to') ?: null);
        // ?list=1 (the Director's phone board, 2026-12-01): each complaint in a few words.
        if ($request->boolean('list')) {
            // limit (2026-12-03, the board's cards open their complaints in a modal): up to 2,000; the phone board keeps 60.
            $out['list'] = TransportClaims::list($cid, $request->input('from') ?: null, $request->input('to') ?: null, max(1, min(2000, $request->integer('limit') ?: 60)));
        }

        return response()->json($out);
    }

    /**
     * GET transport/contacts?from&to (2026-12-04): the Contáctenos board -- the website's contact form messages: what they
     * ask most, waiting / attended, automatic replies by topic, and each message for the live cards.
     */
    public function contacts(Request $request)
    {
        $this->allow($request, 'forms_view', 'forms_manage');
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'forms')) {
            return response()->json(['enabled' => false]);
        }

        return response()->json(['enabled' => true] + \App\Services\TransportContacts::compute($cid, $request->input('from') ?: null, $request->input('to') ?: null));
    }
}
