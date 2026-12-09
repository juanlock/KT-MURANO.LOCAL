<?php

namespace App\Console\Commands;

use App\Http\Controllers\SatelliteSyncsController;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * A satellite (local server) that has not synced for STALE_DAYS (4) or more -> email to the active SuperAdmin(s), once a
 * day while it lasts (user, 2026-12-09: "si no sincroniza por más de 4 días me envía un correo"). Only active satellites;
 * runs on the central (production). The screen: SuperAdmin -> Satellite sync.
 */
class SatelliteStaleAlert extends Command
{
    protected $signature = 'murano:satellite-stale-alert {--dry : list them, send nothing}';

    protected $description = 'Email the SuperAdmin about satellites that have not synced for 4 days or more';

    public function handle(): int
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('satellites')) {
            return self::SUCCESS;
        }
        $limit = now()->subDays(SatelliteSyncsController::STALE_DAYS);
        $stale = DB::table('satellites as s')->join('companies as c', 'c.id', '=', 's.company_id')
            ->where('s.status', 'active')
            ->where(fn ($q) => $q->where('s.last_sync_at', '<', $limit)->orWhere(fn ($w) => $w->whereNull('s.last_sync_at')->where('s.created_at', '<', $limit)))
            ->orderBy('c.name')
            ->get(['s.id', 'c.name as company_name', 's.last_sync_at', 's.last_ip', 's.version', 's.created_at']);
        if ($stale->isEmpty()) {
            $this->info('Every active satellite synced in the last '.SatelliteSyncsController::STALE_DAYS.' days.');

            return self::SUCCESS;
        }
        $rows = '';
        foreach ($stale as $s) {
            $since = $s->last_sync_at ?: $s->created_at;
            $days = (int) floor(\Carbon\Carbon::parse($since)->diffInHours(now()) / 24);
            $this->warn("{$s->company_name}: $days days (last sync ".($s->last_sync_at ?: 'never').')');
            $rows .= '<tr><td style="padding:6px 10px"><b>'.e($s->company_name).'</b></td><td style="padding:6px 10px;color:#b91c1c"><b>'.$days.' días</b></td>'
                .'<td style="padding:6px 10px">'.e($s->last_sync_at ?: 'nunca').'</td><td style="padding:6px 10px">'.e($s->last_ip ?: '—').'</td><td style="padding:6px 10px">'.e($s->version ?: '—').'</td></tr>';
        }
        if ($this->option('dry')) {
            return self::SUCCESS;
        }
        try {
            $site = (string) config('app.url');
            $to = DB::table('users')->whereNull('deleted_at')->where('type', 'SuperAdmin')->where('statut', 1)->pluck('email')
                ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) && ! \App\Support\CompanyMail::reserved($e))->unique()->values();
            [$mailer] = \App\Support\CompanyMail::mailer(\App\Models\Setting::TEMPLATE_COMPANY_ID);
            $n = $stale->count();
            $html = '<div style="font-family:Arial,sans-serif;color:#0f2747"><h2 style="color:#b91c1c">Murano: '.$n.' satélite'.($n > 1 ? 's' : '').' sin sincronizar</h2>'
                .'<p>Más de '.SatelliteSyncsController::STALE_DAYS.' días sin sincronizar con '.e($site).' · '.now()->format('Y-m-d H:i').'</p>'
                .'<table style="border-collapse:collapse;font-size:14px" border="1" bordercolor="#e5e7eb"><tr style="background:#f1f5f9"><th style="padding:6px 10px">Satélite</th><th style="padding:6px 10px">Sin sincronizar</th><th style="padding:6px 10px">Última sincronización</th><th style="padding:6px 10px">IP</th><th style="padding:6px 10px">Versión</th></tr>'.$rows.'</table>'
                .'<p>Revisar en Murano: SuperAdmin → Sincronización de satélites. Causas comunes: la PC apagada, sin internet, la tarea "Murano sincronizar" detenida o el reloj de la PC mal.</p>'
                .'<p style="color:#94a3b8;font-size:12px">murano:satellite-stale-alert · todos los días a las 08:00 mientras dure</p></div>';
            foreach ($to as $email) {
                $mailer->html($html, fn ($m) => $m->to($email)->subject("Murano: $n satélite".($n > 1 ? 's' : '')." sin sincronizar ($site)"));
            }
            $this->info('Sent to '.$to->count().' SuperAdmin(s).');
        } catch (\Throwable $e) {
            report($e);
            $this->error('Mail failed: '.$e->getMessage());
        }

        return self::SUCCESS;
    }
}
