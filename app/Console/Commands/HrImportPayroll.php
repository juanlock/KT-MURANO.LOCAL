<?php

namespace App\Console\Commands;

use App\Support\HrContracts;
use Illuminate\Console\Command;

/**
 * php artisan hr:import-payroll --company=1025 --file="...PLANILLA NOV 2026.xlsx" [--dry]
 * Mayte's monthly payroll Excel -> employees (DNI, position, sede, pay parts), salary scales of the drivers and the year's
 * contracts (App\Support\HrContracts::importPayroll). Repeatable.
 */
class HrImportPayroll extends Command
{
    protected $signature = 'hr:import-payroll {--company=} {--file=} {--dry}';

    protected $description = 'Import a monthly payroll Excel into employees, salary scales and contracts';

    public function handle(): int
    {
        $cid = (int) $this->option('company');
        $file = (string) $this->option('file');
        if (! $cid || ! is_file($file)) {
            $this->error('Give --company=ID and an existing --file=path.');

            return 1;
        }
        $out = HrContracts::importPayroll($cid, $file, (bool) $this->option('dry'));
        $this->line(json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return 0;
    }
}
