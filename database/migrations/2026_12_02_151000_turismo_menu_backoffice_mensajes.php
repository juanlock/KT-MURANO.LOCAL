<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Turismo Cautivo's menu (user, 2026-12-02: "para turismo mete dentro de back office configuración, RRHH y cambia
 * formularios por Mensajes"): RRHH and Configuración become sub-groups of "Back Office y Administración" (after its
 * items), and the group Formularios is shown as "Mensajes". Only that company's menu; by keys, safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if (! $cid || ! DB::table('menu_positions')->where('company_id', $cid)->where('item_key', 'custom_tc_backoffice')->exists()) {
            return;
        }
        $last = (int) DB::table('menu_positions')->where('company_id', $cid)->where('parent_key', 'custom_tc_backoffice')->max('sort_order');
        foreach (['hrm', 'settings'] as $i => $key) {
            DB::table('menu_positions')->where('company_id', $cid)->where('item_key', $key)->where(fn ($q) => $q->whereNull('parent_key')->orWhere('parent_key', '!=', 'custom_tc_backoffice'))
                ->update(['parent_key' => 'custom_tc_backoffice', 'sort_order' => $last + 1 + $i, 'updated_at' => now()]);
        }
        DB::table('menu_positions')->where('company_id', $cid)->where('item_key', 'forms')->update(['label' => 'Mensajes', 'short_label' => 'Mensajes', 'updated_at' => now()]);   // short_label = the top bar's name
    }

    public function down(): void
    {
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if (! $cid) {
            return;
        }
        DB::table('menu_positions')->where('company_id', $cid)->where('item_key', 'hrm')->update(['parent_key' => null, 'sort_order' => 7]);
        DB::table('menu_positions')->where('company_id', $cid)->where('item_key', 'settings')->update(['parent_key' => null, 'sort_order' => 11]);
        DB::table('menu_positions')->where('company_id', $cid)->where('item_key', 'forms')->update(['label' => null, 'short_label' => null]);
    }
};
