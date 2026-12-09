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

    private const SORTABLE = ['created_at', 'status', 'received', 'applied', 'skipped', 'errors', 'pending', 'ms', 'ip', 'version'];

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
        }

        return response()->json(['satellites' => $sats, 'stale_days' => self::STALE_DAYS]);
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
