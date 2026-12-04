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

// The Jelaf login (user's rule, 2026-12-04: "grábalo para que suba a las demás PCs"): production's
// ~/murano_deploy/.env.jelaf is the only source; every PC takes its copy here (git-ignored, never printed, never in git or
// the clouds). Change the password on the server and each PC has it after its next Wake-up.
$jHome = rtrim(trim((string) $jx->exec('echo $HOME')), '/');
$jProd = $jHome ? $jx->get($jHome.'/murano_deploy/.env.jelaf') : false;
if (is_string($jProd) && str_contains($jProd, 'JELAF_PASSWORD')) {
    $jLocal = base_path('.env.jelaf');
    $jOld = is_file($jLocal) ? file_get_contents($jLocal) : null;
    if ($jOld !== $jProd) {
        file_put_contents($jLocal, $jProd);
    }
    echo 'Jelaf login (.env.jelaf from production): '.($jOld === null ? 'created' : ($jOld === $jProd ? 'already the same' : 'updated')), PHP_EOL;
} else {
    echo "Jelaf login: production has no murano_deploy/.env.jelaf -- skipped.\n";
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
    // The server's old folder of the automatic Pasajeros Frecuentes lands in the renamed one here (2026-12-02).
    $lp = preg_replace('#^05 Pasajeros Frecuentes/Nocturno/#', '05 Pasajeros Frecuentes/Nocturno--AUTOMATICO/', $p);
    $local = $dest.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $lp);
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

// The files people UPLOAD in Murano (user, 2026-12-02: "quiero esos archivos en todas las dev pc, por eso la ruta"): AuraSoft
// (Integración -> Producción AuraSoft) and Repsol (Combustible Repsol) live in public/files/company_{id}/transport/... --
// the app serves them from there, so they stay -- and a COPY goes to JELAF_INTEGRACION/<report>/Subidos/ with its
// original name, so the KT-TOOLS sync carries them to every PC. Runs after the production files reached public/files.
$folders = ['production' => '01 Produccion por Bus', 'liquidation' => '08 Liquidacion por cajero y punto de venta',
    'detail' => '08 Liquidacion por cajero y punto de venta', 'parcels' => '09 Kardex de encomiendas'];
$copies = [];
foreach (\Illuminate\Support\Facades\DB::table('transport_aurasoft_imports')->whereNotNull('file')->get(['id', 'kind', 'file', 'original_name']) as $i) {
    $copies[] = [$i->file, ($folders[$i->kind] ?? '01 Produccion por Bus').'/Subidos', $i->original_name, $i->id];
}
foreach (\Illuminate\Support\Facades\DB::table('transport_fuel_imports')->whereNotNull('file')->get(['id', 'file', 'original_name']) as $i) {
    $copies[] = [$i->file, '10 Combustible Repsol/Subidos', $i->original_name, $i->id];
}
$up = $upSame = 0;
foreach ($copies as [$rel, $sub, $name, $id]) {
    $from = public_path($rel);
    if (! is_file($from)) {
        continue;
    }
    $name = preg_replace('/[\\\\\/:*?"<>|]/', '-', (string) ($name ?: basename($rel)));
    $to = $dest.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $sub).DIRECTORY_SEPARATOR.$name;
    // The same name already there with other bytes (another upload with that name): keep both, this one with its id.
    if (is_file($to) && filesize($to) !== filesize($from)) {
        $to = preg_replace('/(\.[^.]+)$/', " (#$id)$1", $to);
    }
    if (is_file($to) && filesize($to) === filesize($from)) {
        $upSame++;
        continue;
    }
    @mkdir(dirname($to), 0775, true);
    copy($from, $to) ? $up++ : null;
}
echo "Uploaded AuraSoft / Repsol files (public/files -> JELAF_INTEGRACION/.../Subidos): $up copied, $upSame already there", PHP_EOL;
