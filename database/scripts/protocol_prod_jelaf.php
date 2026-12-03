<?php

/*
 * Wake-up (murano:from-prod), AuraSoft / Jelaf files (user's rule, 2026-12-02): the 22:00 sync on the server keeps the
 * reports it downloads in storage/app/jelaf/archive/<sub>/ (JelafSync::archiveDir). This brings the ones this PC lacks
 * into KT-TOOLS/files/turismo/JELAF_INTEGRACION/<sub>/, and from there the KT-TOOLS sync (Drive / OneDrive) carries them
 * to every PC. Production is only READ; nothing is deleted on either side; a local file with the same name and size is
 * left alone.
 *
 *   php artisan tinker --execute="require '<repo>/database/scripts/protocol_prod_jelaf.php';"
 */

use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SFTP;

$envFile = base_path('.env.production-ssh');
if (! is_file($envFile)) {
    echo "Jelaf files: no .env.production-ssh on this PC -- skipped.\n";
    return;
}
$ssh = Dotenv\Dotenv::parse(file_get_contents($envFile));
$root = rtrim($ssh['PROD_PATH'] ?? '', '/');
$jx = new SFTP($ssh['PROD_SSH_HOST'], (int) ($ssh['PROD_SSH_PORT'] ?? 22), 60);
$ok = false;
$keyFile = str_replace('~', getenv('USERPROFILE') ?: getenv('HOME'), (string) ($ssh['PROD_SSH_KEY'] ?? ''));
if ($keyFile && is_file($keyFile)) {
    try { $ok = $jx->login($ssh['PROD_SSH_USER'], PublicKeyLoader::load(file_get_contents($keyFile))); } catch (\Throwable $e) { $ok = false; }
}
if (! $ok && ! empty($ssh['PROD_SSH_PASSWORD'])) {
    $jx = new SFTP($ssh['PROD_SSH_HOST'], (int) ($ssh['PROD_SSH_PORT'] ?? 22), 60);
    $ok = $jx->login($ssh['PROD_SSH_USER'], $ssh['PROD_SSH_PASSWORD']);
}
if (! $ok) {
    echo "Jelaf files: could not sign in to the production server -- skipped.\n";
    return;
}

$src = $root.'/storage/app/jelaf/archive';
$list = (string) $jx->exec('[ -d '.escapeshellarg($src).' ] && cd '.escapeshellarg($src).' && find . -type f -printf "%P\t%s\n"');
$dest = base_path('KT-TOOLS/files/turismo/JELAF_INTEGRACION');
$new = 0; $same = 0; $failed = [];
foreach (preg_split('/\r?\n/', trim($list)) as $line) {
    if (! str_contains($line, "\t")) {
        continue;
    }
    [$p, $s] = explode("\t", $line, 2);
    $local = $dest.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $p);
    if (is_file($local) && filesize($local) === (int) $s) {
        $same++;
        continue;
    }
    @mkdir(dirname($local), 0775, true);
    $tmp = $local.'.part';
    if ($jx->get($src.'/'.$p, $tmp) !== false && filesize($tmp) === (int) $s) {
        @unlink($local);
        rename($tmp, $local);
        $new++;
    } else {
        @unlink($tmp);
        $failed[] = $p;
    }
}
echo "Jelaf files (server -> KT-TOOLS/files/turismo/JELAF_INTEGRACION): $new downloaded, $same already here",
    ($failed ? ', FAILED '.count($failed).': '.implode(', ', array_slice($failed, 0, 10)) : ''), PHP_EOL;
