<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * IT Admin as HTD-IT on 2026-12-17 (2026-12-18): the provider's main phone, the application's logo background and size,
 * and the "Providers & Services" menu label. Safe to run twice.
 */
return new class extends Migration
{
    private const TEXTS = [
        'IT_ProvidersServices' => ['Providers & Services', 'Proveedores y servicios'],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('it_providers', 'main_phone')) {
            Schema::table('it_providers', fn (Blueprint $t) => $t->string('main_phone', 60)->nullable()->after('phone'));
        }
        if (! Schema::hasColumn('it_applications', 'logo_bg')) {
            Schema::table('it_applications', fn (Blueprint $t) => $t->string('logo_bg', 12)->nullable()->after('logo'));
        }
        if (! Schema::hasColumn('it_applications', 'logo_scale')) {
            Schema::table('it_applications', fn (Blueprint $t) => $t->unsignedSmallInteger('logo_scale')->nullable()->after('logo_bg'));
        }
        foreach (self::TEXTS as $key => [$en, $es]) {
            TranslationKeys::ensure($key, ['es' => $es]);
            foreach (['en' => $en, 'es' => $es] as $col => $text) {
                DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', [$key])
                    ->where(fn ($q) => $q->whereNull($col)->orWhere($col, '')->orWhere($col, $key))
                    ->update([$col => $text, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
    }
};
