<?php

use App\Support\TranslationKeys;
use App\Support\WebsiteContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Admin Website (2027-01-01): permission website_content for every role that manages the website, its menu
 * text, and the lists' marks in the copies of "Partido político" made before. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('permissions')->where('name', 'website_content')->exists()) {
            DB::table('permissions')->insert(['name' => 'website_content', 'label' => 'Admin Website: content, texts, menu, structure and contact form',
                'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('permissions')->where('name', 'website_content')->update(['label' => 'Admin Website: content, texts, menu, structure and contact form']);
        $new = DB::table('permissions')->where('name', 'website_content')->value('id');
        $from = DB::table('permissions')->where('name', 'Store_settings_view')->value('id');
        if ($new && $from) {
            foreach (DB::table('permission_role')->where('permission_id', $from)->distinct()->pluck('role_id') as $rid) {
                if (! DB::table('permission_role')->where('role_id', $rid)->where('permission_id', $new)->exists()) {
                    DB::table('permission_role')->insert(['role_id' => $rid, 'permission_id' => $new]);
                }
            }
        }
        TranslationKeys::ensure('Admin_Website', ['en' => 'Admin Website', 'es' => 'Admin Website']);
        TranslationKeys::ensure('website_content', ['en' => 'Admin Website', 'es' => 'Admin Website']);
        // Website Management is the SuperAdmin's only: the roles that opened it on login open Admin Website.
        DB::table('roles')->whereIn('home_path', ['/website/settings', '/website/front-page', '/website/content'])->update(['home_path' => '/website/admin']);

        foreach (glob(public_path('files/company_*/website/sites/partido-politico*'), GLOB_ONLYDIR) ?: [] as $dir) {
            preg_match('~company_(\d+)~', $dir, $m);
            WebsiteContent::upgradePolitical($dir, (int) $m[1]);
        }
    }

    public function down(): void
    {
        // Kept: roles may already use the permission.
    }
};
