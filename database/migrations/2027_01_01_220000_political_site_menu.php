<?php

use App\Models\StoreSetting;
use App\Services\FrontPageMenu;
use App\Support\WebsiteContent;
use Illuminate\Database\Migrations\Migration;

/** The copies of "Partido político" get a menu the Menu editor can read (WebsiteContent::upgradeMenu). Safe to run twice. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (glob(public_path('files/company_*/website/sites/partido-politico*'), GLOB_ONLYDIR) ?: [] as $dir) {
            preg_match('~company_(\d+)~', $dir, $m);
            WebsiteContent::upgradeMenu($dir);
            $s = StoreSetting::forCompany((int) $m[1]);
            if (! $s->imported_menu && str_contains((string) $s->front_page_path, '/'.basename($dir).'/')) {
                FrontPageMenu::detect((int) $m[1]);
            }
        }
    }

    public function down(): void
    {
        // The list markup also works with the previous code.
    }
};
