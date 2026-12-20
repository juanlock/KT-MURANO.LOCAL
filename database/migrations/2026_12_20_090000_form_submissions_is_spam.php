<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* A form submission marked as spam by hand (2026-12-20, Contáctenos modal). Safe to run twice. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('form_submissions', 'is_spam')) {
            Schema::table('form_submissions', fn (Blueprint $t) => $t->boolean('is_spam')->default(false)->after('is_read'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('form_submissions', 'is_spam')) {
            Schema::table('form_submissions', fn (Blueprint $t) => $t->dropColumn('is_spam'));
        }
    }
};
