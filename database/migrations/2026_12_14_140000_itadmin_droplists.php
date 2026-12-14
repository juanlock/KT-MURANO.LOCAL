<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin -> Settings -> Droplists as HTD-IT (2026-12-14): the editable drop lists of the IT Admin forms, per company
 * (App\Support\ItAdmin\ItDroplists seeds a list from the old constants the first time a company reads it).
 * Permission itadmin_lists (IT Admin role). Safe to run twice.
 */
return new class extends Migration
{
    private const PERMS = [
        'itadmin_lists' => ['IT Admin: edit the drop lists of the forms', 'IT Admin: editar las listas desplegables de los formularios'],
    ];

    private const TEXTS = [
        'Perm_ITAdmin_Lists' => ['Droplists: edit the drop lists of the forms', 'Listas: editar las listas desplegables de los formularios'],
        'IT_Droplists' => ['Droplists', 'Listas desplegables'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('it_droplist_options')) {
            Schema::create('it_droplist_options', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('list', 40);
                $t->string('value', 120);
                $t->string('area', 20)->nullable();
                $t->boolean('active')->default(true);
                $t->unsignedInteger('sort_order')->default(0);
                $t->timestamps();
                $t->unique(['company_id', 'list', 'value'], 'it_droplist_unique');
            });
        }
        foreach (self::PERMS as $name => [$en]) {
            if (! DB::table('permissions')->where('name', $name)->exists()) {
                DB::table('permissions')->insert(['name' => $name, 'label' => $en, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $pids = DB::table('permissions')->whereIn('name', array_keys(self::PERMS))->pluck('id');
        foreach (DB::table('roles')->where('name', 'IT Admin')->whereNull('deleted_at')->pluck('id') as $rid) {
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
        Schema::dropIfExists('it_droplist_options');
        $pids = DB::table('permissions')->whereIn('name', array_keys(self::PERMS))->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $pids)->delete();
        DB::table('permissions')->whereIn('id', $pids)->delete();
    }
};
