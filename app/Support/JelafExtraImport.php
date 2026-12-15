<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * The Jelaf reports that were "file only" until 2026-12-15 (user: "procede con las recomendaciones"), loaded into
 * transport_jelaf_items like the catalog (JelafCatalogImport) so the boards can read them:
 *   G02  Ventas Web (web, RedBus, Kupos)        -> Canales: Ventas por internet
 *   G03  Liquidación Detallada Excesos          -> Caja: exceso de equipaje
 *   G04E / G04X  Tarjetas (encomiendas / exceso) -> Caja: conciliación de tarjetas
 *   G09G / G09I  Informes de Caja (gastos / ingresos) -> Caja and Liquidación por bus
 *   G13  Boletos Postergados                    -> Devoluciones y cambios
 *   GX34 Liquidación de Unidades, POR BOLETO     -> Liquidación por bus
 * A file covers a range of days ($from..$to, from its name): those days of that report are replaced. A data line is one
 * whose date column holds a date; grouped reports carry the group (platform, plate) in their own lines above the data.
 * Common fields: branch, point, channel, cashier, status, amount, extra; every column also in data (JSON).
 */
class JelafExtraImport
{
    public const MAP = [
        'G02' => ['date' => 'F. VENTA', 'key' => 'N° DOCUMENTO', 'amount' => 'IMPORTE', 'group' => '/^SUCURSAL:\s*(.+)$/i', 'group_as' => 'channel'],
        'G03' => ['date' => 'FECHA', 'key' => 'NUMERO', 'serie' => 'SERIE', 'amount' => 'INGRESO', 'branch' => 'SUCURSAL', 'point' => 'PUNTO VENTA',
            'cashier' => 'USUARIO', 'channel' => 'TIPO PAGO', 'status' => 'DESCRIPCION'],
        'G04E' => ['date' => 'FECHA V.', 'key' => 'N°ENCOMIENDA', 'amount' => 'IMPORTE', 'point' => 'P. VENTA', 'cashier' => 'USUARIO',
            'channel' => 'CÓDIGO TARJETA', 'status' => 'N° OPERACION'],
        'G04X' => ['date' => 'FECHA V.', 'key' => 'N°', 'amount' => 'IMPORTE', 'point' => 'P. VENTA', 'cashier' => 'USUARIO',
            'channel' => 'CÓDIGO TARJETA', 'status' => 'N° OPERACION'],
        'G09G' => ['date' => 'FECHA', 'key' => 'N° DOCUMENTO', 'key2' => 'N° VALE', 'amount' => 'MONTO', 'point' => 'PUNTO VENTA', 'cashier' => 'USUARIO',
            'channel' => 'DETALLE DE CAJA', 'status' => 'BUS'],
        'G09I' => ['date' => 'FECHA', 'key' => 'N° DOCUMENTO', 'key2' => 'N° VALE', 'amount' => 'MONTO', 'branch' => 'AGENCIA', 'point' => 'PUNTO VENTA',
            'cashier' => 'USUARIO', 'channel' => 'TIPO INGRESO', 'status' => 'BUS'],
        'G13' => ['date' => 'F. POSTERG.', 'key' => 'BOLETO', 'amount' => 'PRECIO', 'point' => 'PUNTO VENTA', 'cashier' => 'USR. POSTERG.',
            'channel' => 'DESTINO', 'status' => 'T. DE POSTERGACIÓN'],
        // Positional: the pasaje and encomienda blocks repeat their headers (N° BOLETO, IMP. BRUT, %, IMP. NETO).
        'GX34' => ['date' => 'FECHA', 'positional' => ['FECHA', 'PSJ BOLETO', 'HORA', 'DESTINO', 'PSJ BRUTO', 'PSJ COMISION', 'PSJ NETO',
            'ENC BOLETO', 'ENC BRUTO', 'ENC IGV', 'ENC COMISION', 'ENC NETO', 'TOTAL NETO'], 'group' => '/^PLACA\s*-*>\s*(\S+)/i', 'group_as' => 'channel'],
    ];

