<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use ZipArchive;

/**
 * The satellite's zip (2026-12-04): Murano as it runs, without its source.
 * - Carries: app/, bootstrap/, config/, routes/, database/migrations (PHP without comments or blank lines), the views and
 *   languages, the compiled screens (public/js, css...), vendor/, the company's own files, an .env ready to use,
 *   the signed permit and two .bat files (instalar / sincronizar).
 * - Never: resources/src (the screens' source), docs, database/scripts, seeders, tests, KT-TOOLS, .git, other companies'
 *   files, the website templates, the manual.
 * The common part is built once per code version (storage/app/satellite/base-<version>.zip); each download copies it
 * and adds the company's .env, permit and files.
 */
class SatellitePackage
{
    private const STRIP = ['app', 'config', 'routes', 'database/migrations', 'bootstrap'];

    private const COPY = ['resources/views', 'resources/lang', 'vendor', 'public', 'lang'];

    /** Not in the package: other companies' files, the website templates, the manual; libraries of modules the satellite has
     *  no use for (Google APIs = 113 MB, Arabic text, the code formatter). Faker stays: Laravel loads it when it starts. */
    private const PUBLIC_SKIP = '#^(public/(files|website-templates|manual|hot|storage)|vendor/google/apiclient-services/src|vendor/laravel/pint|vendor/khaled\.alshamaa)(/|$)#';

    public static function version(): string
    {
        $head = @file_get_contents(base_path('.git/HEAD'));
        if ($head && str_starts_with($head, 'ref: ')) {
            $head = @file_get_contents(base_path('.git/'.trim(substr($head, 5))));
        }

        return $head ? substr(trim($head), 0, 9) : date('Ymd');
    }

    public static function base(): string
    {
        $dir = storage_path('app/satellite');
        @mkdir($dir, 0775, true);
        $file = $dir.'/base-'.self::version().'.zip';
        if (is_file($file)) {
            return $file;
        }
        @set_time_limit(0);
        foreach (glob($dir.'/base-*.zip') ?: [] as $old) {
            @unlink($old);
        }
        $tmp = $file.'.part';
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $root = base_path();
        foreach (self::STRIP as $d) {
            self::addDir($zip, $root, $d, true);
        }
        foreach (self::COPY as $d) {
            self::addDir($zip, $root, $d, false);
        }
        foreach (['artisan', 'composer.json'] as $f) {
            $zip->addFile("$root/$f", $f);
        }
        // the "installed" mark (CheckInstalled): the satellite never shows the setup wizard
        $zip->addFromString('storage/app/public/installed', 'satellite');
        foreach (['storage/app/public', 'storage/app/satellite', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $d) {
            $zip->addFromString("$d/.gitignore", "*\n!.gitignore\n");
        }
        $zip->close();
        rename($tmp, $file);

        return $file;
    }

    private static function addDir(ZipArchive $zip, string $root, string $dir, bool $strip): void
    {
        if (! is_dir("$root/$dir")) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir", \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
            if (preg_match(self::PUBLIC_SKIP, $rel) || preg_match('#(^|/)(\.git|node_modules|tests?|docs?)(/|$)#i', $rel)
                || preg_match('#^bootstrap/cache/.+\.php$#', $rel) || str_ends_with($rel, '.md')) {
                continue;
            }
            if ($strip && str_ends_with($rel, '.php') && ! str_ends_with($rel, '.blade.php')) {
                $zip->addFromString($rel, php_strip_whitespace($f->getPathname()));
            } else {
                $zip->addFile($f->getPathname(), $rel);
            }
        }
    }

