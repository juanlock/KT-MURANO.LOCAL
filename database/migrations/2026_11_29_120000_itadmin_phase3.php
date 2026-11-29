<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * IT Admin, phase 3 (2026-11-29, from HTD-IT): providers complete (contract, account rep, SLA, branches per location, contacts),
 * licenses (product, key, seats / people, renewal), the passwords vault (encrypted, never in a list, every reveal / change logged,
 * history of old passwords, attached files) and purchases (order lines reviewed into devices: + device, link, non-inventory).
 * The vault has its own permission itadmin_passwords: in HTD-IT only the Super Admin opened it; here the company's IT Admin.
 * Safe to run twice.
 */
return new class extends Migration
{
    private const TEXTS = [
        'Perm_ITAdmin_Passwords' => ['Passwords vault: see, reveal and edit credentials', 'Bóveda de contraseñas: ver, revelar y editar credenciales'],
    ];

    public function up(): void
    {
        Schema::table('it_providers', function (Blueprint $t) {
            foreach ([['all_locations', 'boolean'], ['service_description', 'text'], ['account_rep', 'string'], ['rep_phone', 'string'], ['sla', 'string'],
                ['portal_url', 'string'], ['monthly_cost', 'decimal'], ['contract_start', 'date'], ['contract_end', 'date'], ['auto_renew', 'boolean']] as [$c, $type]) {
                if (Schema::hasColumn('it_providers', $c)) {
                    continue;
                }
                match ($type) {
                    'boolean' => $t->boolean($c)->default(false),
                    'text' => $t->text($c)->nullable(),
                    'decimal' => $t->decimal($c, 10, 2)->nullable(),
                    'date' => $t->date($c)->nullable(),
                    default => $t->string($c, 191)->nullable(),
                };
            }
        });
        if (! Schema::hasTable('it_provider_branches')) {
            Schema::create('it_provider_branches', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('provider_id')->index();
                $t->unsignedBigInteger('location_id')->nullable();
                $t->string('account_number', 191)->nullable();
                $t->string('circuit_id', 191)->nullable();
                $t->string('bandwidth', 100)->nullable();
                $t->decimal('monthly_cost', 10, 2)->nullable();
                $t->date('contract_end')->nullable();
                $t->string('support_phone', 100)->nullable();
                $t->string('notes', 255)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_provider_contacts')) {
            Schema::create('it_provider_contacts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('provider_id')->index();
                $t->unsignedBigInteger('location_id')->nullable();
                $t->string('name', 191)->nullable();
                $t->string('role', 191)->nullable();
                $t->string('phone', 100)->nullable();
                $t->string('ext', 30)->nullable();
                $t->string('mobile', 100)->nullable();
                $t->string('email', 191)->nullable();
                $t->string('notes', 255)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_licenses')) {
            Schema::create('it_licenses', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('location_id')->nullable();
                $t->unsignedBigInteger('provider_id')->nullable();
                $t->string('type', 100)->nullable();
                $t->string('product', 191);
                $t->string('account', 191)->nullable();
                $t->text('serial_number')->nullable();                      // the key: encrypted (model-less: Crypt)
                $t->unsignedInteger('seats')->nullable();
                $t->date('date_added')->nullable();
                $t->date('expiration_date')->nullable();
                $t->date('cancel_by')->nullable();
                $t->decimal('monthly_cost', 10, 2)->nullable();
                $t->boolean('auto_renew')->default(false);
                $t->string('status', 20)->default('Active');
                $t->text('notes')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_license_people')) {
            Schema::create('it_license_people', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('license_id')->index();
                $t->unsignedInteger('employee_id')->nullable();
                $t->unsignedBigInteger('asset_id')->nullable();             // a device license (antivirus, OS...)
                $t->date('assigned_on')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_credentials')) {
            Schema::create('it_credentials', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->string('name', 191);
                $t->string('category', 50)->nullable();
                $t->string('url', 255)->nullable();
                $t->string('username', 191)->nullable();
                $t->text('password')->nullable();                          // encrypted
                $t->text('extra_passwords')->nullable();                   // encrypted JSON [{label, value}]
                $t->text('secret')->nullable();                            // encrypted (2FA seed, recovery codes, PIN...)
                $t->text('notes')->nullable();
                foreach (['location_id', 'provider_id', 'asset_id', 'isp_id', 'vpn_id', 'service_id'] as $c) {
                    $t->unsignedBigInteger($c)->nullable();
                }
                $t->unsignedInteger('employee_id')->nullable();
                $t->string('status', 20)->default('Active');
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_credential_history')) {
            Schema::create('it_credential_history', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('credential_id')->index();
                $t->string('field', 20)->default('password');
                $t->text('value');                                         // the OLD value, encrypted
                $t->unsignedInteger('changed_by')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
        if (! Schema::hasTable('it_credential_logs')) {
            Schema::create('it_credential_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('credential_id')->nullable()->index();
                $t->string('credential_name', 191)->nullable();
                $t->unsignedInteger('user_id')->nullable();
                $t->string('action', 255);
                $t->string('ip', 45)->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
        if (! Schema::hasTable('it_credential_files')) {
            Schema::create('it_credential_files', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('credential_id')->index();
                $t->string('name', 255);
                $t->string('path', 255);                                    // files/company_{id}/itadmin/vault/... (private)
                $t->string('mime', 120)->nullable();
                $t->unsignedBigInteger('size')->default(0);
                $t->unsignedInteger('uploaded_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_purchases')) {
            Schema::create('it_purchases', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id')->index();
                $t->unsignedBigInteger('provider_id')->nullable();
                $t->date('order_date')->nullable();
                $t->string('order_id', 60)->nullable();
                $t->text('title');
                $t->string('brand', 120)->nullable();
                $t->string('model', 120)->nullable();
                $t->string('part_number', 120)->nullable();
                $t->string('category', 120)->nullable();
                $t->boolean('is_device')->default(true);
                $t->unsignedInteger('quantity')->default(1);
                $t->decimal('unit_price', 10, 2)->nullable();
                $t->decimal('total', 10, 2)->nullable();
                $t->string('buyer', 120)->nullable();
                $t->date('received_date')->nullable();
                $t->string('state', 20)->default('pending');               // pending | assets | non_inventory
                $t->text('notes')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('it_purchase_assets')) {
            Schema::create('it_purchase_assets', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('purchase_id')->index();
                $t->unsignedBigInteger('asset_id')->index();
                $t->timestamps();
            });
        }
        if (! Schema::hasColumn('it_assets', 'provider_id')) {
            Schema::table('it_assets', fn (Blueprint $t) => $t->unsignedBigInteger('provider_id')->nullable()->after('warranty_end'));
        }

        if (! DB::table('permissions')->where('name', 'itadmin_passwords')->exists()) {
            DB::table('permissions')->insert(['name' => 'itadmin_passwords', 'label' => 'IT Admin: passwords vault', 'created_at' => now(), 'updated_at' => now()]);
        }
        $pid = DB::table('permissions')->where('name', 'itadmin_passwords')->value('id');
        foreach (DB::table('roles')->where('name', 'IT Admin')->whereNull('deleted_at')->pluck('id') as $rid) {
            if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $pid)->exists()) {
                DB::table('permission_role')->insert(['role_id' => $rid, 'permission_id' => $pid]);
            }
        }
        foreach (self::TEXTS as $key => [$en, $es]) {
            TranslationKeys::ensure($key, ['es' => $es]);
            DB::table('translations')->whereRaw('`key` = ? COLLATE utf8mb4_bin', [$key])->update(['en' => $en, 'es' => $es, 'updated_at' => now()]);
        }
        if (function_exists('forget_db_translations')) {
            forget_db_translations();
        }
    }

    public function down(): void
    {
        foreach (['it_purchase_assets', 'it_purchases', 'it_credential_files', 'it_credential_logs', 'it_credential_history', 'it_credentials', 'it_license_people',
            'it_licenses', 'it_provider_contacts', 'it_provider_branches'] as $t) {
            Schema::dropIfExists($t);
        }
        $pid = DB::table('permissions')->where('name', 'itadmin_passwords')->value('id');
        DB::table('permission_role')->where('permission_id', $pid)->delete();
        DB::table('permissions')->where('id', $pid)->delete();
    }
};
