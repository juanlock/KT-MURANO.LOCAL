<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Puente Jelaf (user, 2026-12-16; design of kt_logs #3207): a PC at Turismo's office (Dennis's, DESKTOP-VDGFI3J) runs
 * C:\MuranoPuente\puente.ps1 every day (scheduled task, SYSTEM) and brings the reports of Jelaf PASAJES -- the site that
 * only opens from Turismo's IP -- logging in as the cashier user stored encrypted on that PC (user 359; it lives with
 * Dennis's own open session: same terminal, kt_logs #3531). The PC holds no Murano, no database, no Murano password:
 * it asks /api/jelaf-bridge/plan what to download (this list -- a new report is added HERE, never on the PC), calls
 * Jelaf, sends Jelaf's raw JSON answer to /api/jelaf-bridge/upload signed with its own key (transport_jelaf_bridges,
 * made by transport:jelaf-bridge-key) and deletes its local copy once Murano answers OK.
 *
 * Safety (user: "cuidado con recibir virus"): only JSON travels; Murano decodes it, keeps only the rows (flat objects
 * of scalars, known shape) and writes its OWN re-encoded JSON -- nothing the PC sent is stored as it came, no binary,
 * no Excel. The PC only calls the Pasajes paths of this plan on the fixed Jelaf host written in the script.
 *
 * ITEMS: code => name, what, folder (archive), path (under /pasajes), body ({d} = dd/mm/yyyy), wrap (send the body as
 * {"request": "<json>"}), rows (where the rows are in Jelaf's answer), from (first day to backfill: the whole year,
 * feedback "Jelaf reports full year"). Each run asks yesterday + today again, plus up to BACKFILL missing days.
 */
class JelafBridge
{
    public const SUB = 'Bajados por el Puente--AUTOMATICO';

    public const AT = '18:00';

    public const PASAJES = 'https://tscautivo.jelaf.net.pe/pasajes';

    /**
     * LIQGEN's JSON keys -> the headers of the same report exported to Excel (checked value by value against the Excel of
     * 2026-12-15, same 62 columns in the same order): the rows go through AuraSoftLiquidation like a hand upload, so the
     * board "Ventas por punto de venta" (TransportPointSales) fills by itself.
     */
    public const LIQGEN_HEADERS = ['Fecha' => 'FECHA', 'Empresa' => 'EMPRESA', 'CodEmpresa' => 'COD. EMPRESA', 'Sucursal' => 'SUCURSAL', 'CodSucursal' => 'COD. SUCURSAL', 'Punto_venta' => 'PUNTO VENTA', 'CodPuntVenta' => 'COD. PUNTO VENTA', 'Usuario' => 'USUARIO', 'CodUsuario' => 'COD. USUARIO', 'Pas_Ing' => 'PASAJES', 'Ven_Rem' => 'VENT. REMOTA', 'Ven_rut' => 'RUTA', 'Ven_Enc' => 'ENCOMIENDAS', 'Ven_Exe' => 'EXCESOS', 'Gir_Rec' => 'G.RECIBIDOS', 'Cob_Des' => 'COB. DESTINO', 'Cob_Del' => 'COB. DELIVERY ', 'Ing_Det' => 'ING. DETRACCIÓN', 'Ing_CEn' => 'ING. CAJA ENC.', 'Ing_CPa' => 'ING. CAJA PAS.', 'TOTALI' => 'TOTAL INGRESOS', 'Rem_Emi' => 'REM. EMITIDOS', 'Bol_Cre' => 'BOL. CREDITO', 'Web_Emi' => 'WEB EMITIDOS', 'Red_Bus' => 'CANAL VENTA', 'Tie_Vir' => 'TIE. VIRTUAL', 'Del_Emi' => 'DEL. EMITIDOS', 'Ven_tar' => 'V.TAR. PASAJES ', 'Enc_tar' => 'V.TAR. ENCOMI.', 'Gir_Ent' => 'GIR. ENTREGADOS', 'Bol_AnF' => 'B.ANUL. O.FECHA', 'Bol_AEx' => 'B.ANUL.TC', 'Bol_AnR' => 'B.ANUL. REMOTOS', 'Val_AnR' => 'VAL.ANUL. REM.', 'Enc_Pag' => 'P.PAGAR ENCOMI.', 'Cta_gui' => 'CTA.CTE. GUIAS', 'Cta_Can' => 'CTA.CTE  CAN', 'Tot_det' => 'TOT. DETRACCIÓN', 'Gas_rut' => 'GASTO RUTA', 'Egr_CPa' => 'EGR. CAJA PAS.', 'Bol_Pas' => 'PASES', 'Egr_CEn' => 'EGR. CAJA EN.', 'Not_CPa' => 'NOT. CRE. PASAJ', 'Not_CEn' => 'NOT. CRE. ENCOM', 'Exc_tar' => 'V.TAR. EXCESOS', 'Ven_Dep' => 'V.DEP. PASAJE', 'Enc_Dep' => 'V.DEP. ENCO', 'Exc_Dep' => 'V.DEP. EXCESO', 'Enc_VPo' => 'PROD. X OFI. ENC.', 'Enc_VP1' => 'PORC. X OFI. ENC.', 'Enc_VP2' => 'COM. X OFI. ENC.', 'Pas_VPo' => 'PROD. X OFI. PAS.', 'Pas_VP1' => 'PORC. X OFI. PAS.', 'Pas_VP2' => 'COM. X OFI. PAS.', 'Exc_VPo' => 'PROD. X OFI. EXC.', 'Exc_VP1' => 'PORC. X OFI. EXC.', 'Exc_VP2' => 'COM. X OFI. EXC.', 'Enc_VP3' => 'LIQ X ENC.', 'Pas_VP3' => 'LIQ X PAS', 'Exc_VP3' => 'LIQ X EXC', 'TOTALS' => 'TOTAL EGRESOS', 'TOTAL' => 'TOTAL (ING - EGR)'];