    /** The company's zip: the base + .env + permit + its files + the two .bat files. */
    public static function build(object $sat, string $file): void
    {
        copy(self::base(), $file);
        $zip = new ZipArchive;
        $zip->open($file);
        $zip->addFromString('.env', self::env($sat));
        $zip->addFromString('storage/app/satellite/permit.txt', Satellite::permitFor($sat));
        $files = public_path('files/company_'.$sat->company_id);
        if (is_dir($files)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($files, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $zip->addFile($f->getPathname(), 'public/files/company_'.$sat->company_id.'/'.str_replace('\\', '/', substr($f->getPathname(), strlen($files) + 1)));
            }
        }
        // PHP from the PATH, else XAMPP's (2026-12-09: HORDEX's PATH was not saved and instalar.bat never ran).
        $php = "set \"PHP=php\"\r\nwhere php >nul 2>&1 || set \"PHP=C:\\xampp\\php\\php.exe\"\r\n";
        $zip->addFromString('instalar.bat', "@echo off\r\ncd /d %~dp0\r\n".$php."\"%PHP%\" artisan satellite:install\r\npause\r\n");
        $zip->addFromString('sincronizar.bat', "@echo off\r\ncd /d %~dp0\r\n".$php."\"%PHP%\" artisan satellite:sync >> storage\\logs\\sync.log 2>&1\r\n");
        $zip->addFromString('LEEME.txt', self::readme($sat));
        $zip->close();
    }

    public static function env(object $sat): string
    {
        $dbPass = $sat->db_pass_enc ? Crypt::decryptString($sat->db_pass_enc) : '';
        $q = fn ($v) => '"'.str_replace('"', '\"', (string) $v).'"';
        $lines = [
            'APP_NAME=Murano',
            'APP_ENV=production',
            'APP_KEY='.Crypt::decryptString($sat->app_key_enc),
            'APP_DEBUG=false',
            'APP_URL='.($sat->local_url ?: 'http://localhost'),
            'APP_TIMEZONE=America/New_York',
            '',
            'DB_CONNECTION=mysql',
            'DB_HOST='.$sat->db_host,
            'DB_PORT='.$sat->db_port,
            'DB_DATABASE='.$sat->db_name,
            'DB_USERNAME='.$sat->db_user,
            'DB_PASSWORD='.$q($dbPass),
            '',
            'CACHE_DRIVER=file',
            'CACHE_STORE=file',
            'SESSION_DRIVER=file',
            'QUEUE_CONNECTION=sync',
            'LOG_CHANNEL=daily',
            '',
            'SATELLITE_MODE=true',
            'SATELLITE_ID='.$sat->id,
            'SATELLITE_COMPANY='.$sat->company_id,
            'SATELLITE_KEY='.Crypt::decryptString($sat->key_enc),
            // always https: an http address is redirected and the sync POST turns into a GET (405), 2026-12-09
            'SATELLITE_CENTRAL='.preg_replace('#^http://#i', 'https://', rtrim(config('app.url'), '/')),
            'SATELLITE_PUBLIC_KEY='.Satellite::keyPair()['public'],
            'SATELLITE_VERSION='.self::version(),
        ];

        return implode("\n", $lines)."\n";
    }

    private static function readme(object $sat): string
    {
        return "Murano - servidor local de {$sat->name}\r\n\r\n"
            ."1. Restaurar la base de datos (archivo .sql.gz que se descarga aparte) en la base '{$sat->db_name}'\r\n"
            ."   (creada con utf8mb4 / utf8mb4_unicode_ci; nunca utf8 ni latin1).\r\n"
            ."   Servidor: XAMPP 8.4 en C:\\xampp, con C:\\xampp\\php en el PATH. Instaladores: https://murano.kcoltech.com/descargas/satelite/index.html\r\n"
            ."2. El sitio web apunta a la carpeta public\\ de este paquete (vhost de Apache; extensiones openssl, pdo_mysql, mbstring, gd, zip).\r\n"
            ."3. Ejecutar instalar.bat una vez (prepara el registro de cambios y las llaves de acceso).\r\n"
            ."4. Programar sincronizar.bat cada hora en el Programador de tareas de Windows.\r\n"
            ."   Envia los cambios a la central y renueva la licencia. Sin sincronizar mas de "
            .(config('satellite.permit_days') + config('satellite.grace_days'))." dias, el sistema se detiene.\r\n"
            ."5. Cuando el sitio ya abra: xampp-arranque-automatico.bat (misma pagina de descargas), como administrador, una vez.\r\n"
            ."   Apache y MySQL quedan como servicios y arrancan al prender la PC.\r\n";
    }
}
