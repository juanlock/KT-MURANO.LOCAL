<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * The dollar of each day (user, 2026-12-22): SUNAT's rate stored in exchange_rates_daily, so every screen and report uses
 * the same figure for a date and nothing depends on the free service answering at that moment. Source: apis.net.pe v1
 * (free, no token -- the same as the RUC lookup). A past day's rate never changes, so a stored row is never asked again.
 */
class ExchangeRates
{
    public const URL = 'https://api.apis.net.pe/v1/tipo-cambio-sunat';

    /** Stored row of a date: ['date', 'buy', 'sell', 'source'] or null. */
    public static function stored(string $date, string $currency = 'USD'): ?array
    {
        if (! Schema::hasTable('exchange_rates_daily')) {
            return null;
        }
        $r = DB::table('exchange_rates_daily')->where('currency', $currency)->where('date', substr($date, 0, 10))->first();

        return $r ? ['date' => (string) $r->date, 'buy' => $r->buy !== null ? (float) $r->buy : null, 'sell' => (float) $r->sell, 'source' => $r->source] : null;
    }

    /** SUNAT's rate of a date: the stored row, else asked once and stored. Null when SUNAT does not answer. */
    public static function usd(string $date): ?array
    {
        $date = substr($date, 0, 10);
        if ($row = self::stored($date)) {
            return $row;
        }
        try {
            $j = Http::timeout(12)->acceptJson()->get(self::URL, ['fecha' => $date])->json();
        } catch (\Throwable $e) {
            return null;
        }
        if (! is_array($j) || empty($j['venta']) || (float) $j['venta'] <= 0) {
            return null;
        }
        $row = ['date' => $date, 'buy' => ! empty($j['compra']) ? (float) $j['compra'] : null, 'sell' => (float) $j['venta'], 'source' => 'SUNAT'];
        if (Schema::hasTable('exchange_rates_daily')) {
            DB::table('exchange_rates_daily')->updateOrInsert(
                ['currency' => 'USD', 'date' => $date],
                ['buy' => $row['buy'], 'sell' => $row['sell'], 'source' => 'SUNAT', 'created_at' => now(), 'updated_at' => now()]
            );
        }

        return $row;
    }

    /** SUNAT's selling rate of a date (a supplier invoice is a liability), or null. */
    public static function usdSell(string $date): ?float
    {
        return self::usd($date)['sell'] ?? null;
    }
}
