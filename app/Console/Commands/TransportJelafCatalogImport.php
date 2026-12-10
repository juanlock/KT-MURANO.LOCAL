<?php

namespace App\Console\Commands;

use App\Services\JelafCatalog;
use App\Services\JelafSync;
use App\Support\JelafCatalogImport;
use Illuminate\Console\Command;

/**
 * Loads the JelafCatalog files already downloaded ("<code> yyyy-mm-dd.xlsx" in each report's folder) into
 * transport_jelaf_items (2026-12-10). Never asks Jelaf for anything. Re-running replaces the same days.
 */
class TransportJelafCatalogImport extends Command
{
    protected $signature = 'transport:jelaf-catalog-import {--code= : only this report} {--company=}';

    protected $description = 'Load the downloaded Jelaf catalog reports into the boards Canales / Devoluciones';

    public function handle(): int
    {
        $cid = (int) ($this->option('company') ?: JelafSync::companyId());
        $total = 0;
        foreach (array_keys(JelafCatalogImport::MAP) as $code) {
            if ($this->option('code') && $this->option('code') !== $code) {
                continue;
            }
            $dir = JelafSync::archiveDir(JelafCatalog::folder($code).'/'.JelafSync::SUB);
            $n = $f = 0;
            foreach (glob("$dir/$code *.xlsx") ?: [] as $file) {
                if (preg_match('/ (\d{4}-\d{2}-\d{2})\.xlsx$/', $file, $x)) {
                    $n += JelafCatalogImport::importFile($cid, $code, $x[1], $file);
                    $f++;
                }
            }
            $this->line("$code: $f file(s), $n line(s)");
            $total += $n;
        }
        $this->info("done: $total line(s)");

        return 0;
    }
}