    /** Which report codes a downloaded file feeds, by its name (null = not one of these). */
    public static function codeOf(string $name): ?string
    {
        return match (true) {
            str_starts_with($name, 'VentasWeb ') => 'G02',
            str_starts_with($name, 'Excesos ') => 'G03',
            str_starts_with($name, 'Tarjetas Encomiendas ') => 'G04E',
            str_starts_with($name, 'Tarjetas Exceso ') => 'G04X',
            (bool) preg_match('/^Gastos_Caja[ _]/', $name) => 'G09G',
            (bool) preg_match('/^Ingresos_Caja[ _]/', $name) => 'G09I',
            (bool) preg_match('/^Postergados[ _]\d{4}-\d\d-\d\d/', $name) => 'G13',
            str_starts_with($name, 'LiquidacionUnidades POR BOLETO ') => 'GX34',
            default => null,
        };
    }

    /** The days a file covers, from its name: "<from>_<to>" or one "<day>". */
    public static function span(string $name): ?array
    {
        if (preg_match('/(\d{4}-\d\d-\d\d)_(\d{4}-\d\d-\d\d)/', $name, $m)) {
            return [$m[1], $m[2]];
        }
        if (preg_match('/(\d{4}-\d\d-\d\d)/', $name, $m)) {
            return [$m[1], $m[1]];
        }

        return null;
    }

    /** Loads a file by its name (code and days from the name). @return int lines loaded (-1 = not one of these files) */
    public static function importPath(int $cid, string $file): int
    {
        $name = basename($file);
        $code = self::codeOf($name);
        $span = self::span($name);

        return $code && $span ? self::importFile($cid, $code, $span[0], $span[1], $file) : -1;
    }

    /** @return int lines loaded */
    public static function importFile(int $cid, string $code, string $from, string $to, string $file): int
    {
        $m = self::MAP[$code] ?? null;
        if (! $m || ! is_file($file)) {
            return 0;
        }
        $reader = IOFactory::createReaderForFile($file);
        $reader->setReadDataOnly(true);
        $book = $reader->load($file);
        $rows = $book->getActiveSheet()->toArray(null, false, false, false);
        $book->disconnectWorksheets();
        unset($book);
        $cols = null;
        $group = null;
        $out = [];
        $up = fn ($v) => is_string($v) ? mb_strtoupper(trim(preg_replace('/\s+/', ' ', $v))) : $v;
        foreach ($rows as $r) {
            $cells = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $r);
            $filled = array_values(array_filter($cells, fn ($v) => $v !== null && $v !== ''));
            if (! $filled) {
                continue;
            }
            if (! empty($m['group']) && is_string($filled[0]) && preg_match($m['group'], $filled[0], $g)) {
                $group = trim($g[1]);

                continue;
            }
            if ($cols === null) {
                $cols = self::header($m, array_map($up, $cells));

                continue;
            }
            $day = self::day($cells[$cols[$m['date']]] ?? null);
            if (! $day || $day < $from || $day > $to) {
                continue;
            }
            $data = [];
            foreach ($cols as $h => $i) {
                $v = $cells[$i] ?? null;
                if ($v !== null && $v !== '') {
                    // Excel date serials (G13, G04) as dd/mm/yyyy, like the other reports.
                    if (is_numeric($v) && (str_starts_with($h, 'F.') || str_starts_with($h, 'FECHA')) && $v > 30000 && $v < 80000) {
                        $v = gmdate('d/m/Y', ((int) $v - 25569) * 86400);
                    }
                    $data[$h] = $v;
                }
            }
            $get = fn ($k) => isset($m[$k], $cols[$m[$k]]) ? ($cells[$cols[$m[$k]]] ?? null) : null;
            $num = fn ($v) => is_numeric($v) ? (float) $v : (float) str_replace([',', 'S/', ' '], '', (string) $v);
            if ($code === 'GX34') {
                $p = $data['PSJ BOLETO'] ?? null;
                $doc = $p && (string) $p !== '0' ? $p : ($data['ENC BOLETO'] ?? null);
                $row = ['doc' => $doc, 'branch' => $data['DESTINO'] ?? null, 'point' => null, 'channel' => $group, 'cashier' => null,
                    'status' => $data['HORA'] ?? null, 'amount' => $num($data['TOTAL NETO'] ?? 0),
                    'extra' => $num($data['PSJ COMISION'] ?? 0) + $num($data['ENC COMISION'] ?? 0)];
            } else {
                $key = $get('key');
                if (($key === null || $key === '') && isset($m['key2'])) {
                    $key = $get('key2');
                }
                $doc = isset($m['serie']) ? trim(($get('serie') ?? '').'-'.$key, '-') : $key;
                $row = ['doc' => $doc, 'branch' => $get('branch'), 'point' => $get('point'),
                    'channel' => ($m['group_as'] ?? null) === 'channel' ? $group : $get('channel'), 'cashier' => $get('cashier'),
                    'status' => $get('status'), 'amount' => $num($get('amount')), 'extra' => 0];
            }
            if ($group && ($m['group_as'] ?? null) === 'channel') {
                $data['_GRUPO'] = $group;
            }
            $out[] = ['company_id' => $cid, 'code' => $code, 'day' => $day, 'doc' => self::cut($row['doc'], 40),
                'branch' => self::cut($row['branch'], 60), 'point' => self::cut($row['point'], 60), 'channel' => self::cut($row['channel'], 60),
                'cashier' => self::cut($row['cashier'], 80), 'status' => self::cut($row['status'], 30),
                'amount' => round($row['amount'], 2), 'extra' => round($row['extra'], 2),
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'created_at' => now()];
        }
        if ($cols === null) {
            return 0; // no header: not the expected report -- nothing is replaced
        }
        DB::transaction(function () use ($cid, $code, $from, $to, $out) {
            DB::table('transport_jelaf_items')->where(['company_id' => $cid, 'code' => $code])->whereBetween('day', [$from, $to])->delete();
            foreach (array_chunk($out, 500) as $chunk) {
                DB::table('transport_jelaf_items')->insert($chunk);
            }
        });

