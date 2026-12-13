<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin Purchases as HTD-IT (2026-12-13): the Amazon Business order report import (source / line_key keep a line
 * re-runnable), ASIN and Amazon's class, and who handled the line (Non-inventory / linked). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_purchases')) {
            return;
        }
        foreach ([
            'asin' => fn (Blueprint $t) => $t->string('asin', 20)->nullable()->after('part_number'),
            'class' => fn (Blueprint $t) => $t->string('class', 120)->nullable()->after('category'),
            'source' => fn (Blueprint $t) => $t->string('source', 20)->default('manual')->after('notes'),
            'line_key' => fn (Blueprint $t) => $t->string('line_key', 191)->nullable()->after('source'),
            'handled_by' => fn (Blueprint $t) => $t->string('handled_by', 120)->nullable()->after('line_key'),
            'handled_at' => fn (Blueprint $t) => $t->timestamp('handled_at')->nullable()->after('handled_by'),
        ] as $col => $add) {
            if (! Schema::hasColumn('it_purchases', $col)) {
                Schema::table('it_purchases', $add);
            }
        }
        if (! collect(Schema::getIndexes('it_purchases'))->contains(fn ($i) => $i['name'] === 'it_purchases_line_idx')) {
            Schema::table('it_purchases', fn (Blueprint $t) => $t->index(['company_id', 'source', 'line_key'], 'it_purchases_line_idx'));
        }
    }

    public function down(): void
    {
    }
};
