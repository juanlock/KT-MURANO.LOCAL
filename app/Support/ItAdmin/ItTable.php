<?php

namespace App\Support\ItAdmin;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin lists as HTD-IT (2026-12-12, `TableFilter::apply` + `applyColumnFilters`): "filters = columns".
 *
 *   return ItTable::respond($request, $query, [
 *       'name'     => ['sql' => 'n.name'],
 *       'location' => ['sql' => 'l.name'],
 *       'cidr'     => ['sql' => 'n.cidr', 'type' => 'num'],
 *       'dhcp'     => ['sql' => 'n.dhcp_enabled', 'type' => 'bool'],
 *       'phone'    => ['sql' => 'p.phone', 'type' => 'phone'],
 *       'end'      => ['sql' => 'p.contract_end', 'type' => 'date'],
 *   ], ['status' => "n.status = 'Active'", 'select' => [...], 'map' => fn ($row) => [...]]);
 *
 * Request:
 *  - search                       every text column (LIKE)
 *  - colFilters[key]=value        per column: text LIKE; num = / >n / <n / a-b; bool yes|no; phone digits;
 *                                 date YYYY-MM-DD or from..to; "(empty)" = empty / null
 *  - showInactive=1               include inactive rows (default: only `status` expression)
 *  - sorts=[["key","asc"],...]    several columns (JSON), else SortField / SortType
 *  - _colValues=key               answer the column's distinct values (suggestions), max 200
 *  - linked=1,2,3                only those records (any status), HTD-IT's ?linked=
 *  - page, limit
 * Answer: { rows, totalRows } (or { values } for _colValues).
 */
class ItTable
{
    public static function respond(Request $request, Builder $query, array $cols, array $opts = [])
    {
        // ?linked=1,2,3 (HTD-IT TableFilter::linkedIds): a list opened from a record / a dashboard card = exactly those records,
        // active or not.
        $linked = $request->has('linked') ? array_values(array_filter(array_map('intval', explode(',', (string) $request->input('linked'))))) : null;
        if ($linked !== null) {
            $query->whereIn($opts['countKey'] ?? 'id', $linked ?: [0]);
        }
        if (! empty($opts['status']) && ! $request->boolean('showInactive') && $linked === null) {
            $query->whereRaw($opts['status']);
        }
        self::applySearch($query, (string) $request->input('search', ''), $cols);
        foreach ((array) $request->input('colFilters', []) as $key => $value) {
            if (isset($cols[$key]) && trim((string) $value) !== '') {
                self::applyFilter($query, $cols[$key], trim((string) $value));
            }
        }

        if ($key = $request->input('_colValues')) {
            abort_unless(isset($cols[$key]), 422);
            $sql = $cols[$key]['sql'];

            return response()->json(['values' => (clone $query)->selectRaw("DISTINCT $sql AS v")->whereRaw("$sql IS NOT NULL AND $sql <> ''")
                ->orderByRaw($sql)->limit(200)->pluck('v')->values()]);
        }

        $total = (clone $query)->count(DB::raw('DISTINCT '.($opts['countKey'] ?? 'id')));
        self::applySorts($query, $request, $cols, $opts['defaultSort'] ?? null);
        $limit = max(1, min(100000, (int) $request->input('limit', 50)));
        $page = max(1, (int) $request->input('page', 1));
        if (! empty($opts['select'])) {
            $query->select($opts['select']);
        }
        $rows = $query->forPage($page, $limit)->get();
        if (isset($opts['map'])) {
            $rows = $rows->map($opts['map']);
        }
        if (isset($opts['after'])) {
            ($opts['after'])($rows);   // fills extra fields on the page's rows (names for ids...)
        }

        return response()->json(['rows' => $rows->values(), 'totalRows' => $total] + ($opts['extra'] ?? []));
    }

