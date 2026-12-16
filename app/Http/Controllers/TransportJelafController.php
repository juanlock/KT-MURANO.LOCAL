<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToCompany;
use App\Services\Helpdesk\HelpdeskAccess;
use App\Services\JelafSync;
use App\Support\JelafClient;
use App\Support\ModuleFlags;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Integración -> Jelaf automático (2026-11-26): the Jelaf reports Murano imports every night at 22:00, their last run and
 * history, and "Importar ahora" for a date range (the same import as the night). Permission transport_aurasoft_import.
 *
 *  GET  transport/jelaf                 reports + last run of each + whether the Jelaf login is set on this server
 *  GET  transport/jelaf/runs?page&limit&SortField&SortType&search   the history
 *  POST transport/jelaf/run {report, from, to}
 */
class TransportJelafController extends Controller
{
    use ScopesToCompany;

    private function company(Request $request): int
    {
        abort_unless(HelpdeskAccess::can($request->user('api'), 'transport_aurasoft_import'), 403, __('You do not have permission for this.'));
        $cid = (int) $this->resolveActingCompanyId($request);
        abort_if($cid === 999, 422, 'Pick a company in the header first.');
        ModuleFlags::abortUnlessEnabled($cid, 'transport');

        return $cid;
    }

    public function index(Request $request)
    {
        $cid = $this->company($request);
        $reports = [];
        // Jelaf's site address only (never the user / password of .env.jelaf).
        $site = $progSite = null;
        if ($f = JelafClient::envFile()) {
            foreach (file($f) as $line) {
                if (preg_match('/^JELAF_URL=(.*)$/', trim($line), $m)) {
                    $site = trim($m[1], '"');
                }
                if (preg_match('/^JELAF_PROG_URL=(.*)$/', trim($line), $m)) {
                    $progSite = trim($m[1], '"');
                }
            }
        }
        foreach (JelafSync::REPORTS as $key => [$name, $what]) {
            // One tab per catalog file (user, 2026-12-15: "cada archivo tiene su tab"): G07, G08... each with its own history.
            if ($key === 'catalog') {
                foreach (\App\Services\JelafCatalog::active() as $code => $item) {
                    [$last, $lastOk] = $this->codeLast($cid, $code);
                    $reports[] = ['key' => "catalog:$code", 'name' => $item['folder'], 'what' => $item['what'] ?? '', 'last' => $last, 'last_ok' => $lastOk,
                        'source' => ['screen' => $item['screen'], 'api' => $item['api'], 'vars' => array_map(fn ($v) => $v === '' ? 'vacío = todos' : str_replace('{d}', 'el día (dd/mm/aaaa)', (string) $v), $item['body'] ?? [])],
                        'site' => $site, 'dated' => true, 'max_days' => 31, 'monthly' => in_array($code, \App\Services\JelafCatalog::MONTHLY, true)];
                }

                continue;
            }
            $last = DB::table('transport_jelaf_runs')->where('company_id', $cid)->where('report', $key)->orderByDesc('id')->first();
            $lastOk = DB::table('transport_jelaf_runs')->where('company_id', $cid)->where('report', $key)->where('status', 'ok')->orderByDesc('id')->first();
            $prog = in_array($key, JelafSync::GROUPS['programacion'][1], true);
            $reports[] = ['key' => $key, 'name' => $name, 'what' => $what, 'last' => $last, 'last_ok' => $lastOk,
                'source' => JelafSync::SOURCES[$key] ?? null, 'site' => $prog ? $progSite : $site, 'dated' => $key !== 'times',
                'max_days' => in_array($key, ['boarding', 'ahead'], true) ? 30 : 31];
        }

        // Puente Jelaf (2026-12-16): what Turismo's office PC sends from Jelaf Pasajes (JelafBridge) -- one tab per report, no
        // "Importar ahora" (this server can't reach those reports; only that PC can).
        $bridgeKeys = [];
        foreach (\App\Services\JelafBridge::ITEMS as $code => $it) {
            $q = DB::table('transport_jelaf_runs')->where('company_id', $cid)->where('report', "bridge:$code");
            $reports[] = ['key' => "bridge:$code", 'name' => $it['name'], 'what' => $it['what'], 'last' => (clone $q)->orderByDesc('id')->first(),
                'last_ok' => (clone $q)->where('status', 'ok')->orderByDesc('id')->first(), 'bridge' => true, 'at' => \App\Services\JelafBridge::AT,
                'source' => ['screen' => 'Pasajes', 'api' => ltrim($it['path'], '/'), 'vars' => array_map(fn ($v) => $v === '' ? 'vacío = todos' : str_replace(['{d}', '{u}'], ['el día (dd/mm/aaaa)', 'el usuario del puente'], (string) $v), $it['body'])],
                'site' => \App\Services\JelafBridge::PASAJES, 'dated' => true, 'max_days' => 31];
            $bridgeKeys[] = "bridge:$code";
        }
        $bridge = DB::table('transport_jelaf_bridges')->where('company_id', $cid)->whereNull('revoked_at')->orderByDesc('last_seen_at')->first(['id', 'name', 'last_seen_at', 'last_pc']);

        $groups = [];
        foreach (JelafSync::GROUPS as $key => [$name, $keys]) {
            $keys = array_merge(...array_map(fn ($k) => $k === 'catalog' ? array_map(fn ($c) => "catalog:$c", array_keys(\App\Services\JelafCatalog::active())) : [$k], $keys));
            $groups[] = ['key' => $key, 'name' => $name, 'reports' => $keys];
        }
        $groups[] = ['key' => 'bridge', 'name' => 'Puente (PC Turismo)', 'reports' => $bridgeKeys, 'bridge' => $bridge];

        return ['reports' => $reports, 'groups' => $groups, 'login_ready' => JelafClient::envFile() !== null, 'night_at' => '22:00', 'ips' => $this->ipsInfo($request)];
    }

