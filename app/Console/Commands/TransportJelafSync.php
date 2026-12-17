<?php

namespace App\Console\Commands;

use App\Services\JelafSync;
use Illuminate\Console\Command;

/**
 * Nightly import of Turismo Cautivo's Jelaf / AuraSoft reports (2026-11-26: "que cada noche a las 10 pm Murano importe los
 * Excel que necesita"). Runs every report of JelafSync -- Producción por bus of the last --days days, Control de Embarque of
 * yesterday and today (a day still running is replaced the next night) -- each one recorded in transport_jelaf_runs (the
 * history of Integración -> Jelaf automático, where the same can be run by hand). Log: storage/logs/jelaf-sync-YYYY-MM-DD.log.
 *
 *   php artisan transport:jelaf-sync [--company=] [--days=3] [--only=production|passengers|boarding|ahead]
 */
class TransportJelafSync extends Command
{
    protected $signature = 'transport:jelaf-sync {--company= : company id (default: Turismo Cautivo)} {--days=3 : Producción por bus: days back, today included}
        {--only= : production | passengers | boarding | ahead | roster | times | cash (several: comma-separated)}
        {--from= : first day (only with --only=cash: a backfill)} {--to= : last day (with --from)}
        {--code= : with --only=catalog, only these JelafCatalog reports (G07,G18,... comma-separated)}
        {--here : run it on a developer PC / the standby server anyway (a test by hand)}
        {--trigger=night : how the run is recorded (night | hourly), so the boards tell which import brought what}';

    protected $description = 'Download and import the Jelaf / AuraSoft reports of the last days (Turismo Cautivo).';

    public function handle(): int
    {
        $cid = (int) ($this->option('company') ?: JelafSync::companyId());
        $logFile = storage_path('logs/jelaf-sync-'.now()->format('Y-m-d').'.log');
        $say = function (string $msg) use ($logFile) {
            $line = now()->format('H:i:s').' '.$msg;
            $this->line($line);
            file_put_contents($logFile, $line.PHP_EOL, FILE_APPEND);
        };
        // Only production downloads from Jelaf (user's rule, 2026-11-29): a developer PC's or the standby server's copy of a
        // scheduled task stops here; --here runs it anyway for a test by hand.
        if (! \App\Support\ServerRole::isProduction() && ! $this->option('here')) {
            $say('SKIPPED: this is the '.\App\Support\ServerRole::name().' server -- the Jelaf sync runs only on production (use --here to test by hand).');

            return self::SUCCESS;
        }
        if (! $cid) {
            $say('FAILED: Turismo Cautivo not found.');

            return self::FAILURE;
        }
        $days = max(1, min(31, (int) $this->option('days')));
        $plan = [
            'production' => [now()->subDays($days - 1)->toDateString(), now()->toDateString()],
            // The travellers' DNI / phone (2026-11-26) before Control de Embarque, whose import relinks the passengers.
            'passengers' => [now()->subDays(2)->toDateString(), now()->addDays(14)->toDateString()],
            'boarding' => [now()->subDay()->toDateString(), now()->toDateString()],
            // Programación board (2026-11-26): what is sold so far for the next 14 days.
            'ahead' => [now()->toDateString(), now()->addDays(14)->toDateString()],
            // Jelaf Programación (2026-12-07, user: "que se actualicen a las 10pm"): Rol de salidas and Tiempos entre oficinas.
            'roster' => [now()->subDays(7)->toDateString(), now()->addDays(14)->toDateString()],
            'times' => [now()->toDateString(), now()->toDateString()],
            // Caja (2026-12-09): yesterday closed + today so far.
            'cash' => [now()->subDay()->toDateString(), now()->toDateString()],
            // Ventas Web (2026-12-09): yesterday closed + today so far, by sale date.
            'web' => [now()->subDay()->toDateString(), now()->toDateString()],
            'postponed' => [now()->subDay()->toDateString(), now()->toDateString()],
            // Excesos, Liquidación de Unidades, Informes de Caja (2026-12-09): yesterday closed + today so far.
            'excess' => [now()->subDay()->toDateString(), now()->toDateString()],
            'units' => [now()->subDay()->toDateString(), now()->toDateString()],
            'boxbook' => [now()->subDay()->toDateString(), now()->toDateString()],
            'cards' => [now()->subDay()->toDateString(), now()->toDateString()],
            // The rest of the menu (JelafCatalog), yesterday + today, one file per report and day.
            'catalog' => [now()->subDay()->toDateString(), now()->toDateString()],
        ];
        if ($this->option('from')) {
            // A backfill by hand (with --only): every day-by-day report takes the range given.
            foreach (['passengers', 'roster', 'cash', 'web', 'postponed', 'excess', 'units', 'boxbook', 'cards', 'catalog'] as $k) {
                $plan[$k] = [$this->option('from'), $this->option('to') ?: now()->toDateString()];
            }
        }
        // --only takes one report or several, comma-separated (the 10/14/18 h runs: ahead,roster).
        $only = $this->option('only') ? array_map('trim', explode(',', $this->option('only'))) : null;
        $failed = false;
        foreach ($plan as $report => [$from, $to]) {
            if ($only && ! in_array($report, $only, true)) {
                continue;
            }
            $say("start $report $from .. $to");
            JelafSync::$catalogOnly = $this->option('code') ? array_map('trim', explode(',', $this->option('code'))) : null;
            $run = JelafSync::run($cid, $report, $from, $to, in_array($this->option('trigger'), ['night', 'hourly'], true) ? $this->option('trigger') : 'night', null, $say);
            $say("$report: {$run->status}, {$run->files} file(s), {$run->rows} rows".($run->message ? " -- {$run->message}" : ''));
            $failed = $failed || $run->status === 'failed';
            sleep(5);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
