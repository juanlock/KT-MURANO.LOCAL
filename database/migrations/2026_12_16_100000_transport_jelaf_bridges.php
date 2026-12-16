<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Puente Jelaf (2026-12-16): the PCs at a company's office that download Jelaf reports and send them to Murano
 * (App\Services\JelafBridge). One row per PC key; the key itself only encrypted. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transport_jelaf_bridges')) {
            Schema::create('transport_jelaf_bridges', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('name', 80);
                $t->text('key_enc');
                $t->timestamp('last_seen_at')->nullable();
                $t->string('last_pc', 60)->nullable();
                $t->timestamp('revoked_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_jelaf_bridges');
    }
};
