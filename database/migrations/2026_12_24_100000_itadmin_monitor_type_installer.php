<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin -> Monitoring (2026-12-24, HTD-IT v340): the host's Type chosen by hand (it_monitor_checks.type_override, null =
 * Auto; set on every check of the host) and the NSClient++ installer's allowed hosts (it_monitor_settings.nsclient_allowed_hosts:
 * the IPs that read NSClient, comma separated). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('it_monitor_checks') && ! Schema::hasColumn('it_monitor_checks', 'type_override')) {
            Schema::table('it_monitor_checks', function (Blueprint $t) {
                $t->string('type_override', 20)->nullable()->after('host_group');
            });
        }
        if (Schema::hasTable('it_monitor_settings') && ! Schema::hasColumn('it_monitor_settings', 'nsclient_allowed_hosts')) {
            Schema::table('it_monitor_settings', function (Blueprint $t) {
                $t->string('nsclient_allowed_hosts', 255)->nullable()->after('nsclient_port');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('it_monitor_checks', 'type_override')) {
            Schema::table('it_monitor_checks', fn (Blueprint $t) => $t->dropColumn('type_override'));
        }
        if (Schema::hasColumn('it_monitor_settings', 'nsclient_allowed_hosts')) {
            Schema::table('it_monitor_settings', fn (Blueprint $t) => $t->dropColumn('nsclient_allowed_hosts'));
        }
    }
};
