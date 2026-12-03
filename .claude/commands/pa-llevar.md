---
description: "Protocol Pa Llevar -- the end of the day on any PC: the close-out (user manual only when asked, build, Kelsy, local backup <archive>/<PC>/..._pallevar.zip + KT-TOOLS/SQL copies, README, commit, push), then deploy this PC's code to production WITHOUT asking (user's rule 2026-10-25) and send the dev data up except the companies in production (companies.is_live, 2026-10-26). The PC is never shut down (user's rule, 2026-11-03). Work not ready for production: A Dormir. Triggers on \"Claude/Jarvis, run protocol pa llevar\" / \"protocolo pa llevar\"."
---

Run Protocol Pa Llevar ("to go") -- the end-of-day counterpart of Wake-up (`.claude/commands/wake-up.md`; user's rule, 2026-10-19). In this order. Stop and report if a step fails; never skip ahead silently.

0. **Which PC** -- run `hostname` (don't ask the user): the PC name for the backup names, and the Kelsy location (`KT-THUNDERA` -> Thundera, `KTOPTIMUM_NB` -> Optimum, any other -> Home). Work not ready for production yet: use **A Dormir** instead (`.claude/commands/a-dormir.md`).

1. **Production code -- deployed WITHOUT asking** (user's rule, 2026-10-25: saying "pa llevar" IS the yes; work not ready for production goes through A Dormir instead). Runs after this protocol's commit and push (steps 7-8: the deploy needs everything committed): dry run of `protocol_prod_deploy.php` (show what goes up: commits, migrations, composer), then `$apply = true` right away -- production backup first (if it fails, nothing is deployed and the protocol stops), production `.env` kept, maintenance page only during the change, `/login` checked (200). A failed deploy: `$rollback = true`, stop and report. What a feature needs (schema, permissions, settings, translations, menus) still travels as a migration. If Claude Code's permission check blocks the production write, don't work around it: report it as pending. Note deployed / pending for the report.

1b. **Dev data -- after the deploy, WITHOUT asking** (user's rule, 2026-10-26, replacing "no data goes up"): `php artisan tinker --execute="$apply = false; require '<repo>\database\scripts\protocol_prod_push.php';"` (dry run: what dev created / changed since the morning's `murano:from-prod`, the **companies in production** it skips -- `companies.is_live`, read from production: Ruba, New Era, Turismo Cautivo... --, rows that will get a new id, conflicts), then `$apply = true` (production backup first, one transaction). Never sent: anything of a live company, conflicts (both sides changed -- list them in the report). "No production pull recorded" (no `last_sync.json`, i.e. no `murano:from-prod` on this PC today): skip with a note. "The last push gave new ids": `murano:from-prod` is needed first -- skip with a note. Then, if rows got a new id, `php artisan murano:from-prod` so dev matches production again (after the local backup of step 5).

2. **User manual -- ONLY when the user asks for it in this session** (user's rule, 2026-10-24; otherwise skip this step and say "manual: not requested"). When asked: for every `kt_logs` request of the session (and any not yet logged) that created or changed a **module, form, screen, button, role, permission or company module switch**:
   - **In-app manual** -- `resources/src/manual/manual.js`: that module's entry, **English AND Spanish** (`{ en, es }` side by side). A new module = a new entry (`module` switch key from `config/modules.js`, `perms`, screen `paths`); a new form / button / step = a new or changed section. Bump `MANUAL_UPDATED`.
   - **Overview manual** -- `KT-TOOLS/Manual/murano_user_manual.html` when a role, a role's home page / permissions, a company's modules or a guide's steps changed; then `node KT-TOOLS/Manual/export_pdf.cjs`; update its "Updated" date (and the published page, if it has one).
   - Nothing to do when the session only answered questions or changed data.

3. **Build check** -- `npm run build`. A broken build is never committed: stop and report.

4. **Kelsy** -- every request of this conversation not yet in `kt_logs` (`.claude/commands/kelsy.md`: verbatim request, verbatim closing message in `done`). No HTML daily report any more (user's rule, 2026-10-19, to save resources): the day's requests go in the commit body and the chat summary.

5. **Back up the local database** (it is this morning's copy of production + today's migrations; feeds the external backup program): `php artisan tinker --execute="$backupTag = 'pallevar'; require '<repo>\database\scripts\protocol_copia_bd.php';"` -> `<archive>/<PC name>/dbmurano_<date>_<time>_pallevar.zip` + `..._pallevar_office_emails_1/_2/_3.zip` (compressed, phpMyAdmin-ready). Then copy the four zips over the fixed-name files the external backup program picks up: main -> `KT-TOOLS/SQL/backup db.zip`, `_office_emails_N` -> `KT-TOOLS/SQL/backup db office emails N.zip` (N = 1..3). Then **copy `public/files` to Google Drive** (user's rule, 2026-10-27: the files are no longer in git): `php artisan tinker --execute="require '<repo>\database\scripts\protocol_files_mirror.php';"` -> `G:\My Drive\Bck_WEBSITE-LOCAL\KT-MURANO\Versions\files` (new / newer files only, never deletes).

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
