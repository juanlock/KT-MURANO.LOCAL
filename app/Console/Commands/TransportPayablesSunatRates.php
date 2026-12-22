<?php

namespace App\Console\Commands;

use App\Support\TransportPayables;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * SUNAT's real dollar for the supplier invoices whose exchange rate was ASSUMED (2026-12-21, the user: "sí, llena el tipo de
 * cambio SUNAT"): every dollar invoice of Turismo's 2026 import held 3.75. Per invoice date, SUNAT's SELLING rate (a supplier
 * invoice is a liability) from apis.net.pe v1 -- the same free source as todayRate() --, then exchange_rate = that rate,
 * exchange_rate_assumed = false and a line in import_note. A date SUNAT does not answer stays assumed (warned on the boards).
 * Dry run unless --apply. Safe to run twice (only assumed rows are touched).
 */
class TransportPayablesSunatRates extends Command
{
    protected $signature = 'transport:payables-sunat-rates {--company= : company id (default: every company with assumed rates)} {--apply : write} {--pause=2 : seconds between SUNAT lookups}';

    protected $description = 'SUNAT selling rate for dollar supplier invoices whose exchange rate was assumed';

    public function handle(): int
    {
        $q = DB::table('purchases')->whereNull('deleted_at')->whereNotNull('expense_kind')->where('currency_id', TransportPayables::USD)
            ->where(fn ($x) => $x->where('exchange_rate_assumed', true)->orWhereNull('exchange_rate')->orWhere('exchange_rate', 0))
            ->when($this->option('company'), fn ($x) => $x->where('company_id', (int) $this->option('company')));
        $dates = (clone $q)->distinct()->orderBy('date')->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->values();
        $this->line('Assumed-rate dollar invoices: '.(clone $q)->count().' on '.$dates->count().' dates');

        $rates = [];
        $failed = [];
        foreach ($dates as $i => $d) {
            // A past day's rate never changes: kept in the cache, so the dry run's lookups serve the --apply run.
            $rate = \App\Support\ExchangeRates::stored($d)['sell'] ?? \Illuminate\Support\Facades\Cache::get('sunat_usd_sell_'.$d);
            $cached = $rate !== null;
            for ($try = 0; $try < 3 && $rate === null; $try++) {
                try {
                    $j = Http::timeout(12)->acceptJson()->get('https://api.apis.net.pe/v1/tipo-cambio-sunat', ['fecha' => $d])->json();
                    if (is_array($j) && ! empty($j['venta']) && (float) $j['venta'] > 0) {
                        $rate = (float) $j['venta'];
                    }
                } catch (\Throwable $e) {
                }
                if ($rate === null) {
                    sleep(4 + 4 * $try); // the free service limits bursts
                }
            }
            if ($rate !== null && ! $cached) {
                \Illuminate\Support\Facades\Cache::put('sunat_usd_sell_'.$d, $rate, now()->addDays(30));
            }
            $rate !== null ? $rates[$d] = $rate : $failed[] = $d;
            if (! $cached && $i < $dates->count() - 1) {
                sleep(max(0, (int) $this->option('pause')));
            }
        }

        $usd = 0.0;
        $before = 0.0;
        $after = 0.0;
        $n = 0;
        foreach ((clone $q)->get(['id', 'date', 'GrandTotal', 'exchange_rate', 'import_note']) as $p) {
            $d = substr((string) $p->date, 0, 10);
            if (! isset($rates[$d])) {
                continue;
            }
            $n++;
            $usd += (float) $p->GrandTotal;
            $before += (float) $p->GrandTotal * ((float) $p->exchange_rate ?: TransportPayables::USD_ASSUMED);
            $after += (float) $p->GrandTotal * $rates[$d];
            if ($this->option('apply')) {
                $note = trim(((string) $p->import_note).' | T.C. SUNAT venta '.$d.': '.$rates[$d].' (antes '.((float) $p->exchange_rate ?: TransportPayables::USD_ASSUMED).' supuesto)', ' |');
                DB::table('purchases')->where('id', $p->id)->update(['exchange_rate' => $rates[$d], 'exchange_rate_assumed' => false,
                    'import_note' => mb_substr($note, 0, 500), 'updated_at' => now()]);
            }
        }
        $this->line(sprintf('%s %d invoices: US$ %s -> S/ %s at the assumed rate, S/ %s at SUNAT (%s S/ %s)',
            $this->option('apply') ? 'Updated' : 'Would update', $n, number_format($usd, 2), number_format($before, 2), number_format($after, 2),
            $after < $before ? '-' : '+', number_format(abs($after - $before), 2)));
        if ($rates) {
            $this->line('SUNAT selling rate from '.min($rates).' to '.max($rates));
        }
        if ($failed) {
            $this->warn('SUNAT did not answer for '.count($failed).' date(s), they stay assumed: '.implode(', ', array_slice($failed, 0, 12)));
        }

        return 0;
    }
}
