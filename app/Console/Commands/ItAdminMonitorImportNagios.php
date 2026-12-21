<?php

namespace App\Console\Commands;

use App\Support\ItAdmin\NagiosImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin -> Monitoring (2026-12-20, from HTD-IT's monitor:import-nagios): import the hosts / services of a company's Nagios
 * servers (read only) as Murano checks. Dry run unless --force. Re-runnable. The same is a button in Monitoring -> Setup.
 */
class ItAdminMonitorImportNagios extends Command
{
    protected $signature = 'itadmin:monitor-import-nagios {company : company id} {--server= : only this it_monitor_nagios id} {--force : write (otherwise a dry run)}';

    protected $description = 'IT Admin monitoring: import the hosts and services of the company\'s Nagios servers as checks';

    public function handle(): int
    {
        $servers = DB::table('it_monitor_nagios')->where('company_id', (int) $this->argument('company'))
            ->when($this->option('server'), fn ($q, $v) => $q->where('id', (int) $v))->get();
        if ($servers->isEmpty()) {
            $this->warn('This company has no Nagios server (Monitoring -> Setup -> Settings).');

            return self::SUCCESS;
        }
        foreach ($servers as $s) {
            try {
                $r = (new NagiosImport($s))->run((bool) $this->option('force'));
            } catch (\Throwable $e) {
                $this->error($s->name . ': ' . $e->getMessage());
                continue;
            }
            $this->info(sprintf('%s: hosts %d new / %d updated - services %d new / %d updated (%d not supported) - secrets: %s',
                $s->name, $r['hosts_new'], $r['hosts_updated'], $r['services_new'], $r['services_updated'], $r['unsupported'], implode('; ', $r['secrets']) ?: '-'));
        }
        if (! $this->option('force')) {
            $this->warn('Dry run - nothing written. Run with --force to import.');
        }

        return self::SUCCESS;
    }
}
