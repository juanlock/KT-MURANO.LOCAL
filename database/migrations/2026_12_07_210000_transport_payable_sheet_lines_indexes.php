<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The weekly sheets' indexes (2026-12-07): in production the table was created but its composite index failed -- Laravel's
 * name for it is 66 characters, MySQL allows 64. Adds the missing ones with short names. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transport_payable_sheet_lines')) {
            return;
        }
        $have = array_column(DB::select('SHOW INDEX FROM transport_payable_sheet_lines'), 'Key_name');
        if (! in_array('transport_payable_sheet_lines_company_id_index', $have, true)) {
            DB::statement('ALTER TABLE transport_payable_sheet_lines ADD INDEX transport_payable_sheet_lines_company_id_index (company_id)');
        }
        if (! in_array('tpsl_company_sheet_cur', $have, true) && ! in_array('transport_payable_sheet_lines_company_id_sheet_date_currency_index', $have, true)) {
            DB::statement('ALTER TABLE transport_payable_sheet_lines ADD INDEX tpsl_company_sheet_cur (company_id, sheet_date, currency)');
        }
    }

    public function down(): void {}
};
