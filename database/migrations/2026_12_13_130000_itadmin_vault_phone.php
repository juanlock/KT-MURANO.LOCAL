<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** IT Admin Passwords as HTD-IT: "Phone linked" (the cell phone a login is tied to) and the Source column. Safe to run twice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('it_credentials', function (Blueprint $t) {
            if (! Schema::hasColumn('it_credentials', 'phone')) {
                $t->string('phone', 60)->nullable()->after('username');
            }
            if (! Schema::hasColumn('it_credentials', 'source_note')) {
                $t->text('source_note')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        foreach (['phone', 'source_note'] as $c) {
            if (Schema::hasColumn('it_credentials', $c)) {
                Schema::table('it_credentials', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
