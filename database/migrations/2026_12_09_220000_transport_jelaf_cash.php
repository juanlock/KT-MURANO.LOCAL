<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Turismo's Caja from Jelaf (user, 2026-12-09): AuraSoft's Liquidación Detallada was only uploaded by hand (01-10 to
 * 24-11), so the Caja board now also reads two Jelaf reports downloaded with the others (JelafSync 'cash'):
 *  - kind 'point': Reporte por Punto de Venta y Sucursal, one row per point of sale and channel and day (tickets,
 *    parcels, excess; cash, Yape, cards, pay at destination; cash income and expenses).
 *  - kind 'cancel': Documentos Anulados (pasajes), one row per cancelled ticket.
 * Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transport_jelaf_cash')) {
            return;
        }
        Schema::create('transport_jelaf_cash', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->date('day');
            $t->string('kind', 10);
            $t->string('branch', 60)->nullable();
            $t->string('point', 60)->nullable();
            $t->string('channel', 30)->nullable();
            $t->string('cashier', 80)->nullable();
            $t->string('doc', 30)->nullable();
            $t->unsignedInteger('tickets_n')->default(0);
            $t->decimal('tickets', 12, 2)->default(0);
            $t->decimal('parcels', 12, 2)->default(0);
            $t->decimal('excess', 12, 2)->default(0);
            $t->decimal('cash', 12, 2)->default(0);
            $t->decimal('yape', 12, 2)->default(0);
            $t->decimal('cards', 12, 2)->default(0);
            $t->decimal('pay_later', 12, 2)->default(0);
            $t->decimal('cash_in', 12, 2)->default(0);
            $t->decimal('cash_out', 12, 2)->default(0);
            $t->decimal('amount', 12, 2)->default(0);
            $t->timestamp('created_at')->nullable();
            $t->index(['company_id', 'day', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_jelaf_cash');
    }
};
