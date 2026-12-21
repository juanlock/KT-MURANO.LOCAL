<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * IT Admin menu as HTD-IT (2026-12-20): the new "Alerts Devices-Services" item (the monitor's hosts). Safe to run twice.
 */
return new class extends Migration
{
    private const TEXTS = [
        'IT_AlertsDevicesServices' => ['Alerts Devices-Services', 'Alertas Equipos-Servicios'],
    ];

    public function up(): void
    {
        foreach (self::TEXTS as $key => [$en, $es]) {
            TranslationKeys::ensure($key, ['es' => $es]);
            foreach (['en' => $en, 'es' => $es] as $col => $text) {
                DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', [$key])
                    ->where(fn ($q) => $q->whereNull($col)->orWhere($col, '')->orWhere($col, $key))
                    ->update([$col => $text, 'updated_at' => now()]);
            }
        }
        $this->relabel();
    }

    // HTD-IT's exact English label (Murano had "Networks IP").
    private function relabel(): void
    {
        DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', ['IT_Networks'])->where('en', 'Networks IP')->update(['en' => 'IP Networks', 'updated_at' => now()]);
    }

    public function down(): void
    {
    }
};
