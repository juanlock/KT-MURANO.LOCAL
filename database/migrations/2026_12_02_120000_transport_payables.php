<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Facturas de proveedores (user, 2026-12-02: "tenemos un módulo purchases, habilítalo para Turismo pero solo los formularios
 * básicos"; Mayte's PAGO DE PROVEEDORES 2026.xlsx, task #225). The invoices live in `purchases` (one service line, no stock):
 *  - supplier_invoice / due_date / concept / expense_kind / vehicle_id: what her weekly sheet has (+ the invoice number);
 *  - maintenance_id: the vehicle_maintenances row an invoice of a bus makes (maintenance, repairs, parts, tyres, insurance),
 *    so the bus's cost per km on every board comes from real invoices;
 *  - source_ref: the line of her weekly sheet an invoice came from (re-importing never repeats it).
 * Permission transport_payables (Director, Manager, IT Admin of Turismo). By names, safe twice.
 */
return new class extends Migration
{
    private const ROLES = ['Director', 'Manager', 'IT Admin'];

    private const TEXTS = [
        'Transport_Payables' => ['Supplier invoices', 'Facturas de proveedores'],
        'Perm_Transport_Payables' => ['Supplier invoices: record, pay and the week\'s payment schedule', 'Facturas de proveedores: registrar, pagar y la programación de pagos de la semana'],
    ];

    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $t) {
            if (! Schema::hasColumn('purchases', 'supplier_invoice')) {
                $t->string('supplier_invoice', 60)->nullable()->after('Ref');
            }
            if (! Schema::hasColumn('purchases', 'due_date')) {
                $t->date('due_date')->nullable()->after('date');
            }
            if (! Schema::hasColumn('purchases', 'concept')) {
                $t->string('concept', 255)->nullable();
            }
            if (! Schema::hasColumn('purchases', 'expense_kind')) {
                $t->string('expense_kind', 30)->nullable();
            }
            if (! Schema::hasColumn('purchases', 'vehicle_id')) {
                $t->integer('vehicle_id')->nullable()->index();
            }
            if (! Schema::hasColumn('purchases', 'maintenance_id')) {
                $t->integer('maintenance_id')->nullable();
            }
            if (! Schema::hasColumn('purchases', 'source_ref')) {
                $t->string('source_ref', 64)->nullable()->index();
            }
        });

        if (! DB::table('permissions')->where('name', 'transport_payables')->exists()) {
            DB::table('permissions')->insert(['name' => 'transport_payables', 'label' => 'transport_payables', 'created_at' => now(), 'updated_at' => now()]);
        }
        $pid = DB::table('permissions')->where('name', 'transport_payables')->value('id');
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        // Turismo's own menu: first item of "Back Office y Administración" (the administration's group).
        if ($cid && ! DB::table('menu_positions')->where('company_id', $cid)->where('item_key', '/app/transport/payables')->exists()) {
            $parent = DB::table('menu_positions')->where('company_id', $cid)->where('item_key', 'custom_tc_backoffice')->exists() ? 'custom_tc_backoffice' : 'transport';
            DB::table('menu_positions')->insert(['company_id' => $cid, 'item_key' => '/app/transport/payables', 'parent_key' => $parent,
                'hidden' => 0, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($cid) {
            foreach (DB::table('roles')->where('company_id', $cid)->whereIn('name', self::ROLES)->whereNull('deleted_at')->pluck('id') as $rid) {
                if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $pid)->exists()) {
                    DB::table('permission_role')->insert(['permission_id' => $pid, 'role_id' => $rid]);
                }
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
        $pid = DB::table('permissions')->where('name', 'transport_payables')->value('id');
        if ($pid) {
            DB::table('permission_role')->where('permission_id', $pid)->delete();
            DB::table('permissions')->where('id', $pid)->delete();
        }
    }
};
