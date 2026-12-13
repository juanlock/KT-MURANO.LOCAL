<?php

namespace App\Console\Commands;

use App\Support\ItAdmin\Monitor;
use App\Support\ModuleFlags;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin -> Monitoring (2026-12-13): runs the server's due checks (HTTP / TCP / SSL / DNS of public targets), turns the
 * checks of a silent agent UNKNOWN and drops results older than 45 days. Scheduled every 10 minutes (production's cron).
 */
class ItAdminMonitor extends Command
{
    protected $signature = 'itadmin:monitor {--all : Run every enabled server check now, due or not}';

    protected $description = 'IT Admin monitoring: run the due server checks, mark silent agents, prune old results';

    public function handle(): int
    {
        if (! Schema::hasTable('it_monitor_checks')) {
            return self::SUCCESS;
        }
        $ran = 0;
        $alerts = 0;
        $started = microtime(true);
        $companies = DB::table('it_monitor_checks')->where('runner', 'server')->where('enabled', 1)->distinct()->pluck('company_id');
        foreach ($companies as $cid) {
            if (! ModuleFlags::enabled((int) $cid, 'itadmin')) {
                continue;
            }
            foreach (DB::table('it_monitor_checks')->where('company_id', $cid)->where('runner', 'server')->where('enabled', 1)->orderBy('id')->get() as $c) {
                if (! $this->option('all') && ! Monitor::due($c)) {
                    continue;
                }
                if (microtime(true) - $started > 240) {   // keep one run well inside the 10-minute cron
                    break 2;
                }
                [$st, $ms, $out] = Monitor::runServer($c);
                $alerts += Monitor::record($c, $st, $ms, $out) ? 1 : 0;
                $ran++;
            }
        }
        $stale = Monitor::staleAgents();
        DB::table('it_monitor_results')->where('checked_at', '<', now()->subDays(Monitor::KEEP_DAYS))->limit(20000)->delete();
        $this->info("Checks run: $ran, alerts: $alerts, silent agents: $stale");

        return self::SUCCESS;
    }
}
