<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IT Admin Licenses as HTD-IT: the License ID (LIC-####, per company), the Source column, and HTD's statuses
 * (Active / Available / Inactive: "Expired" is a date, not a status). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_licenses')) {
            return;
        }
        Schema::table('it_licenses', function (Blueprint $t) {
            if (! Schema::hasColumn('it_licenses', 'license_code')) {
                $t->string('license_code', 20)->nullable()->after('company_id');
            }
            if (! Schema::hasColumn('it_licenses', 'source_note')) {
                $t->text('source_note')->nullable()->after('notes');
            }
        });
        foreach (DB::table('it_licenses')->whereNull('license_code')->orderBy('company_id')->orderBy('id')->get(['id', 'company_id']) as $l) {
            $max = DB::table('it_licenses')->where('company_id', $l->company_id)->where('license_code', 'like', 'LIC-%')->pluck('license_code')
                ->map(fn ($c) => (int) substr($c, 4))->max() ?? 0;
            DB::table('it_licenses')->where('id', $l->id)->update(['license_code' => sprintf('LIC-%04d', $max + 1)]);
        }
        DB::table('it_licenses')->where('status', 'Expired')->update(['status' => 'Inactive']);
    }

    public function down(): void
    {
        foreach (['license_code', 'source_note'] as $c) {
            if (Schema::hasColumn('it_licenses', $c)) {
                Schema::table('it_licenses', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
