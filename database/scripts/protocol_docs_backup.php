<?php

/*
 * Goku's office documents -> his OneDrive backup (user's rule, 2026-12-22). The office PC has no OneDrive or other cloud
 * client, so Pa Llevar and (2026-12-30) Wake-up copy its shared user folder from here:
 *
 *   \\10.1.10.6\Users\juanlock\{Desktop, Documents, Pictures, Downloads, Broker Installs}
 *     -> D:\NetLock\OneDrive\Docs_Work\HTD LLc\{Desktop, Documents, Pictures, Download, Broker Installs}
 *
 * New and newer files are copied; nothing is ever deleted or overwritten with an older copy (no /MIR, /XO).
 * Per-PC overrides in .env: DOCS_BACKUP_SOURCE, DOCS_BACKUP_DEST.
 *
 *   php artisan tinker --execute="require '<repo>\database\scripts\protocol_docs_backup.php';"
 *
 * Share not reachable (e.g. KT-THUNDERA before its first map) -> prints "docs backup: ASK" and Jarvis asks the user to
 * map the share with its credentials (Explorer "Map network drive" / `cmdkey`), then runs this script again.
 */

if (PHP_OS_FAMILY !== 'Windows') {
    echo "docs backup: not Windows -- skipped.\n";

    return;
}
// Only the PCs on the office network (user, 2026-12-22): Optimum (laptop) never reaches \\10.1.10.6.
if (! in_array(strtoupper(gethostname()), ['KT-HOGWARTS', 'KT-THUNDERA'], true)) {
    echo 'docs backup: skipped on '.gethostname()." (runs only on KT-HOGWARTS and KT-THUNDERA).\n";

    return;
}
$src = rtrim((string) (env('DOCS_BACKUP_SOURCE') ?: '\\\\10.1.10.6\\Users\\juanlock'), '\\');
$dest = rtrim((string) (env('DOCS_BACKUP_DEST') ?: 'D:\\NetLock\\OneDrive\\Docs_Work\\HTD LLc'), '\\');
$folders = ['Desktop' => 'Desktop', 'Documents' => 'Documents', 'Pictures' => 'Pictures', 'Downloads' => 'Download', 'Broker Installs' => 'Broker Installs'];

if (! is_dir($dest)) {
    echo "docs backup: destination $dest not found on ".gethostname()." -- skipped.\n";

    return;
}
if (! is_dir($src.'\\Desktop')) {
    echo "docs backup: ASK -- $src is not reachable from ".gethostname().": ask the user to map it with its credentials, then run protocol_docs_backup.php again.\n";

    return;
}

// A copy still running (the first one takes long) -> this run leaves it alone.
$running = [];
exec('powershell -NoProfile -Command "(Get-CimInstance Win32_Process -Filter \"name=\'robocopy.exe\'\").CommandLine"', $running);
$share = strtolower(ltrim($src, '\\'));
if (array_filter($running, fn ($l) => str_contains(strtolower($l), $share))) {
    echo "docs backup: a copy of $src is still running -- left alone, the next Wake-up / Pa Llevar continues it.\n";

    return;
}

$total = 0;
$bytes = 0.0;
$failed = [];
foreach ($folders as $from => $to) {
    if (! is_dir("$src\\$from")) {
        $failed[] = "$from (not in the share)";

        continue;
    }
    // /E sub-folders, /XO never older over newer, /XJ skip junctions (Documents' "My Music" loops), /FFT 2 s time tolerance
    // for network shares; system files left out.
    $cmd = 'robocopy "'.$src.'\\'.$from.'" "'.$dest.'\\'.$to.'" /E /XO /XJ /FFT /R:1 /W:1 /NP /NFL /NDL /NJH /BYTES'
        .' /XF desktop.ini thumbs.db ~$* *.tmp';
    $out = [];
    exec($cmd, $out, $code);
    $copied = 0;
    $b = 0;
    foreach ($out as $l) {
        if (preg_match('/^\s*Files\s*:\s*(\d+)\s+(\d+)/', $l, $m)) {
            $copied = (int) $m[2];
        }
        if (preg_match('/^\s*Bytes\s*:\s*(\d+)\s+(\d+)/', $l, $m)) {
            $b = (float) $m[2];
        }
    }
    $total += $copied;
    $bytes += $b;
    if ($code >= 8) {
        $failed[] = "$from (robocopy $code)";
    }
}
echo 'docs backup '.($failed ? 'with errors' : 'OK').": $total file(s) copied (".round($bytes / 1048576, 1).' MB) '
    ."$src -> $dest".($failed ? ' | FAILED: '.implode(', ', $failed) : '')."\n";
