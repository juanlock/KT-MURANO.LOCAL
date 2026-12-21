<?php

/*
 * KT-TOOLS <-> the clouds (user's rules, 2026-11-18, replacing the two-way "newest wins" merge):
 *
 *   $toolsMode = 'push'  -- the LAST step of Pa Llevar and A Dormir, the ONLY time the clouds change: each cloud copy becomes
 *                           EXACTLY this PC's D:\...\KT-MURANO.LOCAL\KT-TOOLS (new / changed files go up, files and folders
 *                           deleted here are deleted there), then a receipt _sync.json {pc, at, files} is written in it.
 *   $toolsMode = 'pull'  -- Wake-up: READS ONLY, never writes or deletes in a cloud. It compares both clouds, takes the one with
 *                           the newest complete push (Google Drive for Desktop / OneDrive may still be downloading another PC's
 *                           push: it waits up to ~10 minutes, then falls back to the other cloud, else changes nothing) and
 *                           makes this PC's KT-TOOLS equal to it. A file created / changed here after this PC's last sync is
 *                           kept and reported, never lost (it goes up with the next push).
 *
 * The clouds (each skipped with a note when its folder isn't on this PC):
 *   - Google Drive: <archive>\..\KT-TOOLS = G:\My Drive\Bck_WEBSITE-LOCAL\KT-MURANO\Versions\KT-TOOLS (.env BACKUP_ARCHIVE_DIR)
 *   - OneDrive:     %OneDrive%\A_WEBSITES-LOCAL\KT-MURANO.LOCAL\KT-TOOLS = D:\NetLock\OneDrive\... (.env KT_TOOLS_ONEDRIVE)
 *
 *   $toolsMode = 'merge' -- (user's request, 2026-11-26: another PC stays off for days) brings down from the clouds every file this
 *                           PC lacks or holds older, never deletes anything here and never writes in a cloud; then a 'push'
 *                           leaves the clouds = everything of both PCs. See what differs first: protocol_tools_compare.php.
 *
 *   php artisan tinker --execute="$toolsMode = 'pull'; require '<repo>\database\scripts\protocol_tools_sync.php';"
 *
 * Everything in KT-TOOLS travels (backups, Temp, .env_modelo, reports) except desktop.ini; KT-TOOLS is not in git
 * (2026-11-17). Company material lives in KT-TOOLS\files\<company>\.
 */

$mode = in_array($toolsMode ?? null, ['push', 'pull', 'merge'], true) ? $toolsMode : null;
if (! $mode) {
    echo "KT-TOOLS sync: say \$toolsMode = 'push' (Pa Llevar / A Dormir) or 'pull' (Wake-up) -- nothing done.\n";

    return;
}
$local = base_path('KT-TOOLS');
if (! is_dir($local)) {
    mkdir($local, 0775, true);
}

$clouds = [];
$archive = \App\Support\BackupPaths::archive();
if ($archive !== \App\Support\BackupPaths::latest()) {
    $clouds['Google Drive'] = dirname($archive).DIRECTORY_SEPARATOR.'KT-TOOLS';
}
$oneDrive = env('KT_TOOLS_ONEDRIVE') ?: env('ONEDRIVE_TOOLS_DIR') ?: ((getenv('OneDrive') ?: getenv('OneDriveConsumer')) ? rtrim(getenv('OneDrive') ?: getenv('OneDriveConsumer'), '\\/').'\A_WEBSITES-LOCAL\KT-MURANO.LOCAL\KT-TOOLS' : null);
if ($oneDrive && is_dir(dirname($oneDrive))) {
    $clouds['OneDrive'] = $oneDrive;
}
if (! $clouds) {
    echo "KT-TOOLS sync: neither Google Drive nor OneDrive is on this PC -- skipped, nothing copied.\n";

    return;
}

