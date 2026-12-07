<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Jelaf Programación -- Rol de salidas (user's request, 2026-12-07: "lo actualice a las 4pm todos los días", "todo lo que
 * podamos usar en el tablero"): one row per Jelaf departure (its programación number) with the bus, the pilot, co-pilots
 * and hostess with their licences, route, service, hour and workshop time. Filled by JelafSync report "roster" (16:00 on
 * the server, and by hand from Integración -> Jelaf automático). A re-run of a range replaces it. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Tiempos entre oficinas (2026-12-07): how long each route takes per service, from the same Jelaf site.
        if (! Schema::hasTable('transport_jelaf_travel_times')) {
            Schema::create('transport_jelaf_travel_times', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id');
                $t->string('jelaf_code', 10);              // Codi_tiempo
                $t->string('origin', 60)->nullable();
                $t->string('destination', 60)->nullable();
                $t->string('service', 40)->nullable();
                $t->unsignedSmallInteger('minutes')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'jelaf_code']);
            });
        }
        if (Schema::hasTable('transport_jelaf_roster')) {
            return;
        }
        Schema::create('transport_jelaf_roster', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('company_id');
            $t->unsignedInteger('programacion');           // Jelaf CODI_PROGRAMACION
            $t->date('travel_date');
            $t->time('travel_time')->nullable();
            $t->time('workshop_time')->nullable();         // TALLER: when the bus leaves the workshop
            $t->unsignedInteger('jelaf_company')->nullable();
            $t->string('origin', 60)->nullable();          // SUCURSAL
            $t->string('destination', 60)->nullable();     // RUTA
            $t->string('point_of_sale', 60)->nullable();   // PTOVENTA (the terminal it leaves from)
            $t->string('service', 40)->nullable();
            $t->string('bus_code', 10)->nullable();
            $t->string('bus_internal', 10)->nullable();    // CODIGO_INTERNO
            $t->string('plate', 12)->nullable();
            $t->string('driver_code', 10)->nullable();
            $t->string('driver', 120)->nullable();
            $t->string('driver_license', 20)->nullable();
            $t->string('copilot_code', 10)->nullable();
            $t->string('copilot', 120)->nullable();
            $t->string('copilot_license', 20)->nullable();
            $t->string('copilot2_code', 10)->nullable();
            $t->string('copilot2', 120)->nullable();
            $t->string('hostess_code', 10)->nullable();
            $t->string('hostess', 120)->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'programacion']);
            $t->index(['company_id', 'travel_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_jelaf_roster');
        Schema::dropIfExists('transport_jelaf_travel_times');
    }
};
