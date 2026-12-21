<?php

namespace App\Console\Commands;

use App\Support\ItAdmin\Monitor;
use App\Support\ItAdmin\MonitorChecks;
use App\Support\ModuleFlags;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin -> Monitoring (2026-12-13): runs the server's due checks (HTTP / TCP / SSL / DNS of public targets), turns the
 * checks of a silent agent UNKNOWN and drops results older than 45 days. Scheduled every 10 minutes (production's cron).
 * 2026-12-20 (HTD-IT's Runner): also ping / SSH / SNMP / NSClient / printer / QNAP checks; the due server pings of a company go
 * out all at once (parallel), a dead address:port is remembered for the run; a company in "nagios" mode is not checked here
 * (its Nagios does the checking -- Monitoring -> Setup -> Settings).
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
            if (! ModuleFlags::enabled((int) $cid, 'itadmin') || Monitor::mode((int) $cid) === Monitor::MODE_NAGIOS) {
                continue;
            }
            MonitorChecks::reset();
            $due = DB::table('it_monitor_checks')->where('company_id', $cid)->where('runner', 'server')->where('enabled', 1)->orderBy('id')->get()
                ->filter(fn ($c) => $this->option('all') || Monitor::due($c));
            $targets = $due->where('type', 'ping')->pluck('target')->unique()->values()->all();
            try {
                $pings = $targets ? MonitorChecks::pingMany($targets) : [];
            } catch (\Throwable $e) {   // no proc_open / ping binary (Hostinger): every ping goes UNKNOWN with the reason
                $pings = array_fill_keys($targets, ['loss' => 100, 'rta' => null, 'error' => 'the server cannot ping (' . mb_strimwidth($e->getMessage(), 0, 80, '...') . ')']);
            }
            foreach ($due as $c) {
                if (microtime(true) - $started > 240) {   // keep one run well inside the 10-minute cron
                    break 2;
                }
                [$st, $ms, $out] = Monitor::runServer($c, $c->type === 'ping' ? ($pings[$c->target] ?? null) : null);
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
