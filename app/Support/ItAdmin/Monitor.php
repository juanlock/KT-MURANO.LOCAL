<?php

namespace App\Support\ItAdmin;

use App\Support\CompanyMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * IT Admin -> Monitoring engine (2026-12-13): Murano's own Nagios-like monitor. 2026-12-20: HTD-IT's engine merged in --
 * ssh / snmp / nt (NSClient) / printer / qnap checks (MonitorChecks + Snmp), server ping, retry interval, per-company settings
 * and the mode switch (murano = these checks | nagios = read the company's Nagios servers, App\Support\ItAdmin\Nagios).
 *
 * States as Nagios: 0 OK, 1 WARNING, 2 CRITICAL, 3 UNKNOWN (null = pending, never checked). A problem first is SOFT and is
 * re-checked up to max_attempts times; only then it is HARD -- an alert (it_monitor_events) and, unless acknowledged or in
 * downtime, an e-mail to the company's users with itadmin_monitor. A hard problem going back to OK is a recovery (alert +
 * e-mail). Response times go to it_monitor_results (45 days kept) with the status text: the charts and the host panel's Check log.
 *
 * Runners: 'server' (this class, from itadmin:monitor every 10 minutes -- Hostinger has no ICMP, so ping is agent-only) and
 * 'agent' (the PowerShell task on a PC of the location, ItMonitorController::agentScript / agentResults).
 */
class Monitor
{
    public const TYPES = ['ping', 'tcp', 'http', 'ssl', 'dns', 'ssh', 'snmp', 'nt', 'printer', 'qnap'];

    /** SNMP / NSClient checks (2026-12-20, from HTD-IT): only the server runner (the agent's PowerShell does not speak them). */
    public const SERVER_ONLY = ['snmp', 'nt', 'printer', 'qnap'];

    /** Monitoring mode per company (it_monitor_settings.mode): Murano's own engine, or reading the company's Nagios servers. */
    public const MODE_MURANO = 'murano';

    public const MODE_NAGIOS = 'nagios';

    private static array $settings = [];

    /** The company's monitoring settings (a default row when it has none yet). Secrets stay encrypted here. */
    public static function settings(int $companyId): object
    {
        if (! array_key_exists($companyId, self::$settings)) {
            $row = \Illuminate\Support\Facades\Schema::hasTable('it_monitor_settings') ? DB::table('it_monitor_settings')->where('company_id', $companyId)->first() : null;
            self::$settings[$companyId] = $row ?: (object) ['company_id' => $companyId, 'mode' => self::MODE_MURANO, 'snmp_community_enc' => null, 'snmp_version' => 1,
                'nsclient_password_enc' => null, 'nsclient_port' => 12489];
        }

        return self::$settings[$companyId];
    }

    public static function forgetSettings(): void
    {
        self::$settings = [];
    }

    public static function mode(int $companyId): string
    {
        return self::settings($companyId)->mode === self::MODE_NAGIOS ? self::MODE_NAGIOS : self::MODE_MURANO;
    }

