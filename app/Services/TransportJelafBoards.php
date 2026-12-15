<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Boards from the rest of Jelaf's menu (transport_jelaf_items, user 2026-12-10):
 *  - channels(): "Canales" -- tickets by sales channel, point of sale, payment type and cashier (G08 Consolidado Pasajes),
 *    with the commission each channel costs (GX20 joined to G21 by ticket).
 *  - refunds(): "Devoluciones" -- credit notes (G12), refunds (G17), open-date tickets (G07 / G18), documents to collect
 *    (G10) and parcel detractions (GX29).
 * By the report's day. Nothing here is invented: a report not downloaded for the period shows as empty.
 */
class TransportJelafBoards
{
    private static function q(int $cid, string $code, string $from, string $to)
    {
        // 'G04' = both card reports (parcels G04E + excess G04X), 2026-12-15.
        return DB::table('transport_jelaf_items')->where('company_id', $cid)
            ->when($code === 'G04', fn ($w) => $w->whereIn('code', ['G04E', 'G04X']), fn ($w) => $w->where('code', $code))->whereBetween('day', [$from, $to]);
    }

    /** First and last day loaded for these reports (the board says what it covers). */
    private static function available(int $cid, array $codes): array
    {
        $r = DB::table('transport_jelaf_items')->where('company_id', $cid)->whereIn('code', $codes)->selectRaw('MIN(day) f, MAX(day) t')->first();

        return ['from' => $r->f ?? null, 'to' => $r->t ?? null];
    }

    public static function channels(int $cid, string $from, string $to): array
    {
        $rows = self::q($cid, 'G08', $from, $to)->get(['day', 'doc', 'branch', 'point', 'channel', 'cashier', 'status', 'amount', 'extra', 'data']);
        $active = $rows->filter(fn ($r) => strtoupper((string) $r->status) === 'ACTIVO');
        $voided = $rows->count() - $active->count();

        // Commission: GX20 per ticket, its channel from G21 (same ticket number format).
        $module = self::q($cid, 'G21', $from, $to)->pluck('channel', 'doc');
        $comm = self::q($cid, 'GX20', $from, $to)->where('extra', '!=', 0)->get(['doc', 'extra']);
        $commByChannel = [];
        foreach ($comm as $c) {
            $ch = $module[$c->doc] ?? 'Sin canal';
            $commByChannel[$ch] = ($commByChannel[$ch] ?? 0) + (float) $c->extra;
        }
        $commission = round(array_sum($commByChannel), 2);

        $group = function ($rows, callable $key, int $limit = 0) {
            $g = [];
            foreach ($rows as $r) {
                $k = $key($r) ?: 'Sin dato';
                $g[$k] ??= ['name' => $k, 'tickets' => 0, 'amount' => 0];
                $g[$k]['tickets']++;
                $g[$k]['amount'] += (float) $r->amount;
            }
            $g = array_values($g);
            usort($g, fn ($a, $b) => $b['amount'] <=> $a['amount']);
            foreach ($g as &$x) {
                $x['amount'] = round($x['amount'], 2);
            }

            return $limit ? array_slice($g, 0, $limit) : $g;
        };
        $data = fn ($r, $h) => json_decode($r->data ?? '{}', true)[$h] ?? null;

        $channels = $group($active, fn ($r) => $r->channel);
        foreach ($channels as &$c) {
            $c['commission'] = round($commByChannel[$c['name']] ?? 0, 2);
            $c['net'] = round($c['amount'] - $c['commission'], 2);
        }
        unset($c);
        $amount = round($active->sum('amount'), 2);
        // Alerts (user, 2026-12-10: "déjalo, pero pon abajo una tabla con esas alertas"): seats sold with a made-up DNI
        // (11111111 "UBICACION MODELO BUS... NO VENDER", 22222222, 12121212...). They stay in the totals above.
        $blocked = [];
        foreach ($active as $r) {
            $doc = (string) $data($r, 'DOCUMENTO');
            if (! preg_match('/^(0+|1+|2+|3+|4+|5+|6+|7+|8+|9+|(12)+)$/', $doc)) {
                continue;
            }
            $b = &$blocked[$doc];
            $b ??= ['doc' => $doc, 'names' => [], 'tickets' => 0, 'amount' => 0, 'points' => [], 'first' => $r->day, 'last' => $r->day];
            $b['names'][trim(str_replace(',', ' ', (string) $data($r, 'NOMBRE')))] = true;
            $b['points'][trim(($r->point ?? '').($r->cashier ? ' ('.$r->cashier.')' : ''))] = true;
            $b['tickets']++;
            $b['amount'] += (float) $r->amount;
            $b['first'] = min($b['first'], $r->day);
            $b['last'] = max($b['last'], $r->day);
            unset($b);
        }
        $blocked = collect($blocked)->map(fn ($b) => [...$b, 'amount' => round($b['amount'], 2),
            'names' => implode(' / ', array_slice(array_keys($b['names']), 0, 3)), 'points' => implode(', ', array_slice(array_keys($b['points']), 0, 4)),
            'points_n' => count($b['points'])])->sortByDesc('amount')->values()->all();

        return [
            'enabled' => true,
            'available' => self::available($cid, ['G08', 'G21', 'GX20']),
            'totals' => ['tickets' => $active->count(), 'amount' => $amount, 'voided' => $voided, 'commission' => $commission,
                'net' => round($amount - $commission, 2), 'card' => round($active->sum('extra'), 2),
                'avg' => $active->count() ? round($amount / $active->count(), 2) : 0],
            'channels' => $channels,
            'blocked' => $blocked,
            'points' => $group($active, fn ($r) => trim(($r->branch ?? '').' · '.($r->point ?? ''), ' ·')),
            'payments' => $group($active, fn ($r) => trim((string) $data($r, 'TIPO PAGO')) ?: 'Sin forma de pago en Jelaf'),
            'services' => $group($active, fn ($r) => $data($r, 'SERVICIO')),
            'cashiers' => $group($active, fn ($r) => $r->cashier),
            'days' => collect($group($active, fn ($r) => $r->day))->sortBy('name')->values()->all(),
            'web' => self::web($cid, $from, $to),
        ];
    }

