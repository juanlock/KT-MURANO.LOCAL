<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Satellites (2026-12-04, HORDEX): a company's Murano on its own PC that sends its changes to the central every hour.
 * satellites = one per company (status, keys, DB data for its .env, last sync); satellite_syncs = each sync's result
 * (the table in the company profile); satellite_id_map = satellite id -> central id of rows born there;
 * satellite_journal = every change received (who, when, which record, hash chain). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('satellites')) {
            Schema::create('satellites', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->unique();
                $t->string('name', 120)->nullable();
                $t->string('status', 20)->default('active'); // active | revoked
                $t->text('key_enc');
                $t->text('app_key_enc');
                $t->string('local_url', 190)->nullable();
                $t->string('db_host', 120)->default('127.0.0.1');
                $t->unsignedInteger('db_port')->default(3306);
                $t->string('db_name', 64)->nullable();
                $t->string('db_user', 64)->nullable();
                $t->text('db_pass_enc')->nullable();
                $t->unsignedBigInteger('last_seq')->default(0);
                $t->string('last_hash', 64)->nullable();
                $t->timestamp('last_sync_at')->nullable();
                $t->string('last_ip', 64)->nullable();
                $t->string('version', 40)->nullable();
                $t->timestamp('permit_expires_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('satellite_syncs')) {
            Schema::create('satellite_syncs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('satellite_id')->index();
                $t->string('status', 20); // ok | warning | error | refused
                $t->unsignedInteger('received')->default(0);
                $t->unsignedInteger('applied')->default(0);
                $t->unsignedInteger('skipped')->default(0);
                $t->unsignedInteger('errors')->default(0);
                $t->text('message')->nullable();
                $t->string('ip', 64)->nullable();
                $t->string('version', 40)->nullable();
                $t->unsignedInteger('pending')->default(0);
                $t->unsignedInteger('ms')->default(0);
                $t->timestamp('created_at')->nullable()->index();
            });
        }
        if (! Schema::hasTable('satellite_id_map')) {
            Schema::create('satellite_id_map', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('satellite_id');
                $t->string('table_name', 64);
                $t->unsignedBigInteger('sat_id');
                $t->unsignedBigInteger('central_id');
                $t->unique(['satellite_id', 'table_name', 'sat_id'], 'sat_map_unique');
            });
        }
        if (! Schema::hasTable('satellite_journal')) {
            Schema::create('satellite_journal', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('satellite_id');
                $t->unsignedBigInteger('seq');
                $t->string('table_name', 64);
                $t->unsignedBigInteger('sat_pk');
                $t->unsignedBigInteger('central_pk')->nullable();
                $t->char('op', 1);
                $t->unsignedBigInteger('sat_user_id')->nullable();
                $t->dateTime('changed_at')->nullable();
                $t->char('hash', 64)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['satellite_id', 'seq'], 'sat_journal_unique');
            });
        }
    }

    public function down(): void
    {
        // kept on purpose
    }
};
