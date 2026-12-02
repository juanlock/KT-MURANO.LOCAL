<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Browser tab titles (user, 2026-12-02: "cambia en los títulos de las páginas Develop with IA -> - Developed by KcolTech"):
 * the generic page-title suffixes ("Develop with IA", and the old "Ultimate Inventory With POS") become "Developed by
 * KcolTech" in every company, the template 999 included (new companies are cloned from it). A company's own suffix
 * (RubaGarden Landscape, KcolTech, ...) is left alone. By value, safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->whereIn('page_title_suffix', ['Develop with IA', 'Ultimate Inventory With POS'])
            ->update(['page_title_suffix' => 'Developed by KcolTech', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('settings')->where('page_title_suffix', 'Developed by KcolTech')->update(['page_title_suffix' => 'Develop with IA']);
    }
};
