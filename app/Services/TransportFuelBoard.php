<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard's "Combustible" board (user's request, 2026-11-30; administración and dirección). From Repsol's fleet card
 * loads (transport_fuel_loads, uploaded in Integración -> Combustible Repsol) and the departures' costs (TransportProfit, so
 * every board agrees):
 *  - key figures: gallons, soles, price per gallon, the fleet's km per gallon, fuel per passenger and share of the income;
 *  - how the price of the gallon moves the profit: the last 12 months' profit against the profit at the first month's price;
 *  - the loading rhythm of every bus (one dot per load) and its anomalies (a load less than 20 h after the one before, an
 *    oversized load, a load that fed no departure, a bus burning more than the fleet);
 *  - fuel per route (per departure, per passenger, share of the tickets) in the order of the line;
 *  - km per gallon of each bus.
 */
class TransportFuelBoard
{
    /** A load this soon after the one before (same bus) is an anomaly. */
    public const CLOSE_HOURS = 20;

    /** A load bigger than this (gallons) is an anomaly: the buses load 120-150. */
    public const BIG_GALLONS = 170;

    /** A bus whose km per gallon is this much under the fleet's is flagged. */
    public const LOW_YIELD = 0.10;

    public static function compute(int $cid, string $from, string $to, ?array $warehouses): array
    {
        $since = min($from, Carbon::parse($to)->startOfMonth()->subMonths(11)->toDateString());
        $firstLoad = DB::table('transport_fuel_loads')->where('company_id', $cid)->min('loaded_at');
        if (! $firstLoad) {
            return ['enabled' => true, 'empty' => true, 'from' => $from, 'to' => $to];
        }
        $since = max($since, substr((string) $firstLoad, 0, 7).'-01');
        $profit = TransportProfit::compute($cid, min($since, $from), $to, $warehouses);
        $all = collect($profit['routes'])->flatMap(fn ($r) => $r['trips'])->where('result', '!=', 'pending')->values();
        $inPeriod = fn ($t) => substr((string) $t['departure_at'], 0, 10) >= $from && substr((string) $t['departure_at'], 0, 10) <= $to;
        $run = $all->filter($inPeriod)->values();

        $loadsAll = DB::table('transport_fuel_loads as l')->leftJoin('vehicles as v', 'v.id', '=', 'l.vehicle_id')->where('l.company_id', $cid)
            ->whereBetween('l.loaded_at', [$since.' 00:00:00', $to.' 23:59:59'])->orderBy('l.loaded_at')
            ->get(['l.id', 'l.vehicle_id', 'l.plate', 'l.loaded_at', 'l.city', 'l.station', 'l.gallons', 'l.unit_price', 'l.amount', 'l.cost_center', 'l.trips', 'l.product', 'v.name as bus']);
        $loads = $loadsAll->filter(fn ($l) => substr($l->loaded_at, 0, 10) >= $from)->values();
        $busLoads = $loads->whereNotNull('vehicle_id');
        $others = $loads->whereNull('vehicle_id');

        // ---- key figures
        $gal = (float) $busLoads->sum('gallons');
        $amount = (float) $busLoads->sum('amount');
        $fuelCost = (float) $run->sum(fn ($t) => $t['costs']['fuel']);
        $validated = (float) $run->whereIn('fuel_src', ['per_km', 'validated'])->sum(fn ($t) => $t['costs']['fuel']);
        $kmVal = (float) $run->whereIn('fuel_src', ['per_km', 'validated'])->sum(fn ($t) => (float) $t['km']);
        $galVal = (float) $run->whereIn('fuel_src', ['per_km', 'validated'])->sum(fn ($t) => (float) $t['fuel_gal']);
        $income = (float) $run->sum(fn ($t) => $t['income']['total']);
        $tickets = (float) $run->sum(fn ($t) => $t['income']['tickets']);
        $pax = (int) $run->sum('sold');
        $fleetYield = $galVal > 0 ? $kmVal / $galVal : null;

        // ---- price vs profit, month by month
        $months = [];
        $byMonth = $all->groupBy(fn ($t) => substr((string) $t['departure_at'], 0, 7));
        $loadMonth = $loadsAll->whereNotNull('vehicle_id')->groupBy(fn ($l) => substr($l->loaded_at, 0, 7));
        $base = null;
        for ($m = Carbon::parse($since)->startOfMonth(); $m->lte(Carbon::parse($to)); $m->addMonth()) {
            $k = $m->format('Y-m');
            $g = $byMonth[$k] ?? collect();
            $lm = $loadMonth[$k] ?? collect();
            $price = (float) $lm->sum('gallons') > 0 ? (float) $lm->sum('amount') / (float) $lm->sum('gallons') : null;
            if ($price === null) {
                continue;
            }
            $base ??= $price;
            $mGal = (float) $g->whereIn('fuel_src', ['per_km', 'validated'])->sum(fn ($t) => (float) $t['fuel_gal']);
            $p = (float) $g->sum('profit');
            $months[] = ['month' => $k, 'price' => round($price, 2), 'gallons' => round($mGal), 'fuel' => round((float) $g->sum(fn ($t) => $t['costs']['fuel']), 2),
                'profit' => round($p, 2), 'profit_base' => round($p + $mGal * ($price - $base), 2), 'trips' => $g->count()];
        }
        $recent = array_slice($months, -3);
        $galMonth = $recent ? array_sum(array_column($recent, 'gallons')) / count($recent) : 0;

        // ---- each bus's loading rhythm and its anomalies
        $buses = DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')
            ->whereIn('id', DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereNotNull('vehicle_id')->select('vehicle_id'))
            ->get(['id', 'name', 'plate_number']);
        $prevOf = [];
        foreach ($loadsAll->whereNotNull('vehicle_id')->groupBy('vehicle_id') as $vid => $ls) {
            $prev = null;
            foreach ($ls as $l) {
                $prevOf[$l->id] = $prev;
                $prev = $l;
            }
        }
        $yieldOf = [];
        foreach ($run->whereIn('fuel_src', ['per_km', 'validated'])->groupBy('vehicle_id') as $vid => $g) {
            $gg = (float) $g->sum(fn ($t) => (float) $t['fuel_gal']);
            $yieldOf[$vid] = ['km' => (float) $g->sum(fn ($t) => (float) $t['km']), 'gal' => $gg, 'soles' => (float) $g->sum(fn ($t) => $t['costs']['fuel']), 'trips' => $g->count()];
        }
        // Departures of each bus in the period by direction (user, 2026-12-03): down the line (Lima -> Chiclayo, origin's
        // line_order lower) or up (Chiclayo -> Lima), by transport_locations.line_order.
        $order = DB::table('transport_locations')->where('company_id', $cid)->pluck('line_order', 'id');
        $dirOf = [];
        foreach ($run as $t) {
            $o = (int) ($order[$t['origin_id']] ?? 0);
            $d = (int) ($order[$t['destination_id']] ?? 0);
            $k = $o && $d ? ($o < $d ? 'down' : 'up') : 'other';
            $dirOf[$t['vehicle_id']][$k] = ($dirOf[$t['vehicle_id']][$k] ?? 0) + 1;
        }
        $anomalies = [];
        $rhythm = [];
        foreach ($buses as $b) {
            $ls = $busLoads->where('vehicle_id', $b->id)->values();
            $dots = [];
            $gaps = [];
            $flags = 0;
            foreach ($ls as $l) {
                $p = $prevOf[$l->id] ?? null;
                $hours = $p ? (strtotime($l->loaded_at) - strtotime($p->loaded_at)) / 3600 : null;
                if ($hours !== null) {
                    $gaps[] = $hours / 24;
                }
                $why = [];
                if ($hours !== null && $hours < self::CLOSE_HOURS) {
                    $why[] = 'close';
                }
                if ((float) $l->gallons > self::BIG_GALLONS) {
                    $why[] = 'big';
                }
                // A load of the last 2 days may still be waiting for its round trip: not an anomaly yet.
                if ($l->trips !== null && (int) $l->trips === 0 && strtotime($l->loaded_at) < time() - 2 * 86400) {
                    $why[] = 'idle';
                }
                $flags += $why ? 1 : 0;
                $dots[] = ['at' => $l->loaded_at, 'gal' => round((float) $l->gallons, 1), 'amount' => round((float) $l->amount, 2), 'city' => $l->city, 'why' => $why];
                if ($why) {
                    $anomalies[] = ['id' => (int) $l->id, 'bus' => $b->name, 'plate' => $b->plate_number, 'at' => $l->loaded_at, 'city' => $l->city, 'station' => $l->station,
                        'gal' => round((float) $l->gallons, 1), 'amount' => round((float) $l->amount, 2), 'why' => $why,
                        'hours' => $hours !== null ? round($hours, 1) : null];
                }
            }
            sort($gaps);
            $y = $yieldOf[$b->id] ?? null;
            $kmGal = $y && $y['gal'] > 0 ? $y['km'] / $y['gal'] : null;
            $low = $kmGal !== null && $fleetYield && $kmGal < $fleetYield * (1 - self::LOW_YIELD);
            $rhythm[] = ['vehicle_id' => (int) $b->id, 'bus' => $b->name, 'plate' => $b->plate_number, 'loads' => $dots, 'n' => count($dots),
                'gallons' => round((float) $ls->sum('gallons')), 'amount' => round((float) $ls->sum('amount'), 2),
                'gap' => $gaps ? round($gaps[intdiv(count($gaps), 2)], 1) : null, 'flags' => $flags, 'low_yield' => $low,
                'status' => ! $dots ? 'none' : ($flags || $low ? 'anomaly' : 'normal'),
                'trips_down' => $dirOf[$b->id]['down'] ?? 0, 'trips_up' => $dirOf[$b->id]['up'] ?? 0, 'trips_other' => $dirOf[$b->id]['other'] ?? 0];
        }
        usort($rhythm, fn ($a, $b) => (int) preg_replace('/\D/', '', $a['bus']) <=> (int) preg_replace('/\D/', '', $b['bus']));
        usort($anomalies, fn ($a, $b) => strcmp($b['at'], $a['at']));

        // ---- per route (line order, from TransportProfit)
        $routes = [];
        foreach ($profit['routes'] as $r) {
            $g = collect($r['trips'])->where('result', '!=', 'pending')->filter($inPeriod);
            if ($g->isEmpty()) {
                continue;
            }
            $f = (float) $g->sum(fn ($t) => $t['costs']['fuel']);
            $v = $g->whereIn('fuel_src', ['per_km', 'validated']);
            $sold = (int) $g->sum('sold');
            $tk = (float) $g->sum(fn ($t) => $t['income']['tickets']);
            $routes[] = ['route' => $r['route'], 'trips' => $g->count(), 'fuel' => round($f, 2), 'validated' => round((float) $v->sum(fn ($t) => $t['costs']['fuel']), 2),
                'per_trip' => round($f / $g->count(), 2), 'pax' => $sold, 'per_pax' => $sold ? round($f / $sold, 2) : null,
                'gal_trip' => $v->count() ? round((float) $v->sum(fn ($t) => (float) $t['fuel_gal']) / $v->count(), 1) : null,
                'of_tickets' => $tk > 0 ? round($f / $tk * 100, 1) : null, 'km' => $g->first()['km']];
        }

        // ---- km per gallon of each bus
        $yields = [];
        foreach ($buses as $b) {
            $y = $yieldOf[$b->id] ?? null;
            if (! $y || $y['gal'] <= 0) {
                continue;
            }
            $yields[] = ['bus' => $b->name, 'plate' => $b->plate_number, 'km' => round($y['km']), 'gal' => round($y['gal'], 1), 'trips' => $y['trips'],
                'km_gal' => round($y['km'] / $y['gal'], 2), 'per_km' => $y['km'] > 0 ? round($y['soles'] / $y['km'], 2) : null,
                'low' => $fleetYield && $y['km'] / $y['gal'] < $fleetYield * (1 - self::LOW_YIELD)];
        }
        usort($yields, fn ($a, $b) => $b['km_gal'] <=> $a['km_gal']);

        $idle = fn ($l) => $l->trips !== null && (int) $l->trips === 0 && strtotime($l->loaded_at) < time() - 2 * 86400;
        $first = $loads->min('loaded_at');
        $last = $loads->max('loaded_at');

        return [
            'enabled' => true, 'empty' => false, 'from' => $from, 'to' => $to,
            'loads_from' => $first ? substr($first, 0, 10) : null, 'loads_to' => $last ? substr($last, 0, 10) : null,
            'uploaded_to' => substr((string) DB::table('transport_fuel_loads')->where('company_id', $cid)->max('loaded_at'), 0, 10) ?: null,
            'totals' => [
                'loads' => $busLoads->count(), 'gallons' => round($gal, 1), 'amount' => round($amount, 2), 'price' => $gal > 0 ? round($amount / $gal, 2) : null,
                'fuel' => round($fuelCost, 2), 'validated' => round($validated, 2), 'validated_pct' => $fuelCost > 0 ? (int) round($validated / $fuelCost * 100) : null,
                'km_gal' => $fleetYield ? round($fleetYield, 2) : null, 'per_km' => $kmVal > 0 ? round($validated / $kmVal, 2) : null,
                'per_pax' => $pax ? round($fuelCost / $pax, 2) : null, 'of_income' => $income > 0 ? round($fuelCost / $income * 100, 1) : null,
                'of_tickets' => $tickets > 0 ? round($fuelCost / $tickets * 100, 1) : null, 'trips' => $run->count(), 'pax' => $pax,
                'anomalies' => count($anomalies), 'idle_loads' => $busLoads->filter($idle)->count(), 'idle_amount' => round((float) $busLoads->filter($idle)->sum('amount'), 2),
                'others_amount' => round((float) $others->sum('amount'), 2), 'others_loads' => $others->count(),
                'per_sol_gallon' => round($galMonth), // a sol more per gallon costs this much a month (last 3 months' gallons)
            ],
            'months' => $months,
            'rhythm' => $rhythm,
            'anomalies' => array_slice($anomalies, 0, 60),
            'routes' => $routes,
            'yields' => $yields,
            'others' => $others->groupBy('plate')->map(fn ($g, $p) => ['plate' => $p, 'center' => $g->first()->cost_center, 'loads' => $g->count(),
                'gallons' => round((float) $g->sum('gallons'), 1), 'amount' => round((float) $g->sum('amount'), 2)])->sortByDesc('amount')->values()->all(),
            'limits' => ['close_hours' => self::CLOSE_HOURS, 'big_gallons' => self::BIG_GALLONS, 'low_yield' => (int) (self::LOW_YIELD * 100)],
        ];
    }
}
