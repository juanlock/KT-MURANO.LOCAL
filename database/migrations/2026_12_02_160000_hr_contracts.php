<?php

use App\Support\TranslationKeys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * RRHH: contracts, salary scales and the "Personal" board (user, 2026-12-02, Mayte's PLANILLA NOV 2026):
 *  - employees: dni, sede, position_title (the payroll's CARGO), the salary's parts (contract salary, mobility, work
 *    condition, internal bonus; basic_salary = their total = the real salary) and salary_scale_id;
 *  - salary_scales: "Conductor tipo A" = 2,200 + 400 + 320 + 280 ... (each company its own);
 *  - employee_contracts: every contract of a person (start, end -- null = indefinite --, modality, the payroll's
 *    contract type kept for the 2027 accounting module, salary, signed file); the year is rebuilt from the payroll;
 *  - hr_contract_templates: the contract models to print (company_id null = every company);
 *  - permissions: hr_board (dashboard board "Personal"), hr_contracts (create / print / upload contracts) and the
 *    employee tabs "general" and "contracts" (view / edit), for Turismo's Director, Manager and IT Admin.
 * By names, safe twice.
 */
return new class extends Migration
{
    private const PERMS = ['hr_board', 'hr_contracts', 'employee_tab_general_view', 'employee_tab_general_edit', 'employee_tab_contracts_view', 'employee_tab_contracts_edit'];

    private const ROLES = ['Director', 'Manager', 'IT Admin'];

    private const TEXTS = [
        'Perm_Hr_Board' => ['Dashboard: Personal (contracts, alerts, payroll)', 'Tablero: Personal (contratos, alertas, planilla)'],
        'Perm_Hr_Contracts' => ['Employee contracts: create, print and upload the signed one', 'Contratos de empleados: crear, imprimir y subir el firmado'],
        'Employee_Tab_General_View' => ['Tab General information: see', 'Pestaña Información general: ver'],
        'Employee_Tab_General_Edit' => ['Tab General information: edit', 'Pestaña Información general: editar'],
        'Employee_Tab_Contracts_View' => ['Tab Contracts: see', 'Pestaña Contratos: ver'],
        'Employee_Tab_Contracts_Edit' => ['Tab Contracts: edit', 'Pestaña Contratos: editar'],
    ];

    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            foreach ([['dni', 'string', 20], ['sede', 'string', 80], ['position_title', 'string', 120]] as [$c, $type, $len]) {
                if (! Schema::hasColumn('employees', $c)) {
                    $t->string($c, $len)->nullable();
                }
            }
            foreach (['salary_contract', 'salary_mobility', 'salary_condition', 'salary_bonus', 'family_allowance'] as $c) {
                if (! Schema::hasColumn('employees', $c)) {
                    $t->decimal($c, 10, 2)->nullable();
                }
            }
            if (! Schema::hasColumn('employees', 'salary_scale_id')) {
                $t->integer('salary_scale_id')->nullable();
            }
            if (! Schema::hasColumn('employees', 'cts_bank')) {
                $t->string('cts_bank', 40)->nullable();
            }
        });

        if (! Schema::hasTable('salary_scales')) {
            Schema::create('salary_scales', function (Blueprint $t) {
                $t->id();
                $t->integer('company_id')->index();
                $t->string('name', 80);
                $t->string('applies_to', 120)->nullable();   // the CARGO it is for ("CONDUCTOR")
                $t->decimal('salary_contract', 10, 2)->default(0);
                $t->decimal('mobility', 10, 2)->default(0);
                $t->decimal('work_condition', 10, 2)->default(0);
                $t->decimal('internal_bonus', 10, 2)->default(0);
                $t->string('notes', 255)->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }

        if (! Schema::hasTable('employee_contracts')) {
            Schema::create('employee_contracts', function (Blueprint $t) {
                $t->id();
                $t->integer('company_id')->index();
                $t->integer('employee_id')->index();
                $t->string('modality', 20)->default('fixed');      // fixed | indefinite | services | internship
                $t->string('accounting_type', 80)->nullable();     // the payroll's "TIPO DE CONTRATO" (Necesidades de mercado), for the 2027 accounting
                $t->date('start_date');
                $t->date('end_date')->nullable();                   // null = indefinite
                $t->string('period_label', 30)->nullable();         // "3 MESES"
                $t->string('position_title', 120)->nullable();
                $t->string('sede', 80)->nullable();
                $t->decimal('salary_contract', 10, 2)->default(0);
                $t->decimal('mobility', 10, 2)->default(0);
                $t->decimal('work_condition', 10, 2)->default(0);
                $t->decimal('internal_bonus', 10, 2)->default(0);
                $t->decimal('real_salary', 10, 2)->default(0);
                $t->string('template_key', 40)->nullable();
                $t->string('signed_file', 500)->nullable();
                $t->string('signed_name', 255)->nullable();
                $t->string('source', 30)->default('manual');        // planilla | rebuilt | manual
                $t->string('notes', 500)->nullable();
                $t->integer('created_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }

        if (! Schema::hasTable('hr_contract_templates')) {
            Schema::create('hr_contract_templates', function (Blueprint $t) {
                $t->id();
                $t->integer('company_id')->nullable()->index();
                $t->string('key', 40);
                $t->string('name', 120);
                $t->string('modality', 20)->default('fixed');
                $t->longText('body');
                $t->timestamps();
                $t->softDeletes();
            });
        }
        foreach (\App\Support\HrContracts::defaultTemplates() as $key => [$name, $modality, $body]) {
            if (! DB::table('hr_contract_templates')->whereNull('company_id')->where('key', $key)->exists()) {
                DB::table('hr_contract_templates')->insert(['company_id' => null, 'key' => $key, 'name' => $name, 'modality' => $modality, 'body' => $body, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $cid = DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        foreach (self::PERMS as $perm) {
            if (! DB::table('permissions')->where('name', $perm)->exists()) {
                DB::table('permissions')->insert(['name' => $perm, 'label' => $perm, 'created_at' => now(), 'updated_at' => now()]);
            }
            if (! $cid) {
                continue;
            }
            $pid = DB::table('permissions')->where('name', $perm)->value('id');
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
        foreach (self::PERMS as $perm) {
            $pid = DB::table('permissions')->where('name', $perm)->value('id');
            if ($pid) {
                DB::table('permission_role')->where('permission_id', $pid)->delete();
                DB::table('permissions')->where('id', $pid)->delete();
            }
        }
    }
};
