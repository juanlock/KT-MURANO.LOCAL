<?php

namespace App\Console\Commands;

use App\Support\Satellite;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * On a satellite, once after restoring its database (instalar.bat): the change journal (sat_changes + triggers, new ids
 * from Satellite::OFFSET), the login keys (Passport) and a first sync. Safe to run again.
 */
class SatelliteInstall extends Command
{
    protected $signature = 'satellite:install';

    protected $description = 'Local server (satellite): prepare the change journal and login keys, then sync once';

    public function handle(): int
    {
        if (! Satellite::on()) {
            $this->error('SATELLITE_MODE is not on in .env: this is not a local server.');

            return 1;
        }
        foreach (['openssl', 'pdo_mysql', 'mbstring'] as $ext) {
            if (! extension_loaded($ext)) {
                $this->error("Missing PHP extension: $ext");

                return 1;
            }
        }
        DB::connection()->getPdo();
        $done = Satellite::install();
        $this->info('Journal: '.($done ? count($done).' items created' : 'already prepared'));

        if (! is_file(storage_path('oauth-private.key'))) {
            Artisan::call('passport:keys', ['--force' => true]);
            $this->info('Login keys created');
        }
        if (! DB::table('oauth_clients')->where('personal_access_client', 1)->exists()) {
            Artisan::call('passport:client', ['--personal' => true, '--name' => 'Murano Personal Access Client', '--no-interaction' => true]);
            $this->info('Login client created');
        }
        Artisan::call('optimize:clear');
        $this->info('First sync...');

        return $this->call('satellite:sync');
    }
}
