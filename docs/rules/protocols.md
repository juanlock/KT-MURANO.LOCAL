# Protocols, backups, KT-TOOLS, production sync, how Jarvis answers

(Moved verbatim from CLAUDE.md on 2026-12-03 to cut the cost of every message; CLAUDE.md keeps the core rules and an index.)

## Protocols: Wake-up, Pa Llevar, A Dormir, Copia BD, Kelsy (user's rules, 2026-10-19 / 2026-10-20)

Only four protocols (`.claude/commands/`), no repeated orders between them:
**Production is the only real database (user's rule, 2026-10-20).** A
developer PC's `dbmurano` is a disposable copy of production, replaced every
morning by `php artisan murano:from-prod` (~1 min: `mysqldump | gzip` on the
server over SSH, import, production's new files, local migrations). Code goes
up (git -> `protocol_prod_deploy.php`, with the user's yes); schema and the
data a feature needs go as migrations. `kt_logs` lives in production
(`database/scripts/protocol_kt_log.php`). The row-by-row
`protocol_prod_pull.php` is only for an exceptional case.
**Dev data goes up, except the companies in production (user's rule,
2026-10-26, replacing "dev data never goes up"):** `companies.is_live`
(the **"En producción" switch in the Companies list** -- also in Companies -> Edit -> Website --, superadmin/AdminSystem
only, asks first; today **Ruba** (sales), **New Era** (appointments), **Turismo Cautivo** (forms), **KcolTech** and
**ChulucanasPe** (website, 2026-11-05) and **HORDEX EIRL** (user, 2026-11-22: "Hordex, Ruba, New Era y KcolTech están
en modo producción"; migration 2026_11_22_170000)) = **production's data prevails over a developer PC's changes**: production
owns that company's data and nothing of it is ever sent from dev. Everything
else created / changed in dev since the morning's copy (`last_sync.json`,
written by `murano:from-prod`) goes up with `protocol_prod_push.php` (Pa
Llevar, after the code deploy): rows of a live company, rows hanging from one
(sale_details of a Ruba sale) and `files/company_{live}/` are skipped; a new
row whose id production already used meanwhile goes up with a **new id** and
the rows of the same run that point to it (`<name>_id`, `parent_id`,
`company_id`, a new company's `files/company_{id}/` paths) are rewritten;
both sides changed = conflict, never sent. After ids were remapped, dev no
longer matches production: `murano:from-prod` before another push (the script
refuses). A new company built in dev keeps its data this way (2026-10-26:
Turismo Cautivo and Arce were created in production with a one-off script).

- **Wake-up** (`/wake-up`, "Jarvis, wake up" / "protocolo wake-up") -- the
  start of the day on any PC: git pull (+ composer / npm ci only when
  needed), `php artisan murano:from-prod` (it also brings the AuraSoft reports the server's 22:00 sync keeps in
  `storage/app/jelaf/archive` into `KT-TOOLS/files/Turismo Cautivo (1025)/JELAF_INTEGRACION`, `protocol_prod_jelaf.php`, read only; 2026-12-02;
  2026-12-09: Pa Llevar runs it too, and it copies those files straight to OneDrive + Google Drive, ADD ONLY -- the one
  exception to "only a push changes the clouds"; automatic folders end in `--AUTOMATICO`, `JelafSync::AUTO`; each report folder holds only `Bajados por Juan` (by hand /
  uploaded) and `Bajados por Jarvis--AUTOMATICO` (Murano's downloads) -- `JelafSync::organizeArchive()` keeps it so; the same script copies the Jelaf login `~/murano_deploy/.env.jelaf` from the
  server to the PC's git-ignored `.env.jelaf`, 2026-12-04: change the Jelaf password ONLY on the server, every PC gets it at its next Wake-up), `npm run build`, an offer to deploy
  this PC's newer code (the user's yes), this file and the `kt_logs` history
  reloaded (memory digest), and a summary **in the chat** with the **last 5
  changes** (date and origin). "Preparate" / "buenos días, prepárate" mean
  Wake-up.
- **Pa Llevar** -- the end of the day: manual (only when asked), build, Kelsy,
  a local backup tagged `pallevar`, README, commit, push, then **the code is
  deployed to production without asking** (user's rule, 2026-10-25: "pa
  llevar" is the yes), **then the dev data** (`protocol_prod_push.php`, never
  the live companies; 2026-10-26). **No protocol ever shuts the PC down**
  (user's rule, 2026-11-03, replacing 2026-10-25's automatic shutdown): only
  when the user asks for it at that moment (`shutdown /s /t 120`, cancel with
  `shutdown /a`). Not ready for production: A Dormir.
- **A Dormir** (`/a-dormir`, "Jarvis, a dormir", 2026-10-20) -- the end of the
  day WITHOUT touching production, for work not ready / not tested yet: local
  dev backup tagged `adormir` (PC folder + a copy in the root of
  `KT-TOOLS/database/`, the root's older copy moved to its PC folder), a
  production backup (`php artisan murano:prod-backup` ->
  `<archive>/HOSTINGER/hostinger-<date>_<time>-<PC>-a-dormir.zip`,
  git-ignored: customer data), Kelsy, README (block marked "not in production
  yet"), commit, push. No deploy, no migrations or data to production.
**Dev work is never lost between dev PCs (user's rule, 2026-11-20: "lo que yo haga en Optimum, Hogwarts, Thundera (dev)
siempre debe sincronizarse con la última versión... no tocar producción a menos que te lo pida"):** A Dormir and Pa Llevar
save the PC's dev version (`protocol_dev_sync.php` `save`: `<archive>/dev_sync/<PC>.json` -> that day's local backup + the
PC's morning sync record; Pa Llevar marks it "already in production except the live companies"); every Wake-up, after
`murano:from-prod`, applies on top the latest version of each PC that no other version already contains (`apply`: the
backup into a scratch database `dbmurano_devsync`, then `protocol_prod_push.php` dev -> dev, live companies included,
same id when free else a new one, conflicts reported and production's value kept; files from the Drive mirror). So a
live company's dev data (KcolTech's project, a test) and an A Dormir day reach every PC; production still gets only what
Pa Llevar sends (never a live company) or what the user asks for. Each PC's morning record is its own file
(`BackupPaths::lastSync()`: `<archive>/production/last_sync_<PC>.json`; the old shared `last_sync.json` let one PC's
Wake-up move another PC's push time). Never carried: Email Office tables, audit / login history, sessions.
- **Copia BD** -- a database copy on demand, tagged `copiabd`.
- **Restaura BD Dev** (`/restaura-bd-dev`, 2026-10-25) -- shows the latest
  backup (`php artisan murano:restore-dev --list`) and asks whether to restore
  THIS PC's dev database from it (or another); the current one is backed up
  first (tag `prerestore`); local migrations run after. Never production. The
  usual way to align a PC stays Wake-up (copy of production).
- **Kelsy** -- the `kt_logs` logging rules; rows are written to production.
- **Preparación** (`/preparacion`, "protocolo preparación", user's rule 2026-12-01) -- before a meeting: static link check
  (`protocol_link_check.cjs`: menu entries without their `MIGRATED_ROUTES` row land on the dashboard), build, then a live
  check per login (`protocol_panel_check.php` + `.cjs`: every menu option and board tab -- broken / not available / JS or
  API errors / empty tables). A new menu entry `to: '/app/...'` ALWAYS gets its `MIGRATED_ROUTES` row.
**The SPA tells the browser never to translate (2026-12-01):** `next.blade.php` / `portal.blade.php` carry the real `lang`,
`translate="no"` and `<meta name="google" content="notranslate">` -- with `lang="en"` Chrome "translated" Murano's Spanish
on Mayte's browser ("Empleados" -> "Empalados").
Every protocol starts by running `hostname` (never asks the user): the PC name
for file names and the Kelsy location (`KT-THUNDERA` -> Thundera,
`KTOPTIMUM_NB` -> Optimum, `KT-HOGWARTS` -> Hogwarts, any other -> Home).
**`<archive>` = the backup archive OUTSIDE the repo (user's rule, 2026-10-27):
`G:\My Drive\Bck_WEBSITE-LOCAL\KT-MURANO\Versions\database` (Google Drive, same
path on every developer PC; `.env` `BACKUP_ARCHIVE_DIR` overrides it;
`App\Support\BackupPaths`; without Drive it falls back to `KT-TOOLS/database/`).**
Its subfolders: `<PC name>/`, `production/` (production backups,
`from_prod_latest.zip`, `last_sync.json`), `HOSTINGER/`. **No backup, dump,
`.env` or customer document is ever in git** (2026-10-27; `.gitignore`, no Git
LFS any more): the copy of the latest backup in `KT-TOOLS/database/` and the
`KT-TOOLS/SQL/` copies stay on this PC's disk only.
Every database backup is compressed and phpMyAdmin-ready
(`database/scripts/protocol_sql_clean.php`): local ones in
**`<archive>/<PC name>/dbmurano_<date>_<time>_<wakeup|pallevar|copiabd>.zip`**
(+ `_office_emails_1/_2/_3`), production ones in `<archive>/production/`
(git-ignored), made before anything is written to production. Every local
backup also tidies `KT-TOOLS/database/` (a stray backup goes to its PC's folder in `<archive>`)
and leaves a **copy of the latest backup in its root**
(`dbmurano_<date>_<PC>_<time>_<tag>...zip`, only the latest one;
`protocol_backup_tidy.php`; user's rule, 2026-10-19).
**KT-TOOLS outside git goes through Google Drive (user's rule, 2026-11-04):** photos and material for a company
(e.g. `KT-TOOLS/files/Turismo Cautivo (1025)`, moved there by the user on 2026-11-18; since 2026-12-21 one folder per company named `<Company> (<id>)`, map and rules in `KT-TOOLS/files/00 LEEME.txt`; `Turismo Cautivo (1025)` (its JELAF_INTEGRACION and puente: `JelafSync::archiveDir`, `protocol_prod_jelaf.php`, `transport:jelaf-bridge-key`), `countries.xlsx`, `uscities.xlsx` and `COA-usa2026.csv` keep their names -- code reads them) don't depend on one PC: `database/scripts/protocol_tools_sync.php` syncs them both ways with
the clouds (push / pull, see "KT-TOOLS in the clouds" below). Wake-up, Pa Llevar and A Dormir run it. **Everything in KT-TOOLS reaches
every PC (user's rule, 2026-11-15):** what git doesn't carry travels through Drive -- backups (`database`, `SQL`), `Temp`,
`.env_modelo` and reports with customer data included (only `desktop.ini` left out); GitHub still never gets backups / `.env`
(2026-10-27) nor files over 100 MB. The backup tidy removes an old root copy in `KT-TOOLS/database` on the PC only.
**Never wait on a slow backup step (user's rule, 2026-11-18: "déjalos pendiente y pasa a la siguiente"):** the backup
before a production write is still made first, but ON the server (`ProdDump::serverBackup`, mysqldump | gzip into
`murano_deploy/backups_pending/`, ~6 s); bringing it into `<archive>/production/` (download, clean, zip -- 12 min when Drive
is busy) is left pending in `storage/app/prod_backups_pending.json` for the next Pa Llevar / A Dormir
(`protocol_prod_backup_pending.php`, run in the background). Any other backup step that drags: background it, go on, and
report it as pending.
**`KT-TOOLS\files\<company>\` is the repository of each company's material (user's rule, 2026-11-18):** PDFs, Excel templates,
screenshots, zips, flyers, manuals and the scripts that build them -- never the Desktop or Downloads (they don't sync between
PCs) and never a company folder in the root of KT-TOOLS (the user moved turismo, ARCE and kcoltech into `files\`; the old root
turismo, ARCE and kcoltech copies were deleted locally and on Drive with the user's yes). Then the KT-TOOLS sync.
**KT-TOOLS in the clouds, like git (user's rules, 2026-11-18):** two copies hold the latest pushed KT-TOOLS -- Google Drive
`G:\My Drive\Bck_WEBSITE-LOCAL\KT-MURANO\Versions\KT-TOOLS` and OneDrive `D:\NetLock\OneDrive\A_WEBSITES-LOCAL\KT-MURANO.LOCAL\KT-TOOLS`
(same paths on Thundera and Optimum; `.env` `KT_TOOLS_ONEDRIVE` overrides). **Push = the LAST step of Pa Llevar and A Dormir**
(`$toolsMode = 'push'`): both clouds become exactly this PC's `D:\WEBSITES-LOCAL\KT-MURANO.LOCAL\KT-TOOLS` (a folder created or a
file deleted here is created / deleted there) and get a `_sync.json` receipt (PC, time, file list). **Pull = Wake-up**
(`$toolsMode = 'pull'`): it **never writes or deletes in a cloud**; it compares both, takes the newest complete push and makes
this PC equal to it (files changed here after the last sync are kept). A cloud client may still be downloading another PC's push
when Wake-up runs: a half-downloaded cloud looks like missing files -- the pull waits, falls back to the other cloud or changes
nothing; never conclude files were deleted. (2026-11-18 night: Optimum's runs had deleted on Drive the old root turismo / ARCE /
kcoltech folders and old backup copies, and Drive showed a duplicate `KT-TOOLS (1)` -- the reason for this rule.)
**Ask before leaving anything out of git or the sync** (user, 2026-11-15: "pregúntame, no tomes decisiones").
**KT-TOOLS is never in git (user's rule, 2026-11-17):** `.gitignore` has `/KT-TOOLS/` and its 117 tracked files (logos, flyer,
manuals, reports, ARCE, files...) were removed from the index (kept on disk, uploaded to Drive first). The whole folder
travels ONLY through Drive (`protocol_tools_sync.php`, which no longer needs git's list). A PC that pulls that commit
loses those files from its disk and the Wake-up sync brings them back from Drive. Scripts that live there (Manual
export, flyer build, `history_rewrite_map.txt`) are run from the PC's copy. Old commits still hold them (no history rewrite).
**No HTML reports from the protocols (user's rule, 2026-10-19, to save
resources):** Wake-up and Pa Llevar report in the chat only. `KT-TOOLS/Report/`
keeps the reports already made (never deleted); a report file is written only
when the user asks for one ("report for the last N requests").

**How Jarvis answers in the chat (user's rule, 2026-12-01, every PC):** the user reads the REPORT, not the tool calls
("no me sirve y no logro ver rápidamente la respuesta"). So: (1) all the work and the bookkeeping (kt_logs row, answers
file, memory) happens BEFORE the answer -- the answer is always the LAST thing in the turn, with no tool call and no
"Registrado en kt_logs" line after it; (2) almost no text between tool calls; (3) the answer is self-contained (the user may
read only it). Every answer is also in `KT-TOOLS/Respuestas/respuestas-<date>-<PC>.html` + `.md` -- ONE PER DAY AND PC, with
what the user asked in full and the answer (`database/scripts/protocol_answers_file.php`, rewritten by every kt_logs row
(`protocol_kt_log.php`), Wake-up and Pa Llevar; user, 2026-12-02; dark page, one answer under the other, reloads every 15 s) and, in production, in
Settings -> KT-Log -> "Respuestas (en vivo)". Wake-up rebuilds from kt_logs every page missing in KT-TOOLS/Respuestas, any PC, since 2026-12-02 (`protocol_answers_missing.php`; user, 2026-12-21): a KT-TOOLS pull mirrors the last push and drops the pages of PCs that had not pushed.

**Secondary hosting (DreamHost, https://muranotech.com, user 2026-11-27 / 2026-12-06):** a standby copy that pulls
Hostinger's code, files and database by itself every hour (cron `15 * * * *`, `~/murano_sync/hourly.sh`); no PC is
needed for it. A manual run = SSH with the keys in `.env.secondary-ssh` (git-ignored) and `bash ~/murano_sync/hourly.sh`.
Failover to it is done by the user in Cloudflare.

**PHP versions (checked 2026-12-08):** Hostinger (production) PHP 8.3.37 (LiteSpeed). DreamHost: the website runs
**PHP 8.4** (`php84.cgi`), the shell `php` is 8.2.36, but hourly.sh / nightly.sh run **8.4** (`export PATH=/usr/local/php84/bin:$PATH`, 2026-12-08, backups `*.bak-2026-12-08`); packages need 8.2+
(`vendor/composer/platform_check.php`). Dev PCs: XAMPP updated to its PHP 8.4 build (2026-12-08; WAMP tried and dropped: errors, many VC++ packages). Guide: `D:/WEBSISTE-DATA/MariaBck/xampp-config/LEEME-XAMPP-8.4.txt`.
**PHP 8.4 test (2026-12-08, DreamHost, read only):** 2,422 files lint clean, Laravel boots, 2,821 routes, 30 scheduled
tasks; every GET API route without parameters (735) called as SuperAdmin gave the SAME result in 8.4 and 8.2 (0
deprecations) -> moving Hostinger and the dev PCs to 8.4 is safe. Hostinger's version is changed by the user in hPanel. **Done 2026-12-08:** Hostinger web 8.4.28 (hPanel); its console `php` stays 8.3.37 -> the deploy (`protocol_prod_deploy.php` $sh) puts `/opt/alt/php84/usr/bin` first on PATH; Thundera XAMPP 8.4.28 (old one in `D:/sources/xampp_bck`).

**Access files are NOT kept on the PCs (user, 2026-12-06):** `.env.production-db`, `.env.production-ssh`,
`.env.secondary-ssh`, `.env.secondary-db` and `.env.jelaf` live in `KT-TOOLS\pwdjarv.rar` (travels with KT-TOOLS),
password-protected -- only the user has the password. Before Wake-up, Pa Llevar, a deploy, a Jelaf sync or a DreamHost
run, check they exist; if not, ask the user to extract the .rar into the repo root and wait. Never guess, print or store
the password. Without them, kt_logs rows go to the local database and go up with the next `murano:from-prod`.


## Session Protocols (ported from KT-BILLING.LOCAL)

The `kt_log` module migration (see above) included porting these Claude Code
slash-command protocols from billing into this repo, adapted for `dbmurano`
and this repo's own `kt_logs` migration (`database/migrations/2026_09_22_120000_create_kt_logs_table.php`,
model `app/Models/KtLog.php`). Definitions live in `.claude/commands/`:

- **Kelsy** (`/kelsy`, or "Claude/Jarvis, run protocol Kelsy") — append this
  conversation's activity to `kt_logs`.
  **Standing rule (user's request, 2026-09-30): log every request right away.**
  As soon as a request is finished -- code change, question, check, anything
  -- append its `kt_logs` row immediately (same column rules as Kelsy,
  including the verbatim closing message in `done`), without waiting for
  Kelsy / Pa Llevar to be invoked and without asking first. Those protocols
  then only have to catch up anything that slipped through. Location comes
  from the machine (`KT-THUNDERA` -> Thundera, `KTOPTIMUM_NB` -> Optimum,
  `KT-HOGWARTS` -> Hogwarts, other -> Home); ask only if
  it's genuinely unclear. **Rows go to production** (2026-10-20):
  `$ktLog = [...]; require 'database/scripts/protocol_kt_log.php'` (local
  only when production is unreachable; `murano:from-prod` sends those up).
- **Wake-up** (`/wake-up`, "Jarvis, wake up" / "protocolo wake-up"; also what
  "preparate" means now) — the start of the day on any PC (user's rules,
  2026-10-19 / 2026-10-20). Steps: git pull (GitHub Desktop's last fetch
  without credentials; composer / npm ci only when needed) ->
  `php artisan murano:from-prod` (this PC's missing `kt_logs` up, production
  dumped on the server + gzip, downloaded, local tables dropped and the dump
  imported, production's new files, local `migrate`, `optimize:clear`; if the
  dump fails dev is untouched; `--backup` = local backup first, only when
  asked) -> `npm run build` -> production code: dry run of
  `protocol_prod_deploy.php`, deploy **only with the user's yes** (git bundle
  -> fast-forward in `public_html`, this PC's `public/js`, composer when
  needed, migrations, production `.env` kept, maintenance page only during the
  change, `$rollback` undoes the code) -> CLAUDE.md + `kt_logs` history
  reloaded (memory digest), Kelsy catch-up -> summary in the chat (no HTML
  report), with the last 5 changes (date + origin).
  **Production owns the live companies' data (`companies.is_live`); every dev
  database change a feature needs -- schema, permissions, settings,
  translations, menus -- is a migration, safe to run twice, by name not by
  id; other dev data goes up with `protocol_prod_push.php` (see the top).** Production is backed up
  before every write (`<archive>/production/`, git-ignored, compressed,
  phpMyAdmin-ready); if the backup fails nothing is written. No Git LFS since
  2026-10-27 (backups live in Google Drive). Production access
  lives ONLY in `.env.production-db` / `.env.production-ssh` (per machine,
  git-ignored) -- never in `.env`, this file, README, kt_logs, reports or
  commits.
- **Pa Llevar** (`/pa-llevar`, "Jarvis, run protocolo pa llevar") — the end of
  the day: Wake-up's production code step (since 2026-10-25 deployed WITHOUT
  asking, after the commit / push; then the dev data, never the live
  companies' (2026-10-26); the PC is never shut down by a protocol,
  2026-11-03), the user manual (only when asked; in-app EN + ES, overview HTML + PDF),
  `npm run build`, Kelsy (no HTML daily report), a local backup tagged
  `pallevar` (+ copies to `KT-TOOLS/SQL/backup db.zip` and `backup db office
  emails 1/2/3.zip` for the external backup program), `README.md` (Latest
  changes, last 5 kept, plus every section the work changed), commit with a
  summary subject and a detailed description, push (never force-push; without
  CLI credentials the user pushes from GitHub Desktop).
- **Copia BD** (`/copia-bd`, "Jarvis, run protocolo copia bd") — a database
  copy on demand, tagged `copiabd`. Same script as Wake-up's / Pa Llevar's
  backups (`database/scripts/protocol_copia_bd.php`, `$backupTag`):
  `<archive>/<PC name>/dbmurano_<date>_<time>_<tag>.zip` (every table
  except the Email Office ones) + `..._<tag>_office_emails_1/_2/_3.zip`
  (`office_emails` in three parts of about the same size; file 1 has the
  tables' structure, file 3 the triggers). Restore = unzip all, import the main
  one, then office_emails 1, 2, 3 in order. Every backup is phpMyAdmin-ready
  (imports as-is into any selected database, e.g. Hostinger): all CREATE TABLE
  first, then data, then triggers; no CREATE DATABASE / USE / LOCK TABLES /
  DEFINER / MariaDB sandbox line; portable utf8mb4_unicode_ci collations
  (`protocol_sql_clean.php`). Not in git: the copies travel to every PC through
  Google Drive (`<archive>`). Billing's originals stay untouched (billing is read-only, per the Hard Rules
below) — these are Murano's own copies, kept in sync manually if the protocol
logic evolves.



## Appendix: the step-by-step Wake-up and Pa Llevar (before 2026-12-03's one-command versions)

murano:wake-up / murano:pa-llevar run these steps; kept here as the reference for what each step means.

### Wake-up

Run Protocol Wake-up (user's rules, 2026-10-19 / 2026-10-20). In this order. Stop and report if a step fails; never skip ahead silently.

**The model (user's rule, 2026-10-20): production is the only real database.** A developer PC's `dbmurano` is a copy of production, replaced every morning. Code goes up (git -> `protocol_prod_deploy.php`; schema and the data a feature needs -- permissions, settings, translations, menus -- as migrations, safe to run twice, by name not by id). Data comes down. Dev data goes up with Pa Llevar (`protocol_prod_push.php`, user's rule 2026-10-26), never for the **companies in production** (`companies.is_live`: Ruba, New Era, Turismo Cautivo...); what was not sent is gone the next morning. `kt_logs` lives in production (Kelsy writes there).

Needs on this PC (per machine, git-ignored -- never ask for passwords, never print them): `.env.production-db` and `.env.production-ssh`. Without them, steps 2 and 4 are skipped with a note.

0. **Which PC** -- run `hostname` (don't ask the user): the PC name for the report / backup names, and the Kelsy location (`KT-THUNDERA` -> Thundera, `KTOPTIMUM_NB` -> Optimum, `KT-HOGWARTS` -> Hogwarts, any other -> Home).

1. **Update this PC from git.**
   - Git: `git` on PATH, else the newest `%LOCALAPPDATA%\GitHubDesktop\app-*\resources\app\git\cmd\git.exe`.
   - `git status --short`: uncommitted changes (other than generated / ignored output) -> list them and ask before pulling. Never stash, reset or discard on your own.
   - **History rewritten on 2026-10-27** (public/files removed from every commit): fetch first; if this PC's HEAD is NOT an ancestor of `origin/<branch>` and `KT-TOOLS/history_rewrite_map.txt` (or the fetched copy, `git show origin/<branch>:KT-TOOLS/history_rewrite_map.txt`) lists this PC's HEAD as an old commit, **never pull / merge**: with a clean tree, `git reset --mixed origin/<branch>` (NEVER `--hard`: it would delete public/files from the disk), then `git reflog expire --expire=now --all` and `git gc --prune=now`. Uncommitted work: stop and ask.
   - Note `git rev-parse HEAD`, then `git pull --no-rebase origin <branch>`. Without GitHub credentials ("could not read Username"): `git merge --ff-only origin/<branch>` (what GitHub Desktop last fetched) and tell the user the `.git/FETCH_HEAD` time -- "Fetch origin" in GitHub Desktop if it looks old. Real conflicts: stop and ask. Never force anything.
   - Report what came in: `git log --oneline <old>..HEAD`, `git diff --stat <old> HEAD` (or "already up to date").
   - `composer.lock` changed -> `composer install`. `package-lock.json` changed, or no `node_modules/vite/bin/vite.js` -> `npm ci` (EPERM on a `.node` file = a stale `vite build --watch` / `npm run dev` holds it: say which node process, stop it, retry).

1b. **KT-TOOLS from the clouds -- READ ONLY** (user's rule, 2026-11-18: a Wake-up never writes or deletes in Google Drive / OneDrive) -- `php artisan tinker --execute="$toolsMode = 'pull'; require '<repo>\database\scripts\protocol_tools_sync.php';"` (absolute path): it compares Google Drive (`G:\My Drive\Bck_WEBSITE-LOCAL\KT-MURANO\Versions\KT-TOOLS`) and OneDrive (`D:\NetLock\OneDrive\A_WEBSITES-LOCAL\KT-MURANO.LOCAL\KT-TOOLS`), takes the one with the newest complete push (`_sync.json`; it waits while a cloud is still downloading another PC's push, and changes nothing if none is complete) and makes this PC's `KT-TOOLS` equal to it; local files changed after this PC's last sync are kept and reported. A half-downloaded cloud is never a deletion. Report the counts; without Drive it says so and goes on.

2. **Copy production to this PC** -- `php artisan murano:from-prod` (`app/Console/Commands/MuranoFromProd.php`, ~1 minute; long timeout):
   - this PC's `kt_logs` rows production lacks go up first (insert-only, matched by location + summary);
   - `mysqldump | gzip` on the server, downloaded over SFTP (fallback: remote MySQL, ~7 min); if the dump fails the local database is untouched;
   - every local table dropped, the dump imported (copy kept: `<archive>/production/from_prod_latest.zip`, git-ignored);
   - production's new files into `public/files` (`protocol_prod_files.php`);
   - `migrate --force` (this PC's migrations production doesn't have yet -- list them), `optimize:clear`.
   `--backup` makes a local backup first (tag `wakeup`) -- only when the user asks, or when this PC holds something not yet in production that must not be lost (ask first).

2b. **The other dev PCs' work on top** (user's rule, 2026-11-20: what is done in dev on Optimum, Hogwarts or Thundera always reaches the latest version, never lost; production untouched) -- `php artisan tinker --execute="$devSyncMode = 'apply'; require '<repo>\database\scripts\protocol_dev_sync.php';"` (absolute path, long timeout): the latest dev version each PC saved with A Dormir / Pa Llevar (`<archive>/dev_sync/<PC>.json`, this PC's own included) that no other version already contains is imported into a scratch database and its dev changes go on top of this morning's copy (`protocol_prod_push.php` rules dev -> dev: same id when free, else a new id; both sides changed = conflict, production's value kept and reported); files from the Drive mirror. A backup not yet downloaded by Drive is skipped and said so. Report what came from each PC and any conflict.

3. **Build** -- `npm run build` (`public/js` is not in git; long timeout).

4. **Production code** -- `$apply = false; require '<repo>\database\scripts\protocol_prod_deploy.php';` (dry run): production's commit vs this PC's HEAD, pending migrations. If this PC is ahead, show what would go up and ask (AskUserQuestion: deploy / not now). On yes: `$apply = true` (production backup before migrations, production `.env` kept, maintenance page only during the change, this PC's `public/js` swapped in, `/login` checked). Undo: `$rollback = true`. If Claude Code's permission check blocks a production write, don't work around it: tell the user and leave it pending.

5. **Reload the rules and the history.**
   - Re-read `CLAUDE.md` (it came with step 1) -- its rules apply to the rest of the session.
   - History: `require '<repo>\database\scripts\protocol_preparate_history.php';` (one line per `kt_logs` row -- after step 2 that is production's, i.e. every PC's); read the full rows of anything related to today's work before touching it. Refresh the memory digest `reference_project_activity_digest.md` (overwrite, not append) with the history in narrative form plus "Recurring patterns".
   - Kelsy catch-up: requests of this conversation not yet in `kt_logs` get their row (`.claude/commands/kelsy.md`).
   - **Answers pages** (user's rule, 2026-12-02: one per day and PC): `php artisan tinker --execute="require '<repo>\database\scripts\protocol_answers_file.php';"`
     writes today's `KT-TOOLS/Respuestas/respuestas-<date>-<PC>.html` (+ `.md`) for THIS PC -- what the user asked, in full, and
     the answer, newest first (every kt_logs row rewrites it too). Yesterday's of this PC, if it is not there yet: same with
     `$answersDate = '<yesterday>';`. The other PCs' pages arrive with the KT-TOOLS pull.

6. **Report -- in the chat only** (no HTML file): git, installs, the production copy (time, size, migrations run locally, files), build, production code status (deployed / pending), and the last 5 changes from `kt_logs` (date, PC, one line each).

Why this exists: the user works on Murano from several PCs and production (Hostinger) has customers adding data every day. One phrase each morning leaves the PC current with git and with production's data, and reminded of the rules and of what changed last. The row-by-row scripts (`protocol_prod_pull.php` / `protocol_prod_push.php`) are no longer part of the day -- only for an exceptional case.

### Pa Llevar

Run Protocol Pa Llevar ("to go") -- the end-of-day counterpart of Wake-up (`.claude/commands/wake-up.md`; user's rule, 2026-10-19). In this order. Stop and report if a step fails; never skip ahead silently.

0. **Which PC** -- run `hostname` (don't ask the user): the PC name for the backup names, and the Kelsy location (`KT-THUNDERA` -> Thundera, `KTOPTIMUM_NB` -> Optimum, `KT-HOGWARTS` -> Hogwarts, any other -> Home). Work not ready for production yet: use **A Dormir** instead (`.claude/commands/a-dormir.md`).

1. **Production code -- deployed WITHOUT asking** (user's rule, 2026-10-25: saying "pa llevar" IS the yes; work not ready for production goes through A Dormir instead). Runs after this protocol's commit and push (steps 7-8: the deploy needs everything committed): dry run of `protocol_prod_deploy.php` (show what goes up: commits, migrations, composer), then `$apply = true` right away -- production backup first (if it fails, nothing is deployed and the protocol stops), production `.env` kept, maintenance page only during the change, `/login` checked (200). A failed deploy: `$rollback = true`, stop and report. What a feature needs (schema, permissions, settings, translations, menus) still travels as a migration. If Claude Code's permission check blocks the production write, don't work around it: report it as pending. Note deployed / pending for the report.

1b. **Dev data -- after the deploy, WITHOUT asking** (user's rule, 2026-10-26, replacing "no data goes up"): `php artisan tinker --execute="$apply = false; require '<repo>\database\scripts\protocol_prod_push.php';"` (dry run: what dev created / changed since the morning's `murano:from-prod`, the **companies in production** it skips -- `companies.is_live`, read from production: Ruba, New Era, Turismo Cautivo... --, rows that will get a new id, conflicts), then `$apply = true` (production backup first, one transaction). Never sent: anything of a live company, conflicts (both sides changed -- list them in the report). "No production pull recorded" (no `last_sync.json`, i.e. no `murano:from-prod` on this PC today): skip with a note. "The last push gave new ids": `murano:from-prod` is needed first -- skip with a note. Then, if rows got a new id, `php artisan murano:from-prod` so dev matches production again (after the local backup of step 5).

2. **User manual -- ONLY when the user asks for it in this session** (user's rule, 2026-10-24; otherwise skip this step and say "manual: not requested"). When asked: for every `kt_logs` request of the session (and any not yet logged) that created or changed a **module, form, screen, button, role, permission or company module switch**:
   - **In-app manual** -- `resources/src/manual/manual.js`: that module's entry, **English AND Spanish** (`{ en, es }` side by side). A new module = a new entry (`module` switch key from `config/modules.js`, `perms`, screen `paths`); a new form / button / step = a new or changed section. Bump `MANUAL_UPDATED`.
   - **Overview manual** -- `KT-TOOLS/Manual/murano_user_manual.html` when a role, a role's home page / permissions, a company's modules or a guide's steps changed; then `node KT-TOOLS/Manual/export_pdf.cjs`; update its "Updated" date (and the published page, if it has one).
   - Nothing to do when the session only answered questions or changed data.

3. **Build check** -- `npm run build`. A broken build is never committed: stop and report.

4. **Kelsy** -- every request of this conversation not yet in `kt_logs` (`.claude/commands/kelsy.md`: verbatim request, verbatim closing message in `done`). No HTML daily report any more (user's rule, 2026-10-19, to save resources): the day's requests go in the commit body and the chat summary.

5. **Back up the local database** (it is this morning's copy of production + today's migrations; feeds the external backup program): `php artisan tinker --execute="$backupTag = 'pallevar'; require '<repo>\database\scripts\protocol_copia_bd.php';"` -> `<archive>/<PC name>/dbmurano_<date>_<time>_pallevar.zip` + `..._pallevar_office_emails_1/_2/_3.zip` (compressed, phpMyAdmin-ready). Then copy the four zips over the fixed-name files the external backup program picks up: main -> `KT-TOOLS/SQL/backup db.zip`, `_office_emails_N` -> `KT-TOOLS/SQL/backup db office emails N.zip` (N = 1..3). Then **copy `public/files` to Google Drive** (user's rule, 2026-10-27: the files are no longer in git): `php artisan tinker --execute="require '<repo>\database\scripts\protocol_files_mirror.php';"` -> `G:\My Drive\Bck_WEBSITE-LOCAL\KT-MURANO\Versions\files` (new / newer files only, never deletes).
   **Office documents** (user's rule, 2026-12-22; the office PC has no OneDrive or other cloud client): after the KT-TOOLS push, `protocol_docs_backup.php` copies `\\10.1.10.6\Users\juanlock\{Desktop, Documents, Pictures, Downloads, Broker Installs}` -> `D:\NetLock\OneDrive\Docs_Work\HTD LLc\{Desktop, Documents, Pictures, Download, Broker Installs}` (Broker Installs added 2026-12-24, ~8.7 GB the first time) (robocopy /E /XO /XJ: new / newer only, never deletes; per-PC overrides `DOCS_BACKUP_SOURCE` / `DOCS_BACKUP_DEST` in `.env`). Only KT-HOGWARTS and KT-THUNDERA run it (user, 2026-12-22: KTOPTIMUM_NB is never on the office network; the script prints "skipped" there). KT-HOGWARTS already has the share mapped with its credentials; on a PC where it is not reachable (KT-THUNDERA, first time) the script prints "docs backup: ASK" and Jarvis asks the user to map it (Explorer, "Remember"; never the password in the chat), then runs the script again. It runs in the background (log `storage/logs/docs_backup-<date>.log`), never waited for; and Pa Llevar no longer ends with `murano:from-prod` (user, 2026-12-22, Pa Llevar took 23 min): the next Wake-up brings production's copy.

5a. **Pending production backups** (user's rule, 2026-11-18) -- `php artisan tinker --execute="require '<repo>\database\scripts\protocol_prod_backup_pending.php';"` **in the background** (never waited for): the backups made on the server before the day's writes (`murano_deploy/backups_pending/`) are downloaded, made phpMyAdmin-ready and zipped into `<archive>/production/`; a failed one stays pending. Report the count when it finishes, or "still running".


6. **README** -- `README.md` (the page GitHub shows), from the `kt_logs` rows being committed:
   - **"Latest changes"**: a `### <YYYY-MM-DD> (<location>)` block at the top (extend today's if it exists): one bullet per change the user would notice, with a short line of detail (where it is, what it does, who can use it), the user's language, no file names; then `Setup: php artisan migrate` / `npm run build` / `composer install` when needed. Keep the **last 5 blocks**.
   - Every other section the work changed: Modules, Key rules (mirror CLAUDE.md briefly), Project layout, Session protocols, Getting started.
   - Never secrets, passwords, server addresses with credentials, real people's emails or customer data.

7. **Commit** -- git on PATH or GitHub Desktop's bundled git. `git status`; stage the work (`git add -A`) but never `.env`, `.env.production-db`, `.env.production-ssh`, credentials / keys, `storage/` runtime files, `vendor/`, `node_modules/` (leave out and mention). Leave out stray files this session didn't create (mention them); files the app generated in `public/files/company_*` travel with the commit. Warn before staging any file over 50 MB.
   - **Subject** (<= 72 chars): `pa llevar <YYYY-MM-DD>: <the 2-4 main changes>`.
   - **Body**: an overview paragraph; one bullet per `kt_logs` row since the last commit (`created_at` later than `git log -1 --format=%cI`) -- `#<id> <category>: <summary>` with indented lines from its `changes_detail`; "Migrations"; "Setup on other machines"; the production sync (came down / went up / pending); `Backup: <archive>/<PC>/<file>.zip (<size>) + office_emails 1/2/3 (<sizes>), copied to KT-TOOLS/SQL`; what was left out.
   - Write it to a temp file, `git commit -F <file>`. Never `--no-verify`, never amend.

8. **Push** -- `git push` to `origin`. Rejected because the remote is ahead: `git pull --no-rebase`, resolve only trivial conflicts (ask for anything real), push again. **Never force-push.** **Claude pushes by SSH, never the user by hand** (user's rule, 2026-11-17): each PC has its own key `~/.ssh/id_ed25519_github` (no passphrase, added once in GitHub -> Settings -> SSH keys) and this clone's `.git/config` has `remote.origin.pushurl = git@github.com:juanlock/KT-MURANO.LOCAL.git` + `core.sshCommand = C:/Windows/System32/OpenSSH/ssh.exe -i <key> -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new`. A PC without them ("could not read Username" / "Permission denied (publickey)"): create the key (`ssh-keygen -t ed25519 -N "" -C murano-<PC> -f ~/.ssh/id_ed25519_github`), set both config values, show the user the public key to paste in GitHub, and push once it's there. Never ask for a password or token.

9. **Deploy** -- step 1, then the dev data, step 1b (now that everything is committed and pushed).

9a. **This PC's dev version for the other PCs** (user's rule, 2026-11-20: dev work is never lost between PCs) -- `php artisan tinker --execute="$devSyncMode = 'save'; $pushedToProd = true; require '<repo>\database\scripts\protocol_dev_sync.php';"` (`$pushedToProd = false` when step 1b failed or was blocked): `<archive>/dev_sync/<PC>.json` points to step 5's backup; the other PCs' Wake-up applies the live companies' dev rows from it (the rest is already in production).

9b. **KT-TOOLS to the clouds -- the LAST step** (user's rule, 2026-11-18): `php artisan tinker --execute="$toolsMode = 'push'; require '<repo>\database\scripts\protocol_tools_sync.php';"` (absolute path): Google Drive (`G:\My Drive\Bck_WEBSITE-LOCAL\KT-MURANO\Versions\KT-TOOLS`) and OneDrive (`D:\NetLock\OneDrive\A_WEBSITES-LOCAL\KT-MURANO.LOCAL\KT-TOOLS`) become exactly `D:\WEBSITES-LOCAL\KT-MURANO.LOCAL\KT-TOOLS` (new / changed up, deleted here = deleted there) and get a `_sync.json` receipt the next Wake-up reads. The only moment the clouds change. Report the counts per cloud.

9c. **Answers page of the day** (user's rule, 2026-12-02) -- BEFORE 9b, so it travels with KT-TOOLS: after this protocol's
own kt_logs row, `php artisan tinker --execute="require '<repo>\database\scripts\protocol_answers_file.php';"` ->
`KT-TOOLS/Respuestas/respuestas-<date>-<PC>.html` (+ `.md`): every request of the day on this PC, what the user asked in full
and the answer word for word. One file per day and PC.

10. **Report** to the user: production sync, manual entries changed, build, kt_logs rows added, backup file + size, commit hash + subject, push result, and anything left out and why. Write the same summary into this protocol's `kt_logs` row (Kelsy), so it can be read tomorrow even if the chat closes.

11. **Never shut the PC down** (user's rule, 2026-11-03, replacing 2026-10-25's automatic shutdown): no protocol turns the PC off. Only when the user asks for it in that moment ("apaga la PC") -- then `shutdown /s /t 120` and say `shutdown /a` cancels it.

Why this exists: the user works on Murano from several PCs. One phrase at the end of the day leaves production and dev aligned, the work logged and documented, the database backed up and everything on GitHub, so the next PC's Wake-up starts from the same code, history and data. Billing (KT-BILLING.LOCAL) is never touched.

## Satellite remote support keys (user, 2026-12-09: "no te amarres a Thundera")

Jarvis enters a satellite (Tailscale + SSH) from ANY dev PC, each with its own key: `~/.ssh/id_ed25519_satellites`.
The public keys of all of them live in `config/satellite/support_keys.pub` (git; one line per PC, its name at the end); the
satellite wizard's "Soporte remoto para Jarvis" step writes them all into the satellite's `administrators_authorized_keys`.
On a dev PC without the key: `ssh-keygen -t ed25519 -f ~/.ssh/id_ed25519_satellites -N "" -C kcoltech-jarvis-<hostname>`,
add its `.pub` line to that file, commit; satellites already installed get the new line by SSH from a PC that has access.
Every dev PC also needs Tailscale signed in with KcolTech's account. A private key never leaves its PC (not in git, not in Drive).
