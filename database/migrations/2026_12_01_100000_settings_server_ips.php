<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Jelaf accepts only the IPs it was told (user, 2026-12-01: "coordinaré con ellos para usar esas 2 ips"): production
 * (Hostinger) and the standby copy (DreamHost) each leave with one outgoing IP. settings.server_ips (AdminSystem 999)
 * keeps the IPs registered with Jelaf, the last ones seen and the key of the public check; murano:ip-watch alerts the
 * SuperAdmin when a server's IP is no longer the registered one. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('settings', 'server_ips')) {
            Schema::table('settings', function (Blueprint $t) {
                $t->json('server_ips')->nullable();
            });
        }
        $row = DB::table('settings')->where('company_id', 999)->first();
        if ($row && ! $row->server_ips) {
            DB::table('settings')->where('company_id', 999)->update(['server_ips' => json_encode([
                // Checked over SSH on 2026-12-01 (api.ipify.org from each server).
                'allowed' => ['production' => '195.35.38.152', 'secondary' => '67.205.25.75'],
                'token' => Str::random(40),
                'seen' => [],
            ])]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('settings', 'server_ips')) {
            Schema::table('settings', fn (Blueprint $t) => $t->dropColumn('server_ips'));
        }
    }
};
