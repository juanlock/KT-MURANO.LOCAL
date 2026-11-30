<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlsDate;

/**
 * Integración -> Combustible Repsol (2026-11-30): reads Repsol's fleet card "Reporte Consumo Tarjeta" Excel (sheet
 * "Datos", a header row with "Nota de Despacho"), keeps the file privately and records one transport_fuel_loads row per
 * load. A load is identified by its dispatch note: a later file that repeats it only refreshes the invoice and billing
 * status ("updated"), never duplicates it. Afterwards the loads are shared among the departures (TransportFuel::allocate).
 */
class RepsolFuelImport
{
    /** Our field => the Repsol header (lower case, no accents). */
    private const HEADERS = [
        'date' => 'fecha', 'time' => 'hora', 'station_type' => 'tipo estacion', 'city' => 'ciudad', 'station' => 'estacion',
        'card' => 'n° tarjeta vale', 'plate' => 'placa', 'product' => 'producto', 'unit' => 'unidad de medida', 'gallons' => 'cantidad',
        'unit_price' => 'precio unitario (s/)', 'amount' => 'importe total (s/)', 'dispatch_note' => 'nota de despacho',
        'invoice' => 'factura asociada', 'driver' => 'conductor', 'cost_center' => 'centro costo', 'odometer' => 'kilometraje',
        'channel' => 'medio consumo', 'billing_status' => 'estado facturacion', 'seller' => 'vendedor', 'identification' => 'medio de identificacion',
    ];

    private const REQUIRED = ['date', 'plate', 'gallons', 'amount', 'dispatch_note'];

