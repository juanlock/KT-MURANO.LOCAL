<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin employee modal as HTD-IT (2026-12-13): the IT contact data Murano's employees don't have -- extension,
 * DID external, home phone, emergency phone, AD user -- in the module's own table (one row per employee). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_employee_info')) {
            Schema::create('it_employee_info', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedInteger('employee_id')->unique();
                $t->string('ext', 20)->nullable();
                $t->string('did_phone', 150)->nullable();
                $t->string('home_phone', 150)->nullable();
                $t->string('emergency_phone', 150)->nullable();
                $t->string('ad_username', 100)->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('it_employee_info');
    }
};
