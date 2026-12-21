<?php

use App\Services\DemoData\DemoModules;
use App\Services\DemoData\DemoRunner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * IT Admin demo company (2026-12-20): the fictitious "Altamira Logistics (IT demo)" gets the fuller demo data (18 providers in
 * every area with "Also provides" / MultiBranch, 18 services with the unified Service types, 12 applications, devices linked
 * to their provider). Runs on the server so the encrypted demo secrets use production's key. Only that company, only when it
 * is not live; it is regenerated (wipe + generate of the itadmin module) only while it still has the old, smaller set, so a
 * second run changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cid = (int) DB::table('companies')->where('name', 'Altamira Logistics (IT demo)')->where('is_live', 0)->whereNull('deleted_at')->value('id');
        if (! $cid || DB::table('it_providers')->where('company_id', $cid)->count() >= 18) {
            return;
        }
        $mod = collect(DemoModules::all())->first(fn ($m) => $m->key() === 'itadmin');
        if (! $mod) {
            return;
        }
        DemoRunner::wipe($cid, $mod);
        $uid = (int) (DB::table('users')->where('email', 'itdemo-admin@demo.test')->value('id') ?: DB::table('users')->min('id'));
        DemoRunner::run($cid, $uid, ['itadmin']);
    }

    public function down(): void
    {
    }
};