        return count($out);
    }

    /** Header name -> column, when this row is the header (null otherwise). */
    private static function header(array $m, array $cells): ?array
    {
        if (isset($m['positional'])) {
            $named = array_filter($cells, fn ($v) => is_string($v) && $v !== '');
            if (count($named) !== count($m['positional']) || reset($named) !== $m['date']) {
                return null;
            }

            return array_combine($m['positional'], array_keys($named));
        }
        if (! in_array(mb_strtoupper($m['date']), $cells, true) || ! in_array(mb_strtoupper($m['key']), $cells, true)) {
            return null;
        }
        $cols = [];
        foreach ($cells as $i => $h) {
            if (is_string($h) && $h !== '' && ! isset($cols[$h])) {
                $cols[$h] = $i;
            }
        }

        return $cols;
    }

    /** dd/mm/yyyy (with or without time), yyyy-mm-dd or an Excel serial -> Y-m-d. */
    public static function day($v): ?string
    {
        if (is_numeric($v) && $v > 30000 && $v < 80000) {
            return gmdate('Y-m-d', ((int) $v - 25569) * 86400);
        }
        if (is_string($v) && preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})#', $v, $x)) {
            return checkdate((int) $x[2], (int) $x[1], (int) $x[3]) ? sprintf('%04d-%02d-%02d', $x[3], $x[2], $x[1]) : null;
        }
        if (is_string($v) && preg_match('/^\d{4}-\d\d-\d\d/', $v)) {
            return substr($v, 0, 10);
        }

        return null;
    }

    private static function cut($v, int $n): ?string
    {
        $v = is_string($v) ? trim($v) : ($v === null ? null : (string) $v);

        return $v === null || $v === '' ? null : mb_substr($v, 0, $n);
    }
}