    public const BACKFILL = 60;

    public const ITEMS = [
        'LIQGEN' => ['name' => 'Liquidación General (Pasajes)', 'folder' => 'P01 Liquidacion General',
            'what' => 'Pasajes → Liquidación → Liquidación General, toda la empresa por día: una fila por cajero y punto de venta con ingresos (pasajes, encomiendas, remesas, web, redbus, tarjetas, crédito) y egresos (anulados, gastos de ruta, notas de crédito, depósitos).',
            'path' => '/Liquidacion-general/get-list-liq-general-resumida', 'wrap' => false,
            'body' => ['FechaLiquidacion' => '{d}', 'FechaLiquidacion2' => '{d}', 'CodEmpresa' => '', 'CodSucursal' => '', 'CodPuntVenta' => '', 'CodUsuario' => '',
                'tipoLiq' => '1', 'Empresa' => 'TODAS LAS EMPRESAS', 'Sucursal' => 'TODAS LAS SUCURSALES', 'PuntVenta' => 'TODOS LOS P. VENTA',
                'UserLogin' => '{u}', 'TerminalLiq' => 0, 'TurnoLiq' => 0, 'FilArea' => 'PEXG'],
            'rows' => 'Value.JSONListLiqGeneralResumida', 'from' => '2026-01-01'],
        'VENTAWEB' => ['name' => 'Venta de pasajes web y RedBus (Pasajes)', 'folder' => 'P02 Venta Pasajes Web',
            'what' => 'Pasajes → Herramientas → Utilitarios → Reporte de ventas de pasajes, WEB y REDBUS por fecha de venta: fecha de viaje, fecha de compra, pasajero y teléfono.',
            'path' => '/itinerarios/reporte-pasaje-venta', 'wrap' => true,
            'body' => ['FECHA1' => '{d}', 'FECHA2' => '{d}', 'MODULO' => 0, 'TIPOFECHA' => '1'],
            'rows' => 'Valor', 'from' => '2026-01-01'],
    ];

    public static function folder(string $code): string
    {
        return self::ITEMS[$code]['folder'].'--AUTOMATICO/'.self::SUB;
    }

    /** "bridge:LIQGEN" -> "LIQGEN" when it is a bridge report, else null. */
    public static function code(string $key): ?string
    {
        $c = str_starts_with($key, 'bridge:') ? substr($key, 7) : null;

        return $c && isset(self::ITEMS[$c]) ? $c : null;
    }

