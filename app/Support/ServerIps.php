<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The outgoing IPs Jelaf allows (user's rule, 2026-12-01): Jelaf accepts only the IPs it was told, so production
 * (Hostinger, 195.35.38.152) and the standby copy (DreamHost, 67.205.25.75) are registered there. A shared host may
 * change a server's IP without notice: murano:ip-watch (production, every hour) reads production's own outgoing IP and
 * asks the standby copy for its own (GET https://muranotech.com/api/server-ip/{token} -- the standby copy runs
 * production's code and database, so the token matches); an IP that is no longer the registered one is emailed to the
 * SuperAdmin once, to coordinate the change with Jelaf. State in settings.server_ips of AdminSystem (999):
 * {allowed: {production, secondary}, token, seen: {server: {ip, at, alerted}}}.
 */
class ServerIps
{
    public const SECONDARY_URL = 'https://muranotech.com';

    public const SERVERS = ['production' => 'Hostinger (murano.kcoltech.com)', 'secondary' => 'DreamHost (muranotech.com)'];

    public static function state(): array
    {
        $raw = DB::table('settings')->where('company_id', 999)->value('server_ips');
        $s = $raw ? (json_decode($raw, true) ?: []) : [];

        return $s + ['allowed' => [], 'token' => null, 'seen' => []];
    }

    public static function save(array $s): void
    {
        DB::table('settings')->where('company_id', 999)->update(['server_ips' => json_encode($s)]);
    }

    /** This server's outgoing IPv4 (what Jelaf sees; Jelaf has no IPv6), or null when no service answers. */
    public static function outgoing(): ?string
    {
        foreach (['https://api.ipify.org', 'https://ipv4.icanhazip.com', 'https://ifconfig.me/ip'] as $url) {
            try {
                $ip = trim((string) Http::withOptions(['force_ip_resolve' => 'v4'])->timeout(15)->get($url)->body());
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    return $ip;
                }
            } catch (\Throwable $e) {
                // next service
            }
        }

        return null;
    }

    /** The standby copy's outgoing IP, asked over HTTPS; null when it doesn't answer. */
    public static function secondary(string $token): ?string
    {
        try {
            $r = Http::timeout(40)->acceptJson()->get(self::SECONDARY_URL.'/api/server-ip/'.$token);
            $ip = $r->ok() ? ($r->json('ip') ?? null) : null;

            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $ip : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Check both servers, remember what was seen and email the SuperAdmin(s) the first time a server leaves with an IP
     * that is not the registered one (and once more when it changes again). Returns [server => [ip, allowed, status]].
     */
    public static function check(bool $mail = true): array
    {
        $s = self::state();
        if (! $s['token']) {
            $s['token'] = \Illuminate\Support\Str::random(40);
        }
        $now = now()->toDateTimeString();
        $found = ['production' => self::outgoing(), 'secondary' => self::secondary($s['token'])];
        $out = [];
        $alerts = [];
        foreach ($found as $server => $ip) {
            $allowed = $s['allowed'][$server] ?? null;
            $prev = $s['seen'][$server] ?? [];
            if (! $ip) {
                $out[$server] = ['ip' => null, 'allowed' => $allowed, 'status' => 'unknown'];
                $s['seen'][$server] = array_merge($prev, ['checked_at' => $now, 'error' => true]);

                continue;
            }
            $ok = ! $allowed || $ip === $allowed;
            $status = $ok ? 'ok' : 'changed';
            $alerted = $prev['alerted'] ?? null;
            if (! $ok && $alerted !== $ip) {
                $alerts[$server] = [$ip, $allowed];
                $alerted = $ip;
            }
            if ($ok) {
                $alerted = null;
            }
            $s['seen'][$server] = ['ip' => $ip, 'checked_at' => $now, 'alerted' => $alerted, 'error' => false,
                'since' => ($prev['ip'] ?? null) === $ip ? ($prev['since'] ?? $now) : $now];
            $out[$server] = ['ip' => $ip, 'allowed' => $allowed, 'status' => $status];
        }
        self::save($s);
        if ($alerts) {
            Log::warning('Server IP changed (Jelaf): '.json_encode($alerts));
            if ($mail) {
                self::mail($alerts);
            }
        }

        return $out;
    }

    private static function mail(array $alerts): void
    {
        $rows = '';
        foreach ($alerts as $server => [$ip, $allowed]) {
            $rows .= '<tr><td style="padding:4px 10px"><b>'.e(self::SERVERS[$server] ?? $server).'</b></td>'
                .'<td style="padding:4px 10px">'.e($allowed).'</td><td style="padding:4px 10px;color:#cf1322;font-weight:700">'.e($ip).'</td></tr>';
        }
        $html = '<div style="font-family:Arial,sans-serif;color:#0f2747"><h2 style="color:#cf1322">Murano: cambió la IP de salida de un servidor</h2>'
            .'<p>Jelaf solo acepta las IPs que se le registraron. Mientras no actualicen la nueva, la sincronización de las 22:00 '
            .'desde ese servidor fallará. Coordine el cambio con Jelaf y luego registre la IP nueva en Integración &rarr; Jelaf automático.</p>'
            .'<table style="border-collapse:collapse;font-size:13px"><tr><th align="left">Servidor</th><th align="left">IP registrada en Jelaf</th><th align="left">IP actual</th></tr>'
            .$rows.'</table><p style="color:#94a3b8;font-size:12px">murano:ip-watch · '.e(now()->format('Y-m-d H:i')).'</p></div>';
        $to = DB::table('users')->whereNull('deleted_at')->where('type', 'SuperAdmin')->where('statut', 1)->pluck('email')
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) && ! CompanyMail::reserved($e))->unique()->values();
        [$mailer] = CompanyMail::mailer(\App\Models\Setting::TEMPLATE_COMPANY_ID);
        foreach ($to as $email) {
            try {
                $mailer->html($html, fn ($m) => $m->to($email)->subject('Murano: cambió la IP de un servidor (Jelaf)'));
            } catch (\Throwable $e) {
                Log::error('ip-watch mail to '.$email.': '.$e->getMessage());
            }
        }
    }
}