    /** Jelaf's allowed IPs (2026-12-01): registered vs last seen, per server. SuperAdmin only (null for anyone else). */
    private function ipsInfo(Request $request): ?array
    {
        if (strcasecmp((string) $request->user('api')?->type, 'SuperAdmin') !== 0) {
            return null;
        }
        $s = \App\Support\ServerIps::state();
        $rows = [];
        foreach (\App\Support\ServerIps::SERVERS as $key => $name) {
            $seen = $s['seen'][$key] ?? [];
            $allowed = $s['allowed'][$key] ?? null;
            $ip = $seen['ip'] ?? null;
            $rows[] = ['key' => $key, 'name' => $name, 'allowed' => $allowed, 'ip' => $ip, 'checked_at' => $seen['checked_at'] ?? null,
                'error' => (bool) ($seen['error'] ?? false), 'status' => ! $ip ? 'unknown' : ($allowed && $ip !== $allowed ? 'changed' : 'ok')];
        }

        return ['servers' => $rows, 'role' => \App\Support\ServerRole::name()];
    }

    private function superAdmin(Request $request): void
    {
        abort_unless(strcasecmp((string) $request->user('api')?->type, 'SuperAdmin') === 0, 403, __('You do not have permission for this.'));
    }

    /** POST transport/jelaf/ips/check -- check both servers now (no email; the hourly watch emails). */
    public function checkIps(Request $request)
    {
        $this->superAdmin($request);
        \App\Support\ServerIps::check(false);

        return ['ips' => $this->ipsInfo($request)];
    }

    /** PUT transport/jelaf/ips {production, secondary} -- the IPs registered with Jelaf, after coordinating a change. */
    public function saveIps(Request $request)
    {
        $this->superAdmin($request);
        $d = $request->validate(['production' => 'nullable|ipv4', 'secondary' => 'nullable|ipv4']);
        $s = \App\Support\ServerIps::state();
        foreach (['production', 'secondary'] as $k) {
            $s['allowed'][$k] = $d[$k] ?? null;
        }
        \App\Support\ServerIps::save($s);

        return ['ips' => $this->ipsInfo($request)];
    }

