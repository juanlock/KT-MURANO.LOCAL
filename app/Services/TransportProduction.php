<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Mayte's two reports as boards (Turismo Cautivo, 2026-11-23: "adecua los tableros para que se muestren como producción por
 * bus y reporte del día de ventas"). Both read Murano's departures -- AuraSoft's figures, the client's daily report, the
 * POS tickets -- so they hold whatever reached Murano, not a copy of the Excel.
 *
 *  - byBus(): "Producción por bus" -- per bus, its departures from Lima and from Chiclayo (passengers, tickets, parcels,
 *    excess), the income, the fuel and tolls recorded and what is left (income - fuel - tolls, like the client's sheet).
 *    busTrips(): one bus's round trips, as on the client's per-bus sheet.
 *  - daySales(): "Reporte del día de ventas" -- a day, Lima's and Chiclayo's departures side by side: boarding points and
 *    times, passengers, free seats, amount, toll, fuel, parcels and excess, and the seats by seller (AuraSoft).
 */
class TransportProduction
{
    /** The line's two ends (the boards' two halves). */
    private static function ends(int $cid): array
    {
        $ids = DB::table('transport_locations')->where('company_id', $cid)->whereNull('deleted_at')->where('kind', 'agency')
            ->whereIn(DB::raw('UPPER(name)'), ['LIMA', 'CHICLAYO'])->pluck('id', DB::raw('UPPER(name)'));

        return ['LIMA' => (int) ($ids['LIMA'] ?? 0), 'CHICLAYO' => (int) ($ids['CHICLAYO'] ?? 0)];
    }

    /** One row per departure with its figures (reported, else its tickets / parcels). */
    private static function trips(int $cid, string $from, string $to, ?array $warehouses, ?int $vehicleId = null)
    {
        $rows = DB::table('transport_trips as t')->join('transport_routes as r', 'r.id', '=', 't.route_id')
            ->join('transport_locations as o', 'o.id', '=', 'r.origin_id')->leftJoin('vehicles as v', 'v.id', '=', 't.vehicle_id')
            ->where('t.company_id', $cid)->whereNull('t.deleted_at')->where('t.status', '!=', 'cancelled')
            ->whereBetween('t.departure_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->when($warehouses !== null, fn ($q) => $q->whereIn('o.warehouse_id', $warehouses))
            ->when($vehicleId, fn ($q) => $q->where('t.vehicle_id', $vehicleId))
            ->orderBy('t.departure_at')
            ->get(['t.id', 't.vehicle_id', 't.departure_at', 't.fuel_cost', 't.fuel_validated', 't.fuel_repsol', 't.reported_passengers', 't.reported_income', 't.reported_parcels',
                't.reported_parcel_income', 't.reported_excess_income', 't.source', 't.route_id', 'r.origin_id', 'r.toll_cost as route_toll',
                'o.name as origin', 'v.name as bus', 'v.model as category', 'v.seats', 'v.plate_number']);
        $ids = $rows->pluck('id')->all();
        $tickets = DB::table('transport_tickets')->whereIn('trip_id', $ids ?: [0])->selectRaw('trip_id, COUNT(*) n, SUM(price) s')->groupBy('trip_id')->get()->keyBy('trip_id');
        $parcels = DB::table('transport_parcels')->whereIn('trip_id', $ids ?: [0])->whereNull('deleted_at')->where('status', '!=', 'cancelled')
            ->selectRaw('trip_id, COUNT(*) n, SUM(price) s')->groupBy('trip_id')->get()->keyBy('trip_id');
        $tolls = DB::table('transport_tolls')->whereIn('trip_id', $ids ?: [0])->whereNull('deleted_at')->selectRaw('trip_id, SUM(amount) s')->groupBy('trip_id')->pluck('s', 'trip_id');
        // The Repsol loads each departure got (the helper that explains its fuel, 2026-12-21).
        $loads = DB::table('transport_fuel_loads')->whereIn('trip_id', $ids ?: [0])->orderBy('loaded_at')
            ->get(['trip_id', 'loaded_at', 'city', 'station', 'gallons', 'unit_price', 'amount'])->groupBy('trip_id');

        return $rows->map(function ($t) use ($tickets, $parcels, $tolls, $loads) {
            $pax = $t->reported_passengers !== null ? (int) $t->reported_passengers : (int) ($tickets[$t->id]->n ?? 0);
            $tk = $t->reported_passengers !== null ? (float) $t->reported_income : (float) ($tickets[$t->id]->s ?? 0);
            $pc = (float) ($parcels[$t->id]->s ?? 0) + (float) $t->reported_parcel_income;
            // An accounting report (2026-12-21, the user: "si te dan un valor obtenido por un reporte ese es el que prima"): the
            // Repsol loads really put in the departure (blue), else typed (red). The per-km figure is only a helper (fuel_calc).
            [$fuel, $fuelSrc] = \App\Support\TransportFuel::pickReal($t);

            return (object) ['id' => (int) $t->id, 'vehicle_id' => (int) $t->vehicle_id, 'bus' => (string) $t->bus, 'category' => (string) $t->category,
                'plate' => (string) $t->plate_number, 'seats' => (int) $t->seats, 'origin_id' => (int) $t->origin_id, 'at' => (string) $t->departure_at,
                'pax' => $pax, 'tickets' => round($tk, 2), 'parcels_n' => (int) ($parcels[$t->id]->n ?? 0) + (int) $t->reported_parcels,
                'parcels' => round($pc, 2), 'excess' => round((float) $t->reported_excess_income, 2),
                'fuel' => $fuel !== null ? round($fuel, 2) : null, 'fuel_src' => $fuelSrc,
                'fuel_calc' => $t->fuel_validated !== null ? round((float) $t->fuel_validated, 2) : null,
                'fuel_loads' => ($loads[$t->id] ?? collect())->map(fn ($l) => ['at' => (string) $l->loaded_at, 'city' => (string) $l->city, 'station' => (string) $l->station,
                    'gal' => round((float) $l->gallons, 3), 'price' => round((float) $l->unit_price, 2), 'amount' => round((float) $l->amount, 2)])->values()->all(),
                // No toll recorded for the departure: the route's toll (2026-11-24, Mayte's S/ 329.30 a stretch), flagged.
                'toll' => isset($tolls[$t->id]) ? round((float) $tolls[$t->id], 2) : ($t->route_toll !== null ? round((float) $t->route_toll, 2) : null),
                'toll_est' => ! isset($tolls[$t->id]) && $t->route_toll !== null,
                'route_id' => (int) $t->route_id, 'origin' => (string) $t->origin, 'source' => $t->source];
        });
    }

    /**
     * The fuel popup of a group of departures (2026-12-21): only its Repsol loads. No per-km reference here: a load feeds a
     * round trip, and a day or one direction holds only one leg of it, so a difference would mislead (it stays on the round
     * trips, busTrips(), where both sides cover the same kilometres).
     */
    private static function fuelHelp($g): array
    {
        return ['fuel_loads' => $g->flatMap(fn ($t) => $t->fuel_loads)->values()->all()];
    }

    public static function byBus(int $cid, string $from, string $to, ?array $warehouses): array
    {
        $ends = self::ends($cid);
        $trips = self::trips($cid, $from, $to, $warehouses);
        // One side of a bus (its departures from Lima or from Chiclayo), with that side's own fuel and toll (each departure
        // keeps its share), so "Por Origen" (2026-11-29) shows every origin with its income, egresos and net.
        $side = function ($g) {
            $total = round($g->sum('tickets') + $g->sum('parcels') + $g->sum('excess'), 2);
            $fuel = round($g->sum(fn ($t) => (float) $t->fuel), 2);
            $toll = round($g->sum(fn ($t) => (float) $t->toll), 2);
            $seats = $g->sum('seats');

            return ['trips' => $g->count(), 'pax' => $g->sum('pax'), 'seats' => $seats, 'tickets' => round($g->sum('tickets'), 2),
                'parcels' => round($g->sum('parcels'), 2), 'excess' => round($g->sum('excess'), 2), 'total' => $total,
                'fuel' => $fuel, 'fuel_val' => round($g->where('fuel_src', 'validated')->sum(fn ($t) => (float) $t->fuel), 2), 'toll' => $toll, 'net' => round($total - $fuel - $toll, 2),
                'occupancy' => $seats ? (int) round($g->sum('pax') / $seats * 100) : null, 'missing_fuel' => $g->whereNull('fuel')->count()]
                + self::fuelHelp($g);
        };
        $buses = $trips->groupBy('vehicle_id')->map(function ($g) use ($side, $ends) {
            $lima = $side($g->where('origin_id', $ends['LIMA']));
            $cix = $side($g->where('origin_id', $ends['CHICLAYO']));
            $income = round($lima['total'] + $cix['total'], 2);
            $fuel = round($g->sum(fn ($t) => (float) $t->fuel), 2);
            $toll = round($g->sum(fn ($t) => (float) $t->toll), 2);
            $seats = $g->sum('seats');
            $f = $g->first();

            return ['vehicle_id' => $f->vehicle_id, 'bus' => $f->bus, 'category' => $f->category, 'plate' => $f->plate, 'seats' => $f->seats,
                'lima' => $lima, 'chiclayo' => $cix, 'trips' => $g->count(), 'pax' => $g->sum('pax'),
                'occupancy' => $seats ? (int) round($g->sum('pax') / $seats * 100) : null,
                'income' => $income, 'fuel' => $fuel, 'fuel_val' => round($g->where('fuel_src', 'validated')->sum(fn ($t) => (float) $t->fuel), 2), 'toll' => $toll, 'net' => round($income - $fuel - $toll, 2),
                'missing_fuel' => $g->whereNull('fuel')->count()] + self::fuelHelp($g);
        })->sortBy(fn ($b) => (int) preg_replace('/\D/', '', $b['bus']))->values();
        // Plates of AuraSoft / Jelaf that are not a bus of Murano (2026-11-26: C7P959 with 90 departures in 2026, AMP868): their
        // departures are not Murano departures (a departure needs its bus), so they come straight from the imported rows, in red
        // on the board ("bus no registrado") until Operaciones says which bus it is (project questions bus_c7p959_*).
        $unreg = DB::table('transport_aurasoft_rows')->where('company_id', $cid)->where('is_current', 1)->whereNull('trip_id')->whereNull('vehicle_id')
            ->whereBetween('trip_date', [$from, $to])->get(['plate', 'origin', 'seats', 'ticket_income', 'parcel_income', 'excess_income']);
        foreach ($unreg->groupBy('plate') as $plate => $g) {
            $part = function ($rows) {
                $t = round($rows->sum('ticket_income'), 2);
                $p = round($rows->sum('parcel_income'), 2);
                $e = round($rows->sum('excess_income'), 2);

                return ['trips' => $rows->count(), 'pax' => (int) $rows->sum('seats'), 'seats' => 0, 'tickets' => $t, 'parcels' => $p, 'excess' => $e, 'total' => round($t + $p + $e, 2),
                    'fuel' => 0, 'toll' => 0, 'net' => round($t + $p + $e, 2), 'occupancy' => null, 'missing_fuel' => 0];
            };
            $lima = $part($g->filter(fn ($r) => stripos((string) $r->origin, 'LIMA') !== false));
            $cix = $part($g->reject(fn ($r) => stripos((string) $r->origin, 'LIMA') !== false));
            $income = round($lima['total'] + $cix['total'], 2);
            $buses->push(['vehicle_id' => 'x-'.$plate, 'bus' => $plate, 'category' => __('Bus not registered'), 'plate' => $plate, 'seats' => null,
                'lima' => $lima, 'chiclayo' => $cix, 'trips' => $g->count(), 'pax' => (int) $g->sum('seats'), 'occupancy' => null,
                'income' => $income, 'fuel' => 0, 'toll' => 0, 'net' => $income, 'missing_fuel' => 0, 'unregistered' => true]);
        }
        $sum = fn ($k) => round($buses->sum($k), 2);
        $seats = $trips->sum('seats');

        return ['enabled' => true, 'from' => $from, 'to' => $to, 'buses' => $buses->all(),
            'totals' => ['trips' => $trips->count(), 'pax' => $trips->sum('pax'), 'occupancy' => $seats ? (int) round($trips->sum('pax') / $seats * 100) : null,
                'income' => $sum('income'), 'tickets' => round($trips->sum('tickets'), 2), 'parcels' => round($trips->sum('parcels'), 2),
                'excess' => round($trips->sum('excess'), 2), 'fuel' => $sum('fuel'), 'fuel_val' => $sum('fuel_val'), 'toll' => $sum('toll'), 'net' => $sum('net'),
                'lima' => $sum(fn ($b) => $b['lima']['total']), 'chiclayo' => $sum(fn ($b) => $b['chiclayo']['total']),
                'missing_fuel' => $buses->sum('missing_fuel'),
                // Occupancy of each origin, for the "Por Origen" totals.
                'occ_lima' => ($s = $trips->where('origin_id', $ends['LIMA'])->sum('seats')) ? (int) round($trips->where('origin_id', $ends['LIMA'])->sum('pax') / $s * 100) : null,
                'occ_chiclayo' => ($s = $trips->where('origin_id', $ends['CHICLAYO'])->sum('seats')) ? (int) round($trips->where('origin_id', $ends['CHICLAYO'])->sum('pax') / $s * 100) : null],
            // By service type (the bus's category: CONFORT, MASTER, PREMIUM, EJECUTIVO...), 2026-11-24: what each kind yields.
            'by_service' => $buses->groupBy(fn ($b) => mb_strtoupper(trim((string) $b['category'])) ?: '—')->map(function ($g, $k) use ($trips) {
                $ids = $g->pluck('vehicle_id')->all();
                $tt = $trips->whereIn('vehicle_id', $ids);
                $seats = $tt->sum('seats');
                $n = max(1, $tt->count());

                return ['service' => $k, 'buses' => $g->count(), 'trips' => $tt->count(), 'pax' => $tt->sum('pax'),
                    'occupancy' => $seats ? (int) round($tt->sum('pax') / $seats * 100) : null,
                    'income' => round($g->sum('income'), 2), 'net' => round($g->sum('net'), 2),
                    'income_trip' => round($g->sum('income') / $n, 2), 'net_trip' => round($g->sum('net') / $n, 2),
                    'ticket_avg' => $tt->sum('pax') ? round($tt->sum('tickets') / $tt->sum('pax'), 2) : null];
            })->sortByDesc('income_trip')->values()->all(),
            'by_day' => $trips->groupBy(fn ($t) => substr($t->at, 0, 10))->map(fn ($g, $d) => ['d' => $d,
                'income' => round($g->sum('tickets') + $g->sum('parcels') + $g->sum('excess'), 2), 'fuel' => round($g->sum(fn ($t) => (float) $t->fuel), 2),
                'fuel_val' => round($g->where('fuel_src', 'validated')->sum(fn ($t) => (float) $t->fuel), 2), 'toll' => round($g->sum(fn ($t) => (float) $t->toll), 2), 'pax' => $g->sum('pax')])->values()->all()];
    }

    /** One bus's round trips: each departure from Lima with the next return from Chiclayo (as on the client's sheet). */
    public static function busTrips(int $cid, int $vehicleId, string $from, string $to, ?array $warehouses): array
    {
        $ends = self::ends($cid);
        $trips = self::trips($cid, $from, $to, $warehouses, $vehicleId)->values();
        $rows = [];
        $used = [];
        foreach ($trips as $i => $t) {
            if (isset($used[$t->id])) {
                continue;
            }
            $out = $t->origin_id === $ends['LIMA'] ? $t : null;
            $back = null;
            if ($out) {
                foreach ($trips->slice($i + 1) as $n) {
                    // The return is the next one with passengers (a line without passengers, 2026-11-29: bus 370 31-10 17:30,
                    // only S/ 5 of excess, gets a row of its own).
                    if (! isset($used[$n->id]) && $n->origin_id === $ends['CHICLAYO'] && (int) $n->pax > 0) {
                        $back = strtotime($n->at) - strtotime($out->at) < 4 * 86400 ? $n : null;
                        break;
                    }
                    // A line of AuraSoft without passengers (only parcels / excess, 2026-11-29: bus 280 14-10) does not cut the
                    // round trip: it stays in a row of its own.
                    if ($n->origin_id === $ends['LIMA'] && (int) $n->pax > 0) {
                        break;
                    }
                }
            } else {
                $back = $t;
            }
            foreach (array_filter([$out, $back]) as $x) {
                $used[$x->id] = true;
            }
            $leg = fn ($x) => $x ? ['id' => $x->id, 'at' => $x->at, 'pax' => $x->pax, 'tickets' => $x->tickets, 'parcels' => $x->parcels, 'excess' => $x->excess,
                'total' => round($x->tickets + $x->parcels + $x->excess, 2), 'fuel' => $x->fuel, 'fuel_src' => $x->fuel_src, 'toll' => $x->toll, 'toll_est' => $x->toll_est,
                'source' => $x->source] : null;
            $income = round(($out ? $out->tickets + $out->parcels + $out->excess : 0) + ($back ? $back->tickets + $back->parcels + $back->excess : 0), 2);
            $fuel = round((float) ($out->fuel ?? 0) + (float) ($back->fuel ?? 0), 2);
            $toll = round((float) ($out->toll ?? 0) + (float) ($back->toll ?? 0), 2);
            $both = array_filter([$out, $back]);
            $calc = collect($both)->every(fn ($x) => $x->fuel_calc !== null) ? round(collect($both)->sum(fn ($x) => (float) $x->fuel_calc), 2) : null;
            $rows[] = ['out' => $leg($out), 'back' => $leg($back), 'income' => $income, 'fuel' => $fuel,
                'fuel_calc' => $calc, 'fuel_loads' => array_merge(...array_map(fn ($x) => $x->fuel_loads, array_values($both))),
                'fuel_val' => collect([$out, $back])->filter()->every(fn ($x) => $x->fuel_src === 'validated'), 'toll' => $toll, 'net' => round($income - $fuel - $toll, 2),
                'fuel_missing' => ($out && $out->fuel === null) || ($back && $back->fuel === null),
                'toll_est' => ($out && $out->toll_est) || ($back && $back->toll_est)];
        }
        $f = $trips->first();

        return ['vehicle_id' => $vehicleId, 'bus' => $f->bus ?? '', 'plate' => $f->plate ?? '', 'category' => $f->category ?? '', 'seats' => $f->seats ?? null, 'rows' => $rows];
    }

    public static function daySales(int $cid, string $date, ?array $warehouses, bool $withCosts = false, bool $ahead = false): array
    {
        $ends = self::ends($cid);
        $today = now()->toDateString();
        // A day without departures: the latest one that has them. Days ahead (user, 2026-12-17: "sip" to Ventas showing today
        // and the next days) come from Jelaf's advance sales (transport_boardings) when there is no production yet.
        $has = fn ($d) => DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereDate('departure_at', $d)->exists();
        if ($ahead && ! $has($date) && $date >= $today && ($a = self::daySalesAhead($cid, $date, $warehouses, $ends))) {
            return $a;
        }
        if (! $has($date)) {
            $date = substr((string) DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereDate('departure_at', '<=', $date)
                ->where('status', '!=', 'cancelled')->max('departure_at'), 0, 10) ?: $date;
        }
        $trips = self::trips($cid, $date, $date, $warehouses);
        [$trips, $check] = self::toVerify($cid, $date, $trips);
        $ids = $trips->pluck('id')->all();
        $points =DB::table('transport_trip_boardings as b')->leftJoin('transport_locations as l', 'l.id', '=', 'b.location_id')->whereIn('b.trip_id', $ids ?: [0])
            ->orderBy('b.seq')->get(['b.trip_id', 'b.label', 'l.name', 'b.board_at'])->groupBy('trip_id')
            ->map(fn ($g) => $g->map(fn ($p) => ['name' => $p->label ?: $p->name, 'at' => $p->board_at])->values()->all())->all();
        $timetable = [];
        foreach ($trips as $t) {
            if (! isset($points[$t->id]) && ($tpl = self::timetablePoints($cid, $t))) {
                $points[$t->id] = $tpl;
                $timetable[$t->id] = true;
            }
        }
        // Fuel nobody typed yet (the user, 2026-11-27: "llena la columna combustible si lo tenemos"): TransportProfit's estimate
        // -- the bus's cost per km (its real fuel of the last year) x the route's km --, flagged so the screen tells it apart.
        $fuelEst = [];
        // The rest of each departure's Egresos (Julio's phone, 2026-12-02: "ya tienes personal, mantenimiento y otros gastos"),
        // the same split as TransportProfit: personal = crew + payroll share, maintenance and depreciation per km, others.
        $costs = [];
        if ($withCosts || $trips->contains(fn ($t) => $t->fuel === null)) {
            foreach (TransportProfit::compute($cid, $date, $date, null)['routes'] ?? [] as $rt) {
                foreach ($rt['trips'] as $tr) {
                    if (in_array('fuel', $tr['estimated'] ?? [], true) && ($tr['costs']['fuel'] ?? 0) > 0) {
                        $fuelEst[$tr['id']] = round((float) $tr['costs']['fuel'], 2);
                    }
                    $c = $tr['costs'];
                    $costs[$tr['id']] = ['staff' => round((float) ($c['staff'] ?? 0) + (float) ($c['payroll'] ?? 0), 2),
                        'maintenance' => round((float) ($c['maintenance'] ?? 0), 2), 'depreciation' => round((float) ($c['depreciation'] ?? 0), 2),
                        'other' => round((float) ($c['agency'] ?? 0) + (float) ($c['meals'] ?? 0), 2)];
                }
            }
        }
        $half = fn ($origin) => $trips->where('origin_id', $origin)->map(fn ($t) => [
            'id' => $t->id, 'bus' => $t->bus, 'category' => $t->category, 'seats' => $t->seats, 'pax' => $t->pax, 'free' => $t->seats ? max(0, $t->seats - $t->pax) : null,
            'points' => $points[$t->id] ?? [['name' => '', 'at' => $t->at]], 'points_timetable' => isset($timetable[$t->id]),
            'amount' => $t->tickets, 'parcels' => $t->parcels, 'excess' => $t->excess, 'toll' => $t->toll, 'toll_est' => $t->toll_est,
            'fuel' => $t->fuel ?? ($fuelEst[$t->id] ?? null), 'fuel_est' => $t->fuel === null && isset($fuelEst[$t->id]), 'source' => $t->source,
            'fuel_src' => $t->fuel_src ?? (isset($fuelEst[$t->id]) ? 'estimated' : null),
        ] + ($withCosts ? ['costs' => $costs[$t->id] ?? null] : []))->sortBy(fn ($r) => $r['points'][0]['at'])->values()->all();
        $channels = [];
        foreach (DB::table('transport_aurasoft_rows')->where('company_id', $cid)->where('is_current', 1)->whereIn('trip_id', $ids ?: [0])->get(['trip_id', 'channels']) as $r) {
            $origin = $trips->firstWhere('id', (int) $r->trip_id)->origin_id ?? 0;
            $sideKey = $origin === $ends['LIMA'] ? 'lima' : 'chiclayo';
            foreach (json_decode((string) $r->channels, true) ?: [] as $k => $n) {
                $channels[$sideKey][$k] = ($channels[$sideKey][$k] ?? 0) + (int) $n;
            }
        }
        $prev = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereDate('departure_at', '<', $date)->max('departure_at');
        $next = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereDate('departure_at', '>', $date)
            ->whereDate('departure_at', '<=', now()->toDateString())->min('departure_at');
        $next = $next ? substr($next, 0, 10) : ($ahead ? self::nextAheadDay($cid, $date, $warehouses) : null);

        return ['enabled' => true, 'date' => $date, 'prev' => $prev ? substr($prev, 0, 10) : null, 'next' => $next,
            'lima' => $half($ends['LIMA']), 'chiclayo' => $half($ends['CHICLAYO']), 'channels' => $channels, 'check' => $check];
    }

    /** Whether a user limited to some of the company's warehouses (the advance sales are company-wide, so they get none). */
    private static function aheadLimited(int $cid, ?array $warehouses): bool
    {
        return $warehouses !== null && DB::table('warehouses')->where('company_id', $cid)->whereNull('deleted_at')
            ->whereNotIn('id', $warehouses ?: [0])->exists();
    }

    /** The next day after $date, up to 14 days ahead, without production but with advance sales. */
    private static function nextAheadDay(int $cid, string $date, ?array $warehouses): ?string
    {
        if (self::aheadLimited($cid, $warehouses) || ! \Illuminate\Support\Facades\Schema::hasTable('transport_boardings')) {
            return null;
        }
        $latest = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->max(DB::raw('DATE(departure_at)'));
        $d = DB::table('transport_boardings')->where('company_id', $cid)->where('travel_date', '>', max($date, (string) $latest))
            ->where('travel_date', '>=', now()->toDateString())->where('travel_date', '<=', now()->addDays(14)->toDateString())->min('travel_date');

        return $d ? substr((string) $d, 0, 10) : null;
    }

    /**
     * Ventas of a day still ahead (user, 2026-12-17): no bus production yet, so each departure is what Jelaf's Control de
     * Embarque says is sold so far -- tickets only (parcels and excess are known after the trip), no costs. `ahead` tells
     * the screen so it shows "vendido hasta ahora" instead of a profit.
     */
    private static function daySalesAhead(int $cid, string $date, ?array $warehouses, array $ends): ?array
    {
        if (self::aheadLimited($cid, $warehouses) || ! \Illuminate\Support\Facades\Schema::hasTable('transport_boardings')
            || $date > now()->addDays(14)->toDateString()) {
            return null;
        }
        $rows = DB::table('transport_boardings as b')->leftJoin('vehicles as v', 'v.id', '=', 'b.vehicle_id')
            ->where('b.company_id', $cid)->where('b.travel_date', $date)
            ->selectRaw('b.programacion, MIN(b.departure_time) t, MIN(b.origin) origin, MIN(b.plate) plate, MIN(v.name) bus, MIN(v.model) category,
                MIN(v.seats) seats, COUNT(*) pax, SUM(b.amount) tickets')
            ->groupBy('b.programacion')->get();
        if ($rows->isEmpty()) {
            return null;
        }
        $list = ['lima' => [], 'chiclayo' => []];
        foreach ($rows as $r) {
            $side = str_starts_with(mb_strtoupper(trim((string) $r->origin)), 'LIM') ? 'lima' : 'chiclayo';
            $seats = $r->seats ? (int) $r->seats : null;
            $list[$side][] = ['id' => 'p'.$r->programacion, 'bus' => $r->bus ?: $r->plate, 'category' => $r->category, 'seats' => $seats,
                'pax' => (int) $r->pax, 'free' => $seats ? max(0, $seats - (int) $r->pax) : null,
                'points' => [['name' => mb_convert_case(mb_strtolower((string) $r->origin), MB_CASE_TITLE), 'at' => $date.' '.$r->t]], 'points_timetable' => false,
                'amount' => round((float) $r->tickets, 2), 'parcels' => 0, 'excess' => 0, 'toll' => 0, 'toll_est' => false,
                'fuel' => null, 'fuel_est' => false, 'source' => 'jelaf_ahead', 'fuel_src' => null];
        }
        foreach ($list as &$l) {
            usort($l, fn ($a, $b) => strcmp($a['points'][0]['at'], $b['points'][0]['at']));
        }
        unset($l);
        $prev = $date > now()->toDateString() ? now()->toDateString() : null;
        if ($prev) {
            // The day before: production if it has it, else the previous day with advance sales.
            $before = \Carbon\Carbon::parse($date)->subDay()->toDateString();
            $hasTrips = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereDate('departure_at', $before)->exists();
            $prev = $hasTrips ? $before : (string) (DB::table('transport_boardings')->where('company_id', $cid)->where('travel_date', '<', $date)
                ->where('travel_date', '>=', now()->toDateString())->max('travel_date') ?: now()->toDateString());
            $prev = substr($prev, 0, 10);
        } else {
            $prev = substr((string) DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereDate('departure_at', '<', $date)->max('departure_at'), 0, 10) ?: null;
        }
        $loaded = DB::table('transport_jelaf_runs')->where('company_id', $cid)->where('report', 'ahead')->where('status', 'ok')->max('finished_at');

        return ['enabled' => true, 'date' => $date, 'ahead' => true, 'ahead_loaded_at' => $loaded ? (string) $loaded : null,
            'prev' => $prev, 'next' => self::nextAheadDay($cid, $date, $warehouses),
            'lima' => $list['lima'], 'chiclayo' => $list['chiclayo'], 'channels' => [], 'check' => []];
    }

    /**
     * "Por verificar" (2026-12-03, Mayte: "tengo 7 buses programados y ustedes 10"): departures that are NOT counted with the
     * day's sales but shown apart, so nobody takes them for real ones:
     *  - dropped: an earlier AuraSoft file of the day brought them and the latest one no longer does (re-programmed buses);
     *  - jelaf:   AuraSoft brings passengers but Jelaf's boarding control has none for that bus within an hour (a past day
     *             with Jelaf data only). These leave the day's lists until someone checks them.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: array}
     */
    private static function toVerify(int $cid, string $date, $trips): array
    {
        $check = [];
        $side = fn ($origin) => str_starts_with(mb_strtoupper(trim((string) $origin)), 'LIM') ? 'lima' : 'chiclayo';
        $dropped = DB::table('transport_aurasoft_rows as r')->leftJoin('vehicles as v', 'v.id', '=', 'r.vehicle_id')
            ->leftJoin('transport_aurasoft_imports as i', 'i.id', '=', 'r.import_id')
            ->where('r.company_id', $cid)->where('r.trip_date', $date)->where('r.is_current', 0)->where('r.action', '!=', 'same')
            ->whereNotExists(fn ($q) => $q->from('transport_aurasoft_rows as c')->whereColumn('c.company_id', 'r.company_id')
                ->whereColumn('c.departure_key', 'r.departure_key')->where('c.is_current', 1))
            ->orderByDesc('r.id')->get(['r.departure_key', 'r.departure_time', 'r.origin', 'r.plate', 'r.seats', 'r.ticket_income', 'v.name as bus',
                'i.original_name', 'i.created_at as file_at'])
            ->unique('departure_key');
        foreach ($dropped as $r) {
            if ((int) $r->seats === 0 && (float) $r->ticket_income == 0.0) {
                continue;
            }
            $check[] = ['reason' => 'dropped', 'side' => $side($r->origin), 'bus' => $r->bus ?: $r->plate, 'at' => $date.' '.$r->departure_time,
                'pax' => (int) $r->seats, 'amount' => round((float) $r->ticket_income, 2), 'file' => $r->original_name, 'file_at' => $r->file_at];
        }
        $jelaf = $date < now()->toDateString() && DB::table('transport_boardings')->where('company_id', $cid)->where('travel_date', $date)->exists();
        if ($jelaf) {
            $board = DB::table('transport_boardings')->where('company_id', $cid)->where('travel_date', $date)->whereNotNull('vehicle_id')
                ->get(['vehicle_id', 'departure_time'])->groupBy('vehicle_id');
            $ends = self::ends($cid);
            $trips = $trips->reject(function ($t) use ($board, $date, &$check, $ends) {
                if ($t->source !== 'aurasoft' || (int) $t->pax === 0) {
                    return false;
                }
                $at = strtotime($t->at);
                $seen = collect($board[$t->vehicle_id] ?? [])->contains(fn ($b) => abs(strtotime($date.' '.$b->departure_time) - $at) <= 3600);
                if (! $seen) {
                    $check[] = ['reason' => 'jelaf', 'side' => $t->origin_id === $ends['LIMA'] ? 'lima' : 'chiclayo', 'bus' => $t->bus, 'at' => $t->at,
                        'pax' => (int) $t->pax, 'amount' => round((float) $t->tickets, 2), 'file' => null, 'file_at' => null];
                }

                return ! $seen;
            })->values();
        }
        usort($check, fn ($a, $b) => [$a['side'], $a['at']] <=> [$b['side'], $b['at']]);

        return [$trips, $check];
    }

    /**
     * A departure without boarding points of its own (AuraSoft does not send them): those of the latest earlier departure of
     * the same route at the same time of day (± 20 min) that has them, moved to this departure's date and time (2026-11-24).
     */
    private static function timetablePoints(int $cid, object $t): ?array
    {
        $at = strtotime($t->at);
        $mins = (int) date('G', $at) * 60 + (int) date('i', $at);
        $tpl = DB::table('transport_trips as t')->where('t.company_id', $cid)->whereNull('t.deleted_at')->where('t.route_id', $t->route_id)
            ->where('t.departure_at', '<', $t->at)->whereRaw('ABS(HOUR(t.departure_at) * 60 + MINUTE(t.departure_at) - ?) <= 20', [$mins])
            ->whereExists(fn ($q) => $q->from('transport_trip_boardings as b')->whereColumn('b.trip_id', 't.id'))
            ->orderByDesc('t.departure_at')->first(['t.id', 't.departure_at']);
        if (! $tpl) {
            return null;
        }
        $shift = $at - strtotime($tpl->departure_at);

        return DB::table('transport_trip_boardings as b')->leftJoin('transport_locations as l', 'l.id', '=', 'b.location_id')->where('b.trip_id', $tpl->id)
            ->orderBy('b.seq')->get(['b.label', 'l.name', 'b.board_at'])
            ->map(fn ($p) => ['name' => $p->label ?: $p->name, 'at' => $p->board_at ? date('Y-m-d H:i:s', strtotime($p->board_at) + $shift) : $t->at])->all();
    }

    /**
     * Mayte types a round trip's fuel (2026-11-24: the one figure AuraSoft does not have). Shared half and half between the
     * departure from Lima and its return, like the client's sheet (all on one when there is no other); null clears it.
     */
    public static function saveFuel(int $cid, array $tripIds, ?float $amount): void
    {
        $ids = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereIn('id', $tripIds ?: [0])->pluck('id')->all();
        abort_unless($ids && count($ids) === count(array_unique($tripIds)), 404, __('Departure not found.'));
        DB::transaction(function () use ($ids, $amount) {
            $n = count($ids);
            foreach ($ids as $i => $id) {
                // The cents left by the split go on the first one.
                $part = $amount === null ? null : ($i === 0 ? round($amount - round($amount / $n, 2) * ($n - 1), 2) : round($amount / $n, 2));
                DB::table('transport_trips')->where('id', $id)->update(['fuel_cost' => $part, 'updated_at' => now()]);
            }
        });
    }

    /**
     * "Completar el reporte" (2026-11-24, Ventas del día): every round trip of the period, all buses, with what is still
     * missing (fuel) -- the missing ones first, then by date. Each row carries its trip ids for saveFuel().
     */
    public static function pending(int $cid, string $from, string $to, ?array $warehouses): array
    {
        $rows = [];
        foreach (self::byBus($cid, $from, $to, $warehouses)['buses'] as $b) {
            foreach (self::busTrips($cid, (int) $b['vehicle_id'], $from, $to, $warehouses)['rows'] as $r) {
                $rows[] = ['bus' => preg_replace('/^Bus\s+/i', '', $b['bus']), 'plate' => $b['plate'], 'out' => $r['out'], 'back' => $r['back'],
                    'income' => $r['income'], 'fuel' => $r['fuel'] ?: null, 'fuel_val' => $r['fuel_val'], 'toll' => $r['toll'], 'toll_est' => $r['toll_est'], 'fuel_missing' => $r['fuel_missing'],
                    'trip_ids' => array_values(array_filter([$r['out']['id'] ?? null, $r['back']['id'] ?? null])),
                    'at' => $r['out']['at'] ?? $r['back']['at'] ?? ''];
            }
        }
        usort($rows, fn ($a, $b) => [$b['fuel_missing'], $a['at']] <=> [$a['fuel_missing'], $b['at']]);

        return ['from' => $from, 'to' => $to, 'rows' => $rows, 'missing' => count(array_filter($rows, fn ($r) => $r['fuel_missing']))];
    }

    // ---------------------------------------------------------------- the client's two Excel files

    private static function companyTitle(int $cid): string
    {
        return mb_strtoupper((string) DB::table('companies')->where('id', $cid)->value('name'));
    }

    /** "PRODUCCION POR BUS" as Mayte keeps it: the summary "REPORTE DE PROC. X BUSES" and one sheet per bus (round trips). */
    public static function productionXlsx(int $cid, string $from, string $to, ?array $warehouses): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sum = $book->getActiveSheet()->setTitle('REPORTE DE PROC. X BUSES');
        $data = self::byBus($cid, $from, $to, $warehouses);
        $period = date('d/m/Y', strtotime($from)).' AL '.date('d/m/Y', strtotime($to));
        $sum->setCellValue('A1', self::companyTitle($cid))->mergeCells('A1:M1');
        $sum->setCellValue('E2', 'LIMA')->mergeCells('E2:H2')->setCellValue('I2', 'CHICLAYO')->mergeCells('I2:L2');
        $sum->fromArray(['FECHA DE REPORTE', 'ITEM', 'T. SERVICIO', 'BUS', 'PASAJES', 'ENCOMIENDA', 'EXCESO', 'TOTAL', 'PASAJES', 'ENCOMIENDA', 'EXCESO', 'TOTAL', 'TOTAL INGRESOS'], null, 'A3');
        $r = 4;
        foreach ($data['buses'] as $i => $b) {
            $sum->fromArray([$period, $i + 1, mb_strtoupper($b['category']), preg_replace('/^Bus\s+/i', '', $b['bus']),
                $b['lima']['tickets'], $b['lima']['parcels'], $b['lima']['excess'], $b['lima']['total'],
                $b['chiclayo']['tickets'], $b['chiclayo']['parcels'], $b['chiclayo']['excess'], $b['chiclayo']['total'], $b['income']], null, 'A'.$r++);
        }
        $sum->setCellValue('A'.$r, 'TOTAL')->mergeCells("A{$r}:D{$r}");
        foreach (range('E', 'M') as $c) {
            $sum->setCellValue($c.$r, "=SUM({$c}4:{$c}".($r - 1).')');
        }
        self::style($sum, 'A3:M3', "A{$r}:M{$r}", 'E4:M'.$r, [2]);

        foreach ($data['buses'] as $b) {
            $trips = self::busTrips($cid, (int) $b['vehicle_id'], $from, $to, $warehouses);
            $name = mb_substr(preg_replace('/^Bus\s+/i', '', $b['bus']) ?: 'Bus', 0, 31);
            $sh = $book->createSheet()->setTitle($book->sheetNameExists($name) ? mb_substr($name.' '.$b['vehicle_id'], 0, 31) : $name);
            $sh->setCellValue('B1', self::companyTitle($cid))->mergeCells('B1:L1');
            $sh->setCellValue('A2', 'SALIDAS DE LIMA')->mergeCells('A2:L2')->setCellValue('N2', 'SALIDAS CHICLAYO')->mergeCells('N2:W2');
            $sh->fromArray(['BUS', 'PLACA', 'FECHA', 'HORARIO', 'RUTA', 'CNT ASI.', 'TOTAL PAX', 'TOTAL ENCO', 'TOTAL EXC', 'INGRESO LIMA', 'COMBUSTIBLE', 'PEAJE', null,
                'FECHA', 'HORARIO', 'RUTA', 'CNT ASI.', 'TOTAL PAX', 'TOTAL ENCO', 'TOTAL EXC', 'INGRESO CIX', 'INGRESO TOTAL LIMA-CIX', 'MONTO LIMA+CIX-PEAJE-COMB',
                null, 'FUENTE LIMA', 'FUENTE CIX', 'DETALLE COMBUSTIBLE (REPSOL)'], null, 'A4');
            $row = 5;
            $bus = preg_replace('/^Bus\s+/i', '', $b['bus']);
            foreach ($trips['rows'] as $t) {
                $o = $t['out'];
                $k = $t['back'];
                $sh->fromArray([
                    $bus, $b['plate'], $o ? date('d/m/Y', strtotime($o['at'])) : null, $o ? date('h:iA', strtotime($o['at'])) : null, $o ? 'LIMA / CHICLAYO' : null,
                    $o['pax'] ?? null, $o['tickets'] ?? null, $o['parcels'] ?? null, $o['excess'] ?? null, $o['total'] ?? null, $t['fuel'] ?: null, $t['toll'] ?: null, null,
                    $k ? date('d/m/Y', strtotime($k['at'])) : null, $k ? date('h:iA', strtotime($k['at'])) : null, $k ? 'CHICLAYO / LIMA' : null,
                    $k['pax'] ?? null, $k['tickets'] ?? null, $k['parcels'] ?? null, $k['excess'] ?? null, $k['total'] ?? null, $t['income'], $t['net'],
                    null, $o ? self::sourceLabel($o['source'] ?? null) : null, $k ? self::sourceLabel($k['source'] ?? null) : null,
                    self::fuelDetail($t),
                ], null, 'A'.$row++);
                $sh->getStyle('AA'.($row - 1))->getAlignment()->setWrapText(true);
                // Fuel validated with Repsol in blue, typed / calculated in red (2026-11-30).
                if ($t['fuel']) {
                    $sh->getStyle('K'.($row - 1))->getFont()->setBold(true)->getColor()->setRGB($t['fuel_val'] ? '1D4ED8' : 'DC2626');
                }
            }
            $sh->setCellValue('A'.$row, 'TOTAL');
            foreach (['F', 'G', 'H', 'I', 'J', 'K', 'L', 'Q', 'R', 'S', 'T', 'U', 'V', 'W'] as $c) {
                $sh->setCellValue($c.$row, "=SUM({$c}5:{$c}".($row - 1).')');
            }
            self::style($sh, 'A4:W4', "A{$row}:W{$row}", 'G5:W'.$row, [2]);
            $sh->getStyle('F5:F'.$row)->getNumberFormat()->setFormatCode('0');
            $sh->getStyle('Q5:Q'.$row)->getNumberFormat()->setFormatCode('0');
            $sh->getColumnDimension('M')->setWidth(2);
            $sh->getColumnDimension('X')->setWidth(2);
            $sh->getColumnDimension('Y')->setWidth(34);
            $sh->getColumnDimension('Z')->setWidth(34);
            $sh->getColumnDimension('AA')->setWidth(70);
            $sh->getStyle('Y4:AA4')->getFont()->setBold(true);
            $sh->setCellValue('Y2', 'COMBUSTIBLE: azul = cargas reales de Repsol de la vuelta; rojo = digitado');
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /**
     * The helper of a round trip's fuel (2026-12-21, the user: the difference "como helper si es un valor calculado, pero si te
     * dan un valor obtenido por un reporte ese es el que prima"): the Repsol loads that make the figure, and the per-km
     * calculation only as a reference with its difference.
     */
    public static function fuelDetail(array $r): ?string
    {
        $lines = array_map(fn ($l) => date('d/m H:i', strtotime($l['at'])).' '.trim($l['city'].' · '.$l['station'], ' ·').': '
            .number_format($l['gal'], 3).' gal × S/ '.number_format($l['price'], 2).' = S/ '.number_format($l['amount'], 2), $r['fuel_loads'] ?? []);
        if (! $lines && ! empty($r['fuel_val'])) {
            $lines[] = 'Sin carga Repsol en esta vuelta';
        }
        if (($r['fuel_calc'] ?? null) !== null && ! empty($r['fuel_val'])) {
            $diff = round((float) $r['fuel'] - (float) $r['fuel_calc'], 2);
            $lines[] = 'Referencia por km: S/ '.number_format($r['fuel_calc'], 2).($diff != 0 ? ' (Repsol '.($diff > 0 ? '+' : '−').' S/ '.number_format(abs($diff), 2).')' : '');
        }

        return $lines ? implode("\n", $lines) : null;
    }

    /**
     * Where a departure's figures come from (2026-11-25, Mayte: "¿por qué el bus 22 no tiene encomiendas ni exceso antes del
     * 19-11, de dónde sacó eso?"): only AuraSoft's «Reporte producción por bus» brings parcels and excess; a departure from the
     * client's daily report has passengers and amount only.
     */
    public static function sourceLabel(?string $source): string
    {
        return match ($source) {
            'aurasoft' => 'AuraSoft (Reporte producción por bus)',
            'report' => 'Reporte del día (sin encomienda ni exceso)',
            default => 'Murano (POS / salidas del día)',
        };
    }

    /**
     * "REPORTE DEL DIA VENTAS" as Mayte keeps it (her sheet of 22-11, 2026-11-29: "con recuadros y separados, para que se
     * puedan comparar"): one sheet per day ("22-11"); the boxed titles REPORTE DE SALIDAS LIMA / CIX, the INGRESO and GASTOS
     * boxes; one bordered block per bus whose cells span its boarding points (two rows at least); ASIENTOS LIBRES as her
     * formula on pink, MONTO on green (red under S/ 3,000); the round trip's toll and fuel on the Lima departure's row.
     * Columns: Lima B..M, Chiclayo O..X (her O..V + parcels and excess, which AuraSoft brings for the return too).
     */
    /**
     * Ventas over a PERIOD (2026-12-02, the user: "escogí el mes pasado, ¿por qué me sigue mostrando el lunes 30-11?"): one
     * row per day with departures, passengers, seats, tickets, parcels + excess, toll and fuel per direction, and the
     * period's totals. A day's detail is still daySales().
     */
    public static function daySalesPeriod(int $cid, string $from, string $to, ?array $warehouses, ?string $aheadTo = null): array
    {
        $days = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->where('status', '!=', 'cancelled')
            ->whereBetween('departure_at', [$from.' 00:00:00', $to.' 23:59:59'])->selectRaw('DATE(departure_at) d')->distinct()->orderBy('d')->pluck('d');
        $blank = fn () => ['departures' => 0, 'pax' => 0, 'seats' => 0, 'tickets' => 0.0, 'parcels' => 0.0, 'toll' => 0.0, 'fuel' => 0.0];
        $sum = function (array $rows) use ($blank) {
            $s = $blank();
            foreach ($rows as $r) {
                $s['departures']++;
                $s['pax'] += (int) ($r['pax'] ?? 0);
                $s['seats'] += (int) ($r['seats'] ?? 0);
                $s['tickets'] += (float) ($r['amount'] ?? 0);
                $s['parcels'] += (float) ($r['parcels'] ?? 0) + (float) ($r['excess'] ?? 0);
                $s['toll'] += (float) ($r['toll'] ?? 0);
                $s['fuel'] += (float) ($r['fuel'] ?? 0);
            }

            return $s;
        };
        $out = [];
        $tot = ['lima' => $blank(), 'chiclayo' => $blank()];
        foreach ($days as $d) {
            $day = self::daySales($cid, $d, $warehouses);
            if (($day['date'] ?? $d) !== $d) {
                continue;   // daySales fell back to another day: nothing on this one
            }
            $row = ['date' => $d];
            foreach (['lima', 'chiclayo'] as $side) {
                $row[$side] = $sum($day[$side] ?? []);
                foreach ($row[$side] as $k => $v) {
                    $tot[$side][$k] += $v;
                }
            }
            $out[] = $row;
        }

        $ahead = self::aheadSales($cid, $from, $to, $warehouses, $aheadTo);

        return ['enabled' => true, 'from' => $from, 'to' => $to, 'days' => $out, 'totals' => $tot, 'ahead' => $ahead,
            'break_even' => self::breakEven($cid, $from, $to, $warehouses, $ahead['days'])];
    }

    /**
     * The minimum income each day needed to cover its costs (user, 2026-12-09: points on the Ingresos chart): the day's
     * trip costs from Ganancia (TransportProfit: fuel, tolls, crew, meals...). Days still to come have no trips yet: their
     * programmed departures x the period's average cost per departure (estimated = true). {date: {cost, estimated}}.
     */
    public static function breakEven(int $cid, string $from, string $to, ?array $warehouses, array $aheadDays): array
    {
        $trips = collect(TransportProfit::compute($cid, $from, $to, $warehouses)['routes'] ?? [])->flatMap(fn ($r) => $r['trips']);
        $out = [];
        foreach ($trips->groupBy(fn ($t) => substr((string) $t['departure_at'], 0, 10)) as $d => $g) {
            $out[$d] = ['cost' => round($g->sum(fn ($t) => $t['costs']['total']), 2), 'estimated' => false];
        }
        $perDep = $trips->count() ? $trips->sum(fn ($t) => $t['costs']['total']) / $trips->count() : 0;
        foreach ($aheadDays as $a) {
            if ($perDep > 0 && ! isset($out[$a['date']])) {
                $out[$a['date']] = ['cost' => round($perDep * $a['departures'], 2), 'estimated' => true];
            }
        }

        return $out;
    }

    /**
     * The Ventas trend's future part (user, 2026-12-09: "tendencia es en parte a futuro"): when the period reaches today,
     * the days after the last one with bus production, up to 14 days ahead, with what Jelaf's Control de Embarque says is
     * sold so far (transport_boardings, loaded at 10 / 14 / 18 / 22 h). Tickets only (parcels are known after the trip).
     * Company-wide figures, so a user limited to some of the company's warehouses gets none.
     */
    public static function aheadSales(int $cid, string $from, string $to, ?array $warehouses, ?string $aheadTo = null): array
    {
        $today = now()->toDateString();
        $limited = $warehouses !== null && DB::table('warehouses')->where('company_id', $cid)->whereNull('deleted_at')
            ->whereNotIn('id', $warehouses ?: [0])->exists();
        // The Dashboard cuts the range at the last day with data (effRange: "Este mes" arrives as 01..08 when Jelaf's
        // production reaches the 8th), so "reaches today" = reaches the company's latest production day.
        $latest = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->where('status', '!=', 'cancelled')
            ->where('departure_at', '<=', $today.' 23:59:59')->max(DB::raw('DATE(departure_at)'));
        if ($limited || ($latest && $to < $latest) || ! \Illuminate\Support\Facades\Schema::hasTable('transport_boardings')) {
            return ['days' => [], 'loaded_at' => null];
        }
        $start = max($from, $latest ? \Carbon\Carbon::parse($latest)->addDay()->toDateString() : $today);
        $q = DB::table('transport_boardings')->where('company_id', $cid)
            ->whereBetween('travel_date', [$start, $aheadTo ?: now()->addDays(14)->toDateString()]);
        $days = (clone $q)->selectRaw('travel_date d, COUNT(DISTINCT programacion) deps, COUNT(*) pax, SUM(amount) tickets')->groupBy('travel_date')->orderBy('travel_date')->get()
            ->map(fn ($r) => ['date' => (string) $r->d, 'departures' => (int) $r->deps, 'pax' => (int) $r->pax, 'tickets' => round((float) $r->tickets, 2)])->values()->all();
        // "Información actualizada hasta": the end of the last good Control de Embarque download.
        $loaded = DB::table('transport_jelaf_runs')->where('company_id', $cid)->where('report', 'ahead')->where('status', 'ok')->max('finished_at');

        return ['days' => $days, 'loaded_at' => $loaded ? (string) $loaded : null];
    }

    public static function daySalesXlsx(int $cid, string $from, string $to, ?array $warehouses): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->removeSheetByIndex(0);
        $days = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->where('status', '!=', 'cancelled')
            ->whereBetween('departure_at', [$from.' 00:00:00', $to.' 23:59:59'])->selectRaw('DATE(departure_at) d')->distinct()->orderBy('d')->pluck('d');
        $roundTrip = self::roundTripCosts($cid, $from, $to, $warehouses);
        $Col = fn (int $i) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
        $S = '_-"S/"* #,##0.00_-;\-"S/"* #,##0.00_-;_-"S/"* "-"??_-;_-@';
        $thin = ['borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]];
        $box = ['borders' => ['outline' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]];
        $fill = fn ($rgb) => ['fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]]];
        $center = ['alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true]];
        // [first column, headers, which offset is the amount / free seats / money columns, title box, INGRESO / GASTOS boxes]
        $sides = [
            'lima' => ['c' => 2, 'head' => ['CANTIDAD DE ASIENTOS', 'BUS', 'PUNTOS DE EMBARQUE', 'HORARIO', 'CANT PASAJEROS', 'P.C 10MO B.G', 'ASIENTOS LIBRES', 'PASAJES X BUS', 'PEAJE', 'COMBUSTIBLE', 'ENCOMIENDA', 'EXCESO'],
                'title' => 'C3:K4', 'label' => 'REPORTE DE SALIDAS LIMA', 'ing' => 'I6:I7', 'gas' => 'J6:K7'],
            'chiclayo' => ['c' => 15, 'head' => ['CANTIDAD DE ASIENTOS', 'BUS', 'PUNTOS DE EMBARQUE', 'HORARIO', 'CANT PASAJEROS', 'P.C 10MO B.G', 'ASIENTOS LIBRES', 'PASAJES', 'ENCOMIENDA', 'EXCESO'],
                'title' => 'P3:V4', 'label' => 'REPORTE DE SALIDAS CIX', 'ing' => 'V6:V7', 'gas' => null],
        ];
        foreach ($days as $d) {
            $day = self::daySales($cid, (string) $d, $warehouses);
            $sh = $book->createSheet()->setTitle(date('d-m', strtotime($d)));
            $sh->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
            $dm = date('d/m/Y', strtotime($d));
            foreach ($sides as $key => $s) {
                $c = $s['c'];
                $n = count($s['head']);
                $sh->setCellValue(explode(':', $s['title'])[0], $s['label'].' '.$dm)->mergeCells($s['title']);
                $sh->getStyle($s['title'])->applyFromArray($box + $center)->getFont()->setBold(true);
                $sh->setCellValue(explode(':', $s['ing'])[0], 'INGRESO')->mergeCells($s['ing']);
                $sh->getStyle($s['ing'])->applyFromArray($box + $center + $fill('C5E0B3'))->getFont()->setBold(true);
                if ($s['gas']) {
                    $sh->setCellValue(explode(':', $s['gas'])[0], 'GASTOS')->mergeCells($s['gas']);
                    $sh->getStyle($s['gas'])->applyFromArray($box + $center)->getFont()->setBold(true);
                }
                $sh->fromArray($s['head'], null, $Col($c).'8');
                $hdr = $Col($c).'8:'.$Col($c + $n - 1).'8';
                $sh->getStyle($hdr)->applyFromArray($thin + $center)->getFont()->setBold(true);
                $sh->getStyle($Col($c + 6).'8')->applyFromArray($fill('FBE4D5'))->getFont()->getColor()->setRGB('FF0000');
                $sh->getStyle($Col($c + 7).'8')->applyFromArray($fill('C5E0B3'));
                $r = 9;
                foreach ($day[$key] as $t) {
                    $first = $r;
                    $points = $t['points'] ?: [['name' => '', 'at' => null]];
                    $height = max(2, count($points));
                    foreach (array_pad($points, $height, ['name' => null, 'at' => null]) as $k => $p) {
                        $sh->setCellValue($Col($c + 2).($first + $k), $p['name'] ?: null);
                        $sh->setCellValue($Col($c + 3).($first + $k), $p['at'] ? date('h:iA', strtotime($p['at'])) : null);
                    }
                    $last = $first + $height - 1;
                    $sh->setCellValue($Col($c).$first, $t['seats'] ?: null);
                    $sh->setCellValue($Col($c + 1).$first, (int) preg_replace('/\D/', '', $t['bus']) ?: $t['bus']);
                    $sh->setCellValue($Col($c + 4).$first, $t['pax']);
                    $sh->setCellValue($Col($c + 6).$first, '=+'.$Col($c).$first.'-'.$Col($c + 4).$first.'-'.$Col($c + 5).$first);
                    $sh->setCellValue($Col($c + 7).$first, $t['amount']);
                    if ($key === 'lima') {
                        $rt = $roundTrip[$t['id']] ?? null;
                        $sh->setCellValue($Col($c + 8).$first, $rt['toll'] ?? null);
                        $sh->setCellValue($Col($c + 9).$first, $rt['fuel'] ?? null);
                        if ($rt['fuel'] ?? null) {
                            $sh->getStyle($Col($c + 9).$first)->getFont()->setBold(true)->getColor()->setRGB(! empty($rt['fuel_val']) ? '1D4ED8' : 'DC2626');
                        }
                        $sh->setCellValue($Col($c + 10).$first, $t['parcels'] ?: null);
                        $sh->setCellValue($Col($c + 11).$first, $t['excess'] ?: null);
                    } else {
                        $sh->setCellValue($Col($c + 8).$first, $t['parcels'] ?: null);
                        $sh->setCellValue($Col($c + 9).$first, $t['excess'] ?: null);
                    }
                    for ($off = 0; $off < $n; $off++) {
                        if ($off !== 2 && $off !== 3) {
                            $sh->mergeCells($Col($c + $off).$first.':'.$Col($c + $off).$last);
                        }
                    }
                    $sh->getStyle($Col($c + 6).$first.':'.$Col($c + 6).$last)->applyFromArray($fill('FBE4D5'))->getFont()->getColor()->setRGB('FF0000');
                    $sh->getStyle($Col($c + 7).$first.':'.$Col($c + 7).$last)->applyFromArray($fill('C5E0B3'))->getFont()->setBold(true);
                    if ((float) $t['amount'] < 3000) {
                        $sh->getStyle($Col($c + 7).$first)->getFont()->getColor()->setRGB('FF0000');
                    }
                    $r = $last + 1;
                }
                if ($r > 9) {
                    $sh->getStyle($Col($c).'9:'.$Col($c + $n - 1).($r - 1))->applyFromArray($thin)->getAlignment()->setVertical('center')->setHorizontal('center');
                    $sh->setCellValue($Col($c + 1).$r, 'TOTAL');
                    foreach ([0, 4, 5, 6, 7, 8, 9, 10, 11] as $off) {
                        if ($off < $n) {
                            $L = $Col($c + $off);
                            $sh->setCellValue($L.$r, "=SUM({$L}9:{$L}".($r - 1).')');
                        }
                    }
                    $sh->getStyle($Col($c).$r.':'.$Col($c + $n - 1).$r)->applyFromArray($thin + $fill('DDEBF7'))->getFont()->setBold(true);
                }
                $sh->getStyle($Col($c + 7).'9:'.$Col($c + $n - 1).max($r, 9))->getNumberFormat()->setFormatCode($S);
                foreach ([10.7, 10.7, 13.6, 10.7, 11.6, 9.4, 10.3, 13.7, 11.6, 13.4, 12, 10.7] as $i => $w) {
                    if ($i < $n) {
                        $sh->getColumnDimension($Col($c + $i))->setWidth($w);
                    }
                }
            }
            $sh->getColumnDimension('A')->setWidth(3);
            $sh->getColumnDimension('N')->setWidth(4);
            $sh->getRowDimension(8)->setRowHeight(32);
            $sh->freezePane('A9');
        }
        if (! $book->getSheetCount()) {
            $book->createSheet()->setTitle('SIN SALIDAS')->setCellValue('A1', 'Sin salidas en el período.');
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /**
     * "Ventas del día" as the BOARD shows it (the client, 2026-12-01: "les agrada lo que ven en el tablero pero el Excel no se
     * parece... varias opciones: con cabecera, sin cabecera, con color, sin color, con tarjetas, sin tarjetas"): one sheet per
     * day; Lima -> Chiclayo on the left, Chiclayo -> Lima on the right; one value per cell (each boarding point and its time
     * in their own cells). $opt: header (title line), color (fills, red amounts, blue / red fuel), cards (the key figures).
     */
    public static function daySalesBoardXlsx(int $cid, string $from, string $to, ?array $warehouses, array $opt, string $company = ''): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $opt += ['header' => true, 'color' => true, 'cards' => true];
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->removeSheetByIndex(0);
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);
        $days = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->where('status', '!=', 'cancelled')
            ->whereBetween('departure_at', [$from.' 00:00:00', $to.' 23:59:59'])->selectRaw('DATE(departure_at) d')->distinct()->orderBy('d')->pluck('d');
        $Col = fn (int $i) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
        $money = '#,##0.00';
        $thin = ['borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'C9CED6']]]];
        $fill = fn ($rgb) => $opt['color'] ? ['fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]]] : [];
        $font = fn ($sh, $range, $rgb) => $opt['color'] ? $sh->getStyle($range)->getFont()->getColor()->setRGB($rgb) : null;
        $DAYS = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
        // The board's cards, each with its colour (TransportStrip).
        $CARDS = [['Salidas', '2563EB'], ['Pasajeros', '1E3A8A'], ['Ocupación', 'EA580C'], ['Pasajes', '7C3AED'],
            ['Encom. + exceso', 'DB2777'], ['Ingreso del día', '6D28D9'], ['Peaje', '16A34A'], ['Combustible', 'CA8A04']];
        foreach ($days as $d) {
            $day = self::daySales($cid, (string) $d, $warehouses);
            $sh = $book->createSheet()->setTitle(date('d-m', strtotime($d)));
            $maxPts = min(4, max(1, ...array_map(fn ($r) => count($r['points'] ?? []), array_merge($day['lima'], $day['chiclayo'], [['points' => [1]]]))));
            $head = ['Bus', 'Serv.'];
            for ($k = 1; $k <= $maxPts; $k++) {
                array_push($head, $maxPts > 1 ? "Embarque $k" : 'Embarque', $maxPts > 1 ? "Hora $k" : 'Hora');
            }
            // Pasajes / Encomiendas / Exceso + Total, as the board (user, 2026-12-18).
            $head = array_merge($head, ['Pax', 'Asientos', 'Libres', 'Pasajes', 'Encomiendas', 'Exceso', 'Total', 'Peaje', 'Combustible']);
            $n = count($head);
            $r0 = 1;
            if ($opt['header']) {
                $dt = \Illuminate\Support\Carbon::parse($d);
                $sh->setCellValue('A1', 'VENTAS DEL DÍA — '.$DAYS[$dt->isoWeekday()].' '.$dt->format('d-m-Y').($company ? ' · '.$company : ''));
                $sh->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $font($sh, 'A1', '152D4A');
                $r0 = 3;
            }
            foreach (['lima' => 'LIMA → CHICLAYO', 'chiclayo' => 'CHICLAYO → LIMA'] as $side => $title) {
                $c = $side === 'lima' ? 1 : $n + 2;
                $L = $Col($c + $n - 1);
                $rows = $day[$side];
                $r = $r0;
                $sum = fn ($k) => array_sum(array_map(fn ($x) => (float) ($x[$k] ?? 0), $rows));
                $seats = $sum('seats');
                $sh->setCellValue($Col($c).$r, $title.'   '.count($rows).' salidas');
                $sh->mergeCells($Col($c).$r.':'.$L.$r);
                $sh->getStyle($Col($c).$r)->getFont()->setBold(true)->setSize(12);
                $font($sh, $Col($c).$r, '152D4A');
                $r++;
                if ($opt['cards']) {
                    // Two rows of four cards (label over figure), each card two columns wide.
                    $vals = [count($rows), (int) $sum('pax'), $seats ? round($sum('pax') / $seats, 3) : null, $sum('amount'),
                        $sum('parcels') + $sum('excess'), $sum('amount') + $sum('parcels') + $sum('excess'), $sum('toll'), $sum('fuel')];
                    foreach ($CARDS as $i => [$label, $rgb]) {
                        $cc = $c + ($i % 4) * 2;
                        $rr = $r + intdiv($i, 4) * 2;
                        $a = $Col($cc).$rr.':'.$Col($cc + 1).$rr;
                        $b = $Col($cc).($rr + 1).':'.$Col($cc + 1).($rr + 1);
                        $sh->setCellValue($Col($cc).$rr, $label)->mergeCells($a);
                        $sh->setCellValue($Col($cc).($rr + 1), $vals[$i])->mergeCells($b);
                        $sh->getStyle($a.':'.$Col($cc + 1).($rr + 1))->applyFromArray($thin + $fill('F8FAFC') + ['alignment' => ['horizontal' => 'center']]);
                        $sh->getStyle($a)->getFont()->setSize(9);
                        $sh->getStyle($b)->getFont()->setBold(true)->setSize(13);
                        $font($sh, $a, $rgb);
                        $font($sh, $b, $rgb);
                        $sh->getStyle($Col($cc).($rr + 1))->getNumberFormat()->setFormatCode($i === 2 ? '0%' : ($i >= 3 ? '"S/ "#,##0' : '0'));
                    }
                    $r += 5;
                }
                $sh->fromArray($head, null, $Col($c).$r);
                $sh->getStyle($Col($c).$r.':'.$L.$r)->applyFromArray($thin + $fill('152D4A'))->getFont()->setBold(true);
                $font($sh, $Col($c).$r.':'.$L.$r, 'FFFFFF');
                $first = $r + 1;
                foreach ($rows as $i => $x) {
                    $r++;
                    $line = [preg_replace('/^bus\s*/i', '', (string) $x['bus']), mb_strtoupper(mb_substr((string) $x['category'], 0, 3))];
                    $pts = array_values($x['points'] ?? []);
                    for ($k = 0; $k < $maxPts; $k++) {
                        $p = $pts[$k] ?? null;
                        array_push($line, $p['name'] ?? null, ! empty($p['at']) ? date('g:i A', strtotime($p['at'])) : null);
                    }
                    array_push($line, (int) $x['pax'], $x['seats'] ?: null, $x['free'], (float) $x['amount'], $x['parcels'] ?: null, $x['excess'] ?: null,
                        round((float) $x['amount'] + (float) $x['parcels'] + (float) $x['excess'], 2),
                        $x['toll'] !== null ? (float) $x['toll'] : null, $x['fuel'] !== null ? round((float) $x['fuel'], 2) : null);
                    $sh->fromArray($line, null, $Col($c).$r, true);
                    if ($i % 2 === 0) {
                        $sh->getStyle($Col($c).$r.':'.$L.$r)->applyFromArray($fill('F4F6FA'));
                    }
                    if ((float) $x['amount'] < 3000) {
                        $font($sh, $Col($c + $n - 6).$r, 'DC2626');
                    }
                    if ($x['fuel'] !== null) {
                        $font($sh, $L.$r, ($x['fuel_src'] ?? null) === 'validated' ? '2563EB' : 'DC2626');
                    }
                }
                // Totals, as the board's foot.
                $r++;
                $sh->setCellValue($Col($c).$r, 'Total');
                foreach (['Pax' => 'pax', 'Asientos' => 'seats', 'Libres' => 'free', 'Pasajes' => 'amount', 'Encomiendas' => 'parcels', 'Exceso' => 'excess', 'Peaje' => 'toll', 'Combustible' => 'fuel'] as $h => $k) {
                    $sh->setCellValue($Col($c + array_search($h, $head, true)).$r, round($sum($k), 2));
                }
                $sh->setCellValue($Col($c + array_search('Total', $head, true)).$r, round($sum('amount') + $sum('parcels') + $sum('excess'), 2));
                $sh->getStyle($Col($c).$first.':'.$L.$r)->applyFromArray($thin);
                $sh->getStyle($Col($c).$r.':'.$L.$r)->applyFromArray($fill('E8EEF9'))->getFont()->setBold(true);
                $sh->getStyle($Col($c + $n - 6).$first.':'.$L.$r)->getNumberFormat()->setFormatCode($money);
                $sh->getStyle($Col($c).$first.':'.$Col($c).$r)->getFont()->setBold(true);
                foreach ($head as $k => $h) {
                    $sh->getColumnDimension($Col($c + $k))->setWidth(str_starts_with($h, 'Embarque') ? 12 : ($k < 2 ? 7 : ($h === 'Encomiendas' ? 12.5 : 10.5)));
                }
            }
            $sh->getColumnDimension($Col($n + 1))->setWidth(3);
            $sh->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(1);
        }
        if (! $book->getSheetCount()) {
            $book->createSheet()->setTitle('SIN SALIDAS')->setCellValue('A1', 'Sin salidas en el período.');
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /**
     * The round trip's toll and fuel per Lima departure id (her daily sheet puts both on the Lima row): the departure plus
     * the bus's next return with passengers within 4 days, before its next Lima departure -- the pairing of busTrips().
     * Fuel only when typed (null when neither leg has it).
     */
    public static function roundTripCosts(int $cid, string $from, string $to, ?array $warehouses): array
    {
        $ends = self::ends($cid);
        $trips = self::trips($cid, $from, date('Y-m-d', strtotime($to.' +4 days')), $warehouses)->sortBy('at')->groupBy('vehicle_id');
        $out = [];
        foreach ($trips as $list) {
            $list = $list->values();
            foreach ($list as $i => $t) {
                if ($t->origin_id !== $ends['LIMA'] || (int) $t->pax === 0) {
                    continue;
                }
                $back = null;
                foreach ($list->slice($i + 1) as $n) {
                    if ($n->origin_id === $ends['LIMA'] && (int) $n->pax > 0) {
                        break;
                    }
                    if ($n->origin_id === $ends['CHICLAYO'] && (int) $n->pax > 0) {
                        $back = strtotime($n->at) - strtotime($t->at) < 4 * 86400 ? $n : null;
                        break;
                    }
                }
                $fuel = $t->fuel === null && ($back->fuel ?? null) === null ? null : round((float) $t->fuel + (float) ($back->fuel ?? 0), 2);
                $out[$t->id] = ['toll' => round((float) $t->toll + (float) ($back->toll ?? 0), 2), 'fuel' => $fuel,
                    'fuel_val' => $t->fuel_src === 'validated' && (! $back || $back->fuel_src === 'validated')];
            }
        }

        return $out;
    }

    /** Header bold on blue, totals bold, money with 2 decimals, widths to fit, the title rows bold. */
    private static function style($sh, string $header, ?string $total, string $money, array $titleRows): void
    {
        $sh->getStyle($header)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sh->getStyle($header)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E78');
        $sh->getStyle($header)->getAlignment()->setWrapText(true)->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        if ($total) {
            $sh->getStyle($total)->getFont()->setBold(true);
            $sh->getStyle($total)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('DDEBF7');
        }
        $sh->getStyle($money)->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (array_merge([1], $titleRows) as $tr) {
            $sh->getStyle($tr.':'.$tr)->getFont()->setBold(true);
            $sh->getStyle($tr.':'.$tr)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        }
        foreach ($sh->getColumnIterator() as $col) {
            $sh->getColumnDimension($col->getColumnIndex())->setWidth(13);
        }
        $sh->freezePane(preg_replace('/^([A-Z]+)(\d+).*/', '$1', $header).((int) preg_replace('/^[A-Z]+(\d+).*/', '$1', $header) + 1));
    }
}
