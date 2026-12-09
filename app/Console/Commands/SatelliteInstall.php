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
        $this->desktopIcon();
        $this->info('First sync...');

        return $this->call('satellite:sync');
    }

    /**
     * The icon on every user's desktop (C:\Users\Public\Desktop) with Murano's icon (user's rule, 2026-12-09: the
     * installer must leave the desktop icon). It opens Murano AS AN APPLICATION: Edge in app mode (--app), its own window
     * with no tabs / address bar (user, 2026-12-09). An installed PWA is not possible on http://<name>.local (it needs
     * https or localhost); --app has no such limit. No Edge: a plain .url to the browser. Windows only; a failure warns.
     * public/images/favicon.ico, not public/favicon.ico: that one is an empty file (0 bytes), so the icon showed blank.
     */
    private function desktopIcon(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return;
        }
        $url = (rtrim((string) config('app.url'), '/') ?: 'http://localhost').'/';
        $name = trim(preg_replace('/[\\\\\/:*?"<>|]+/', ' ', 'Murano '.(DB::table('companies')->where('id', (int) config('satellite.company_id'))->value('name') ?: '')));
        $dir = (getenv('PUBLIC') ?: 'C:\\Users\\Public').'\\Desktop';
        if (! is_dir($dir) || ! is_writable($dir)) {
            $this->warn("Desktop icon not created (no access to $dir): run instalar.bat as administrator.");

            return;
        }
        $icon = public_path('images/favicon.ico');
        // The earlier browser shortcut, also one made by hand on a user's own desktop (HORDEX, 2026-12-09: two icons).
        $users = dirname($dir, 2);
        foreach (array_merge(glob($users.'\\*\\Desktop\\Murano*.url') ?: [], glob($users.'\\*\\OneDrive*\\Desktop\\Murano*.url') ?: []) as $old) {
            @unlink($old);   // the earlier browser shortcut
        }
        $edge = null;
        foreach ([getenv('ProgramFiles(x86)'), getenv('ProgramFiles'), getenv('LOCALAPPDATA')] as $root) {
            if ($root && is_file($f = $root.'\\Microsoft\\Edge\\Application\\msedge.exe')) {
                $edge = $f;
                break;
            }
        }
        if ($edge) {
            $lnk = $dir.'\\'.$name.'.lnk';
            $ps = fn ($v) => "'".str_replace("'", "''", $v)."'";
            $script = '$s = (New-Object -ComObject WScript.Shell).CreateShortcut('.$ps($lnk).'); '
                .'$s.TargetPath = '.$ps($edge).'; $s.Arguments = '.$ps('--app='.$url).'; '
                .'$s.IconLocation = '.$ps($icon.',0').'; $s.WorkingDirectory = '.$ps(dirname($edge)).'; '
                .'$s.Description = '.$ps($name).'; $s.Save()';
            @exec('powershell -NoProfile -ExecutionPolicy Bypass -Command "'.str_replace('"', '\\"', $script).'"', $o, $rc);
            if (is_file($lnk)) {
                $this->info("Desktop icon (application window): $lnk");

                return;
            }
        }
        $file = $dir.'\\'.$name.'.url';
        @file_put_contents($file, "[InternetShortcut]\r\nURL=$url\r\nIconFile=$icon\r\nIconIndex=0\r\n");
        $this->info("Desktop icon (browser, Edge not found): $file");
    }
}
