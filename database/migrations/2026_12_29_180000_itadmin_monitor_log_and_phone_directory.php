<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin (2026-12-29, HTD-IT v356 + Phone Directory): the status text of every check (it_monitor_results.output, the "Check log"
 * of the host panel) and the menu label of the Phone Directory. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('it_monitor_results') && ! Schema::hasColumn('it_monitor_results', 'output')) {
            Schema::table('it_monitor_results', fn (Blueprint $t) => $t->string('output', 500)->nullable()->after('ms'));
        }
        TranslationKeys::ensure('IT_PhoneDirectory', ['es' => 'Directorio telefónico']);
        DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', ['IT_PhoneDirectory'])->where('en', 'IT_PhoneDirectory')
            ->update(['en' => 'Phone Directory', 'updated_at' => now()]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('it_monitor_results', 'output')) {
            Schema::table('it_monitor_results', fn (Blueprint $t) => $t->dropColumn('output'));
        }
    }
};
