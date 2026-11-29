<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * IT Admin (2026-11-29, from HTD-IT): scanning a whole location -- one cmd line that sweeps every office network of the location
 * and uploads by itself (kind manual, one use, 2 hours), or the nightly Windows task (kind agent: a token that stays until it is
 * revoked; the task downloads the current batch every night). Each network with devices becomes a scan to review. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_location_scans')) {
            Schema::create('it_location_scans', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('location_id')->index();
                $t->string('kind', 10);                                     // manual | agent
                $t->string('token_hash', 64)->nullable()->index();
                $t->text('token_enc')->nullable();
                $t->dateTime('expires_at')->nullable();
                $t->string('status', 12)->default('waiting');               // waiting | received (manual) · active | revoked (agent)
                $t->unsignedInteger('created_by')->nullable();
                $t->string('computer', 120)->nullable();
                $t->dateTime('last_seen_at')->nullable();
                $t->dateTime('last_upload_at')->nullable();
                $t->string('last_result', 500)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasColumn('it_network_scans', 'location_scan_id')) {
            Schema::table('it_network_scans', fn (Blueprint $t) => $t->unsignedBigInteger('location_scan_id')->nullable()->after('network_id'));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('it_location_scans');
    }
};
