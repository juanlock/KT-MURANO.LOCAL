<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Real fuel per departure (2026-11-30, the user: "pon en azul si la información está validada y en rojo si viene de cálculo
 * o digitado a mano"). A bus loads diesel (Repsol's fleet card, RepsolFuelImport) about every 2 days, once per round trip:
 * each load feeds the departures of that bus from the load (3 h before, in case the departure was recorded earlier)
 * until the next load (3 h before it). The load's soles and gallons are shared among them by the route's km.
 * The result goes to transport_trips.fuel_validated / fuel_validated_gal; a departure without a load stays with its typed
 * (fuel_cost) or calculated fuel, shown in red on the boards.
 */
class TransportFuel
{
    /** How long before a load a departure may still be fed by it (a departure recorded with its planned time). */
    private const LEAD_H = 3;

    /** The last load of a bus feeds its departures up to this many days later (no next load yet). */
    private const TAIL_DAYS = 4;

    /** The fuel a departure counts and where it comes from: validated (Repsol) | typed (by hand) | null (none). */
    public static function pick(object $t): array
    {
        if (isset($t->fuel_validated) && $t->fuel_validated !== null) {
            return [(float) $t->fuel_validated, 'validated'];
        }
        if (isset($t->fuel_cost) && $t->fuel_cost !== null) {
            return [(float) $t->fuel_cost, 'typed'];
        }

        return [null, null];
    }

    /** Shares every load among its bus's departures. Returns {loads, assigned, unassigned, trips, amount}. */
    public static function allocate(int $companyId): array
    {
        $loads = DB::table('transport_fuel_loads')->where('company_id', $companyId)->whereNotNull('vehicle_id')
            ->orderBy('vehicle_id')->orderBy('loaded_at')->get(['id', 'vehicle_id', 'loaded_at', 'gallons', 'amount'])->groupBy('vehicle_id');
        $trips = DB::table('transport_trips as t')->leftJoin('transport_routes as r', 'r.id', '=', 't.route_id')
            ->where('t.company_id', $companyId)->whereNull('t.deleted_at')->where('t.status', '<>', 'cancelled')
            ->whereIn('t.vehicle_id', $loads->keys()->all() ?: [0])->orderBy('t.departure_at')
            ->get(['t.id', 't.vehicle_id', 't.departure_at', 'r.distance_km'])->groupBy('vehicle_id');

        $share = [];   // trip id => [soles, gallons]
        $perLoad = []; // load id => departures fed
        $stats = ['loads' => 0, 'assigned' => 0, 'unassigned' => 0, 'trips' => 0, 'amount' => 0.0, 'unassigned_amount' => 0.0];
        foreach ($loads as $vid => $ls) {
            $ts = ($trips[$vid] ?? collect())->values();
            $ls = $ls->values();
            $j = 0;
            foreach ($ls as $i => $l) {
                $stats['loads']++;
                $stats['amount'] += (float) $l->amount;
                $start = date('Y-m-d H:i:s', strtotime($l->loaded_at) - self::LEAD_H * 3600);
                $end = isset($ls[$i + 1]) ? date('Y-m-d H:i:s', strtotime($ls[$i + 1]->loaded_at) - self::LEAD_H * 3600)
                    : date('Y-m-d H:i:s', strtotime($l->loaded_at) + self::TAIL_DAYS * 86400);
                while ($j < count($ts) && $ts[$j]->departure_at < $start) {
                    $j++;
                }
                $fed = [];
                for ($k = $j; $k < count($ts) && $ts[$k]->departure_at < $end; $k++) {
                    $fed[] = $ts[$k];
                }
                $perLoad[$l->id] = count($fed);
                if (! $fed) {
                    $stats['unassigned']++;
                    $stats['unassigned_amount'] += (float) $l->amount;

                    continue;
                }
                $stats['assigned']++;
                $km = array_map(fn ($t) => max(1.0, (float) $t->distance_km), $fed);
                $sum = array_sum($km);
                foreach ($fed as $n => $t) {
                    $share[$t->id][0] = ($share[$t->id][0] ?? 0) + (float) $l->amount * $km[$n] / $sum;
                    $share[$t->id][1] = ($share[$t->id][1] ?? 0) + (float) $l->gallons * $km[$n] / $sum;
                }
            }
        }
        $stats['trips'] = count($share);

        DB::transaction(function () use ($companyId, $share, $perLoad) {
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
            DB::table('transport_fuel_loads')->where('company_id', $companyId)->update(['trips' => null]);
            foreach (collect($perLoad)->groupBy(fn ($n) => $n, true) as $n => $group) {
                foreach (array_chunk(array_keys($group->all()), 500) as $ids) {
                    DB::table('transport_fuel_loads')->whereIn('id', $ids)->update(['trips' => $n]);
                }
            }
        });
        $stats['amount'] = round($stats['amount'], 2);
        $stats['unassigned_amount'] = round($stats['unassigned_amount'], 2);

        return $stats;
    }

    /** Whether the company has any Repsol load (the boards then say what is validated). */
    public static function hasLoads(int $companyId): bool
    {
        return DB::table('transport_fuel_loads')->where('company_id', $companyId)->exists();
    }
}
