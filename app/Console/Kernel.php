<?php

namespace App\Console;

use App\Services\WooCommerce\SyncQueue;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
        'App\Console\Commands\DatabaseBackUp',
        'App\Console\Commands\WooCommerceSync',
        'App\\Console\\Commands\\WooCommercePushProducts',
        'App\Console\Commands\SendMeetingReminders',
        'App\Console\Commands\ProcessScheduledCampaigns',
    ];

    /**
     * Runs a scheduled task in-process and records its result in the scheduler log
     * (exit code, time, output). A failure also reaches the main log, so the
     * morning's murano:error-digest reports it; an exception is rethrown for
     * schedule:run, which reports it there.
     */
    public static function runLogged(string $command): int
    {
        $log = \Illuminate\Support\Facades\Log::channel('scheduler');
        $start = microtime(true);
        try {
            $code = \Illuminate\Support\Facades\Artisan::call($command);
        } catch (\Throwable $e) {
            $log->error($command, ['exception' => $e->getMessage(), 'ms' => (int) ((microtime(true) - $start) * 1000)]);

            throw $e;
        }
        $context = ['exit' => $code, 'ms' => (int) ((microtime(true) - $start) * 1000), 'output' => mb_substr(trim(\Illuminate\Support\Facades\Artisan::output()), 0, 1000)];
        if ($code !== 0) {
            $log->error($command, $context);
            \Illuminate\Support\Facades\Log::error("Scheduled task failed: $command", $context);
        } else {
            $log->info($command, $context);
        }

        return $code;
    }

    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // Hostinger's PHP has no proc_open / exec (2026-10-27): `schedule:run` couldn't start a single
        // command (they showed DONE in 1 ms and never ran). Without proc_open each task runs
        // inside schedule:run itself (Artisan::call); withoutOverlapping still guards them.
        // Artisan::call keeps a task's output to itself, so a failed task left no trace
        // (2026-11-04: the server backups stopped and nothing said so): runLogged records it.
        $cmd = fn (string $command) => function_exists('proc_open')
            ? $schedule->command($command)->appendOutputTo(storage_path('logs/scheduler.log'))
            : $schedule->call(fn () => self::runLogged($command))->name($command);

        // Server backup (2026-10-27): once a day, gzipped, outside the website folder, 14 kept
        // (MuranoServerBackup). database:backup (Murano's) had no frequency = every minute.
        // Fixed times on a multiple of 10 minutes: production's cron runs every 10 for now
        // (2026-11-04), so 03:15 would never come up.
        $cmd('murano:server-backup')->dailyAt('03:20')->withoutOverlapping(60);
        // Yesterday's errors in the log -> email to the SuperAdmin (only when there are any).
        $cmd('murano:error-digest')->dailyAt('07:00')->withoutOverlapping();
        // A shared-password login (users.password_locked) seen from 3+ IPs in 24 h -> email to the SuperAdmin (2026-11-19).
        $cmd('murano:shared-login-alert')->hourly()->withoutOverlapping();
        // A satellite (local server) 4+ days without syncing -> email to the SuperAdmin, once a day while it lasts (2026-12-09).
        $cmd('murano:satellite-stale-alert')->dailyAt('08:00')->withoutOverlapping();
        // IT Admin monitoring (2026-12-13): the server's checks (HTTP / TCP / SSL / DNS), silent agents -> UNKNOWN, 45 days of results.
        $cmd('itadmin:monitor')->everyTenMinutes()->withoutOverlapping(15);
        // Install-wide integrations only while some company uses them (ModuleFlags::anyCompany).
        $uses = fn (string $key) => fn () => \App\Support\ModuleFlags::anyCompany($key);

        // SUNAT's dollar of the day -> exchange_rates_daily (user, 2026-12-22), Peru time; 13:00 catches a late publication.
        $cmd('murano:sunat-rates')->timezone('America/Lima')->cron('10 8,13 * * *')->withoutOverlapping(20);

        $cmd('assets:check-validation-due')->daily();
        // Sales Contracts: recurring invoices whose date has come.
        $cmd('sales-contracts:invoice')->dailyAt('06:00')->withoutOverlapping();
        // Recurring expenses (rent, internet...): the ones whose date has come.
        $cmd('expenses:recurring')->dailyAt('06:10')->withoutOverlapping();

        // Parcels waiting for a bus with room (2026-11-04); it sends nothing.
        $cmd('transport:assign-parcels')->everyTenMinutes()->withoutOverlapping()->when($uses('transport'));
        // Passenger base (2026-11-24): companies' official names from SUNAT by RUC, a few at a time (the free service limits it).
        $cmd('transport:passengers-sunat')->everyTenMinutes()->withoutOverlapping()->when($uses('transport'));
        // Turismo Cautivo's Jelaf / AuraSoft production report of the last 3 days, downloaded and imported every night
        // (2026-11-26; Julio's data, his yes) -- only where the Jelaf login file is (the server's ~/murano_deploy/.env.jelaf).
        // Production only (2026-11-29): never a developer PC or the standby copy on DreamHost.
        // Peru time (2026-12-09): without it the server ran it at 22:00 UTC = 17:00 in Lima.
        // Every report once a night, 22:00 Peru time (user, 2026-12-10: "30 minutos es mucho... déjalo que corra solo a las
        // 10pm en Hostinger, no quiero que ese servidor se caiga"; the 4-hourly runs of 12-09 were dropped).
        $cmd('transport:jelaf-sync --days=3')->timezone('America/Lima')->dailyAt('22:00')->withoutOverlapping(180)
            ->when(fn () => \App\Support\ServerRole::isProduction() && \App\Support\JelafClient::envFile() !== null);
        // (2026-12-07) The same 22:00 run also brings Jelaf Programación: Rol de salidas and Tiempos entre oficinas.
        // Every hour from 06:00 to 23:00 Peru time (user, 2026-12-17: "si procede con todo"; measured ~10 s + ~80 s a run):
        // only Rol de salidas (pilot / bus of each departure) and the advance sales (Control de Embarque ahead), so the
        // upcoming departures and Ventas of the next days are nearly current. 22:00 is the full run above.
        $cmd('transport:jelaf-sync --only=roster,ahead --trigger=hourly')->timezone('America/Lima')->cron('0 6-21,23 * * *')->withoutOverlapping(50)
            ->when(fn () => \App\Support\ServerRole::isProduction() && \App\Support\JelafClient::envFile() !== null);
        // Jelaf accepts only the registered IPs (2026-12-01): production's and DreamHost's outgoing IP checked every hour,
        // a change emailed to the SuperAdmin (murano:ip-watch skips itself anywhere but production).
        $cmd('murano:ip-watch')->hourlyAt(20)->withoutOverlapping(10);
        // A bus's GPS trail is kept 30 days (2026-11-06).
        $cmd('transport:prune-positions')->dailyAt('03:40')->withoutOverlapping()->when($uses('transport'));
        // The change history keeps 6 months; older rows move to audit_logs_archive, never deleted (2026-11-12).
        $cmd('audit:archive')->dailyAt('03:50')->withoutOverlapping();

        $cmd('meetings:send-reminders')->everyMinute()->withoutOverlapping();
        // Bookings: reminder emails before appointments (Settings -> Booking -> Reminders).
        $cmd('bookings:send-reminders')->everyFiveMinutes()->withoutOverlapping();
        // Hospital: appointment reminders to patients, 24 h before.
        $cmd('hospital:appointment-reminders')->everyFiveMinutes()->withoutOverlapping();
        // Hospital: yesterday's unrecorded doses -> missed (not given).
        $cmd('hospital:mark-missed-doses')->dailyAt('00:10')->withoutOverlapping();
        // Demos kept current (companies with "Update the demo every day", 2026-11-02):
        // hospital roster / stays, school register, transport trips and statuses.
        // (hospital:demo-day / transport:demo-day remain for a manual run.)
        $cmd('demo:daily')->hourly()->withoutOverlapping();
        // The demo buses' GPS trail (2026-11-18): the board calls a bus "no signal" after 5 minutes.
        $cmd('transport:demo-gps')->everyTenMinutes()->withoutOverlapping()->when($uses('transport'));

        $cmd('marketing:process-scheduled')->everyMinute()->withoutOverlapping();

        // Helpdesk: import new emails from each company's mailbox into tickets.
        $cmd('helpdesk:fetch-mail')->everyFiveMinutes()->withoutOverlapping();
        // Email Office: each company's mailbox, at its own "check every" interval.
        $cmd('email-office:fetch')->everyMinute()->withoutOverlapping(30);

        // Keep integration OAuth connections alive: Salla refresh tokens die
        // after 1 month idle, Xero's after 60 days. A daily authenticated ping
        // refreshes them long before either cliff.
        $cmd('integrations:keep-alive')->daily()->withoutOverlapping()
            ->when(fn () => collect(['salla', 'xero', 'quickbooks', 'shopify', 'google_sheets'])->contains(fn ($k) => \App\Support\ModuleFlags::anyCompany($k)));

        // Nightly Google Sheets snapshot when auto-export is enabled (kept off
        // peak hours; full-tab rewrites can take a while on big datasets).
        $cmd('google-sheets:auto-export')->dailyAt('02:30')->withoutOverlapping()->when($uses('google_sheets'));

        // WooCommerce push (Murano -> Woo): push only not-yet-linked products
        // nightly; stock changes often, so sync it hourly.
        $cmd('woocommerce:sync --scope=products --only-unsynced')
            ->dailyAt('02:00')
            ->withoutOverlapping()->when($uses('woocommerce_settings'));

        $cmd('woocommerce:sync --scope=stock')
            ->hourly()
            ->withoutOverlapping()->when($uses('woocommerce_settings'));

        // WooCommerce pull (Woo -> Murano). Orders run often so online sales land in
        // Murano quickly and are incremental (only orders changed since the last run).
        // Products and customers are full scans, so keep them to once a night.
        $cmd('woocommerce:sync --scope=orders')
            ->everyFifteenMinutes()
            ->withoutOverlapping(30)->when($uses('woocommerce_settings'));

        $cmd('woocommerce:sync --scope=pull-products')
            ->dailyAt('03:00')
            ->withoutOverlapping(120)->when($uses('woocommerce_settings'));

        $cmd('woocommerce:sync --scope=customers')
            ->dailyAt('03:30')
            ->withoutOverlapping(120)->when($uses('woocommerce_settings'));

        /**
         * Shared hosting friendly queue processing:
         * Drain the queue each minute (database driver) instead of running a daemon.
         *
         * IMPORTANT: You must have a cron that runs `php artisan schedule:run` every minute.
         * Without it, Woo sync batches stall at "queued_next_batch" and only advance while
         * someone keeps the WooCommerce settings page open (it ticks one batch per poll).
         */
        // 'webhooks' carries outgoing webhooks, Slack/Telegram notifications and
        // the Mailchimp/Xero auto-sync jobs — it must drain here too, or none of
        // them ever run on cron-only (no Supervisor) hosting.
        $cmd('queue:work database --once --queue=default,webhooks --sleep=1 --tries=1 --timeout='.((int) env('QUEUE_WORKER_TIMEOUT', 1200)))
            ->everyMinute()
            ->withoutOverlapping()
            ->evenInMaintenanceMode();

        // Woo batches re-dispatch themselves one slice at a time, so --once would move a
        // sync forward by a single batch per minute. --stop-when-empty + --max-time keeps
        // draining for most of the minute and then exits, which the next tick restarts.
        $cmd('queue:work database --queue='.SyncQueue::NAME.' --stop-when-empty --max-time=55 --sleep=1 --tries=1 --timeout='.((int) env('QUEUE_WORKER_TIMEOUT', 1200)))
            ->everyMinute()
            ->withoutOverlapping(10)
            ->evenInMaintenanceMode()->when($uses('woocommerce_settings'));

    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