$RECEIPT = '_sync.json';
$stateFile = storage_path('app/kt_tools_sync.json');
$state = is_file($stateFile) ? (json_decode((string) file_get_contents($stateFile), true) ?: []) : [];
// Never synced: the receipt, desktop.ini and temporary / lock files (2026-11-19: Excel's "~$PARA EL BOSS.xlsx", made while the
// workbook was open, went into Thundera's receipt; the clouds never carry it, so every pull waited for it and stopped).
$skip = function (string $rel) use ($RECEIPT) {
    $base = strtolower(basename($rel));

    return $rel === $RECEIPT || $base === 'desktop.ini' || $base === 'thumbs.db' || str_starts_with($base, '~$')
        || str_starts_with($base, '.~lock') || str_ends_with($base, '.tmp');
};
$abs = fn (string $root, string $rel) => $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rel);
$same = fn ($a, $b) => $a && $b && $a[0] === $b[0] && abs($a[1] - $b[1]) <= 2; // clouds keep dates with less precision

/** [files: rel => [size, mtime], dirs: [rel...]] */
$scan = function (string $root) use ($skip) {
    $files = [];
    $dirs = [];
    if (! is_dir($root)) {
        return [$files, $dirs];
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        if ($skip($rel)) {
            continue;
        }
        $f->isDir() ? $dirs[] = $rel : ($f->isFile() ? $files[$rel] = [$f->getSize(), $f->getMTime()] : null);
    }

    return [$files, $dirs];
};
$copy = function (string $from, string $to) {
    if (! is_dir(dirname($to))) {
        @mkdir(dirname($to), 0775, true);
    }
    if (! @copy($from, $to)) {
        return false;
    }
    @touch($to, filemtime($from));

    return true;
};
/** Empty folders under $root not in $keep, deepest first. */
$prune = function (string $root, array $keep) {
    $n = 0;
    $keep = array_flip($keep);
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        if ($f->isDir() && ! isset($keep[$rel]) && @rmdir($f->getPathname())) {
            $n++;
        }
    }

    return $n;
};
$receipt = function (string $cloud) use ($RECEIPT) {
    $f = $cloud.DIRECTORY_SEPARATOR.$RECEIPT;

    return is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: null) : null;
};

// Company folders moved into KT-TOOLS\files (user's rule, 2026-11-18): an old root folder on THIS PC is merged into
// files\<name> and removed here (never in a cloud; the next push mirrors it).
foreach (['turismo' => 'files/Turismo Cautivo (1025)', 'files/turismo' => 'files/Turismo Cautivo (1025)', 'ARCE' => 'files/ChulucanasPe (1026)/Web ARCE - SanaMente Peru (Dr. David Arce)', 'kcoltech' => 'files/KcolTech (1)'] as $old => $new) {
    $from = $local.DIRECTORY_SEPARATOR.$old;
    if (! is_dir($from)) {
        continue;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->isFile()) {
            $to = $abs($local, $new).substr($f->getPathname(), strlen($from));
            if (! is_file($to) || filemtime($to) < $f->getMTime()) {
                $copy($f->getPathname(), $to);
            }
        }
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($from);
    echo "KT-TOOLS: old root folder $old moved into $new on this PC\n";
}

// ------------------------------------------------------------------ push: each cloud = this PC
if ($mode === 'push') {
    [$lf, $ld] = $scan($local);
    $at = time();
    foreach ($clouds as $name => $cloud) {
        if (! is_dir($cloud) && ! @mkdir($cloud, 0775, true)) {
            echo "KT-TOOLS push -> $name: FAILED, its folder can't be created ($cloud)\n";
            continue;
        }
        [$cf] = $scan($cloud);
        $up = $del = $failed = 0;
        foreach ($lf as $rel => $v) {
            if (! $same($v, $cf[$rel] ?? null)) {
                $copy($abs($local, $rel), $abs($cloud, $rel)) ? $up++ : $failed++;
            }
        }
        // Windows / Drive / OneDrive paths ignore case: "flyer/x" in the cloud IS "Flyer/x" here (a renamed folder).
        // Deleting it would delete the file just copied (2026-11-25: 121 turismo files lost from both clouds).
        $lfCi = array_flip(array_map('mb_strtolower', array_keys($lf)));
        foreach (array_diff_key($cf, $lf) as $rel => $v) {
            if (isset($lfCi[mb_strtolower($rel)])) {
                continue;
            }
            @unlink($abs($cloud, $rel)) && $del++;
        }
        foreach ($ld as $d) {
            @mkdir($abs($cloud, $d), 0775, true);
        }
        $pruned = $prune($cloud, $ld);
        if ($failed) {
            echo "KT-TOOLS push -> $name: up $up, deleted $del, FAILED $failed -- no receipt written (the next Wake-up won't trust it)\n";
            continue;
        }
        file_put_contents($cloud.DIRECTORY_SEPARATOR.$RECEIPT, json_encode(['pc' => gethostname(), 'at' => $at, 'files' => $lf]));
        echo "KT-TOOLS push -> $name = this PC (".count($lf)." files): up $up, deleted there $del file(s), $pruned empty folder(s)\n";
    }
    @mkdir(dirname($stateFile), 0775, true);
    file_put_contents($stateFile, json_encode(['pc' => gethostname(), 'at' => $at, 'synced_at' => time()]));

    return;
}

