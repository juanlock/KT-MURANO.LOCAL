<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RunsProtocolSteps;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Protocol Wake-up in ONE command (user's rule, 2026-12-03: fewer credits -- Jarvis runs this once and reads a short
 * summary instead of a dozen tool calls). Steps: git (fast-forward only), composer / npm ci when their lock changed,
 * office documents -> OneDrive (Hogwarts / Thundera), KT-TOOLS pull, murano:from-prod, the other PCs' dev
 * versions, build, production code dry run, answers pages, last 5 changes. Full output: storage/logs/wakeup-<date>.log. Production is only READ here; a deploy needs the user's yes.
 */
class MuranoWakeUp extends Command
{
    use RunsProtocolSteps;

    protected $signature = 'murano:wake-up {--no-prod : skip the production copy and the dev versions} {--no-build : skip npm run build}';

    protected $description = 'Protocol Wake-up in one run: git, KT-TOOLS, production copy, dev versions, build, deploy dry run, last changes';

    public function handle(): int
    {
        $this->openLog('wakeup');
        $t0 = microtime(true);
        $this->line('Wake-up -- '.gethostname().' ('.$this->location().') '.now()->format('Y-m-d H:i'));

        // 1. git -----------------------------------------------------------------------------------------------
        [, $st] = $this->git(['status', '--porcelain']);
        $dirty = array_values(array_filter($st, fn ($l) => ! str_starts_with($l, '??') && ! str_contains($l, '.code-workspace') && trim($l) !== ''));
        if ($dirty) {
            $this->say('STOP git: uncommitted changes (ask the user before pulling):', $dirty);

            return 1;
        }
        $this->git(['fetch', 'origin']);
        [, $head] = $this->git(['rev-parse', 'HEAD']);
        $old = trim($head[0] ?? '');
        [$anc] = $this->git(['merge-base', '--is-ancestor', 'HEAD', 'origin/main']);
        if ($anc !== 0) {
            [, $ahead] = $this->git(['log', '--oneline', 'origin/main..HEAD']);
            if (! $ahead) {
                $this->say('STOP git: HEAD is not on origin/main (rewritten history?) -- see docs/rules/protocols.md.');

                return 1;
            }
            $this->say('git: this PC has '.count($ahead).' commit(s) not on GitHub -- not pulling (merge by hand):', array_slice($ahead, 0, 5));
        } else {
            [$ff, $o] = $this->git(['merge', '--ff-only', 'origin/main']);
            if ($ff !== 0) {
                $this->say('STOP git: fast-forward failed:', $this->tail($o));

                return 1;
            }
            [, $in] = $this->git(['log', '--oneline', '--no-decorate', $old.'..HEAD']);
            $this->say('git: '.(count($in) ? count($in).' commit(s) in' : 'already up to date'), array_map(fn ($l) => mb_substr($l, 0, 140), array_slice($in, 0, 8)));
            if ($in) {
                [, $changed] = $this->git(['diff', '--name-only', $old, 'HEAD']);
                if (in_array('composer.lock', $changed, true)) {
                    [$c, $o] = $this->step(['composer', 'install', '--no-interaction'], 900);
                    $this->say('composer install: '.($c === 0 ? 'ok' : 'FAILED'), $c === 0 ? [] : $this->tail($o));
                }
                if (in_array('package-lock.json', $changed, true) || ! is_file(base_path('node_modules/vite/bin/vite.js'))) {
                    [$c, $o] = $this->npm(['ci']);
                    $this->say('npm ci: '.($c === 0 ? 'ok' : 'FAILED'), $c === 0 ? [] : $this->tail($o));
                }
                if (in_array('.claude/commands/wake-up.md', $changed, true) || in_array('app/Console/Commands/MuranoWakeUp.php', $changed, true)) {
                    $this->say('NOTE: the Wake-up itself changed in this pull -- read .claude/commands/wake-up.md again.');
                }
            }
        }

        // Office documents -> OneDrive, in the background (user, 2026-12-30); before the steps that can stop the run.
        $this->officeDocuments();

        // 2. KT-TOOLS from the clouds (read only) ------------------------------------------------------------
        [, $o] = $this->script('protocol_tools_sync.php', "\$toolsMode = 'pull';");
        $this->say('KT-TOOLS:', $this->tail($o, 2));

        // 3. production copy + 4. dev versions -----------------------------------------------------------------
        if (! $this->option('no-prod')) {
            [$c, $o] = $this->artisan(['murano:from-prod'], 1500);
            $this->say('production copy'.($c === 0 ? '' : ' FAILED (dev untouched)').':', $this->pick($o, [
                '/sent \d+ row/', '/dumped on the server/', '/^\s*\d+(\.\d+)? MB$/', '/imported \(/', '/new in production/',
                '/Jelaf files/', '/Jelaf login/','/Uploaded AuraSoft/', '/DONE$/i', '/Nothing to migrate/', '/Done in/', '/ERROR|FAILED|Exception/i',
            ], 25));
            if ($c !== 0) {
                return 1;
            }
            [$c, $o] = $this->script('protocol_dev_sync.php', "\$devSyncMode = 'apply';", 1800, '4G');
            $this->say('dev versions of the PCs'.($c === 0 ? '' : ' FAILED').':', $this->pick($o, [
                '/^dev sync/', '/CONFLICTS/', '/changed in BOTH/', '/inserted [1-9]|updated [1-9]/', '/skipped|not downloaded|missing/i',
                '/menu of company/', '/Fatal|ERROR|Exception/i',
            ], 30));
        }

        // 5. build ---------------------------------------------------------------------------------------------
        if (! $this->option('no-build')) {
            [$c, $o] = $this->npm(['run', 'build']);
            $this->say('build: '.($c === 0 ? 'ok' : 'FAILED'), $c === 0 ? $this->pick($o, ['/built in/']) : $this->tail($o, 12));
        }

        // 6. production code (dry run) -------------------------------------------------------------------------
        [, $o] = $this->script('protocol_prod_deploy.php', '$apply = false;', 600);
        $this->say('production code (dry run):', $this->pick($o, ['/^production/i', '/Production already/', '/commits?,/', '/pending migrations/', '/composer install/', '/conflict/i', '/ERROR/i'], 12));

        // 7. answers pages: every one missing in KT-TOOLS/Respuestas (any PC, since 2026-12-02), rebuilt from kt_logs
        [, $o] = $this->script('protocol_answers_missing.php', '', 600);
        $this->say('answers pages:', $this->pick($o, ['/answers pages rebuilt/'], 2));

        // 8. last 5 changes ------------------------------------------------------------------------------------
        $rows = DB::table('kt_logs')->orderByDesc('id')->limit(5)->get(['id', 'created_at', 'location', 'summary']);
        $this->say('last 5 changes:', $rows->map(fn ($r) => '#'.$r->id.' '.substr((string) $r->created_at, 0, 16).' '.$r->location.' -- '.mb_substr((string) $r->summary, 0, 150))->all());

        $this->line('Wake-up done in '.round(microtime(true) - $t0).' s. Full log: '.$this->logFile);

        return 0;
    }
}
