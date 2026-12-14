<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin, as HTD-IT (asset_antivirus / asset_remote_access): what the endpoint tools report per device, read-only,
 * refreshed by uploading their export (Symantec SEP devices CSV, GoTo Resolve devices xlsx) -- ItEndpointImport.
 * Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_asset_antivirus')) {
            Schema::create('it_asset_antivirus', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('asset_id')->unique();
                $t->string('product', 100)->default('Symantec Endpoint Protection');
                $t->string('device_id', 100)->nullable();        // the tool's own id (re-imports match by it)
                $t->string('device_name', 191)->nullable();
                $t->string('logon_user', 191)->nullable();
                $t->string('device_group', 191)->nullable();
                $t->string('security_status', 30)->nullable();   // SECURE / AT_RISK
                $t->string('status_reason', 255)->nullable();
                $t->string('connection_status', 30)->nullable(); // ONLINE / OFFLINE
                $t->dateTime('last_seen_at')->nullable();
                $t->dateTime('enrolled_at')->nullable();
                $t->string('agent_version', 50)->nullable();
                $t->string('esa_version', 50)->nullable();
                $t->string('content_version', 100)->nullable();
                $t->string('os', 191)->nullable();
                $t->string('os_version', 50)->nullable();
                $t->string('ip_addresses', 255)->nullable();
                $t->string('mac_addresses', 255)->nullable();
                $t->string('domain', 191)->nullable();
                $t->string('source_file', 191)->nullable();
                $t->timestamps();
                $t->index(['company_id', 'device_id']);
            });
        }
        if (! Schema::hasTable('it_asset_remote_access')) {
            Schema::create('it_asset_remote_access', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('asset_id');
                $t->string('tool', 50);                            // e.g. GoTo
                $t->string('device_name', 191)->nullable();        // the tool's label, PINs / passwords stripped
                $t->string('hostname', 100)->nullable();
                $t->string('status', 20)->nullable();              // ONLINE / OFFLINE
                $t->string('status_text', 100)->nullable();        // as exported, e.g. "Offline for 67 days"
                $t->dateTime('last_seen_at')->nullable();
                $t->string('agent_version', 50)->nullable();
                $t->string('os', 100)->nullable();
                $t->string('os_version', 100)->nullable();
                $t->string('ip_addresses', 255)->nullable();
                $t->string('source_file', 191)->nullable();
                $t->timestamps();
                $t->unique(['asset_id', 'tool']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('it_asset_remote_access');
        Schema::dropIfExists('it_asset_antivirus');
    }
};
