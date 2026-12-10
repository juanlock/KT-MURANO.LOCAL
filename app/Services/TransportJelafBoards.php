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
        return DB::table('transport_jelaf_items')->where('company_id', $cid)->where('code', $code)->whereBetween('day', [$from, $to]);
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
            'points' => $group($active, fn ($r) => trim(($r->branch ?? '').' · '.($r->point ?? ''), ' ·'), 15),
            'payments' => $group($active, fn ($r) => trim((string) $data($r, 'TIPO PAGO')) ?: 'Sin forma de pago en Jelaf'),
            'services' => $group($active, fn ($r) => $data($r, 'SERVICIO')),
            'cashiers' => $group($active, fn ($r) => $r->cashier, 12),
            'days' => collect($group($active, fn ($r) => $r->day))->sortBy('name')->values()->all(),
        ];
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

        $by = fn ($q, string $col, int $limit = 10) => (clone $q)->selectRaw("COALESCE($col, 'Sin dato') name, COUNT(*) n, ROUND(SUM(amount), 2) amount")
            ->groupBy('name')->orderByDesc('amount')->limit($limit)->get();
        $list = fn ($q, int $limit = 30) => (clone $q)->orderByDesc('day')->orderByDesc('amount')->limit($limit)
            ->get(['day', 'doc', 'branch', 'point', 'channel', 'cashier', 'status', 'amount', 'extra', 'data'])
            ->map(function ($r) {
                $d = json_decode($r->data ?? '{}', true);
                $r->name = $d['NOMBRE REINTEGRO'] ?? $d['NOMBRE PASAJERO'] ?? $d['CLIENTE'] ?? $d['RAZON SOCIAL'] ?? null;
                $r->route = $d['RUTA PAX'] ?? (isset($d['ORIGEN'], $d['DESTINO']) ? $d['ORIGEN'].' - '.$d['DESTINO'] : null);
                unset($r->data);

                return $r;
            });

        return [
            'enabled' => true,
            'available' => self::available($cid, ['G07', 'G10', 'G12', 'G17', 'G18', 'GX29']),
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
