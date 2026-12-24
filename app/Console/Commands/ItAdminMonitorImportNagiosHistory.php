<?php

namespace App\Console\Commands;

use App\Support\ItAdmin\NagiosHistoryImport;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin -> Monitoring (2026-12-24, from HTD-IT's monitor:import-nagios-history, v340): backfill the alert history
 * (it_monitor_events) from the alert archive of a company's Nagios servers, onto the checks imported from them
 * (itadmin:monitor-import-nagios first). Dry run unless --force. Re-runnable (never duplicates). READ ONLY on Nagios.
 */
class ItAdminMonitorImportNagiosHistory extends Command
{
    protected $signature = 'itadmin:monitor-import-nagios-history {company : company id} {--server= : only this it_monitor_nagios id}
        {--force : write (otherwise a dry run)}
        {--from=2024-04-01 : first day to import}
        {--to= : last day (default: now)}
        {--delay=1200 : milliseconds between Nagios archive requests}';

    protected $description = 'IT Admin monitoring: import the alert history of the company\'s Nagios servers (it_monitor_events)';

    public function handle(): int
    {
        $servers = DB::table('it_monitor_nagios')->where('company_id', (int) $this->argument('company'))
            ->when($this->option('server'), fn ($q, $v) => $q->where('id', (int) $v))->get();
        if ($servers->isEmpty()) {
            $this->warn('This company has no Nagios server (Monitoring -> Setup -> Settings).');

            return self::SUCCESS;
        }
        $from = Carbon::parse((string) $this->option('from'))->startOfDay();
        $to = $this->option('to') ? Carbon::parse((string) $this->option('to'))->endOfDay() : now();
        $apply = (bool) $this->option('force');
        $this->info(sprintf('Nagios alert history %s -> %s%s', $from->format('Y-m-d'), $to->format('Y-m-d'), $apply ? '' : ' (dry run)'));
        foreach ($servers as $s) {
            $r = (new NagiosHistoryImport())->run($s, $apply, $from, $to, max(0, (int) $this->option('delay')), fn ($l) => $this->line($l));
            if ($r['error']) {
                $this->error($s->name . ': ' . $r['error']);
                continue;
            }
            $this->info(sprintf('%s: %d months - %d read - %d HARD problems - %d matched - %d %s - %d skipped (already there) - %d unmatched',
                $s->name, $r['months'], $r['read'], $r['hard'], $r['matched'], $r['inserted'], $apply ? 'inserted' : 'to insert', $r['skipped'], $r['unmatched']));
            if ($r['unmatched_hosts']) {
                $this->warn('  not among the imported checks: ' . implode(', ', array_map(fn ($h, $n) => "$h ($n)", array_keys($r['unmatched_hosts']), $r['unmatched_hosts'])));
            }
        }
        if (! $apply) {
            $this->warn('Dry run - nothing written. Run with --force to import.');
        }

        return self::SUCCESS;
    }
}
