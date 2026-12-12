<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* IT Admin's menu as HTD-IT on 2026-12-09 (2026-12-12): new labels, English and Spanish. Safe to run twice. */
return new class extends Migration
{
    private const TEXTS = [
        'IT_BranchLocations' => ['Branch Locations', 'Sucursales'],
        'IT_Net_3_Network' => ['3 · Network', '3 · Red'],
        'IT_Net_4_ServicesShort' => ['4 · Services', '4 · Servicios'],
        'IT_ServicesShort' => ['Services', 'Servicios'],
        'IT_IpAddress' => ['IP Address', 'Direcciones IP'],
        'IT_AlertsPcs' => ['Alerts PCS', 'Alertas PCs'],
        'IT_AlertsServices' => ['Alerts Services', 'Alertas Servicios'],
        'IT_ProvidersMulti' => ['Providers Multi-Location', 'Proveedores multisede'],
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
    }

    public function down(): void
    {
    }
};
