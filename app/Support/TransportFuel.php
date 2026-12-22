<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Real fuel per departure (2026-11-30, the user: "pon en azul si la información está validada y en rojo si viene de cálculo
 * o digitado a mano"). Fuel is counted BY THE KILOMETRES DRIVEN (user, 2026-12-04): a tankful lasts about a round trip, and
 * a bus may rest days between trips, so the fuel carries over -- it is NOT spent in the one departure that falls in a load's
 * time window. Each bus gets a real cost per km from its own Repsol loads (soles and gallons loaded ÷ km driven); every
 * departure then costs `route km × that rate`. So an outbound and its return each pay their own kilometres (~half a round
 * trip) and an idle bus never dumps a whole tank on a single leg. A bus with too little km uses the fleet average; a bus
 * with no Repsol load keeps its typed (fuel_cost) fuel, shown in red. The result goes to
 * transport_trips.fuel_validated / fuel_validated_gal (blue on the boards).
 */
class TransportFuel
{
    /** A bus needs at least this many km (over the loaded period) for its own cost/km to be reliable; else the fleet average. */
    private const MIN_KM = 500;

    /**
     * The fuel a departure counts on the profit boards and where it comes from: per_km (the bus's Repsol loads ÷ its km ×
     * the route's km -- CALCULATED, amber, never shown as "validated": 2026-12-21, the user) | typed (by hand) | null (none).
     * 'validated' is kept for Repsol's real loads only (pickReal).
     */
    public static function pick(object $t): array
    {
        if (self::realMode()) {
            return self::pickReal($t);
        }
        if (isset($t->fuel_validated) && $t->fuel_validated !== null) {
            return [(float) $t->fuel_validated, 'per_km'];
        }
        if (isset($t->fuel_cost) && $t->fuel_cost !== null) {
            return [(float) $t->fuel_cost, 'typed'];
        }

        return [null, null];
    }

    /**
     * Fuel per departure, by the kilometres driven (user, 2026-12-04). A fuel load is NOT spent in the departure that
     * happens to fall in its time window -- a tankful lasts about a round trip (~1,500 km), and a bus may rest days between
     * trips, so the fuel carries over. Instead each BUS has a real cost per km, from its own Repsol loads: soles (and
     * gallons) loaded ÷ kilometres driven. Every departure then costs `route km × that rate`, so an outbound and its return
     * each pay their own kilometres (~half a round trip) and an idle bus never dumps a whole tank on one leg.
     * A bus with too few kilometres to be reliable, or none of its own, uses the fleet's average rate. A bus with no Repsol
     * load at all keeps its typed (red) fuel. Returns {loads, assigned, unassigned, trips, amount}.
     */
    public static function allocate(int $companyId): array
    {
        // Real fuel bought per bus (Repsol loads).
        $fills = DB::table('transport_fuel_loads')->where('company_id', $companyId)->whereNotNull('vehicle_id')
            ->selectRaw('vehicle_id, SUM(gallons) gal, SUM(amount) soles, COUNT(*) loads')->groupBy('vehicle_id')->get()->keyBy('vehicle_id');
        // Every live departure and its route's kilometres.
        $trips = DB::table('transport_trips as t')->leftJoin('transport_routes as r', 'r.id', '=', 't.route_id')
            ->where('t.company_id', $companyId)->whereNull('t.deleted_at')->where('t.status', '<>', 'cancelled')
            ->whereNotNull('t.vehicle_id')->orderBy('t.departure_at')->get(['t.id', 't.vehicle_id', 't.departure_at', 'r.distance_km']);
        $kmByBus = [];
        foreach ($trips as $t) {
            $kmByBus[$t->vehicle_id] = ($kmByBus[$t->vehicle_id] ?? 0) + max(0.0, (float) $t->distance_km);
        }
        // Fleet average, used as the fallback (only buses that bought fuel count toward it).
        $fGal = $fSoles = $fKm = 0.0;
        foreach ($fills as $vid => $f) {
            $fGal += (float) $f->gal;
            $fSoles += (float) $f->soles;
            $fKm += $kmByBus[$vid] ?? 0;
        }
        $fleetSpk = $fKm > 0 ? $fSoles / $fKm : 0.0;
        $fleetGpk = $fKm > 0 ? $fGal / $fKm : 0.0;
        // Each bus's cost and gallons per km (its own when it has enough km, else the fleet average).
        $rate = []; // vehicle_id => [solesPerKm, gallonsPerKm]
        foreach ($fills as $vid => $f) {
            $km = $kmByBus[$vid] ?? 0;
            $rate[$vid] = $km >= self::MIN_KM
                ? [(float) $f->soles / $km, (float) $f->gal / $km]
                : [$fleetSpk, $fleetGpk];
        }

        $share = []; // trip id => [soles, gallons]
        foreach ($trips as $t) {
            if (! isset($rate[$t->vehicle_id])) {
                continue; // no Repsol load for this bus: its departures keep the typed fuel (red)
            }
            $km = max(0.0, (float) $t->distance_km);
            [$spk, $gpk] = $rate[$t->vehicle_id];
            $share[$t->id] = [round($km * $spk, 2), round($km * $gpk, 3)];
        }

        DB::transaction(function () use ($companyId, $share) {
            DB::table('transport_trips')->where('company_id', $companyId)->whereNotNull('fuel_validated')
                ->update(['fuel_validated' => null, 'fuel_validated_gal' => null]);
            foreach (array_chunk($share, 400, true) as $chunk) {
                $ids = array_keys($chunk);
                $soles = $gal = '';
                foreach ($chunk as $id => [$s, $g]) {
                    $soles .= ' WHEN '.(int) $id.' THEN '.round($s, 2);
                    $gal .= ' WHEN '.(int) $id.' THEN '.round($g, 3);
                }
                DB::table('transport_trips')->whereIn('id', $ids)->update([
                    'fuel_validated' => DB::raw("CASE id $soles END"), 'fuel_validated_gal' => DB::raw("CASE id $gal END"),
                ]);
            }
            // The per-load "trips fed" count no longer applies (fuel goes by km, not by load window).
            DB::table('transport_fuel_loads')->where('company_id', $companyId)->update(['trips' => null]);
        });
        self::allocateReal($companyId, $trips);

        return [
            'loads' => (int) $fills->sum('loads'),
            'assigned' => count($rate),                       // buses whose fuel is now derived from their loads
            'unassigned' => 0,
            'trips' => count($share),                         // departures with validated (km-based) fuel
            'amount' => round($fSoles, 2),
            'unassigned_amount' => 0.0,
            'cost_per_km' => round($fleetSpk, 2),             // fleet average, for the helper on the boards
            'km_per_gal' => $fGal > 0 ? round($fKm / $fGal, 1) : 0,
            'price_per_gal' => $fGal > 0 ? round($fSoles / $fGal, 2) : 0,
        ];
    }

    /**
     * The "Real / Por km" selector of the profit boards (2026-12-21, the user: a client may want the real figure, not the
     * amber): ?fuel_mode=real makes pick() count Repsol's real loads (fuel_repsol, each load whole on the departure after it).
     */
    public static function realMode(): bool
    {
        return ! self::$forceKm && app()->bound('request') && request()->input('fuel_mode') === 'real';
    }

    private static bool $forceKm = false;

    /** Runs $fn always per km: for figures kept in the cache (break-even, route costs), shared by both modes. */
    public static function perKm(callable $fn)
    {
        $was = self::$forceKm;
        self::$forceKm = true;
        try {
            return $fn();
        } finally {
            self::$forceKm = $was;
        }
    }

    /**
     * The fuel a departure counts on the accounting reports (Producción por bus / Salidas, 2026-12-21, the user: "es un reporte
     * de cuadre contable... si te dan un valor obtenido por un reporte ese es el que prima"): the Repsol loads really put in
     * that departure (fuel_repsol), else the typed fuel. The per-km figure (fuel_validated) is only a helper there.
     */
    public static function pickReal(object $t): array
    {
        if (isset($t->fuel_repsol) && $t->fuel_repsol !== null) {
            return [(float) $t->fuel_repsol, 'validated'];
        }
        if (isset($t->fuel_cost) && $t->fuel_cost !== null) {
            return [(float) $t->fuel_cost, 'typed'];
        }

        return [null, null];
    }

    /**
     * Each Repsol load, as it is, to the first departure of its bus at or after the load (2026-12-21, Mayte: "según Repsol ese
     * vehículo consumió 2,886"): the 18-12 12:14 load in Lima feeds the 18-12 20:30 departure from Lima. Stored in
     * transport_trips.fuel_repsol (+ _gal) and transport_fuel_loads.trip_id. A departure of a bus with loads that got none
     * counts 0 (from the bus's first load on; earlier ones keep the typed fuel). A load after the bus's last departure waits
     * for the next one (allocate runs again after every AuraSoft / Repsol import). Nothing is averaged.
     */
    private static function allocateReal(int $companyId, $trips): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('transport_trips', 'fuel_repsol')) {
            return; // before its migration ran
        }
        $byBus = [];
        foreach ($trips as $t) {
            $byBus[$t->vehicle_id][] = $t; // already in departure order
        }
        $loads = DB::table('transport_fuel_loads')->where('company_id', $companyId)->whereNotNull('vehicle_id')->whereNotNull('loaded_at')
            ->orderBy('loaded_at')->get(['id', 'vehicle_id', 'loaded_at', 'gallons', 'amount']);
        $real = [];   // trip id => [soles, gallons]
        $loadTrip = []; // load id => trip id
        $first = [];  // vehicle id => its first load
        $ptr = [];
        foreach ($loads as $l) {
            $v = $l->vehicle_id;
            $first[$v] ??= (string) $l->loaded_at;
            $list = $byBus[$v] ?? [];
            $i = $ptr[$v] ?? 0;
            while ($i < count($list) && (string) $list[$i]->departure_at < (string) $l->loaded_at) {
                $i++;
            }
            $ptr[$v] = $i;
            if ($i < count($list)) {
                $tid = (int) $list[$i]->id;
                $real[$tid] = [($real[$tid][0] ?? 0) + (float) $l->amount, ($real[$tid][1] ?? 0) + (float) $l->gallons];
                $loadTrip[(int) $l->id] = $tid;
            }
        }

        DB::transaction(function () use ($companyId, $real, $loadTrip, $first) {
            DB::table('transport_trips')->where('company_id', $companyId)->whereNotNull('fuel_repsol')->update(['fuel_repsol' => null, 'fuel_repsol_gal' => null]);
            foreach ($first as $v => $at) {
                DB::table('transport_trips')->where('company_id', $companyId)->where('vehicle_id', $v)->whereNull('deleted_at')
                    ->where('departure_at', '>=', $at)->update(['fuel_repsol' => 0, 'fuel_repsol_gal' => 0]);
            }
            foreach (array_chunk($real, 400, true) as $chunk) {
                $soles = $gal = '';
                foreach ($chunk as $id => [$s, $g]) {
                    $soles .= ' WHEN '.(int) $id.' THEN '.round($s, 2);
                    $gal .= ' WHEN '.(int) $id.' THEN '.round($g, 3);
                }
                DB::table('transport_trips')->whereIn('id', array_keys($chunk))->update([
                    'fuel_repsol' => DB::raw("CASE id $soles END"), 'fuel_repsol_gal' => DB::raw("CASE id $gal END"),
                ]);
            }
            DB::table('transport_fuel_loads')->where('company_id', $companyId)->whereNotNull('trip_id')->update(['trip_id' => null]);
            foreach (array_chunk($loadTrip, 400, true) as $chunk) {
                $case = '';
                foreach ($chunk as $lid => $tid) {
                    $case .= ' WHEN '.(int) $lid.' THEN '.(int) $tid;
                }
                DB::table('transport_fuel_loads')->whereIn('id', array_keys($chunk))->update(['trip_id' => DB::raw("CASE id $case END")]);
            }
        });
    }

    /** Whether the company has any Repsol load (the boards then say what is validated). */
    public static function hasLoads(int $companyId): bool
    {
        return DB::table('transport_fuel_loads')->where('company_id', $companyId)->exists();
    }
}
