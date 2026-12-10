<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Loads one downloaded JelafCatalog report (one day) into transport_jelaf_items (2026-12-10). Each report has its header
 * row somewhere under a title block; a data line is one whose key column holds a document number. Grouped reports (G17
 * Reintegros) carry the branch / point of sale in their own lines above the data. Re-importing a day replaces it.
 */
class JelafCatalogImport
{
    /** Per report: key column, then which headers fill the common fields. */
    public const MAP = [
        'G07' => ['key' => 'DOCUMENTO', 'amount' => 'PRECIO', 'cashier' => 'USUARIO', 'channel' => 'TIPO', 'status' => 'TIPO OPERACION'],
        'G08' => ['key' => 'NUMERO', 'serie' => 'SERIE', 'amount' => 'TOTAL', 'branch' => 'SUCURSAL', 'point' => 'PUNTO VENTA',
            'cashier' => 'USUARIO', 'channel' => 'CANAL', 'status' => 'ESTADO', 'extra' => 'TOTAL TARJETA'],
        'G10' => ['key' => 'N° DOCUMENTO', 'amount' => 'TOTAL', 'cashier' => 'USUARIO CANCEL', 'channel' => 'TIPO PAGO', 'status' => 'F. PAGO'],
        'G12' => ['key' => 'NOTA CREDITO', 'amount' => 'TOTAL', 'status' => 'ESTADO'],
        'G17' => ['key' => 'REINTEGRO', 'amount' => 'IMPORTE', 'cashier' => 'NOMBRE USUARIO', 'channel' => 'MOTIVO NOMBRE', 'grouped' => true],
        'G18' => ['key' => 'BOLETO', 'amount' => 'PRECIO', 'branch' => 'SUCURSAL', 'point' => 'PUNTO_VENTA', 'channel' => 'TIPO', 'cashier' => 'USUARIO AUTORIZA'],
        'G21' => ['key' => 'Nº BOLETO', 'amount' => 'PREC. VTA.', 'channel' => 'MÓDULO'],
        'GX20' => ['key' => 'Nº BOLETO', 'amount' => 'PREC. VTA.', 'extra' => 'COMISIÓN'],
        'GX29' => ['key' => 'N DOC.', 'amount' => 'TOTAL', 'extra' => 'IMPORTE', 'status' => 'TIPO'],
    ];

    /** @return int lines loaded (0 = none / report not mapped) */
    public static function importFile(int $cid, string $code, string $day, string $file): int
    {
        $m = self::MAP[$code] ?? null;
        if (! $m || ! is_file($file)) {
            return 0;
        }
        $rows = IOFactory::load($file)->getActiveSheet()->toArray(null, true, true, false);
        $cols = null;
        $branch = $point = null;
        $out = [];
        foreach ($rows as $r) {
            $cells = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $r);
            $filled = array_values(array_filter($cells, fn ($v) => $v !== null && $v !== ''));
            if (! $filled) {
                continue;
            }
            if ($cols === null) {
                $up = array_map(fn ($v) => is_string($v) ? mb_strtoupper($v) : $v, $cells);
                $at = array_search(mb_strtoupper($m['key']), $up, true);
                if ($at !== false) {
                    $cols = [];
                    foreach ($cells as $i => $h) {
                        if (is_string($h) && $h !== '') {
                            $cols[mb_strtoupper($h)] = $i;
                        }
                    }
                }

                continue;
            }
            $get = fn ($h) => isset($m[$h], $cols[mb_strtoupper($m[$h])]) ? $cells[$cols[mb_strtoupper($m[$h])]] : null;
            $key = $get('key');
            $isDoc = $code === 'G08' ? is_numeric($key) : (is_string($key) && preg_match('/[A-Z0-9]{2,5}-\d{3,}/', $key));
            if (! $isDoc) {
                if (! empty($m['grouped']) && is_string($filled[0])) {
                    if (preg_match('/^SUCURSAL:\s*(.+)$/i', $filled[0], $x)) {
                        $branch = trim($x[1]);
                        $point = null;
                    } elseif (count($filled) === 1 && ! preg_match('/^(TOTAL|EMPRESA)/i', $filled[0])) {
                        $point = $filled[0];
                    }
                }

                continue;
            }
            $data = [];
            foreach ($cols as $h => $i) {
                $v = $cells[$i] ?? null;
                if ($v !== null && $v !== '') {
                    $data[$h] = $v;
                }
            }
            $num = fn ($v) => is_numeric($v) ? (float) $v : (float) str_replace(',', '', (string) $v);
            $out[] = [
                'company_id' => $cid, 'code' => $code, 'day' => $day,
                'doc' => mb_substr($code === 'G08' ? trim(($get('serie') ?? '').'-'.$key, '-') : $key, 0, 40),
                'branch' => self::cut($get('branch') ?? $branch, 60), 'point' => self::cut($get('point') ?? $point, 60),
                'channel' => self::cut($get('channel'), 60), 'cashier' => self::cut($get('cashier'), 80), 'status' => self::cut($get('status'), 30),
                'amount' => $num($get('amount')), 'extra' => $num($get('extra')),
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'created_at' => now(),
            ];
        }
        DB::transaction(function () use ($cid, $code, $day, $out) {
            DB::table('transport_jelaf_items')->where(['company_id' => $cid, 'code' => $code, 'day' => $day])->delete();
            foreach (array_chunk($out, 500) as $chunk) {
                DB::table('transport_jelaf_items')->insert($chunk);
            }
        });

        return count($out);
    }

    private static function cut($v, int $n): ?string
    {
        $v = is_string($v) ? trim($v) : ($v === null ? null : (string) $v);

        return $v === null || $v === '' ? null : mb_substr($v, 0, $n);
    }
}
