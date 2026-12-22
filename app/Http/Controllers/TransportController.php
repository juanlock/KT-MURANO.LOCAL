<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToCompany;
use App\Services\Helpdesk\HelpdeskAccess;
use App\Support\CompanyNames;
use App\Support\ModuleFlags;
use App\Traits\ScopesWarehouseAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transport module (2026-11-01, Turismo Cautivo): locations (agencies -- a city's hub --
 * and the terminals of each agency),
 * routes between them, trips and their crew -- a trip = one vehicle, 2 pilots and 1
 * or 2 hostesses; neither the vehicle nor a crew member can be on two trips at the
 * same time -- and the active staff by type (administrative, maintenance, pilots,
 * hostesses) with their trips and pay per trip.
 * Permissions: transport_view (see), transport_manage (change). Module "transport".
 * Multicompany: lists follow listCompanyId() (AdminSystem = every company); writes the acting company.
 *
 *  GET  transport/meta                 locations, routes, vehicles, crew of the acting company
 *  GET  transport/board?from&to        the dashboard's transport board (map, agencies, fleet now, pilot hours)
 *  GET  transport/owner                the dashboard's business figures (income, tickets, trips, fleet costs, alerts)
 *  GET|POST transport/locations, PUT|DELETE transport/locations/{id}
 *  GET|POST transport/routes,    PUT|DELETE transport/routes/{id}
 *  GET|POST transport/trips,     PUT|DELETE transport/trips/{id}
 *  GET  transport/staff?from&to        active staff by type, trips and pay per trip
 */
class TransportController extends Controller
{
    use ScopesToCompany, ScopesWarehouseAccess;

    public const STAFF_TYPES = ['administrative', 'maintenance', 'pilot', 'hostess'];

    private const TRIP_STATUSES = ['scheduled', 'in_progress', 'completed', 'cancelled'];

    private function can(Request $request, string $perm): void
    {
        $user = $request->user('api');
        $ok = HelpdeskAccess::can($user, $perm) || ($perm === 'transport_view' && HelpdeskAccess::can($user, 'transport_manage'));
        abort_unless($ok, 403, 'You do not have permission for Transport.');
    }

    /** The acting company for a write (never AdminSystem), module on. */
    private function writeCompany(Request $request): int
    {
        $this->can($request, 'transport_manage');
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, 'Pick a company in the header first.');
        ModuleFlags::abortUnlessEnabled($cid, 'transport');