    /** A JSON column of transport_jelaf_items as SQL. */
    private static function js(string $h): string
    {
        return "JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"$h\"'))";
    }

    /**
     * Ventas por internet (G02 Ventas Web, 2026-12-15) inside Canales: per platform (Web, RedBus, Kupos...) the tickets,
     * the amount, the average ticket and how many days ahead people buy (travel date − sale date); the top routes.
     */
    private static function web(int $cid, string $from, string $to): array
    {
        $q = self::q($cid, 'G02', $from, $to);
        $ahead = "DATEDIFF(STR_TO_DATE(".self::js('F. VIAJE').", '%d/%m/%Y'), day)";
        $platforms = (clone $q)->selectRaw("COALESCE(channel, 'Sin dato') name, COUNT(*) n, ROUND(SUM(amount), 2) amount, ROUND(AVG(amount), 2) avg,
            ROUND(AVG(CASE WHEN $ahead >= 0 THEN $ahead END), 1) ahead")->groupBy('name')->orderByDesc('amount')->get();
        $routes = (clone $q)->selectRaw('CONCAT('.self::js('ORIGEN').", ' - ', ".self::js('DESTINO').') name, COUNT(*) tickets, ROUND(SUM(amount), 2) amount')
            ->groupBy('name')->orderByDesc('amount')->limit(50)->get();

        return ['n' => (clone $q)->count(), 'amount' => round((float) (clone $q)->sum('amount'), 2),
            'ahead' => round((float) (clone $q)->selectRaw("AVG(CASE WHEN $ahead >= 0 THEN $ahead END) a")->value('a'), 1),
            'available' => self::available($cid, ['G02']), 'platforms' => $platforms, 'routes' => $routes];
    }

    /**
     * Caja: cobros y gastos (2026-12-15) -- Jelaf's cash expenses and income (G09), card charges of parcels and excess
     * (G04, with the card's code and the charge's time, to match the POS vouchers) and excess baggage (G03).
     */
    public static function cashExtras(int $cid, string $from, string $to): array
    {
        $sum = fn ($q) => ['n' => (clone $q)->count(), 'amount' => round((float) (clone $q)->sum('amount'), 2)];
        $by = fn ($q, string $col, int $limit = 200) => (clone $q)->selectRaw("COALESCE($col, 'Sin dato') name, COUNT(*) n, ROUND(SUM(amount), 2) amount")
            ->groupBy('name')->orderByDesc('amount')->limit($limit)->get();
        $exp = self::q($cid, 'G09G', $from, $to);
        $inc = self::q($cid, 'G09I', $from, $to);
        $cards = DB::table('transport_jelaf_items')->where('company_id', $cid)->whereIn('code', ['G04E', 'G04X'])->whereBetween('day', [$from, $to]);
        $excess = self::q($cid, 'G03', $from, $to);

        return [
            'enabled' => true,
            'available' => self::available($cid, ['G03', 'G04E', 'G04X', 'G09G', 'G09I']),
            'totals' => ['expenses' => $sum($exp), 'income' => $sum($inc), 'cards' => $sum($cards),
                'cards_parcels' => $sum(self::q($cid, 'G04E', $from, $to)), 'cards_excess' => $sum(self::q($cid, 'G04X', $from, $to)), 'excess' => $sum($excess)],
            'expense_points' => $by($exp, 'point'),
            'expense_concepts' => $by($exp, 'channel'),
            'card_points' => $by($cards, 'point'),
            'excess_pay' => $by($excess, 'channel'),
            'excess_points' => $by($excess, "TRIM(BOTH ' · ' FROM CONCAT(COALESCE(branch, ''), ' · ', COALESCE(point, '')))"),
        ];
    }

    /**
     * Liquidación por bus (2026-12-15): Jelaf's Liquidación de Unidades, by ticket (GX34) -- per plate the departures, the
     * tickets and parcels, the gross, the commission (agencies / platforms) and the net. Jelaf's cash expenses carry no bus
     * (their BUS column is empty all year), so nothing is taken off per plate here.
     */
    public static function units(int $cid, string $from, string $to): array
    {
        $q = self::q($cid, 'GX34', $from, $to);
        $n = fn ($h) => 'COALESCE(CAST('.self::js($h).' AS DECIMAL(12,2)), 0)';
        $cols = "COUNT(DISTINCT CONCAT(day, ' ', COALESCE(status, ''), ' ', COALESCE(channel, ''))) departures, SUM({$n('PSJ BRUTO')} <> 0) tickets, SUM({$n('ENC BRUTO')} <> 0) parcels,
            ROUND(SUM({$n('PSJ BRUTO')}), 2) psj_gross, ROUND(SUM({$n('PSJ COMISION')}), 2) psj_comm, ROUND(SUM({$n('PSJ NETO')}), 2) psj_net,
            ROUND(SUM({$n('ENC BRUTO')}), 2) enc_gross, ROUND(SUM({$n('ENC IGV')}), 2) enc_igv, ROUND(SUM({$n('ENC COMISION')}), 2) enc_comm,
            ROUND(SUM({$n('ENC NETO')}), 2) enc_net, ROUND(SUM(amount), 2) net, ROUND(SUM(extra), 2) commission";
        $tot = (clone $q)->selectRaw("$cols, COUNT(DISTINCT channel) buses")->first();
        $buses = (clone $q)->selectRaw("COALESCE(channel, 'Sin placa') name, $cols")->groupBy('name')->orderByDesc('net')->get();
        $dest = (clone $q)->selectRaw("COALESCE(branch, 'Sin dato') name, $cols")->groupBy('name')->orderByDesc('net')->get();
        $days = (clone $q)->selectRaw("day name, $cols")->groupBy('day')->orderBy('day')->get();
        $count = max(1, (int) $buses->count());

        return [
            'enabled' => true,
            'available' => self::available($cid, ['GX34']),
            'totals' => (array) $tot + ['avg_bus' => round(((float) ($tot->net ?? 0)) / $count, 2),
                'comm_pct' => ($tot->psj_gross ?? 0) > 0 ? round($tot->psj_comm * 100 / $tot->psj_gross, 1) : 0,
                'per_departure' => ($tot->departures ?? 0) > 0 ? round($tot->net / $tot->departures, 2) : 0],
            'buses' => $buses,
            'destinations' => $dest,
            'days' => $days,
        ];
    }

    /**
     * "Rol de salidas" (2026-12-15): Jelaf Programación's roster (transport_jelaf_roster) with the arrival estimated from
     * "Tiempos entre oficinas" (transport_jelaf_travel_times, origin + destination + service; a same-route time of 0 or a
     * missing service falls back to the route's longest time). Per departure in the range: bus, pilot, copilot; per pilot
     * and bus the departures and hours on the road; departures without pilot; and, from now, each bus's next departure and
     * when it is free (the arrival of its last departure under way). Jelaf's roster has no hostess filled in.
     */
    public static function roster(int $cid, string $from, string $to): array
    {
        $times = DB::table('transport_jelaf_travel_times')->where('company_id', $cid)->where('minutes', '>', 0)->get(['origin', 'destination', 'service', 'minutes']);
        $exact = [];
        $route = [];
        foreach ($times as $t) {
            $exact[$t->origin.'|'.$t->destination.'|'.$t->service] = (int) $t->minutes;
            $route[$t->origin.'|'.$t->destination] = max($route[$t->origin.'|'.$t->destination] ?? 0, (int) $t->minutes);
        }
        $minutes = fn ($r) => $exact[$r->origin.'|'.$r->destination.'|'.$r->service] ?? $route[$r->origin.'|'.$r->destination] ?? null;
        $cols = ['programacion', 'travel_date', 'travel_time', 'origin', 'destination', 'service', 'bus_internal', 'plate', 'driver', 'copilot', 'point_of_sale'];
        $shape = function ($r) use ($minutes) {
            $dep = \Carbon\Carbon::parse($r->travel_date.' '.$r->travel_time);
            $m = $minutes($r);

            return ['id' => $r->programacion, 'day' => $r->travel_date, 'time' => substr((string) $r->travel_time, 0, 5),
                'route' => $r->origin.' - '.$r->destination, 'service' => $r->service, 'bus' => $r->bus_internal, 'plate' => $r->plate,
                'driver' => $r->driver, 'copilot' => $r->copilot, 'minutes' => $m, 'departure' => $dep->format('Y-m-d H:i'),
                'arrival' => $m ? $dep->copy()->addMinutes($m)->format('Y-m-d H:i') : null];
        };
        $rows = DB::table('transport_jelaf_roster')->where('company_id', $cid)->whereBetween('travel_date', [$from, $to])
            ->orderBy('travel_date')->orderBy('travel_time')->get($cols)->map($shape);

        $group = function (string $key) use ($rows) {
            return $rows->groupBy(fn ($r) => $r[$key] ?: '')->map(fn ($g, $k) => ['name' => $k === '' ? null : $k, 'departures' => $g->count(),
                'hours' => round($g->sum('minutes') / 60, 1), 'routes' => $g->pluck('route')->unique()->count(),
                'buses' => $g->pluck('plate')->filter()->unique()->count(), 'pilots' => $g->pluck('driver')->filter()->unique()->count(),
                'last' => $g->max('departure')])->values()->sortByDesc('departures')->values();
        };
        $pilots = $group('driver')->filter(fn ($p) => $p['name'] !== null)->values();
        $buses = $group('plate')->filter(fn ($p) => $p['name'] !== null)->values();
        $days = $rows->groupBy('day')->map(fn ($g, $d) => ['name' => $d, 'departures' => $g->count(), 'no_driver' => $g->whereNull('driver')->count()])->values();

        // From now: the next 7 days (whatever the range), and each bus's next departure and when it is free.
        $now = now('America/Lima');
        $soon = DB::table('transport_jelaf_roster')->where('company_id', $cid)
            ->whereBetween('travel_date', [$now->copy()->subDays(2)->toDateString(), $now->copy()->addDays(7)->toDateString()])
            ->orderBy('travel_date')->orderBy('travel_time')->get($cols)->map($shape);
        $nowS = $now->format('Y-m-d H:i');
        $upcoming = $soon->filter(fn ($r) => $r['departure'] >= $nowS)->values();
        $fleet = $soon->groupBy('plate')->map(function ($g, $plate) use ($nowS) {
            $next = $g->first(fn ($r) => $r['departure'] >= $nowS);
            $last = $g->filter(fn ($r) => $r['departure'] < $nowS)->last();
            $onRoad = $last && $last['arrival'] && $last['arrival'] > $nowS;

            return ['plate' => $plate, 'bus' => ($next ?? $last)['bus'] ?? null, 'status' => $onRoad ? 'road' : 'free',
                'where' => $last ? explode(' - ', $last['route'])[1] ?? null : null, 'free_at' => $onRoad ? $last['arrival'] : null,
                'next' => $next['departure'] ?? null, 'next_route' => $next['route'] ?? null, 'next_driver' => $next['driver'] ?? null,
                'gap' => ($next && $onRoad) ? (int) round((strtotime($next['departure']) - strtotime($last['arrival'])) / 60) : null];
        })->sortBy(fn ($b) => $b['next'] ?? '9999')->values();

        $withMin = $rows->whereNotNull('minutes');
        $avail = DB::table('transport_jelaf_roster')->where('company_id', $cid)->selectRaw('MIN(travel_date) mn, MAX(travel_date) mx')->first();

        return [
            'enabled' => true,
            'available' => ['from' => $avail->mn, 'to' => $avail->mx],
            'totals' => ['departures' => $rows->count(), 'buses' => $buses->count(), 'pilots' => $pilots->count(),
                'no_driver' => $rows->whereNull('driver')->count(), 'no_driver_done' => $rows->whereNull('driver')->filter(fn ($r) => $r['departure'] < $nowS)->count(), 'no_copilot' => $rows->whereNull('copilot')->count(),
                'hours' => round($withMin->sum('minutes') / 60), 'no_time' => $rows->count() - $withMin->count(),
                'per_pilot' => $pilots->count() ? round($pilots->sum('departures') / $pilots->count(), 1) : 0,
                'soon' => $upcoming->count(), 'soon_no_driver' => $upcoming->whereNull('driver')->count(),
                'on_road' => $fleet->where('status', 'road')->count(), 'tight' => $fleet->filter(fn ($b) => $b['gap'] !== null && $b['gap'] < 120)->count()],
            'pilots' => $pilots,
            'buses' => $buses,
            'days' => $days,
            'no_driver' => $rows->whereNull('driver')->filter(fn ($r) => $r['departure'] < $nowS)->values(),
            'upcoming' => $upcoming,
            'fleet' => $fleet,
            'rows' => $rows->count() <= 6000 ? $rows->values() : [],
        ];
    }

    /**
     * The lines behind one value of the boards (user's rule "vivo" = click to the detail in a modal, 2026-12-10).
     * $field: what the clicked group is (channel, point, cashier, pay, service, day, dni, status, pending, commission, all).
     */
    public static function detail(int $cid, string $code, string $from, string $to, string $field, ?string $value): array
    {
        $q = self::q($cid, $code, $from, $to);
        $json = fn ($h) => "JSON_UNQUOTE(JSON_EXTRACT(data, '$.\"$h\"'))";
        if ($code === 'G08' && $field !== 'voided') {
            $q->where('status', 'ACTIVO');
        }
        $none = in_array($value, [null, '', 'Sin dato', 'Sin forma de pago en Jelaf'], true);
        match ($field) {
            'channel', 'cashier', 'day', 'branch' => $none ? $q->whereNull($field) : $q->where($field, $value),
            'point' => $q->whereRaw("TRIM(BOTH ' · ' FROM CONCAT(COALESCE(branch, ''), ' · ', COALESCE(point, ''))) = ?", [$value]),
            'point_only' => $none ? $q->whereNull('point') : $q->where('point', $value),
            'pay' => $none ? $q->whereRaw("TRIM(COALESCE({$json('TIPO PAGO')}, '')) = ''") : $q->whereRaw("TRIM({$json('TIPO PAGO')}) = ?", [$value]),
            'service' => $none ? $q->whereRaw("{$json('SERVICIO')} IS NULL") : $q->whereRaw("{$json('SERVICIO')} = ?", [$value]),
            'dni' => $value ? $q->whereRaw("{$json('DOCUMENTO')} = ?", [$value])
                : $q->whereRaw("{$json('DOCUMENTO')} REGEXP '^(0+|1+|2+|3+|4+|5+|6+|7+|8+|9+|(12)+)$'"),
            'voided' => $q->where('status', '!=', 'ACTIVO'),
            'pending' => $q->where(fn ($w) => $w->whereNull('status')->orWhere('status', '-')),
            'commission', 'card' => $q->where('extra', '!=', 0),
            'route' => $q->whereRaw("CONCAT({$json('ORIGEN')}, ' - ', {$json('DESTINO')}) = ?", [$value]),
            default => null,
        };
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('day')->orderByDesc('amount')->limit(500)->get(['day', 'doc', 'branch', 'point', 'channel', 'cashier', 'status', 'amount', 'extra', 'data'])
            ->map(function ($r) {
                $d = json_decode($r->data ?? '{}', true);
                $r->name = $d['NOMBRE'] ?? $d['NOMBRE REINTEGRO'] ?? $d['NOMBRE PASAJERO'] ?? $d['CLIENTE'] ?? $d['RAZON SOCIAL'] ?? $d['NOMBRE DEL REMITENTE']
                    ?? (isset($d['DETALLE DE CAJA']) ? $d['DETALLE DE CAJA'].(isset($d['RECIBE']) ? ' — '.$d['RECIBE'] : '') : null) ?? null;
                $r->name = $r->name ? trim(preg_replace('/\s+/', ' ', str_replace(',', ' ', (string) $r->name))) : null;
                $r->dni = $d['DOCUMENTO'] ?? $d['DNI'] ?? $d['RUC/DNI'] ?? $d['DNI/RUC'] ?? $d['RUC'] ?? $d['R.U.C'] ?? $d['DOC. CLIENTE'] ?? null;
                $r->route = $d['RUTA PAX'] ?? $d['RUTA'] ?? $d['RUTA P'] ?? (isset($d['ORIGEN'], $d['DESTINO']) ? $d['ORIGEN'].' - '.$d['DESTINO'] : ($d['DESTINO'] ?? null));
                $r->trip = $d['FECHA VIAJE'] ?? $d['F.VIAJE'] ?? $d['FE.VIAJE'] ?? $d['FEC_VIAJE'] ?? $d['F. VIAJE'] ?? $d['HORA'] ?? null;
                $r->fields = $d;
                unset($r->data);

                return $r;
            });

        return ['total' => $total, 'shown' => $rows->count(), 'rows' => $rows];
    }

    public static function refunds(int $cid, string $from, string $to): array
    {
        $sum = fn ($q) => ['n' => (clone $q)->count(), 'amount' => round((float) (clone $q)->sum('amount'), 2)];
        $credit = self::q($cid, 'G12', $from, $to);
        $refund = self::q($cid, 'G17', $from, $to);
        $open = self::q($cid, 'G07', $from, $to);
        $openUsed = self::q($cid, 'G18', $from, $to);
        $collect = self::q($cid, 'G10', $from, $to);
        $pending = self::q($cid, 'G10', $from, $to)->where(fn ($w) => $w->whereNull('status')->orWhere('status', '-'));
        $detr = self::q($cid, 'GX29', $from, $to);

        $by = fn ($q, string $col, int $limit = 200) => (clone $q)->selectRaw("COALESCE($col, 'Sin dato') name, COUNT(*) n, ROUND(SUM(amount), 2) amount")
            ->groupBy('name')->orderByDesc('amount')->limit($limit)->get();
        $list = fn ($q, int $limit = 30) => (clone $q)->orderByDesc('day')->orderByDesc('amount')->limit($limit)
            ->get(['day', 'doc', 'branch', 'point', 'channel', 'cashier', 'status', 'amount', 'extra', 'data'])
            ->map(function ($r) {
                $d = json_decode($r->data ?? '{}', true);
                $r->name = $d['NOMBRE REINTEGRO'] ?? $d['NOMBRE PASAJERO'] ?? $d['CLIENTE'] ?? $d['RAZON SOCIAL'] ?? null;
                $r->route = $d['RUTA PAX'] ?? (isset($d['ORIGEN'], $d['DESTINO']) ? $d['ORIGEN'].' - '.$d['DESTINO'] : ($d['DESTINO'] ?? null));
                unset($r->data);

                return $r;
            });

        // Postergados (G13, 2026-12-15): tickets whose travel date was changed, by point of sale.
        $post = self::q($cid, 'G13', $from, $to);
        $sales = (int) self::q($cid, 'G08', $from, $to)->where('status', 'ACTIVO')->count();

        return [
            'enabled' => true,
            'available' => self::available($cid, ['G07', 'G10', 'G12', 'G13', 'G17', 'G18', 'GX29']),
            'postponed' => $sum($post) + ['pct' => $sales ? round((clone $post)->count() * 100 / $sales, 1) : null],
            'postponed_points' => $by($post, 'point'),
            'postponed_users' => $by($post, 'cashier'),
            'postponed_list' => $list($post),
            'totals' => [
                'credit' => $sum($credit), 'refund' => $sum($refund), 'open' => $sum($open), 'open_used' => $sum($openUsed),
                'collect' => $sum($collect), 'pending' => $sum($pending),
                'detraction' => ['n' => (clone $detr)->count(), 'amount' => round((float) (clone $detr)->sum('extra'), 2), 'base' => round((float) (clone $detr)->sum('amount'), 2)],
            ],
            'refund_reasons' => $by($refund, 'channel'),
            'refund_points' => $by($refund, 'point'),
            'collect_types' => $by($collect, 'channel'),
            'refunds' => $list($refund),
            'credits' => $list($credit),
            'open' => $list($open),
            'pending' => $list($pending),
        ];
    }
}
