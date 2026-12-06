<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flota's alerts stay until someone attends them (user, 2026-12-05: "no es por fecha, solo se dejan de ver cuando se ha
 * atendido"). One row per attended alert: bus + kind (twice / idle / no_fuel) + the day it happened. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transport_fleet_alert_acks')) {
            return;
        }
        Schema::create('transport_fleet_alert_acks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->index();
            $t->unsignedBigInteger('vehicle_id');
            $t->string('kind', 20);
            $t->date('alert_date');
            $t->string('note', 255)->nullable();
            $t->unsignedBigInteger('attended_by')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'vehicle_id', 'kind', 'alert_date'], 'tfaa_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_fleet_alert_acks');
    }
};
