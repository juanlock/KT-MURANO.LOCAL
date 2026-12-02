<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The company's menu look by default (user, 2026-12-01: "todos los usuarios y roles de Turismo por defecto el menú lateral
 * en menú oscuro, color #5c2e91 y en modo horizontal"): settings.sidebar_layout_default (default / large / flat / dark) and
 * settings.menu_top_default (the menu in the top bar). Applied once per browser and person -- after that, what each one
 * picks in Customize or with the hamburger stays. Turismo Cautivo (1025): dark menu, #5c2e91, menu on top. Safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $t) {
            if (! Schema::hasColumn('settings', 'sidebar_layout_default')) {
                $t->string('sidebar_layout_default', 20)->nullable();
            }
            if (! Schema::hasColumn('settings', 'menu_top_default')) {
                $t->boolean('menu_top_default')->default(false);
            }
        });
        DB::table('settings')->where('company_id', 1025)->whereNull('deleted_at')
            ->update(['sidebar_layout_default' => 'dark', 'menu_top_default' => 1, 'primary_color' => '#5c2e91', 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $t) {
            foreach (['sidebar_layout_default', 'menu_top_default'] as $c) {
                if (Schema::hasColumn('settings', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
