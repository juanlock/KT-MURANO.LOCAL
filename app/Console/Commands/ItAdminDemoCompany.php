<?php

namespace App\Console\Commands;

use App\Services\CompanyProvisioner;
use App\Services\DemoData\DemoRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * IT Admin's test company (2026-12-12, docs/itadmin-htd-migration.md section 6): a FICTITIOUS company
 * of business type it_admin with the itadmin module on, its employees (HRM demo) and the IT Admin demo
 * (8 locations, networks, devices, ISP lines, VPNs, providers, services, licenses, vault, KB, a scan).
 * Dev only; safe to run twice (an existing company is reused, a module with data is skipped).
 */
class ItAdminDemoCompany extends Command
{
    protected $signature = 'itadmin:demo-company {--name=Altamira Logistics (IT demo)}';

    protected $description = 'Create the fictitious IT Admin test company with demo data (dev only)';

    public const ADMIN_EMAIL = 'itdemo-admin@demo.test';

    public function handle(): int
    {
        // Dev PCs run APP_ENV=production too: the URL tells them apart.
        if (! str_contains((string) config('app.url'), '.local')) {
            $this->error('Dev only.');

            return 1;
        }
        $name = (string) $this->option('name');
        $cid = (int) DB::table('companies')->where('name', $name)->whereNull('deleted_at')->value('id');
        if (! $cid) {
            $r = CompanyProvisioner::create(
                ['name' => $name, 'email' => 'it@altamira.demo.test', 'phone' => '+1 555 0100', 'country' => 'United States', 'default_language' => 'English'],
                ['firstname' => 'Altamira', 'lastname' => 'Admin', 'email' => self::ADMIN_EMAIL,
                    'password' => \App\Support\CompanyLogins::ACCESS_PASSWORD, 'role' => \App\Support\CompanyRoles::ADMIN],
            );
            $cid = (int) $r['company']->id;
            $this->info("Company created: #$cid");
        } else {
            $this->line("Company exists: #$cid");
        }
        DB::table('companies')->where('id', $cid)->update(['business_type' => 'it_admin', 'is_live' => 0]);
        $raw = DB::table('settings')->where('company_id', $cid)->whereNull('deleted_at')->value('module_flags');
        $flags = (is_string($raw) ? json_decode($raw, true) : null) ?: [];
        $flags['itadmin'] = true;
        $flags['hrm'] = true;
        DB::table('settings')->where('company_id', $cid)->whereNull('deleted_at')->update(['module_flags' => json_encode($flags), 'updated_at' => now()]);
        \App\Support\BusinessTypes::promoteMenu($cid);
        \App\Support\SettingsAccess::trimRoles($cid);

        $userId = (int) (DB::table('users')->where('email', self::ADMIN_EMAIL)->value('id') ?: DB::table('users')->min('id'));
        foreach (DemoRunner::run($cid, $userId, ['hrm', 'itadmin']) as $key => $res) {
            $this->line(str_pad($key, 10) . ' ' . $res['status'] . ' ' . json_encode($res['created'] ?? $res['reason'] ?? '', JSON_UNESCAPED_UNICODE));
        }

        return 0;
    }
}