    /** The bridge row of a signed request, or null: X-Bridge (id), X-Timestamp, X-Signature = HMAC-SHA256(key, ts.".".body). */
    public static function verify(?string $id, ?string $ts, ?string $sig, string $body): ?object
    {
        $b = DB::table('transport_jelaf_bridges')->where('id', (int) $id)->whereNull('revoked_at')->first();
        if (! $b || abs(time() - (int) $ts) > 900) {
            return null;
        }
        $want = hash_hmac('sha256', (int) $ts.'.'.$body, Crypt::decryptString($b->key_enc));

        return hash_equals($want, strtolower((string) $sig)) ? $b : null;
    }

    /** What the PC downloads now: yesterday + today of every item, and up to BACKFILL days never received since 'from'. */
    public static function plan(object $bridge): array
    {
        $today = now('America/Lima')->startOfDay();
        $jobs = [];
        foreach (self::ITEMS as $code => $it) {
            $have = DB::table('transport_jelaf_runs')->where('company_id', $bridge->company_id)->where('report', "bridge:$code")
                ->whereIn('status', ['ok', 'nodata'])->pluck('date_from')->map(fn ($d) => substr((string) $d, 0, 10))->flip();
            $days = [];
            for ($d = \Carbon\Carbon::parse($it['from'], 'America/Lima'); $d->lt($today->copy()->subDay()) && count($days) < self::BACKFILL; $d->addDay()) {
                if (! isset($have[$d->toDateString()])) {
                    $days[] = $d->copy();
                }
            }
            $days[] = $today->copy()->subDay();
            $days[] = $today->copy();
            foreach ($days as $day) {
                $body = array_map(fn ($v) => $v === '{d}' ? $day->format('d/m/Y') : $v, $it['body']);
                $jobs[] = ['code' => $code, 'day' => $day->toDateString(), 'path' => $it['path'], 'wrap' => $it['wrap'],
                    'body' => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
            }
        }

        return ['pause' => 3, 'jobs' => $jobs];
    }

    /**
     * Jelaf's raw answer -> the rows (list of flat arrays of scalars), or a string with why it was refused.
     * Nothing else of the answer is kept.
     */
    public static function rows(string $code, string $raw): array|string
    {
        if (strlen($raw) > 30_000_000) {
            return 'respuesta demasiado grande';
        }
        $j = json_decode($raw, true, 32);
        if (! is_array($j)) {
            return 'la respuesta no es JSON';
        }
        if (($j['IsCorrect'] ?? $j['Estado'] ?? null) === false) {
            return 'Jelaf respondió: '.mb_substr((string) ($j['Message'] ?? $j['Mensaje'] ?? ''), 0, 200);
        }
        $v = $j;
        foreach (explode('.', self::ITEMS[$code]['rows']) as $k) {
            $v = is_array($v) ? ($v[$k] ?? null) : null;
        }
        if (is_string($v)) {
            $v = json_decode($v, true, 32);
        }
        if ($v === null || $v === []) {
            return [];
        }
        if (! is_array($v) || ! array_is_list($v)) {
            return 'forma inesperada';
        }
        $out = [];
        foreach ($v as $r) {
            if (! is_array($r)) {
                return 'fila inesperada';
            }
            $row = [];
            foreach ($r as $k => $x) {
                if (is_string($k) && preg_match('/^[A-Za-z0-9_]{1,40}$/', $k) && (is_scalar($x) || $x === null)) {
                    $row[$k] = is_string($x) ? mb_substr(strip_tags($x), 0, 300) : $x;
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    /** One day of one report from the PC: status ok (data = Jelaf's JSON answer, base64) | error. Returns the run id. */
    public static function store(object $bridge, string $code, string $day, string $status, ?string $message, ?string $data, ?string $pc): int
    {
        $n = 0;
        $rows = null;
        if ($status === 'ok') {
            $raw = base64_decode((string) $data, true);
            $rows = $raw === false ? 'no llegó completo' : self::rows($code, $raw);
            if (is_string($rows)) {
                [$status, $message] = ['error', $rows];
            } else {
                $n = count($rows);
                $dir = JelafSync::archiveDir(self::folder($code));
                @mkdir($dir, 0775, true);
                file_put_contents("$dir/$code $day.json", json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                $status = $n ? 'ok' : 'nodata';
                if ($code === 'LIQGEN' && $n) {
                    try {
                        $imp = self::liquidation((int) $bridge->company_id, $rows, $day);
                        $message = "Ventas por punto de venta: {$imp->rows_new} nuevas, {$imp->rows_updated} cambiadas, {$imp->rows_same} iguales";
                    } catch (\Throwable $e) {
                        $message = 'No entró a Ventas por punto de venta: '.mb_substr($e->getMessage(), 0, 200);
                    }
                }
                if ($code === 'VENTAWEB' && $n) {
                    try {
                        $imp = TransportPassengers::importBridgeRows((int) $bridge->company_id, $rows, "VENTAWEB $day");
                        $message = "Ventas por internet: {$imp['new']} nuevas de {$imp['rows']}";
                    } catch (\Throwable $e) {
                        $message = 'No entró a Ventas por internet: '.mb_substr($e->getMessage(), 0, 200);
                    }
                }
            }
        }
        DB::table('transport_jelaf_bridges')->where('id', $bridge->id)->update(['last_seen_at' => now(), 'last_pc' => $pc ? mb_substr($pc, 0, 60) : null]);
        $res = $status === 'ok' ? "ok ($n filas)" : ($status === 'nodata' ? 'sin datos' : 'error: '.mb_substr((string) $message, 0, 300));

        return DB::table('transport_jelaf_runs')->insertGetId([
            'company_id' => $bridge->company_id, 'report' => "bridge:$code", 'date_from' => $day, 'date_to' => $day, 'trigger' => 'bridge',
            'status' => $status === 'error' ? 'failed' : $status, 'files' => $status === 'ok' ? 1 : 0, 'rows' => $n,
            'summary' => json_encode([$day => $res], JSON_UNESCAPED_UNICODE), 'message' => $status === 'error' ? mb_substr((string) $message, 0, 1000) : (trim(($pc ? "PC $pc. " : '').(string) $message) ?: null),
            'started_at' => now(), 'finished_at' => now(),
        ]);
    }

    /** LIQGEN rows -> AuraSoftLiquidation (the sheet: header row + one row per cashier, by header name). */
    public static function liquidation(int $cid, array $rows, string $day): object
    {
        $data = [array_values(self::LIQGEN_HEADERS)];
        foreach ($rows as $r) {
            $data[] = array_map(fn ($k) => $r[$k] ?? null, array_keys(self::LIQGEN_HEADERS));
        }

        return \App\Support\AuraSoftLiquidation::runRows($cid, $data, "Puente Jelaf - Liquidación General $day");
    }

    /** Puts every LIQGEN day already in the archive through liquidation() (after the deploy of 2026-12-16). Returns the days. */
    public static function replayLiquidations(int $cid): int
    {
        $n = 0;
        foreach (glob(JelafSync::archiveDir(self::folder('LIQGEN')).'/LIQGEN *.json') ?: [] as $f) {
            $rows = json_decode((string) file_get_contents($f), true);
            if (is_array($rows) && $rows && preg_match('/(\d{4}-\d\d-\d\d)\.json$/', $f, $m)) {
                self::liquidation($cid, $rows, $m[1]);
                $n++;
            }
        }

        return $n;
    }

    /**
     * Every VENTAWEB day already in the archive -> transport_online_sales (2026-12-21: until then the days were only kept as
     * files), then the passengers get their phones (TransportPassengers::rebuild with phones). Repeatable: rows never double.
     *
     * @return array{days:int, rows:int, new:int}
     */
    public static function replayWebSales(int $cid): array
    {
        $days = $rows = $new = 0;
        foreach (glob(JelafSync::archiveDir(self::folder('VENTAWEB')).'/VENTAWEB *.json') ?: [] as $f) {
            $data = json_decode((string) file_get_contents($f), true);
            if (is_array($data) && $data && preg_match('/(\d{4}-\d\d-\d\d)\.json$/', $f, $m)) {
                $imp = TransportPassengers::importBridgeRows($cid, $data, "VENTAWEB {$m[1]}");
                $days++;
                $rows += $imp['rows'];
                $new += $imp['new'];
            }
        }
        if ($new) {
            TransportPassengers::rebuild($cid, true);
        }

        return ['days' => $days, 'rows' => $rows, 'new' => $new];
    }

    /** The file of a bridge run, if still on disk. */
    public static function file(object $r): ?string
    {
        $code = self::code((string) $r->report);
        $f = $code ? JelafSync::archiveDir(self::folder($code))."/$code ".substr((string) $r->date_from, 0, 10).'.json' : null;

        return $f && is_file($f) ? $f : null;
    }
}
