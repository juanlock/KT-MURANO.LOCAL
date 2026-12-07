<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Jelaf's crew lists (user, 2026-12-07: "dale con todo"): Programación -> Reportes -> Listado de bus piloto ayudantes,
 * pilots (DNI, licence, phone, status) and hostesses, as Jelaf keeps them, by Jelaf's own code (the one the Rol de
 * salidas uses: transport_jelaf_roster.driver_code / hostess_code). employee_id = Turismo's employee with that DNI.
 * Imported from the PDFs (php artisan transport:jelaf-crew-import). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transport_jelaf_crew')) {
            return;
        }
        Schema::create('transport_jelaf_crew', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('company_id');
            $t->string('kind', 10);                     // pilot | hostess
            $t->string('jelaf_code', 10);
            $t->string('dni', 12)->nullable();
            $t->string('name', 150);
            $t->string('address', 200)->nullable();
            $t->string('license', 20)->nullable();      // brevete
            $t->string('phone', 20)->nullable();
            $t->boolean('active')->nullable();          // null = Jelaf shows no status
            $t->unsignedInteger('employee_id')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'kind', 'jelaf_code']);
            $t->index(['company_id', 'dni']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_jelaf_crew');
    }
};
