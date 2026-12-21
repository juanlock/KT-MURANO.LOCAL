<?php

use App\Services\DemoData\DemoModules;
use App\Services\DemoData\DemoRunner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * IT Admin demo data on every tab (user 2026-12-20): antivirus / remote access imports, employees' extensions, application
 * contacts, extra IPs, password history, more licenses and purchases, scheduled location scans, monitor settings.
 * - "Altamira Logistics (IT demo)": regenerated (wipe + generate of the itadmin module) while it lacks the new tabs.
 * - KcolTech Net (user's choice): the same IT Admin demo, only while it has no IT Admin data at all.
 * KcolTech Net is live: the user asked for this demo there explicitly (2026-12-20); it is written only while that company has no
 * IT Admin data. The demo company must not be live. Runs on the server (production's key encrypts the demo secrets). Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $mod = collect(DemoModules::all())->first(fn ($m) => $m->key() === 'itadmin');
        if (! $mod) {
            return;
        }
        $live = fn ($cid) => (bool) DB::table('companies')->where('id', $cid)->value('is_live');
        $uid = (int) (DB::table('users')->where('email', 'itdemo-admin@demo.test')->value('id') ?: DB::table('users')->min('id'));

        $demo = (int) DB::table('companies')->where('name', 'Altamira Logistics (IT demo)')->whereNull('deleted_at')->value('id');
        if ($demo && ! $live($demo) && ! DB::table('it_asset_antivirus')->where('company_id', $demo)->exists()) {
            DemoRunner::wipe($demo, $mod);
            DemoRunner::run($demo, $uid, ['itadmin']);
        }
        $net = (int) DB::table('companies')->where('name', 'KcolTech Net')->whereNull('deleted_at')->value('id');
        if ($net && ! DB::table('it_locations')->where('company_id', $net)->exists() && ! DB::table('it_assets')->where('company_id', $net)->exists()) {
            DemoRunner::run($net, $uid, ['itadmin']);
        }
    }

    public function down(): void
    {
    }
};
