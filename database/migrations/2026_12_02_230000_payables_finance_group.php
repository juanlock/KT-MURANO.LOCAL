<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Supplier invoices, second round (user, 2026-12-02):
 *  - an invoice can name several buses ("BICAPA BUS 230-200-220, MASILLA BUS 270"): purchases.vehicle_ids (JSON) and one
 *    vehicle_maintenances row per bus (vehicle_maintenances.purchase_id), the amount shared equally;
 *  - what the import writes is the system's, not the user's: purchases.import_note (shown at the foot), notes = the user's;
 *  - suppliers can be merged (Mayte's sheet spells the same supplier several ways): provider_merges keeps what moved, so the
 *    IT Admin can undo it (permission transport_supplier_merges);
 *  - Turismo's Back Office gets the group "ASUNTOS FINANCIEROS" with "Factura" (the supplier invoices) and "Proveedores"
 *    (the basic supplier form: its invoices, what is owed); the old Suppliers entry of that menu is hidden.
 * Safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $t) {
            if (! Schema::hasColumn('purchases', 'vehicle_ids')) {
                $t->json('vehicle_ids')->nullable();
            }
            if (! Schema::hasColumn('purchases', 'import_note')) {
                $t->string('import_note', 500)->nullable();
            }
        });
        Schema::table('vehicle_maintenances', function (Blueprint $t) {
            if (! Schema::hasColumn('vehicle_maintenances', 'purchase_id')) {
                $t->integer('purchase_id')->nullable()->index();
            }
        });
        if (! Schema::hasTable('provider_merges')) {
            Schema::create('provider_merges', function (Blueprint $t) {
                $t->id();
                $t->integer('company_id')->index();
                $t->integer('kept_id');
                $t->integer('merged_id');
                $t->string('kept_name', 190)->nullable();
                $t->string('merged_name', 190)->nullable();
                $t->json('merged_row');    // the merged supplier as it was
                $t->json('moved');         // {table: [ids]} re-pointed to the kept one
                $t->json('kept_before')->nullable();   // kept supplier's fields filled from the merged one
                $t->integer('user_id')->nullable();
                $t->timestamp('reverted_at')->nullable();
                $t->integer('reverted_by')->nullable();
                $t->timestamps();
            });
        }

        // existing data: the import's text moves out of the user's notes; one bus -> vehicle_ids; maintenance rows get purchase_id
        DB::table('purchases')->whereNotNull('expense_kind')->where('notes', 'like', 'Importado de %')->whereNull('import_note')
            ->update(['import_note' => DB::raw('notes'), 'notes' => null]);
        DB::table('purchases')->whereNotNull('expense_kind')->whereNotNull('vehicle_id')->whereNull('vehicle_ids')
            ->update(['vehicle_ids' => DB::raw("JSON_ARRAY(vehicle_id)")]);
        DB::statement('UPDATE vehicle_maintenances m JOIN purchases p ON p.maintenance_id = m.id SET m.purchase_id = p.id WHERE m.purchase_id IS NULL');

        foreach (['transport_supplier_merges' => ['IT Admin']] as $perm => $roles) {
            if (! DB::table('permissions')->where('name', $perm)->exists()) {
                DB::table('permissions')->insert(['name' => $perm, 'label' => $perm, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if ($cid) {
            $pid = DB::table('permissions')->where('name', 'transport_supplier_merges')->value('id');
            foreach (DB::table('roles')->where('company_id', $cid)->where('name', 'IT Admin')->whereNull('deleted_at')->pluck('id') as $rid) {
                if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $pid)->exists()) {
                    DB::table('permission_role')->insert(['permission_id' => $pid, 'role_id' => $rid]);
                }
            }
            $now = now();
            $place = function (string $key, ?string $parent, int $sort, array $extra = []) use ($cid, $now) {
                $q = fn () => DB::table('menu_positions')->where('company_id', $cid)->where('item_key', $key);
                $set = ['parent_key' => $parent, 'sort_order' => $sort, 'hidden' => 0, 'updated_at' => $now] + $extra;
                $q()->exists() ? $q()->update($set) : DB::table('menu_positions')->insert($set + ['company_id' => $cid, 'item_key' => $key, 'external' => 0,
                    'is_custom' => 0, 'location' => 'sidebar', 'created_at' => $now]);
            };
            if (DB::table('menu_positions')->where('company_id', $cid)->where('item_key', 'custom_tc_backoffice')->exists()) {
                $place('custom_tc_finanzas', 'custom_tc_backoffice', -1, ['label' => 'ASUNTOS FINANCIEROS', 'short_label' => 'ASUNTOS FINANCIEROS', 'icon' => 'landmark', 'is_custom' => 1]);
                $place('/app/transport/payables', 'custom_tc_finanzas', 0, ['label' => 'Factura', 'short_label' => 'Factura']);
                $place('/app/transport/suppliers', 'custom_tc_finanzas', 1, ['label' => 'Proveedores', 'short_label' => 'Proveedores']);
                DB::table('menu_positions')->where('company_id', $cid)->where('item_key', 'custom_suppliers')->update(['hidden' => 1, 'updated_at' => $now]);
            }
        }
        $texts = [
            'Transport_Suppliers' => ['Suppliers', 'Proveedores'],
            'Perm_Transport_Supplier_Merges' => ['Suppliers: see and undo the merges', 'Proveedores: ver y revertir las uniones'],
        ];
        foreach ($texts as $key => [$en, $es]) {
            TranslationKeys::ensure($key, ['es' => $es]);
            DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', [$key])->update(['en' => $en, 'es' => $es, 'updated_at' => now()]);
        }
        if (function_exists('forget_db_translations')) {
            forget_db_translations();
        }
    }

    public function down(): void
    {
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if ($cid) {
            DB::table('menu_positions')->where('company_id', $cid)->whereIn('item_key', ['custom_tc_finanzas', '/app/transport/suppliers'])->delete();
            DB::table('menu_positions')->where('company_id', $cid)->where('item_key', '/app/transport/payables')->update(['parent_key' => 'custom_tc_backoffice', 'label' => null, 'short_label' => null]);
            DB::table('menu_positions')->where('company_id', $cid)->where('item_key', 'custom_suppliers')->update(['hidden' => 0]);
        }
    }
};
