<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * A Peruvian RUC's taxpayer data (2026-11-21 for Hordex's clients, shared on 2026-12-02 with Turismo's supplier invoices).
 * SUNAT itself answers 403 to automated reads, so we ask apis.net.pe v1 -- free, no token, few requests a minute (429 when
 * busy). Each answer is cached 30 days so a RUC is asked once. Aborts with a readable message when it can't answer.
 */
class RucLookup
{
    public static function find(string $ruc): array
    {
        abort_unless(preg_match('/^(10|15|16|17|20)\d{9}$/', $ruc), 422, __('A RUC has 11 digits and starts with 10, 15, 16, 17 or 20.'));
        $key = 'ruc_lookup:'.$ruc;
        if ($hit = Cache::get($key)) {
            return $hit + ['cached' => true];
        }
        try {
            $r = Http::timeout(12)->acceptJson()->get('https://api.apis.net.pe/v1/ruc', ['numero' => $ruc]);
        } catch (\Throwable $e) {
            abort(503, __('The RUC lookup service did not answer. Try again in a moment.'));
        }
        abort_if($r->status() === 429, 429, __('The RUC lookup service is busy. Try again in a minute.'));
        $j = $r->json();
        abort_unless($r->successful() && ! empty($j['nombre']), 404, __('SUNAT has no taxpayer with that RUC.'));
        $clean = fn ($v) => ($v = trim((string) $v)) === '' || $v === '-' ? null : $v;
        $out = [
            'ruc' => $ruc, 'name' => $clean($j['nombre']), 'state' => $clean($j['estado'] ?? null), 'condition' => $clean($j['condicion'] ?? null),
            'address' => $clean($j['direccion'] ?? null), 'ubigeo' => $clean($j['ubigeo'] ?? null), 'district' => $clean($j['distrito'] ?? null),
            'province' => $clean($j['provincia'] ?? null), 'department' => $clean($j['departamento'] ?? null),
        ];
        Cache::put($key, $out, now()->addDays(30));

        return $out + ['cached' => false];
    }
}
