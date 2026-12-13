<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin location scan v2 as HTD-IT (2026-12-13): the automatic scan's day / time (Monday … Sunday or Daily, HH:MM; null =
 * Daily 02:00), and what the scanning PC reports on each network scan -- public IP, Windows user, its cards and traceroutes
 * (pc_info JSON) and the alert (a network of another location, or one not registered). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('it_location_scans', function (Blueprint $t) {
            if (! Schema::hasColumn('it_location_scans', 'schedule_day')) {
                $t->string('schedule_day', 10)->nullable()->after('kind');
                $t->string('schedule_time', 5)->nullable()->after('schedule_day');
            }
        });
        Schema::table('it_network_scans', function (Blueprint $t) {
            if (! Schema::hasColumn('it_network_scans', 'public_ip')) {
                $t->string('public_ip', 45)->nullable()->after('scanner_local_ip');
                $t->string('win_user', 120)->nullable()->after('public_ip');
                $t->text('pc_info')->nullable()->after('win_user');
                $t->text('alert')->nullable()->after('pc_info');
            }
        });
    }

    public function down(): void
    {
        foreach (['it_location_scans' => ['schedule_day', 'schedule_time'], 'it_network_scans' => ['public_ip', 'win_user', 'pc_info', 'alert']] as $tb => $cols) {
            if (Schema::hasColumn($tb, $cols[0])) {
                Schema::table($tb, fn (Blueprint $t) => $t->dropColumn($cols));
            }
        }
    }
};
