<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * SuperAdmin -> Satellite sync (user, 2026-12-09: "un form para acceso de superadmin only con la sincronización de
 * satélites; si hay más de 1 cada una en un tab; que me diga en tabla cómo va su sincronización"). One tab per satellite
 * -- ALWAYS every satellite, whatever company is picked in the top bar (user, 2026-12-09: "solo se accede desde superadmin,
 * un tab por cada compañía; no que deba cambiar de compañía") --, its state and its syncs in our standard table.
 * More than STALE_DAYS without a sync = the SuperAdmin gets an email (murano:satellite-stale-alert).
 */
class SatelliteSyncsController extends Controller
{
    public const STALE_DAYS = 4;

    private const SORTABLE = ['created_at', 'status', 'received', 'inserted', 'updated', 'deleted', 'tables', 'applied', 'skipped', 'errors', 'pending', 'ms', 'ip', 'version'];

    private function superAdmin(Request $request): void
    {
        $user = $request->user('api');
        abort_unless($user && $user->type === 'SuperAdmin', 403);
    }

    /** The satellites (tabs) with their state. */
    public function index(Request $request)
    {
        $this->superAdmin($request);
        $sats = DB::table('satellites as s')->join('companies as c', 'c.id', '=', 's.company_id')
            ->orderBy('c.name')
            ->get(['s.id', 's.company_id', 'c.name as company_name', 's.name', 's.status', 's.local_url', 's.last_sync_at', 's.last_ip',
                's.version', 's.permit_expires_at', 's.last_seq', 's.created_at']);
        $now = now();
        foreach ($sats as $s) {
            $last = DB::table('satellite_syncs')->where('satellite_id', $s->id)->orderByDesc('id')->first(['status', 'message', 'pending', 'created_at']);
            $since = $s->last_sync_at ?: $s->created_at;
            $s->days = $since ? (int) floor(\Carbon\Carbon::parse($since)->diffInHours($now) / 24) : null;
            $s->stale = $s->status === 'active' && $s->days !== null && $s->days >= self::STALE_DAYS;
            $s->last_status = $last->status ?? null;
            $s->last_message = $last->message ?? null;
            $s->pending = (int) ($last->pending ?? 0);
            $day = DB::table('satellite_syncs')->where('satellite_id', $s->id)->where('created_at', '>=', $now->copy()->subDay());
            $s->today = (clone $day)->count();
            $s->today_errors = (clone $day)->whereIn('status', ['error', 'refused'])->count();
            $s->kind = 'satellite';
            $s->key = 's'.$s->id;
        }

        return response()->json(['satellites' => $sats, 'bridges' => $this->bridges(), 'stale_days' => self::STALE_DAYS]);
    }

    /**
     * Turismo's Jelaf bridge PCs (user, 2026-12-18: "¿por qué no veo la versión de la sync de la PC de Dennis?"): not a
     * satellite (no copy of Murano), but a PC that sends us Jelaf reports -- one tab each, same cards, its uploads below.
     */
    private function bridges(): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('transport_jelaf_bridges')) {
            return [];
        }
        $now = now();
        $out = [];
        foreach (DB::table('transport_jelaf_bridges as b')->join('companies as c', 'c.id', '=', 'b.company_id')->orderBy('c.name')
            ->get(['b.id', 'b.company_id', 'c.name as company_name', 'b.name', 'b.last_seen_at', 'b.last_pc', 'b.version', 'b.revoked_at', 'b.created_at']) as $b) {
            $runs = DB::table('transport_jelaf_runs')->where('company_id', $b->company_id)->where('trigger', 'bridge');
            $last = (clone $runs)->orderByDesc('finished_at')->orderByDesc('id')->first(['status', 'message', 'finished_at']);   // by time: a backfill of old days can carry a higher id
            $since = $last->finished_at ?? $b->created_at;
            $day = (clone $runs)->where('started_at', '>=', $now->copy()->subDay());
            $b->kind = 'bridge';
            $b->key = 'b'.$b->id;
            $b->status = $b->revoked_at ? 'revoked' : 'active';
            $b->last_sync_at = $last->finished_at ?? null;
            $b->days = $since ? (int) floor(\Carbon\Carbon::parse($since)->diffInHours($now) / 24) : null;
            $b->stale = ! $b->revoked_at && $b->days !== null && $b->days >= self::STALE_DAYS;
            $b->last_status = $last->status ?? null;
            $b->today = (clone $day)->count();
            $b->today_errors = (clone $day)->where('status', '!=', 'ok')->count();
            $b->today_rows = (int) (clone $day)->sum('rows');
            $out[] = $b;
        }

        return $out;
    }

    /** One bridge's uploads (one row per report and day): the same table contract as syncs(). */
    public function bridgeRuns(Request $request, int $id)
    {
        $this->superAdmin($request);
        $b = DB::table('transport_jelaf_bridges')->where('id', $id)->first();
        abort_unless($b, 404);
        $q = DB::table('transport_jelaf_runs')->where('company_id', $b->company_id)->where('trigger', 'bridge')
            ->when($request->filled('from'), fn ($q) => $q->where('started_at', '>=', $request->input('from').' 00:00:00'))
            ->when($request->filled('to'), fn ($q) => $q->where('started_at', '<=', $request->input('to').' 23:59:59'))
            ->when($request->filled('status'), fn ($q) => $request->input('status') === 'ok' ? $q->where('status', 'ok') : $q->where('status', '!=', 'ok'))
            ->when(trim((string) $request->input('search', '')) !== '', function ($q) use ($request) {
                $s = '%'.trim($request->input('search')).'%';
                $q->where(fn ($w) => $w->where('message', 'like', $s)->orWhere('report', 'like', $s));
            });
        $total = (clone $q)->count();
        $sortable = ['started_at' => 'started_at', 'created_at' => 'started_at', 'status' => 'status', 'report' => 'report', 'day' => 'date_from', 'rows' => 'rows', 'files' => 'files'];
        $field = $sortable[$request->input('SortField')] ?? 'started_at';
        $dir = strtolower((string) $request->input('SortType')) === 'asc' ? 'asc' : 'desc';
        $limit = max(1, min(500, (int) $request->input('limit', 50)));
        $page = max(1, (int) $request->input('page', 1));
        $rows = $q->orderBy($field, $dir)->orderByDesc('id')->offset(($page - 1) * $limit)->limit($limit)
            ->get(['id', 'report', 'date_from', 'date_to', 'status', 'files', 'rows', 'message', 'started_at', 'finished_at'])
            ->map(function ($r) {
                $code = str_starts_with((string) $r->report, 'bridge:') ? substr($r->report, 7) : $r->report;
                $r->code = $code;
                $r->report_name = \App\Services\JelafBridge::ITEMS[$code]['name'] ?? $code;
                $r->day = $r->date_from;
                $r->created_at = $r->started_at;
                $r->ms = $r->started_at && $r->finished_at ? \Carbon\Carbon::parse($r->started_at)->diffInMilliseconds(\Carbon\Carbon::parse($r->finished_at)) : 0;

                return $r;
            });

        return response()->json(['rows' => $rows, 'totalRows' => $total]);
    }

    /** One satellite's syncs: page / limit / SortField / SortType / search / from / to / status -> { rows, totalRows }. */
    public function syncs(Request $request, int $id)
    {
        $this->superAdmin($request);
        abort_unless(DB::table('satellites')->where('id', $id)->exists(), 404);

        $q = DB::table('satellite_syncs')->where('satellite_id', $id)
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $request->input('from').' 00:00:00'))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', $request->input('to').' 23:59:59'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when(trim((string) $request->input('search', '')) !== '', function ($q) use ($request) {
                $s = '%'.trim($request->input('search')).'%';
                $q->where(fn ($w) => $w->where('message', 'like', $s)->orWhere('ip', 'like', $s)->orWhere('version', 'like', $s));
            });
        $total = (clone $q)->count();
        $field = in_array($request->input('SortField'), self::SORTABLE, true) ? $request->input('SortField') : 'created_at';
        $dir = strtolower((string) $request->input('SortType')) === 'asc' ? 'asc' : 'desc';
        $limit = max(1, min(500, (int) $request->input('limit', 50)));
        $page = max(1, (int) $request->input('page', 1));
        $rows = $q->orderBy($field, $dir)->orderByDesc('id')->offset(($page - 1) * $limit)->limit($limit)->get();

        return response()->json(['rows' => $rows, 'totalRows' => $total]);
    }
}
