<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Integración -> Combustible Repsol (user's request, 2026-11-30). Repsol has no connector: the administration downloads
 * the fleet card's "Reporte Consumo Tarjeta" Excel and uploads it here.
 *  - transport_fuel_imports: every file kept (private, files/company_{id}/transport/fuel/) with its period and counts;
 *  - transport_fuel_loads: one row per load (Repsol's "Nota de Despacho" = unique per company; a later file only updates
 *    its invoice / billing status);
 *  - transport_trips.fuel_validated (+ _gal): the trip's share of the real loads of its bus (App\Support\TransportFuel),
 *    shown in blue on every board; the typed or calculated fuel stays in red;
 *  - permission transport_fuel_import (IT Admin, Manager, Director of the companies with transport);
 *  - dashboard board transport_fuel ("Combustible"): Turismo's Manager (administración) gets it on its list; the Director
 *    has no list (every board).
 * Safe to run twice; by name.
 */
return new class extends Migration
{
    private const PERM = 'transport_fuel_import';

    private const GROUP = 'transport_integration';

    private const ITEM = '/app/transport/fuel';

    private const TEXTS = [
        'Transport_FuelRepsol' => ['Repsol fuel', 'Combustible Repsol'],
        'transport_fuel_import' => ['Transport: upload the Repsol fuel report', 'Transporte: subir el reporte de combustible Repsol'],
        'Perm_Transport_Fuel' => ['Integration: upload the Repsol fleet card report (fuel)', 'Integración: subir el reporte de la tarjeta de flota Repsol (combustible)'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('transport_fuel_imports')) {
            Schema::create('transport_fuel_imports', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('file');
                $t->string('original_name');
                $t->string('sha256', 64)->nullable();
                $t->date('period_from')->nullable();
                $t->date('period_to')->nullable();
                $t->unsignedInteger('rows_total')->default(0);
                $t->unsignedInteger('rows_new')->default(0);
                $t->unsignedInteger('rows_updated')->default(0);
                $t->unsignedInteger('rows_same')->default(0);
                $t->unsignedInteger('rows_skipped')->default(0);
                $t->decimal('gallons', 14, 3)->default(0);
                $t->decimal('amount', 14, 2)->default(0);
                $t->json('skipped')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('transport_fuel_loads')) {
            Schema::create('transport_fuel_loads', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id');
                $t->unsignedBigInteger('import_id')->index();
                $t->string('dispatch_note', 40);
                $t->dateTime('loaded_at');
                $t->string('station_type', 30)->nullable();
                $t->string('city', 60)->nullable();
                $t->string('station', 80)->nullable();
                $t->string('card', 30)->nullable();
                $t->string('plate', 20);
                $t->unsignedInteger('vehicle_id')->nullable();
                $t->string('product', 80)->nullable();
                $t->string('unit', 20)->nullable();
                $t->decimal('gallons', 10, 3)->default(0);
                $t->decimal('unit_price', 10, 3)->default(0);
                $t->decimal('amount', 12, 2)->default(0);
                $t->string('invoice', 40)->nullable();
                $t->string('driver', 120)->nullable();
                $t->string('cost_center', 40)->nullable();
                $t->decimal('odometer', 14, 1)->nullable();
                $t->string('channel', 30)->nullable();          // Medio Consumo: Electrónico / Manual
                $t->string('billing_status', 30)->nullable();   // Facturado / No facturado
                $t->string('seller', 120)->nullable();
                $t->string('identification', 30)->nullable();   // Física / QR
                $t->unsignedSmallInteger('trips')->nullable();  // departures it was shared among (TransportFuel::allocate)
                $t->timestamps();
                $t->unique(['company_id', 'dispatch_note'], 'tfl_company_note');
                $t->index(['company_id', 'loaded_at'], 'tfl_company_at');
                $t->index(['vehicle_id', 'loaded_at'], 'tfl_vehicle_at');
            });
        }
        if (! Schema::hasColumn('transport_trips', 'fuel_validated')) {
            Schema::table('transport_trips', function (Blueprint $t) {
                $t->decimal('fuel_validated', 12, 2)->nullable()->after('fuel_cost');
                $t->decimal('fuel_validated_gal', 10, 3)->nullable()->after('fuel_validated');
            });
        }

        if (! DB::table('permissions')->where('name', self::PERM)->exists()) {
            DB::table('permissions')->insert(['name' => self::PERM, 'label' => self::TEXTS[self::PERM][0], 'created_at' => now(), 'updated_at' => now()]);
        }
        $pid = DB::table('permissions')->where('name', self::PERM)->value('id');
        $transportCompanies = DB::table('transport_locations')->whereNull('deleted_at')->distinct()->pluck('company_id');
        $roles = DB::table('roles')->whereIn('company_id', $transportCompanies)->whereIn('name', ['IT Admin', 'Manager', 'Director'])->whereNull('deleted_at')->pluck('id');
        foreach ($roles as $rid) {
            if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $pid)->exists()) {
                DB::table('permission_role')->insert(['role_id' => $rid, 'permission_id' => $pid]);
            }
        }

        // The board "Combustible" for administración (Manager) where the role has its own list; Director / IT Admin have none.
        foreach (DB::table('roles')->whereIn('company_id', $transportCompanies)->where('name', 'Manager')->whereNull('deleted_at')->whereNotNull('dashboard_tabs')->get(['id', 'dashboard_tabs']) as $r) {
            $list = json_decode((string) $r->dashboard_tabs, true);
            if (is_array($list) && $list && ! in_array('transport_fuel', $list, true)) {
                $list[] = 'transport_fuel';
                DB::table('roles')->where('id', $r->id)->update(['dashboard_tabs' => json_encode($list), 'updated_at' => now()]);
            }
        }

        // Companies whose menu already has the "Integración" group: the item after the AuraSoft ones.
        $now = now();
        foreach (DB::table('menu_positions')->where('item_key', self::GROUP)->pluck('company_id')->unique() as $cid) {
            if (! DB::table('menu_positions')->where('company_id', $cid)->where('item_key', self::ITEM)->exists()) {
                $sort = (int) DB::table('menu_positions')->where('company_id', $cid)->where('parent_key', self::GROUP)->max('sort_order') + 1;
                DB::table('menu_positions')->insert([
                    'company_id' => $cid, 'item_key' => self::ITEM, 'parent_key' => self::GROUP, 'sort_order' => $sort,
                    'external' => 0, 'is_custom' => 0, 'hidden' => 0, 'location' => 'sidebar', 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        foreach (self::TEXTS as $key => [$en, $es]) {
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
        DB::table('menu_positions')->where('item_key', self::ITEM)->delete();
        $pid = DB::table('permissions')->where('name', self::PERM)->value('id');
        if ($pid) {
            DB::table('permission_role')->where('permission_id', $pid)->delete();
            DB::table('permissions')->where('id', $pid)->delete();
        }
        if (Schema::hasColumn('transport_trips', 'fuel_validated')) {
            Schema::table('transport_trips', fn (Blueprint $t) => $t->dropColumn(['fuel_validated', 'fuel_validated_gal']));
        }
        Schema::dropIfExists('transport_fuel_loads');
        Schema::dropIfExists('transport_fuel_imports');
    }
};
