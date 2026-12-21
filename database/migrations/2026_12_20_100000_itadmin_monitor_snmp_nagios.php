<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin -> Monitoring (2026-12-20): HTD-IT's monitor engine (2026-12-15) merged into Murano's own monitor -- no second set
 * of tables. it_monitor_checks gets what HTD's monitor_hosts / monitor_services had: params (SNMP OID / NSClient variable /
 * QNAP item / ping thresholds), an own secret (SNMP community or NSClient password, encrypted), retry interval, host group
 * and where it came from (manual | nagios:<server id> + the Nagios host / service / command, the re-import key).
 * it_monitor_settings = per company: the mode switch (murano = Murano checks | nagios = read the company's Nagios servers)
 * and the default SNMP community / NSClient password (encrypted). it_monitor_nagios = the company's Nagios servers
 * (JSON CGIs, read only; password encrypted). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cols = [
            'params' => fn (Blueprint $t) => $t->json('params')->nullable()->after('expect'),
            'secret_enc' => fn (Blueprint $t) => $t->text('secret_enc')->nullable()->after('params'),
            'retry_min' => fn (Blueprint $t) => $t->unsignedInteger('retry_min')->default(1)->after('interval_min'),
            'host_group' => fn (Blueprint $t) => $t->string('host_group', 191)->nullable()->after('name'),
            'source' => fn (Blueprint $t) => $t->string('source', 20)->default('manual')->after('created_by'),
            'nagios_host' => fn (Blueprint $t) => $t->string('nagios_host', 120)->nullable()->after('source'),
            'nagios_service' => fn (Blueprint $t) => $t->string('nagios_service', 150)->nullable()->after('nagios_host'),
            'check_command' => fn (Blueprint $t) => $t->string('check_command', 500)->nullable()->after('nagios_service'),
        ];
        foreach ($cols as $col => $add) {
            if (! Schema::hasColumn('it_monitor_checks', $col)) {
                Schema::table('it_monitor_checks', $add);
            }
        }

        if (! Schema::hasTable('it_monitor_settings')) {
            Schema::create('it_monitor_settings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->unique();
                $t->string('mode', 10)->default('murano');               // murano | nagios
                $t->text('snmp_community_enc')->nullable();
                $t->unsignedTinyInteger('snmp_version')->default(1);     // 1 = v1, 2 = v2c
                $t->text('nsclient_password_enc')->nullable();
                $t->unsignedInteger('nsclient_port')->default(12489);
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_monitor_nagios')) {
            Schema::create('it_monitor_nagios', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('name', 100);
                $t->string('url', 255);                                  // https://nagios.example/nagios (the CGIs are under /cgi-bin)
                $t->string('username', 100)->nullable();
                $t->text('password_enc')->nullable();
                $t->boolean('verify_ssl')->default(false);
                $t->timestamp('last_import_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('it_monitor_nagios');
        Schema::dropIfExists('it_monitor_settings');
        foreach (['params', 'secret_enc', 'retry_min', 'host_group', 'source', 'nagios_host', 'nagios_service', 'check_command'] as $col) {
            if (Schema::hasColumn('it_monitor_checks', $col)) {
                Schema::table('it_monitor_checks', fn (Blueprint $t) => $t->dropColumn($col));
            }
        }
    }
};
