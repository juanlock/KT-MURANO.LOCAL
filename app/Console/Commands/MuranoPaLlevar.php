<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RunsProtocolSteps;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Protocol Pa Llevar in ONE command (user's rule, 2026-12-03: fewer credits). Jarvis first writes the README block and
 * any missing kt_logs rows, then runs this once: build, local backup (+ KT-TOOLS/SQL copies), public/files to Drive,
 * pending production backups (background), commit (body built from kt_logs), push, deploy (saying "pa llevar" is the
 * user's yes), dev data up (never a live company), this PC's dev version, answers page, KT-TOOLS push, office documents (background). The production copy -> dev is left to the next Wake-up.
 * Stops at the first failure. Full output: storage/logs/pallevar-<date>.log.
 */
class MuranoPaLlevar extends Command
{
    use RunsProtocolSteps;

    protected $signature = 'murano:pa-llevar
        {--subject= : commit subject without the "pa llevar <date>: " prefix (the 2-4 main changes)}
        {--no-deploy : everything except production (deploy and dev data)}';

    protected $description = 'Protocol Pa Llevar in one run: build, backup, commit, push, deploy, dev data, dev version, KT-TOOLS push';

    /** Never staged by the protocol. */
    private const LEAVE_OUT = [':!*.code-workspace', ':!storage', ':!vendor', ':!node_modules', ':!.env', ':!.env.*'];

    public function handle(): int
    {
        $this->openLog('pallevar');
        $t0 = microtime(true);
        $date = now()->format('Y-m-d');
        $this->line('Pa Llevar -- '.gethostname().' ('.$this->location().') '.now()->format('Y-m-d H:i'));

        // 1. build ---------------------------------------------------------------------------------------------
        [$c, $o] = $this->npm(['run', 'build']);
        if ($c !== 0) {
            $this->say('STOP build failed (nothing committed):', $this->tail($o, 12));

            return 1;
        }
        $this->say('build: ok');

        // 2. local backup + copies for the external backup program -------------------------------------------
        [, $o] = $this->script('protocol_copia_bd.php', "\$backupTag = 'pallevar';", 1800, '-1');
        $files = [];
        foreach ($o as $l) {
            if (preg_match('/Backup written to: (.+?\.zip) \(([\d.]+) MB/', $l, $m)) {
                $files[] = [$m[1], $m[2]];
            }
        }
        if (! $files) {
            $this->say('STOP backup failed:', $this->tail($o, 6));

            return 1;
        }
        $sqlDir = base_path('KT-TOOLS/SQL');
        @mkdir($sqlDir, 0775, true);
        foreach ($files as [$path]) {
            $dest = preg_match('/_office_emails_(\d)\.zip$/', $path, $m) ? "backup db office emails {$m[1]}.zip" : 'backup db.zip';
            @copy($path, $sqlDir.DIRECTORY_SEPARATOR.$dest);
        }
        $backupLine = basename($files[0][0]).' ('.$files[0][1].' MB)'.(count($files) > 1 ? ' + office_emails '.implode(' / ', array_map(fn ($f) => $f[1], array_slice($files, 1))).' MB' : '');
        $this->say('backup: '.$backupLine.' -> copied to KT-TOOLS/SQL');
        [, $o] = $this->script('protocol_files_mirror.php', '', 1800);
        $this->say('public/files -> Drive:', $this->tail($o, 1));

        // 3. pending production backups, in the background (never waited for) ---------------------------------
        $bg = storage_path('logs/prod_backup_pending-'.$date.'.log');
        $script = base_path('database/scripts/protocol_prod_backup_pending.php');
        if (PHP_OS_FAMILY === 'Windows') {
            pclose(popen('start "" /B "'.PHP_BINARY.'" "'.base_path('artisan').'" tinker --execute="require \''.$script.'\';" > "'.$bg.'" 2>&1', 'r'));
        } else {
            exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(base_path('artisan'))." tinker --execute=\"require '$script';\" > ".escapeshellarg($bg).' 2>&1 &');
        }
        $this->say('pending production backups: running in the background (log '.basename($bg).')');

        // 4. commit --------------------------------------------------------------------------------------------
        $this->git(array_merge(['add', '-A', '--', '.'], self::LEAVE_OUT));
        [, $staged] = $this->git(['diff', '--cached', '--name-only']);
        $big = array_filter($staged, fn ($f) => is_file(base_path($f)) && filesize(base_path($f)) > 50 * 1024 * 1024);
        if ($big) {
            $this->say('STOP files over 50 MB staged (ask the user):', array_values($big));

            return 1;
        }
        [, $left] = $this->git(['status', '--porcelain']);
        if ($staged) {
            [, $last] = $this->git(['log', '-1', '--format=%cI']);
            $since = \Carbon\Carbon::parse(trim($last[0] ?? 'yesterday'))->setTimezone(config('app.timezone'));
            $rows = DB::table('kt_logs')->where('created_at', '>', $since)->orderBy('id')->get(['id', 'category', 'summary', 'changes_detail']);
            $migrations = array_values(array_filter($staged, fn ($f) => str_starts_with($f, 'database/migrations/')));
            $subject = 'pa llevar '.$date.': '.trim((string) ($this->option('subject') ?: ($rows->last()->summary ?? 'cambios del dÃ­a')));
            $body = [mb_substr($subject, 0, 72), '', count($staged).' file(s). Requests since the last commit (kt_logs):', ''];
            foreach ($rows as $r) {
                $body[] = '- #'.$r->id.' '.$r->category.': '.$r->summary;
                foreach (array_slice(preg_split('/\r?\n/', trim((string) $r->changes_detail)), 0, 6) as $d) {
                    $body[] = '    '.mb_substr($d, 0, 300);
                }
            }
            $body[] = '';
            $body[] = 'Migrations: '.($migrations ? implode(', ', array_map('basename', $migrations)) : 'none');
            $body[] = 'Backup: '.$backupLine.', copied to KT-TOOLS/SQL';
            $leftOut = array_values(array_filter($left, fn ($l) => trim($l) !== '' && ! preg_match('/^[MADR] /', $l)));
            if ($leftOut) {
                $body[] = 'Left out: '.implode(', ', array_map(fn ($l) => trim(substr($l, 3)), array_slice($leftOut, 0, 10)));
            }
            $msg = storage_path('app/pallevar_commit_msg.txt');
            file_put_contents($msg, implode("\n", $body)."\n"); // no BOM
            [$c, $o] = $this->git(['commit', '-F', $msg]);
            if ($c !== 0) {
                $this->say('STOP commit failed:', $this->tail($o, 6));

                return 1;
            }
            [, $h] = $this->git(['log', '-1', '--format=%h %s']);
            $this->say('commit: '.($h[0] ?? '?'), $leftOut ? ['left out: '.implode(', ', array_map(fn ($l) => trim(substr($l, 3)), array_slice($leftOut, 0, 6)))] : []);
        } else {
            $this->say('commit: nothing to commit');
        }

        // 5. push (never forced) -------------------------------------------------------------------------------
        [$c, $o] = $this->git(['push', 'origin', 'main']);
        if ($c !== 0) {
            [$c2, $o2] = $this->git(['pull', '--no-rebase', 'origin', 'main']);
            if ($c2 !== 0) {
                $this->say('STOP push rejected and the pull did not merge cleanly (ask the user):', $this->tail($o2, 8));

                return 1;
            }
            [$c, $o] = $this->git(['push', 'origin', 'main']);
        }
        if ($c !== 0) {
            $this->say('STOP push failed:', $this->tail($o, 6));

            return 1;
        }
        $this->say('push: ok');

        // 6. deploy + 7. dev data ------------------------------------------------------------------------------
        $pushed = false;
        if (! $this->option('no-deploy')) {
            [$c, $o] = $this->script('protocol_prod_deploy.php', '$apply = true;', 1800);
            // The commit list it prints ("  0e7f7f2ef <message>") is not checked: a message saying "refused" stopped a good deploy (2026-12-14).
            $checked = preg_grep('/^\s*[0-9a-f]{9} /', $o, PREG_GREP_INVERT);
            $failed = $c !== 0 || (bool) preg_grep('/REFUSED|refusing|NOT deployed|nothing deployed|pull first|login failed|Missing \.env|Exception|ERROR/i', $checked);
            $this->say('deploy'.($failed ? ' FAILED -- decide with the user on $rollback = true' : '').':', $this->pick($o, [
                '/^production/i', '/Production already/', '/composer install/', '/site check/', '/Migrat|DONE|Nothing to migrate/i',
                '/WARNING|REFUSED|refusing|NOT|failed|Missing|Exception|ERROR/i',
            ], 18));
            if ($failed) {
                return 1;
            }
            [$c, $o] = $this->script('protocol_prod_push.php', '$apply = true;', 1800, '2G');
            $pushed = $c === 0 && ! preg_grep('/No production pull|gave new ids|Nothing sent to the production|deploy the code first|Exception|ERROR/i', $o);
            $this->say('dev data -> production'.($pushed ? '' : ' (NOT sent)').':', $this->pick($o, [
                '/companies in production/', '/not sent|nothing to send|Sent\./i', '/new id/i', '/CONFLICT/i', '/: new [1-9]|inserted|updated/',
                '/No production pull|gave new ids|Nothing sent|Exception|ERROR/i',
            ], 15));
            if ($pushed && preg_grep('/went up with a new id/', $o)) {
                $this->say('NOTE: rows got a new id -- run php artisan murano:from-prod so dev matches production again.');
            }
        } else {
            $this->say('production: skipped (--no-deploy)');
        }

        // 8. this PC's dev version, 9. answers page, 10. KT-TOOLS push (LAST) -----------------------------------
        [, $o] = $this->script('protocol_dev_sync.php', "\$devSyncMode = 'save'; \$pushedToProd = ".($pushed ? 'true' : 'false').';', 600, '4G');
        $this->say('dev version saved:', $this->tail($o, 1));
        $this->script('protocol_answers_file.php', '', 300);
        // The Jelaf reports production downloaded by itself -> KT-TOOLS before the push (user, 2026-12-09: in Pa Llevar too,
        // not only in Wake-up). Read only on the server.
        // $vaultPush: the Document Archive's encryption key goes up the first time production has none (2026-12-23).
        [, $o] = $this->script('protocol_prod_jelaf.php', '$vaultPush = true;', 900);
        $this->say('Jelaf files from production:', $this->tail($o, 1));
        $this->say('file vault key:', $this->pick($o, ['/^File vault key/'], 1));
        [, $o] = $this->script('protocol_tools_sync.php', "\$toolsMode = 'push';", 3600);
        $this->say('KT-TOOLS -> clouds:', $this->tail($o, 3));
        // 11. Goku's office documents (\\10.1.10.6\Users\juanlock) -> OneDrive\Docs_Work\HTD LLc (user, 2026-12-22): the
        // office PC has no cloud client. Runs in the background, never waited for (user, 2026-12-22: Pa Llevar was 23 min);
        // share or destination missing -> run here so its "ASK" / "skipped" line reaches Jarvis (ask the user to map it).
        // The production copy -> dev that used to follow left Pa Llevar the same day: the next Wake-up brings it.
        $docsSrc = rtrim((string) (env('DOCS_BACKUP_SOURCE') ?: '\\\\10.1.10.6\\Users\\juanlock'), '\\');
        $docsDest = rtrim((string) (env('DOCS_BACKUP_DEST') ?: 'D:\\NetLock\\OneDrive\\Docs_Work\\HTD LLc'), '\\');
        if (PHP_OS_FAMILY === 'Windows' && is_dir($docsDest) && is_dir($docsSrc.'\\Desktop')) {
            $docsLog = storage_path('logs/docs_backup-'.$date.'.log');
            $docsScript = base_path('database/scripts/protocol_docs_backup.php');
            pclose(popen('start "" /B "'.PHP_BINARY.'" "'.base_path('artisan').'" tinker --execute="require \''.$docsScript.'\';" > "'.$docsLog.'" 2>&1', 'r'));
            $this->say('office documents -> OneDrive: running in the background (log '.basename($docsLog).')');
        } else {
            [, $o] = $this->script('protocol_docs_backup.php', '', 300);
            $this->say('office documents -> OneDrive:', $this->tail($o, 1));
        }

        $this->line('Pa Llevar done in '.round(microtime(true) - $t0).' s. Full log: '.$this->logFile);

        return 0;
    }
}