    /**
     * The same list protocol for rows built in PHP (no query), 2026-12-29: the Phone Directory. $cols = the keys that can be
     * searched / filtered / sorted (text, "contains"; a value with 4+ digits and no letters also matches by digits only).
     */
    public static function respondRows(Request $request, \Illuminate\Support\Collection $rows, array $cols, string $defaultSort = 'name')
    {
        $has = function ($value, string $q): bool {
            if (mb_stripos((string) $value, $q) !== false) {
                return true;
            }
            $digits = preg_replace('/\D/', '', $q);

            return strlen($digits) >= 4 && ! preg_match('/[a-z]/i', $q) && str_contains(preg_replace('/\D/', '', (string) $value), $digits);
        };
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $rows = $rows->filter(fn ($r) => collect($cols)->contains(fn ($c) => $has($r[$c] ?? '', $search)));
        }
        foreach ((array) $request->input('colFilters', []) as $key => $value) {
            $value = trim((string) $value);
            if ($value !== '' && in_array($key, $cols, true)) {
                $rows = $rows->filter(fn ($r) => $value === '(empty)' ? (string) ($r[$key] ?? '') === '' : $has($r[$key] ?? '', $value));
            }
        }
        if ($key = $request->input('_colValues')) {
            abort_unless(in_array($key, $cols, true), 422);

            return response()->json(['values' => $rows->pluck($key)->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->take(200)->values()]);
        }
        $sorts = json_decode((string) $request->input('sorts', ''), true) ?: [[$defaultSort, 'asc']];
        $sorts = array_filter((array) $sorts, fn ($s) => in_array($s[0] ?? '', $cols, true));
        $list = $rows->values()->all();
        usort($list, function ($a, $b) use ($sorts) {
            foreach ($sorts as $s) {
                [$x, $y] = [(string) ($a[$s[0]] ?? ''), (string) ($b[$s[0]] ?? '')];
                if ($x === '' || $y === '') {
                    $c = ($x === '') <=> ($y === '');   // empty values always last
                } else {
                    $c = strnatcasecmp($x, $y) * (strtolower($s[1] ?? 'asc') === 'desc' ? -1 : 1);
                }
                if ($c) {
                    return $c;
                }
            }

            return 0;
        });
        $limit = max(1, min(100000, (int) $request->input('limit', 50)));

        return response()->json(['rows' => array_slice($list, (max(1, (int) $request->input('page', 1)) - 1) * $limit, $limit), 'totalRows' => count($list)]);
    }

    private static function applySearch(Builder $q, string $search, array $cols): void
    {
        if ($search === '') {
            return;
        }
        $q->where(function ($w) use ($search, $cols) {
            foreach ($cols as $c) {
                if (($c['search'] ?? true) && in_array($c['type'] ?? 'text', ['text', 'phone'], true)) {
                    $w->orWhereRaw("{$c['sql']} LIKE ?", ['%'.$search.'%']);
                }
            }
        });
    }

    private static function applyFilter(Builder $q, array $c, string $v): void
    {
        $sql = $c['sql'];
        if ($v === '(empty)') {
            $q->whereRaw("($sql IS NULL OR $sql = '')");

            return;
        }
        switch ($c['type'] ?? 'text') {
            case 'bool':
                $yes = in_array(strtolower($v), ['1', 'yes', 'si', 'sí', 'true', 'on'], true);
                $q->whereRaw($yes ? "COALESCE($sql,0) <> 0" : "COALESCE($sql,0) = 0");
                break;
            case 'num':
                if (preg_match('/^([<>]=?)\s*(-?[\d.]+)$/', $v, $m)) {
                    $q->whereRaw("$sql {$m[1]} ?", [(float) $m[2]]);
                } elseif (preg_match('/^(-?[\d.]+)\s*-\s*(-?[\d.]+)$/', $v, $m)) {
                    $q->whereRaw("$sql BETWEEN ? AND ?", [(float) $m[1], (float) $m[2]]);
                } else {
                    $q->whereRaw("$sql = ?", [$v]);
                }
                break;
            case 'date':
                if (preg_match('/^(\d{4}-\d{2}-\d{2})?\.\.(\d{4}-\d{2}-\d{2})?$/', $v, $m)) {
                    if (! empty($m[1])) $q->whereRaw("DATE($sql) >= ?", [$m[1]]);
                    if (! empty($m[2])) $q->whereRaw("DATE($sql) <= ?", [$m[2]]);
                } else {
                    $q->whereRaw("DATE($sql) = ?", [$v]);
                }
                break;
            case 'phone':
                $digits = preg_replace('/\D/', '', $v);
                $q->whereRaw("REGEXP_REPLACE($sql, '[^0-9]', '') LIKE ?", ['%'.$digits.'%']);
                break;
            case 'exact':
                $q->whereRaw("$sql = ?", [$v]);
                break;
            default:
                $q->whereRaw("$sql LIKE ?", ['%'.$v.'%']);
        }
    }

    private static function applySorts(Builder $q, Request $request, array $cols, ?array $default): void
    {
        $sorts = json_decode((string) $request->input('sorts', ''), true);
        if (! is_array($sorts) || ! $sorts) {
            $f = (string) $request->input('SortField', '');
            $sorts = isset($cols[$f]) ? [[$f, $request->input('SortType', 'asc')]] : ($default ? [$default] : []);
        }
        foreach ($sorts as $s) {
            [$key, $dir] = [$s[0] ?? '', strtolower($s[1] ?? 'asc') === 'desc' ? 'desc' : 'asc'];
            if (isset($cols[$key])) {
                // 'sort' = its own order expression(s) when the text would sort wrong (IPs: 192.168.10.x after .2.x).
                foreach ((array) ($cols[$key]['sort'] ?? $cols[$key]['sql']) as $expr) {
                    $q->orderByRaw("$expr $dir");
                }
            }
        }
    }
}
