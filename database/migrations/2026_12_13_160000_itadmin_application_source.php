<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** IT Admin Applications as HTD-IT: the Source column. Safe to run twice. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('it_applications', 'source_note')) {
            Schema::table('it_applications', fn (Blueprint $t) => $t->text('source_note')->nullable()->after('notes'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('it_applications', 'source_note')) {
            Schema::table('it_applications', fn (Blueprint $t) => $t->dropColumn('source_note'));
        }
    }
};
