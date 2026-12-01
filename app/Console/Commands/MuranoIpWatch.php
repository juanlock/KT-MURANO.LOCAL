<?php

namespace App\Console\Commands;

use App\Support\ServerIps;
use App\Support\ServerRole;
use Illuminate\Console\Command;

/*
 * Jelaf's allowed IPs (user's rule, 2026-12-01): production's and the standby copy's outgoing IPs compared with the ones
 * registered with Jelaf; a change is emailed to the SuperAdmin once (App\Support\ServerIps). Scheduled every hour on
 * production only (the standby copy has no scheduler and sends no mail; production asks it for its IP).
 *
 *   php artisan murano:ip-watch [--no-mail] [--here]
 */
class MuranoIpWatch extends Command
{
    protected $signature = 'murano:ip-watch {--no-mail : check and remember, do not email} {--here : run on a developer PC anyway}';

    protected $description = 'Alert the SuperAdmin when a server\'s outgoing IP (the one Jelaf allows) changes';

    public function handle(): int
    {
        if (! ServerRole::isProduction() && ! $this->option('here')) {
            $this->line('SKIPPED: this is the '.ServerRole::name().' server -- the IP watch runs on production (use --here to test).');

            return self::SUCCESS;
        }
        foreach (ServerIps::check(! $this->option('no-mail')) as $server => $r) {
            $this->line(sprintf('%-10s now %-15s registered %-15s %s', $server, $r['ip'] ?? '?', $r['allowed'] ?? '-', strtoupper($r['status'])));
        }

        return self::SUCCESS;
    }
}
