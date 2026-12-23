<?php

/*
 * Wake-up (murano:from-prod), AuraSoft / Jelaf files (user's rule, 2026-12-02): the 22:00 sync on the server keeps the
 * reports it downloads in storage/app/jelaf/archive/<sub>/ (JelafSync::archiveDir). This brings the ones this PC lacks
 * into KT-TOOLS/files/Turismo Cautivo (1025)/JELAF_INTEGRACION/<sub>/, and from there the KT-TOOLS sync (Drive / OneDrive) carries them
 * to every PC. A local file with the same name and size is left alone; nothing is deleted on a PC or in a cloud. On the
 * server, files older than 60 days that this PC and both clouds already hold are deleted (2026-12-21, clean-up below).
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

// The file encryption key of the Document Archive (2026-12-23, App\Support\FileVault): production's
// ~/murano_deploy/.env.vault is the only source, every PC takes its copy here (git-ignored, never printed). The very first
// time production has none, Pa Llevar ($vaultPush = true) uploads this PC's -- never Wake-up (it only reads production).
$vProd = $jHome ? $jx->get($jHome.'/murano_deploy/.env.vault') : false;
$vLocal = base_path('.env.vault');
if (is_string($vProd) && str_contains($vProd, 'FILE_VAULT_KEY=')) {
    $vOld = is_file($vLocal) ? file_get_contents($vLocal) : null;
    if ($vOld !== null && $vOld !== $vProd) {
        // Never lose a key silently: the PC's old one stays beside it (files it encrypted alone would need it).
        @copy($vLocal, $vLocal.'.old-'.date('Ymd-His'));
    }
    if ($vOld !== $vProd) {
        file_put_contents($vLocal, $vProd);
    }
    echo 'File vault key (.env.vault from production): '.($vOld === null ? 'created' : ($vOld === $vProd ? 'already the same' : 'updated (old one kept as .env.vault.old-*)')), PHP_EOL;
} elseif (! empty($vaultPush) && is_file($vLocal) && str_contains((string) file_get_contents($vLocal), 'FILE_VAULT_KEY=')) {
    $jx->exec("mkdir -p '".$jHome."/murano_deploy'");
    $jx->put($jHome.'/murano_deploy/.env.vault', file_get_contents($vLocal));
    $jx->chmod(0600, $jHome.'/murano_deploy/.env.vault');
    echo "File vault key: production had none -- this PC's .env.vault uploaded (the other PCs take it with Wake-up).\n";
} else {
    echo "File vault key: production has no murano_deploy/.env.vault -- files are stored unencrypted until Pa Llevar uploads one.\n";
}

$src = $root.'/storage/app/jelaf/archive';
$list = (string) $jx->exec('[ -d '.escapeshellarg($src).' ] && cd '.escapeshellarg($src).' && find . -type f -printf "%P\t%s\t%T@\n"');
$dest = base_path('KT-TOOLS/files/Turismo Cautivo (1025)/JELAF_INTEGRACION');
$new = 0; $same = 0; $failed = []; $here = [];
foreach (preg_split('/\r?\n/', trim($list)) as $line) {
    if (! str_contains($line, "\t")) {
        continue;
    }
    $parts = explode("\t", $line);
    [$p, $s] = $parts;
    $mt = (int) ($parts[2] ?? 0);
    // The server's old folder of the automatic Pasajeros Frecuentes lands in the renamed one here (2026-12-02).
    // Every automatic folder ends in --AUTOMATICO (2026-12-09): the server's pre-12-09 paths land in the new names.
    $lp = $p;
    foreach (\App\Services\JelafSync::OLD as $old => $to) {
        if (str_starts_with($lp, $old)) {
            $lp = $to.substr($lp, strlen($old));
            break;
        }
    }
    $local = $dest.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $lp);
    if (is_file($local) && filesize($local) === (int) $s) {
        $same++;
        $here[] = [$p, $lp, (int) $s, $mt];
        continue;
    }
    @mkdir(dirname($local), 0775, true);
    $tmp = $local.'.part';
    if ($jx->get($src.'/'.$p, $tmp) !== false && filesize($tmp) === (int) $s) {
        @unlink($local);
        rename($tmp, $local);
        $new++;
        $here[] = [$p, $lp, (int) $s, $mt];
    } else {
        @unlink($tmp);
        $failed[] = $p;
    }
}
echo "Jelaf files (server -> KT-TOOLS/files/Turismo Cautivo (1025)/JELAF_INTEGRACION): $new downloaded, $same already here",
    ($failed ? ', FAILED '.count($failed).': '.implode(', ', array_slice($failed, 0, 10)) : ''), PHP_EOL;

// ...and straight on to OneDrive and Google Drive (user, 2026-12-09: "quiero tenerlos en mis OneDrive y GDrive"), right after
// the Wake-up too, not only at the next Pa Llevar / A Dormir push. ADD ONLY: a file the cloud lacks (or holds with another
// size) is copied; nothing is ever deleted or renamed there -- the next push still makes each cloud equal to this PC.
$cloudRoots = [];
$archive = \App\Support\BackupPaths::archive();
if ($archive !== \App\Support\BackupPaths::latest()) {
    $cloudRoots['Google Drive'] = dirname($archive).DIRECTORY_SEPARATOR.'KT-TOOLS';
}
$od = env('KT_TOOLS_ONEDRIVE') ?: env('ONEDRIVE_TOOLS_DIR') ?: ((getenv('OneDrive') ?: getenv('OneDriveConsumer')) ? rtrim(getenv('OneDrive') ?: getenv('OneDriveConsumer'), '\\/').'\A_WEBSITES-LOCAL\KT-MURANO.LOCAL\KT-TOOLS' : null);
if ($od && is_dir($od)) {
    $cloudRoots['OneDrive'] = $od;
}
// The same path as on this PC (2026-12-21: it still said files/turismo after the folder became "Turismo Cautivo (1025)",
// so every Pa Llevar copied ~6,460 duplicates into the old folder and the KT-TOOLS mirror deleted them right after).
$rel = 'files'.DIRECTORY_SEPARATOR.'Turismo Cautivo (1025)'.DIRECTORY_SEPARATOR.'JELAF_INTEGRACION';
foreach ($cloudRoots as $cloud => $root) {
    if (! is_dir($root)) {
        echo "Jelaf files -> $cloud: folder not on this PC -- skipped.\n";
        continue;
    }
    $copied = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dest, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (! $f->isFile() || str_ends_with($f->getFilename(), '.part')) {
            continue;
        }
        $to = $root.DIRECTORY_SEPARATOR.$rel.substr($f->getPathname(), strlen($dest));
        if (is_file($to) && filesize($to) === $f->getSize()) {
            continue;
        }
        @mkdir(dirname($to), 0775, true);
        if (@copy($f->getPathname(), $to)) {
            @touch($to, $f->getMTime());
            $copied++;
        }
    }
    echo "Jelaf files -> $cloud: $copied copied (add only)", PHP_EOL;
}

// Server space (user, 2026-12-21: "del hosting lo eliminas para no cargarlo"): a report file older than 60 days is deleted
// from storage/app/jelaf/archive ONLY when this PC's KT-TOOLS and BOTH clouds hold it with the same size. Nothing scheduled
// reads old days back (boardingDay always downloads fresh); the PCs and the clouds keep every file. A cloud missing on this
// PC = nothing is deleted. The folder notes (LEEME*) stay.
$pruneDays = 60;
$cut = time() - $pruneDays * 86400;
$gone = $waiting = 0;
if (count($cloudRoots) < 2) {
    echo "Jelaf server clean-up: skipped (this PC does not have both clouds).\n";
} else {
    foreach ($here as [$p, $lp, $s, $mt]) {
        if (! $mt || $mt >= $cut || str_starts_with(basename($p), 'LEEME')) {
            continue;
        }
        $inClouds = true;
        foreach ($cloudRoots as $root) {
            $c = $root.DIRECTORY_SEPARATOR.$rel.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $lp);
            $inClouds = $inClouds && is_file($c) && filesize($c) === $s;
        }
        if (! $inClouds) {
            $waiting++;
            continue;
        }
        $jx->delete($src.'/'.$p) ? $gone++ : $waiting++;
    }
    echo "Jelaf server clean-up (older than $pruneDays days, already on this PC + both clouds): $gone deleted on the server",
        ($waiting ? ", $waiting kept (not in both clouds yet)" : ''), PHP_EOL;
}

// The files people UPLOAD in Murano (user, 2026-12-02: "quiero esos archivos en todas las dev pc, por eso la ruta"): AuraSoft
// (Integración -> Producción AuraSoft) and Repsol (Combustible Repsol) live in public/files/company_{id}/transport/... --
// the app serves them from there, so they stay -- and a COPY goes to JELAF_INTEGRACION/<report>/Subidos/ with its
// original name, so the KT-TOOLS sync carries them to every PC. Runs after the production files reached public/files.
$folders = ['production' => 'G01 Reporte Produccion Para Bus--AUTOMATICO','liquidation' => '08 Liquidacion por cajero y punto de venta',
    'detail' => '08 Liquidacion por cajero y punto de venta', 'parcels' => '09 Kardex de encomiendas'];
$copies = [];
foreach (\Illuminate\Support\Facades\DB::table('transport_aurasoft_imports')->whereNotNull('file')->get(['id', 'kind', 'file', 'original_name']) as $i) {
    $copies[] = [$i->file, $folders[$i->kind] ?? 'G01 Reporte Produccion Para Bus--AUTOMATICO', $i->original_name, $i->id];
}
foreach (\Illuminate\Support\Facades\DB::table('transport_fuel_imports')->whereNotNull('file')->get(['id', 'file', 'original_name']) as $i) {
    $copies[] = [$i->file, '10 Combustible Repsol', $i->original_name, $i->id];
}
$up = $upSame = 0;
foreach ($copies as [$rel, $folder, $name, $id]) {
    $from = public_path($rel);
    if (! is_file($from)) {
        continue;
    }
    $name = preg_replace('/[\\\\\/:*?"<>|]/', '-', (string) ($name ?: basename($rel)));
    // Straight to the subfolder organizeArchive() keeps it in (a name with "(bajado ...)" = Jarvis's), so it is not moved
    // and copied again on every Wake-up (2026-12-21).
    $sub = \App\Services\JelafSync::placeFor($folder, $name);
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
echo "Uploaded AuraSoft / Repsol files (public/files -> JELAF_INTEGRACION/<report>/<subfolder>): $up copied, $upSame already there", PHP_EOL;
// Every file in its place: Bajados por Juan / Bajados por Jarvis--AUTOMATICO (2026-12-09).
echo 'JELAF_INTEGRACION organized: '.\App\Services\JelafSync::organizeArchive().' files moved', PHP_EOL;
echo 'LEEME--AUTOMATICO.txt written: '.\App\Services\JelafSync::writeReadmes(), PHP_EOL;
