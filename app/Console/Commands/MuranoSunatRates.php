<?php

namespace App\Console\Commands;

use App\Support\ExchangeRates;
use Illuminate\Console\Command;

/**
 * The dollar of every day into exchange_rates_daily (user, 2026-12-22). Scheduled every morning (Peru time) for the last
 * days still missing; --from fills history (2026-01-01 the first time). Only the dates without a row are asked, with a
 * pause between calls (the free service limits bursts). Safe to run twice.
 */
class MuranoSunatRates extends Command
{
    protected $signature = 'murano:sunat-rates {--from= : first date (default: 7 days ago)} {--to= : last date (default: today, Peru)} {--pause=2 : seconds between lookups}';

    protected $description = "SUNAT's dollar of each day into exchange_rates_daily (only the missing dates)";

    public function handle(): int
    {
        $today = now('America/Lima')->toDateString();
        $from = \Carbon\Carbon::parse($this->option('from') ?: now('America/Lima')->subDays(7)->toDateString());
        $to = \Carbon\Carbon::parse($this->option('to') ?: $today);
        $new = 0;
        $failed = [];
        $asked = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $date = $d->toDateString();
            if (ExchangeRates::stored($date)) {
                continue;
            }
            if ($asked++ > 0) {
                sleep(max(0, (int) $this->option('pause')));
            }
            $row = null;
            for ($try = 0; $try < 3 && $row === null; $try++) {
                $row = ExchangeRates::usd($date);
                if ($row === null && $try < 2) {
                    sleep(4 + 4 * $try);
                }
            }
            $row ? $new++ : $failed[] = $date;
        }
        $last = ExchangeRates::stored($today);
        $this->line("SUNAT rates {$from->toDateString()} .. {$to->toDateString()}: $new new".($failed ? ', no answer for '.implode(', ', array_slice($failed, 0, 10)).(count($failed) > 10 ? ' ...' : '') : '')
            .($last ? " | today $today: buy {$last['buy']} sell {$last['sell']}" : ''));

        return $failed && ! $new ? 1 : 0;
    }
}
