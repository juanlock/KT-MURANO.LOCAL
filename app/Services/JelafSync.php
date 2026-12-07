<?php

namespace App\Services;

use App\Support\AuraSoftImport;
use App\Support\AuraSoftPassengers;
use App\Support\JelafClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Jelaf automático (2026-11-26, Turismo Cautivo; Julio's data): the reports Murano imports from Jelaf / AuraSoft, run by the
 * 22:00 scheduler and from Integración -> Jelaf automático at any moment. Every run is a transport_jelaf_runs row.
 *  - production: "Reporte producción por bus" (resumido F1, every company) of the range, imported with AuraSoftImport;
 *  - boarding:   "Control de Embarque" Resumen + Detalle of each travel day (one file per day and report), the Detalle
 *                imported into transport_boardings (a day's import replaces that day).
 * Each downloaded file is kept: KT-TOOLS/files/turismo/JELAF_INTEGRACION on a PC, storage/app/jelaf/archive on the server.
 */
class JelafSync
{
    public const REPORTS = [
        'production' => ['Producción por bus', 'Una fila por salida: bus, ruta, hora, pasajes por canal, encomiendas y exceso. Llena Producción por bus, Ventas del día, Reporte de salidas y Resumen del negocio.'],
        'boarding' => ['Control de Embarque', 'Un pasajero por fila: bus y salida, asiento, vendedor, fecha y hora de venta, boleto, monto, si embarcó y dónde. Para no embarcados, ocupación real y puntos de embarque.'],
        'passengers' => ['Pasajeros (DNI y teléfono)', 'Pasajeros Frecuentes: por cada boleto el documento, nombre, teléfono y correo de quien viaja. Llena la Base de pasajeros.'],
        'ahead' => ['Pasajes vendidos por adelantado', 'El Control de Embarque de los próximos 14 días: lo vendido hasta hoy en cada salida. Llena el tablero Programación.'],
        // 2026-12-07: Jelaf Programación (another Jelaf site, another login), also at 22:00 (user: "que se actualicen a las 10pm").
        'roster' => ['Rol de salidas (tripulación)', 'Por cada salida: bus y placa, piloto, copiloto y terramoza con sus licencias, ruta, servicio, hora y hora de taller. De 7 días atrás a 14 adelante.'],
        'times' => ['Tiempos entre oficinas', 'Cuánto dura cada ruta por servicio (origen, destino, horas de viaje). Para la hora de llegada esperada.'],
    ];

    /** The tabs of Integración -> Jelaf automático (user, 2026-12-07): the reports site (AuraSoft) and Programación. */
    public const GROUPS = [
        'aurasoft' => ['AuraSoft (reportes)', ['production', 'boarding', 'passengers', 'ahead']],
        'programacion' => ['Programación', ['roster', 'times']],
    ];

    /**
     * Where each report comes from in Jelaf (user, 2026-12-05: "indica desde qué link, formulario y qué variables usas"):
     * the screen of Jelaf's Reporte Gerencial, its API (JelafClient) and the variables Murano sends. Keep in step with JelafClient.
     */
    public const SOURCES = [
        'production' => ['screen' => 'Producción por bus (Resumido, Formato 1)', 'api' => 'ProduccionParaBus/ProduccionParaBusResumenExcel',
            'vars' => ['fechaI' => 'Desde (dd/mm/aaaa)', 'fechaF' => 'Hasta (dd/mm/aaaa)', 'empresa' => 'TODOS (Codi_empresa 0)', 'suc / ptventa / cajero' => '0 = todos',
                'unidad' => 'vacío = todos los buses', 'Tip_Rpt' => '1 (resumido)', 'Formato' => 'F1']],
        'boarding' => ['screen' => 'Control de Embarque (Detalle y Resumen por punto de embarque)', 'api' => 'ControlEmbarque/ControlEmbarqueDetalleExcel + ControlEmbarque/ControlEmbarqueResumenExcelxPuntoEmbarque',
            'vars' => ['CodiEmpresa' => '1 (GUIAME SEÑOR CAUTIVO S.A.C.)', 'FechaViaje' => 'un día de viaje (dd/mm/aaaa), uno por llamada', 'OrigenBus / DestinoBus' => '0 = todos',
                'HoraViaje' => 'vacío = todas', 'CodProgramacion' => '0 = todas', 'RDRPT' => '1']],
        'passengers' => ['screen' => 'Reporte de Pasajeros Frecuentes (Formato 1, detallado)', 'api' => 'ReportePasajerosFrecuentes/pasajeros-frecuentes-excel (antes Pasaje/ListEmpresa, ListOficina, ListTipoDocumento)',
            'vars' => ['Fec_Ini' => 'Desde (dd/mm/aaaa)', 'Fec_Fin' => 'Hasta (dd/mm/aaaa)', 'TipoFec' => '1 (fecha de viaje)', 'All_Emp' => '0 = todas las empresas',
                'Org_Idx / Des_Idx / TD / Dni / Serie / Numero / Nombre' => 'vacío = sin filtro', 'Formato' => 'Formato1']],
        'ahead' => ['screen' => 'Control de Embarque (Detalle), días futuros', 'api' => 'ControlEmbarque/ControlEmbarqueDetalleExcel',
            'vars' => ['CodiEmpresa' => '1 (GUIAME SEÑOR CAUTIVO S.A.C.)', 'FechaViaje' => 'cada día desde hoy hasta 13 días adelante', 'OrigenBus / DestinoBus' => '0 = todos',
                'HoraViaje' => 'vacío = todas', 'CodProgramacion' => '0 = todas', 'RDRPT' => '1']],
        'roster' => ['screen' => 'SoftProgramación -> Reportes -> Rol de salidas diarias (usuario 359)', 'api' => 'programacion/RolDeSalidas/Listar_RolDeSalidas',
            'vars' => ['Fecha_inicio / Fecha_fin' => 'Desde / Hasta (dd/mm/aaaa)', 'chkEmpresas' => 'true (todas las empresas)',
                'Cod_empresa / sucursal / ruta / servicio' => '0 = todos', 'Cod_unidad / chofer / copiloto / ayudante / boletero' => 'vacío = todos']],
        'times' => ['screen' => 'SoftProgramación -> Configuración de Viajes -> Distancia entre ciudades (usuario 359)', 'api' => 'programacion/DistanciaCiudades/ListarTiempoOficina',
            'vars' => ['Codi_Sucursal / Codi_Ruta / Codi_Servicio' => '0 = todos (no lleva fechas)']],
    ];

    public static function companyId(): int
    {
        return (int) DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
    }

    public static function archiveDir(string $sub): string
    {
        return is_dir(base_path('KT-TOOLS/files/turismo/JELAF_INTEGRACION'))
            ? base_path('KT-TOOLS/files/turismo/JELAF_INTEGRACION/'.$sub)
            : storage_path('app/jelaf/archive/'.$sub);
    }

    /** Run one report for a date range; returns the run row. Never throws: a failure is recorded on the run. */
    public static function run(int $cid, string $report, string $from, string $to, string $trigger = 'night', ?int $userId = null, ?callable $say = null): object
    {
        // One Jelaf import at a time (2026-11-27, "Actualizar todo"): two runs with the same Jelaf user get each other's file.
        // The night waits for a manual run to end; a manual run while another is going is refused (the caller says so).
        $lock = Cache::lock('jelaf_sync_run', 1800);
        $got = false;
        try {
            $got = $trigger === 'night' ? $lock->block(900) : $lock->get();
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            $got = false;
        }
        if (! $got) {
            $busy = DB::table('transport_jelaf_runs')->where('status', 'running')->orderByDesc('id')->first();
            $msg = __('Another Jelaf import is running (:r since :t). Try again in a few minutes.',
                ['r' => self::REPORTS[$busy->report ?? ''][0] ?? 'Jelaf', 't' => $busy ? substr((string) $busy->started_at, 11, 5) : '—']);
            abort_if($trigger !== 'night', 409, $msg);

            return (object) ['status' => 'failed', 'files' => 0, 'rows' => 0, 'message' => $msg];
        }
        try {
            return self::runLocked($cid, $report, $from, $to, $trigger, $userId, $say);
        } finally {
            $lock->release();
        }
    }

    private static function runLocked(int $cid, string $report, string $from, string $to, string $trigger, ?int $userId, ?callable $say): object
    {
        $say ??= fn ($m) => null;
        $id = DB::table('transport_jelaf_runs')->insertGetId(['company_id' => $cid, 'report' => $report, 'date_from' => $from, 'date_to' => $to,
            'trigger' => $trigger, 'status' => 'running', 'user_id' => $userId, 'started_at' => now()]);
        $done = function (string $status, int $files, int $rows, array $summary = [], ?string $msg = null) use ($id) {
            DB::table('transport_jelaf_runs')->where('id', $id)->update(['status' => $status, 'files' => $files, 'rows' => $rows,
                'summary' => json_encode($summary, JSON_UNESCAPED_UNICODE), 'message' => $msg, 'finished_at' => now()]);

            return DB::table('transport_jelaf_runs')->find($id);
        };
        try {
            // Jelaf Programación (2026-12-07): its own site and login, read only.
            if ($report === 'roster') {
                $prog = \App\Support\JelafProgClient::fromEnvFile();
                $prog->login();
                $rows = $prog->roster($from, $to);
                $dir = self::archiveDir('08 Programacion/Rol de salidas--AUTOMATICO');
                @mkdir($dir, 0775, true);
                file_put_contents("$dir/RolDeSalidas $from"."_$to (bajado ".now()->format('Y-m-d H-i').').json', json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
                if (! $rows) {
                    return $done('nodata', 1, 0, [], 'Jelaf: no hay salidas en el período.');
                }
                $sum = self::importRoster($cid, $from, $to, $rows);
                $say("roster $from..$to: {$sum['departures']} departures (new {$sum['new']}, changed {$sum['changed']}, removed {$sum['removed']}), {$sum['no_driver']} without pilot");

                return $done('ok', 1, $sum['departures'], $sum);
            }
            if ($report === 'times') {
                $prog = \App\Support\JelafProgClient::fromEnvFile();
                $prog->login();
                $rows = $prog->travelTimes();
                if (! $rows) {
                    return $done('nodata', 0, 0, [], 'Jelaf: no hay tiempos.');
                }
                $sum = self::importTravelTimes($cid, $rows);
                $say("times: {$sum['routes']} routes (new {$sum['new']}, changed {$sum['changed']})");

                return $done('ok', 0, $sum['routes'], $sum);
            }
            $client = JelafClient::fromEnvFile();
            $client->login();
            if ($report === 'production') {
                $dir = self::archiveDir('01 Produccion por Bus/Nocturno');
                $file = $dir.'/ProduccionParaBus '.$from.'_'.$to.' resumido F1 (bajado '.now()->format('Y-m-d H-i').').xlsx';
                if (! $client->productionPerBus($from, $to, $file)) {
                    return $done('nodata', 0, 0, [], 'Jelaf: no hay datos en el período.');
                }
                $copy = storage_path('app/jelaf/'.basename($file));
                @mkdir(dirname($copy), 0775, true);
                copy($file, $copy);
                $imp = AuraSoftImport::run($cid, new UploadedFile($copy, basename($file), null, null, true), $userId);
                @unlink($copy);
                $say("production $from..$to: {$imp->rows_total} rows (new {$imp->rows_new}, changed {$imp->rows_updated}, same {$imp->rows_same})");

                return $done('ok', 1, (int) $imp->rows_total, ['import_id' => $imp->id, 'new' => $imp->rows_new, 'changed' => $imp->rows_updated,
                    'same' => $imp->rows_same, 'skipped' => $imp->rows_skipped]);
            }
            if ($report === 'boarding') {
                $files = $rows = 0;
                $sum = ['days' => 0, 'boarded' => 0, 'no_show' => 0, 'amount' => 0.0, 'departures' => 0];
                for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
                    $day = date('Y-m-d', $d);
                    $res = self::boardingDay($client, $cid, $day, true);
                    $files += $res['files'];
                    $rows += $res['rows'];
                    foreach (['boarded', 'no_show', 'amount', 'departures'] as $k) {
                        $sum[$k] += $res[$k];
                    }
                    $sum['days']++;
                    $say("boarding $day: {$res['rows']} tickets, {$res['no_show']} not boarded");
                    if ($d < strtotime($to)) {
                        sleep(3);
                    }
                }
                $sum['amount'] = round($sum['amount'], 2);
                // The passengers follow the re-imported days (their tickets came back without the link).
                $p = TransportPassengers::rebuild($cid);
                $sum['tickets_linked'] = $p['tickets_linked'];
                $say("passengers: {$p['tickets_linked']} of {$p['tickets']} tickets linked, online sales {$p['online_linked']} of {$p['online']}");

                return $done($rows ? 'ok' : 'nodata', $files, $rows, $sum);
            }

            // The travellers' documents (2026-11-26): Pasajeros Frecuentes of the range (DNI, phone, email per ticket), one file.
            if ($report === 'passengers') {
                // The folder of what Murano downloads by itself ends in --AUTOMATICO (user, 2026-12-02), apart from the files people download by hand.
                $dir = self::archiveDir('05 Pasajeros Frecuentes/Nocturno--AUTOMATICO');
                $file = "$dir/PasajerosFrecuentes $from"."_$to (bajado ".now()->format('Y-m-d H-i').').xlsx';
                if (! $client->frequentPassengers($from, $to, $file)) {
                    return $done('nodata', 0, 0, [], 'Jelaf: no hay datos en el período.');
                }
                $imp = TransportPassengers::importFrequentFile($cid, $file);
                $say("passengers $from..$to: {$imp['rows']} tickets with their document (new {$imp['new']})");

                return $done('ok', 1, $imp['rows'], $imp);
            }
            // Seats sold ahead (2026-11-26, the Programación board): the Detalle of the next days, what is sold so far.
            if ($report === 'ahead') {
                $dir = self::archiveDir('06 Control de Embarque/Descargado_Jelaf_ControlEmbarqueDetalle');
                $files = $rows = 0;
                $sum = ['days' => 0, 'tickets' => 0, 'departures' => 0];
                for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
                    $day = date('Y-m-d', $d);
                    $file = "$dir/ControlEmbarqueDetalle_NombrePasajero-$day.xlsx";
                    [$got, $res] = self::detalleDay($client, $cid, $day, $file, $say);
                    $files += $got;
                    $rows += $res['rows'];
                    $sum['tickets'] += $res['rows'];
                    $sum['departures'] += $res['departures'];
                    $sum['days']++;
                    $say("ahead $day: {$res['rows']} tickets sold so far on {$res['departures']} departures");
                    if ($d < strtotime($to)) {
                        sleep(3);
                    }
                }
                Cache::forget("transport_programming_curve_$cid");

                return $done($rows ? 'ok' : 'nodata', $files, $rows, $sum);
            }

            return $done('failed', 0, 0, [], "Unknown report $report");
        } catch (Throwable $e) {
            report($e);

            return $done('failed', 0, 0, [], mb_substr($e->getMessage(), 0, 500));
        }
    }

    /**
     * Rol de salidas into transport_jelaf_roster (2026-12-07): one row per Jelaf programación, updated in place; a departure of
     * the range that Jelaf no longer lists (cancelled) is removed. "NINGUNO" / "00000" = nobody assigned (null).
     */
    public static function importRoster(int $cid, string $from, string $to, array $rows): array
    {
        $who = fn ($code, $name) => (trim((string) $code) === '' || trim((string) $code) === '00000' || str_starts_with(trim((string) $name), 'NINGUNO')) ? null : trim((string) $name);
        $code = fn ($c) => (trim((string) $c) === '' || trim((string) $c) === '00000') ? null : trim((string) $c);
        $s = fn ($v, $n) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $n);
        $sum = ['departures' => 0, 'new' => 0, 'changed' => 0, 'same' => 0, 'removed' => 0, 'no_driver' => 0, 'no_hostess' => 0, 'buses' => 0];
        $seen = [];
        $buses = [];
        $now = now();
        DB::transaction(function () use ($cid, $from, $to, $rows, $who, $code, $s, &$sum, &$seen, &$buses, $now) {
            $old = DB::table('transport_jelaf_roster')->where('company_id', $cid)->whereBetween('travel_date', [$from, $to])->get()->keyBy('programacion');
            foreach ($rows as $r) {
                $prog = (int) ($r['CODI_PROGRAMACION'] ?? 0);
                $date = self::dmy($r['FECHA'] ?? null);
                if (! $prog || ! $date || isset($seen[$prog])) {
                    continue;
                }
                $seen[$prog] = true;
                $driver = $who($r['CODI_CHOFER'] ?? null, $r['CHOFER'] ?? null);
                $hostess = $who($r['CODI_TERRAMOZA'] ?? null, $r['TERRAMOZA'] ?? null);
                $copilot = $who($r['CODI_COPILOTO'] ?? null, $r['COPILOTO'] ?? null);
                $copilot2 = $who($r['CODI_COPILOTO2'] ?? null, $r['COPILOTO2'] ?? null);
                $row = ['travel_date' => $date, 'travel_time' => self::hm($r['HORA'] ?? null), 'workshop_time' => self::hm($r['TALLER'] ?? null),
                    'jelaf_company' => (int) ($r['CODI_EMPRESA'] ?? 0) ?: null, 'origin' => $s($r['SUCURSAL'] ?? '', 60), 'destination' => $s($r['RUTA'] ?? '', 60),
                    'point_of_sale' => $s($r['PTOVENTA'] ?? '', 60), 'service' => $s($r['SERVICIO'] ?? '', 40),
                    'bus_code' => $code($r['CODI_BUS'] ?? null), 'bus_internal' => $code($r['CODIGO_INTERNO'] ?? null), 'plate' => $s($r['PLACA'] ?? '', 12),
                    'driver_code' => $driver ? $code($r['CODI_CHOFER']) : null, 'driver' => $driver ? mb_substr($driver, 0, 120) : null,
                    'driver_license' => $driver ? $s($r['CHOFER_LIC'] ?? '', 20) : null,
                    'copilot_code' => $copilot ? $code($r['CODI_COPILOTO']) : null, 'copilot' => $copilot ? mb_substr($copilot, 0, 120) : null,
                    'copilot_license' => $copilot ? $s($r['COPILOTO_LIC'] ?? '', 20) : null,
                    'copilot2_code' => $copilot2 ? $code($r['CODI_COPILOTO2']) : null, 'copilot2' => $copilot2 ? mb_substr($copilot2, 0, 120) : null,
                    'hostess_code' => $hostess ? $code($r['CODI_TERRAMOZA']) : null, 'hostess' => $hostess ? mb_substr($hostess, 0, 120) : null];
                $sum['departures']++;
                $sum['no_driver'] += $driver ? 0 : 1;
                $sum['no_hostess'] += $hostess ? 0 : 1;
                if ($row['plate']) {
                    $buses[$row['plate']] = true;
                }
                $prev = $old[$prog] ?? null;
                if (! $prev) {
                    DB::table('transport_jelaf_roster')->insert($row + ['company_id' => $cid, 'programacion' => $prog, 'created_at' => $now, 'updated_at' => $now]);
                    $sum['new']++;
                } elseif (array_diff_assoc(array_map('strval', $row), array_map('strval', array_intersect_key((array) $prev, $row)))) {
                    DB::table('transport_jelaf_roster')->where('id', $prev->id)->update($row + ['updated_at' => $now]);
                    $sum['changed']++;
                } else {
                    $sum['same']++;
                }
            }
            $gone = $old->keys()->diff(array_keys($seen))->all();
            if ($gone) {
                $sum['removed'] = DB::table('transport_jelaf_roster')->where('company_id', $cid)->whereIn('programacion', $gone)->delete();
            }
        });
        $sum['buses'] = count($buses);

        return $sum;
    }

    /** Tiempos entre oficinas into transport_jelaf_travel_times, by Jelaf's code; "14:00" = 840 minutes. */
    public static function importTravelTimes(int $cid, array $rows): array
    {
        $sum = ['routes' => 0, 'new' => 0, 'changed' => 0, 'same' => 0];
        $now = now();
        foreach ($rows as $r) {
            $code = trim((string) ($r['Codi_tiempo'] ?? ''));
            if ($code === '') {
                continue;
            }
            $min = preg_match('/^(\d{1,3}):(\d{2})/', trim((string) ($r['Tiempo'] ?? '')), $m) ? (int) $m[1] * 60 + (int) $m[2] : null;
            $row = ['origin' => mb_substr(trim((string) ($r['Origen'] ?? '')), 0, 60) ?: null, 'destination' => mb_substr(trim((string) ($r['Destino'] ?? '')), 0, 60) ?: null,
                'service' => mb_substr(trim((string) ($r['Servicio'] ?? '')), 0, 40) ?: null, 'minutes' => $min];
            $prev = DB::table('transport_jelaf_travel_times')->where('company_id', $cid)->where('jelaf_code', $code)->first();
            $sum['routes']++;
            if (! $prev) {
                DB::table('transport_jelaf_travel_times')->insert($row + ['company_id' => $cid, 'jelaf_code' => $code, 'created_at' => $now, 'updated_at' => $now]);
                $sum['new']++;
            } elseif (array_diff_assoc(array_map('strval', $row), array_map('strval', array_intersect_key((array) $prev, $row)))) {
                DB::table('transport_jelaf_travel_times')->where('id', $prev->id)->update($row + ['updated_at' => $now]);
                $sum['changed']++;
            } else {
                $sum['same']++;
            }
        }

        return $sum;
    }

    /** Download (always again: a recent day changes) both Control de Embarque files of a day and import the Detalle. */
    public static function boardingDay(JelafClient $client, int $cid, string $day, bool $fresh): array
    {
        $dirR = self::archiveDir('06 Control de Embarque/Descargado_Jelaf_ControlEmbarqueResumen');
        $dirD = self::archiveDir('06 Control de Embarque/Descargado_Jelaf_ControlEmbarqueDetalle');
        $fileR = "$dirR/ControlEmbarqueResumen_PuntoEmbarque-$day.xlsx";
        $fileD = "$dirD/ControlEmbarqueDetalle_NombrePasajero-$day.xlsx";
        $files = 0;
        if ($fresh || ! is_file($fileR)) {
            $client->boarding('resumen', $day, $fileR) && $files++;
            sleep(2);
        }
        if (! $fresh && is_file($fileD)) {
            return ['files' => $files] + self::importBoardingFile($cid, $fileD, $day);
        }
        [$got, $res] = self::detalleDay($client, $cid, $day, $fileD);

        return ['files' => $files + $got] + $res + ['boarded' => 0, 'no_show' => 0, 'amount' => 0.0];
    }

    /**
     * Download a day's Detalle and import it; when Jelaf hands the file of another day (another import with the same user at
     * the same time), wait and ask again once; still wrong = that day is left as it was. Returns [files downloaded, result].
     */
    private static function detalleDay(JelafClient $client, int $cid, string $day, string $file, ?callable $say = null): array
    {
        $empty = ['rows' => 0, 'departures' => 0];
        for ($try = 1; $try <= 2; $try++) {
            $got = $client->boarding('detalle', $day, $file) ? 1 : 0;
            if (! is_file($file)) {
                return [$got, $empty];
            }
            try {
                return [$got, self::importBoardingFile($cid, $file, $day)];
            } catch (\RuntimeException $e) {
                $say && $say("$day: ".$e->getMessage().($try === 1 ? ' Asking again.' : ' Day left as it was.'));
                $try === 1 && sleep(8);
            }
        }

        return [0, $empty];
    }

    private static function plateKey(?string $p): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $p));
    }

    private static function dmy(?string $d): ?string
    {
        return preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', trim((string) $d), $m) ? "$m[3]-$m[2]-$m[1]" : null;
    }

    private static function hm(?string $t): ?string
    {
        $t = strtoupper(trim((string) $t));
        if (! preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?\s*(AM|PM)?$/', $t, $m)) {
            return null;
        }
        $h = (int) $m[1];
        if (($m[4] ?? '') === 'PM' && $h < 12) {
            $h += 12;
        } elseif (($m[4] ?? '') === 'AM' && $h === 12) {
            $h = 0;
        }

        return sprintf('%02d:%02d:%02d', $h, (int) $m[2], (int) ($m[3] ?? 0));
    }

    /** Import one "Control de Embarque - Detallado" file: replaces that travel day. */
    public static function importBoardingFile(int $cid, string $file, string $day): array
    {
        // Free the workbook at once: a year of files in one run ran out of memory (2026-11-26).
        $book = IOFactory::createReaderForFile($file)->setReadDataOnly(true)->load($file);
        $rows = $book->getActiveSheet()->toArray(null, false, true, false);
        $book->disconnectWorksheets();
        unset($book);
        gc_collect_cycles();
        // The file must be the day asked for (2026-11-26: two imports with the same Jelaf user at once got each other's file;
        // the "27-11" one held 03-12): otherwise nothing of that day is touched.
        foreach (array_slice($rows, 0, 12) as $r) {
            $line = implode(' ', array_map(fn ($x) => (string) $x, $r));
            if (preg_match('#DEL:\s*(\d{2}/\d{2}/\d{4})#', $line, $m)) {
                if (self::dmy($m[1]) !== $day) {
                    throw new \RuntimeException("Jelaf gave the file of {$m[1]} instead of $day.");
                }
                break;
            }
        }
        $h = null;
        $out = [];
        $plates = DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')->get(['id', 'plate_number'])
            ->mapWithKeys(fn ($v) => [self::plateKey($v->plate_number) => $v->id]);
        foreach ($rows as $r) {
            $c = array_map(fn ($x) => $x === null ? '' : trim((string) $x), $r);
            if ($h === null) {
                if (in_array('PROGRAMACION', $c, true) && in_array('BOLETO', $c, true)) {
                    $h = array_flip($c);
                }
                continue;
            }
            if (! is_numeric($c[$h['ITEM'] ?? 0] ?? '') || ($c[$h['BOLETO']] ?? '') === '') {
                continue;
            }
            $g = fn ($k) => $c[$h[$k] ?? -1] ?? '';
            $sold = self::dmy($g('FECHA VTA'));
            $soldT = self::hm($g('HORA VTA'));
            $out[] = [
                'company_id' => $cid, 'travel_date' => self::dmy($g('FECHA')) ?: $day, 'programacion' => (int) $g('PROGRAMACION') ?: null,
                'departure_time' => self::hm($g('HORA')), 'origin' => mb_substr($g('ORIGEN'), 0, 40), 'destination' => mb_substr($g('DESTINO'), 0, 40),
                'plate' => mb_substr($g('PLACA'), 0, 20), 'vehicle_id' => $plates[self::plateKey($g('PLACA'))] ?? null, 'trip_id' => null,
                'seat' => mb_substr($g('ASIENTO'), 0, 10), 'passenger' => mb_substr($g('PASAJERO'), 0, 150),
                'name_key' => AuraSoftPassengers::nameKey($g('PASAJERO')), 'seller' => mb_substr($g('USUARIO'), 0, 80),
                'pax_origin' => mb_substr($g('ORIG.PASAJ'), 0, 40), 'pax_destination' => mb_substr($g('DEST.PASAJ'), 0, 40),
                'sold_at' => $sold ? $sold.' '.($soldT ?: '00:00:00') : null, 'ticket' => mb_substr($g('BOLETO'), 0, 30),
                'amount' => (float) str_replace(',', '', $g('MONTO')), 'boarded' => strtoupper($g('EMBARCO')) !== 'NO',
                'manifest' => mb_substr($g('MANIFIESTO'), 0, 30), 'boarding_point' => mb_substr($g('EMBARQUE'), 0, 40),
                'alighting_point' => mb_substr($g('DESEMBARQUE'), 0, 40), 'created_at' => now(),
            ];
        }
        // The Murano departure: same bus, within 90 minutes of the programmed time.
        $trips = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereDate('departure_at', $day)->get(['id', 'vehicle_id', 'departure_at']);
        foreach ($out as &$o) {
            if ($o['vehicle_id'] && $o['departure_time']) {
                $at = strtotime($day.' '.$o['departure_time']);
                $best = $trips->where('vehicle_id', $o['vehicle_id'])->sortBy(fn ($t) => abs(strtotime($t->departure_at) - $at))->first();
                if ($best && abs(strtotime($best->departure_at) - $at) <= 5400) {
                    $o['trip_id'] = $best->id;
                }
            }
        }
        unset($o);
        DB::transaction(function () use ($cid, $day, $out) {
            DB::table('transport_boardings')->where('company_id', $cid)->where('travel_date', $day)->delete();
            foreach (array_chunk($out, 500) as $chunk) {
                DB::table('transport_boardings')->insert($chunk);
            }
        });
        $c = collect($out);

        return ['rows' => $c->count(), 'boarded' => $c->where('boarded', true)->count(), 'no_show' => $c->where('boarded', false)->count(),
            'amount' => round($c->sum('amount'), 2), 'departures' => $c->pluck('programacion')->unique()->count()];
    }
}
