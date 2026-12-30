<?php

namespace App\Http\Controllers\ItAdmin;

use App\Support\ItAdmin\Monitor;
use App\Support\ItAdmin\Nagios;
use App\Support\ItAdmin\NagiosImport;
use App\Support\PublicUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * IT Admin -> Monitoring (2026-12-13): Murano's own Nagios-like monitor (user's rule: it does what Nagios does, it does not
 * read a Nagios server). Status tiles, services, alerts, charts, the checks, acknowledge / downtime / run now, and the local
 * agent of a location (a Windows task as SYSTEM that runs the LAN checks every few minutes and posts the results).
 *
 *  GET  itadmin/monitoring                    GET  itadmin/monitoring/events        GET itadmin/monitoring/poll
 *  GET  itadmin/monitoring/checks/{id}/chart  POST itadmin/monitoring/checks        POST|DELETE itadmin/monitoring/checks/{id}
 *  POST itadmin/monitoring/checks/{id}/{ack|unack|downtime|run}                     POST itadmin/monitoring/seed
 *  POST itadmin/monitoring/agents/{locationId}/install | revoke
 *  GET  api/itadmin-monitor/agent (public, X-Monitor-Token)   POST api/itadmin-monitor/results (public, X-Monitor-Token)
 * 2026-12-20 (HTD-IT's monitor merged in): SSH / SNMP / NSClient / printer / QNAP checks, the mode switch and Nagios:
 *  GET itadmin/monitoring/hosts/panel   POST itadmin/monitoring/hosts/from-ips (2026-12-29, HTD-IT v349 / v353 / v356)
 *  GET|POST itadmin/monitoring/settings   POST itadmin/monitoring/nagios(/{id})   DELETE itadmin/monitoring/nagios/{id}
 *  POST itadmin/monitoring/nagios/{id}/import (dry run unless force)              GET itadmin/monitoring/nagios-status
 */
class ItMonitorController extends ItAdminController
{
    public const PC_DIR = 'C:\\MURANO-MONITOR';

    public const TASK = 'ITAdmin-Monitoring';

    /** The host's Type chosen by hand (HTD-IT v340, MonitorHost::TYPE_OVERRIDES); null = Auto. */
    public const TYPE_OVERRIDES = ['Firewall', 'Web', 'Computer', 'Printer', 'Server', 'Network', 'Phone', 'Mobile', 'Device'];

    /** NSClient++ 0.5.2.41 x64, the official download: used by the installer when the MSI is not hosted with Murano. */
    public const NSCP_URL = 'https://github.com/mickem/nscp/releases/download/0.5.2.41/NSCP-0.5.2.41-x64.msi';

    private function check(Request $request, int $id): object
    {
        $c = DB::table('it_monitor_checks')->where('company_id', $this->company($request))->where('id', $id)->first();
        abort_unless($c, 404);

        return $c;
    }

    private function decorate($rows): array
    {
        $assets = DB::table('it_assets')->whereIn('id', collect($rows)->pluck('asset_id')->filter()->unique())->pluck('asset_tag', 'id');
        $lines = DB::table('it_isp_connections')->whereIn('id', collect($rows)->pluck('isp_connection_id')->filter()->unique())->pluck('name', 'id');
        $locs = DB::table('it_locations')->whereIn('id', collect($rows)->pluck('location_id')->filter()->unique())->pluck('name', 'id');

        return collect($rows)->map(function ($c) use ($assets, $lines, $locs) {
            $c->asset = $c->asset_id ? ($assets[$c->asset_id] ?? null) : null;
            $c->isp_line = $c->isp_connection_id ? ($lines[$c->isp_connection_id] ?? null) : null;
            $c->location = $c->location_id ? ($locs[$c->location_id] ?? null) : null;
            $c->in_downtime = $c->downtime_until && now()->lt($c->downtime_until);
            $c->acked = (bool) $c->ack_at;
            $c->has_secret = ! empty($c->secret_enc);
            unset($c->secret_enc);   // never sent to the browser
            $c->params = $c->params ? (json_decode($c->params, true) ?: null) : null;

            return $c;
        })->all();
    }

    public function index(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $loc = $request->integer('location_id') ?: null;
        $asset = $request->integer('asset_id') ?: null;
        $q = DB::table('it_monitor_checks')->where('company_id', $cid)
            ->when($loc, fn ($q) => $q->where('location_id', $loc))->when($asset, fn ($q) => $q->where('asset_id', $asset));
        $checks = $this->decorate((clone $q)->orderByRaw('CASE WHEN state IS NULL THEN 4 WHEN state = 0 THEN 5 ELSE 3 - state END')->orderBy('name')->get());

        $t = ['ok' => 0, 'warning' => 0, 'critical' => 0, 'unknown' => 0, 'pending' => 0, 'acked' => 0, 'downtime' => 0, 'disabled' => 0, 'total' => count($checks)];
        foreach ($checks as $c) {
            if (! $c->enabled) {
                $t['disabled']++;
                continue;
            }
            $k = $c->state === null ? 'pending' : [0 => 'ok', 1 => 'warning', 2 => 'critical', 3 => 'unknown'][(int) $c->state];
            $t[$k]++;
            if ($c->acked && $c->state) {
                $t['acked']++;
            }
            if ($c->in_downtime) {
                $t['downtime']++;
            }
        }
        $hosts = collect($checks)->where('type', 'ping')->where('enabled', 1);
        $t['hosts_up'] = $hosts->where('state', 0)->count();
        $t['hosts_down'] = $hosts->filter(fn ($c) => $c->state !== null && $c->state > 0)->count();

        $byLoc = DB::table('it_monitor_checks')->where('company_id', $cid)->where('enabled', 1)
            ->selectRaw('location_id, COUNT(*) n, SUM(state = 2) crit, SUM(state = 1) warn, SUM(state = 3) unk')->groupBy('location_id')->get()->keyBy('location_id');
        $locations = DB::table('it_locations')->where('company_id', $cid)->orderBy('sort_order')->orderBy('name')->get(['id', 'name'])
            ->map(function ($l) use ($byLoc) {
                $b = $byLoc[$l->id] ?? null;
                $l->checks = (int) ($b->n ?? 0);
                $l->critical = (int) ($b->crit ?? 0);
                $l->warning = (int) ($b->warn ?? 0);
                $l->unknown = (int) ($b->unk ?? 0);

                return $l;
            });
        $agents = DB::table('it_monitor_agents')->where('company_id', $cid)->where('status', 'active')->when($loc, fn ($q) => $q->where('location_id', $loc))
            ->get(['id', 'location_id', 'every_min', 'computer', 'last_ip', 'last_seen_at', 'created_at']);

        // Alerts column of the Hosts tab (HTD-IT v350): hard alerts of the last 30 days by check + the latest one.
        $alerts = DB::table('it_monitor_events')->where('company_id', $cid)->where('kind', 'alert')->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('check_id, COUNT(*) n, MAX(id) last_id')->groupBy('check_id')->get()->keyBy('check_id');
        $last = DB::table('it_monitor_events')->whereIn('id', $alerts->pluck('last_id')->all() ?: [0])->get(['id', 'state', 'created_at'])->keyBy('id');
        foreach ($checks as $c) {
            $a = $alerts[$c->id] ?? null;
            $c->alerts30 = (int) ($a->n ?? 0);
            $c->last_alert_at = $a ? $last[$a->last_id]->created_at : null;
            $c->last_alert_state = $a ? (int) $last[$a->last_id]->state : null;
        }

        return response()->json([
            'tiles' => $t, 'checks' => $checks, 'locations' => $locations, 'agents' => $agents,
            'last_event_id' => (int) DB::table('it_monitor_events')->where('company_id', $cid)->max('id'),
            'can' => ['manage' => $this->can($request, 'itadmin_manage'), 'monitor' => $this->can($request, 'itadmin_monitor')],
            'types' => Monitor::TYPES, 'server_only' => Monitor::SERVER_ONLY, 'mode' => Monitor::mode($cid), 'type_overrides' => self::TYPE_OVERRIDES,
        ]);
    }

    /** The devices of a location for the check form. */
    public function assets(Request $request)
    {
        $this->allow($request, 'itadmin_view');

        return response()->json(['rows' => DB::table('it_assets')->where('company_id', $this->company($request))->where('location_id', $request->integer('location_id'))
            ->where('status', 'Active')->orderBy('asset_tag')->get(['id', 'asset_tag', 'type', 'ip_address'])]);
    }

    /** Alerts history (state changes, acks, downtimes) in a date range. */
    public function events(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $from = $request->date('from') ?: now()->subDays(7);
        $to = $request->date('to') ?: now();
        $rows = DB::table('it_monitor_events as e')->join('it_monitor_checks as c', 'c.id', '=', 'e.check_id')
            ->leftJoin('it_locations as l', 'l.id', '=', 'e.location_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.company_id', $cid)->whereBetween('e.created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($request->integer('location_id'), fn ($q, $v) => $q->where('e.location_id', $v))
            ->when($request->integer('check_id'), fn ($q, $v) => $q->where('e.check_id', $v))
            ->when($request->integer('asset_id'), fn ($q, $v) => $q->where('c.asset_id', $v))
            ->when($request->input('kind'), fn ($q, $v) => $q->where('e.kind', $v))
            ->orderByDesc('e.id')->limit(1000)
            ->get(['e.id', 'e.created_at', 'e.kind', 'e.state', 'e.prev_state', 'e.state_type', 'e.output', 'e.notified', 'e.check_id', 'c.name as check_name', 'c.type', 'c.target', 'l.name as location', 'u.username as user']);

        return response()->json(['rows' => $rows]);
    }

    /** New hard alerts since an id: the page's popup with a beep. */
    public function poll(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $since = $request->integer('since');
        $rows = DB::table('it_monitor_events as e')->join('it_monitor_checks as c', 'c.id', '=', 'e.check_id')->leftJoin('it_locations as l', 'l.id', '=', 'e.location_id')
            ->where('e.company_id', $cid)->where('e.id', '>', $since)->whereIn('e.kind', ['alert', 'recovery'])
            ->when($request->integer('location_id'), fn ($q, $v) => $q->where('e.location_id', $v))
            ->orderBy('e.id')->limit(50)->get(['e.id', 'e.created_at', 'e.kind', 'e.state', 'e.output', 'c.name as check_name', 'l.name as location']);

        return response()->json(['rows' => $rows, 'last_event_id' => max($since, (int) DB::table('it_monitor_events')->where('company_id', $cid)->max('id'))]);
    }

    /** Response time + availability of one check: last 24 h by result, 7 / 30 days by hour. */
    public function chart(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_view');
        $c = $this->check($request, $id);
        $days = in_array($request->integer('days'), [1, 7, 30], true) ? $request->integer('days') : 1;
        $from = now()->subDays($days);
        $base = DB::table('it_monitor_results')->where('check_id', $c->id)->where('checked_at', '>=', $from);
        if ($days === 1) {
            $points = (clone $base)->orderBy('checked_at')->get(['checked_at as t', 'ms', 'state']);
        } else {
            $points = (clone $base)->selectRaw("DATE_FORMAT(checked_at, '%Y-%m-%d %H:00') t, ROUND(AVG(ms)) ms, MAX(state) state")
                ->groupBy('t')->orderBy('t')->get();
        }
        $agg = (clone $base)->selectRaw('COUNT(*) n, SUM(state = 0) ok, SUM(state = 1) warn, SUM(state = 2) crit, SUM(state = 3) unk, ROUND(AVG(ms)) avg_ms, MAX(ms) max_ms')->first();
        $n = (int) ($agg->n ?? 0);

        return response()->json(['points' => $points, 'summary' => [
            'checks' => $n, 'availability' => $n ? round(100 * $agg->ok / $n, 2) : null, 'warning' => (int) $agg->warn, 'critical' => (int) $agg->crit,
            'unknown' => (int) $agg->unk, 'avg_ms' => $agg->avg_ms !== null ? (int) $agg->avg_ms : null, 'max_ms' => $agg->max_ms !== null ? (int) $agg->max_ms : null,
        ]]);
    }

    private function validated(Request $request, int $cid): array
    {
        $d = $request->validate([
            'name' => 'required|string|max:150', 'type' => 'required|in:' . implode(',', Monitor::TYPES), 'target' => 'required|string|max:255',
            'port' => 'nullable|integer|min:1|max:65535', 'expect' => 'nullable|string|max:255', 'warn_ms' => 'nullable|integer|min:1|max:600000',
            'crit_ms' => 'nullable|integer|min:1|max:600000', 'ssl_warn_days' => 'nullable|integer|min:1|max:365', 'runner' => 'required|in:server,agent',
            'interval_min' => 'required|integer|min:1|max:1440', 'max_attempts' => 'required|integer|min:1|max:10', 'enabled' => 'boolean', 'notify' => 'boolean',
            'location_id' => 'nullable|integer', 'asset_id' => 'nullable|integer', 'isp_connection_id' => 'nullable|integer',
            'retry_min' => 'nullable|integer|min:1|max:1440', 'host_group' => 'nullable|string|max:191', 'params' => 'nullable|array',
            'secret' => 'nullable|string|max:255', 'clear_secret' => 'boolean', 'type_override' => 'nullable|in:' . implode(',', self::TYPE_OVERRIDES),
        ]);
        $d['type_override'] = $d['type_override'] ?? null;
        $d['retry_min'] = $d['retry_min'] ?? 1;
        $d['params'] = json_encode($this->cleanParams($d['type'], $d['params'] ?? []));
        $secret = $d['secret'] ?? null;
        $clear = ! empty($d['clear_secret']);
        unset($d['secret'], $d['clear_secret']);
        if ($secret !== null && $secret !== '') {
            $d['secret_enc'] = Crypt::encryptString($secret);
        } elseif ($clear) {
            $d['secret_enc'] = null;
        }
        if (in_array($d['type'], Monitor::SERVER_ONLY, true) && $d['runner'] !== 'server') {
            abort(422, __('SNMP, NSClient, printer and QNAP checks run only on the server.'));
        }
        if ($d['type'] === 'snmp' && ! preg_match('/^\.?[\d.]+$/', (string) (json_decode($d['params'], true)['oid'] ?? ''))) {
            abort(422, __('An SNMP check needs an OID (numbers and dots).'));
        }
        if ($d['type'] === 'nt' && empty(json_decode($d['params'], true)['variable'])) {
            abort(422, __('An NSClient check needs a variable.'));
        }
        if ($d['type'] === 'qnap' && empty(json_decode($d['params'], true)['what'])) {
            abort(422, __('A QNAP check needs an item.'));
        }
        if ($d['type'] === 'tcp' && empty($d['port'])) {
            abort(422, __('A TCP check needs a port.'));
        }
        foreach (['location_id' => 'it_locations', 'asset_id' => 'it_assets', 'isp_connection_id' => 'it_isp_connections'] as $k => $tb) {
            if (! empty($d[$k])) {
                abort_unless(DB::table($tb)->where('company_id', $cid)->where('id', $d[$k])->exists(), 422);
            }
        }
        if (empty($d['location_id']) && ! empty($d['asset_id'])) {
            $d['location_id'] = DB::table('it_assets')->where('id', $d['asset_id'])->value('location_id');
        }
        if ($d['runner'] === 'agent' && empty($d['location_id'])) {
            abort(422, __('A check run by the local agent needs a location.'));
        }
        $d['ssl_warn_days'] = $d['ssl_warn_days'] ?? 21;
        $d['target'] = trim($d['target']);

        return $d;
    }

    /** Only the params a type uses (scalars). */
    private function cleanParams(string $type, array $p): array
    {
        $keys = ['ping' => ['warnLoss', 'critLoss', 'packets'], 'snmp' => ['oid', 'label', 'w', 'c', 'expect', 'snmpVersion'],
            'nt' => ['variable', 'l', 'w', 'c', 'd'], 'printer' => ['snmpVersion'], 'qnap' => ['what', 'unit', 'w', 'c', 'max', 'min', 'snmpVersion', 'address']][$type] ?? [];
        $out = [];
        foreach ($keys as $k) {
            if (isset($p[$k]) && $p[$k] !== '' && is_scalar($p[$k])) {
                $out[$k] = is_string($p[$k]) ? mb_substr(trim($p[$k]), 0, 255) : $p[$k];
            }
        }
        if (isset($out['variable'])) {
            $out['variable'] = strtoupper($out['variable']);
        }

        return $out;
    }

    public function store(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $this->validated($request, $cid);
        $id = DB::table('it_monitor_checks')->insertGetId($d + ['company_id' => $cid, 'created_by' => $request->user('api')->id, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['id' => $id]);
    }

    public function update(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $c = $this->check($request, $id);
        $d = $this->validated($request, (int) $c->company_id);
        if ($d['type'] !== $c->type || $d['target'] !== $c->target || (int) ($d['port'] ?? 0) !== (int) $c->port || json_decode($d['params'], true) != (json_decode((string) $c->params, true) ?: [])) {
            $d += ['state' => null, 'hard_state' => null, 'attempt' => 0, 'state_type' => 'hard', 'last_output' => null, 'ack_at' => null, 'ack_by' => null, 'ack_note' => null];
        }
        DB::table('it_monitor_checks')->where('id', $c->id)->update($d + ['updated_at' => now()]);

        return response()->json(['success' => true]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $c = $this->check($request, $id);
        DB::table('it_monitor_results')->where('check_id', $c->id)->delete();
        DB::table('it_monitor_events')->where('check_id', $c->id)->delete();
        DB::table('it_monitor_checks')->where('id', $c->id)->delete();

        return response()->json(['success' => true]);
    }

    public function act(Request $request, int $id, string $action)
    {
        $this->allow($request, 'itadmin_monitor');
        $c = $this->check($request, $id);
        $uid = $request->user('api')->id;
        $ev = fn (string $kind, string $out) => DB::table('it_monitor_events')->insert(['company_id' => $c->company_id, 'check_id' => $c->id, 'location_id' => $c->location_id,
            'state' => (int) ($c->state ?? 0), 'prev_state' => $c->state, 'state_type' => $c->state_type, 'kind' => $kind, 'output' => mb_substr($out, 0, 500), 'user_id' => $uid, 'created_at' => now()]);
        switch ($action) {
            case 'ack':
                abort_unless($c->state !== null && (int) $c->state > 0, 422, __('Only a problem can be acknowledged.'));
                $note = (string) $request->input('note', '');
                DB::table('it_monitor_checks')->where('id', $c->id)->update(['ack_by' => $uid, 'ack_at' => now(), 'ack_note' => mb_substr($note, 0, 255)]);
                $ev('ack', 'Acknowledged' . ($note !== '' ? ": $note" : ''));
                break;
            case 'unack':
                DB::table('it_monitor_checks')->where('id', $c->id)->update(['ack_by' => null, 'ack_at' => null, 'ack_note' => null]);
                break;
            case 'downtime':
                $hours = (float) $request->input('hours', 0);
                $note = mb_substr((string) $request->input('note', ''), 0, 255);
                if ($hours <= 0) {
                    DB::table('it_monitor_checks')->where('id', $c->id)->update(['downtime_until' => null, 'downtime_note' => null]);
                    $ev('downtime', 'Downtime cancelled');
                } else {
                    $until = now()->addMinutes((int) round(min($hours, 24 * 30) * 60));
                    DB::table('it_monitor_checks')->where('id', $c->id)->update(['downtime_until' => $until, 'downtime_note' => $note]);
                    $ev('downtime', 'Downtime until ' . $until->format('Y-m-d H:i') . ($note !== '' ? ": $note" : ''));
                }
                break;
            case 'run':
                if ($c->runner !== 'server') {
                    return response()->json(['message' => __('This check runs on the local agent: it is checked again on the agent\'s next run.')]);
                }
                [$st, $ms, $out] = Monitor::runServer($c);
                Monitor::record($c, $st, $ms, $out);
                break;
        }

        return response()->json(['success' => true]);
    }

    /** One ping check (agent) for every active device with an IP of a location that has no check yet. */
    public function seed(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $loc = (int) $request->input('location_id');
        abort_unless(DB::table('it_locations')->where('company_id', $cid)->where('id', $loc)->exists(), 422);
        $has = DB::table('it_monitor_checks')->where('company_id', $cid)->whereNotNull('asset_id')->pluck('asset_id')->flip();
        $n = 0;
        $types = (array) $request->input('types', ['Firewall', 'Router', 'Switch', 'Access Point', 'Server', 'Printer', 'NAS', 'Phone System', 'Camera']);
        foreach (DB::table('it_assets')->where('company_id', $cid)->where('location_id', $loc)->where('status', 'Active')->whereNotNull('ip_address')->where('ip_address', '<>', '')
            ->when($types, fn ($q) => $q->whereIn('type', $types))->orderBy('asset_tag')->get(['id', 'asset_tag', 'type', 'ip_address']) as $a) {
            if (isset($has[$a->id])) {
                continue;
            }
            DB::table('it_monitor_checks')->insert(['company_id' => $cid, 'location_id' => $loc, 'asset_id' => $a->id, 'name' => ($a->asset_tag ?: $a->ip_address) . ' - PING',
                'type' => 'ping', 'target' => $a->ip_address, 'warn_ms' => 100, 'crit_ms' => 500, 'runner' => 'agent', 'interval_min' => 5, 'max_attempts' => 3,
                'created_by' => $request->user('api')->id, 'created_at' => now(), 'updated_at' => now()]);
            $n++;
        }

        return response()->json(['created' => $n]);
    }

    // ------------------------------------------------------------------ hosts (2026-12-24, HTD-IT v340)

    /**
     * The checks of one host, as the Hosts tab groups them: a device (asset_id) or, without a device, the Nagios host name or
     * the target (`nagios_host || target` on the screen).
     */
    private function hostChecks(Request $request, int $cid)
    {
        $d = $request->validate(['asset_id' => 'nullable|integer', 'host' => 'nullable|string|max:255']);
        $q = DB::table('it_monitor_checks')->where('company_id', $cid);
        if (! empty($d['asset_id'])) {
            return $q->where('asset_id', (int) $d['asset_id']);
        }
        abort_if(($d['host'] ?? '') === '', 422, __('Which host?'));

        return $q->whereNull('asset_id')->whereRaw("COALESCE(NULLIF(nagios_host, ''), target) = ?", [$d['host']]);
    }

    /** POST itadmin/monitoring/hosts/set {asset_id | host, field: location_id | type_override, value}: on every check of the host. */
    public function hostSet(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['field' => 'required|in:location_id,type_override', 'value' => 'nullable']);
        $v = $d['value'] ?? null;
        if ($d['field'] === 'location_id') {
            $v = $v ? (int) $v : null;
            abort_if($v && ! DB::table('it_locations')->where('company_id', $cid)->where('id', $v)->exists(), 422);
        } else {
            $v = $v ?: null;
            abort_if($v !== null && ! in_array($v, self::TYPE_OVERRIDES, true), 422);
        }
        $q = $this->hostChecks($request, $cid);
        if ($d['field'] === 'location_id' && ! $v && (clone $q)->where('runner', 'agent')->exists()) {
            abort(422, __('A check run by the local agent needs a location.'));
        }
        $n = $q->update([$d['field'] => $v, 'updated_at' => now()]);

        return response()->json(['updated' => $n]);
    }

    /**
     * POST itadmin/monitoring/hosts/clone {asset_id | host, target, name, asset_id_new?, location_id?} -- "Copy an existing device":
     * every check of the host again for a new address, the old address / name replaced in each target and check name. The copies
     * start as manual checks (no Nagios link) with no state.
     */
    public function hostClone(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['target' => 'required|string|max:255', 'name' => 'required|string|max:120', 'asset_id_new' => 'nullable|integer', 'location_id' => 'nullable|integer']);
        $src = $this->hostChecks($request, $cid)->orderBy('id')->get();
        abort_if($src->isEmpty(), 404);
        foreach (['asset_id_new' => 'it_assets', 'location_id' => 'it_locations'] as $k => $tb) {
            if (! empty($d[$k])) {
                abort_unless(DB::table($tb)->where('company_id', $cid)->where('id', $d[$k])->exists(), 422);
            }
        }
        $ping = $src->firstWhere('type', 'ping');
        $oldAddr = (string) ($ping->target ?? $src->first()->target);
        $oldName = (string) ($request->input('old_name') ?: ($src->first()->asset_id ? DB::table('it_assets')->where('id', $src->first()->asset_id)->value('asset_tag') : ($src->first()->nagios_host ?: $oldAddr)));
        $newAddr = trim($d['target']);
        $newName = trim($d['name']);
        $uid = $request->user('api')->id;
        $n = 0;
        foreach ($src as $c) {
            $row = (array) $c;
            unset($row['id']);
            $row['target'] = $oldAddr !== '' ? str_replace($oldAddr, $newAddr, (string) $c->target) : $newAddr;
            $row['name'] = mb_substr($oldName !== '' && str_contains((string) $c->name, $oldName) ? str_replace($oldName, $newName, (string) $c->name) : $newName . ' - ' . $c->name, 0, 150);
            $row['asset_id'] = $d['asset_id_new'] ?? null;
            if (! empty($d['location_id'])) {
                $row['location_id'] = (int) $d['location_id'];
            }
            $row = array_merge($row, ['source' => 'manual', 'nagios_host' => null, 'nagios_service' => null, 'state' => null, 'hard_state' => null, 'attempt' => 0,
                'state_type' => 'hard', 'last_check_at' => null, 'last_change_at' => null, 'last_ms' => null, 'last_output' => null, 'ack_by' => null, 'ack_at' => null,
                'ack_note' => null, 'downtime_until' => null, 'downtime_note' => null, 'created_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('it_monitor_checks')->insert($row);
            $n++;
        }

        return response()->json(['created' => $n]);
    }

    /**
     * GET itadmin/monitoring/hosts/panel {asset_id | host, tab: checks|alerts|log, period: 24h|7d|30d|all} -- HTD-IT v349 / v356: why a
     * host has its state (its checks, problems first), its alert history and the record of every check (it_monitor_results).
     */
    public function hostPanel(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $d = $request->validate(['tab' => 'nullable|in:checks,alerts,log', 'period' => 'nullable|in:24h,7d,30d,all']);
        $checks = $this->decorate($this->hostChecks($request, $cid)->orderByRaw('CASE WHEN enabled = 0 THEN 9 WHEN state IS NULL THEN 4 WHEN state = 0 THEN 5 ELSE 3 - state END')
            ->orderByRaw("type <> 'ping'")->orderBy('name')->get());
        abort_if(! $checks, 404);
        $ping = collect($checks)->firstWhere('type', 'ping') ?: $checks[0];
        $out = ['host' => ['name' => $checks[0]->asset ?: ($checks[0]->nagios_host ?: $ping->target), 'address' => $ping->target, 'location' => $ping->location, 'asset_id' => $checks[0]->asset_id],
            'checks' => $checks, 'mode' => Monitor::mode($cid), 'keep_days' => Monitor::KEEP_DAYS, 'can' => ['monitor' => $this->can($request, 'itadmin_monitor')]];
        $ids = array_column($checks, 'id');
        $from = ['24h' => now()->subDay(), '7d' => now()->subDays(7), '30d' => now()->subDays(30), 'all' => null][$d['period'] ?? '7d'];
        if (($d['tab'] ?? '') === 'alerts') {
            $q = DB::table('it_monitor_events as e')->join('it_monitor_checks as c', 'c.id', '=', 'e.check_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
                ->where('e.company_id', $cid)->whereIn('e.check_id', $ids)->when($from, fn ($q) => $q->where('e.created_at', '>=', $from));
            $out['total'] = (clone $q)->count();
            $out['rows'] = $q->orderByDesc('e.created_at')->orderByDesc('e.id')->limit(1000)
                ->get(['e.id', 'e.created_at', 'e.kind', 'e.state', 'e.prev_state', 'e.output', 'e.notified', 'c.name as check_name', 'u.username as user']);
        } elseif (($d['tab'] ?? '') === 'log') {
            $q = DB::table('it_monitor_results as r')->join('it_monitor_checks as c', 'c.id', '=', 'r.check_id')->whereIn('r.check_id', $ids)
                ->when($from, fn ($q) => $q->where('r.checked_at', '>=', $from));
            $out['total'] = (clone $q)->count();
            $out['rows'] = $q->orderByDesc('r.checked_at')->orderByDesc('r.id')->limit(1000)->get(['r.id', 'r.checked_at', 'r.state', 'r.ms', 'r.output', 'c.name as check_name', 'c.type'])
                ->map(function ($r) {
                    // the exact round trip when the check wrote it ("RTA = 0.42 ms"), else the stored whole milliseconds
                    $r->rta = $r->type === 'ping' && preg_match('/rta\s*=?\s*([\d.]+)\s*ms/i', (string) $r->output, $m) ? (float) $m[1] : $r->ms;

                    return $r;
                });
        }

        return response()->json($out);
    }

    /**
     * POST itadmin/monitoring/hosts/from-ips {network_id, items: [{ip, asset_id?}]} -- HTD-IT v353 "Add to Monitor" of a network's IP
     * list: a ping check per IP (device, gateway or free IP), run by the location's agent (Hostinger has no ICMP), alert after 2
     * failures in a row. An IP already watched at that location is skipped.
     */
    public function hostsFromIps(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['network_id' => 'required|integer', 'items' => 'required|array|min:1|max:500', 'items.*.ip' => 'required|ipv4', 'items.*.asset_id' => 'nullable|integer']);
        $n = DB::table('it_networks')->where('company_id', $cid)->where('id', $d['network_id'])->first();
        abort_unless($n, 404);
        $watched = array_flip(self::monitoredIps($cid, $n->location_id));
        $assets = DB::table('it_assets')->where('company_id', $cid)->whereIn('id', array_filter(array_column($d['items'], 'asset_id')) ?: [0])->get(['id', 'asset_tag', 'details'])->keyBy('id');
        $added = $skipped = 0;
        foreach ($d['items'] as $it) {
            $ip = $it['ip'];
            abort_unless(\App\Support\ItAdmin\ItAssets::contains($n, $ip), 422, __(':ip is not inside :net.', ['ip' => $ip, 'net' => "$n->network_address/$n->cidr"]));
            if (isset($watched[$ip])) {
                $skipped++;
                continue;
            }
            $watched[$ip] = true;
            $a = ! empty($it['asset_id']) ? ($assets[$it['asset_id']] ?? abort(422, __('Not found in this company.'))) : null;
            $name = $a ? ($a->asset_tag ?: (json_decode((string) $a->details, true)['hostname'] ?? null) ?: $ip) : $ip;
            DB::table('it_monitor_checks')->insert(['company_id' => $cid, 'location_id' => $n->location_id, 'asset_id' => $a->id ?? null, 'name' => mb_substr($name, 0, 140) . ' - PING',
                'type' => 'ping', 'target' => $ip, 'warn_ms' => 100, 'crit_ms' => 500, 'runner' => 'agent', 'interval_min' => 1, 'retry_min' => 1, 'max_attempts' => 2,
                'created_by' => $request->user('api')->id, 'created_at' => now(), 'updated_at' => now()]);
            $added++;
        }
        $agent = DB::table('it_monitor_agents')->where('company_id', $cid)->where('location_id', $n->location_id)->where('status', 'active')->exists();

        return response()->json(['added' => $added, 'skipped' => $skipped, 'agent' => $agent]);
    }

    /** The addresses with a check at a location (private IPs repeat between locations, so never company-wide). */
    public static function monitoredIps(int $cid, $locationId): array
    {
        return DB::table('it_monitor_checks')->where('company_id', $cid)->where(fn ($q) => $q->where('location_id', $locationId)->orWhereNull('location_id'))->distinct()->pluck('target')->all();
    }

    // ------------------------------------------------------------------ NSClient++ installer (2026-12-24, HTD-IT v340)

    /** The IPs NSClient++ must let in: Setup -> NSClient allowed hosts (comma separated). */
    private function allowedIps(int $cid): array
    {
        $raw = (string) (Monitor::settings($cid)->nsclient_allowed_hosts ?? '');

        return array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)), fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) || preg_match('/^[\w.-]+$/', $ip))));
    }

    /** The NSClient++ MSI hosted with Murano (storage/app/itadmin/nsclient, then KT-TOOLS/Nagios on a dev PC), or null. */
    private function agentFile(): ?string
    {
        foreach ([storage_path('app/itadmin/nsclient'), base_path('KT-TOOLS/Nagios')] as $dir) {
            $files = is_dir($dir) ? (glob($dir . DIRECTORY_SEPARATOR . '*.{msi,MSI}', GLOB_BRACE) ?: []) : [];
            if ($files) {
                return $files[0];
            }
        }

        return null;
    }

    /** GET itadmin/monitoring/installer: what the ZIP will carry (for the Setup tab). */
    public function installerInfo(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $f = $this->agentFile();

        return response()->json(['allowed' => $this->allowedIps($cid), 'port' => (int) (Monitor::settings($cid)->nsclient_port ?? 12489),
            'msi' => $f ? basename($f) : null, 'msi_size' => $f ? filesize($f) : null, 'download_url' => self::NSCP_URL,
            'password_set' => ! empty(Monitor::settings($cid)->nsclient_password_enc)]);
    }

    /**
     * GET itadmin/monitoring/installer-zip: ONE ZIP for the Windows PC -- the self-elevating .cmd (installs NSClient++ from the
     * MSI next to it, or downloads it from the official site, adds the allowed hosts, port, password and modules, restarts the
     * service), the MSI when Murano hosts it, and a README. The password goes only inside the file, never to a log.
     */
    public function installerZip(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        abort_if(! $this->allowedIps($cid), 422, __('Set the NSClient allowed hosts first (Setup -> Settings).'));
        $msi = $this->agentFile();
        $tmp = tempnam(sys_get_temp_dir(), 'itmon');
        $zip = new \ZipArchive();
        abort_if($zip->open($tmp, \ZipArchive::OVERWRITE) !== true, 500, 'Could not build the zip.');
        $zip->addFromString('monitor-install.cmd', $this->installBatchText($cid));
        if ($msi) {
            $zip->addFile($msi, 'nsclient-setup.msi');
        }
        $zip->addFromString('README.txt', $this->installReadme($cid, (bool) $msi));
        $zip->close();

        return response()->download($tmp, 'monitor-install.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }

    private function installReadme(int $cid, bool $hasMsi): string
    {
        $allowed = implode(',', $this->allowedIps($cid));
        $port = (int) (Monitor::settings($cid)->nsclient_port ?? 12489);

        return implode("\r\n", [
            'IT Admin - Monitoring: NSClient++ setup', '=======================================', '',
            'Sets up a Windows PC / server so the monitor (' . $allowed . ') can read it (CPU, disk, memory, services, uptime).', '',
            $hasMsi ? 'Included: nsclient-setup.msi (the NSClient++ installer).' : 'The NSClient++ installer is not included: the .cmd downloads it from ' . self::NSCP_URL . '.', '',
            'STEPS', '-----',
            '1. EXTRACT this zip to a folder on the Windows PC (do not run it from inside the zip).',
            '2. Right-click monitor-install.cmd -> Run as administrator (or double-click and click "Yes").',
            '3. It installs NSClient++ if missing, allows ' . $allowed . ', opens port ' . $port . ' and restarts the service.',
            '4. Done - the monitor reads this PC on its next check.', '',
            'WHAT IT WRITES in nsclient.ini (to do it by hand)', '-------------------------------------------------',
            '[/settings/default]         allowed hosts = ' . $allowed,
            '[/settings/NSClient/server] allowed hosts = ' . $allowed,
            '[/settings/NSClient/server] port = ' . $port,
            '[/modules]                  NSClientServer = enabled',
            'Then restart the NSClient++ service (net stop nscp & net start nscp).',
        ]) . "\r\n";
    }

    /** The .cmd: self-elevate, then decode the PowerShell (base64 in an env var, far from cmd's 8191-char limit) and run it. */
    private function installBatchText(int $cid): string
    {
        $b64 = base64_encode($this->installPsScript($cid));

        return implode("\r\n", [
            '@echo off', 'setlocal', 'title IT Admin - Monitoring: NSClient++ setup',
            'net session >nul 2>&1', 'if errorlevel 1 (', '  echo Asking Windows for administrator rights - click "Yes"...',
            "  powershell -NoProfile -Command \"Start-Process -FilePath '%~f0' -Verb RunAs\" >nul 2>&1", '  exit /b', ')',
            'echo.', 'echo  Setting up NSClient++ so the monitor can read this PC', 'echo.',
            'set "PS=%TEMP%\\monitor-install.ps1"', 'set "MON_AGENTDIR=%~dp0"', 'set "B64=' . $b64 . '"',
            'powershell -NoProfile -Command "[IO.File]::WriteAllBytes($env:PS,[Convert]::FromBase64String($env:B64))"',
            'powershell -NoProfile -ExecutionPolicy Bypass -File "%PS%"', 'del "%PS%" >nul 2>&1', 'echo.', 'pause',
        ]) . "\r\n";
    }

    /** The PowerShell the .cmd runs (HTD-IT's installPsScript): install if missing, allowed hosts, port, password, modules, restart. */
    private function installPsScript(int $cid): string
    {
        $s = Monitor::settings($cid);
        $ips = $this->allowedIps($cid);
        $pass = '';
        try {
            $pass = $s->nsclient_password_enc ? Crypt::decryptString($s->nsclient_password_enc) : '';
        } catch (\Throwable $e) {
            $pass = '';
        }
        $ps = <<<'PS'
$ErrorActionPreference='Stop'
$ips=@(__IPS__)
$agentUrl='__URL__'
$port='__PORT__'
$pass=__PASS__
function Say($m){Write-Host $m}
Say 'IT Admin - Monitoring: NSClient++ setup'
$dirs=@("$env:ProgramFiles\NSClient++","${env:ProgramFiles(x86)}\NSClient++")
function FindIni{foreach($d in $dirs){foreach($f in @('nsclient.ini','NSC.ini')){$p=Join-Path $d $f;if(Test-Path $p){return $p}}};return $null}
$ini=FindIni
if(-not $ini){
 $msi=$null
 if($env:MON_AGENTDIR -and (Test-Path $env:MON_AGENTDIR)){
  foreach($pat in @('nsclient-setup.msi','*.msi')){
   $c=Get-ChildItem -LiteralPath $env:MON_AGENTDIR -Filter $pat -File -ErrorAction SilentlyContinue | Select-Object -First 1
   if($c){$msi=$c.FullName;break}
  }
 }
 if($msi){Say "Installing NSClient++ from the file next to this installer: $msi"}
 else{
  Say 'NSClient++ not installed - downloading it...'
  $msi=Join-Path $env:TEMP 'nsclient-setup.msi'
  try{[Net.ServicePointManager]::SecurityProtocol=[Net.SecurityProtocolType]::Tls12;Invoke-WebRequest -Uri $agentUrl -OutFile $msi -UseBasicParsing}
  catch{Say "ERROR downloading $agentUrl";Say $_.Exception.Message;Say 'Install NSClient++ by hand and run this again.';return}
 }
 Say 'Installing NSClient++ silently...'
 Start-Process msiexec.exe -ArgumentList @('/i',"`"$msi`"",'/qn','/norestart','ADDLOCAL=ALL',"ALLOWED_HOSTS=`"$($ips -join ',')`"",'CONF_NSCLIENT=1','MONITORING_TOOL=none') -Wait
 Start-Sleep -Seconds 3;$ini=FindIni
 if(-not $ini){Say 'ERROR: NSClient++ did not install.';return}
}
Say "Config file: $ini"
Copy-Item -LiteralPath $ini -Destination ($ini + '.bak') -Force
$lines=[System.Collections.Generic.List[string]]::new()
((Get-Content -LiteralPath $ini -Raw) -split "`r?`n")|ForEach-Object{$lines.Add($_)}
function Range($s){$a=-1;for($i=0;$i -lt $lines.Count;$i++){if($lines[$i].Trim() -eq $s){$a=$i;break}};if($a -lt 0){return @(-1,-1)};$b=$lines.Count;for($i=$a+1;$i -lt $lines.Count;$i++){if($lines[$i].Trim() -match '^\[.*\]$'){$b=$i;break}};return @($a,$b)}
function GetK($s,$k){$r=Range $s;if($r[0] -lt 0){return ''};for($i=$r[0]+1;$i -lt $r[1];$i++){if($lines[$i] -match ('^\s*'+[regex]::Escape($k)+'\s*=\s*(.*)$')){return $Matches[1].Trim()}};return ''}
function SetK($s,$k,$v){$r=Range $s;if($r[0] -lt 0){if($lines.Count -gt 0 -and $lines[$lines.Count-1].Trim() -ne ''){$lines.Add('')};$lines.Add($s);$lines.Add("$k = $v");return};for($i=$r[0]+1;$i -lt $r[1];$i++){if($lines[$i] -match ('^\s*'+[regex]::Escape($k)+'\s*=')){$lines[$i]="$k = $v";return}};$lines.Insert($r[0]+1,"$k = $v")}
foreach($sec in @('[/settings/default]','[/settings/NSClient/server]')){
 $set=@();$cur=GetK $sec 'allowed hosts'
 if($cur){($cur -split ',')|ForEach-Object{$t=$_.Trim();if($t){$set+=$t}}}
 foreach($ip in $ips){if($set -notcontains $ip){$set+=$ip}}
 SetK $sec 'allowed hosts' ($set -join ',')
}
SetK '[/settings/NSClient/server]' 'port' $port
if($pass){SetK '[/settings/NSClient/server]' 'password' $pass;Say 'NSClient password set to match the monitor.'}
SetK '[/modules]' 'NSClientServer' 'enabled'
foreach($mod in @('CheckSystem','CheckDisk','CheckHelpers','CheckEventLog','CheckExternalScripts')){SetK '[/modules]' $mod 'enabled'}
[System.IO.File]::WriteAllText($ini,($lines -join "`r`n"),(New-Object System.Text.UTF8Encoding($false)))
Say 'Allowed hosts, port and modules updated (backup: nsclient.ini.bak).'
try{New-NetFirewallRule -DisplayName 'NSClient++ (monitor)' -Direction Inbound -Protocol TCP -LocalPort $port -RemoteAddress $ips -Action Allow -ErrorAction SilentlyContinue | Out-Null}catch{}
$svc=Get-Service -Name 'nscp' -ErrorAction SilentlyContinue
if(-not $svc){$svc=Get-Service -ErrorAction SilentlyContinue|Where-Object{$_.DisplayName -like 'NSClient*'}|Select-Object -First 1}
if($svc){Restart-Service -Name $svc.Name -Force;Say "Service $($svc.Name) restarted."}else{Say 'WARNING: NSClient++ service not found - start it by hand.'}
Say ''
Say 'DONE. This PC now lets the monitor in.'
PS;

        return str_replace(['__IPS__', '__URL__', '__PORT__', '__PASS__'],
            ["'" . implode("','", array_map(fn ($ip) => str_replace("'", "''", $ip), $ips)) . "'", self::NSCP_URL, (string) (int) ($s->nsclient_port ?? 12489), "'" . str_replace("'", "''", $pass) . "'"], $ps);
    }

    // ------------------------------------------------------------------ the local agent

    public function agentInstall(Request $request, int $locationId)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        abort_unless(DB::table('it_locations')->where('company_id', $cid)->where('id', $locationId)->exists(), 404);
        $every = (int) $request->validate(['every' => 'required|integer|in:1,2,3,5,10,15'])['every'];
        DB::table('it_monitor_agents')->where('company_id', $cid)->where('location_id', $locationId)->where('status', 'active')
            ->update(['status' => 'revoked', 'token_hash' => null, 'token_enc' => null, 'updated_at' => now()]);
        $token = Str::random(48);
        DB::table('it_monitor_agents')->insert(['company_id' => $cid, 'location_id' => $locationId, 'token_hash' => hash('sha256', $token), 'token_enc' => Crypt::encryptString($token),
            'every_min' => $every, 'status' => 'active', 'created_by' => $request->user('api')->id, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['command' => $this->installCommand($token, $every)]);
    }

    public function agentRevoke(Request $request, int $locationId)
    {
        $this->allow($request, 'itadmin_manage');
        DB::table('it_monitor_agents')->where('company_id', $this->company($request))->where('location_id', $locationId)->where('status', 'active')
            ->update(['status' => 'revoked', 'token_hash' => null, 'token_enc' => null, 'updated_at' => now()]);

        return response()->json(['success' => true]);
    }

    /**
     * The one line (cmd, as administrator) that installs the agent: C:\MURANO-MONITOR\run.cmd + the task ITAdmin-Monitoring as
     * SYSTEM, at startup and every N minutes. run.cmd downloads the current script (the location's checks are inside it) and
     * runs it; a stopped agent (MURANO-REVOKED) removes its own task and files.
     */
    private function installCommand(string $token, int $every): string
    {
        $url = PublicUrl::server() . '/api/itadmin-monitor/agent';
        $D = self::PC_DIR;
        $T = self::TASK;
        $runCmd = ['@echo off', "cd /d $D",
            'curl -s -m 60 -H X-Monitor-Token:' . $token . " $url -o monitor.new",
            "findstr MURANO-REVOKED monitor.new >nul 2>nul && (schtasks /delete /tn $T /f >nul & del /q monitor.ps1 monitor.new run.cmd & exit /b)",
            'findstr /l MURANO-MONITOR monitor.new >nul 2>nul && move /y monitor.new monitor.ps1 >nul',
            'del /q monitor.new 2>nul',
            "if exist $D\\monitor.ps1 powershell -NoProfile -ExecutionPolicy Bypass -File $D\\monitor.ps1"];
        $lines = implode(',', array_map(fn ($l) => "'" . str_replace("'", "''", $l) . "'", $runCmd));

        return 'powershell -NoProfile -ExecutionPolicy Bypass -Command "'
            . "New-Item -ItemType Directory -Force $D | Out-Null; "
            . "Set-Content -Path $D\\run.cmd -Encoding ASCII -Value @($lines); "
            . "\$a = New-ScheduledTaskAction -Execute 'cmd.exe' -Argument '/c $D\\run.cmd'; "
            . "\$t1 = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes $every); "
            . "\$t2 = New-ScheduledTaskTrigger -AtStartup; "
            . "\$p = New-ScheduledTaskPrincipal -UserId 'NT AUTHORITY\\SYSTEM' -LogonType ServiceAccount -RunLevel Highest; "
            . "\$s = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 10); "
            . "Register-ScheduledTask -TaskName '$T' -Description 'IT Admin monitoring agent - every $every min, runs as SYSTEM' -Action \$a -Trigger @(\$t1, \$t2) -Principal \$p -Settings \$s -Force | Out-Null; "
            . "Start-ScheduledTask -TaskName '$T'; "
            . "Write-Host 'IT Admin monitoring agent installed: every $every minutes, as SYSTEM. First run started.'"
            . '"';
    }

    private function agentByToken(Request $request): ?object
    {
        $token = (string) $request->header('X-Monitor-Token');
        if (strlen($token) !== 48) {
            return null;
        }

        return DB::table('it_monitor_agents')->where('token_hash', hash('sha256', $token))->where('status', 'active')->first();
    }

    /** Public: the script the agent's task downloads on every run. */
    public function agentScript(Request $request)
    {
        $a = $this->agentByToken($request);
        if (! $a) {
            return response("MURANO-REVOKED\r\n", 403, ['Content-Type' => 'text/plain']);
        }

        return response(Monitor::agentScript(Monitor::agentChecks((int) $a->company_id, (int) $a->location_id), PublicUrl::server() . '/api/itadmin-monitor/results',
            (string) $request->header('X-Monitor-Token')), 200, ['Content-Type' => 'text/plain']);
    }

    /** Public: the agent's results (JSON {computer, results: [{id, ok, ms, out, days}]}). */
    public function agentResults(Request $request)
    {
        $a = $this->agentByToken($request);
        if (! $a) {
            return response()->json(['message' => 'MURANO-REVOKED'], 403);
        }
        if (Monitor::mode((int) $a->company_id) === Monitor::MODE_NAGIOS) {   // the company reads its Nagios: results not recorded
            DB::table('it_monitor_agents')->where('id', $a->id)->update(['last_seen_at' => now(), 'stale_alerted' => 0, 'updated_at' => now()]);

            return response()->json(['received' => 0, 'mode' => 'nagios']);
        }
        DB::table('it_monitor_agents')->where('id', $a->id)->update(['last_seen_at' => now(), 'stale_alerted' => 0, 'last_ip' => $request->ip(),
            'computer' => mb_substr((string) $request->input('computer', ''), 0, 100) ?: null, 'updated_at' => now()]);
        $results = $request->input('results');
        if (isset($results['id'])) {
            $results = [$results];   // ConvertTo-Json writes a one-item array as an object
        }
        $n = 0;
        $checks = DB::table('it_monitor_checks')->where('company_id', $a->company_id)->where('location_id', $a->location_id)->where('runner', 'agent')->where('enabled', 1)->get()->keyBy('id');
        foreach ((array) $results as $r) {
            $c = is_array($r) ? ($checks[(int) ($r['id'] ?? 0)] ?? null) : null;
            if (! $c) {
                continue;
            }
            [$st, $ms, $out] = Monitor::fromAgent($c, $r);
            Monitor::record($c, $st, $ms, $out);
            $n++;
        }

        return response()->json(['received' => $n]);
    }

    // ------------------------------------------------------------------ settings, mode switch, Nagios (2026-12-20, from HTD-IT)

    /** The company's monitoring settings (secrets only as "set / not set") and its Nagios servers. */
    public function settings(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $cid = $this->company($request);
        $s = Monitor::settings($cid);

        return response()->json([
            'mode' => Monitor::mode($cid), 'snmp_version' => (int) ($s->snmp_version ?? 1), 'nsclient_port' => (int) ($s->nsclient_port ?? 12489),
            'snmp_community_set' => ! empty($s->snmp_community_enc), 'nsclient_password_set' => ! empty($s->nsclient_password_enc),
            'nsclient_allowed_hosts' => (string) ($s->nsclient_allowed_hosts ?? ''),
            'nagios' => DB::table('it_monitor_nagios')->where('company_id', $cid)->orderBy('name')
                ->get(['id', 'name', 'url', 'username', 'verify_ssl', 'last_import_at', 'password_enc'])
                ->map(function ($n) {
                    $n->password_set = ! empty($n->password_enc);
                    unset($n->password_enc);

                    return $n;
                }),
            'imported' => DB::table('it_monitor_checks')->where('company_id', $cid)->where('source', 'like', 'nagios:%')->count(),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['mode' => 'required|in:murano,nagios', 'snmp_version' => 'required|in:1,2', 'nsclient_port' => 'required|integer|min:1|max:65535',
            'snmp_community' => 'nullable|string|max:255', 'nsclient_password' => 'nullable|string|max:255', 'clear_snmp_community' => 'boolean', 'clear_nsclient_password' => 'boolean',
            'nsclient_allowed_hosts' => ['nullable', 'string', 'max:255', 'regex:/^[\w.\-]+(\s*,\s*[\w.\-]+)*$/']]);
        if ($d['mode'] === 'nagios' && ! DB::table('it_monitor_nagios')->where('company_id', $cid)->exists()) {
            abort(422, __('Add a Nagios server first.'));
        }
        $row = ['mode' => $d['mode'], 'snmp_version' => (int) $d['snmp_version'], 'nsclient_port' => (int) $d['nsclient_port'], 'updated_by' => $request->user('api')->id, 'updated_at' => now()];
        if ($request->has('nsclient_allowed_hosts') && \Illuminate\Support\Facades\Schema::hasColumn('it_monitor_settings', 'nsclient_allowed_hosts')) {
            $row['nsclient_allowed_hosts'] = trim(preg_replace('/\s*,\s*/', ',', (string) ($d['nsclient_allowed_hosts'] ?? ''))) ?: null;
        }
        foreach (['snmp_community', 'nsclient_password'] as $k) {
            if (! empty($d[$k])) {
                $row[$k . '_enc'] = Crypt::encryptString($d[$k]);
            } elseif (! empty($d['clear_' . $k])) {
                $row[$k . '_enc'] = null;
            }
        }
        DB::table('it_monitor_settings')->updateOrInsert(['company_id' => $cid], $row + (DB::table('it_monitor_settings')->where('company_id', $cid)->exists() ? [] : ['created_at' => now()]));
        Monitor::forgetSettings();

        return response()->json(['success' => true]);
    }

    public function saveNagios(Request $request, ?int $id = null)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        $d = $request->validate(['name' => 'required|string|max:100', 'url' => 'required|url|max:255', 'username' => 'nullable|string|max:100',
            'password' => 'nullable|string|max:255', 'verify_ssl' => 'boolean']);
        $row = ['name' => $d['name'], 'url' => rtrim($d['url'], '/'), 'username' => $d['username'] ?? null, 'verify_ssl' => ! empty($d['verify_ssl']), 'updated_at' => now()];
        if (! empty($d['password'])) {
            $row['password_enc'] = Crypt::encryptString($d['password']);
        }
        if ($id) {
            abort_unless(DB::table('it_monitor_nagios')->where('company_id', $cid)->where('id', $id)->update($row) || DB::table('it_monitor_nagios')->where('company_id', $cid)->where('id', $id)->exists(), 404);
        } else {
            $id = DB::table('it_monitor_nagios')->insertGetId($row + ['company_id' => $cid, 'created_by' => $request->user('api')->id, 'created_at' => now()]);
        }

        return response()->json(['id' => $id]);
    }

    public function deleteNagios(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $cid = $this->company($request);
        abort_unless(DB::table('it_monitor_nagios')->where('company_id', $cid)->where('id', $id)->delete(), 404);
        if (! DB::table('it_monitor_nagios')->where('company_id', $cid)->exists()) {
            DB::table('it_monitor_settings')->where('company_id', $cid)->update(['mode' => Monitor::MODE_MURANO, 'updated_at' => now()]);
        }

        return response()->json(['success' => true]);
    }

    /** Import the hosts / services of one Nagios server as checks: a dry run (counts) unless force. */
    public function importNagios(Request $request, int $id)
    {
        $this->allow($request, 'itadmin_manage');
        $srv = DB::table('it_monitor_nagios')->where('company_id', $this->company($request))->where('id', $id)->first();
        abort_unless($srv, 404);
        try {
            $r = (new NagiosImport($srv, (int) $request->user('api')->id))->run($request->boolean('force'));
        } catch (\Throwable $e) {
            abort(422, $e->getMessage());
        }

        return response()->json($r + ['applied' => $request->boolean('force')]);
    }

    /** "nagios" mode: the live hosts / services of every Nagios server of the company (problems first). */
    public function nagiosStatus(Request $request)
    {
        $this->allow($request, 'itadmin_view');
        $rows = [];
        $errors = [];
        foreach (DB::table('it_monitor_nagios')->where('company_id', $this->company($request))->orderBy('name')->get() as $srv) {
            $n = new Nagios($srv);
            if ($request->boolean('fresh')) {
                $n->forget();
            }
            try {
                $rows = array_merge($rows, $n->hosts(), $n->services());
            } catch (\Throwable $e) {
                $errors[] = $srv->name . ': ' . $e->getMessage();
            }
        }
        $rank = ['DOWN' => 0, 'CRITICAL' => 0, 'UNREACHABLE' => 1, 'WARNING' => 2, 'UNKNOWN' => 3, 'PENDING' => 4, 'UP' => 5, 'OK' => 5];
        usort($rows, fn ($a, $b) => [$rank[$a['state']] ?? 9, $a['host'], (string) $a['service']] <=> [$rank[$b['state']] ?? 9, $b['host'], (string) $b['service']]);
        $t = ['up' => 0, 'down' => 0, 'ok' => 0, 'warning' => 0, 'critical' => 0, 'unknown' => 0, 'pending' => 0];
        foreach ($rows as $r) {
            $k = strtolower($r['state'] === 'UNREACHABLE' ? 'DOWN' : $r['state']);
            if (isset($t[$k])) {
                $t[$k]++;
            }
        }

        return response()->json(['rows' => $rows, 'tiles' => $t, 'errors' => $errors]);
    }
}