        return $cid;
    }

    /** A row of $table that belongs to $cid (404 otherwise). */
    private function own(string $table, int $id, int $cid): object
    {
        $row = DB::table($table)->where('id', $id)->where('company_id', $cid)->whereNull('deleted_at')->first();
        abort_unless($row, 404);

        return $row;
    }

    private function scoped(string $table, Request $request)
    {
        $q = DB::table($table)->whereNull($table.'.deleted_at');
        $list = $this->listCompanyId($request);
        if ($list !== null) {
            $q->where($table.'.company_id', $list);
        }

        return $q;
    }

    // ------------------------------------------------------------------ meta

    public function meta(Request $request)
    {
        $this->can($request, 'transport_view');
        $cid = (int) $this->resolveActingCompanyId($request);
        $crew = DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('leaving_date')->orWhere('leaving_date', '>=', now()->toDateString()))
            ->whereIn('staff_type', ['pilot', 'hostess'])->orderBy('firstname')
            ->get(['id', 'firstname', 'lastname', 'staff_type', 'trip_rate'])
            ->map(fn ($e) => ['id' => (int) $e->id, 'name' => trim($e->firstname.' '.$e->lastname), 'staff_type' => $e->staff_type, 'trip_rate' => (float) $e->trip_rate]);

        return response()->json([
            'locations' => $this->locationRows($cid),
            'routes' => $this->routeRows($cid),
            'vehicles' => DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')->orderBy('name')
                ->get(['id', 'name', 'plate_number', 'status'])->map(fn ($v) => ['id' => (int) $v->id, 'label' => trim($v->name.' '.($v->plate_number ? '('.$v->plate_number.')' : '')), 'status' => $v->status]),
            'crew' => $crew,
            'crew_rules' => self::crewRules($cid),
        ]);
    }

    /**
     * The company's crew (user's rules for Turismo, 2026-11-18): hostesses or not (settings.transport_hostesses), and from how
     * many hours a trip needs a copilot (settings.transport_copilot_after_h; null = always 2 pilots, the earlier rule).
     */
    public static function crewRules(int $cid): array
    {
        $s = \Illuminate\Support\Facades\Schema::hasColumn('settings', 'transport_hostesses')
            ? DB::table('settings')->where('company_id', $cid)->whereNull('deleted_at')->first(['transport_hostesses', 'transport_copilot_after_h']) : null;

        return ['hostesses' => $s ? (bool) $s->transport_hostesses : true,
            'copilot_after_h' => $s && $s->transport_copilot_after_h !== null ? (float) $s->transport_copilot_after_h : null];
    }

    /** Pilots a trip of $minutes needs under those rules. */
    public static function pilotsNeeded(array $rules, int $minutes): int
    {
        return $rules['copilot_after_h'] === null || $minutes > $rules['copilot_after_h'] * 60 ? 2 : 1;
    }

    private function locationRows(?int $cid, ?Request $request = null)
    {
        $q = $request ? $this->scoped('transport_locations', $request) : DB::table('transport_locations')->where('company_id', $cid)->whereNull('deleted_at');

        return $q->tap(fn ($q) => \App\Support\TransportAgencies::lineOrder($q))->get(['id', 'company_id', 'name', 'city', 'address', 'phone', 'description', 'image', 'kind', 'active', 'lat', 'lng', 'hub_id', 'daily_cost'])
            ->map(function ($l) {
                $l->image_url = $l->image ? asset($l->image) : null;

                return $l;
            });
    }

    private function routeRows(?int $cid, ?Request $request = null)
    {
        $q = ($request ? $this->scoped('transport_routes', $request) : DB::table('transport_routes')->where('transport_routes.company_id', $cid)->whereNull('transport_routes.deleted_at'))
            ->join('transport_locations as o', 'o.id', '=', 'transport_routes.origin_id')
            ->join('transport_locations as d', 'd.id', '=', 'transport_routes.destination_id');

        return $q->orderByRaw('COALESCE(o.line_order, 999), COALESCE(d.line_order, 999)')->orderBy('o.name')->orderBy('d.name')->get(['transport_routes.id', 'transport_routes.company_id', 'transport_routes.origin_id', 'transport_routes.destination_id',
            'transport_routes.distance_km', 'transport_routes.duration_min', 'transport_routes.toll_cost', 'transport_routes.parcel_rate_m3', 'transport_routes.active', 'o.name as origin', 'd.name as destination'])
            ->map(fn ($r) => (array) $r + ['label' => $r->origin.' → '.$r->destination,
                'stops' => DB::table('transport_route_stops')->where('route_id', $r->id)->orderBy('seq')->get(['location_id', 'km', 'minutes', 'dwell_min'])]);
    }

    // ------------------------------------------------------------------ locations

    public function locations(Request $request)
    {
        $this->can($request, 'transport_view');

        return response()->json(['locations' => CompanyNames::attach($this->locationRows(null, $request)->map(fn ($r) => (array) $r)->all())]);
    }

    public function saveLocation(Request $request, ?int $id = null)
    {
        $cid = $this->writeCompany($request);
        $v = $request->validate([
            'name' => 'required|string|max:120', 'city' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:190', 'phone' => 'nullable|string|max:60', 'description' => 'nullable|string|max:2000',
            'kind' => 'required|in:terminal,agency,online', 'active' => 'boolean',
            'lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180', 'hub_id' => 'nullable|integer',
            'daily_cost' => 'nullable|numeric|min:0|max:1000000',
        ]);
        // An agency = a city's hub; a terminal belongs to one agency (hub_id).
        $hub = null;
        if ($v['kind'] === 'terminal' && ! empty($v['hub_id'])) {
            $hub = $this->own('transport_locations', (int) $v['hub_id'], $cid);
            abort_unless($hub->kind === 'agency' && (int) $hub->id !== (int) $id, 422, 'A terminal belongs to an agency.');
        }
        // No position typed: the city's / station's one when we know it.
        $pos = isset($v['lat'], $v['lng']) ? [$v['lat'], $v['lng']] : ($v['kind'] === 'online' ? null : \App\Support\PlaceCoordinates::find($v['name'], $v['city'] ?? null));
        // A terminal with no agency picked: the nearest one.
        if ($v['kind'] === 'terminal' && ! $hub && $pos) {
            $hub = DB::table('transport_locations')->where('company_id', $cid)->whereNull('deleted_at')->where('kind', 'agency')->whereNotNull('lat')->get()
                ->sortBy(fn ($t) => \App\Support\PlaceCoordinates::km((float) $pos[0], (float) $pos[1], (float) $t->lat, (float) $t->lng))->first();
        }
        $exists = DB::table('transport_locations')->where('company_id', $cid)->whereNull('deleted_at')->where('name', $v['name'])
            ->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
        if ($exists) {
            throw ValidationException::withMessages(['name' => 'There is already a location with this name.']);
        }
        $set = ['name' => strip_tags($v['name']), 'city' => $v['city'] ?? null, 'kind' => $v['kind'],
            'address' => isset($v['address']) ? strip_tags($v['address']) : null, 'phone' => isset($v['phone']) ? strip_tags($v['phone']) : null,
            'description' => isset($v['description']) ? strip_tags($v['description']) : null, 'active' => (bool) ($v['active'] ?? true),
            'lat' => $pos[0] ?? null, 'lng' => $pos[1] ?? null, 'hub_id' => $hub ? $hub->id : null, 'daily_cost' => $v['daily_cost'] ?? null, 'updated_at' => now()];
        if ($id) {
            $this->own('transport_locations', $id, $cid);
            DB::table('transport_locations')->where('id', $id)->update($set);
        } else {
            $id = DB::table('transport_locations')->insertGetId($set + ['company_id' => $cid, 'created_at' => now()]);
        }

        return response()->json(['id' => $id]);
    }

    /** POST transport/locations/{id}/image {image}: the location's picture (files/company_{id}/transport). */
    public function locationImage(Request $request, int $id)
    {
        $cid = $this->writeCompany($request);
        $this->own('transport_locations', $id, $cid);
        $request->validate(['image' => 'required|file|mimes:jpg,jpeg,png,webp|max:5120']);
        $path = \App\Support\CompanyFiles::putUpload($cid, 'transport', $request->file('image'));
        DB::table('transport_locations')->where('id', $id)->update(['image' => $path, 'updated_at' => now()]);

        return response()->json(['image' => $path, 'image_url' => asset($path)]);
    }

    public function deleteLocation(Request $request, int $id)
    {
        $cid = $this->writeCompany($request);
        $this->own('transport_locations', $id, $cid);
        abort_if(DB::table('transport_routes')->whereNull('deleted_at')->where(fn ($q) => $q->where('origin_id', $id)->orWhere('destination_id', $id))->exists(),
            422, 'This location is used by a route: remove the route first.');
        DB::table('transport_locations')->where('id', $id)->update(['deleted_at' => now()]);

        return response()->json(['success' => true]);
    }

    // ------------------------------------------------------------------ routes

    public function routes(Request $request)
    {
        $this->can($request, 'transport_view');

        return response()->json(['routes' => CompanyNames::attach($this->routeRows(null, $request)->all())]);
    }

    public function saveRoute(Request $request, ?int $id = null)
    {
        $cid = $this->writeCompany($request);
        $v = $request->validate([
            'origin_id' => 'required|integer', 'destination_id' => 'required|integer|different:origin_id',
            'distance_km' => 'nullable|numeric|min:0|max:99999', 'duration_min' => 'nullable|integer|min:0|max:10000', 'active' => 'boolean',
            'toll_cost' => 'nullable|numeric|min:0|max:1000000',
            'parcel_rate_m3' => 'nullable|numeric|min:0|max:1000000',
            'stops' => 'nullable|array', 'stops.*.location_id' => 'required|integer', 'stops.*.km' => 'required|numeric|min:0', 'stops.*.minutes' => 'required|integer|min:0', 'stops.*.dwell_min' => 'nullable|integer|min:0|max:600',
        ]);
        $this->own('transport_locations', (int) $v['origin_id'], $cid);
        $this->own('transport_locations', (int) $v['destination_id'], $cid);
        $dup = DB::table('transport_routes')->where('company_id', $cid)->whereNull('deleted_at')
            ->where('origin_id', $v['origin_id'])->where('destination_id', $v['destination_id'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
        if ($dup) {
            throw ValidationException::withMessages(['destination_id' => 'This route already exists.']);
        }
        $set = ['origin_id' => $v['origin_id'], 'destination_id' => $v['destination_id'], 'distance_km' => $v['distance_km'] ?? null,
            'duration_min' => $v['duration_min'] ?? null, 'toll_cost' => $v['toll_cost'] ?? null, 'parcel_rate_m3' => $v['parcel_rate_m3'] ?? null, 'active' => (bool) ($v['active'] ?? true), 'updated_at' => now()];
        if ($id) {
            $this->own('transport_routes', $id, $cid);
            DB::table('transport_routes')->where('id', $id)->update($set);
        } else {
            $id = DB::table('transport_routes')->insertGetId($set + ['company_id' => $cid, 'created_at' => now()]);
        }
        // The route's stops, in the order of their km (a bus stops there and sells the seats emptied).
        if (array_key_exists('stops', $v)) {
            $stops = collect($v['stops'] ?? [])->sortBy('km')->values();
            foreach ($stops as $s) {
                $this->own('transport_locations', (int) $s['location_id'], $cid);
                abort_if(in_array((int) $s['location_id'], [(int) $v['origin_id'], (int) $v['destination_id']], true), 422, 'A stop is a place between the origin and the destination.');
            }
            DB::table('transport_route_stops')->where('route_id', $id)->delete();
            DB::table('transport_route_stops')->insert($stops->map(fn ($s, $i) => ['company_id' => $cid, 'route_id' => $id, 'location_id' => $s['location_id'], 'seq' => $i + 1, 'km' => $s['km'], 'minutes' => $s['minutes'],
                'dwell_min' => $s['dwell_min'] ?? 25, 'created_at' => now(), 'updated_at' => now()])->all());
            \App\Support\TransportLegs::forget();
        }

        return response()->json(['id' => $id]);
    }

    public function deleteRoute(Request $request, int $id)
    {
        $cid = $this->writeCompany($request);
        $this->own('transport_routes', $id, $cid);
        abort_if(DB::table('transport_trips')->whereNull('deleted_at')->where('route_id', $id)->exists(), 422, 'This route has trips: deactivate it instead.');
        DB::table('transport_routes')->where('id', $id)->update(['deleted_at' => now()]);

        return response()->json(['success' => true]);
    }

    // ------------------------------------------------------------------ trips

    public function trips(Request $request)
    {
        $this->can($request, 'transport_view');
        $q = $this->scoped('transport_trips', $request)
            ->join('transport_routes as r', 'r.id', '=', 'transport_trips.route_id')
            ->join('transport_locations as o', 'o.id', '=', 'r.origin_id')
            ->join('transport_locations as d', 'd.id', '=', 'r.destination_id')
            ->leftJoin('vehicles as v', 'v.id', '=', 'transport_trips.vehicle_id');
        foreach (['route_id', 'vehicle_id', 'status'] as $f) {
            if ($request->filled($f)) {
                $q->where('transport_trips.'.$f, $request->input($f));
            }
        }
        if ($request->filled('from')) {
            $q->whereDate('transport_trips.departure_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $q->whereDate('transport_trips.departure_at', '<=', $request->input('to'));
        }
        // A crew member who can only view (pilot / hostess, 2026-11-03) sees their own trips.
        $user = $request->user('api');
        $ownEmployee = HelpdeskAccess::can($user, 'transport_manage') ? null
            : DB::table('employees')->where('user_id', $user->id)->whereNull('deleted_at')->value('id');
        if ($ownEmployee && DB::table('transport_trip_crew')->where('employee_id', $ownEmployee)->exists()) {
            $request->merge(['employee_id' => $ownEmployee]);
        }
        if ($request->filled('employee_id')) {
            $q->whereExists(fn ($x) => $x->from('transport_trip_crew as c')->whereColumn('c.trip_id', 'transport_trips.id')->where('c.employee_id', $request->input('employee_id')));
        }
        $total = (clone $q)->count();
        $per = max(5, min(200, (int) $request->input('limit', 20)));
        $rows = $q->orderBy('transport_trips.departure_at', $request->input('SortType') === 'asc' ? 'asc' : 'desc')
            ->forPage(max(1, (int) $request->input('page', 1)), $per)
            ->get(['transport_trips.*', 'o.name as origin', 'd.name as destination', 'v.name as vehicle_name', 'v.plate_number']);
        $crew = DB::table('transport_trip_crew as c')->join('employees as e', 'e.id', '=', 'c.employee_id')
            ->whereIn('c.trip_id', $rows->pluck('id'))->get(['c.trip_id', 'c.employee_id', 'c.role', 'c.trip_rate', 'e.firstname', 'e.lastname'])->groupBy('trip_id');
        $out = $rows->map(fn ($t) => [
            'id' => (int) $t->id, 'company_id' => (int) $t->company_id, 'route_id' => (int) $t->route_id, 'route' => $t->origin.' → '.$t->destination,
            'vehicle_id' => (int) $t->vehicle_id, 'vehicle' => trim(($t->vehicle_name ?? '').' '.($t->plate_number ? '('.$t->plate_number.')' : '')),
            'departure_at' => $t->departure_at, 'arrival_at' => $t->arrival_at, 'status' => $t->status, 'notes' => $t->notes,
            'fuel_cost' => $t->fuel_cost !== null ? (float) $t->fuel_cost : null,
            // Beside the typed fuel (2026-12-21): Repsol's real load of this departure and, apart, the per-km calculation.
            'fuel_repsol' => isset($t->fuel_repsol) && $t->fuel_repsol !== null ? (float) $t->fuel_repsol : null,
            'fuel_km' => $t->fuel_validated !== null ? (float) $t->fuel_validated : null,
            'crew' => collect($crew[$t->id] ?? [])->map(fn ($c) => ['employee_id' => (int) $c->employee_id, 'role' => $c->role, 'name' => trim($c->firstname.' '.$c->lastname), 'trip_rate' => (float) $c->trip_rate])->values(),
        ])->all();

        return response()->json(['trips' => CompanyNames::attach($out), 'totalRows' => $total]);
    }

    public function saveTrip(Request $request, ?int $id = null)
    {
        $cid = $this->writeCompany($request);
        $v = $request->validate([
            'route_id' => 'required|integer', 'vehicle_id' => 'required|integer',
            'departure_at' => 'required|date', 'arrival_at' => 'nullable|date|after:departure_at',
            'status' => 'required|in:'.implode(',', self::TRIP_STATUSES), 'notes' => 'nullable|string|max:2000',
            'fuel_cost' => 'nullable|numeric|min:0|max:1000000',
            'pilots' => 'required|array|min:1|max:2', 'pilots.*' => 'integer|distinct',
            'hostesses' => 'nullable|array|max:2', 'hostesses.*' => 'integer|distinct',
        ], [
            'pilots.min' => 'A trip needs 1 or 2 pilots.', 'pilots.max' => 'A trip needs 1 or 2 pilots.',
            'hostesses.max' => 'A trip takes up to 2 hostesses.',
        ]);
        $v['hostesses'] = $v['hostesses'] ?? [];
        $route = $this->own('transport_routes', (int) $v['route_id'], $cid);
        // The crew the company's rules ask for (2026-11-18): a copilot only on long trips where set; hostesses only where used.
        $rules = self::crewRules($cid);
        $minutes = ! empty($v['arrival_at']) ? (int) Carbon::parse($v['departure_at'])->diffInMinutes(Carbon::parse($v['arrival_at'])) : (int) ($route->duration_min ?: 240);
        if (count($v['pilots']) < self::pilotsNeeded($rules, $minutes)) {
            throw ValidationException::withMessages(['pilots' => __('This trip needs a pilot and a copilot.')]);
        }
        if ($rules['hostesses'] && ! $v['hostesses']) {
            throw ValidationException::withMessages(['hostesses' => 'A trip needs 1 or 2 hostesses.']);
        }
        $this->own('vehicles', (int) $v['vehicle_id'], $cid);
        if (array_intersect($v['pilots'], $v['hostesses'])) {
            throw ValidationException::withMessages(['hostesses' => 'The same person can\'t be pilot and hostess.']);
        }
        $people = DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')
            ->whereIn('id', array_merge($v['pilots'], $v['hostesses']))->get(['id', 'firstname', 'lastname', 'staff_type', 'trip_rate'])->keyBy('id');
        foreach (['pilots' => 'pilot', 'hostesses' => 'hostess'] as $field => $type) {
            foreach ($v[$field] as $eid) {
                if (($people[$eid]->staff_type ?? null) !== $type) {
                    throw ValidationException::withMessages([$field => 'Choose '.($type === 'pilot' ? 'pilots' : 'hostesses').' of the company (HRM › Employees › Staff type).']);
                }
            }
        }

        // The trip's window: departure .. arrival (else + the route's duration, else 4 h).
        $from = Carbon::parse($v['departure_at']);
        $to = ! empty($v['arrival_at']) ? Carbon::parse($v['arrival_at']) : $from->copy()->addMinutes((int) ($route->duration_min ?: 240));
        if ($v['status'] !== 'cancelled') {
            $overlap = fn ($q) => $q->where('t.company_id', $cid)->whereNull('t.deleted_at')->where('t.status', '!=', 'cancelled')
                ->when($id, fn ($x) => $x->where('t.id', '!=', $id))
                ->where('t.departure_at', '<', $to)
                ->whereRaw('COALESCE(t.arrival_at, DATE_ADD(t.departure_at, INTERVAL COALESCE((select duration_min from transport_routes where id = t.route_id), 240) MINUTE)) > ?', [$from]);
            if (DB::table('transport_trips as t')->where($overlap)->where('t.vehicle_id', $v['vehicle_id'])->exists()) {
                throw ValidationException::withMessages(['vehicle_id' => 'This vehicle is already on another trip at that time.']);
            }
            $busy = DB::table('transport_trips as t')->join('transport_trip_crew as c', 'c.trip_id', '=', 't.id')->where($overlap)
                ->whereIn('c.employee_id', array_merge($v['pilots'], $v['hostesses']))->pluck('c.employee_id')->unique();
            if ($busy->isNotEmpty()) {
                $names = $busy->map(fn ($e) => trim(($people[$e]->firstname ?? '').' '.($people[$e]->lastname ?? '')))->implode(', ');
                throw ValidationException::withMessages(['pilots' => "Already on another trip at that time: $names."]);
            }
        }

        $wasStatus = $id ? DB::table('transport_trips')->where('id', $id)->value('status') : null;
        $id = DB::transaction(function () use ($v, $cid, $id, $request, $people, $route, $wasStatus) {
            // A finished trip's km go on the bus's odometer: the maintenance plan runs on it.
            if ($v['status'] === 'completed' && $wasStatus !== 'completed' && (float) $route->distance_km > 0) {
                DB::table('vehicles')->where('id', $v['vehicle_id'])->increment('odometer', (float) $route->distance_km);
            }
            $set = ['route_id' => $v['route_id'], 'vehicle_id' => $v['vehicle_id'], 'departure_at' => $v['departure_at'],
                'arrival_at' => $v['arrival_at'] ?? null, 'status' => $v['status'], 'notes' => isset($v['notes']) ? strip_tags($v['notes']) : null,
                'fuel_cost' => $v['fuel_cost'] ?? null, 'updated_at' => now()];
            if ($id) {
                $this->own('transport_trips', $id, $cid);
                DB::table('transport_trips')->where('id', $id)->update($set);
            } else {
                $id = DB::table('transport_trips')->insertGetId($set + ['company_id' => $cid, 'created_by' => $request->user('api')->id, 'created_at' => now()]);
            }
            // The crew, keeping the rate a member had when they were first put on this trip.
            $old = DB::table('transport_trip_crew')->where('trip_id', $id)->pluck('trip_rate', 'employee_id');
            DB::table('transport_trip_crew')->where('trip_id', $id)->delete();
            $rows = [];
            foreach (['pilots' => 'pilot', 'hostesses' => 'hostess'] as $field => $role) {
                foreach ($v[$field] as $eid) {
                    $rows[] = ['trip_id' => $id, 'employee_id' => $eid, 'role' => $role, 'trip_rate' => $old[$eid] ?? $people[$eid]->trip_rate];
                }
            }
            DB::table('transport_trip_crew')->insert($rows);

            return $id;
        });

        return response()->json(['id' => $id]);
    }

    public function deleteTrip(Request $request, int $id)
    {
        $cid = $this->writeCompany($request);
        $this->own('transport_trips', $id, $cid);
        DB::table('transport_trips')->where('id', $id)->update(['deleted_at' => now()]);

        return response()->json(['success' => true]);
    }

    // ------------------------------------------------------------------ POS tickets (2026-11-03)

    /** GET transport/pos-tickets: the acting company's ticket products (product id => route) -- the POS asks the passenger for them. */
    public function posTickets(Request $request)
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), 'Pos_view'), 403);
        $cid = (int) $this->resolveActingCompanyId($request);

        return response()->json(['tickets' => ModuleFlags::enabled($cid, 'transport') ? (object) \App\Support\TransportTickets::products($cid) : (object) []]);
    }

    /** GET transport/departures?route_id= : the route's scheduled departures (next 14 days) for the POS. */
    public function departures(Request $request)
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), 'Pos_view'), 403);

        return response()->json(['departures' => \App\Support\TransportTickets::departures((int) $this->resolveActingCompanyId($request), (int) $request->query('route_id'))]);
    }

    /** GET transport/passenger?dni= : the names of the last ticket with that DNI in the company (auto-fill). */
    public function passenger(Request $request)
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), 'Pos_view'), 403);
        $type = isset(\App\Support\TransportTickets::DOCS[$request->query('doc_type')]) ? $request->query('doc_type') : 'dni';
        $dni = \App\Support\TransportTickets::docNumber($type, (string) $request->query('dni'));
        $valid = preg_match(\App\Support\TransportTickets::DOCS[$type], $dni);
        $cid = (int) $this->resolveActingCompanyId($request);
        $p = $valid ? DB::table('transport_tickets')->where('company_id', $cid)
            ->where('doc_type', $type)->where('dni', $dni)->orderByDesc('id')->first(['first_name', 'last_name', 'passenger_type']) : null;

        return response()->json(['passenger' => $p, 'loyalty' => $valid ? \App\Support\TransportTickets::loyalty($cid, $type, $dni) : null]);
    }

    /** GET transport/seats?trip_id=&route_id= : the seat map for the passenger's stretch on that trip. */
    public function seats(Request $request)
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), 'Pos_view'), 403);

        return response()->json(['seats' => \App\Support\TransportTickets::seats((int) $this->resolveActingCompanyId($request), (int) $request->query('trip_id'), (int) $request->query('route_id'))]);
    }

    // ------------------------------------------------------------------ board

    /** Safe hours a pilot may drive in 30 days (8 h x 26 working days); the period's limit is in proportion. */
    public const PILOT_HOURS_30_DAYS = 208;

    /**
     * GET transport/board?from&to -- the dashboard's transport board (2026-11-01) for the
     * acting company: the map (agencies, routes with km / hours and the trips on the
     * road now), where each bus is, per agency its terminals, the buses and crew that left from
     * it and its departures, the totals, and the pilots' driving hours against the safe
     * limit (the top one is the "record", red when over 90 %).
     */
    public function board(Request $request)
    {
        $this->can($request, 'transport_view');
        $cid = (int) $this->resolveActingCompanyId($request);
        $from = $request->input('from') ?: now()->subDays(29)->toDateString();
        $to = $request->input('to') ?: now()->toDateString();
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $locs = $this->locationRows($cid)->where('active', 1)->values();
        $byId = $locs->keyBy('id');
        $now = now();

        $trips = DB::table('transport_trips as t')->join('transport_routes as r', 'r.id', '=', 't.route_id')
            ->where('t.company_id', $cid)->whereNull('t.deleted_at')->where('t.status', '!=', 'cancelled')
            ->whereBetween('t.departure_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->get(['t.id', 't.route_id', 't.vehicle_id', 't.departure_at', 't.arrival_at', 't.status', 'r.origin_id', 'r.distance_km']);
        $crew = DB::table('transport_trip_crew')->whereIn('trip_id', $trips->pluck('id'))->get(['trip_id', 'employee_id', 'role'])->groupBy('trip_id');

        // Routes: one line per pair of agencies, km (typed, else estimated from the map), trips both ways, the route's toll and
        // fuel at the fleet's cost per km of the last 30 days (TransportProfit, cached; 2026-11-26: "Combustible (aprox.)").
        $fuelPerKm = \Illuminate\Support\Facades\Cache::remember("transport_fuel_per_km_$cid", 12 * 3600, fn () => \App\Support\TransportFuel::perKm(function () use ($cid) {
            $fuel = $km = 0.0;
            foreach (\App\Services\TransportProfit::compute($cid, now()->subDays(30)->toDateString(), now()->subDay()->toDateString(), null)['routes'] ?? [] as $rt) {
                foreach ($rt['trips'] as $tr) {
                    if ($tr['km'] && ($tr['costs']['fuel'] ?? 0) > 0) {
                        $fuel += $tr['costs']['fuel'];
                        $km += $tr['km'];
                    }
                }
            }

            return $km > 0 ? round($fuel / $km, 3) : null;
        }));
        $routes = [];
        foreach ($this->routeRows($cid) as $r) {
            if (! $r['active']) {
                continue;
            }
            $a = min($r['origin_id'], $r['destination_id']);
            $b = max($r['origin_id'], $r['destination_id']);
            $key = "$a-$b";
            $km = $r['distance_km'] !== null ? (float) $r['distance_km'] : null;
            $estimated = false;
            if ($km === null && isset($byId[$a], $byId[$b]) && $byId[$a]->lat !== null && $byId[$b]->lat !== null) {
                // Roads are about 25 % longer than the straight line.
                $km = round(\App\Support\PlaceCoordinates::km((float) $byId[$a]->lat, (float) $byId[$a]->lng, (float) $byId[$b]->lat, (float) $byId[$b]->lng) * 1.25);
                $estimated = true;
            }
            $routes[$key] ??= ['a' => $a, 'b' => $b, 'km' => $km, 'estimated' => $estimated, 'minutes' => $r['duration_min'] ? (int) $r['duration_min'] : null, 'route_ids' => [], 'trips' => 0,
                'toll' => $r['toll_cost'] !== null ? (float) $r['toll_cost'] : null, 'fuel' => $km !== null && $fuelPerKm ? round($km * $fuelPerKm) : null];
            if ($routes[$key]['toll'] === null && $r['toll_cost'] !== null) {
                $routes[$key]['toll'] = (float) $r['toll_cost'];
            }
            $routes[$key]['route_ids'][] = (int) $r['id'];
            $routes[$key]['trips'] += $trips->where('route_id', $r['id'])->count();
        }

        // Trips on the road now: where along their line, the bus and its crew.
        $live = DB::table('transport_trips as t')->join('transport_routes as r', 'r.id', '=', 't.route_id')->leftJoin('vehicles as v', 'v.id', '=', 't.vehicle_id')
            ->where('t.company_id', $cid)->whereNull('t.deleted_at')->whereIn('t.status', ['scheduled', 'in_progress'])
            ->where('t.departure_at', '<=', $now)->where('t.arrival_at', '>', $now)
            ->get(['t.id', 't.vehicle_id', 't.departure_at', 't.arrival_at', 'r.origin_id', 'r.destination_id', 'v.name as vehicle']);
        $liveCrew = DB::table('transport_trip_crew as c')->join('employees as e', 'e.id', '=', 'c.employee_id')->whereIn('c.trip_id', $live->pluck('id'))
            ->orderBy('c.role')->get(['c.trip_id', 'c.role', 'e.firstname', 'e.lastname'])->groupBy('trip_id');
        $live = $live->map(fn ($t) => ['id' => (int) $t->id, 'vehicle_id' => (int) $t->vehicle_id, 'vehicle' => $t->vehicle,
            'origin_id' => (int) $t->origin_id, 'destination_id' => (int) $t->destination_id,
            'origin' => $byId[$t->origin_id]->name ?? '', 'destination' => $byId[$t->destination_id]->name ?? '',
            'progress' => round(Carbon::parse($t->departure_at)->diffInSeconds($now) / max(1, Carbon::parse($t->departure_at)->diffInSeconds(Carbon::parse($t->arrival_at))), 3),
            'departure_at' => $t->departure_at, 'arrival_at' => $t->arrival_at,
            'pilots' => ($liveCrew[$t->id] ?? collect())->where('role', 'pilot')->map(fn ($c) => trim($c->firstname.' '.$c->lastname))->values(),
            'hostesses' => ($liveCrew[$t->id] ?? collect())->where('role', 'hostess')->map(fn ($c) => trim($c->firstname.' '.$c->lastname))->values(),
        ])->values();

        // Where each bus is now: on a trip, in maintenance, or at the agency its last trip
        // arrived at (else the one its next trip leaves from).
        $vehicles = DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')->whereNotIn('status', ['sold', 'inactive'])
            ->orderBy('name')->get(['id', 'name', 'plate_number', 'status']);
        $vids = $vehicles->pluck('id');
        $shop = DB::table('vehicle_maintenances as m')->leftJoin('providers as p', 'p.id', '=', 'm.provider_id')
            ->whereIn('m.vehicle_id', $vids)->whereNull('m.deleted_at')->where('m.status', 'in_progress')
            ->get(['m.vehicle_id', 'm.title', 'm.performed_by', 'p.name as provider'])->keyBy('vehicle_id');
        $lastAt = DB::table('transport_trips as t')->join('transport_routes as r', 'r.id', '=', 't.route_id')
            ->whereIn('t.vehicle_id', $vids)->whereNull('t.deleted_at')->where('t.status', 'completed')->where('t.arrival_at', '<=', $now)
            ->orderBy('t.arrival_at')->get(['t.vehicle_id', 'r.destination_id'])->keyBy('vehicle_id');
        $nextFrom = DB::table('transport_trips as t')->join('transport_routes as r', 'r.id', '=', 't.route_id')
            ->whereIn('t.vehicle_id', $vids)->whereNull('t.deleted_at')->where('t.status', 'scheduled')->where('t.departure_at', '>', $now)
            ->orderByDesc('t.departure_at')->get(['t.vehicle_id', 't.departure_at', 'r.origin_id'])->keyBy('vehicle_id');
        $liveByBus = $live->keyBy('vehicle_id');
        $fleet = $vehicles->map(function ($v) use ($liveByBus, $shop, $lastAt, $nextFrom, $byId) {
            $row = ['id' => (int) $v->id, 'name' => $v->name, 'plate' => $v->plate_number, 'state' => 'agency', 'location_id' => null, 'location' => null, 'detail' => null];
            if (isset($liveByBus[$v->id])) {
                $t = $liveByBus[$v->id];

                return ['state' => 'transit', 'location' => $t['origin'].' → '.$t['destination'], 'detail' => $t['arrival_at']] + $row;
            }
            if ($v->status === 'maintenance' || isset($shop[$v->id])) {
                $m = $shop[$v->id] ?? null;

                return ['state' => 'maintenance', 'location' => $m ? ($m->performed_by === 'workshop' && $m->provider ? $m->provider : null) : null, 'detail' => $m->title ?? null] + $row;
            }
            $at = $lastAt[$v->id]->destination_id ?? ($nextFrom[$v->id]->origin_id ?? null);

            return ['location_id' => $at ? (int) $at : null, 'location' => $at ? ($byId[$at]->name ?? null) : null,
                'detail' => $nextFrom[$v->id]->departure_at ?? null] + $row;
        })->values();

        // Incidents per agency (2026-11-26): the complaints book of the period, its "agency" field matched to an agency or one
        // of its terminals by name ("PLAZA LIMA NORTE" -> the PZ Norte terminal -> Lima).
        $claims = [];
        try {
            $norm = fn ($s) => preg_replace('/[^A-Z0-9]/', '', strtoupper(\Illuminate\Support\Str::ascii((string) $s)));
            foreach (\App\Services\TransportClaims::compute($cid, $from, $to)['agencies'] ?? [] as $a) {
                $n = $norm($a['name'] ?? '');
                if ($n === '') {
                    continue;
                }
                $hit = $locs->first(fn ($l) => $norm($l->name) === $n) ?? $locs->first(fn ($l) => strlen($norm($l->name)) >= 4 && (str_contains($n, $norm($l->name)) || str_contains($norm($l->name), $n)));
                if ($hit) {
                    $hub = $hit->kind === 'agency' ? $hit->id : $hit->hub_id;
                    $hub && $claims[$hub] = ($claims[$hub] ?? 0) + (int) ($a['n'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        // Per agency: its terminals, the buses parked there now, crew that left from it, departures, incidents.
        $hubs = $locs->where('kind', 'agency')->map(function ($t) use ($locs, $trips, $crew, $fleet, $claims) {
            $out = $trips->where('origin_id', $t->id);
            $people = $out->flatMap(fn ($x) => ($crew[$x->id] ?? collect())->pluck('employee_id'))->unique();

            return ['id' => (int) $t->id, 'name' => $t->name, 'city' => $t->city, 'image_url' => $t->image_url,
                'terminals' => $locs->where('kind', 'terminal')->where('hub_id', $t->id)->count(),
                'parked' => $fleet->where('state', 'agency')->where('location_id', $t->id)->count(),
                'crew' => $people->count(), 'departures' => $out->count(), 'claims' => $claims[$t->id] ?? 0];
        })->values();

        // Pilots: their fatigue alerts in the period (user's rule, 2026-11-13), not a sum of hours.
        $days = max(1, Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1);
        $fatigue = \App\Services\PilotFatigue::analyze($cid, $from, $to);
        $pilots = $fatigue['pilots'];
        $limit = 0;

        $staff = DB::table('employees')->where('company_id', $cid)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('leaving_date')->orWhere('leaving_date', '>=', now()->toDateString()))
            ->whereNotNull('staff_type')->selectRaw('staff_type, count(*) n')->groupBy('staff_type')->pluck('n', 'staff_type');

        return response()->json([
            'enabled' => true, 'from' => $from, 'to' => $to, 'days' => $days,
            'locations' => $locs->map(fn ($l) => ['id' => (int) $l->id, 'name' => $l->name, 'city' => $l->city, 'kind' => $l->kind,
                'lat' => $l->lat !== null ? (float) $l->lat : null, 'lng' => $l->lng !== null ? (float) $l->lng : null, 'hub_id' => $l->hub_id ? (int) $l->hub_id : null])->values(),
            'routes' => array_values($routes), 'live' => $live, 'hubs' => $hubs, 'fleet' => $fleet,
            'totals' => [
                'agencies' => $locs->where('kind', 'agency')->count(), 'terminals' => $locs->where('kind', 'terminal')->count(), 'online' => $locs->where('kind', 'online')->count(),
                'buses' => DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')->count(),
                'staff' => array_map('intval', $staff->all()), 'trips' => $trips->count(),
                'km' => (int) round($trips->where('status', 'completed')->sum(fn ($t) => (float) $t->distance_km)),
            ],
            'pilot_limit' => $limit, 'pilots' => $pilots, 'fatigue_rules' => $fatigue['rules'],
        ]);
    }

    /** Who sees the pilots' alerts: the control board's and fleet board's people, and the owner's. */
    private function canFatigue(Request $request): void
    {
        $user = $request->user('api');
        abort_unless(collect(['transport_fleet_board', 'transport_monitor', 'transport_profit', 'transport_manage'])->contains(fn ($p) => HelpdeskAccess::can($user, $p)), 403, __('You do not have permission for this.'));
    }

    /**
     * GET transport/pilot-fatigue?from&to[&employee_id] -- every pilot's alerts in the period, or one pilot's with the
     * reason and the trips behind each alert (App\Services\PilotFatigue).
     */
    public function pilotFatigue(Request $request)
    {
        $this->canFatigue($request);
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, __('Pick a company in the header first.'));
        $from = $request->input('from') ?: now()->subDays(29)->toDateString();
        $to = $request->input('to') ?: now()->toDateString();
        $res = \App\Services\PilotFatigue::analyze($cid, $from, $to, $request->filled('employee_id') ? (int) $request->input('employee_id') : null);

        return response()->json($res + ['from' => $from, 'to' => $to]);
    }

    /** PUT transport/pilot-fatigue/rules -- the company's limits (the owner's call: transport_manage). */
    public function pilotFatigueRules(Request $request)
    {
        $this->can($request, 'transport_manage');
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, __('Pick a company in the header first.'));
        $v = $request->validate(['continuous' => 'required|numeric|min:1|max:48', 'h48' => 'required|numeric|min:1|max:48', 'h72' => 'required|numeric|min:1|max:72',
            'swap_after' => 'required|numeric|min:1|max:24', 'gap_min' => 'required|integer|min:5|max:600', 'swap_late_min' => 'required|integer|min:5|max:240']);

        return response()->json(['rules' => \App\Services\PilotFatigue::saveRules($cid, $v)]);
    }

    // ------------------------------------------------------------------ owner's panel

    /**
     * GET transport/owner -- the business figures on top of the dashboard (2026-11-04): income and
     * tickets today / this month by agency, today's trips, the month's fleet costs, the
     * best-selling routes and what falls due on the buses. Money: needs the dashboard
     * permission too, so a pilot's transport_view never shows it. Only the locations the
     * user may see.
     */
    public function owner(Request $request)
    {
        $this->can($request, 'transport_view');
        abort_unless(HelpdeskAccess::can($request->user('api'), 'dashboard'), 403);
        // A role with its own dashboard tabs (roles.dashboard_tabs, 2026-11-19) sees the owner's figures only when it has that tab
        // (Turismo's Operaciones has the dashboard but no money).
        $user = $request->user('api');
        $tabs = \App\Support\BoardGroups::forUser($user);
        abort_if(is_array($tabs) && ! in_array('transport_owner', $tabs, true), 403);
        $cid = (int) $this->resolveActingCompanyId($request);
        if ($cid === 999 || ! ModuleFlags::enabled($cid, 'transport')) {
            return response()->json(['enabled' => false]);
        }
        $scope = $this->warehouseScopeIds();
        $today = now()->toDateString();
        // The dashboard's date filter (user's request, 2026-11-12): "month" figures become the period's; without a filter
        // (All) the month in progress and the last 12 months, as before. "Today" stays today.
        $ranged = $request->filled('from') && $request->filled('to');
        $from = $ranged ? Carbon::parse($request->query('from'))->toDateString() : null;
        $to = $ranged ? min(Carbon::parse($request->query('to'))->toDateString(), $today) : null;
        if ($ranged && $from > $to) {
            $from = $to;
        }
        $month = $ranged ? $from : now()->startOfMonth()->toDateString();
        $periodEnd = $ranged ? $to : $today;
        $sales = fn () => DB::table('sales as s')->where('s.company_id', $cid)->whereNull('s.deleted_at')->where('s.statut', 'completed')
            ->when($scope !== null, fn ($q) => $q->whereIn('s.warehouse_id', $scope))
            ->where(fn ($q) => $q->where(fn ($p) => $p->whereDate('s.date', '>=', $month)->whereDate('s.date', '<=', $periodEnd))->orWhereDate('s.date', $today));
        $inPeriod = 'DATE(s.date) BETWEEN ? AND ?';

        $income = $sales()->selectRaw("s.warehouse_id, SUM(CASE WHEN $inPeriod THEN s.GrandTotal ELSE 0 END) month_total, SUM(CASE WHEN DATE(s.date) = ? THEN s.GrandTotal ELSE 0 END) today_total", [$month, $periodEnd, $today])
            ->groupBy('s.warehouse_id')->get()->keyBy('warehouse_id');
        $products = \App\Support\TransportTickets::products($cid);
        $lines = $sales()->join('sale_details as d', 'd.sale_id', '=', 's.id')->whereIn('d.product_id', array_keys($products))
            ->selectRaw("s.warehouse_id, d.product_id, SUM(CASE WHEN $inPeriod THEN d.quantity ELSE 0 END) qty, SUM(CASE WHEN $inPeriod THEN d.total ELSE 0 END) total, SUM(CASE WHEN DATE(s.date) = ? THEN d.quantity ELSE 0 END) qty_today", [$month, $periodEnd, $month, $periodEnd, $today])
            ->groupBy('s.warehouse_id', 'd.product_id')->get();

        // One row per agency; sales of a location that is no agency go together at the end.
        $agencies = DB::table('transport_locations')->where('company_id', $cid)->whereNull('deleted_at')->where('kind', 'agency')->where('active', 1)
            ->when($scope !== null, fn ($q) => $q->whereIn('warehouse_id', $scope))->tap(fn ($q) => \App\Support\TransportAgencies::lineOrder($q))->get(['name', 'warehouse_id']);
        $row = fn (?string $name, $wids) => [
            'name' => $name,
            'today' => round((float) $income->whereIn('warehouse_id', $wids)->sum('today_total'), 2),
            'month' => round((float) $income->whereIn('warehouse_id', $wids)->sum('month_total'), 2),
            'tickets_today' => (int) $lines->whereIn('warehouse_id', $wids)->sum('qty_today'),
            'tickets_month' => (int) $lines->whereIn('warehouse_id', $wids)->sum('qty'),
        ];
        $rows = $agencies->map(fn ($a) => $row($a->name, [$a->warehouse_id]))->values();
        $others = $income->keys()->diff($agencies->pluck('warehouse_id'))->values()->all();
        if ($others) {
            $rows->push($row(null, $others));
        }
        $routes = $lines->groupBy(fn ($l) => $products[$l->product_id]['route_id'] ?? 0)->map(fn ($g) => [
            'route' => str_replace(' VIP', '', $products[$g->first()->product_id]['label'] ?? ''), 'tickets' => (int) $g->sum('qty'), 'income' => round((float) $g->sum('total'), 2),
        ])->where('tickets', '>', 0)->sortByDesc('tickets')->values();

        $trips = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereDate('departure_at', $today)
            ->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');

        // The buses: spend so far this month (a job still scheduled or cancelled cost nothing yet).
        $buses = DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')
            ->when($scope !== null, fn ($q) => $q->where(fn ($x) => $x->whereNull('warehouse_id')->orWhereIn('warehouse_id', $scope)))->pluck('id')->all();
        $fuel = (float) DB::table('vehicle_fuel_logs')->whereNull('deleted_at')->whereIn('vehicle_id', $buses)
            ->whereDate('log_date', '>=', $month)->whereDate('log_date', '<=', $periodEnd)->sum('total_cost');
        $maintenance = (float) DB::table('vehicle_maintenances')->whereNull('deleted_at')->whereIn('vehicle_id', $buses)
            ->whereNotIn('status', ['scheduled', 'cancelled'])
            ->whereDate('service_date', '>=', $month)->whereDate('service_date', '<=', $periodEnd)->sum('cost');
        $alerts = app(FleetVehicleController::class)->alerts(Carbon::today(), Carbon::today()->addDays(30), $buses);

        // The last 12 months (user's requests, 2026-11-11: "cómo le va"; the line is the profit, not the tickets): income, costs
        // and profit of the trips run each month, from TransportProfit -- the same figures as "Profit by route" -- the current
        // month up to today.
        // With the dashboard's filter (2026-11-12): the chart covers the period, by day up to 62 days, else by month.
        $daily = $ranged && Carbon::parse($from)->diffInDays(Carbon::parse($to)) < 62;
        $since = $ranged ? ($daily ? $from : Carbon::parse($from)->startOfMonth()->toDateString()) : now()->startOfMonth()->subMonths(11)->toDateString();
        $until = $ranged ? $to : $today;
        $run = collect(\App\Services\TransportProfit::compute($cid, max($since, $ranged ? $from : $since), $until, $scope)['routes'] ?? [])
            ->flatMap(fn ($r) => $r['trips'])->where('result', '!=', 'pending');
        $byMonth = $run->groupBy(fn ($t) => substr((string) $t['departure_at'], 0, $daily ? 10 : 7));
        $months = [];
        for ($m = Carbon::parse($since); $m->lte(Carbon::parse($until)); $daily ? $m->addDay() : $m->addMonth()) {
            $key = $m->format($daily ? 'Y-m-d' : 'Y-m');
            $g = $byMonth[$key] ?? collect();
            $in = (float) $g->sum(fn ($t) => $t['income']['total']);
            $out = (float) $g->sum(fn ($t) => $t['costs']['total']);
            // Why the month reaches its amount (user's request, 2026-11-12: a click on the chart explains it): income and
            // costs by kind, trips, passengers, occupancy and the routes behind the profit.
            $sumKey = fn (string $part) => collect($g->pluck($part)->all())->reduce(function ($acc, $x) {
                foreach ($x as $k => $v) {
                    if ($k !== 'total') {
                        $acc[$k] = round(($acc[$k] ?? 0) + (float) $v, 2);
                    }
                }

                return $acc;
            }, []);
            $seatKm = (float) $g->sum('seat_km');
            $routesOf = $g->groupBy('route')->map(fn ($r, $name) => [
                'route' => $name, 'trips' => $r->count(), 'sold' => (int) $r->sum('sold'),
                'income' => round((float) $r->sum(fn ($t) => $t['income']['total']), 2),
                'costs' => round((float) $r->sum(fn ($t) => $t['costs']['total']), 2),
                'profit' => round((float) $r->sum('profit'), 2),
            ])->sortByDesc('profit')->values()->all();
            // A month cut by the filter counts only its days inside the period.
            $mStart = $daily ? $m->copy() : Carbon::parse(max($m->toDateString(), $ranged ? $from : $since));
            $mEnd = $daily ? $m->copy() : Carbon::parse(min($m->copy()->endOfMonth()->toDateString(), $until));
            $months[] = ['month' => $key, 'trips' => $g->count(), 'income' => round($in, 2), 'costs' => round($out, 2), 'profit' => round($in - $out, 2),
                'detail' => [
                    'income' => $sumKey('income'), 'costs' => $sumKey('costs'),
                    'sold' => (int) $g->sum('sold'), 'parcels' => (int) $g->sum('parcels'),
                    'gain_trips' => $g->where('result', 'gain')->count(), 'loss_trips' => $g->where('result', 'loss')->count(),
                    'occupancy' => $seatKm > 0 ? (int) round($g->sum('pax_km') / $seatKm * 100) : null,
                    'days' => $mStart->diffInDays($mEnd) + 1,
                    'partial' => ! $daily && ($mStart->day !== 1 || $mEnd->toDateString() !== $m->copy()->endOfMonth()->toDateString()),
                    'routes' => $routesOf,
                ]];
        }

        $incomeOut = ['today' => round((float) $income->sum('today_total'), 2), 'month' => round((float) $income->sum('month_total'), 2)];
        $ticketsOut = ['today' => (int) $lines->sum('qty_today'), 'month' => (int) $lines->sum('qty')];
        $costsOut = ['fuel' => round($fuel, 2), 'maintenance' => round($maintenance, 2), 'total' => round($fuel + $maintenance, 2)];
        $source = 'sales';
        // A company that does not sell on Murano's POS (Turismo, 2026-11-27: Resumen showed S/ 0 -- it had no sales at all):
        // income, tickets, agencies, routes and the fleet's costs come from its departures (AuraSoft / the client's reports,
        // TransportProfit), the same figures as the other boards.
        if ($incomeOut['month'] == 0.0 && $incomeOut['today'] == 0.0) {
            $all = collect(\App\Services\TransportProfit::compute($cid, min($month, $today), max($periodEnd, $today), $scope)['routes'] ?? [])
                ->flatMap(fn ($r) => $r['trips']);
            $day = fn ($t) => substr((string) $t['departure_at'], 0, 10);
            $inP = $all->filter(fn ($t) => $day($t) >= $month && $day($t) <= $periodEnd);
            $inT = $all->filter(fn ($t) => $day($t) === $today);
            if ($inP->isNotEmpty() || $inT->isNotEmpty()) {
                $source = 'trips';
                $inc = fn ($c) => round((float) $c->sum(fn ($t) => $t['income']['total'] ?? 0), 2);
                $originOf = fn ($t) => mb_strtoupper(trim(explode('→', (string) $t['route'])[0]));
                $rows = $agencies->map(function ($a) use ($inP, $inT, $originOf, $inc) {
                    $mine = fn ($c) => $c->filter(fn ($t) => $originOf($t) === mb_strtoupper($a->name));
                    $p = $mine($inP);
                    $t = $mine($inT);

                    return ['name' => $a->name, 'today' => $inc($t), 'month' => $inc($p), 'tickets_today' => (int) $t->sum('sold'), 'tickets_month' => (int) $p->sum('sold')];
                })->values();
                $routes = $inP->groupBy('route')->map(fn ($g, $name) => ['route' => $name, 'tickets' => (int) $g->sum('sold'), 'income' => $inc($g)])
                    ->where('tickets', '>', 0)->sortByDesc('tickets')->values();
                $incomeOut = ['today' => $inc($inT), 'month' => $inc($inP)];
                $ticketsOut = ['today' => (int) $inT->sum('sold'), 'month' => (int) $inP->sum('sold')];
                $kind = fn ($k) => round((float) $inP->sum(fn ($t) => $t['costs'][$k] ?? 0), 2);
                $costsOut = ['fuel' => $kind('fuel'), 'fuel_validated' => round((float) $inP->whereIn('fuel_src', ['per_km', 'validated'])->sum(fn ($t) => $t['costs']['fuel'] ?? 0), 2), 'maintenance' => $kind('maintenance'), 'total' => round((float) $inP->sum(fn ($t) => $t['costs']['total'] ?? 0), 2)];
            }
        }

        return response()->json([
            'months' => $months, 'granularity' => $daily ? 'day' : 'month',
            'period' => ['from' => $month, 'to' => $periodEnd, 'filtered' => $ranged],
            'enabled' => true, 'source' => $source,
            'income' => $incomeOut,
            'tickets' => $ticketsOut,
            'trips' => ['total' => (int) $trips->sum(), 'scheduled' => (int) ($trips['scheduled'] ?? 0), 'in_progress' => (int) ($trips['in_progress'] ?? 0),
                'completed' => (int) ($trips['completed'] ?? 0), 'cancelled' => (int) ($trips['cancelled'] ?? 0)],
            'costs' => $costsOut,
            'agencies' => $rows, 'routes' => $routes->take(5)->values(), 'alerts' => array_slice($alerts, 0, 6), 'alerts_total' => count($alerts),
            // Whether the buses have any papers' date or maintenance plan at all (2026-11-27: without them "0" means "no data").
            'fleet_data' => $buses && (DB::table('vehicles')->whereIn('id', $buses)->where(fn ($q) => $q->whereNotNull('insurance_expiry')->orWhereNotNull('inspection_expiry')->orWhereNotNull('registration_expiry'))->exists()
                || DB::table('vehicle_maintenance_plans')->whereIn('vehicle_id', $buses)->exists()),
        ]);
    }

    // ------------------------------------------------------------------ staff

    /**
     * Active staff by type: administrative and maintenance (normal schedule), pilots and
     * hostesses (paid per trip): trips completed in the period, pay, on a trip right now.
     */
    public function staff(Request $request)
    {
        $this->can($request, 'transport_view');
        $from = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to = $request->input('to') ?: now()->toDateString();
        $q = $this->scoped('employees', $request)
            ->where(fn ($x) => $x->whereNull('employees.leaving_date')->orWhere('employees.leaving_date', '>=', now()->toDateString()))
            ->leftJoin('office_shifts as s', 's.id', '=', 'employees.office_shift_id')
            ->leftJoin('designations as g', 'g.id', '=', 'employees.designation_id');
        $people = $q->orderBy('employees.firstname')->get(['employees.id', 'employees.company_id', 'employees.firstname', 'employees.lastname', 'employees.staff_type',
            'employees.pay_type', 'employees.trip_rate', 'employees.phone', 's.name as shift', 'g.designation']);
        $ids = $people->pluck('id');
        $done = DB::table('transport_trip_crew as c')->join('transport_trips as t', 't.id', '=', 'c.trip_id')
            ->whereIn('c.employee_id', $ids)->whereNull('t.deleted_at')->where('t.status', 'completed')
            ->whereBetween(DB::raw('DATE(t.departure_at)'), [$from, $to])
            ->selectRaw('c.employee_id, count(*) n, sum(COALESCE(c.trip_rate, 0)) pay')->groupBy('c.employee_id')->get()->keyBy('employee_id');
        $now = now();
        $onTrip = DB::table('transport_trip_crew as c')->join('transport_trips as t', 't.id', '=', 'c.trip_id')
            ->join('transport_routes as r', 'r.id', '=', 't.route_id')->join('transport_locations as o', 'o.id', '=', 'r.origin_id')->join('transport_locations as d', 'd.id', '=', 'r.destination_id')
            ->whereIn('c.employee_id', $ids)->whereNull('t.deleted_at')->whereIn('t.status', ['scheduled', 'in_progress'])
            ->where('t.departure_at', '<=', $now)->where(fn ($x) => $x->whereNull('t.arrival_at')->orWhere('t.arrival_at', '>=', $now))
            ->get(['c.employee_id', 'o.name as origin', 'd.name as destination'])->keyBy('employee_id');
        $next = DB::table('transport_trip_crew as c')->join('transport_trips as t', 't.id', '=', 'c.trip_id')
            ->whereIn('c.employee_id', $ids)->whereNull('t.deleted_at')->where('t.status', 'scheduled')->where('t.departure_at', '>', $now)
            ->selectRaw('c.employee_id, min(t.departure_at) at')->groupBy('c.employee_id')->pluck('at', 'employee_id');
        $rows = $people->map(fn ($e) => [
            'id' => (int) $e->id, 'company_id' => (int) $e->company_id, 'name' => trim($e->firstname.' '.$e->lastname),
            'staff_type' => $e->staff_type ?: 'administrative', 'pay_type' => $e->pay_type, 'designation' => $e->designation, 'shift' => $e->shift, 'phone' => $e->phone,
            'trip_rate' => $e->trip_rate !== null ? (float) $e->trip_rate : null,
            'trips' => (int) ($done[$e->id]->n ?? 0), 'trip_pay' => round((float) ($done[$e->id]->pay ?? 0), 2),
            'on_trip' => isset($onTrip[$e->id]) ? $onTrip[$e->id]->origin.' → '.$onTrip[$e->id]->destination : null,
            'next_trip' => $next[$e->id] ?? null,
        ])->values()->all();

        return response()->json(['from' => $from, 'to' => $to, 'staff' => CompanyNames::attach($rows)]);
    }
}
