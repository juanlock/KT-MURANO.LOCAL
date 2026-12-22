<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The dollar of every day (user, 2026-12-22: "sacar el tipo de cambio del día y guardarlo en una tabla en Murano, para
 * usarlo como referencia, porque cambia diario"): SUNAT's buying / selling rate per date, filled every morning by
 * murano:sunat-rates (App\Support\ExchangeRates). Install-wide reference data, not a company's: Peru's rate is one for all.
 * Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('exchange_rates_daily')) {
            return;
        }
        Schema::create('exchange_rates_daily', function (Blueprint $t) {
            $t->id();
            $t->char('currency', 3)->default('USD');
            $t->date('date');
            $t->decimal('buy', 10, 4)->nullable();
            $t->decimal('sell', 10, 4);
            $t->string('source', 20)->default('SUNAT');
            $t->timestamps();
            $t->unique(['currency', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates_daily');
    }
};