    public function runs(Request $request)
    {
        $cid = $this->company($request);
        $sortable = ['started_at', 'report', 'status', 'date_from', 'rows'];
        $field = in_array($request->input('SortField'), $sortable, true) ? $request->input('SortField') : 'started_at';
        $dir = strtolower((string) $request->input('SortType')) === 'asc' ? 'asc' : 'desc';
        $q = DB::table('transport_jelaf_runs as r')->leftJoin('users as u', 'u.id', '=', 'r.user_id')->where('r.company_id', $cid);
        // One report's history (2026-12-02: each report in its own tab).
        $code = $this->catalogCode((string) $request->input('report'));
        if ($code) {
            $q->where('r.report', 'catalog')->where('r.summary', 'like', '%"'.$code.'":%');
        } elseif ($bc = \App\Services\JelafBridge::code((string) $request->input('report'))) {
            $q->where('r.report', "bridge:$bc");
        } elseif (array_key_exists((string) $request->input('report'), JelafSync::REPORTS)) {
            $q->where('r.report', $request->input('report'));
        }
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('r.report', 'like', "%$s%")->orWhere('r.status', 'like', "%$s%")->orWhere('r.message', 'like', "%$s%"));
        }
        $total = (clone $q)->count();
        $limit = max(1, min(200, (int) $request->input('limit', 20)));
        $rows = $q->orderBy("r.$field", $dir)->orderByDesc('r.id')->forPage(max(1, (int) $request->input('page', 1)), $limit)
            ->get(['r.*', DB::raw("TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))) as user_name")])
            ->map(function ($r) use ($code) {
                $r->summary = json_decode((string) $r->summary, true);
                $r->report_name = JelafSync::REPORTS[$r->report][0] ?? (\App\Services\JelafBridge::ITEMS[(string) \App\Services\JelafBridge::code($r->report)]['name'] ?? $r->report);
                if ($code) {
                    $this->narrowToCode($r, $code);
                }
                $r->file_count = count($this->runFiles($r));

                return $r;
            });

        return response()->json(['rows' => $rows, 'totalRows' => $total]);
    }

    /**
     * Estadísticas (user, 2026-12-15): one row per nightly update -- day, date, start / end, time, files and rows -- of the
     * reports that feed a board only (STATS_REPORTS / STATS_CODES below).
     */
    // 2026-12-15: the six file-only reports now feed boards (Caja, Canales, Devoluciones, Liquidación por bus) and count;
    // GX29 is asked once a month. The excluded catalog codes (JelafCatalog::EXCLUDED) are no longer downloaded.
    private const STATS_REPORTS = ['production', 'boarding', 'ahead', 'passengers', 'roster', 'times', 'cash', 'catalog',
        'web', 'excess', 'cards', 'boxbook', 'postponed', 'units'];

    private const STATS_CODES = ['G07', 'G08', 'G10', 'G12', 'G17', 'G18', 'G21', 'GX20', 'GX29'];

    /** The night runs of the boards' reports, the catalog counted only for its used codes. */
    private function nightRuns(int $cid, ?string $day = null)
    {
        $q = DB::table('transport_jelaf_runs')->where('company_id', $cid)->where('trigger', 'night')
            ->whereIn('report', self::STATS_REPORTS)->whereNotNull('finished_at');
        $day ? $q->whereDate('started_at', $day) : $q->where('started_at', '>=', now()->subDays(400)->toDateString());

        return $q->orderBy('started_at')->get()->map(function ($r) {
            $r->secs = max(0, strtotime((string) $r->finished_at) - strtotime((string) $r->started_at));
            $r->codes = [];
            if ($r->report === 'catalog') {
                $sum = json_decode((string) $r->summary, true) ?: [];
                $files = $rows = 0;
                foreach (self::STATS_CODES as $code) {
                    $cf = $cr = 0;
                    foreach ((array) ($sum[$code] ?? []) as $res) {
                        if (preg_match('/^ok \((\d+)\)/', (string) $res, $m)) {
                            $cf++;
                            $cr += (int) $m[1];
                        }
                    }
                    $r->codes[] = ['code' => $code, 'name' => \App\Services\JelafCatalog::ITEMS[$code]['folder'] ?? $code, 'files' => $cf, 'rows' => $cr];
                    $files += $cf;
                    $rows += $cr;
                }
                $r->files = $files;
                $r->rows = $rows;
            }

            return $r;
        });
    }

    /** GET transport/jelaf/stats?page&limit&SortType -- one row per night. */
    public function stats(Request $request)
    {
        $cid = $this->company($request);
        $nights = $this->nightRuns($cid)->groupBy(fn ($r) => substr((string) $r->started_at, 0, 10))->map(function ($runs, $day) {
            $start = $runs->min('started_at');
            $end = $runs->max('finished_at');

            return ['day' => $day, 'started_at' => $start, 'finished_at' => $end,
                'wall_secs' => max(0, strtotime((string) $end) - strtotime((string) $start)), 'secs' => (int) $runs->sum('secs'),
                'reports' => $runs->pluck('report')->unique()->count(), 'runs' => $runs->count(),
                'ok' => $runs->where('status', 'ok')->count(), 'nodata' => $runs->where('status', 'nodata')->count(),
                'failed' => $runs->where('status', 'failed')->count(), 'files' => (int) $runs->sum('files'), 'rows' => (int) $runs->sum('rows')];
        })->values();
        $asc = strtolower((string) $request->input('SortType')) === 'asc';
        $field = in_array($request->input('SortField'), ['day', 'secs', 'wall_secs', 'files', 'rows'], true) ? $request->input('SortField') : 'day';
        $nights = $asc ? $nights->sortBy($field)->values() : $nights->sortByDesc($field)->values();
        $limit = max(1, min(200, (int) $request->input('limit', 20)));

        return response()->json(['rows' => $nights->forPage(max(1, (int) $request->input('page', 1)), $limit)->values(), 'totalRows' => $nights->count()]);
    }

    /** GET transport/jelaf/stats/{day} -- that night's runs, one row per report (the catalog with its codes), and totals. */
    public function statsDay(Request $request, string $day)
    {
        $cid = $this->company($request);
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $day), 422);
        $rows = $this->nightRuns($cid, $day)->map(fn ($r) => ['id' => $r->id, 'report' => $r->report, 'name' => JelafSync::REPORTS[$r->report][0] ?? $r->report,
            'date_from' => $r->date_from, 'date_to' => $r->date_to, 'started_at' => $r->started_at, 'finished_at' => $r->finished_at,
            'secs' => $r->secs, 'files' => (int) $r->files, 'rows' => (int) $r->rows, 'status' => $r->status, 'message' => $r->message,
            'codes' => $r->codes])->values();

        return ['day' => $day, 'rows' => $rows, 'total' => ['secs' => $rows->sum('secs'), 'files' => $rows->sum('files'), 'rows' => $rows->sum('rows'),
            'started_at' => $rows->min('started_at'), 'finished_at' => $rows->max('finished_at')]];
    }

    /**
     * The Excel files a run brought from Jelaf (2026-12-01: "dame la opción de bajar el Excel que se usó"), those still on disk:
     * production = the file imported (its AuraSoft import); Control de Embarque = Resumen + Detalle of each day; sold ahead =
     * the Detalle of each day (the latest download of that day); Pasajeros Frecuentes = the range's file(s).
     */
    private function runFiles(object $r): array
    {
        if ($r->status !== 'ok') {
            return [];   // a failed / empty run brought nothing (the day's files on disk belong to another run)
        }
        $sum = is_array($r->summary) ? $r->summary : (json_decode((string) $r->summary, true) ?: []);
        $out = [];
        $add = function (?string $path) use (&$out) {
            if ($path && is_file($path)) {
                $out[basename($path)] = $path;
            }
        };
        $days = [];
        for ($d = strtotime((string) $r->date_from); $r->date_from && $d <= strtotime((string) $r->date_to); $d += 86400) {
            $days[] = date('Y-m-d', $d);
        }
        if (str_starts_with((string) $r->report, 'bridge:')) {
            $add(\App\Services\JelafBridge::file($r));
        } elseif ($r->report === 'production') {
            $imp = ! empty($sum['import_id']) ? DB::table('transport_aurasoft_imports')->where('id', (int) $sum['import_id'])->where('company_id', $r->company_id)->first(['file', 'original_name']) : null;
            if ($imp && $imp->file && is_file(public_path($imp->file))) {
                $out[$imp->original_name ?: basename($imp->file)] = public_path($imp->file);
            }
        } elseif ($r->report === 'boarding') {
            foreach ($days as $day) {
                $add(JelafSync::autoFile('summary', "ControlEmbarqueResumen_PuntoEmbarque-$day.xlsx"));
                $add(JelafSync::autoFile('detail', "ControlEmbarqueDetalle_NombrePasajero-$day.xlsx"));
            }
        } elseif ($r->report === 'ahead') {
            foreach ($days as $day) {
                $add(JelafSync::autoFile('detail', "ControlEmbarqueDetalle_NombrePasajero-$day.xlsx"));
            }
        } elseif ($r->report === 'cash') {
            foreach ($days as $day) {
                $add(JelafSync::autoFile('cash', "PuntoVenta $day.xlsx"));
                $add(JelafSync::autoFile('cancel', "Anulados $day.xlsx"));
            }
        } elseif (in_array($r->report, ['web', 'excess', 'units', 'boxbook', 'cards'], true)) {
            foreach (glob(JelafSync::archiveDir(JelafSync::AUTO[$r->report]).'/* (bajado *).xlsx') ?: [] as $f) {
                if (str_contains($f, 'bajado '.substr((string) $r->started_at, 0, 10))) {
                    $add($f);
                }
            }
        } elseif (str_starts_with($r->report, 'catalog')) {
            foreach (\App\Services\JelafCatalog::active() as $c => $item) {
                if ($r->report !== 'catalog' && $r->report !== "catalog:$c") {
                    continue;
                }
                $dir = JelafSync::archiveDir(\App\Services\JelafCatalog::folder($c).'/'.JelafSync::SUB);
                foreach ($days as $day) {
                    $add("$dir/$c $day.xlsx");
                    $add("$dir/$c ".date('Y-m', strtotime(substr($day, 0, 7).'-01 -1 month')).'.xlsx');   // monthly (GX29): the month before
                }
            }
        } elseif ($r->report === 'postponed') {
            foreach ($days as $day) {
                $add(JelafSync::autoFile('postponed', "Postergados $day.xlsx"));
            }
        } elseif ($r->report === 'roster') {
            foreach (glob(JelafSync::archiveDir(JelafSync::AUTO['roster'])."/RolDeSalidas {$r->date_from}_{$r->date_to} (bajado *).json") ?: [] as $f) {
                $add($f);
            }
        } elseif ($r->report === 'passengers') {
            // Nocturno--AUTOMATICO since 2026-12-02; the runs before it saved in Nocturno.
            foreach (array_merge(...array_map(fn ($d) => glob(JelafSync::archiveDir($d)."/PasajerosFrecuentes {$r->date_from}_{$r->date_to} (bajado *).xlsx") ?: [], [JelafSync::AUTO['passengers']])) as $f) {
                $add($f);
            }
        }

        return $out;
    }

    /** GET transport/jelaf/runs/{id}/download -- the run's Excel (several = one .zip). */
    public function download(Request $request, int $id)
    {
        $cid = $this->company($request);
        $run = DB::table('transport_jelaf_runs')->where('id', $id)->where('company_id', $cid)->first();
        abort_unless($run, 404);
        if ($code = $this->catalogCode((string) $request->input('report'))) {
            $this->narrowToCode($run, $code);   // a catalog code's tab downloads only that code's files
        }
        $files = $this->runFiles($run);
        abort_unless($files, 404, __('The files of this import are no longer on the server.'));
        if (count($files) === 1) {
            return response()->download(reset($files), array_key_first($files));
        }
        $zipPath = storage_path('app/jelaf/zip-'.$id.'-'.uniqid().'.zip');
        @mkdir(dirname($zipPath), 0775, true);
        $zip = new \ZipArchive();
        abort_unless($zip->open($zipPath, \ZipArchive::CREATE) === true, 500);
        foreach ($files as $name => $path) {
            $zip->addFile($path, $name);
        }
        $zip->close();
        $name = 'Jelaf '.($run->report).' '.$run->date_from.'_'.$run->date_to.'.zip';

        return response()->download($zipPath, $name)->deleteFileAfterSend(true);
    }

    public function run(Request $request)
    {
        $cid = $this->company($request);
        $code = $this->catalogCode((string) $request->input('report'));
        $code && $request->merge(['report' => 'catalog']);
        $d = $request->validate(['report' => 'required|in:'.implode(',', array_keys(JelafSync::REPORTS)), 'from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);
        JelafSync::$catalogOnly = $code ? [$code] : null;
        if (in_array($d['report'], ['ahead', 'passengers', 'roster'], true) && $d['to'] > now()->toDateString()) {
            // Seats sold ahead: from today up to 14 days on.
            abort_if(($d['report'] === 'ahead' && $d['from'] < now()->toDateString()) || $d['to'] > now()->addDays(14)->toDateString(), 422, __('Between today and 14 days ahead.'));
        } else {
            abort_if($d['to'] > now()->toDateString(), 422, __('The range cannot end in the future.'));
        }
        // 30 (2026-12-02, the user: "Actualizar todo" sent today..+14 = 15 days and the 14-day limit refused it)
        $max = in_array($d['report'], ['boarding', 'ahead'], true) ? 30 : 31;
        abort_if((strtotime($d['to']) - strtotime($d['from'])) / 86400 + 1 > $max, 422, __('Up to :n days at a time.', ['n' => $max]));
        abort_unless(JelafClient::envFile(), 422, __('The Jelaf login is not set on this server.'));
        @set_time_limit(600);

        $run = JelafSync::run($cid, $d['report'], $d['from'], $d['to'], 'manual', (int) $request->user('api')->id);
        if ($code && $run) {
            $this->narrowToCode($run, $code);
        }

        return ['run' => $run];
    }

    /** "catalog:G07" -> "G07" when it is an active catalog report, else null. */
    private function catalogCode(string $key): ?string
    {
        $code = str_starts_with($key, 'catalog:') ? substr($key, 8) : null;

        return $code && isset(\App\Services\JelafCatalog::active()[$code]) ? $code : null;
    }

    /**
     * A catalog run seen from one code's tab: its status, files and rows are that code's alone (the run's summary keeps
     * one result per day: "ok (n)", "sin datos" or "error: ...").
     */
    private function narrowToCode(object $r, string $code): void
    {
        $sum = is_array($r->summary) ? $r->summary : (json_decode((string) $r->summary, true) ?: []);
        $days = (array) ($sum[$code] ?? []);
        $files = $rows = $errors = 0;
        foreach ($days as $v) {
            if (str_starts_with((string) $v, 'ok')) {
                $files++;
                $rows += preg_match('/\((\d+)\)/', (string) $v, $m) ? (int) $m[1] : 0;
            } elseif (str_starts_with((string) $v, 'error')) {
                $errors++;
            }
        }
        $r->report = "catalog:$code";
        $r->report_name = \App\Services\JelafCatalog::ITEMS[$code]['folder'] ?? $code;
        $r->summary = $days;
        $r->files = $files;
        $r->rows = $rows;
        if ($r->status !== 'running') {
            $r->status = $files ? 'ok' : ($errors ? 'failed' : 'nodata');
            $r->message = $errors ? implode(' · ', array_unique(array_filter(array_map(fn ($v) => str_starts_with((string) $v, 'error') ? (string) $v : null, $days)))) : $r->message;
        }
    }

    /** The last catalog run that asked for $code, and the last one that brought it. */
    private function codeLast(int $cid, string $code): array
    {
        $runs = DB::table('transport_jelaf_runs')->where('company_id', $cid)->where('report', 'catalog')->where('summary', 'like', '%"'.$code.'":%')
            ->orderByDesc('id')->limit(15)->get();
        $runs->each(fn ($r) => $this->narrowToCode($r, $code));

        return [$runs->first(), $runs->firstWhere('status', 'ok')];
    }
}
