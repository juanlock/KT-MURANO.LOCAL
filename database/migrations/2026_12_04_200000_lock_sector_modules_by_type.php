<?php

use App\Support\BusinessTypes;
use App\Support\ModuleFlags;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sector-locked modules (2026-12-04): a module built for one business type
 * (transport -> tourism, b2b -> factory) may only be ON for companies of that
 * type. Turn it OFF in settings.module_flags for every company of another type.
 * Idempotent: it only clears flags that shouldn't be on; running twice is a no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('settings', 'module_flags')) {
            return;
        }

        foreach (DB::table('settings')->whereNull('deleted_at')->whereNotNull('company_id')
            ->get(['id', 'company_id', 'module_flags']) as $row) {
            $flags = json_decode((string) $row->module_flags, true);
            if (! is_array($flags)) {
                continue;
            }
            $type = BusinessTypes::of((int) $row->company_id);
            $changed = false;
            foreach (ModuleFlags::RUBRO_LOCKED as $key => $types) {
                if (($flags[$key] ?? false) === true && ! in_array($type, $types, true)) {
                    $flags[$key] = false;
                    $changed = true;
                }
            }
            if ($changed) {
                DB::table('settings')->where('id', $row->id)
                    ->update(['module_flags' => json_encode($flags), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo: this only clears flags that were never valid for the company's type.
    }
};
