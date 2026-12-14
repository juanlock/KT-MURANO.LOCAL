<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** IT Admin (HTD-IT asset model photos, 2026-12-13): one photo per manufacturer + model of a company, shown by every device of
 *  that model without a picture of its own. Safe to run twice. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_model_photos')) {
            Schema::create('it_model_photos', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('manufacturer', 120)->default('');
                $t->string('model', 120);
                $t->string('path', 255);
                $t->timestamps();
                $t->unique(['company_id', 'manufacturer', 'model'], 'it_model_photos_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('it_model_photos');
    }
};