    public static function run(int $companyId, UploadedFile $file, ?int $userId): object
    {
        $parsed = self::parse($file->getRealPath());
        if (! $parsed['rows']) {
            throw new \RuntimeException(__('No fuel loads were found in the file. Is it Repsol\'s "Reporte Consumo Tarjeta"?'));
        }
        $sha = hash_file('sha256', $file->getRealPath());
        $path = CompanyFiles::putUpload($companyId, 'transport/fuel', $file, true);
        $plates = DB::table('vehicles')->where('company_id', $companyId)->whereNull('deleted_at')->whereNotNull('plate_number')->where('plate_number', '!=', '')
            ->get(['id', 'plate_number'])->mapWithKeys(fn ($v) => [AuraSoftImport::plateKey($v->plate_number) => (int) $v->id]);

        $import = DB::transaction(function () use ($companyId, $file, $userId, $parsed, $sha, $path, $plates) {
            $now = now();
            $importId = DB::table('transport_fuel_imports')->insertGetId([
                'company_id' => $companyId, 'file' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 250), 'sha256' => $sha,
                'period_from' => $parsed['from'], 'period_to' => $parsed['to'], 'skipped' => json_encode($parsed['skipped'], JSON_UNESCAPED_UNICODE),
                'rows_skipped' => count($parsed['skipped']), 'created_by' => $userId, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $existing = DB::table('transport_fuel_loads')->where('company_id', $companyId)
                ->whereIn('dispatch_note', array_column($parsed['rows'], 'dispatch_note'))->get(['id', 'dispatch_note', 'invoice', 'billing_status', 'amount', 'gallons'])
                ->keyBy('dispatch_note');
            $new = $updated = $same = 0;
            $gal = $amt = 0.0;
            foreach (array_chunk($parsed['rows'], 300) as $chunk) {
                $insert = [];
                foreach ($chunk as $r) {
                    $gal += $r['gallons'];
                    $amt += $r['amount'];
                    $old = $existing[$r['dispatch_note']] ?? null;
                    if ($old) {
                        $changes = array_filter([
                            'invoice' => $r['invoice'] !== (string) $old->invoice ? $r['invoice'] : null,
                            'billing_status' => $r['billing_status'] !== (string) $old->billing_status ? $r['billing_status'] : null,
                            'amount' => abs($r['amount'] - (float) $old->amount) > 0.004 ? $r['amount'] : null,
                            'gallons' => abs($r['gallons'] - (float) $old->gallons) > 0.0004 ? $r['gallons'] : null,
                        ], fn ($v) => $v !== null);
                        if ($changes) {
                            DB::table('transport_fuel_loads')->where('id', $old->id)->update($changes + ['updated_at' => $now]);
                            $updated++;
                        } else {
                            $same++;
                        }

                        continue;
                    }
                    $insert[] = $r + ['company_id' => $companyId, 'import_id' => $importId, 'vehicle_id' => $plates[AuraSoftImport::plateKey($r['plate'])] ?? null,
                        'created_at' => $now, 'updated_at' => $now];
                    $existing[$r['dispatch_note']] = (object) ['id' => 0, 'invoice' => $r['invoice'], 'billing_status' => $r['billing_status'], 'amount' => $r['amount'], 'gallons' => $r['gallons']];
                    $new++;
                }
                if ($insert) {
                    DB::table('transport_fuel_loads')->insert($insert);
                }
            }
            DB::table('transport_fuel_imports')->where('id', $importId)->update([
                'rows_total' => count($parsed['rows']), 'rows_new' => $new, 'rows_updated' => $updated, 'rows_same' => $same,
                'gallons' => round($gal, 3), 'amount' => round($amt, 2),
            ]);

            return DB::table('transport_fuel_imports')->where('id', $importId)->first();
        });
        $import->allocation = TransportFuel::allocate($companyId);

        return $import;
    }

    /** Removes an upload and the loads it brought first (uploading another file that has them brings them back). */
    public static function remove(int $companyId, int $importId): void
    {
        DB::transaction(function () use ($companyId, $importId) {
            DB::table('transport_fuel_loads')->where('company_id', $companyId)->where('import_id', $importId)->delete();
            DB::table('transport_fuel_imports')->where('company_id', $companyId)->where('id', $importId)->delete();
        });
        TransportFuel::allocate($companyId);
    }

    /** Re-links loads to the buses (a bus added later in Fleet with its plate). */
    public static function relinkPlates(int $companyId): int
    {
        $n = 0;
        $plates = DB::table('vehicles')->where('company_id', $companyId)->whereNull('deleted_at')->whereNotNull('plate_number')
            ->get(['id', 'plate_number'])->mapWithKeys(fn ($v) => [AuraSoftImport::plateKey($v->plate_number) => (int) $v->id]);
        foreach (DB::table('transport_fuel_loads')->where('company_id', $companyId)->select('plate')->distinct()->pluck('plate') as $p) {
            $n += DB::table('transport_fuel_loads')->where('company_id', $companyId)->where('plate', $p)
                ->update(['vehicle_id' => $plates[AuraSoftImport::plateKey($p)] ?? null]);
        }

        return $n;
    }

    /** {rows: [...], from, to, skipped: [{row, reason}]} */
    public static function parse(string $path): array
    {
        $sheet = IOFactory::load($path)->getSheet(0);
        $data = $sheet->toArray(null, false, false, false);
        $norm = fn ($s) => trim(preg_replace('/\s+/', ' ', mb_strtolower(strtr((string) $s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']))));
        $headerRow = null;
        $col = [];
        foreach ($data as $i => $row) {
            $cells = array_map($norm, $row);
            if (in_array('nota de despacho', $cells, true) && in_array('placa', $cells, true)) {
                $headerRow = $i;
                foreach (self::HEADERS as $field => $h) {
                    $idx = array_search($h, $cells, true);
                    if ($idx !== false) {
                        $col[$field] = $idx;
                    }
                }
                break;
            }
            if ($i > 30) {
                break;
            }
        }
        if ($headerRow === null || array_diff(self::REQUIRED, array_keys($col))) {
            throw new \RuntimeException(__('This is not Repsol\'s "Reporte Consumo Tarjeta": the columns Fecha, Placa, Cantidad, Importe Total and Nota de Despacho were not found.'));
        }
        $num = fn ($v) => is_numeric($v) ? (float) $v : (float) str_replace([',', ' '], ['', ''], (string) $v);
        $txt = fn ($r, $f) => isset($col[$f]) ? mb_substr(trim((string) ($r[$col[$f]] ?? '')), 0, 120) : '';
        $rows = $skipped = [];
        $from = $to = null;
        foreach (array_slice($data, $headerRow + 1, null, true) as $i => $r) {
            $note = $txt($r, 'dispatch_note');
            $rawDate = $r[$col['date']] ?? null;
            if ($note === '' && ($rawDate === null || $rawDate === '')) {
                continue;
            }
            $date = null;
            if (is_numeric($rawDate)) {
                $date = XlsDate::excelToDateTimeObject((float) $rawDate)->format('Y-m-d');
            } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})#', trim((string) $rawDate), $m)) {
                $date = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            }
            $rawTime = $r[$col['time'] ?? -1] ?? '';
            $time = is_numeric($rawTime) ? XlsDate::excelToDateTimeObject((float) $rawTime)->format('H:i')
                : (preg_match('/^(\d{1,2}):(\d{2})/', trim((string) $rawTime), $t) ? sprintf('%02d:%02d', $t[1], $t[2]) : '00:00');
            $plate = mb_strtoupper(preg_replace('/\s+/', '', $txt($r, 'plate')));
            if (! $date || $note === '' || $plate === '') {
                $skipped[] = ['row' => $i + 1, 'reason' => ! $date ? 'fecha' : ($note === '' ? 'nota de despacho' : 'placa')];

                continue;
            }
            $odo = isset($col['odometer']) ? $num($r[$col['odometer']] ?? '') : 0;
            $rows[] = [
                'dispatch_note' => mb_substr($note, 0, 40), 'loaded_at' => "$date $time:00",
                'station_type' => $txt($r, 'station_type') ?: null, 'city' => $txt($r, 'city') ?: null, 'station' => $txt($r, 'station') ?: null,
                'card' => $txt($r, 'card') ?: null, 'plate' => mb_substr($plate, 0, 20), 'product' => $txt($r, 'product') ?: null, 'unit' => $txt($r, 'unit') ?: null,
                'gallons' => round($num($r[$col['gallons']] ?? 0), 3), 'unit_price' => isset($col['unit_price']) ? round($num($r[$col['unit_price']] ?? 0), 3) : 0,
                'amount' => round($num($r[$col['amount']] ?? 0), 2), 'invoice' => $txt($r, 'invoice') ?: null, 'driver' => $txt($r, 'driver') ?: null,
                'cost_center' => $txt($r, 'cost_center') ?: null, 'odometer' => $odo > 1 ? $odo : null, 'channel' => $txt($r, 'channel') ?: null,
                'billing_status' => $txt($r, 'billing_status') ?: null, 'seller' => $txt($r, 'seller') ?: null, 'identification' => $txt($r, 'identification') ?: null,
            ];
            $from = $from === null || $date < $from ? $date : $from;
            $to = $to === null || $date > $to ? $date : $to;
        }
        // The same note twice in one file: the last one counts.
        $rows = array_values(array_column($rows, null, 'dispatch_note'));

        return ['rows' => $rows, 'from' => $from, 'to' => $to, 'skipped' => $skipped];
    }
}
