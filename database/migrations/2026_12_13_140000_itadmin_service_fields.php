<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** IT Admin Services as HTD-IT: the account phone (Account section) and the Source column. Safe to run twice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('it_services', function (Blueprint $t) {
            if (! Schema::hasColumn('it_services', 'account_phone')) {
                $t->string('account_phone', 100)->nullable()->after('account_number');
            }
            if (! Schema::hasColumn('it_services', 'source_note')) {
                $t->text('source_note')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        foreach (['account_phone', 'source_note'] as $c) {
            if (Schema::hasColumn('it_services', $c)) {
                Schema::table('it_services', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
