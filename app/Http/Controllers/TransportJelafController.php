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
            $last = DB::table('transport_jelaf_runs')->where('company_id', $cid)->where('report', $key)->orderByDesc('id')->first();
            $lastOk = DB::table('transport_jelaf_runs')->where('company_id', $cid)->where('report', $key)->where('status', 'ok')->orderByDesc('id')->first();
            $prog = in_array($key, JelafSync::GROUPS['programacion'][1], true);
            $reports[] = ['key' => $key, 'name' => $name, 'what' => $what, 'last' => $last, 'last_ok' => $lastOk,
                'source' => JelafSync::SOURCES[$key] ?? null, 'site' => $prog ? $progSite : $site, 'dated' => $key !== 'times',
                'max_days' => in_array($key, ['boarding', 'ahead'], true) ? 30 : 31];
        }

        $groups = [];
        foreach (JelafSync::GROUPS as $key => [$name, $keys]) {
            $groups[] = ['key' => $key, 'name' => $name, 'reports' => $keys];
        }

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
        if (array_key_exists((string) $request->input('report'), JelafSync::REPORTS)) {
            $q->where('r.report', $request->input('report'));
        }
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('r.report', 'like', "%$s%")->orWhere('r.status', 'like', "%$s%")->orWhere('r.message', 'like', "%$s%"));
        }
        $total = (clone $q)->count();
        $limit = max(1, min(200, (int) $request->input('limit', 20)));
        $rows = $q->orderBy("r.$field", $dir)->orderByDesc('r.id')->forPage(max(1, (int) $request->input('page', 1)), $limit)
            ->get(['r.*', DB::raw("TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))) as user_name")])
            ->map(function ($r) {
                $r->summary = json_decode((string) $r->summary, true);
                $r->report_name = JelafSync::REPORTS[$r->report][0] ?? $r->report;
                $r->file_count = count($this->runFiles($r));

                return $r;
            });

        return response()->json(['rows' => $rows, 'totalRows' => $total]);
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
        if ($r->report === 'production') {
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
        $d = $request->validate(['report' => 'required|in:'.implode(',', array_keys(JelafSync::REPORTS)), 'from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);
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

        return ['run' => JelafSync::run($cid, $d['report'], $d['from'], $d['to'], 'manual', (int) $request->user('api')->id)];
    }
}
