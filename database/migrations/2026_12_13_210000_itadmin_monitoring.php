<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin -> Monitoring (2026-12-13): Murano's own monitor that does what Nagios does -- it does NOT read a Nagios server
 * (user's rule, 2026-12-13). Checks (ping / TCP port / HTTP / SSL certificate / DNS) on a device, an ISP line or a free target;
 * states OK / WARNING / CRITICAL / UNKNOWN with soft / hard states (retries), alerts (state changes), acknowledge, scheduled
 * downtime, e-mail notifications, response-time history. Two runners: the server (public targets, every 10 minutes) and a
 * local agent on a PC of the location (LAN targets, ping included, every few minutes).
 * Permission itadmin_monitor = acknowledge / downtime / run now; checks are edited with itadmin_manage. Safe to run twice.
 */
return new class extends Migration
{
    private const PERMS = [
        'itadmin_monitor' => ['IT Admin: monitoring -- acknowledge alerts, downtime, alert e-mails', 'IT Admin: monitoreo -- reconocer alertas, mantenimiento, correos de alerta'],
    ];

    private const TEXTS = [
        'Perm_ITAdmin_Monitor' => ['Monitoring: acknowledge alerts, downtime, alert e-mails', 'Monitoreo: reconocer alertas, mantenimiento, correos de alerta'],
        'IT_Monitoring' => ['Monitoring', 'Monitoreo'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('it_monitor_checks')) {
            Schema::create('it_monitor_checks', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('location_id')->nullable()->index();
                $t->unsignedBigInteger('asset_id')->nullable()->index();
                $t->unsignedBigInteger('isp_connection_id')->nullable()->index();
                $t->string('name', 150);
                $t->string('type', 10);                                  // ping | tcp | http | ssl | dns
                $t->string('target', 255);                               // host / IP / URL / domain
                $t->unsignedInteger('port')->nullable();
                $t->string('expect', 255)->nullable();                   // http: text that must be in the page; dns: expected IP
                $t->unsignedInteger('warn_ms')->nullable();
                $t->unsignedInteger('crit_ms')->nullable();
                $t->unsignedInteger('ssl_warn_days')->default(21);
                $t->string('runner', 10)->default('agent');              // server | agent
                $t->unsignedInteger('interval_min')->default(5);
                $t->unsignedTinyInteger('max_attempts')->default(3);
                $t->boolean('enabled')->default(true);
                $t->boolean('notify')->default(true);
                $t->tinyInteger('state')->nullable();                    // 0 OK 1 WARNING 2 CRITICAL 3 UNKNOWN, null = pending
                $t->string('state_type', 4)->default('hard');            // soft | hard
                $t->tinyInteger('hard_state')->nullable();
                $t->unsignedTinyInteger('attempt')->default(0);
                $t->timestamp('last_check_at')->nullable();
                $t->timestamp('last_change_at')->nullable();
                $t->unsignedInteger('last_ms')->nullable();
                $t->string('last_output', 500)->nullable();
                $t->unsignedBigInteger('ack_by')->nullable();
                $t->timestamp('ack_at')->nullable();
                $t->string('ack_note', 255)->nullable();
                $t->timestamp('downtime_until')->nullable();
                $t->string('downtime_note', 255)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_monitor_results')) {
            Schema::create('it_monitor_results', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('check_id');
                $t->timestamp('checked_at');
                $t->tinyInteger('state');
                $t->unsignedInteger('ms')->nullable();
                $t->index(['check_id', 'checked_at']);
            });
        }
        if (! Schema::hasTable('it_monitor_events')) {
            Schema::create('it_monitor_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('check_id')->index();
                $t->unsignedBigInteger('location_id')->nullable();
                $t->tinyInteger('state');
                $t->tinyInteger('prev_state')->nullable();
                $t->string('state_type', 4);
                $t->string('kind', 12)->default('alert');               // alert | recovery | ack | downtime
                $t->string('output', 500)->nullable();
                $t->boolean('notified')->default(false);
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamp('created_at')->nullable()->index();
            });
        }
        if (! Schema::hasTable('it_monitor_agents')) {
            Schema::create('it_monitor_agents', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('location_id')->index();
                $t->string('token_hash', 64)->nullable()->index();
                $t->text('token_enc')->nullable();
                $t->unsignedInteger('every_min')->default(5);
                $t->string('status', 10)->default('active');             // active | revoked
                $t->string('computer', 100)->nullable();
                $t->string('last_ip', 45)->nullable();
                $t->timestamp('last_seen_at')->nullable();
                $t->boolean('stale_alerted')->default(false);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        foreach (self::PERMS as $name => [$en]) {
            if (! DB::table('permissions')->where('name', $name)->exists()) {
                DB::table('permissions')->insert(['name' => $name, 'label' => $en, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $pids = DB::table('permissions')->whereIn('name', array_keys(self::PERMS))->pluck('id');
        foreach (DB::table('roles')->whereIn('name', ['IT Admin', 'Manager'])->whereNull('deleted_at')->pluck('id') as $rid) {
            foreach ($pids as $pid) {
                if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $pid)->exists()) {
                    DB::table('permission_role')->insert(['role_id' => $rid, 'permission_id' => $pid]);
                }
            }
        }
        foreach (self::PERMS + self::TEXTS as $key => [$en, $es]) {
            TranslationKeys::ensure($key, ['es' => $es]);
            foreach (['en' => $en, 'es' => $es] as $col => $text) {
                DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', [$key])
                    ->where(fn ($q) => $q->whereNull($col)->orWhere($col, '')->orWhere($col, $key))
                    ->update([$col => $text, 'updated_at' => now()]);
            }
        }
        if (function_exists('forget_db_translations')) {
            forget_db_translations();
        }
    }

    public function down(): void
    {
        foreach (['it_monitor_agents', 'it_monitor_events', 'it_monitor_results', 'it_monitor_checks'] as $t) {
            Schema::dropIfExists($t);
        }
        $pids = DB::table('permissions')->whereIn('name', array_keys(self::PERMS))->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $pids)->delete();
        DB::table('permissions')->whereIn('id', $pids)->delete();
    }
};