    private static function decrypt(?string $enc): ?string
    {
        if (! $enc) {
            return null;
        }
        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($enc);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** The params of a check with its secrets (decrypted in memory only): the check's own secret first, else the company's. */
    public static function params(object $c): array
    {
        $p = is_array($c->params ?? null) ? $c->params : (json_decode((string) ($c->params ?? ''), true) ?: []);
        $s = self::settings((int) $c->company_id);
        $own = self::decrypt($c->secret_enc ?? null);
        if (in_array($c->type, ['snmp', 'printer', 'qnap'], true)) {
            $p['community'] = $own ?? self::decrypt($s->snmp_community_enc);
            $p['snmpVersion'] = (int) ($p['snmpVersion'] ?? $s->snmp_version ?? 1);
        }
        if ($c->type === 'nt') {
            $p['password'] = $own ?? self::decrypt($s->nsclient_password_enc);
            $p['port'] = (int) ($c->port ?: ($p['port'] ?? $s->nsclient_port ?? 12489));
        }
        if ($c->port && in_array($c->type, ['ssh', 'tcp'], true)) {
            $p['port'] = (int) $c->port;
        }

        return $p;
    }

    public const STATES = [0 => 'OK', 1 => 'WARNING', 2 => 'CRITICAL', 3 => 'UNKNOWN'];

    public const STATE_CODE = ['OK' => 0, 'WARNING' => 1, 'CRITICAL' => 2, 'UNKNOWN' => 3];

    /** An agent silent this long: its checks go UNKNOWN (and one alert). */
    public const AGENT_STALE_MIN = 20;

    public const KEEP_DAYS = 45;

    /** Records one result of a check: soft / hard logic, alert, e-mail. Returns the event id when an alert was made. */
    public static function record(object $c, int $state, ?int $ms, string $output, ?\DateTimeInterface $at = null): ?int
    {
        $at = $at ? \Illuminate\Support\Carbon::instance($at) : now();
        $state = max(0, min(3, $state));
        $output = mb_substr(trim($output), 0, 500);
        DB::table('it_monitor_results')->insert(['check_id' => $c->id, 'checked_at' => $at, 'state' => $state, 'ms' => $ms, 'output' => $output ?: null]);

        $prevHard = $c->hard_state;
        $u = ['state' => $state, 'last_check_at' => $at, 'last_ms' => $ms, 'last_output' => $output, 'updated_at' => now()];
        $event = null;
        if ($state === 0) {
            $u['attempt'] = 0;
            $u['state_type'] = 'hard';
            $u['hard_state'] = 0;
            if ($c->state !== 0 && $c->state !== null) {
                $u['last_change_at'] = $at;
            }
            if ($prevHard !== null && (int) $prevHard !== 0) {
                $event = 'recovery';
                $u['ack_by'] = null;
                $u['ack_at'] = null;
                $u['ack_note'] = null;
            } elseif ($c->state === null) {
                $u['last_change_at'] = $at;
            }
        } else {
            $attempt = ($c->state !== null && (int) $c->state !== 0) ? min((int) $c->attempt + 1, 255) : 1;
            $max = max(1, (int) $c->max_attempts);
            $u['attempt'] = $attempt;
            if ($c->state === null || (int) $c->state !== $state) {
                $u['last_change_at'] = $at;
            }
            if ($attempt >= $max) {
                $u['state_type'] = 'hard';
                $u['hard_state'] = $state;
                if ($prevHard === null || (int) $prevHard !== $state) {
                    $event = 'alert';
                    $u['ack_by'] = null;     // an acknowledgement covers one problem state; a new one needs a new ack
                    $u['ack_at'] = null;
                    $u['ack_note'] = null;
                }
            } else {
                $u['state_type'] = 'soft';
            }
        }
        DB::table('it_monitor_checks')->where('id', $c->id)->update($u);
        if (! $event) {
            return null;
        }
        $id = DB::table('it_monitor_events')->insertGetId(['company_id' => $c->company_id, 'check_id' => $c->id, 'location_id' => $c->location_id,
            'state' => $state, 'prev_state' => $prevHard, 'state_type' => 'hard', 'kind' => $event, 'output' => $output, 'created_at' => $at]);
        $silenced = $c->downtime_until && now()->lt($c->downtime_until);
        if ($c->notify && ! $silenced) {
            self::notify($c, $state, $prevHard, $output, $event);
            DB::table('it_monitor_events')->where('id', $id)->update(['notified' => 1]);
        }

        return $id;
    }

    /** E-mail of a hard change to the company's users that have itadmin_monitor (a dev PC's DevMailGuard keeps it local). */
    public static function notify(object $c, int $state, $prev, string $output, string $kind): void
    {
        try {
            $to = DB::table('users')->join('role_user', 'role_user.user_id', '=', 'users.id')
                ->join('permission_role', 'permission_role.role_id', '=', 'role_user.role_id')
                ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
                ->where('permissions.name', 'itadmin_monitor')->where('users.company_id', $c->company_id)
                ->whereNull('users.deleted_at')->where('users.statut', 1)->distinct()->pluck('users.email')
                ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) && ! CompanyMail::reserved($e))->values();
            if ($to->isEmpty()) {
                return;
            }
            $loc = $c->location_id ? (string) DB::table('it_locations')->where('id', $c->location_id)->value('name') : '';
            $name = self::STATES[$state] ?? '?';
            $color = [0 => '#15803d', 1 => '#b45309', 2 => '#b91c1c', 3 => '#6b21a8'][$state] ?? '#334155';
            $title = $kind === 'recovery' ? "RECOVERY: {$c->name} is OK" : "PROBLEM: {$c->name} is $name";
            $html = '<div style="font-family:Arial,sans-serif;color:#0f2747"><h2 style="color:' . $color . '">' . e($title) . '</h2>'
                . '<table style="font-size:14px;border-collapse:collapse">'
                . '<tr><td style="padding:3px 10px;color:#64748b">Location</td><td>' . e($loc ?: '-') . '</td></tr>'
                . '<tr><td style="padding:3px 10px;color:#64748b">Check</td><td>' . e(strtoupper($c->type) . ' ' . $c->target . ($c->port ? ':' . $c->port : '')) . '</td></tr>'
                . '<tr><td style="padding:3px 10px;color:#64748b">State</td><td><b style="color:' . $color . '">' . $name . '</b>'
                . ($prev !== null ? ' (was ' . (self::STATES[(int) $prev] ?? '?') . ')' : '') . '</td></tr>'
                . '<tr><td style="padding:3px 10px;color:#64748b">Output</td><td>' . e($output) . '</td></tr>'
                . '<tr><td style="padding:3px 10px;color:#64748b">Time</td><td>' . now()->format('Y-m-d H:i') . '</td></tr></table>'
                . '<p style="color:#94a3b8;font-size:12px">Murano IT Admin -> Monitoring</p></div>';
            [$mailer] = CompanyMail::mailer((int) $c->company_id);
            foreach ($to as $email) {
                $mailer->html($html, fn ($m) => $m->to($email)->subject('[Monitoring] ' . $title . ($loc ? " - $loc" : '')));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Runs one check from the server. [state, ms, output] */
    public static function runServer(object $c, ?array $ping = null): array
    {
        $t0 = microtime(true);
        $ms = fn () => (int) round((microtime(true) - $t0) * 1000);
        try {
            switch ($c->type) {
                case 'ping':   // 2026-12-20 (HTD-IT): the server pings too when it can (a LAN satellite); Hostinger cannot (no ICMP)
                    $r = $ping ?? rescue(fn () => MonitorChecks::pingMany([$c->target], 5)[$c->target] ?? null,
                        ['loss' => 100, 'rta' => null, 'error' => 'the server cannot ping'], false);
                    if ($r && ! empty($r['error']) && $r['error'] !== 'invalid address' && ! str_starts_with($r['error'], 'cannot resolve')) {
                        return [3, null, 'PING UNKNOWN - ' . $r['error']];
                    }
                    $p = self::params($c) + ['warnLoss' => 20, 'critLoss' => 60];
                    $p['warnRta'] = $c->warn_ms ?: ($p['warnRta'] ?? 3000);
                    $p['critRta'] = $c->crit_ms ?: ($p['critRta'] ?? 5000);
                    $e = MonitorChecks::evalPing($r, $p);

                    return [self::STATE_CODE[$e['state']] ?? 3, isset($r['rta']) ? (int) round($r['rta']) : null, $e['output']];
                case 'ssh':
                case 'snmp':
                case 'nt':
                case 'printer':
                case 'qnap':
                    $p = self::params($c);
                    if (in_array($c->type, ['snmp', 'printer', 'qnap'], true) && empty($p['community'])) {
                        return [3, null, 'SNMP community missing (Monitoring -> Setup -> Settings, or the check\'s own secret)'];
                    }
                    $e = match ($c->type) {
                        'ssh' => MonitorChecks::ssh($c->target, $p),
                        'snmp' => MonitorChecks::snmpGet($c->target, $p),
                        'nt' => MonitorChecks::nt($c->target, $p),
                        'printer' => MonitorChecks::printer($c->target, $p),
                        'qnap' => MonitorChecks::qnap($c->target, $p),
                    };

                    return [self::STATE_CODE[$e['state']] ?? 3, $ms(), $e['output']];
                case 'tcp':
                    $fp = @fsockopen($c->target, (int) $c->port, $errno, $err, 10);
                    if (! $fp) {
                        return [2, null, "TCP {$c->target}:{$c->port} - connection refused or timed out" . ($err ? " ($err)" : '')];
                    }
                    fclose($fp);
                    $t = $ms();

                    return [self::bySpeed($c, $t), $t, "TCP OK - {$c->target}:{$c->port} answered in {$t} ms"];
                case 'http':
                    $url = preg_match('~^https?://~i', $c->target) ? $c->target : 'http://' . $c->target;
                    $r = Http::timeout(15)->withoutVerifying()->withHeaders(['User-Agent' => 'Murano-Monitor/1.0'])->get($url);
                    $t = $ms();
                    $code = $r->status();
                    if ($code >= 500 || $code === 0) {
                        return [2, $t, "HTTP $code - server error ($t ms)"];
                    }
                    if ($code >= 400) {
                        return [1, $t, "HTTP $code ($t ms)"];
                    }
                    if ($c->expect && stripos($r->body(), $c->expect) === false) {
                        return [2, $t, "HTTP $code but the text \"{$c->expect}\" is not in the page ($t ms)"];
                    }

                    return [self::bySpeed($c, $t), $t, "HTTP $code OK - " . strlen($r->body()) . " bytes in $t ms"];
                case 'ssl':
                    $host = preg_replace('~^https?://~i', '', $c->target);
                    $host = explode('/', $host)[0];
                    $port = (int) ($c->port ?: 443);
                    $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host]]);
                    $fp = @stream_socket_client("ssl://$host:$port", $errno, $err, 15, STREAM_CLIENT_CONNECT, $ctx);
                    if (! $fp) {
                        return [2, null, "SSL $host:$port - no connection" . ($err ? " ($err)" : '')];
                    }
                    $cert = stream_context_get_params($fp)['options']['ssl']['peer_certificate'] ?? null;
                    fclose($fp);
                    $info = $cert ? openssl_x509_parse($cert) : null;
                    if (! $info) {
                        return [3, null, "SSL $host - certificate not readable"];
                    }
                    $days = (int) floor(($info['validTo_time_t'] - time()) / 86400);
                    $until = date('Y-m-d', $info['validTo_time_t']);
                    if ($days < 0) {
                        return [2, $ms(), "SSL certificate of $host EXPIRED on $until"];
                    }
                    $st = $days <= 7 ? 2 : ($days <= (int) $c->ssl_warn_days ? 1 : 0);

                    return [$st, $ms(), "SSL certificate of $host valid until $until ($days days)"];
                case 'dns':
                    $recs = @dns_get_record($c->target, DNS_A) ?: [];
                    $t = $ms();
                    $ips = array_column($recs, 'ip');
                    if (! $ips) {
                        return [2, $t, "DNS {$c->target} - no A record"];
                    }
                    if ($c->expect && ! in_array(trim($c->expect), $ips, true)) {
                        return [2, $t, "DNS {$c->target} -> " . implode(', ', $ips) . " (expected {$c->expect})"];
                    }

                    return [0, $t, "DNS {$c->target} -> " . implode(', ', $ips)];
            }
        } catch (\Throwable $e) {
            return [2, $ms(), mb_substr(strtoupper($c->type) . ' - ' . $e->getMessage(), 0, 400)];
        }

