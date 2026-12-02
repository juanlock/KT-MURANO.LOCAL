<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Supplier invoices: attachments (user, 2026-12-02: "la edición o anexo permita adjuntar un archivo") -- the invoice's PDF /
 * XML / photo, a voucher of the payment... Private files in files/company_{id}/payables/ (CompanyFiles), served only
 * through TransportPayablesController. Also the "Facturación" board's permission (transport_payables_board: Director,
 * Manager, IT Admin of Turismo). Safe twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payable_files')) {
            Schema::create('payable_files', function (Blueprint $t) {
                $t->id();
                $t->integer('company_id')->index();
                $t->integer('purchase_id')->index();
                $t->string('name', 255);
                $t->string('path', 500);
                $t->string('mime', 120)->nullable();
                $t->unsignedBigInteger('size')->default(0);
                $t->string('note', 255)->nullable();
                $t->integer('uploaded_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }
        if (! DB::table('permissions')->where('name', 'transport_payables_board')->exists()) {
            DB::table('permissions')->insert(['name' => 'transport_payables_board', 'label' => 'transport_payables_board', 'created_at' => now(), 'updated_at' => now()]);
        }
        $pid = DB::table('permissions')->where('name', 'transport_payables_board')->value('id');
        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if ($cid) {
            foreach (DB::table('roles')->where('company_id', $cid)->whereIn('name', ['Director', 'Manager', 'IT Admin'])->whereNull('deleted_at')->pluck('id') as $rid) {
                if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $pid)->exists()) {
                    DB::table('permission_role')->insert(['permission_id' => $pid, 'role_id' => $rid]);
                }
            }
        }
        \App\Support\TranslationKeys::ensure('Perm_Transport_Payables_Board', ['es' => 'Tablero: Facturación (facturas de proveedores)']);
        DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', ['Perm_Transport_Payables_Board'])
            ->update(['en' => 'Dashboard: Billing (supplier invoices)', 'es' => 'Tablero: Facturación (facturas de proveedores)', 'updated_at' => now()]);
        if (function_exists('forget_db_translations')) {
            forget_db_translations();
        }
    }

    public function down(): void
    {
        $pid = DB::table('permissions')->where('name', 'transport_payables_board')->value('id');
        if ($pid) {
            DB::table('permission_role')->where('permission_id', $pid)->delete();
            DB::table('permissions')->where('id', $pid)->delete();
        }
    }
};
