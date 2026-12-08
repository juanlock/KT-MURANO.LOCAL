<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mayte's weekly payment sheets as they are (user, 2026-12-07: "que este modal de programación de pagos muestre el total y
 * los rows que muestran cada hoja, una en soles y otra en dólares ... como el Excel"): each "dd-mmSOL" / "dd-mmDOL" sheet
 * was the payments planned for that week -- what was paid stays recorded, what was not goes on to the next sheet. One row
 * per line of a sheet, rewritten whenever the file is imported. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('transport_payable_sheet_lines')) {
            return;
        }
        Schema::create('transport_payable_sheet_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('company_id')->index();
            $t->date('sheet_date');
            $t->string('currency', 3);
            $t->string('sheet_name', 20);
            $t->unsignedSmallInteger('line');
            $t->string('item', 20)->nullable();
            $t->string('bank_type', 60)->nullable();
            $t->string('account', 120)->nullable();
            $t->string('provider', 190)->nullable();
            $t->string('concept', 500)->nullable();
            $t->decimal('to_pay', 14, 2)->nullable();
            $t->decimal('paid', 14, 2)->nullable();
            $t->string('paid_text', 40)->nullable();
            $t->decimal('owed', 14, 2)->nullable();
            $t->date('due_date')->nullable();
            $t->string('origin', 60)->nullable();
            $t->string('bank', 60)->nullable();
            $t->unsignedBigInteger('purchase_id')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'sheet_date', 'currency'], 'tpsl_company_sheet_cur');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_payable_sheet_lines');
    }
};