        return [3, null, 'Unknown check type'];
    }

    /** OK / WARNING / CRITICAL by the response-time thresholds. */
    public static function bySpeed(object $c, ?int $ms): int
    {
        if ($ms === null) {
            return 0;
        }
        if ($c->crit_ms && $ms >= $c->crit_ms) {
            return 2;
        }

        return $c->warn_ms && $ms >= $c->warn_ms ? 1 : 0;
    }

    /** A check is due when its interval has passed (soft problems re-check every run, as Nagios' retry_interval). */
    public static function due(object $c): bool
    {
        if (! $c->last_check_at) {
            return true;
        }
        $every = $c->state_type === 'soft' ? max(1, (int) ($c->retry_min ?? 1)) : max(1, (int) $c->interval_min);

        return now()->diffInSeconds(\Illuminate\Support\Carbon::parse($c->last_check_at), true) >= $every * 60 - 30;
    }

    /** Agents silent for AGENT_STALE_MIN: their checks become UNKNOWN (once per silence). Returns how many agents. */
    public static function staleAgents(): int
    {
        $n = 0;
        $limit = now()->subMinutes(self::AGENT_STALE_MIN);
        foreach (DB::table('it_monitor_agents')->where('status', 'active')->where('stale_alerted', 0)->whereNotNull('last_seen_at')->where('last_seen_at', '<', $limit)->get() as $a) {
            $checks = DB::table('it_monitor_checks')->where('company_id', $a->company_id)->where('location_id', $a->location_id)->where('runner', 'agent')->where('enabled', 1)->get();
            foreach ($checks as $c) {
                $c->max_attempts = 1;   // the silence is already 20 minutes: hard at once
                self::record($c, 3, null, 'The monitoring agent of this location (' . ($a->computer ?: 'PC') . ') has not reported since ' . $a->last_seen_at);
            }
            DB::table('it_monitor_agents')->where('id', $a->id)->update(['stale_alerted' => 1]);
            $n++;
        }

        return $n;
    }

    /** The checks an agent runs, as the JSON its script reads. */
    public static function agentChecks(int $companyId, int $locationId): array
    {
        return DB::table('it_monitor_checks')->where('company_id', $companyId)->where('location_id', $locationId)->where('runner', 'agent')->where('enabled', 1)
            ->whereNotIn('type', self::SERVER_ONLY)->orderBy('id')->get(['id', 'type', 'target', 'port', 'expect', 'warn_ms', 'crit_ms', 'ssl_warn_days'])
            ->map(fn ($c) => ['id' => $c->id, 'type' => $c->type, 'target' => $c->target, 'port' => $c->port, 'expect' => $c->expect])->all();
    }

    /** State from an agent's raw result (ok + ms + text): thresholds and SSL days applied here, the same rules as the server. */
    public static function fromAgent(object $c, array $r): array
    {
        $ok = ! empty($r['ok']);
        $ms = isset($r['ms']) && is_numeric($r['ms']) ? (int) $r['ms'] : null;
        $out = mb_substr((string) ($r['out'] ?? ''), 0, 400);
        if (! $ok) {
            return [2, $ms, $out ?: strtoupper($c->type) . ' failed'];
        }
        if ($c->type === 'ssl' && isset($r['days']) && is_numeric($r['days'])) {
            $d = (int) $r['days'];

            return [$d < 0 ? 2 : ($d <= 7 ? 2 : ($d <= (int) $c->ssl_warn_days ? 1 : 0)), $ms, $out];
        }

        return [self::bySpeed($c, $ms), $ms, $out];
    }

    /**
     * The PowerShell the agent's task runs every few minutes: the location's checks are inside it (downloaded fresh on every
     * run), it runs them and posts the results. Ping = Test-Connection; tcp = TcpClient; http = Invoke-WebRequest; ssl = SslStream.
     */
    public static function agentScript(array $checks, string $resultsUrl, string $token): string
    {
        $json = str_replace("'", "''", json_encode($checks, JSON_UNESCAPED_SLASHES));

        return <<<PS
# MURANO-MONITOR 1
\$ErrorActionPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
\$checks = '$json' | ConvertFrom-Json
\$out = @()
foreach (\$c in \$checks) {
  \$sw = [Diagnostics.Stopwatch]::StartNew(); \$ok = \$false; \$txt = ''; \$days = \$null; \$ms = \$null
  try {
    switch (\$c.type) {
      'ping' {
        \$p = New-Object Net.NetworkInformation.Ping; \$ok = \$false; \$best = \$null; \$lost = 0
        for (\$i = 0; \$i -lt 3; \$i++) { \$r = \$p.Send(\$c.target, 2000); if (\$r.Status -eq 'Success') { \$ok = \$true; if (\$best -eq \$null -or \$r.RoundtripTime -lt \$best) { \$best = \$r.RoundtripTime } } else { \$lost++ } }
        if (\$ok) { \$ms = [int]\$best; \$txt = "PING OK - \$(\$c.target) rta \$ms ms, lost \$lost/3" } else { \$txt = "PING CRITICAL - \$(\$c.target) no answer (3/3 lost)" }
      }
      'tcp' {
        \$t = New-Object Net.Sockets.TcpClient; \$a = \$t.BeginConnect(\$c.target, [int]\$c.port, \$null, \$null)
        if (\$a.AsyncWaitHandle.WaitOne(5000) -and \$t.Connected) { \$ok = \$true; \$ms = [int]\$sw.ElapsedMilliseconds; \$txt = "TCP OK - \$(\$c.target):\$(\$c.port) in \$ms ms" } else { \$txt = "TCP CRITICAL - \$(\$c.target):\$(\$c.port) refused or timed out" }
        \$t.Close()
      }
      'ssh' {
        \$port = if (\$c.port) { [int]\$c.port } else { 22 }; \$t = New-Object Net.Sockets.TcpClient; \$a = \$t.BeginConnect(\$c.target, \$port, \$null, \$null)
        if (\$a.AsyncWaitHandle.WaitOne(5000) -and \$t.Connected) { \$st = \$t.GetStream(); \$st.ReadTimeout = 4000; \$buf = New-Object byte[] 255; \$n = \$st.Read(\$buf, 0, 255); \$ms = [int]\$sw.ElapsedMilliseconds; \$b = [Text.Encoding]::ASCII.GetString(\$buf, 0, \$n).Split("`n")[0].Trim()
          if (\$b -like 'SSH-*') { \$ok = \$true; \$txt = "SSH OK - \$(\$b.Substring(4))" } else { \$txt = "SSH WARNING - unexpected answer on port \$port" } } else { \$txt = "SSH CRITICAL - \$(\$c.target):\$port refused or timed out" }
        \$t.Close()
      }
      'http' {
        \$u = \$c.target; if (\$u -notmatch '^https?://') { \$u = 'http://' + \$u }
        [Net.ServicePointManager]::ServerCertificateValidationCallback = { \$true }
        \$r = Invoke-WebRequest -Uri \$u -UseBasicParsing -TimeoutSec 15 -MaximumRedirection 3
        \$ms = [int]\$sw.ElapsedMilliseconds; \$code = [int]\$r.StatusCode
        if (\$c.expect -and (\$r.Content -notlike "*\$(\$c.expect)*")) { \$txt = "HTTP \$code but the text was not found (\$ms ms)" } else { \$ok = \$true; \$txt = "HTTP \$code OK in \$ms ms" }
      }
      'ssl' {
        \$port = if (\$c.port) { [int]\$c.port } else { 443 }; \$h = (\$c.target -replace '^https?://', '').Split('/')[0]
        \$t = New-Object Net.Sockets.TcpClient(\$h, \$port); \$s = New-Object Net.Security.SslStream(\$t.GetStream(), \$false, ({ \$true }))
        \$s.AuthenticateAsClient(\$h); \$cert = New-Object Security.Cryptography.X509Certificates.X509Certificate2(\$s.RemoteCertificate)
        \$days = [int][Math]::Floor((\$cert.NotAfter - (Get-Date)).TotalDays); \$ms = [int]\$sw.ElapsedMilliseconds; \$ok = \$true
        \$txt = "SSL certificate of \$h valid until \$(\$cert.NotAfter.ToString('yyyy-MM-dd')) (\$days days)"; \$t.Close()
      }
      'dns' {
        \$ips = [Net.Dns]::GetHostAddresses(\$c.target) | ForEach-Object { \$_.IPAddressToString }; \$ms = [int]\$sw.ElapsedMilliseconds
        if (-not \$ips) { \$txt = "DNS \$(\$c.target) - no answer" } elseif (\$c.expect -and (\$ips -notcontains \$c.expect)) { \$txt = "DNS \$(\$c.target) -> \$(\$ips -join ', ') (expected \$(\$c.expect))" } else { \$ok = \$true; \$txt = "DNS \$(\$c.target) -> \$(\$ips -join ', ')" }
      }
    }
  } catch { \$txt = "\$(\$c.type.ToUpper()) CRITICAL - \$(\$_.Exception.Message)" }
  \$out += @{ id = \$c.id; ok = \$ok; ms = \$ms; out = \$txt; days = \$days }
}
\$body = @{ computer = \$env:COMPUTERNAME; results = \$out } | ConvertTo-Json -Depth 4 -Compress
try { Invoke-RestMethod -Uri '$resultsUrl' -Method Post -Body \$body -ContentType 'application/json' -Headers @{ 'X-Monitor-Token' = '$token' } -TimeoutSec 30 | Out-Null } catch { }
PS;
    }
}
