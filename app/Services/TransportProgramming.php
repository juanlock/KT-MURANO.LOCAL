<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard board "Programación" (user's request, 2026-11-26): a week of bus departures laid out like Operaciones' Excel
 * (a column per day, the Lima side and the north side, departures by time) with what Jelaf has sold for each one, and
 * programming by those sales.
 *
 *  - The PLAN of a date: the season plan that covers it, else the base timetable (Mon-Sat / Sunday) -- TransportSchedule --,
 *    plus the date's own changes (transport_schedule_changes: add a reinforcement, remove, change bus / time / tag).
 *  - JELAF's departures of the date: Control de Embarque (transport_boardings: past days = final, the next 14 days = sold so
 *    far, imported each night), one per "programación".
 *  - Each plan departure is matched to Jelaf's on the same side within 45 minutes (the same bus first). Unmatched: "plan
 *    only" (not open in Jelaf yet / nothing sold) or "Jelaf only" (not in the plan).
 *  - FORECAST of a future departure = sold + (1 - r(d)) x usual: r(d) = the share of a departure's tickets already sold d
 *    days before it (the booking curve of the last 120 days, per side), usual = the average final passengers of that side,
 *    weekday and hour over the last 8 weeks. Suggestion: >= 90 % of the seats -> reinforce; < 30 % -> low (merge / move).
 *  - Bus checks: a bus twice from the same side within 20 h, or from both sides within 10 h (it can't be there).
 */
class TransportProgramming
{
    public const HIGH = 0.9;

    public const LOW = 0.3;

    /**
     * The occupancy that pays a departure's costs (the user, 2026-11-26: a departure that already left is red under it, blue
     * from it to a full bus, green when full): costs / ticket income x occupancy of the last 30 days (TransportProfit), cached.
     */
    public static function breakEven(int $cid): array
    {
        return Cache::remember("transport_programming_be_$cid", 12 * 3600, fn () => \App\Support\TransportFuel::perKm(function () use ($cid) {
            $t = TransportProfit::compute($cid, now()->subDays(30)->toDateString(), now()->subDay()->toDateString(), null)['totals'] ?? [];
            $inc = (float) ($t['tickets_income'] ?? 0);
            $occ = (float) ($t['occupancy'] ?? 0) / 100;
            $be = $inc > 0 && $occ > 0 ? round($occ * (float) $t['costs'] / $inc, 3) : 0.6;

            return ['rate' => max(0.3, min(0.95, $be)), 'costs' => round((float) ($t['costs'] ?? 0)), 'tickets_income' => round($inc), 'occupancy' => $occ];
        }));
    }

    private const DAY_NAMES = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    public static function side(?string $origin): string
    {
        return strtoupper(trim((string) $origin)) === 'LIMA' ? 'lima' : 'chiclayo';
    }

    /** r(d) per side: the share of the final tickets already sold d days before the departure (d = 0..15). */
    public static function curve(int $cid): array
    {
        return Cache::remember("transport_programming_curve_$cid", 6 * 3600, function () use ($cid) {
            $rows = DB::table('transport_boardings')->where('company_id', $cid)
                ->whereBetween('travel_date', [now()->subDays(120)->toDateString(), now()->subDay()->toDateString()])->whereNotNull('sold_at')
                ->selectRaw("IF(UPPER(origin) = 'LIMA', 'lima', 'chiclayo') s, LEAST(GREATEST(DATEDIFF(travel_date, DATE(sold_at)), 0), 15) l, COUNT(*) n")
                ->groupBy('s', 'l')->get();
            $out = [];
            foreach (['lima', 'chiclayo'] as $side) {
                $by = $rows->where('s', $side)->pluck('n', 'l')->map(fn ($v) => (int) $v)->all();
                $total = array_sum($by) ?: 1;
                for ($d = 0; $d <= 15; $d++) {
                    $ahead = 0;
                    foreach ($by as $l => $n) {
                        $ahead += $l >= $d ? $n : 0;
                    }
                    $out[$side][$d] = round($ahead / $total, 4);
                }
            }

            return $out;
        });
    }

    /** The usual final passengers of a departure by side + weekday + hour (and fallbacks), last 8 weeks. */
    public static function usual(int $cid): array
    {
        return Cache::remember("transport_programming_usual_$cid", 6 * 3600, function () use ($cid) {
            $deps = DB::table('transport_boardings')->where('company_id', $cid)
                ->whereBetween('travel_date', [now()->subDays(56)->toDateString(), now()->subDay()->toDateString()])
                ->selectRaw("travel_date, programacion, IF(UPPER(MAX(origin)) = 'LIMA', 'lima', 'chiclayo') s, HOUR(MIN(departure_time)) h, COUNT(*) n")
                ->groupBy('travel_date', 'programacion')->get();
            $acc = [];
            foreach ($deps as $d) {
                $wd = Carbon::parse($d->travel_date)->isoWeekday();
                foreach (["{$d->s}|$wd|{$d->h}", "{$d->s}|*|{$d->h}", "{$d->s}|$wd|*", "{$d->s}|*|*"] as $k) {
                    $acc[$k][0] = ($acc[$k][0] ?? 0) + $d->n;
                    $acc[$k][1] = ($acc[$k][1] ?? 0) + 1;
                }
            }

            return array_map(fn ($a) => round($a[0] / $a[1], 1), $acc);
        });
    }

    private static function usualFor(array $usual, string $side, int $wd, int $h): float
    {
        return $usual["$side|$wd|$h"] ?? $usual["$side|*|$h"] ?? $usual["$side|$wd|*"] ?? $usual["$side|*|*"] ?? 0.0;
    }

    /** The plan's departures of a date (season covering it, else the base timetable), with the date's changes applied. */
    public static function planFor(int $cid, string $day, array $vehicles): array
    {
        $season = DB::table('transport_schedule_plans')->where('company_id', $cid)->whereNull('deleted_at')->where('kind', 'season')
            ->where('date_from', '<=', $day)->where('date_to', '>=', $day)->orderByDesc('id')->first();
        $base = $season ? null : DB::table('transport_schedule_plans')->where('company_id', $cid)->whereNull('deleted_at')->where('kind', 'base')->first();
        $plan = $season ?: $base;
        $slots = collect();
        if ($plan) {
            $slots = DB::table('transport_schedule_slots')->where('company_id', $cid)->where('plan_id', $plan->id)
                ->when($season, fn ($q) => $q->where('day', $day), fn ($q) => $q->where('day_type', Carbon::parse($day)->isSunday() ? 'sunday' : 'weekday'))
                ->orderBy('time')->get();
        }
        $changes = DB::table('transport_schedule_changes')->where('company_id', $cid)->where('day', $day)->orderBy('id')->get();
        $out = [];
        foreach ($slots as $s) {
            $out['s'.$s->id] = ['slot_id' => $s->id, 'change_id' => null, 'side' => $s->side, 'terminal' => $s->terminal, 'time' => substr((string) $s->time, 0, 5),
                'tag' => $s->tag, 'vehicle_id' => $s->vehicle_id, 'boardings' => json_decode((string) $s->boardings, true) ?: [], 'note' => $s->note,
                'changed' => false, 'removed' => false];
        }
        foreach ($changes as $c) {
            if ($c->action === 'add') {
                $out['c'.$c->id] = ['slot_id' => null, 'change_id' => $c->id, 'side' => $c->side, 'terminal' => $c->terminal, 'time' => substr((string) $c->time, 0, 5),
                    'tag' => $c->tag, 'vehicle_id' => $c->vehicle_id, 'boardings' => [], 'note' => $c->note, 'changed' => false, 'removed' => false, 'added' => true];
            } elseif ($c->slot_id && isset($out['s'.$c->slot_id])) {
                $o = &$out['s'.$c->slot_id];
                $o['change_id'] = $c->id;
                $o['note'] = $c->note ?: $o['note'];
                if ($c->action === 'remove') {
                    $o['removed'] = true;
                } else {
                    $o['changed'] = true;
                    $c->vehicle_id && $o['vehicle_id'] = $c->vehicle_id;
                    $c->time && $o['time'] = substr((string) $c->time, 0, 5);
                    $c->tag && $o['tag'] = $c->tag;
                    $c->terminal && $o['terminal'] = $c->terminal;
                }
                unset($o);
            }
        }

        return ['plan' => $plan ? ['id' => $plan->id, 'name' => $plan->name, 'kind' => $plan->kind] : null, 'departures' => array_values($out)];
    }

    /** Jelaf's departures of the week's dates (one per programación). */
    private static function jelaf(int $cid, string $from, string $to): array
    {
        $rows = DB::table('transport_boardings')->where('company_id', $cid)->whereBetween('travel_date', [$from, $to])
            ->groupBy('travel_date', 'programacion')
            ->selectRaw('travel_date, programacion, MIN(departure_time) t, MAX(origin) origin, MAX(destination) destination, MAX(plate) plate, MAX(vehicle_id) vehicle_id,
                COUNT(*) sold, SUM(boarded = 1) boarded, SUM(amount) amount, MAX(trip_id) trip_id, GROUP_CONCAT(DISTINCT boarding_point ORDER BY boarding_point SEPARATOR ", ") points')
            ->get();
        // Passengers per boarding terminal of each departure (Jelaf's EMBARQUE), on the plan's terminal names.
        $byPoint = [];
        foreach (DB::table('transport_boardings')->where('company_id', $cid)->whereBetween('travel_date', [$from, $to])
            ->groupBy('travel_date', 'programacion', 'boarding_point')->selectRaw('travel_date, programacion, boarding_point, COUNT(*) n')->get() as $b) {
            $t = self::terminal($b->boarding_point);
            if ($t) {
                $byPoint[$b->travel_date][$b->programacion][$t] = ($byPoint[$b->travel_date][$b->programacion][$t] ?? 0) + (int) $b->n;
            }
        }
        // Tickets per sales channel of each departure (the user, 2026-11-26: "cuántos son por web, agencia..."): Jelaf's
        // USUARIO is the online channel (Web, RedBus, Kupos Peru, the kiosk) or the agency cashier who sold it.
        $channels = $sellers = [];
        foreach (DB::table('transport_boardings')->where('company_id', $cid)->whereBetween('travel_date', [$from, $to])
            ->groupBy('travel_date', 'programacion', 'seller')->selectRaw('travel_date, programacion, seller, COUNT(*) n, SUM(amount) a')->get() as $b) {
            $ch = self::channel($b->seller);
            $c = &$channels[$b->travel_date][$b->programacion][$ch];
            $c = ['n' => ($c['n'] ?? 0) + (int) $b->n, 'amount' => round(($c['amount'] ?? 0) + (float) $b->a, 2)];
            unset($c);
            if ($ch === 'Agencia') {
                $sellers[$b->travel_date][$b->programacion][trim((string) $b->seller) ?: '—'] = (int) $b->n;
            }
        }
        $out = [];
        foreach ($rows as $r) {
            $sl = $sellers[$r->travel_date][$r->programacion] ?? [];
            arsort($sl);
            $out[$r->travel_date][] = ['channels' => $channels[$r->travel_date][$r->programacion] ?? [], 'sellers' => array_slice($sl, 0, 8, true),
                'trip_id' => $r->trip_id ? (int) $r->trip_id : null, 'by_point' => $byPoint[$r->travel_date][$r->programacion] ?? [], 'programacion' => $r->programacion, 'time' => substr((string) $r->t, 0, 5), 'side' => self::side($r->origin),
                'origin' => $r->origin, 'destination' => $r->destination, 'plate' => $r->plate, 'vehicle_id' => $r->vehicle_id ? (int) $r->vehicle_id : null,
                'sold' => (int) $r->sold, 'boarded' => (int) $r->boarded, 'amount' => round((float) $r->amount, 2), 'points' => $r->points];
        }

        return $out;
    }

    /** The terminal columns of each side, as Operaciones' Excel has them. */
    public const TERMINAL_COLS = ['lima' => ['CAVASSA', 'PZ NORTE', 'OLIVOS'], 'chiclayo' => ['CIX', 'LAMBAYEQUE']];

    /** Jelaf's boarding point -> the plan's terminal name ("TER. PZA LOS OLIVOS" -> OLIVOS); stops on the way -> their city. */
    public static function terminal(?string $point): ?string
    {
        $p = strtoupper(trim((string) $point));
        if ($p === '') {
            return null;
        }

        return match (true) {
            str_contains($p, 'CAVAS') => 'CAVASSA',
            str_contains($p, 'NORTE') => 'PZ NORTE',
            str_contains($p, 'OLIVOS') => 'OLIVOS',
            str_contains($p, 'CIX') || str_contains($p, 'CHICLAYO') => 'CIX',
            str_contains($p, 'LAMBAYEQ') => 'LAMBAYEQUE',
            default => $p,
        };
    }

    /** Jelaf's seller -> its sales channel: the online ones by name, anything else is an agency's cashier. */
    public static function channel(?string $seller): string
    {
        $s = strtoupper(str_replace(' ', '', (string) $seller));

        return match (true) {
            $s === 'WEB' => 'Web',
            str_contains($s, 'REDBUS') => 'RedBus',
            str_contains($s, 'PERUBUS') => 'PeruBus',
            str_contains($s, 'KUPOS') => 'Kupos',
            str_contains($s, 'KIOSCO') => 'Kiosco',
            str_contains($s, 'CARRITO') => 'Carritoc',
            default => 'Agencia',
        };
    }

    /** The day's prices of the plan: route key (CIX / TRUX) => seat class => price. */
    private static function prices(int $cid, ?array $plan, string $day): array
    {
        if (! $plan) {
            return [];
        }
        $q = DB::table('transport_schedule_prices')->where('company_id', $cid)->where('plan_id', $plan['id']);
        $plan['kind'] === 'season' ? $q->where('day', $day) : $q->where('day_type', Carbon::parse($day)->isSunday() ? 'sunday' : 'weekday');
        $out = [];
        foreach ($q->get() as $r) {
            $out[$r->route_key][$r->seat_class] = $r->price !== null ? (float) $r->price : $r->price_text;
        }

        return $out;
    }

    private static function minutes(?string $hm): ?int
    {
        return $hm && preg_match('/^(\d{1,2}):(\d{2})/', $hm, $m) ? (int) $m[1] * 60 + (int) $m[2] : null;
    }

    public static function week(int $cid, string $start): array
    {
        $monday = Carbon::parse($start)->startOfWeek(Carbon::MONDAY);
        $from = $monday->toDateString();
        $to = $monday->copy()->addDays(6)->toDateString();
        $today = now()->toDateString();
        $vehicles = TransportSchedule::vehicles($cid);
        $jelaf = self::jelaf($cid, $from, $to);
        // Income and costs of the departures already run (TransportProfit, per Murano trip): gained or lost money.
        $money = [];
        if ($from <= $today) {
            foreach (TransportProfit::compute($cid, $from, min($to, $today), null)['routes'] ?? [] as $rt) {
                foreach ($rt['trips'] as $tr) {
                    $money[$tr['id']] = ['income' => $tr['income'], 'costs' => $tr['costs'], 'profit' => $tr['profit'], 'result' => $tr['result'],
                        'break_even_seats' => $tr['break_even_seats'], 'estimated' => $tr['estimated'], 'km' => $tr['km'], 'fuel_src' => $tr['fuel_src'] ?? null];
                }
            }
        }
        $curve = self::curve($cid);
        $usual = self::usual($cid);
        $days = [];
        $all = [];   // for the bus checks: [vehicle_id => [[ts, side, day index, dep index]]]
        for ($i = 0; $i < 7; $i++) {
            $date = $monday->copy()->addDays($i);
            $day = $date->toDateString();
            $left = $day < $today ? null : (int) Carbon::parse($today)->diffInDays($date);
            $plan = self::planFor($cid, $day, $vehicles);
            $planDeps = $plan['departures'];
            $jDeps = $jelaf[$day] ?? [];
            // Match: same side, within 45 minutes, the same bus first.
            $pairs = [];
            foreach ($planDeps as $pi => $p) {
                foreach ($jDeps as $ji => $j) {
                    if ($p['side'] !== $j['side']) {
                        continue;
                    }
                    $diff = abs(self::minutes($p['time']) - self::minutes($j['time']));
                    if ($diff <= 45) {
                        $pairs[] = [$diff - ($p['vehicle_id'] && $p['vehicle_id'] === $j['vehicle_id'] ? 60 : 0), $pi, $ji];
                    }
                }
            }
            usort($pairs, fn ($a, $b) => $a[0] <=> $b[0]);
            $pUsed = $jUsed = [];
            $merged = [];
            foreach ($pairs as [, $pi, $ji]) {
                if (isset($pUsed[$pi]) || isset($jUsed[$ji])) {
                    continue;
                }
                $pUsed[$pi] = $jUsed[$ji] = true;
                $merged[] = [$planDeps[$pi], $jDeps[$ji]];
            }
            foreach ($planDeps as $pi => $p) {
                isset($pUsed[$pi]) || $merged[] = [$p, null];
            }
            foreach ($jDeps as $ji => $j) {
                isset($jUsed[$ji]) || $merged[] = [null, $j];
            }
            // A future day's Jelaf departures carry a stand-in bus until one is assigned (the same plate on several departures
            // of the day): it gives the seats of that kind of bus, not the bus.
            $standIn = [];
            if ($day > $today) {
                foreach (array_count_values(array_filter(array_column($jDeps, 'vehicle_id'))) as $jv => $n) {
                    $n > 1 && $standIn[$jv] = true;
                }
            }
            $deps = [];
            foreach ($merged as [$p, $j]) {
                if ($p && $p['removed'] && ! $j) {
                    continue;   // removed for the day and nothing sold on it
                }
                $jVid = $j && $j['vehicle_id'] && ! isset($standIn[$j['vehicle_id']]) ? $j['vehicle_id'] : null;
                $vid = ($p['changed'] ?? false) || ! $jVid ? ($p['vehicle_id'] ?? $jVid) : $jVid;
                $busFrom = ! $vid ? null : ($vid === $jVid && ! ($p['changed'] ?? false) ? 'jelaf'
                    : (($p['changed'] ?? false) || ($p['added'] ?? false) ? 'change' : (($plan['plan']['kind'] ?? '') === 'season' ? 'season' : 'base')));
                $v = $vid ? ($vehicles[$vid] ?? null) : null;
                $side = $p['side'] ?? $j['side'];
                $time = $p['time'] ?? $j['time'];
                $sold = $j['sold'] ?? 0;
                $seats = $v['seats'] ?? (($j['vehicle_id'] ?? null) ? ($vehicles[$j['vehicle_id']]['seats'] ?? null) : null);
                $forecast = $sold;
                $fcR = $fcUsual = null;
                if ($left !== null) {
                    $fcR = $curve[$side][min($left, 15)] ?? 0.5;
                    $fcUsual = self::usualFor($usual, $side, $date->isoWeekday(), intdiv((int) self::minutes($time), 60));
                    $forecast = (int) round($sold + (1 - $fcR) * $fcUsual);
                }
                // A day already gone (user, 2026-12-03: "se esperaba X y llegó Y"): what was expected = the usual passengers of
                // that weekday and hour (the same base as the projection), never more than the bus holds.
                $expectedWas = $left === null ? (int) round(self::usualFor($usual, $side, $date->isoWeekday(), intdiv((int) self::minutes($time), 60))) : null;
                if ($expectedWas !== null && $seats) {
                    $expectedWas = min($expectedWas, (int) $seats);
                }
                $pct = $seats ? $forecast / $seats : null;
                $suggest = null;
                if ($left !== null && $pct !== null && ! ($p['removed'] ?? false)) {
                    $suggest = $pct >= self::HIGH ? 'reinforce' : ($pct < self::LOW ? 'low' : null);
                }
                // Where it boards, like the Excel: the time under each terminal (plan's terminal + its boardings), with Jelaf's
                // passengers per terminal; a departure only in Jelaf shows its terminals with the departure time on the first.
                $stops = [];
                if ($p) {
                    $stops[$p['terminal']] = ['time' => $time, 'pax' => 0];
                    foreach ($p['boardings'] ?? [] as $b) {
                        isset($stops[$b['terminal']]) || $stops[$b['terminal']] = ['time' => substr((string) $b['time'], 0, 5), 'pax' => 0];
                    }
                }
                foreach (($j['by_point'] ?? []) as $t => $n) {
                    $stops[$t] = ['time' => $stops[$t]['time'] ?? (! $p && ! $stops ? $time : null), 'pax' => $n];
                }
                $deps[] = [
                    'stops' => $stops, 'fc_r' => $fcR, 'fc_usual' => $fcUsual,
                    'money' => ($j['trip_id'] ?? null) ? ($money[$j['trip_id']] ?? null) : null,
                    // Already left: a day before today, or today with its time over an hour ago.
                    'gone' => $day < $today || ($day === $today && strtotime("$day $time") <= time() - 3600),
                    'key' => $day.'|'.($p['slot_id'] ?? '').'|'.($p['change_id'] ?? '').'|'.($j['programacion'] ?? ''),
                    'side' => $side, 'time' => $time, 'terminal' => $p['terminal'] ?? null, 'tag' => $p['tag'] ?? null,
                    'vehicle_id' => $vid, 'bus_from' => $busFrom, 'bus' => $v['name'] ?? ($jVid ? ($j['plate'] ?? null) : null), 'plate' => $v['plate'] ?? ($jVid ? ($j['plate'] ?? null) : null), 'seats' => $seats,
                    'sold' => $sold, 'boarded' => $j['boarded'] ?? 0, 'amount' => $j['amount'] ?? 0, 'forecast' => $forecast, 'expected_was' => $expectedWas, 'pct' => $pct !== null ? round($pct, 3) : null,
                    'suggest' => $suggest, 'source' => $p && $j ? 'both' : ($p ? 'plan' : 'jelaf'), 'programacion' => $j['programacion'] ?? null,
                    'channels' => $j['channels'] ?? [], 'sellers' => $j['sellers'] ?? [], 'by_point' => $j['by_point'] ?? [],
                    'route' => $j ? trim(($j['origin'] ?? '').' → '.($j['destination'] ?? '')) : null, 'points' => $j['points'] ?? null,
                    'plan_bus' => $p && $p['vehicle_id'] ? ($vehicles[$p['vehicle_id']]['name'] ?? null) : null,
                    'slot_id' => $p['slot_id'] ?? null, 'change_id' => $p['change_id'] ?? null, 'added' => (bool) ($p['added'] ?? false),
                    'changed' => (bool) ($p['changed'] ?? false), 'removed' => (bool) ($p['removed'] ?? false), 'note' => $p['note'] ?? null,
                    'boardings' => $p['boardings'] ?? [], 'alerts' => [],
                ];
            }
            usort($deps, fn ($a, $b) => [$a['side'] === 'lima' ? 0 : 1, self::minutes($a['time'])] <=> [$b['side'] === 'lima' ? 0 : 1, self::minutes($b['time'])]);
            foreach ($deps as $k => $d) {
                // Only a sure bus is checked: Jelaf's real one, a season's, a date change's -- the base timetable's bus is
                // its usual rotation, not where that bus is on a given date.
                if ($d['vehicle_id'] && ! $d['removed'] && $d['bus_from'] !== 'base') {
                    $all[$d['vehicle_id']][] = [strtotime($day.' '.$d['time']), $d['side'], $i, $k];
                }
            }
            // The day's prices: the plan's (Operaciones' Excel) and what Jelaf's tickets were sold at, per side.
            $paid = [];
            foreach (['lima', 'chiclayo'] as $sd) {
                $sel = array_filter($jDeps, fn ($j) => $j['side'] === $sd && $j['sold'] > 0);
                $n = array_sum(array_column($sel, 'sold'));
                $paid[$sd] = $n ? round(array_sum(array_column($sel, 'amount')) / $n, 2) : null;
            }
            $days[$i] = ['date' => $day, 'label' => self::DAY_NAMES[$date->isoWeekday()].' '.$date->format('d'), 'past' => $day < $today, 'today' => $day === $today,
                'days_left' => $left, 'plan' => $plan['plan'], 'departures' => $deps, 'prices' => self::prices($cid, $plan['plan'], $day), 'paid' => $paid];
        }
        // Bus checks across the week.
        foreach ($all as $vid => $list) {
            usort($list, fn ($a, $b) => $a[0] <=> $b[0]);
            for ($n = 1; $n < count($list); $n++) {
                [$t0, $s0, $d0, $k0] = $list[$n - 1];
                [$t1, $s1, $d1, $k1] = $list[$n];
                $h = ($t1 - $t0) / 3600;
                $msg = $s0 === $s1 && $h < 20 ? 'Sale dos veces del mismo lado en '.round($h).' h'
                    : ($s0 !== $s1 && $h < 10 ? 'Sale del otro extremo '.round($h).' h después: no alcanza a llegar' : null);
                if ($msg) {
                    $days[$d0]['departures'][$k0]['alerts'][] = $msg;
                    $days[$d1]['departures'][$k1]['alerts'][] = $msg;
                }
            }
        }
        $be = self::breakEven($cid);
        $sum = ['reinforce' => 0, 'low' => 0, 'conflicts' => 0, 'plan_only' => 0, 'jelaf_only' => 0, 'loss' => 0];
        foreach ($days as &$d) {
            $deps = collect($d['departures'])->where('removed', false);
            foreach (['lima', 'chiclayo'] as $side) {
                $s = $deps->where('side', $side);
                $d['sides'][$side] = ['departures' => $s->count(), 'sold' => $s->sum('sold'), 'forecast' => $s->sum('forecast'), 'seats' => $s->sum('seats'),
                    'buses' => $s->pluck('vehicle_id')->filter()->unique()->count()];
            }
            $d['sold'] = $deps->sum('sold');
            $d['forecast'] = $deps->sum('forecast');
            $d['seats'] = $deps->sum('seats');
            $sum['reinforce'] += $deps->where('suggest', 'reinforce')->count();
            $sum['low'] += $deps->where('suggest', 'low')->count();
            // Under 80 % of the seats (the user's line, 2026-11-26): sold for a past day, the forecast for one to come.
            // Departures that already left (the day before, or today over an hour ago) under the break-even = a loss.
            $sum['loss'] = ($sum['loss'] ?? 0) + $deps->filter(fn ($x) => $x['gone'] && $x['source'] !== 'plan' && ($x['money'] ? $x['money']['profit'] < 0 : ($x['seats'] && $x['sold'] / $x['seats'] < $be['rate'])))->count();
            $sum['conflicts'] += $deps->filter(fn ($x) => $x['alerts'])->count();
            if (! $d['past']) {
                $sum['plan_only'] += $deps->where('source', 'plan')->count();
                $sum['jelaf_only'] += $deps->where('source', 'jelaf')->count();
            }
        }
        unset($d);
        $last = DB::table('transport_jelaf_runs')->where('company_id', $cid)->where('report', 'ahead')->where('status', 'ok')->orderByDesc('id')->value('finished_at');

        return ['buses' => self::buses($cid, $vehicles, $days, $today), 'terminal_cols' => self::TERMINAL_COLS,
            'from' => $from, 'to' => $to, 'today' => $today, 'days' => array_values($days), 'summary' => $sum,
            'thresholds' => ['high' => self::HIGH, 'low' => self::LOW], 'break_even' => $be, 'ahead_at' => $last,
            'vehicles' => array_values($vehicles), 'tags' => ['EJEC', 'EJEC VIP', 'PREM', 'MASTER', 'TRUX', 'R', 'OPC'],
            'terminals' => ['lima' => TransportSchedule::TERMINALS_LIMA, 'chiclayo' => TransportSchedule::TERMINALS_CIX]];
    }

    /**
     * The buses, to help pick one (user, 2026-11-26): the last 30 days from Jelaf (departures, passengers, occupancy, last
     * trip and where it ended = where the bus is), its departures this week, and what keeps it off the road (not active,
     * an open workshop job, papers due within 15 days).
     */
    private static function buses(int $cid, array $vehicles, array $days, string $today): array
    {
        $rows = DB::table('transport_boardings')->where('company_id', $cid)->whereNotNull('vehicle_id')
            ->whereBetween('travel_date', [now()->subDays(30)->toDateString(), now()->subDay()->toDateString()])
            ->groupBy('vehicle_id', 'travel_date', 'programacion')
            ->selectRaw('vehicle_id, travel_date, programacion, MIN(departure_time) t, MAX(destination) dest, MAX(origin) orig, COUNT(*) pax, SUM(amount) amount')->get();
        $stats = [];
        foreach ($rows as $r) {
            $s = &$stats[$r->vehicle_id];
            $s['trips'] = ($s['trips'] ?? 0) + 1;
            $s['pax'] = ($s['pax'] ?? 0) + (int) $r->pax;
            $s['amount'] = ($s['amount'] ?? 0) + (float) $r->amount;
            $at = $r->travel_date.' '.$r->t;
            if (! isset($s['last']) || $at > $s['last']) {
                $s['last'] = $at;
                $s['where'] = $r->dest;
                $s['last_route'] = $r->orig.' → '.$r->dest;
            }
            unset($s);
        }
        $week = [];
        foreach ($days as $d) {
            foreach ($d['departures'] as $x) {
                if ($x['vehicle_id'] && ! $x['removed']) {
                    $k = $x['bus_from'] === 'base' ? 'usual' : 'sure';
                    $week[$x['vehicle_id']][$k] = ($week[$x['vehicle_id']][$k] ?? 0) + 1;
                }
            }
        }
        $ids = array_keys($vehicles);
        $open = DB::table('vehicle_maintenances')->whereIn('vehicle_id', $ids ?: [0])->whereNull('deleted_at')
            ->whereNotIn('status', ['done', 'completed', 'cancelled', 'canceled'])->where('service_date', '<=', now()->addDays(14)->toDateString())
            ->get(['vehicle_id', 'title', 'service_date'])->groupBy('vehicle_id');
        $papers = DB::table('vehicles')->whereIn('id', $ids ?: [0])->get(['id', 'status', 'insurance_expiry', 'inspection_expiry', 'registration_expiry'])->keyBy('id');
        $soon = now()->addDays(15)->toDateString();
        $out = [];
        foreach ($vehicles as $id => $v) {
            $s = $stats[$id] ?? [];
            $alerts = [];
            $p = $papers[$id] ?? null;
            if ($p && $p->status && $p->status !== 'active') {
                $alerts[] = ['bad', 'Fuera de servicio ('.$p->status.')'];
            }
            foreach ($open[$id] ?? [] as $m) {
                $alerts[] = ['bad', 'Taller: '.$m->title.' ('.Carbon::parse($m->service_date)->format('d-m').')'];
            }
            foreach (['insurance_expiry' => 'Seguro', 'inspection_expiry' => 'Revisión técnica', 'registration_expiry' => 'Tarjeta'] as $f => $name) {
                if ($p && $p->$f && $p->$f <= $soon) {
                    $alerts[] = [$p->$f < $today ? 'bad' : 'warn', $name.($p->$f < $today ? ' vencido ' : ' vence ').Carbon::parse($p->$f)->format('d-m')];
                }
            }
            $trips = $s['trips'] ?? 0;
            $out[] = ['id' => $id, 'name' => $v['name'], 'plate' => $v['plate'], 'seats' => $v['seats'], 'trips' => $trips, 'pax' => $s['pax'] ?? 0,
                'occupancy' => $trips && $v['seats'] ? round(($s['pax'] ?? 0) / ($trips * $v['seats']), 3) : null, 'amount' => round($s['amount'] ?? 0, 2),
                'last' => $s['last'] ?? null, 'where' => $s['where'] ?? null, 'last_route' => $s['last_route'] ?? null,
                'idle_days' => isset($s['last']) ? (int) Carbon::parse(substr($s['last'], 0, 10))->diffInDays(Carbon::parse($today)) : null,
                'week_sure' => $week[$id]['sure'] ?? 0, 'week_usual' => $week[$id]['usual'] ?? 0, 'alerts' => $alerts,
                'ok' => ! collect($alerts)->contains(fn ($a) => $a[0] === 'bad')];
        }

        return $out;
    }

    /**
     * Mando operativo on Jelaf's data (the user, 2026-11-26): today and the next days, both directions, each departure with
     * what is sold by channel, the passengers expected, the projected income (expected x its ticket price), its estimated
     * expenses (the average of its route over the last 30 days, TransportProfit) and the possible profit or loss.
     * 2026-11-27 (the user, for Julio): every figure also per direction (Lima → Chiclayo / Chiclayo → Lima, `sides`), and a
     * date in an earlier week shows that week as it went: its departures with their REAL income and expenses (TransportProfit's
     * trip, else Jelaf's amount and the route's average expenses), the week boxes = that week and the two before it.
     */
    public static function outlook(int $cid, int $days = 3, int $summaryDays = 14, ?string $start = null, ?string $from = null): array
    {
        $today = now()->toDateString();
        $thisMon = now()->startOfWeek(Carbon::MONDAY);
        $pickMon = $start ? Carbon::parse($start)->startOfWeek(Carbon::MONDAY) : null;
        $past = $pickMon && $pickMon->lt($thisMon);
        if ($past) {
            $tableFrom = $pickMon->toDateString();
            $tableLast = $pickMon->copy()->addDays(6)->toDateString();
            $weekStarts = [$pickMon->copy()->subDays(14)->toDateString(), $pickMon->copy()->subDays(7)->toDateString(), $tableFrom];
            $first = $weekStarts[0];
            $last = $tableLast;
        } else {
            // Cobertura's period (2026-12-01): from a day not before today (next week, the next 15 days, the rest of the month).
            // This week's earlier days too (2026-12-02, the user: "Esta semana" = Monday to Sunday, today picked, earlier days shown as they went).
            $tableFrom = $from && $from >= $thisMon->toDateString() ? $from : $today;
            $tableLast = Carbon::parse($tableFrom)->addDays($days - 1)->toDateString();
            $weekStarts = [$thisMon->toDateString(), $thisMon->copy()->addDays(7)->toDateString(), $thisMon->copy()->addDays(14)->toDateString()];
            $first = $weekStarts[0];
            $last = max($thisMon->copy()->addDays(20)->toDateString(), $tableLast);
        }
        $weekDays = [];
        // The table may reach past the three weeks (the rest of the month): those weeks are read too, for the rows only.
        $readWeeks = $weekStarts;
        for ($m = Carbon::parse(end($weekStarts))->addDays(7); $m->toDateString() <= $last; $m->addDays(7)) {
            $readWeeks[] = $m->toDateString();
        }
        foreach ($readWeeks as $d) {
            foreach (self::week($cid, $d)['days'] as $day) {
                $weekDays[$day['date']] = $day;
            }
        }
        [$routeCost, $sideCost] = self::routeCosts($cid);
        $sidePrice = Cache::remember("transport_programming_price_$cid", 6 * 3600, function () use ($cid) {
            $out = [];
            foreach (DB::table('transport_boardings')->where('company_id', $cid)->where('amount', '>', 0)
                ->whereBetween('travel_date', [now()->subDays(30)->toDateString(), now()->subDay()->toDateString()])
                ->selectRaw("IF(UPPER(origin) = 'LIMA', 'lima', 'chiclayo') s, AVG(amount) p")->groupBy('s')->get() as $r) {
                $out[$r->s] = round((float) $r->p, 2);
            }

            return $out;
        });
        $rows = [];
        foreach ($weekDays as $date => $day) {
            if ($date < $first || $date > $last) {
                continue;
            }
            foreach ($day['departures'] as $x) {
                if ($x['removed'] || (! $x['gone'] && $date < $today)) {
                    continue;
                }
                $route = $x['route'] ?: ($x['side'] === 'lima' ? 'LIMA → CHICLAYO' : 'CHICLAYO → LIMA');
                $avgCosts = $routeCost[mb_strtoupper($route)] ?? $sideCost[$x['side']] ?? null;
                if ($x['gone']) {
                    // As it went: the trip's own income and expenses when Murano has the trip, else Jelaf's amount and the
                    // route's average expenses. A departure that left with nothing sold and no trip is not counted.
                    if (! $x['money'] && ! $x['sold']) {
                        continue;
                    }
                    $m = $x['money'];
                    $income = round($m ? (float) ($m['income']['total'] ?? 0) : (float) $x['amount'], 2);
                    $costs = $m && ! empty($m['costs']['total']) ? $m['costs'] : $avgCosts;
                    $cost = isset($costs['total']) ? round((float) $costs['total'], 2) : null;
                    // The standard income parts (2026-11-27): tickets, parcels, excess.
                    $parts = $m ? ['tickets' => (float) ($m['income']['tickets'] ?? 0), 'parcels' => (float) ($m['income']['parcels'] ?? 0), 'excess' => (float) ($m['income']['excess'] ?? 0)]
                        : ['tickets' => (float) $x['amount'], 'parcels' => 0.0, 'excess' => 0.0];
                    $rows[] = ['date' => $date, 'day' => $day['label'], 'time' => $x['time'], 'side' => $x['side'], 'route' => $route, 'bus' => $x['bus'], 'tag' => $x['tag'], 'income_parts' => $parts,
                        'bus_from' => $x['bus_from'], 'seats' => $x['seats'], 'sold' => $x['sold'], 'channels' => $x['channels'], 'forecast' => $x['sold'],
                        'expected_was' => $x['expected_was'] ?? null,
                        'over' => 0, 'costs' => $costs, 'price' => $x['sold'] ? round($income / $x['sold'], 2) : null, 'income' => $income, 'cost' => $cost,
                        'result' => $cost !== null ? round($income - $cost, 2) : null, 'break_even' => null, 'missing' => null, 'source' => $x['source'],
                        'gone' => true, 'real_costs' => (bool) ($m && ! empty($m['costs']['total'])),
                        // validated (Repsol) | typed | estimated: the colour of its fuel (2026-11-30).
                        'fuel_src' => $m && ! empty($m['costs']['total']) ? ($m['fuel_src'] ?? null) : 'estimated'];
                    continue;
                }
                $price = $x['sold'] > 0 && $x['amount'] > 0 ? $x['amount'] / $x['sold'] : ($sidePrice[$x['side']] ?? null);
                $cost = $avgCosts['total'] ?? null;
                // Never more than the bus holds; the demand over it is kept apart (the reason to reinforce).
                $expected = $x['seats'] ? min($x['forecast'], (int) $x['seats']) : $x['forecast'];
                $income = $price !== null ? round($expected * $price, 2) : null;
                $breakEven = $cost && $price ? (int) ceil($cost / $price) : null;
                // Projected: only tickets (parcels and excess are not projected).
                $rows[] = ['date' => $date, 'day' => $day['label'], 'time' => $x['time'], 'side' => $x['side'], 'route' => $route, 'bus' => $x['bus'], 'tag' => $x['tag'],
                    'income_parts' => ['tickets' => $income ?? 0.0, 'parcels' => 0.0, 'excess' => 0.0],
                    'bus_from' => $x['bus_from'], 'seats' => $x['seats'], 'sold' => $x['sold'], 'channels' => $x['channels'], 'forecast' => $expected,
                    'over' => max(0, $x['forecast'] - $expected), 'costs' => $avgCosts,
                    'price' => $price !== null ? round($price, 2) : null, 'income' => $income, 'cost' => $cost, 'result' => $income !== null && $cost !== null ? round($income - $cost, 2) : null,
                    'break_even' => $breakEven, 'missing' => $breakEven !== null ? max(0, $breakEven - $x['sold']) : null, 'source' => $x['source'], 'gone' => false,
                    'fuel_src' => 'estimated'];
            }
        }
        usort($rows, fn ($a, $b) => [$a['date'], $a['time'], $a['side']] <=> [$b['date'], $b['time'], $b['side']]);
        // Per week (the three boxes), from every row of those weeks -- run departures with their real figures -- and per direction.
        $weeks = [];
        foreach ($weekStarts as $mon) {
            $weeks[$mon] = ['from' => $mon, 'to' => Carbon::parse($mon)->addDays(6)->toDateString(), 'departures' => 0, 'sold' => 0, 'forecast' => 0, 'seats' => 0,
                'loss' => 0, 'result' => 0, 'days_loaded' => [], 'gone' => 0, 'sides' => []];
        }
        foreach ($rows as $r) {
            $mon = Carbon::parse($r['date'])->startOfWeek(Carbon::MONDAY)->toDateString();
            if (! isset($weeks[$mon])) {
                continue;
            }
            $w = &$weeks[$mon];
            $w['departures']++;
            $w['sold'] += $r['sold'];
            $w['forecast'] += $r['forecast'];
            $w['seats'] += (int) $r['seats'];
            $w['gone'] += $r['gone'] ? 1 : 0;
            $lost = $r['result'] !== null && $r['result'] < 0;
            $w['loss'] += $lost ? 1 : 0;
            $w['result'] = round($w['result'] + (float) $r['result'], 2);
            $w['days_loaded'][$r['date']] = true;
            $sd = &$w['sides'][$r['side']];
            $sd['departures'] = ($sd['departures'] ?? 0) + 1;
            $sd['loss'] = ($sd['loss'] ?? 0) + ($lost ? 1 : 0);
            $sd['result'] = round(($sd['result'] ?? 0) + (float) $r['result'], 2);
            // Which departures lose (2026-12-01: a click on "En pérdida" shows where the loss is).
            if ($lost) {
                $sd['losses'][] = ['date' => $r['date'], 'day' => $r['day'], 'time' => $r['time'], 'bus' => $r['bus'], 'tag' => $r['tag'],
                    'seats' => $r['seats'], 'sold' => $r['sold'], 'forecast' => $r['forecast'], 'missing' => $r['missing'], 'gone' => $r['gone'],
                    'income' => $r['income'], 'cost' => $r['cost'], 'result' => $r['result']];
            }
            unset($w, $sd);
        }
        foreach ($weeks as &$w) {
            $w['days_loaded'] = count($w['days_loaded']);
        }
        unset($w);
        // The three weeks day by day (Cobertura's projection chart, 2026-12-01): sold so far, expected when they leave, seats,
        // projected result -- per direction too.
        $daily = [];
        foreach ($rows as $r) {
            $d = &$daily[$r['date']];
            $d ??= ['date' => $r['date'], 'sold' => 0, 'forecast' => 0, 'seats' => 0, 'result' => 0, 'gone' => true, 'sides' => []];
            $d['sold'] += $r['sold'];
            $d['forecast'] += $r['forecast'];
            $d['seats'] += (int) $r['seats'];
            $d['result'] = round($d['result'] + (float) $r['result'], 2);
            $d['gone'] = $d['gone'] && $r['gone'];
            $sd = &$d['sides'][$r['side']];
            $sd = ['sold' => ($sd['sold'] ?? 0) + $r['sold'], 'forecast' => ($sd['forecast'] ?? 0) + $r['forecast'],
                'seats' => ($sd['seats'] ?? 0) + (int) $r['seats'], 'result' => round(($sd['result'] ?? 0) + (float) $r['result'], 2)];
            unset($d, $sd);
        }
        ksort($daily);
        $rows = array_values(array_filter($rows, fn ($r) => $r['date'] >= $tableFrom && $r['date'] <= $tableLast && ($past || ! $r['gone'] || $r['date'] < $today)));
        $sum = function ($c) {
            $channels = [];
            foreach ($c as $r) {
                foreach ($r['channels'] as $k => $v) {
                    $channels[$k] = ($channels[$k] ?? 0) + $v['n'];
                }
            }

            return ['departures' => $c->count(), 'loss' => $c->filter(fn ($r) => $r['result'] !== null && $r['result'] < 0)->count(),
                'sold' => $c->sum('sold'), 'forecast' => $c->sum('forecast'), 'seats' => $c->sum('seats'),
                'missing' => $c->sum('missing'), 'income' => round($c->sum('income'), 2), 'cost' => round($c->sum('cost'), 2),
                'result' => round($c->sum('result'), 2), 'channels' => $channels];
        };
        $c = collect($rows);
        $summary = $sum($c);
        $summary['sides'] = ['lima' => $sum($c->where('side', 'lima')), 'chiclayo' => $sum($c->where('side', 'chiclayo'))];

        return ['rows' => $rows, 'weeks' => array_values($weeks), 'daily' => array_values($daily), 'from' => $tableFrom, 'to' => $tableLast, 'ahead_to' => $last, 'past' => $past,
            'today' => $today, 'summary' => $summary];
    }

    /** The average expenses of a departure per route (and per direction) over the last 30 days -- TransportProfit's trips. */
    private static function routeCosts(int $cid): array
    {
        // Per route and per direction: the average of each kind of expense of a departure (fuel, tolls, payroll...) and its total.
        return Cache::remember("transport_programming_route_costs2_$cid", 12 * 3600, fn () => \App\Support\TransportFuel::perKm(function () use ($cid) {
            $byRoute = $bySide = [];
            foreach (TransportProfit::compute($cid, now()->subDays(30)->toDateString(), now()->subDay()->toDateString(), null)['routes'] ?? [] as $rt) {
                foreach ($rt['trips'] as $tr) {
                    if ((float) ($tr['costs']['total'] ?? 0) <= 0) {
                        continue;
                    }
                    $route = mb_strtoupper((string) $tr['route']);
                    $side = str_starts_with($route, 'LIMA') ? 'lima' : 'chiclayo';
                    $byRoute[$route][] = $tr['costs'];
                    $bySide[$side][] = $tr['costs'];
                }
            }
            $avg = function (array $list) {
                $out = [];
                foreach ($list as $c) {
                    foreach ($c as $k => $v) {
                        $out[$k] = ($out[$k] ?? 0) + (float) $v;
                    }
                }

                return array_map(fn ($v) => round($v / count($list), 2), $out);
            };

            return [array_map($avg, $byRoute), array_map($avg, $bySide)];
        }));
    }

    /** A date's change on top of the plan: add (reinforcement), remove, change (bus / time / tag); undo = delete it. */
    public static function change(int $cid, array $d, int $userId): int
    {
        $vehicles = TransportSchedule::vehicles($cid);
        abort_if(! empty($d['vehicle_id']) && ! isset($vehicles[(int) $d['vehicle_id']]), 422, 'Wrong bus.');
        $time = isset($d['time']) && preg_match('/^(\d{1,2}):(\d{2})$/', (string) $d['time'], $m) ? sprintf('%02d:%02d:00', $m[1], $m[2]) : null;
        if ($d['action'] === 'add') {
            abort_unless($time && in_array($d['side'] ?? '', ['lima', 'chiclayo'], true), 422, __('Give the side and the time.'));
        } else {
            abort_unless(! empty($d['slot_id']), 422, 'Which departure?');
            // One change per departure and date: a new one replaces it.
            DB::table('transport_schedule_changes')->where('company_id', $cid)->where('day', $d['day'])->where('slot_id', (int) $d['slot_id'])->delete();
        }

        return DB::table('transport_schedule_changes')->insertGetId([
            'company_id' => $cid, 'day' => $d['day'], 'action' => $d['action'], 'slot_id' => $d['action'] === 'add' ? null : (int) $d['slot_id'],
            'side' => $d['side'] ?? null, 'terminal' => isset($d['terminal']) ? mb_substr(strtoupper(trim((string) $d['terminal'])), 0, 40) : null,
            'time' => $time, 'tag' => isset($d['tag']) ? mb_substr(trim((string) $d['tag']), 0, 20) ?: null : null,
            'vehicle_id' => ! empty($d['vehicle_id']) ? (int) $d['vehicle_id'] : null, 'note' => isset($d['note']) ? mb_substr(trim((string) $d['note']), 0, 250) ?: null : null,
            'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function undo(int $cid, int $id): void
    {
        DB::table('transport_schedule_changes')->where('company_id', $cid)->where('id', $id)->delete();
    }

    /**
     * The week as an Excel like the board (the client, 2026-12-01: "las data deben estar en cada celda así como en el
     * cuadro y no 4 datos en una sola celda"): each day its own block of columns -- Bus | Servicio | one column per terminal
     * with the time | Vendidos | Pronóstico | Asientos --, LIMA -> CHICLAYO on top and CHICLAYO -> LIMA below, one value per
     * cell (numbers as numbers), both bands lined up across the days.
     */
    public static function export(int $cid, string $start): string
    {
        $w = self::week($cid, $start);
        $C = fn (int $i) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
        $thin = ['borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'C9CED6']]]];
        $fill = fn (string $rgb) => ['fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]]];
        $sides = ['lima' => 'LIMA → CHICLAYO', 'chiclayo' => 'CHICLAYO → LIMA'];
        $tcols = self::TERMINAL_COLS;
        $maxT = max(array_map('count', $tcols));
        $width = 2 + $maxT + 3; // Bus, Servicio, terminals, Vendidos, Pronóstico, Asientos
        $gap = 1;               // an empty column between days
        $live = fn ($d, $side) => array_values(array_filter($d['departures'], fn ($x) => $x['side'] === $side && ! $x['removed']));
        $limaRows = max(1, ...array_map(fn ($d) => count($live($d, 'lima')), $w['days']));
        $starts = ['lima' => 4, 'chiclayo' => 4 + 2 + $limaRows + 1];

        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sh = $book->getActiveSheet()->setTitle('Programación');
        $sh->setCellValue('A1', 'Programación de buses '.Carbon::parse($w['from'])->format('d-m-Y').' al '.Carbon::parse($w['to'])->format('d-m-Y'));
        $sh->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        foreach ($w['days'] as $i => $d) {
            $c0 = 1 + $i * ($width + $gap);
            $last = $C($c0 + $width - 1);
            // The day: name, then sold -> forecast of the day.
            $sh->setCellValue($C($c0).'3', mb_strtoupper($d['label']).'   '.($d['past'] ? "{$d['sold']} pax" : "{$d['sold']} vend. → {$d['forecast']}"));
            $sh->mergeCells($C($c0).'3:'.$last.'3');
            $sh->getStyle($C($c0).'3:'.$last.'3')->applyFromArray($fill($d['today'] ? '1677FF' : '152D4A'))->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            foreach ([0 => 6, 1 => 9] as $k => $wd) {
                $sh->getColumnDimension($C($c0 + $k))->setWidth($wd);
            }
            for ($k = 2; $k < $width; $k++) {
                $sh->getColumnDimension($C($c0 + $k))->setWidth($k < 2 + $maxT ? 8 : 9);
            }
            $sh->getColumnDimension($C($c0 + $width))->setWidth(2);
            foreach ($sides as $side => $title) {
                $r = $starts[$side];
                // The band and the headers, like the board.
                $sh->setCellValue($C($c0).$r, $title);
                $sh->mergeCells($C($c0).$r.':'.$last.$r);
                $sh->getStyle($C($c0).$r)->applyFromArray($fill('FDEBD3'))->getFont()->setBold(true)->getColor()->setRGB('B4501C');
                $r++;
                $heads = array_merge(['Bus', 'Servicio'], $tcols[$side], array_fill(0, $maxT - count($tcols[$side]), ''), ['Vendidos', 'Pronóstico', 'Asientos']);
                foreach ($heads as $k => $h) {
                    $sh->setCellValue($C($c0 + $k).$r, $h);
                }
                $sh->getStyle($C($c0).$r.':'.$last.$r)->applyFromArray($fill('EEF2FF') + $thin)->getFont()->setBold(true)->setSize(9);
                $first = $r + 1;
                foreach ($live($d, $side) as $x) {
                    $r++;
                    $sh->setCellValue($C($c0).$r, $x['bus'] ? preg_replace('/^bus\s*/i', '', (string) $x['bus']) : '—');
                    $sh->setCellValue($C($c0 + 1).$r, (string) ($x['tag'] ?? ''));
                    // The time under the terminal it leaves from (a terminal without its column: the first one).
                    $has = false;
                    foreach ($tcols[$side] as $k => $t) {
                        $tm = $x['stops'][$t]['time'] ?? null;
                        if ($tm) {
                            $sh->setCellValue($C($c0 + 2 + $k).$r, Carbon::createFromFormat('H:i', substr($tm, 0, 5))->format('g:i A'));
                            $has = true;
                        }
                    }
                    if (! $has && ! empty($tcols[$side])) {
                        $sh->setCellValue($C($c0 + 2).$r, Carbon::createFromFormat('H:i', substr($x['time'], 0, 5))->format('g:i A'));
                    }
                    $sh->setCellValue($C($c0 + 2 + $maxT).$r, (int) $x['sold']);
                    if (empty($x['gone'])) {
                        $sh->setCellValue($C($c0 + 3 + $maxT).$r, (int) $x['forecast']);
                    }
                    if ($x['seats']) {
                        $sh->setCellValue($C($c0 + 4 + $maxT).$r, (int) $x['seats']);
                    }
                }
                if ($r >= $first) {
                    $sh->getStyle($C($c0).$first.':'.$last.$r)->applyFromArray($thin)->getFont()->setSize(10);
                    $sh->getStyle($C($c0 + 2).$first.':'.$last.$r)->getAlignment()->setHorizontal('center');
                    $sh->getStyle($C($c0).$first.':'.$C($c0).$r)->getFont()->setBold(true);
                    if ($d['past']) {
                        $sh->getStyle($C($c0).$first.':'.$last.$r)->getFont()->getColor()->setRGB('667085');
                    }
                }
            }
        }
        $sh->freezePane('A4');
        $path = storage_path('app/programacion-'.$w['from'].'.xlsx');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        return $path;
    }
}