// ------------------------------------------------------------------ merge: bring down what this PC lacks / has older; delete nothing
if ($mode === 'merge') {
    [$lf] = $scan($local);
    $lfCi = [];
    foreach ($lf as $rel => $v) {
        $lfCi[mb_strtolower($rel)] = $v;
    }
    foreach ($clouds as $name => $cloud) {
        [$cf] = $scan($cloud);
        $down = $failed = 0;
        foreach ($cf as $rel => $v) {
            $mine = $lfCi[mb_strtolower($rel)] ?? null;
            if ($mine && ($same($mine, $v) || $mine[1] >= $v[1] - 2)) {
                continue;
            }
            if ($copy($abs($cloud, $rel), $abs($local, $rel))) {
                $down++;
                $lfCi[mb_strtolower($rel)] = $v;
            } else {
                $failed++;
            }
        }
        echo "KT-TOOLS merge <- $name: down $down".($failed ? ", FAILED $failed" : '')." (nothing deleted here, nothing written there)\n";
    }

    return;
}

// ------------------------------------------------------------------ pull: read only; this PC = the newest complete push
$candidates = [];
foreach ($clouds as $name => $cloud) {
    $r = $receipt($cloud);
    if ($r && ! empty($r['files'])) {
        // A receipt written before temporary files were skipped may still list one: never wait for it.
        $r['files'] = array_filter($r['files'], fn ($rel) => ! $skip((string) $rel), ARRAY_FILTER_USE_KEY);
        $candidates[] = ['name' => $name, 'dir' => $cloud, 'r' => $r];
    } else {
        echo "  $name: no push receipt yet".(is_dir($cloud) ? '' : ' (folder not found)')."\n";
    }
}
usort($candidates, fn ($a, $b) => $b['r']['at'] <=> $a['r']['at']);
if (! $candidates) {
    echo "KT-TOOLS pull: no cloud has a push receipt yet -- nothing changed on this PC (the next Pa Llevar / A Dormir writes one).\n";

    return;
}
$top = $candidates[0];
if (($state['at'] ?? null) === $top['r']['at'] && ($state['pc'] ?? null) === $top['r']['pc']) {
    echo "KT-TOOLS pull: nothing new -- this PC already has the last push ({$top['r']['pc']}, ".date('Y-m-d H:i', $top['r']['at']).").\n";

    return;
}
$src = null;
$partial = [];
// $toolsAcceptMissing = true (asked by the user only, e.g. the pushing PC is off): take the newest push even when some of
// its files are missing in the cloud -- what the cloud holds is pulled, NOTHING is deleted on this PC (its old copies stay),
// and the sync record is NOT moved, so the next normal pull finishes the job once the pushing PC uploads again.
$acceptMissing = ! empty($toolsAcceptMissing);
// Present with the push's size. Windows folders ignore case (2026-12-01: the cloud has files/turismo/flyer, Thundera's
// receipt says Flyer -> 165 files looked missing forever): the lookup ignores case too.
$lowerCache = [];
$arrived = function (array $cf, string $rel, $v) use (&$lowerCache) {
    if (isset($cf[$rel])) {
        return $cf[$rel][0] === $v[0];
    }
    $key = count($cf).'|'.md5(implode('|', array_keys($cf)));
    if (! isset($lowerCache[$key])) {
        $lowerCache = [$key => []];   // one scan at a time
        foreach ($cf as $p => $info) {
            $lowerCache[$key][mb_strtolower((string) $p)] = $info;
        }
    }
    $l = $lowerCache[$key][mb_strtolower($rel)] ?? null;

    return $l !== null && $l[0] === $v[0];
};
foreach ($candidates as $c) {
    $missing = [];
    if ($acceptMissing) {
        if ($c['r']['at'] !== $top['r']['at']) {
            continue; // only the newest push; the cloud that misses fewest of its files wins
        }
        [$cf] = $scan($c['dir']);
        $gone = array_keys(array_filter($c['r']['files'], fn ($v, $rel) => ! $arrived($cf, $rel, $v), ARRAY_FILTER_USE_BOTH));
        echo "  {$c['name']}: ".count($gone)." file(s) of the push missing there (e.g. ".($gone[0] ?? '-').")\n";
        if (! $src || count($gone) < count($partial)) {
            [$src, $partial] = [$c, $gone];
        }
        continue;
    }
    for ($try = 0; $try < ($c === $top ? 20 : 2); $try++) {
        [$cf] = $scan($c['dir']);
        // Arrived = present with the push's size. A cloud client may re-date a file it rewrote (2026-12-01: OneDrive 5 files
        // 6 min apart, Google Drive 267 with the copy time, same bytes) -- waiting for the date never ends.
        $missing = array_keys(array_filter($c['r']['files'], fn ($v, $rel) => ! $arrived($cf, $rel, $v), ARRAY_FILTER_USE_BOTH));
        if (! $missing) {
            break;
        }
        echo "  {$c['name']}: still downloading {$c['r']['pc']}'s push (".count($missing)." file(s) missing) -- waiting 30 s...\n";
        sleep(30);
    }
    if (! $missing) {
        $src = $c;
        break;
    }
    echo "  {$c['name']}: incomplete (e.g. {$missing[0]}) -- not used\n";
}
if (! $src) {
    echo "KT-TOOLS pull: STOPPED -- no cloud holds a complete push yet. Nothing was changed on this PC; run it again later.\n";

    return;
}
[$lf] = $scan($local);
$since = (int) ($state['synced_at'] ?? 0);
$down = $deleted = 0;
$kept = [];
$partialSet = array_flip($partial);
foreach ($src['r']['files'] as $rel => $v) {
    if (isset($partialSet[$rel])) {
        continue; // missing in the cloud: this PC's copy stays
    }
    $mine = $lf[$rel] ?? null;
    if ($same($mine, $v)) {
        continue;
    }
    if ($mine && (! $since || $mine[1] > $since) && $mine[1] > $v[1]) {
        $kept[] = $rel; // changed here after the last sync and newer than the push
        continue;
    }
    $copy($abs($src['dir'], $rel), $abs($local, $rel)) && $down++;
}
$srcCi = array_flip(array_map('mb_strtolower', array_keys($src['r']['files'])));
foreach ($partial ? [] : array_diff_key($lf, $src['r']['files']) as $rel => $v) {
    if (isset($srcCi[mb_strtolower($rel)])) {
        continue; // same file, only the case of a folder changed (Windows ignores it): never delete what was just copied
    }
    if (! $since || $v[1] > $since) {
        $kept[] = $rel; // created here after the last sync (or this PC's first pull): never lost
        continue;
    }
    @unlink($abs($local, $rel)) && $deleted++;
}
$dirs = array_unique(array_map(fn ($r) => str_contains($r, '/') ? substr($r, 0, strrpos($r, '/')) : '', array_keys($src['r']['files'])));
$keepDirs = [];
foreach ($dirs as $d) {
    for (; $d !== ''; $d = str_contains($d, '/') ? substr($d, 0, strrpos($d, '/')) : '') {
        $keepDirs[$d] = true;
    }
}
$pruned = $prune($local, array_keys($keepDirs));
if (! $partial) {
    @mkdir(dirname($stateFile), 0775, true);
    file_put_contents($stateFile, json_encode(['pc' => $src['r']['pc'], 'at' => $src['r']['at'], 'synced_at' => time()]));
}
echo ($partial ? '[PARTIAL: '.count($partial).' file(s) still to come] ' : '')."KT-TOOLS pull <- {$src['name']} ({$src['r']['pc']}'s push of ".date('Y-m-d H:i', $src['r']['at'])."): down $down; deleted here $deleted file(s), $pruned empty folder(s)".
    ($kept ? '; kept '.count($kept).' local change(s) not in that push (they go up with the next push), e.g. '.$kept[0] : '')."\n";
