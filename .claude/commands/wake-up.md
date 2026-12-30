---
description: "Protocol Wake-up -- the start of the day on any PC: one command (`php artisan murano:wake-up`) updates git, KT-TOOLS, replaces dbmurano with production's copy, applies the other PCs' dev versions, builds and checks production's code; then a short report with the last 5 changes. Triggers on \"Jarvis, wake up\" / \"run protocol wake-up\" / \"protocolo wake-up\" / \"prepárate\" / \"buenos días\" when asked to start the day."
model: sonnet
---

Run Protocol Wake-up (user's rules, 2026-10-19 / 2026-10-20; ONE command since 2026-12-03 to save credits). Production is
only read here. Detail of every step: `docs/rules/protocols.md`.

1. Run, **in the background** (`run_in_background: true`; it takes 4-8 minutes; never poll it, wait for the notification):
   `php artisan murano:wake-up`
   It does: `hostname`; git fetch + fast-forward (stops on uncommitted changes or a history that is not on origin/main);
   `composer install` / `npm ci` only when their lock changed; on Hogwarts / Thundera the user's office documents -> OneDrive in the background
   (user, 2026-12-30; same copy as Pa Llevar, log `storage/logs/docs_backup-<date>.log`); KT-TOOLS pull from the clouds (read only);
   `murano:from-prod` (production's database, new files, Jelaf files, local migrations); the other PCs' dev versions
   (`protocol_dev_sync.php` apply, 4 GB); `npm run build`; production code dry run; every missing answers page (any PC, since 12-02) rebuilt from kt_logs;
   the last 5 kt_logs. Full output: `storage/logs/wakeup-<date>.log` -- read it ONLY if a step says FAILED / STOP.
2. If it printed **STOP** (uncommitted changes, rewritten history, failed fast-forward): show the user what it said and
   ask; never stash, reset or discard on your own.
3. If the dry run shows this PC **ahead of production**: ask (AskUserQuestion: deploy / not now). On yes:
   `php artisan tinker --execute="$apply = true; require '<repo>\database\scripts\protocol_prod_deploy.php';"`.
   "docs backup: ASK" / "destination not found": same as in `pa-llevar.md` step 5 (ask the user to map the share, never
   the password in the chat). "skipped on KTOPTIMUM_NB" is expected.
4. If it said the Wake-up itself changed in the pull: read this file again.
5. Kelsy row for the run (`protocol_kt_log.php`), then the **report in the chat** (Spanish): git, installs, production copy
   (time, size, migrations), dev versions (from which PC, conflicts), build, production code, last 5 changes (date, PC).
   Do NOT re-read CLAUDE.md (it is already loaded) nor the whole kt_logs history; the memory digest is refreshed only when
   the user asks.
Credits (2026-12-03): the user opens a new conversation (or types `/clear`) BEFORE "Jarvis, wake up"; Claude can't run
`/clear` itself, so it REMINDS: if this conversation already had earlier work (a summary of a previous session, other
requests above), the report starts with «Esta conversación ya venía cargada: la próxima vez, `/clear` antes del Wake-up.»;
and the report always ends with «Cuando pases a un trabajo distinto, `/clear` primero.»
