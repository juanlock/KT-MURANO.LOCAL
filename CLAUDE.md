# KT-Murano — Project Context

This file is auto-loaded by Claude Code at the start of every session in this
repo, and it's tracked in git so it stays in sync across all machines used to
work on this project. Treat everything below as standing context — no need to
re-explain it in future sessions.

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
  `storage/app/jelaf/archive` into `KT-TOOLS/files/turismo/JELAF_INTEGRACION`, `protocol_prod_jelaf.php`, read only; 2026-12-02), `npm run build`, an offer to deploy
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
`KTOPTIMUM_NB` -> Optimum, any other -> Home).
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
(e.g. `KT-TOOLS/files/turismo`, moved there by the user on 2026-11-18) don't depend on one PC: `database/scripts/protocol_tools_sync.php` syncs them both ways with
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
Settings -> KT-Log -> "Respuestas (en vivo)".

**Glossary — "multicompany"**: when the user uses this word, it refers to the
rule spelled out below in "Roles & Multicompany Model" -- the system is
prepared/built to serve more than one company from a single install. In
short: a SuperAdmin gets a company dropdown/selector on company-scoped forms
and can switch/modify which company's data they're viewing or editing; an
Admin (AdminKT, AdminRG, etc.) is fixed to their own company and never sees
that selector -- only a SuperAdmin can change the acting company.

**Glossary — "Goku" (user's convention, 2026-11-12):** Goku = the SuperAdmin, the same entity (the user says "superadmin" or,
when joking, "Goku"). The user is Goku; Claude is Jarvis. "Solo Goku" = SuperAdmin only.

**Glossary — "superadmin/<company>"** (user's convention, 2026-10-21): e.g.
"superadmin/bicentenario" = the user is signed in to Murano in a browser as
the SuperAdmin and picked that company (Colegio Bicentenario) in the top-bar
company dropdown, so the changes are made as the SuperAdmin acting on that
company. (Entering "as the company admin" from the login chooser is a
different thing: that is "admin/<company>".)
**superadmin/AdminSystem vs superadmin/<company>** (user's rule, 2026-10-21):
superadmin/AdminSystem (company 999 picked) has every menu and form PLUS the
global ones (effect on the whole install), in the SuperAdmin menu group (no yellow row or "Global"
tag since 2026-11-23, user: "ya no tiene sentido"): Login Page Settings, Update Settings, Currencies,
Backup, System Health, Login Device Management (menu / route `systemOnly`,
router guard + `isMenuEntryAllowed`), plus Backup archives / Login devices in
System Settings and the full Companies list with Add / Delete
(`CompanyController::isSystemContext`). superadmin/<company> works on that
company only: Companies shows just it, global pages are hidden and refused by
URL. A new install-wide screen gets `systemOnly: true`.
**The SuperAdmin menu group (user's rule, 2026-11-23):** every screen only the SuperAdmin can open (`superAdminOnly` /
`systemOnly`) lives in the top-level group **SuperAdmin** (`menu.js` key `superadmin`, right after Settings; the group
itself is `superAdminOnly`), never inside Settings or another module: Modules, Historial de cambios, ZATCA (company-level),
then the AdminSystem-only ones (Company status -- `/settings/company-status`, `CompanyStatusController`: every company's
type, production / demo, admin login, created, last change, last sign-in and its record counts --, KT-Log, Roles by company, Company manuals, Login page, Login devices, Currencies, Backup,
System health, Update). Saved company menus were moved by migration 2026_11_23_100000. A new SuperAdmin-only screen goes
there, with a migration that sets its `menu_positions.parent_key = 'superadmin'` in every company.
**Manage Menu -> "Solo SuperAdmin" (user's rule, 2026-11-23):** as superadmin/AdminSystem, the shield beside each menu item
or group makes it visible to the SuperAdmin only, in every company (install-wide list `settings.superadmin_only_menu` of
999, `MenuPositionController::superAdminOnly`, sent as `auth.user.superadmin_only_menu`; `lib/superAdminMenu.js` marks the
entries superAdminOnly in `stores/menu.js` and the router refuses their pages). Before restricting, the screen asks the
server which companies have the item's module on and how many logins can open it (`superadmin-impact`) and warns with that
detail, company by company. Restricted only in the menu and the router (the API still follows roles and modules).
Manage Menu as AdminSystem lists every module (like its left menu), so B2B / Call center can be arranged there too.
**"Menú propio" per company (user's rule, 2026-11-23):** `companies.menu_own` (Companies list switch + Edit -> Website,
superadmin/AdminSystem only; turned on by itself when a company goes into production; migration 2026_11_23_130000 set it
for the 6 live companies): Save / Reset / "hide for everyone" made as AdminSystem in Manage Menu skip those companies, so the
SuperAdmin's order reaches only the others (the demos); the confirmation lists the companies left alone
(`menu-positions/own-menu`). A company's own Manage Menu, "Orden predeterminado" and the "Solo SuperAdmin" list still apply.
Manage Menu has a name filter and **Ordenar A-Z** (every group and its items at every level, by the shown name, Dashboard first).
**A company's menu is its own (user's rule, 2026-10-25):** what admin/<company>
or superadmin/<company> saves in Manage Menu stays in that company and is
changed only from there. Only superadmin/AdminSystem reaches every company
(Save / Reset / the role editor's "show / hide for everyone"), and only after a
confirmation ("applies to all companies"): the screen sends `apply_to_all=1`,
`MenuPositionController` answers 409 without it.
**Lists = no restriction on AdminSystem:** every list / report endpoint reads
its company with `ScopesToCompany::listCompanyId()` (null = every company for
superadmin/AdminSystem; that company for superadmin/<company>; own company
for everyone else) or `scopeListToCompany()`, adds `company_name` to its rows
(`App\Support\CompanyNames::attach()`), and the page shows a Company column
when `useSystemContext().isSystem` (`lib/systemContext.js`). Reports:
`ScopesReportsToCompany::reportCompanyId()` (999 = all); warehouses:
`ScopesWarehouseAccess::warehouseScopeIds()` (999 = all). Writes (a new
record's company, settings, number generation) keep `resolveActingCompanyId()`;
form pickers stay on the acting company. Numbers unique install-wide
(patients.mrn, students.admission_number) are generated with
`withoutGlobalScope('company')`.

## Roles & Multicompany Model

- **SuperAdmin** — a user (or users) with user type `Superadmin` in the users
  table. No restrictions, full permissions, role = owner. Can view / edit /
  delete any form in the system. On forms that are company-scoped, a SuperAdmin
  sees a company dropdown/selector and the form's data/behavior follows the
  selected company.
  **The SuperAdmin is the system's owner: access to every module by default
  (user's rule, 2026-10-06).** Its role (`role_user` -> e.g. "Owner") always
  holds every permission except the `menu_hide:*` ones:
  `App\Support\SuperAdminAccess::sync()` runs after every `php artisan migrate`
  (AppServiceProvider, `MigrationsEnded`), so a new module's permission reaches
  it automatically. (Before this, the Owner role was missing
  `portfolio_manage` and the Portfolio menu was invisible to the SuperAdmin.)
  **Business Modules switches and the SuperAdmin (user's rule, 2026-11-02,
  replacing 2026-10-19's "never apply"):** with a company picked, the
  SuperAdmin's menu, header buttons and pages follow THAT company's modules and
  menu order, as its admin sees them (`auth.superSeesAllModules` /
  `auth.moduleEnabled`, `stores/menu.js`); with AdminSystem (999) or nothing
  picked, every module (`ALL_MODULES_ON`). The server still lets the SuperAdmin
  through (`EnforceModuleFlags`, `ModuleFlags::abortUnlessEnabled` skip it).
  Only a SuperAdmin turns a company's modules on / off (Settings -> Modules,
  that company only; with AdminSystem picked it changes only 999's, never the
  companies'). Business logic tied to a switch (ZATCA reporting,
  PayPal) still follows `ModuleFlags::enabled()`. A new company's modules come
  from its business type (`BusinessTypes::modules()`, Companies -> Add ->
  Modules step).
- **AdminRG** — a user type `Admin`, restricted/limited according to their
  member role, tied to a specific company (e.g. member of company 2). Example
  pairing: `AdminKT` ↔ company 1, `AdminRG` ↔ company 2.
- **Multicompany rule (applies system-wide)**:
  - Logged in as **SuperAdmin** → view/edit forms show a company dropdown to
    select which company's records to operate on.
  - Logged in as **Admin** (e.g. AdminKT, AdminRG) → can only read/edit/delete
    records where `company_id` matches their own company. No company selector.

## Systems

- **Billing** (aka the "older system") — lives at `KT-BILLING.LOCAL`, database
  `dbbilling`. This is the current system in production use.
  **Read-only for us: never modify billing's code or database.**
  **The user turns billing off by hand on 2026-10-28** (user's rule, 2026-10-27):
  from then on Ruba and New Era work in Murano only.
- **Murano** (aka "the new system") — lives at `KT-MURANO.LOCAL` (this repo),
  database `dbmurano`. New code, new features/modules.

**App timezone: `America/New_York`** (`.env`'s `APP_TIMEZONE`, deliberately
set — the business runs on Eastern time; this used to default to `UTC`,
which was wrong, not intentional). Don't "fix" this back to `UTC` in a
future session — `UTC` was the bug. This is a real Settings page feature
already (Settings updates `APP_TIMEZONE` in `.env` + `artisan config:clear`,
`SettingsController.php` around the `timezone`/`APP_TIMEZONE` keys), not
something invented ad hoc. Since `now()`/`Carbon` write literal (timezone-naive
`DATETIME`) values to the DB, changing this shifts what gets stored for
*new* rows going forward — existing historical timestamps were written under
the old `UTC` setting and were not retroactively converted.

## Open with the user (2026-11-06, KT-HOGWARTS switched off for some weeks)

**Turismo Cautivo's presentation moved to Monday 2026-11-16, time not set yet (user, 2026-11-14):** everything that company sees must be in Spanish.
The user focuses on the dashboard; phone tests with the audience only if the chance comes -- then make, that day, fresh WhatsApp links
(one per phone, hostess preferred: no 30 s stop wait) and a test trip open at that hour (copy of a demo trip, tagged demo, note "Prueba"),
and delete the test trips afterwards. The 2026-11-14 test (trip 3743, Edward in Peru) was removed and its links revoked by Pa Llevar
on 2026-11-15. Lessons of that real-phone test (now fixed): WhatsApp's link preview took the link (a link is claimed only by a browser
POST); an iPhone standing still gives no speed (unknown speed + good fix = stopped, position polled every 10 s); a test trip must NOT
be tagged demo (the demo routine moves it); test My trip with the browser's own GPS (`localStorage mt_real_gps = '1'` turns the PC's
simulator off). Before it, check that
Reporte de salidas opens on real data. Only Reporte de salidas and Reclamos hold real data; the other transport tabs are demo.

Waiting for the user's answer -- bring these up, don't decide them alone (remove each one once settled):
1. **Daily departures screen: built 2026-11-10** (see Transport below). To ask the client at the meeting: who fills the report in each agency and when it is closed, whether every agency will sell on the POS, when toll and fuel are known, who gets the daily PDF.
2. **The questions for the meeting are ONE Murano form (2026-11-10; 2026-11-11: cut to 17 questions, "no quiero cansarlos", one link since
   only the owner and the supervisor answer):** "Cuestionario Nro. 1 - NOV 2026", `https://murano.kcoltech.com/f/tcpreguntas2026`, three tabs
   (Gerencia y administración, Agencias, Flota y operaciones), "Guardar" / "Guardar y enviar" on top (migrations 2026_11_10_170000,
   2026_11_11_120000 / 121000 / 140000; answers in Forms and emailed to juanlock@kcoltech.com). Forms gained: the layout element `tab`, the
   switch `save_draft` (what is typed stays on the device; "Guardar" stores it as a draft on the server -- `form_submissions.status` draft / sent,
   `resume_token` kept by the browser -- nobody notified; "Guardar y enviar" sends and notifies; both update the same submission). The 65 original
   questions are kept in the form's settings (`fields_v1`); the ones left out are asked at the meeting. The answers settle items 3, 5, 6 and 7.
3. **The client's data:** which 4 buses have deluxe seats (all 17 say 15; our guess 103, 104, 370, 380); name, plate and seats of
   the 2 missing buses; where each report's buses go; what CV is; Chiclayo's toll and fuel.
4. **2026-11-16:** the user reviews the Risks thresholds.
5. **Vehicle monitoring:** do the buses already have GPS, from which provider, and does it give access to its data? What the client considers late (10 min is ours)? A photo at every arrival, or only at the destination (every arrival is ours)? Keep the GPS trail 30 days (ours)?
6. **Terminals, the user asks the client (2026-11-06; nothing is built until answered):** the user describes a terminal as a small premises that stores the parcels for the next route, where passengers get on and off. Today terminals have no warehouse, staff or parcels. Does each have its own staff with a login, or is it run from the city's agency? Does it sell tickets and take money, or only board passengers and receive parcels? Is a parcel received at a terminal and picked up there by the bus (terminal -> bus -> terminal, with a history of where it is)? Do all 39 work like that, or are some only sales or stops: Móvil PNorte, Móvil Chiclayo, Oficina Galves?
   Also to check on the list: "Lambayeqye 2" (misspelt?), Ilo under Lima, Chimbote and Virú under Trujillo; coordinates missing for Ilo, Oficina Galves, Puente Nuevo, José Gálvez, La Pampa; most others are approximate.
7. **Agencies without internet (the client's request, 2026-11-10; proposal given, nothing built):** agencies lose the internet for hours and their tablets / phones only reach the local network. Proposed: a small Murano server in each agency on its LAN, synced with production over HTTPS when the line is back. **The user's direction (2026-11-10), instead of seat quotas between agencies:** a **call center at the head office**; an agency without internet phones it, the call center sells / books in production, and the agency registers locally what it can (the passenger's or parcel's data, photos) and the sync updates production when the line returns. Numbering by agency series, uuid + idempotent sync. The POS's browser offline mode doesn't cover seat selling. Nothing built; the client's answers are in the questions document for 2026-11-15.
   **The client now prefers its module on its own hosting (2026-11-10):** Murano has NO module export / satellite install / sync today. Proposed, nothing built: a whole Murano install in "satellite mode" (one company, only the transport modules, the rest blocked by the code), activated with a key that the SuperAdmin creates in the central install (systemOnly screen); the central address and key are mandatory and only a SuperAdmin sees or changes them on the satellite; HTTPS sync with the central. On hardware the client controls this can't be enforced 100 % (they hold the code and the database): contract + key the central can revoke. Questions for the client are in the questions page.
   **The user's direction (2026-11-10): technical protection, not a contract.** Untrusted but necessary satellites: the client's hosting is their peace of mind, but they get ONLY what they need. Agreed so far: the satellite package carries no source (`.vue`, `resources/src`, scripts, docs, KT-TOOLS) -- only the compiled JS of its screens and the PHP it runs, each satellite reports its address / IP to the central; the central detects and shows satellites in a dashboard tab **for the SuperAdmin only** (approve / revoke); a login against the central when the satellite starts, and an unauthorized satellite is refused (signed permit that expires, offline grace). **No paid tools (user, 2026-11-10): no ionCube** -- free measures instead: minimal PHP, free obfuscation, the owner's figures / reports / profit only in the central, sync keys only in the signed permit. We will have access to the client's computer / hosting to install a cron job (the sync runs from cron). **Fixes reach a satellite only as patches from the central** (user, 2026-11-10: nobody edits code on a satellite): the repo stays readable, the package is obfuscated when built (light: comments out, local variables renamed, class / method / route names kept because Laravel calls them by name; the name map stays in the central to read errors), signed by the central, verified by the satellite before applying, with a backup and rollback; the Satellites tab shows each one's version. **Every satellite keeps a transaction journal** (who, when, which record, before / after, device; numbered and hash-chained so a gap or an edit shows) and the sync sends it to the central, together with its error log. **The user approved these recommendations (2026-11-10)**; building starts after the transport module. **Parked by the user until the transport module is finished; nothing built.**

8. **The owner decides whether agency supervisors see money (user's rule, 2026-11-11: sensitive, his call).** "Mi agencia" shows the
   agency's ticket and parcel amounts (S/) to its supervisor -- never profit or costs -- and **keeps showing them until the owner answers on
   2026-11-15** (user, 2026-11-11). The question is DUE-1 in the questionnaire (tab DUE, radio: yes / no amounts / at the meeting). The
   questionnaire's tabs carry who answers them: DUE owner, GER management, SUP agency supervisor, FLO fleet. DUE-3 asks his email for his own
   owner login. The Manager login (turismo-manager@kcoltech.com) is named **Julio Valladares** (the owner) for the presentation (migration
   2026_11_11_150000).
9. **Demo calibrated on Thundera, 2026-11-12 (user):** eight months of history since 2026-11-18 (`TransportDemoDay::HISTORY_DAYS = 243`; 182 before, 60 at first;
   the demo buses on the road leave a GPS trail every 2 min, `TransportDemoDay::gps`, `transport:demo-gps` every 10 min) and each trip
   filled 20 %-70 % of its seats (`demoFill`, was 30 %-100 %): ~S/ 2,750 of tickets a departure (the client's report of 04-11: S/ 2,522),
   ~20 departures a day over the 4 agencies = ~S/ 1.6 M of tickets a month; the owner's profit ~33 % (was ~50 %) with OUR cost assumptions.
   The hourly routine only works on trips from 3 days ago on (plus never-filled ones) and `seatState` indexes by id: 666 s -> 1.5 s. The first
   run on a database without the history takes ~5 min (317 s on Thundera; 158 s on the server). **In production (2026-11-12, user's yes):**
   built once over SSH (`transport:demo-day --company=1025`, production backup first) and `companies.demo_daily = 1` for Turismo, so the hourly
   `demo:daily` keeps it current -- `demo:daily` only refreshes companies with that switch on (until then only 1021 had it).

The monitoring has been tested with simulated GPS only: try it on a real phone with a real trip before the 15th.

Spanish review (2026-11-13): PDFs, the customer portal (485 texts) and the server's messages are done. **The API answers in the
screen's language:** the SPA sends `X-Locale` (`lib/http.js`, from `<html lang>`), `App\Http\Middleware\SetApiLocale` applies it, so
`__('English text')` in a controller + its row in `resources/lang/es.json` (and Laravel's validation messages) reach a Spanish screen in
Spanish -- a new controller message is written that way. Queued notifications set `$this->locale` to the company's `default_language`
(meetings, asset validation). Left out: the online store's messages (Turismo has no store) and hospital / school / MRP / integrations /
SuperAdmin-only screens. Not tried yet: a real send of the meeting and asset emails. (Production's `.env` has no `QUEUE_FAILED_DRIVER`: the default `database-uuids` applies and
its `failed_jobs` table has the `uuid` column -- checked 2026-11-10; writing `QUEUE_FAILED_DRIVER=database-uuids` only makes it explicit.)

## The Product & its Architecture

**Murano is KcolTech's product (user's rule, 2026-11-10).** It started years ago from a third-party single-business
POS / inventory base and has been rebuilt by KcolTech; that base's name appears nowhere any more: not in code,
comments, screens, docs, translations or package names (a new mention is a bug). The in-app updater never asks the
old vendor's server (`App\Support\UpdateSource`, `.env` `MURANO_UPDATE_URL`, empty = no remote updates; releases go
out with the deploy protocol). The footer shows only KcolTech's version (`kt_logs`). The manual has a **License**
entry (KcolTech, EN + ES). **No phone app (user's decision, 2026-11-10):** the old app's API (`api/mobile/*`),
Settings -> Mobile App, its push notifications (FCM) and its table / settings columns were removed (migration
2026_11_10_150000; nobody had used it). Phones use the web app (PWA, "Install app"). The historical reports in `KT-TOOLS/Report/` are never edited.

**The ~294 Models and the Hospital / School / MRP / Fleet / ... modules** come with that base: a module nobody asked for
may still be its original version, so read it before trusting it.

**Important architectural fact:** the base was single-business: one install, one business, segmented by
**warehouse** (a stock location), not by company. The SuperAdmin / AdminKT / AdminRG multicompany model above is
KcolTech's own layer, which is why it needs its own `company_id` scoping (`ScopesToCompany`,
`resolveActingCompanyId()`) built out module by module rather than being a built-in concept. (The old vendor
documentation under `public/documentation/` is no longer on disk.)

## Migration Approach

- Murano was not built with a dynamic menu — its menu is currently static.
  The work is to adapt/port the menu logic from billing so Murano's menu
  behaves the same way (dynamic, like billing).
- **Direction of adaptation**: keep Murano's new code as the base; adapt/port
  billing's tables and code *into* Murano to match — not the other way around.
- **Scope of migration** — only these modules move from billing → murano:
  1. Sales
  2. Company
  3. Menu (make it dynamic, matching billing's behavior)
  4. Employees
  5. Products
  6. Translations
  7. kt_log

## Development Standards

Applies every time a module is **created or modified** (Wake-up reloads it at
the start of each session).

### File uploads (user's rule, 2026-10-04)

- **Every file a module stores** -- uploads, imported email attachments,
  generated documents -- goes to **`public/files/company_{id}/{module}/`**
  (e.g. `files/company_2/helpdesk/2026/10/…`, `files/company_2/email-office/…`,
  `files/company_1/products/…`). One folder per company, one sub-folder per
  module. Never `storage/app`, never a shared folder for the whole install.
- Use **`App\Support\CompanyFiles`**: `dir($companyId, $module)`,
  `putUpload(...)` / `putBytes(...)` (adds `{Y}/{m}/{random}-{name}`),
  `owns($path, $companyId, $module)` before serving, `download($path, $name)`.
  Store the path relative to `public/` in the DB (`files/company_…`).
- **Private modules** (bills, attachments, contracts, anything nobody should
  open by URL) pass `$private = true`: the module folder gets a `.htaccess`
  that blocks direct web access, and files are served only through an
  authorized controller (permission + same company + `owns()`).
- **Only a SuperAdmin, for install-wide/global settings** (system logo,
  defaults), may write elsewhere under `public/` (e.g. `public/images/`).
  Company Admins never write outside their own `files/company_{id}/`.
- **`public/files` is NOT in git (user's rule, 2026-10-27):** production owns the
  companies' files. They travel without git: production -> PC with
  `murano:from-prod` (every morning), PC -> production with
  `protocol_prod_push.php` (Pa Llevar; never a live company's folder). A deploy
  never deletes them (`protocol_prod_deploy.php` puts back anything a commit
  removed under `public/files`). Pa Llevar copies this PC's `public/files` to
  Google Drive (`<archive>\..\files`, `protocol_files_mirror.php`, never
  deletes).
  **Git history rewritten on 2026-10-27 (user's OK) and the GitHub repository
  recreated:** removed from every commit: `public/files` (customer documents),
  `.env`, `KT-TOOLS/.env_modelo`, every database dump / backup
  (`KT-TOOLS/database`, `KT-TOOLS/SQL`, `KT-TOOLS/VERSION`, `database/dev_sync`,
  `database/snapshots`, `storage/app/public/backup`, `storage/app.zip`),
  production logs (`KT-TOOLS/prod`), invoices (`KT-TOOLS/invoicesKT.csv`, the
  POS invoice PDF) and `KT-TOOLS/app.zip` / `KT-TOOLS/sources` -- all still on
  disk, git-ignored. Old -> new commit ids (both earlier histories):
  `KT-TOOLS/history_rewrite_map.txt`; full backups of the old repo:
  `G:\My Drive\Bck_WEBSITE-LOCAL\KT-MURANO\Versions\git\*.bundle`.
  **Rotate what the old `.env` exposed** (it was on GitHub): mail / API
  passwords and keys it holds.
  **A PC still on the old history must NEVER pull / merge** (it would bring the
  old history back): `git fetch origin` then `git reset --mixed origin/main`
  (never `--hard`: it would delete `public/files` from the disk), then
  `git reflog expire --expire=now --all` and `git gc --prune=now`.
  `protocol_prod_deploy.php` re-points production's branch to the new twin of
  its old commit by itself (mixed reset on the server, disk untouched).

### People, logins and permissions (user's rules, 2026-10-05 / 2026-10-06)

- **Every employee has a login.** An employee always has its `users` row
  (type `employee`, `employees.user_id`), created automatically -- never "No
  user is linked to this employee". The `Employee` model's `created` hook
  provisions it through `App\Services\LinkedUserService::provision()` for any
  path (form, import, script); the login is active only when the company has a
  default employee password (Defaults -> Users), else disabled until System
  access sets one. Never insert employees with `DB::table('employees')->insert()`
  (it skips the hook) -- use the model, or provision the login yourself.
  Customers, suppliers and sales agents likewise get their login from their own
  module (`LinkedUserService`).
- **A customer is identified by email + company** (user's rule, 2026-10-01).
  Automatic matching (online booking, imports, linked users) = same email in
  the same company only, otherwise a new customer; never match by phone, never
  across companies, never attach to the Walk-in customer; ask before merging.
  Only exception (2026-10-05): Zelle deposit emails carry just the payer's name,
  so there the same exact name in the same company = same customer.
  **Sign in with the USERNAME; every company's logins are isolated (user's rules, 2026-11-22, replacing 2026-11-16's
  email + company chooser):** companies never know each other (two barbershops, two landscapers are competitors), so an
  email can repeat freely -- staff, customer, online store, any type, in any company; only a SuperAdmin's email is unique
  install-wide (`App\Support\LoginEmails`). The **username** (`users.username`, unique in all of Murano, no spaces / @)
  signs in at `/login`, `api/getAccessToken` and the customer portal (`App\Support\LoginLookup::find($typed, 'staff' |
  'customer')`); no screen ever lists companies. **Sign in with the email** only where the company's IT Admin or the
  SuperAdmin turned it on (`users.email_login`, Company logins -> Usuario -> "con correo", `POST
  company-logins/{id}/email-login`) and the email doesn't repeat behind the same door in all of Murano
  (`LoginLookup::emailIsFree`). On by default: info@rubagardenlandscape.com, info@neweraunisexsalon.com,
  hordex@qnet.com.pe (Hordex's admin), info@kcoltech.com; the SuperAdmin juanlock@hotmail.com always. Standard / demo
  logins `{slug}-{role}@kcoltech.com` sign in as `{slug}-{role}` (`App\Support\StandardUsernames`: User `creating` hook
  + after every migrate). Forgot password takes the username or email; the reset link resets every staff login of that
  mailbox. Credentials sent (project members, WhatsApp, email) give the username. The old "+xxxxxx" email aliases were
  removed (migration 2026_11_22_200000). Never tell one company about another's customer.
- **Online booking (/book, 2026-10-07):** only the name is required (email and
  phone optional; an email given must be valid). No email to the customer when
  they book -- only the company's admins get "new online booking"; the customer
  gets "your appointment is confirmed" when staff confirm it (if they gave an
  email; never the Walk-in / default customer). No email = a new customer.
  Limits per IP (`booking_public_requests`): 5 bookings / 10 min; from the 4th
  in 24 h the email is required and the booking waits for the "I agree" link we
  email (then that IP is free for 24 h). "Exit" / "Close" go to the code's
  `?return=` website, only if it's in Online Booking -> Websites & codes
  (`settings.booking_websites`), else the first one, else the company website.
- **Public links use `App\Support\PublicUrl`** (2026-10-07), never the request's
  host / `route()`: the company's Public address (Defaults -> General,
  `settings.public_base_url`) else the server address `APP_URL` (System Settings
  -> General -> Server address, SuperAdmin; production = https://murano.kcoltech.com).
  Booking codes, and anything else pasted outside the app, are built with it.
- **Language follows the computer** (user's rule, 2026-10-19): a device with
  no language chosen opens Murano -- login page, customer portal, PayPal
  pay page -- in the browser's language when it's an active one (English /
  Spanish; `SetLocale::browserLocale()`, `i18n browserLocale()`), else the
  company's `default_language`; the login page EN / ES switch (`/set-locale`
  -> cookie `app_locale`) wins over the browser there.
  **Inside the app, after sign-in, the company's language wins** (user's rule,
  2026-10-19, AquaExpress = Spanish showed English): the user's own pick in the
  app (`language_explicit`) first, then the company's `default_language`, then
  the device pick / browser (`stores/auth.js`).
  The standard login page texts have Spanish (migration
  2026_10_19_130000); a company's own texts need their own Spanish in
  Settings -> Login Page.
- **Standard logins (user's rule, 2026-10-25):** every new company and every
  demo gets them (`App\Support\CompanyLogins`): default passwords per type
  employee `Empleado2020`, customer `Cliente2024`, supplier / sales agent /
  store `C0ntr0l123`; and five access logins with their own roles,
  `{slug}-admin` (IT Admin), `{slug}-manager` (Manager, 2026-11-02; not made
  where the company already has a Manager), `{slug}-helpdesk` (Helpdesk),
  `{slug}-info` (Info), `{slug}-website` (Website, 2026-11-03) `@kcoltech.com`,
  password `C0ntr0l123$` (Companies -> Add: an empty password field = these).
  **Every role has a user (user's rule, 2026-11-03):** the automatic roles
  (Supplier, Sales Agent, Online Store) exist in every company, and a people
  role nobody holds gets a demo record + login ("Cliente Demo" / "Demo
  Customer", employee, supplier, sales agent, store customer;
  `{slug}-customer|employee|supplier|salesagent|store@kcoltech.com`, the type's
  password; not tagged as demo data) -- `App\Support\CompanyDefaultPeople`, run
  by Companies -> Add and migration 2026_11_03_120000 (live companies
  included). Settings -> Roles by company shows 0 for a role without users. A demo's people (staff, patients, students...)
  get their type's password (`DemoRunner::standardLogins`). Vitalis has them
  (migration 2026_10_25_190000). **Company logins** (profile menu, the
  company's admin only: admin login + `company_logins_view`): every login, its
  role and accesses, the password when still standard (bcrypt-checked, a
  changed one shows "custom"), a filter by type and by role, and **Enter** =
  work as ANY active login of the company (whatever its password; never a
  SuperAdmin; logged) in the same tab (`/login/as/{id}`, `AdminSwitch` cookie,
  header "Back to admin"; a customer opens the portal instead; any other open
  tab reloads as the login in use).
- **Sign-in links by WhatsApp (user's rule, 2026-11-12):** for staff who use WhatsApp but not passwords (Turismo's pilots and
  hostesses). Company logins -> column **Link**: "Crear link" makes `/acceso/{32-char code}` (`App\Support\LoginLinks`, table
  `login_links`: sha256 of the code + the code encrypted so it can be copied / resent), a WhatsApp button (wa.me with the employee's phone)
  and copy. **It works on ONE device only:** the first device that opens it binds it to its device key (cookie
  `LoginSecurity::DEVICE_COOKIE`); any other device gets 403 and the attempt goes to `login_events` (`link_refused`, reason). Unused links
  expire after 7 days; "Link nuevo" kills the old one, "Quitar link" removes it. Only employee / sales agent / supplier logins -- never admin,
  SuperAdmin or customer; disabled / locked logins are refused. No password or 2FA is asked (the bound device is the second factor). If the
  person clears the browser's data or changes phone, the admin makes a new link. The SPA wildcard `/{vue?}` excludes `acceso/`.
- **Change history (user's rule, 2026-11-12): only Goku (the SuperAdmin) sees it.** Settings -> Historial de cambios
  (`/settings/audit-log`, `superAdminOnly`, permission `audit_log_view`; `AuditLogController` refuses anyone who is not type SuperAdmin, 403;
  AdminSystem = every company, a company picked = that one). `App\Support\AuditTrail` writes `audit_logs` (who, company, admin behind a
  Company-logins "Enter", event, table, record, {field: [before, after]}, IP, method, URL) in two ways: **model events** (create / update /
  delete / restore with before and after) and **DB::listen** for the writes models can't see (`Model::where()->update()`, `DB::table()`), with
  the new values only (marked SQL; flushed when the request ends, skipped when a model event already recorded the same row). Only web / API
  requests (not cron, demo routines, migrations, imports); logs, sessions, tokens, GPS positions, counters and the Email Office mailboxes are
  skipped; secret fields (password, token, key, secret, pin, otp...) are stored as "••••". **Nothing is deleted (user's rule, 2026-11-12):**
  `audit_logs` keeps the last 6 months; `audit:archive` (daily 03:50) moves older rows to `audit_logs_archive` (same structure and ids,
  one transaction per batch); the page reads it with "Archivo (más antiguo)".
  A new log-like table that should not be recorded joins `AuditTrail::SKIP`.
- **"Control de Calidad" is a standard role of every company (user's rule, 2026-11-18): complaints are handled by quality
  control, never by the owner.** Its home is the complaints board (`/transport/quality`, `TransportQuality.vue`; forms_view) and
  it opens the forms; access login `{slug}-calidad@kcoltech.com` (access password), part of every demo. **Done only for Turismo
  Cautivo** (migration 2026_11_18_150000: role, turismo-calidad@, Daniel = login `operaciones`, email administracion@transportescautivo.com (his current one) moved to it).
  **Pending: apply it to every company** (CompanyRoles / CompanyLogins + the demos; a non-transport company needs a complaints
  page of its own -- the board today reads the transport complaints form).
  **At Turismo Cautivo it is merged into "Operaciones" (user's rule, 2026-11-18):** Daniel is the head of operations, so the agency
  Supervisor, Supervisor de flota and Control de Calidad roles became ONE role, Operaciones (`TransportAgencies::operations()`, home
  `/transport/fleet-board`, no profit); a company with that role never gets the three back (`supervisors()` / `fleetSupervisor()`
  skip it). Open with the user: keep Control de Calidad as the standard for the other companies, or Operaciones everywhere.
- **Turismo's agencies always in the order of the line (user's rule, 2026-11-19): LIMA, TRUJILLO, CHEPÉN, CHICLAYO** (or the
  reverse) -- every list, filter, button, dropdown, table and chart by agency, and route lists (origin, then destination on the
  line); never alphabetical (an exception to the dropdowns rule). `transport_locations.line_order` (1-4; a terminal has its
  agency's number; migration 2026_11_19_220000), `TransportAgencies::lineOrder($query, $alias)` (line, the agency before its
  terminals, then the name) and `lineMap()` for rows built in PHP; the screens keep the server's order (no `sortByLabel` on agency
  lists). Rankings stay by their value (best-selling routes, risks by level). A new agency / transport company: set its line_order.
- **Turismo Cautivo's operating model (user's points after the presentation, 2026-11-18; migration 2026_11_18_190000):** the line is
  Lima (start) <-> Chiclayo (end), Trujillo / Chepén are pass-through agencies run by ONE person (role **Agente de agencia**: POS,
  boarding, parcels, attendance); head office, HR and accounting in Chiclayo -- Mayte (role **Administración y Contabilidad**, login
  turismo-contabilidad@kcoltech.com until her email is known) and Daniel (Operaciones). **No hostesses, no snacks**
  (`settings.transport_hostesses` = 0, `transport_meal_cost` = 0); **one pilot**, a copilot only on trips over
  `settings.transport_copilot_after_h` (12 h; null = always 2, the old rule; `TransportController::crewRules()`); 19 buses and
  38 pilots, 85 % of the staff on the payroll, pilots included (demo pilots monthly, S/ 2,500); **never more than 38 on the
  payroll** -- when none of them can go, an **emergency pilot** is hired for that trip, paid per trip (user, 2026-11-19; demo
  `EMERGENCY_TRIP_RATE` S/ 200, ours). Company data from SUNAT (Req01, 2026-11-19): TURISMO CAUTIVO S.A.C., RUC 20601601282
  (`settings.vat_number`, shown as "RUC" on invoices and quotations), domicilio fiscal Cal. Los Insurgentes 221, Santiago de
  Surco, Lima; activity 4922; electronic Factura / Boleta from SUNAT's free portal since 2019 (Murano does not issue to SUNAT). **AuraSoft
  (ex Jelaf) sells under ANOTHER legal entity:** EMPRESA DE TRANSPORTES Y TURISMO GUIAME SEÑOR CAUTIVO S.A.C., RUC 20514963887
  (which one invoices is asked to Mayte, question adm_ruc). **~36 % of the ticket income is sold online** (AuraSoft's Liquidación
  General 01-10..24-11-2026: Web 21.6 %, RedBus 10.2 %, Kupos 3.9 %; the earlier "~80 %" was the client's guess). Tickets come from
  Jelaf / PeruBus (`transport_tickets.channel` agency / jelaf / perubus / phone; such a ticket has no sale:
  `sale_id` null; `settings.transport_channel_commission` JSON % per channel, unknown yet; **Jelaf is now called AuraSoft** (the client, 2026-11-23): in its
  "Reporte producción por bus" the column AURA SOFT = sold through AuraSoft itself, and NO REGISTRADO, REDBUS, KUPOS, CARRITOC,
  KIOSCO = other sellers on it; all are online sales channels. **PeruBus is NOT a sales channel** (Daniel, 2026-12-01): another
  interprovincial company; Turismo used to board at its terminal, which is why it shows in old Jelaf reports (the `perubus`
  channel value is only the old demo's; no screen shows it unless a real sale has it). Its Excels are imported in `/transport/aurasoft` (Archivos subidos; also the "Subir AuraSoft"
  button of Ventas del día): "Reporte producción por bus" -> trips, "Liquidación General" -> `transport_aurasoft_liquidations`
  (tab Ventas por punto de venta); the kind is detected from the file, a re-upload records what changed and never duplicates
  (`App\Support\AuraSoftImport` / `AuraSoftLiquidation`). AuraSoft's addresses and tutorial links: project 34 task #209); Jelaf also sends the passenger list
  per trip -- how its data reaches us is settled with Jelaf (meeting the week of 2026-11-23). The dashboard opens on **Reporte de
  salidas** (Mayte and Julio's first board), then **Mando operativo** (`transport_outlook`, also `/transport/outlook`: upcoming
  departures red / amber / green against variable and full cost, booking curve, marketing focus by week). The demo sells
  online ahead (`TransportDemoDay::advance`, 3 weeks: `AHEAD_DAYS`). The client fills the requirement workbooks
  `KT-TOOLS/files/turismo/requerimientos/Req00..Req12` (our values to confirm in green). Still to build: Jelaf import, the parcels
  module (labels, scan states, distribution panel, cargo vehicle), attendance by phone (GPS + selfie), the pass-through agent's
  screen, the maintenance history per vehicle.
- **Turismo Cautivo's six roles (user's rule, 2026-11-19: the client was overwhelmed, "focalizar en lo que tiene ahorita"; migration
  2026_11_19_120000):** **Director** (Julio, `turismo-director@kcoltech.com`: every board), **Manager** (Mayte, `turismo-manager@`:
  Reporte de salidas, Mando operativo, Resumen del negocio, Gastos), **Operaciones** (Daniel: Mando operativo WITHOUT amounts --
  `TransportOutlook::withoutMoney` for any role without `transport_profit` --, Reclamos, Tablero de control, Tablero de transporte), **Agencia** (ticket office + parcels + boarding of each agency, home Mi parada; replaces Terminal POS and Agente de agencia --
  `TransportAgencies::posRole` returns it), **Piloto** (Mi viaje), **IT Admin** (configures transport; products and the transport setup
  screens are hidden from the others with `menu_hide:*`). Each role's dashboard = `roles.dashboard_tabs` (JSON, Roles -> "Pestañas del
  tablero"; null = every tab its permissions allow; `transport/owner` refuses a role whose list lacks `transport_owner`). Retired at Turismo:
  Administración y Contabilidad, Terminal POS, Tripulación, Mecánico, Info, Helpdesk, Website, Sales Agent, Online Store (logins disabled),
  the per-agency supervisor and calidad logins. Email Office off; Suppliers stays (the workshops are suppliers). Menu: "Módulos adicionales"
  hidden (Forms in Back Office), Salidas de hoy / fuel / assignments / fleet reports hidden. `CompanyRoles::syncManager` keeps the
  Manager's `menu_hide:*`. Requirement Excel files and flyers: one per role, `KT-TOOLS/files/turismo/roles/`.
- **Admins and the SuperAdmin are never signed out for inactivity (user's rule, 2026-11-18).** The company's "Sign out after
  inactivity" (`settings.idle_logout_minutes`, `UserController` -> `idle_logout_minutes`, `lib/idleLogout.js`) applies only to
  the other logins; per role / per module is how those are handled later (not built yet). The install-wide server lifetime
  (`settings.session_timeout_minutes` of 999, `SetSessionConfig`) stays empty = one year; production had both off on 2026-11-18.
- **Customer portal on by default, every company** (user's rule, 2026-10-25):
  `users.portal_enabled` defaults to 1 and `LinkedUserService` sets it for
  customers; only a deleted customer or one who closed their own portal
  account is off. Admins can still turn one off in People -> Customers.
- **Users -> Add creates Admin / SuperAdmin logins only** (SuperAdmin only by a
  SuperAdmin). Employee / customer / supplier / sales-agent logins are created
  in HRM -> Employees, People -> Customers / Suppliers, Commissions -> Sales
  Agents (the server refuses them in Users -> Add). Users is where any login is
  **edited** (role, locations, password, PIN) and **disabled** (Active /
  Disabled switch -- never your own account).
- **Standard roles of every company (user's rules, 2026-11-01 / 2026-11-02,
  `App\Support\CompanyRoles`):** **IT Admin** (the company's IT person -- called
  "Admin Compañía" until 2026-11-02: users, roles, settings, menu order;
  `{slug}-admin@kcoltech.com`, type admin, no employee behind it), **Manager**
  (runs the business: every main module, no configuration; `{slug}-manager@`
  -- `CompanyRoles::syncManager()` = the IT Admin's
  permissions minus `MANAGER_EXCLUDED` and the SuperAdmin-only settings; e.g.
  info@rubagardenlandscape.com, New Era's info@ / admin@ / Monica / Silvia),
  **Info** (the forms -- contact forms -- read only; `{slug}-info@`; called
  "Formularios" 11-01..11-02), **Helpdesk**, **Website**, **Employee**,
  **Customer**; automatic Supplier / Sales Agent / Online Store. A business's
  own job roles stay: hospital, school, clinic, restaurant, Ruba's SupervisorRG
  (every job and assignment) / OperatorRG (its own jobs), New Era's **Staff**
  (every stylist; ex StaffNE). New Era's only IT Admin is
  neweraunisexsalon-admin@kcoltech.com.
- **The role is mandatory.** A user can do only what their role allows
  (`role_user` -> permissions); no permission is granted by user type
  (SuperAdmin aside). Example: Email Office follows the role's
  `email_office_view` / `email_office_manage` checkboxes, Admins included.
  New features add their own permission checkbox (`resources/src/config/permissions.js`
  + a `permissions` row) instead of a type check.
- **Role home page** (2026-10-06): `roles.home_path` (Roles -> "Home page")
  sends that role's users to a page instead of the dashboard (Home and the
  dashboard redirect there). Field roles use **Daily Tasks** (`/service/daily`,
  `DailyTasksController`): `daily_tasks` = own jobs (the service technician
  linked to my employee), start / complete with a note; `daily_tasks_all` =
  everyone's; `daily_tasks_assign` = assign the technician. Ruba: SupervisorRG
  (manager) and OperatorRG (field employees).
- **Payroll is weekly, by hours or commission** (2026-10-06): employees.pay_type
  (`hourly` = hours on the service jobs they COMPLETE that week (`work_hours`,
  asked on Complete in Daily Tasks / the job's Task tab) x `hourly_rate`;
  `commission` = their sales that week (stylist on the sale's booking, else the
  sale's sales agent linked to their user) x `commission_rate` %), from
  `pay_effective_from`. HRM -> Payroll -> "Generate weekly payroll"
  (`App\Services\PayrollRun`); paid payrolls post to accounting via
  `PayrollExpenseSync` (Salaries and wages 7010 / Commissions 7040).
  **An admin / SuperAdmin login is never an employee, customer, supplier or
  sales agent (user's rule, 2026-11-02, replacing "owners' employee records
  stay off payroll"):** it only manages the system's access. Every other login
  belongs to its record. A new company's admin gets no employee
  (`CompanyProvisioner`); giving a login the role IT Admin in Users ->
  Edit asks first when it belongs to a record ("remove it and make it an
  admin" = `App\Support\AdminLogins::release()`: employee soft-deleted with a
  leaving date, others unlinked, type -> admin; or keep it with its own role). Job cost = labor (hours
  x operator rate) + equipment used (`service_job_assets`, asset `hourly_cost`)
  -- `App\Support\ServiceJobCost`. Rates: Ruba manager $25 / operators $20,
  KcolTech $35, New Era 40% commission.
- **Global processes are transactional** (user's rule, 2026-10-07): an action
  that changes several things does all of it in one DB transaction or none.
  **Removing an employee** = `App\Services\EmployeeRemoval` (employee out with
  leaving date, login disabled + signed out everywhere, technician / sales agent
  inactive, open service jobs / upcoming bookings / open tickets unassigned with a
  note, history kept, assets to collect reported). **Disabling a login** =
  `App\Support\UserAccess::disable()` (statut 0 + every token / session revoked);
  `Is_Active` refuses a disabled login before the request runs.
- **The invoice note and terms with the card fee, late fee and (973) phones are Ruba's only (user's rule, 2026-11-06):** every other
  company and the template 999 (new companies are cloned from it) keep `sale_pdf_company_note` / `sale_pdf_terms_conditions` empty.
- **Every sale keeps its invoice PDF (user's rule, 2026-11-15):** `files/company_{id}/sales/Invoice_{Ref}.pdf` (the earlier system's name), made when the sale is
  created or edited (Sale model events -> `App\Support\SalePdfArchive::queue`, after the answer; drafts once they stop being one;
  demo sales never), in the company's language. **A deleted sale's PDF is never deleted:** renamed `Invoice_{Ref} - Delete.pdf` (also an older
  `{Ref}.pdf`; the command renames those older names). **No repeated copies** (user, 2026-11-15: "se repite"): deleting only
  renames; `sales:pdf-archive` removes repeated copies ("(2)", "(anterior)", the earlier system's zero-padded
  `Invoice_INV_0005.pdf` when INV_5 has its own). **A modified invoice keeps its earlier PDF** (user, 2026-11-15):
  `Invoice_{Ref}-ver01-modified-{Y-m-d_H-i}-{username}.pdf`, ver02... -- only when what the invoice shows changes
  (`SalePdfArchive::DOC_FIELDS`, or saving the Sales edit form, which covers line-only edits), never for a sale created in
  the same request or an internal update; the current one stays `Invoice_{Ref}.pdf`. `php artisan sales:pdf-archive [--company] [--limit] [--dry]` makes the missing ones.
- **Sale numbers are per company** (2026-10-07): `SalesController::getNumberOrder($warehouseId, $companyId)`
  = the company's own `settings.sale_prefix` + that company's highest number + 1,
  keeping its separator (Ruba INV_3604, KcolTech PP-…). Every place that creates a
  sale passes the location / company (sales, POS, bookings, contracts, online store).
- **Header icons** (2026-10-07): System Settings -> Defaults -> Users -> Header
  icons (whole company) and Profile -> Header icons (each user: Company default /
  Show / Hide), `App\Support\HeaderIcons` + `lib/headerIcons.js`, the topbar uses
  `auth.headerIcon(key)`. POS / Settings / Language keep their older switches
  (pos_settings.show_pos_button, customize_button_visible, show_language) as the
  company value. A new header icon gets a key in both lists. Each user can
  also change the icons' left-to-right order in Profile (2026-10-09; stored
  as `_order` in `users.header_icons`, `HeaderIcons::userOrder()`, topbar
  slots use `auth.headerOrder(key)` as the flex order -- a new icon goes in a
  `tb-slot` too).
- **Login security** (user's rules, 2026-10-27; `App\Support\LoginSecurity`,
  `App\Support\PasswordPolicy`) -- every door obeys it: staff `/login`
  (`LoginController` + `LoginStepsController`, Blade steps `/login/verify` and
  `/login/password`, `WebLogin::complete`), the customer portal
  (`PortalAuthController` + steps in `portal/views/Login.vue`) and
  the old `api/getAccessToken` (it refuses while a step is pending). A new door
  must use it too.
  **Lockout:** 7 wrong passwords in an hour (5 until 2026-11-22) lock that login for **1 hour**, from
  any IP (the per-IP throttle stays); the person and the company's admins get an
  email; unlock in Settings -> Login security or Users (tag "Locked until"), a
  password reset also unlocks. **Standard password:** whoever signs in with one
  (`CompanyLogins` PASSWORDS / ACCESS_PASSWORD or the company's default of the
  type) must choose their own before entering -- except the demos' people
  (`demo_records` users), who keep them to test roles. **Password rules** for
  every password a person chooses (forced change, Profile, reset links, portal):
  8+ with letters and numbers, not standard, not the email, not one of the last
  3 (`password_histories`); passwords an admin sets for someone else are not
  checked (a standard one is forced to change at sign-in). **Two-step
  verification:** per company and user type (Settings -> Login security,
  permission `login_security`, `settings.security_2fa_types`; the SuperAdmin
  follows AdminSystem's), or by the person's own choice (Profile): a 6-digit
  code by email, or the authenticator app (own RFC 6238 TOTP, QR with `qrcode`,
  8 recovery codes) when set up; "remember this computer" 30 days
  (`login_devices`); never for demo people. **Sign-in alerts** (company switch,
  default on): a browser the login never used -> email. Everything goes to
  `login_events`. Way back in: `php artisan murano:login-reset {email}
  [--no-2fa-types]`. The 2FA secret / recovery codes are in `User::$hidden`.
  **Authorization per place (2026-11-20, Hordex's Miguel Barrera):** `users.two_factor_ip` = the emailed code is asked
  from every IP where that login never confirmed one (`LoginSecurity::rememberedDevice` reads `login_events` code_ok by
  IP, whatever the browser); its known IPs sign in with the password only. No screen yet (set by script).
  **An email can belong to several logins** (Hordex's hordex@qnet.com.pe = Miguel Barrera, Manager of Hordex, and Miguel
  Barreda, KcolTech's customer, user 248): a script that looks a user up by email must filter by company and type, or use
  the username.
- **Hostinger allows 20 new MySQL connections per second (its support, 2026-11-04):** over it = `[2002] Operation
  not permitted`. The log showed web requests (no `artisan` trace, no failed scheduled task): each request opens a
  connection, so one user's page with many API calls can exceed it. `App\Support\RetryingMySqlConnector` waits and
  retries, leaving a warning in the log. The cron stays: it runs the backups, reminders and mail.
- **No Hostinger CDN on murano.kcoltech.com (2026-11-18, the user via Hostinger support):** its CDN / WAF (`server: hcdn`) gave
  intermittent 403s that cleared after ~5 minutes (temporary IP blocks; 2,150 403s a day on `GET /next`), so it was switched off:
  Laravel answers straight from the origin (`server: LiteSpeed`) and sees the visitor's real IP. If a 403 comes back, check the
  `server` header first (hcdn = the CDN is on again). The office IPs 50.254.87.110 and 38.140.244.18 are allowed in Hostinger's WAF.
  hPanel still lists the subdomain as a Node.js / Vite app (failed deployments): unused -- Laravel runs on PHP -- and Hostinger can
  only remove it by deleting the whole site, so it stays. Hostinger's assistant suggested a "Vite index.html fallback" twice: wrong for Murano.
- **Work after the answer (2026-11-10):** notices by email and the POS receipt PDF run with `dispatch(...)->afterResponse()`.
  Apache's mod_php (XAMPP on a developer PC) can't end the request first: "Open register" waited 16 s for the email.
  `App\Http\Middleware\ReleaseResponse` (global) declares the body's length + `Connection: close` there, so the browser has its
  answer at once; it does nothing where PHP-FPM / LiteSpeed end the request themselves.
- **A developer PC never emails real people (user's rule, 2026-11-10):** the morning's copy brings the companies' real mail servers and
  recipients, so every email sent through Laravel on a PC whose database is `dbmurano` goes to **juanlock@kcoltech.com** instead, with the real
  recipients in the subject (`[DEV -> ...]`) and in the log (`App\Support\DevMailGuard`, `MessageSending` listener in `AppServiceProvider`).
  `.env` `MAIL_DEV_TO` changes the address, `MAIL_DEV_TO=log` sends nothing. Production (another database name) sends as always.
- **Production server tasks (2026-10-27):** the Laravel scheduler needs the
  hPanel cron `/usr/bin/php <PROD_PATH>/artisan schedule:run` (Hostinger has no
  `crontab` command). **It runs every 10 minutes for now (user's choice,
  2026-11-04):** a task with a fixed time must be on a multiple of 10 minutes
  or it never runs. **Marketing's `scheduling_enabled` stays 0 and no campaign
  is scheduled (2026-10-27, demo campaigns reached real customers when the cron
  first ran): never turn it on or run a demo with campaigns without asking. **Production's PHP disables
  `proc_open`, `exec`, `popen`, `shell_exec`**: without `proc_open` the
  scheduler runs each task in-process (`Console\Kernel` `$cmd` ->
  `schedule->call(Artisan::call(...))`), and nothing on the server may rely on
  Laravel's `Process` / `exec`. It runs the queue (`queue:work --once`),
  reminders, Email Office / Helpdesk mail, `murano:server-backup` (03:20: a
  gzipped dump -- mysqldump when exec exists, else pure PHP -- into
  `~/murano_backups/`, outside the website, 14 kept) and
  `murano:error-digest` (07:00: yesterday's log errors emailed to the
  SuperAdmin). Logs rotate daily (`LOG_CHANNEL=daily`). Every task's result goes to
  `storage/logs/scheduler-YYYY-MM-DD.log` (`Console\Kernel::runLogged`, 2026-11-04:
  `Artisan::call` hid failures and the backups stopped unnoticed), failures also to the
  main log; a failed `murano:server-backup` emails the SuperAdmin. Install-wide
  integrations (WooCommerce, Google Sheets, QuickBooks, ZATCA, Google Calendar,
  webhooks, customer-display broadcast) neither schedule tasks nor queue jobs
  unless some company uses them (`ModuleFlags::anyCompany`, `enabled()` per
  company, `DispatchWebhooks::shouldQueue`). The base's old `database:backup` is no
  longer scheduled (it ran every minute).
- **Network security** (user's rule, 2026-10-16): per company (Settings ->
  Network security, permission `network_security`, default off; on for
  KcolTech). Staff (admin / employee logins) can use the **admin panel only**
  from the company's networks (`settings.network_allowed`, IPs or CIDR ranges)
  or from an **approved computer** (key in the HttpOnly cookie
  `murano_device`, hash in `trusted_devices`; admins approve / remove). Checked
  at sign-in (`LoginController`) and on every staff request (`Is_Active`) via
  `App\Support\NetworkAccess`. Never applies to the SuperAdmin, customers,
  suppliers, the store, websites, portfolio, online booking or the portals.
  Users follow the company default unless `users.network_access` says
  `restricted` / `anywhere`. Production needs the server to pass the
  visitor's real IP (Hostinger proxy) before turning it on there.
- **PayPal module** (user's rule, 2026-10-19): customers pay invoices into
  the company's OWN PayPal account. Business Module `paypal`, **off by
  default** (`ModuleFlags::DEFAULT_OFF` / modules.js `defaultOff`), on only
  for KcolTech; Ruba, New Era and Vanclem stay off until asked. Settings ->
  PayPal (`paypal_manage`, `paypal_settings`: Client ID / encrypted Secret,
  sandbox / live, webhook id, deposit account). The "Pay now" page is
  `/pay/{sale}` (relative signed link on `PublicUrl`,
  `PayPalInvoicePayment::payLink`; `{pay_link}` tag in invoice email / SMS /
  WhatsApp, "PayPal pay link" in the Sales row menu); a capture is recorded by
  `PayPalInvoicePayment::record()` (one transaction, once per capture: payment
  method PayPal, account balance, sale paid / status, `paypal_payments`).
  `PayPalService::forCompany($id)` = that company's keys; the online store's
  checkout still uses `store_settings` (not multicompany yet).
- **Hospital = commerce (user's rule, 2026-10-21, replacing 2026-10-20's
  "hospital without Sales / Purchases / Suppliers"):** a patient IS a
  customer (`patients.client_id`, `App\Services\PatientClient` from the
  `Patient` saved hook: same email + company = same customer, else a new one
  with its login); a hospital bill IS a sale (`hospital_invoices.sale_id`,
  `hospital_payments.payment_sale_id`, `App\Services\HospitalSale`:
  medicines = their products with stock, other lines = the company's
  HMS-* service products; accounting comes from the sale, the hospital no
  longer posts its own entries); medicines are bought from suppliers. The
  hospital type has Sales, Purchases and Suppliers on (`BusinessTypes::EXCLUDE`
  = POS only); its demo has pharma suppliers, purchases and bills as sales.
- **Hospital phase 1 (user's analysis, 2026-10-25):** Hospital ->
  **Configuration** (`hms_setup`, `HospitalSetupController`): the company's
  shifts with their hours (`hms_shift_types`, `HospitalShifts::types()` --
  never the fixed constants), floors (`hms_floors`, map grid), rooms / offices /
  ER / nursing... (`hms_rooms`, position on the map) and beds in rooms; floor
  map editor (`FloorMap.vue`) + "Build from the wards" (`HospitalLayout`).
  A bed freed by discharge / transfer / ER close goes to **cleaning**
  (`HospitalBed::release()`), never straight to available; one click marks it
  clean. The admission desk is compact (patient / triage / destination on one
  line, windows for a new patient, the consultation data and a visual bed
  picker on the floor maps). In a hospital company the side menu starts hidden
  and every hospital screen shows the role's forms as buttons
  (`hospitalNav.js`, `HospitalQuickNav`, `/hospital/home`). Printouts: visitor
  pass and patient wristband with the record barcode (`hospitalPrint.js`).
- **Hospital phases 2-4 (2026-10-25):** the stay's administrative file and
  account (`HospitalAccount`, Admissions -> $: origin, coverage, consents,
  deposit, close -> one invoice with insurer / patient split, DRG rates); the
  clinical chart (`ClinicalDrawer.vue`, `HospitalClinicalController`: Kardex
  with wristband scan, SOAP notes, vitals, care / diet orders, consults,
  discharge plan, epicrisis; discharge keeps the bed until "Empty bed") and
  the **Control tower** (`/hospital/control-tower`). Lab: an inpatient's
  order is at least urgent, critical values alert until someone presses
  "Seen" (`critical_seen_at`), images / reports are private files
  (`files/company_{id}/lab/`). Shifts: Plan month / semester repeats a model
  week with rotation (`hms_shift_plans`, undo from today on), coverage
  calendar and the bell alert. **Patient portal** = the customer portal's
  "My hospital" (`PortalHospitalController`, only when the customer is a
  patient): the day's status the nurses publish (never diagnoses, results or
  medication), diet, visit hours, discharge prescriptions / home care /
  videos (Configuration -> Patient portal), appointments;
  `hospital:appointment-reminders` emails the patient 24 h before.
  **Doses: only today's can be recorded** (`HmsMedicationDose::recordableToday`);
  past days' unrecorded ones become `missed` ("Not given (not recorded)",
  `markMissed()` on opening the sheets + nightly command). **My round**
  (`/hospital/rounds`, `HospitalRoundsController`): the doctor's / nurse's
  patients of the shift on the floor plan with the numbered route, a card per
  patient (suffers from, allergies, today's doses, care due, vitals, recent
  labs) and the visit modal (`RoundVisit.vue`: Today / Nursing -- doses, care,
  vitals, "report a change" = nursing note (`hms_progress_notes.kind`) /
  Doctor -- SOAP and prescription on the active treatment).
  **Admission window + triage (user's rules, 2026-10-25):** the window
  (Admission) registers the patient, the money (private / public insurance, or
  a credit card = type + last 4 digits only) and why they come; arrival type
  (`er_cases.pathway`): **emergency** -> waiting for triage (the desk can't put
  them in a bed), **critical** -> an ER bed now, registration and triage
  completed after the patient is seen ("Registration pending" / "Complete
  registration"), **scheduled** (referred, e.g. surgery) -> must come with the
  money, waiting for a bed, no triage. **Triage** (role Triaje, `hms_triage`,
  `/hospital/triage`, `HospitalTriageController`): call the patient, vital
  signs, weight, height (BMI), reason, allergies / chronic / usual medication,
  level 1-5, send to a free ER bed. **Without financial data an emergency
  patient is never admitted to a ward** (`ErCase::hasFinancialData()`: desk
  call-in to a ward bed and ER close as "admitted" refuse it): waiting room or
  ER bed until sent home. The window's money goes with the stay
  (`Admission::payerFromArrival`, `admissions.card_type / card_last4`) and **at
  discharge a stay with insurance and / or a card is closed and paid**
  (`HospitalAccount::settleAtDischarge`: insurer's share = insurer payment,
  patient's share = the card, or the insurer when there is no card; invoice
  paid). Without financial data the account stays for the cashier.
  **Hospital demos stay alive** (`App\Support\HospitalDemoDay`,
  `php artisan hospital:demo-day`, daily 00:15, companies with hospital demo
  data): today's roster copied from the last day that has one, patients
  shared out among doctors / nurses, and four example stays (treatment, doses,
  diet, vitals, progress, labs with a critical glucose, interconsultations).
  A doctor's My patients also lists the inpatients they attend.
- **Transport agencies = Locations (user's rule, 2026-11-03):** each agency
  (`transport_locations` kind agency) has its warehouse
  (`transport_locations.warehouse_id`, `App\Support\TransportAgencies::sync`)
  -- sales, cash registers and users per agency. Its ticket office sells on
  the POS with a login of role **Terminal POS** (POS, own sales, customers,
  its register; home `/pos`) assigned to that agency only; only logins with
  every location (Manager, IT Admin) see all the agencies. The tourism type
  has POS and no Portfolio / Website / Gallery (its own website embeds the
  Murano forms). Demo: route tickets (`PAS-{route}` service products, sold at
  the origin agency), a cashier per agency (`{slug}-pos-{agency}@kcoltech.com`),
  passengers, and ticket sales filled up to the current hour by
  `TransportDemoDay::tickets` (`demo:daily`).
  **Is each trip worth it? (user's rules, 2026-11-04):** the dashboard's "Profit by
  route" block (`TransportProfitPanel.vue`, `App\Services\TransportProfit`, permission
  `transport_profit`): profit = tickets (`transport_tickets.price`) + parcels - crew pay -
  payroll (pilots', hostesses' and administrative staff's `employees.basic_salary` / 30, shared among each day's
  trips) - fuel - maintenance - depreciation - tolls - agency (`transport_locations.daily_cost`,
  S/ 50 a day at Turismo, shared among that day's departures; idle days in the totals) - meals (`settings.transport_meal_cost` per DELUXE (VIP) ticket sold, none for regular seats: snack and drink, S/ 10 at Turismo; user's rule, 2026-11-05). Maintenance and depreciation go by km (the
  bus's cost per km x the route's km; depreciation = (price - residual) / useful life);
  fuel = the trip's real `fuel_cost`, else the bus's cost per km, flagged estimated; tolls =
  the trip's `transport_tolls`, else the route's `toll_cost`, flagged expected; missing
  data is listed, never guessed. A scheduled trip is "pending", not a loss. Buses have
  `seats` (POS blocks the seat over the limit; no seat map yet) and cargo limits;
  **parcels** (`transport_parcels`, `/transport/parcels`) are registered with the box's
  measures and refused when they don't fit; they do NOT go through Sales or the cash register
  yet. **Supervisor** role, one login per agency (`{slug}-super-{agency}@kcoltech.com`,
  `TransportAgencies::supervisors`, home `/transport/today`): runs, cancels or reschedules
  its agency's departures (`transport_trip_decisions`); rescheduled passengers keep their
  ticket, a cancellation lists who is affected, no refund and no email.
  **Transport works like an airline (user's rule, 2026-11-04):** a trip has stops
  (`transport_route_stops`, `App\Support\TransportLegs`): the Lima -> Chepén bus reaches Trujillo
  and leaves 25 minutes later, selling the seats emptied, so a seat is taken PER STRETCH and a
  short stretch is a ticket on a long trip (one set of costs; occupancy = passenger-km /
  seat-km). A ticket product `PAS-{route}` is the passenger's stretch; `PAS-{route}-VIP` = 20 %
  more, VIP seat (`vehicles.vip_seats`, the first N; `seats_lower` = first floor). A regular ticket
  gets a VIP seat only when no regular one is left. Boarding pass with a QR
  (`lib/transportPrint.js`), read at `/transport/boarding`. Parcels are sales of the agency
  (`App\Services\TransportParcelSale`); who registers one gives date, destination and measures, the
  system picks the first bus with room (`App\Services\TransportParcelAssign`, `transport:assign-parcels`) and the
  customer gets an estimate of 1 to 3 days; with cargo type, guide and public tracking
  (`/encomienda/{token}`, no names or prices). Every Nth trip free
  (`settings.transport_loyalty_every`, a notice + the line discount by hand). The workshop:
  `/fleet/parts`, `/fleet/plan` (due by km and date, alerts), parts used on each job.
  Payroll type `monthly` = a week's share of `basic_salary` + trips.
  **Charts on the dashboard (2026-11-05):** tabs "Indicators" and "Risks" (`TransportIndicatorsPanel.vue`, `App\Services\TransportIndicators`, permission
  `transport_profit`, same figures as Profit by route; the thresholds in `RISK` are ours, not the owner's) and tab "Complaints" (`TransportClaimsPanel.vue`,
  `App\Services\TransportClaims`, `forms_view`, section `transport_claims`): counts from the company's complaints-book form, never who complained or what they wrote.
  **337 of Turismo's complaints imported from the old forms system had their answers one field off** (the Agency field held the reason...): corrected on 2026-11-10
  (migration 2026_11_10_160000, user's yes); each corrected row keeps its original data in `form_submissions.notes` (Forms -> a submission -> "Ver original",
  forms_manage only); `down()` puts the originals back. `TransportClaims` keeps `LEGACY_KEYS` only as a fallback. Shared: `lib/transportCharts.js` (`useFitHeight`), `TransportChartBlock.vue`, `TransportStrip.vue`.
  **Departures report (2026-11-05):** tab "Reporte de salidas" (`TransportDeparturesPanel.vue`, `App\Services\TransportDepartures`): the content of Turismo's own Excel report per agency, designed as a board, not a copy of the sheet (user's rule): key figures, one row per bus with its boarding points in the client's codes (`transport_trip_boardings.label`), occupancy bar, small charts; a day with only demo trips or none shows the client's latest report;
  boarding points with their time per trip (`transport_trip_boardings`), the day's price (`transport_day_prices`, no screen yet). A trip from the client's report has
  `reported_passengers` / `reported_income` instead of tickets (none are made up); `TransportProfit` counts them. The client's answers (user, 2026-11-05): P.N. = terminal Puente Nuevo, T.Olivos = Terminal Los Olivos,
  toll and fuel are per stretch (they say: by distance and diesel cost), only 4 buses have deluxe seats, the fleet is 19 vehicles. Still open: where a report's buses go
  (Lima -> Chiclayo and back is our assumption), what CV is (stored under Cavassa, a guess), which 4 buses are deluxe (all still say 15), the 2 buses missing (17 loaded), Chiclayo's toll and fuel. The Risks thresholds are reviewed on 2026-11-16.
  **Vehicle monitoring (user's rules, 2026-11-06):** a trip's control points = its boarding points (else the route's origin), its stops and destination
  (`App\Services\TransportControl`, `TransportControlController`). **My trip** (`/transport/my-trip`, `transport_report`, pilots' and hostesses' home, made for the phone): "I left",
  "I arrived" **with a photo, always** (taken with the phone's camera, private, `files/company_{id}/transport/`), incidents. **A pilot never reports with the bus moving:** the screen is
  covered and the server refuses it (`drivingBlock`: no location, speed over 5 km/h, or moved since the last position); the hostess can. The phone's GPS (only during a trip, page open:
  the browser stops with the screen locked; needs HTTPS) sends every 45 s (`transport_vehicle_positions`, kept 30 days, `transport:prune-positions`), detects arrivals (stopped within
  600 m twice; the photo is then asked for) and departures. **Control board** (`components/TransportLiveBoard.vue`, `transport_monitor`; dashboard tab and `/transport/monitor`, one screen): the buses on
  the map with destination and delay, a list with the expected arrival and last report, photos, incidents; a hollow marker = no live position, the last terminal reported; a red line only for a
  breakdown or accident. `/transport/monitor` also has punctuality by route / bus / pilot. The first departure puts a trip on the road, the last arrival completes it; planned times are never changed. Late = over 10 minutes (ours, not the client's). Terminal coordinates are
  approximate and 8 places have none: until corrected, GPS detection misses or is off. A bus's own GPS (`source` = device) is not connected yet.
  **Emulated, on a developer PC only (2026-11-06):** `php artisan transport:monitor-demo` (`--loop` keeps the buses moving, `--clear` removes it; refuses any database but `dbmurano`; a Wake-up wipes it, run it again). My trip shows a GPS
  simulator on `.local` / `.test` / `127.*` / `localhost`, since the browser gives no location without HTTPS. **Open:** today a terminal has no warehouse, staff or parcels: tickets, parcels and logins are per agency; the user describes a terminal as a small premises that stores the parcels for the next route, where passengers get on and off.
  **Daily departures (user's yes, 2026-11-10):** `/transport/daily` (`TransportDaily.vue`, `TransportDailyController`, permissions `transport_departures_view` /`n  `_manage` (Supervisor, IT Admin, Manager) / `_reopen` (IT Admin, Manager)): the agency's day replaces the client's Excel. No schedule table: the day is copied from an earlier one`n  (times, routes, buses, boarding points); passengers / amount come from the POS tickets unless typed (`reported_*`); toll = one `transport_tolls` row "Reporte diario"`n  (other toll rows count, never lower); fuel = `fuel_cost`. **Close day** = one transaction: trips confirmed, the day's rows and totals kept in `transport_day_closures`,`n  then the private PDF (`files/company_{id}/transport/daily/`, `pdf.transport_daily`, landscape) and the email to `settings.transport_daily_emails`; a closed day is locked`n  (423) until reopened with a reason. A day with tickets / parcels on a trip: that trip is cancelled from Today's departures, not removed here.`n  **Pilots' fatigue (user's rules, 2026-11-13; replaces the sum of hours, which gave 14,569 h a year):** `App\Services\PilotFatigue` --
  alerts at the wheel: more than 12 h in a row (trips < 60 min apart = one stretch), 30 h in any 48 h, 46 h in any 72 h, no swap
  with the copilot on a trip over 6 h, two buses at once; limits per company in `settings.transport_fatigue` (the pencil in the
  list, `transport_manage`). At the wheel: short trip = first pilot of the crew; long trip = first pilot until the swap
  (`transport_trip_swaps`), the copilot after; no swap on record counts the first pilot all the way (demo trips and trips from
  2026-11-14; older ones count as swapped at half way). The swap is confirmed from **My trip** ("Cambio de piloto" card, bus
  stopped, `POST transport/control/trips/{id}/swap`) and shown on the control board (strip "Cambio atrasado", icon per bus).
  `PilotFatigueList.vue`: count per pilot in the period, a click = why (rule, dates, hours, trips). **Supervisor de flota**
  (role + login `{slug}-flota@kcoltech.com`, `TransportAgencies::fleetSupervisor`, permission `transport_fleet_board`, home
  `/transport/fleet-board` = pilots' alerts, control board, transport board; fleet maintenance; no money). **The demo's crews**
  (`TransportDemoDay::crew`): 2 pilots + 1 hostess at the origin agency and rested 10 h, never on two trips; new demo crew are paid
  per trip with no salary (profit unchanged); 1 trip in 40 a tired pilot, 1 long trip in 25 without swap.
  `php artisan transport:demo-day --company=ID --crew` remakes every demo crew (6 pilots had 1,017 overlapping trips).
  **Mi agencia (2026-11-11):** `/transport/agency` (`TransportAgency.vue`, `TransportAgencyController`, permission `transport_agency_view`: Supervisor, IT Admin,
  Manager): the agencies of the user's locations only -- summary (today / period, no profit or costs), parcels (`transport/parcels/board`, which follows the
  same agencies), complaints (`TransportClaims::compute` with the agency's and terminals' names) and incidents (`transport_trip_reports`: see, and create on a
  trip of theirs). Daily departures has "Todas las agencias" and Historial as a toggle in the table. The Turismo demo (`TransportDemoDay`) fills 60 days back
  and a week ahead with the client's own daily plan (`schedule()`), crew, control-point times and incidents (`control()`), parcels near the S/ 250,000.
  Dates shown on screen use `useFormat()` (`date`, `dateTime`, `dayMonth`): the company's format, never one written in the page.
  **Dashboard tabs in the owner's reading order (2026-11-11), the first one opens:** Resumen del negocio (follows the date filter since 2026-11-12: "Todos" = the month in progress + the
  last 12 months; a filter = the period's figures, the chart by day up to 62 days, else by month; "today" stays today; a click / double click on a
  bar or the line opens "por qué este monto": income and costs by kind, profit, routes, ▲▼ vs the bucket before; from `TransportProfit`), Reporte de salidas, Rentabilidad por ruta, **Gastos** (`TransportExpensesPanel.vue`, `App\Services\TransportExpenses`:
  the trips' costs by kind + Accounting -> Expenses of the agencies' locations, trend and vs the period before), Indicadores, Riesgos, Encomiendas,
  Reclamos, Tablero de control, Tablero de transporte. No "General" tab.
  **The owner's figures (2026-11-04):** the dashboard's "Business summary" block
  (`TransportOwnerPanel.vue`, `transport/owner`, section `transport_owner`): income and
  tickets today / month by agency, today's trips, the month's fleet costs, best-selling
  routes, what falls due on the buses; needs the `dashboard` permission (a pilot's
  `transport_view` never shows money). **Turismo Cautivo's menu has six groups**
  (migration 2026_11_04_121000): Pasajeros, Encomiendas (only the sales' shipments
  until that module exists), Flota y Logística, Back Office, Módulos adicionales,
  Configuración.
- **Call center module (user's request, 2026-11-17, Alo Mundo 1016):** Business module `callcenter` (off by default, on for the
  call_center type; Alo Mundo keeps only callcenter, customers, sales, hrm, recruit, helpdesk, forms). Screens `/callcenter/*`:
  Indicadores del piso, Mi campaña (agent), Campañas, Leads (+ import), Registro de llamadas, Turnos de agentes, Calidad,
  Facturación a clientes, Central telefónica -- one permission each (`callcenter_*`; Manager without `callcenter_telephony`).
  Two kinds of call center: **from the screen** (the agent takes an active campaign and asks for the next lead) and **through a
  telephone exchange** (click to call = the company's dial address with {extension} / {phone}; the exchange posts each call to
  the public `api/cc-hook/{token}`, Asterisk / Twilio names accepted). A campaign selects its leads by age, sex, location, source
  and the import's extra columns (`App\Support\CallCenter::leadsQuery`), "Cargar leads" fills `cc_campaign_leads`; **a lead goes
  to one agent only** (`CallCenter::claimNext`: one `UPDATE ... LIMIT 1`; released after 15 min without saving), retries /
  callbacks per the campaign. Agent sessions (work / pause with reason, heartbeat 30 s) feed shifts, indicators and billing per
  hour. Billing = a sale to the campaign's client (product `CC-SERV`), per agent hour / call / sale. Lead import: Excel or CSV
  (";" and Windows-1252 too), columns matched on screen, bad rows skipped with their reason, duplicates by phone (last 9 digits)
  updated or skipped. Agents = employee logins whose role has `callcenter_work` (an admin login is never an agent).
  Demo: `php artisan callcenter:demo --company=1016` (supervisor + 3 agents `Alomundo-supervisor|agente1..3@kcoltech.com`,
  4,000 leads, campaign "Seguros de salud", 6 working days of calls; everything in `demo_records`).
- **Distribución B2B module + HORDEX EIRL (user's request, 2026-11-20; DEV ONLY until the user says "súbelo"):** Business module
  `b2b` (off by default, on for the factory type): selling to retail chains (Cencosud, TMH / Promart, Sodimac...).
  `/b2b/dashboard` (to collect / overdue, sales of the month and the last two years by chain = the base of each chain's
  rebate, the year's detracciones and deductions), `/b2b/guides` (remission guides: carrier, plate, SUNAT catalogue 20
  reason, delivery point, PO; a guide takes its goods out of the warehouse, cancelling puts them back; tick guides of one
  client -> ONE sale with IGV 18 %, series E001), `/b2b/collections` (an invoice settled in lines: bank deposit, SUNAT
  detracción, the chain's deductions -- `b2b_concepts` with their %), `/b2b/kardex` (the earlier system's stock card,
  read only), `/b2b/setup` (series + counters, carriers, delivery points, payment terms, concepts, reasons). Permissions
  b2b_view / guides / invoice / collections / setup. `App\Support\B2b`, `B2bController`, migration 2026_11_20_150000.
  Numbering: `settings.b2b_settings.next[series]` (Hordex had a mistyped E001-572000, so never max()+1).
  **HORDEX EIRL** (RUC 20536725661, Cal. Pedro Dulanto 172, Barranco; company 1027 on Thundera's dev; logo pending from the
  user; logins hordex-*@kcoltech.com): its earlier Laravel 8 app (`D:\WEBSITES-LOCAL\HORDEX.LOCAL`, database
  `c2111853_hordex`) is imported by `php artisan b2b:import-hordex --company=ID [--fresh] [--dry]` (repeatable,
  `b2b_legacy_map`; sales per year match to the cent; guides older than 2025 without an invoice = "closed"). Its screens
  follow Hordex's compact way (user, 2026-11-20): the list on the left and the form on the right, one-line dense rows,
  hover highlight, zebra, amounts right-aligned with tabular digits, status as a coloured dot.
- **Employee details: View / Edit per tab** (`employee_tab_{tab}_{view|edit}`,
  Roles -> HRM -> Employees; edit needs view), enforced server-side by
  `App\Support\EmployeeTabs` (also the company + own-record boundary for the
  endpoints behind the tabs). A new tab on that page gets its own pair of
  permissions.

### User manual (user's rule, 2026-10-07)

- **In-app manual**: the header **book** icon (`manual` header-icon key)
  opens `components/ManualDrawer.vue` -- **This page** (the entry / sections
  for the screen in use) or **Whole manual** (with search), in English or
  Spanish (follows the app language, switchable in the drawer). Content:
  `resources/src/manual/manual.js`, one entry per module with `module`
  (company switch, `config/modules.js`), `perms` (any) and screen `paths`;
  sections can narrow those again. A user only sees what their company has
  turned on and their role allows.
- **The manual is updated ONLY when the user asks for it** (user's rule,
  2026-10-24, replacing the 2026-10-07 "every change updates the manual in
  the same session"): changes to modules, forms, screens, roles or
  permissions do NOT touch `manual.js` nor the overview by themselves, and
  Pa Llevar skips its manual step unless the user asks. When asked, the
  entry is written in English AND Spanish; a new module gets a new entry.
- The overview by company and role (`KT-TOOLS/Manual/murano_user_manual.html`
  + `.pdf`, `node KT-TOOLS/Manual/export_pdf.cjs`) likewise only on request.

### Online Store vs Website Management (user's rule, 2026-10-06)

- Two separate modules, each with its own menus, options and files:
  **Online Store** (the shop: store_settings, files/company_{id}/store/) and
  **Website Management** (the company website: `App\Models\WebsiteSetting`,
  files/company_{id}/website/ -- own name, logo, favicon, SEO, top bar/footer,
  social links, menus). **Imported websites live in
  `files/company_{id}/website/sites/{name}/`** (`SiteImporter`; moved out of
  `store/sites/` on 2026-10-07 -- nothing of the website goes in `store/`).
  Their pages are edited in Website -> Pages (`SitePageEditor`): texts,
  pictures, links and, since 2026-10-07, **Sections** -- the blocks the menu
  jumps to (`#x` -> `id="x"` or class `x`) and blocks with an embed, edited as
  HTML (+ "Use our booking calendar" = `/book?company={id}&embed=1`). Company
  admins can't add scripts / event handlers there; only a SuperAdmin can. Same settings page (`StoreSettings.vue`), scope from
  route meta (`/store/settings` vs `/website/settings`).
- **Each company's online store is its own (2026-10-27):** storefront, cart,
  checkout, store account, payment gateways, wallet, returns and their emails
  read `StoreSetting::current()` (the company of the website path / domain /
  `?company=`, remembered in the session for the cart and checkout calls; the
  store customer's company; a staff user's acting company) -- never
  `StoreSetting::first()`. Order-bound code uses
  `StoreSetting::forWarehouse($order->warehouse_id)`.
- **The public storefront shows only its company (2026-11-25):** `/online_store/shop` listed every company's products
  (651, prices included) and the footers other companies' pages. `App\Models\Concerns\ScopedToStoreCompany` (Product,
  Category, SubCategory, Brand, StorePage) limits every query while `store.company_id` is bound -- by `EnsureStoreEnabled`
  and `WebsiteCompany` only, never in the admin panel / API / console. A new storefront model with `company_id` uses it.
  A link with `?category=` or `/product/{id}` opens that record's company store (`FrontPage::explicitCompanyId`).
  **Each store opens in its own language** (`store_settings.language`; `SetStoreLocale`): the visitor's pick is kept per
  store (`store_locale_{company}`), the shared `locale` session / cookie of the admin panel no longer decides it.
  Shipping zones / methods have no `company_id` yet (install-wide): make them per company before a store uses them.
  **A store page is 404 unless its company is known, is not 999 and has the Store module on** (user's security rule,
  2026-11-25: `/online_store` from a new PC / private window showed the install's own "StoreX" store; `EnsureStoreEnabled`).
  The company comes from the website path, the domain, `?company=`, a category / product link, or the cookie
  `store_company` (the last store visited, shared by the website and store pages, which use different session cookies).
  **HORDEX's store is live (2026-11-25):** `/hordex`, grocery template, Spanish, cash only (COD / pickup), 16 finished
  products with basic drawn images (`files/company_1027/products/demo/`, to be replaced by Hordex's photos).
- Website pages (front page with our website theme, CMS pages, gallery,
  contact) render with `WebsiteSetting::applyTo()` and `$website = true` (no
  cart / search / shop category bar / shop sign-in); shop pages keep the
  store's settings. `StoreFrontController::website()`.
- **Each website has its own address**, never `/online_store?company=ID`:
  `website_settings.url_path` (Website settings -> Branding -> Website URL,
  e.g. `/kcoltech`, `/kcoltech/pages/{slug}`, `/gallery`, `/contact`; route
  groups per path in `routes/web.php`, `WebsiteCompany` middleware). Build
  website links with `App\Support\WebsitePaths::url($rel, $companyId)`; old
  `?company=` links 301 to the website address. New companies get a path from
  their name (`WebsitePaths::suggest`), system first segments are refused.
- **An import never loses the current website** (2026-10-06): before
  Front page -> Import replaces the imported site, `App\Services\WebsiteSnapshots::take()`
  copies it to `files/company_{id}/website/snapshots/{stamp}/` (table
  `website_snapshots`); Front page -> "Saved websites" lists them (Preview /
  Use this / Delete).
- **Theme-only tabs** (user's rule, 2026-10-06): Hero, SEO, Top bar & footer
  and Social links show only when the front page uses our website theme; with
  an imported website they are hidden (it brings its own tags, header, footer
  and social icons). Website settings then shows Front page, Homepage blocks
  and Branding (Website URL, name, logo).
- **Gallery** and **Portfolio** are their own modules: Gallery (`/gallery`,
  files/company_{id}/gallery/) and ONE Portfolio (the Portfolio module -- the
  old store_portfolio_* tables were merged into it; the website's Portfolio
  section reads `portfolio_projects`).
- **Portfolio tablet catalogs** (user's rule, 2026-10-25): besides the website
  portfolio, a company has as many full-screen dark catalogs for a tablet
  handed to the customer as it needs (`portfolio_catalogs`, Portfolio ->
  Tablet catalogs, header button "Catalog" like POS, page `/c/{key}`): type
  **menu** (restaurant / food: slider on top, group buttons, 2-column grid of
  dishes) and **models** (salon / barber: the catalog's steps, e.g. Woman / Man,
  Adult / Child, filter the services). Dishes / services are Products (picture,
  name, price from there). An order = one transaction (`CatalogOrderService`):
  a POS held order (draft_sales, charged from POS -> Recent drafts) + a Kitchen
  ticket on that draft (`kitchen_orders.draft_sale_id`, source `tablet`) moved to
  the sale when the cashier charges it. Demos: `php artisan portfolio:catalog-demo`.
  A catalog speaks its company's language (`settings.default_language`; New
  Era = English: Men / Women, Adult / Kids). An item can have **model photos**
  (`portfolio_catalog_items.photos`, editor -> "Models": upload, take a photo
  with the device camera, or paste a web link -- an image or a page's og:image,
  public addresses only; saved as JPEG max 1600 px, EXIF-rotated): tapping the service
  picture on the tablet shows them, the customer picks one ("Model N" + photo on
  the order line). New Era's barber demo photos are CC0 (Wikimedia Commons,
  `files/company_3/portfolio/models/barber/CREDITS.txt`).

## Frontend Conventions

(Reloaded by Wake-up, like the Development Standards.)

- **Warehouses are scoped by the model (2026-11-05).** `Warehouse` has a global scope `company` on routes behind `auth:api` (like `Account`): an Admin sees their
  company's, a SuperAdmin the picked company's, AdminSystem all. Relations to a warehouse use `->withoutGlobalScope('company')`: old `product_warehouse` rows (1,305) point to other
  companies' warehouses and must not come back null. A new relation to Warehouse does the same.
- **Documents speak the company's language (2026-11-05).** `SetPdfLocale`: company's `default_language` on PDFs and printed documents (`resources/lang/{locale}/pdf.php`). Email and SMS
  templates: pool 999 per locale, Spanish rows now in Spanish. Bare `__('text')` keys: `resources/lang/es.json`.
- **Board cards are coloured (user's standard, 2026-11-26):** the key-figure cards of every board (`TransportStrip`) each
  have their own soft colour (navy, orange, teal, purple, green, blue, magenta), the label and the figure centred in that
  colour, no vertical line on the left. Every board shows its objective at its foot on a tinted box (`ReportSourceBar` GOALS),
  and a board that does not follow the date filter hides it (`Dashboard.vue` NO_DATE_TABS).
- **Money is always shown the same way (user's rule, 2026-11-27, `lib/moneyColumns.js`):** every table or detail with money
  has a group **Ingresos** (Pasajes, Encomiendas, Excesos, Total) and a group **Egresos** (Combustible, Peajes, Personal =
  planilla + pago por viaje, Depreciación, Otros = mantenimiento + agencia + refrigerios, Total), then **Ganancia / Pérdida**;
  "Egresos", never "Gastos"; Ingresos header green, Egresos orange. Headers: the first column and every header that stands
  alone or groups others (Ruta, Pasajes, Ingresos, Egresos, Ganancia) bigger and bold; the sub-headers under a group smaller. A cost without real data shows 0 with the
  `lib/transportNoData.js` helper. `TransportProfit` gives each trip `income.tickets / parcels / excess` apart.
- **Board exports (user's rule, 2026-12-01): the PDF is a print screen, the Excel is the one that gets customised.** The PDF
  of any board = what the user sees on screen, on one A4 landscape page (`lib/screenPdf.js`, html2canvas + jsPDF; the
  Dashboard's tab bar has a PDF button for every board; a board's own PDF button calls the same) -- never a text-only PDF.
  The Excel looks like the board (one value per cell, never several figures in one cell) and has options -- header with the
  date, colours, cards, another layout -- that each user's choice keeps (`components/ExcelOptionsButton.vue`, saved in
  `users.ui_preferences` key `xlsx.<board>`). Done: Ventas (como el tablero / planilla de Mayte), Producción (PDF), Programación
  (Excel one value per cell). Elements with class `no-print` are left out of the capture.
- **The boards' top (user's rule, 2026-12-01):** the dark bar holds ONLY the group titles and the boards' names. Under it, one
  tools line: "Filtrar por fecha" on the left; on the right the board's own buttons (Completar, Excel, Por Origen...), then
  the direction (Ambos / LIM → CIX / CIX → LIM, `lib/boardDirection.js`, boards with two directions), ONE PDF (the screen
  capture, with "una hoja / varias hojas / una dirección por hoja") and A− / A+. A board sends its buttons there with
  `<Teleport to="#bt-tools-slot" defer :disabled="!inBoard">` (`inject('boardTab')`); it never shows a second PDF button.
- **Every input form has the same layout (user's rule, 2026-12-02), from the employee's "Información general" tab:** the
  label on the LEFT of its field in ONE line (shorten a long label; it ends in "…" with the full text on hover), low rows,
  sections as `<h3 class="sec-h">` (a tinted band in the company colour). Global in `assets/theme.css`: every
  `.page .ant-form-vertical` form item at least 300 px wide switches to it (container query); narrower ones (phones,
  narrow grid cells) keep the label on top; `class="form-stacked"` opts a form out. A new form: one field per row in
  narrow panels (no 2-3 column grids under ~600 px), never a manual " *" in a label (antd marks required fields).
- **A dashboard fits one screen (user's rule, 2026-11-05).** Almost never a vertical or horizontal
  scroll: compact it, or move the rest to another tab. The critical information holds the center. No
  explanatory text on the board: it goes in an (i) popup (`a-tooltip`) or is cut down. Only a super critical
  message goes in the center, in ONE line on a red background; anything informational is a helper.
  Check it at 1440x900 and 1366x768 (`useFitHeight`, `lib/transportCharts.js`). A phone stacks the blocks.
- **No text written by hand in one language (user's rule, 2026-11-05: "todo debe ser español para esa empresa").**
  A screen's text goes through a translation key with its Spanish (a migration adds the row; `$t('key')`, or `t` from
  `i18n/index.js` in a script) or `tr('English', 'Español')`. Keys `tx_*` came from a sweep of the screens the companies use
  (migrations 2026_11_05_130000 / 130100); install-wide SuperAdmin screens (Update, Mail, SMS, Backup, Pay gateways) were
  left out. A stored name the code compares (`payment_methods.name`) stays as it is: only what is shown is translated
  (`looseTranslation`).
- **Collapsing the side menu = the menu goes to the top bar (user's rule, 2026-11-10).** On a computer (not a phone, not a hospital, which has its own button bar) the
  collapse button hides the side menu completely and its groups become buttons next to that button; a click opens the group's items in a popup there (nested
  groups as titled SECTIONS inside that same popup, never a second nested popup -- those lost their anchor and stayed on the page, 2026-12-02; the popup
  scrolls), what doesn't fit goes under "Más". The company's logo then replaces the person's picture on the account chip (a white logo on a plate of the primary colour,
  `lib/logoTone.js`) and leaves the left of the bar to the groups. Same tree, permissions and order as the side menu: `SidebarMenu` with `horizontal` (`AppTopbar` `topNav`,
  `AdminLayout` `topNav`). **The whole bar then takes the company's primary colour** (2026-11-10: it shows that the bar is now the
  menu): white text, the icon buttons on white chips. Rules that reach inside the bar go in an UNSCOPED `<style>` block (a scoped
  `:global(.a) .b` drops everything after `:global`).
- **Pin = icon rail (user's rule, 2026-11-20, from Hordex):** besides "collapse" (the hamburger: menu to the top bar), the
  side menu has a **pin** button (`ui.sidebarRail`, per browser): icons only, each group's submenu opens on hover. A
  company can start pinned (`settings.sidebar_collapsed_default`, once per browser session; Hordex). A whole group can be
  hidden for a role with `menu_hide:<group key>` (`lib/menuVisibility.js`), a screen with `menu_hide:<route>`.
- **List + detail screens on a phone (user's rule, 2026-11-21, every module):** the list on the left, the record on the
  right on a computer; **on a phone only**, the right side becomes a full-screen modal and the list takes the whole width.
  Use `components/DetailPanel.vue` as the right column (`:open`, `@close`, the column's span / xl as attrs) and
  `lib/useIsPhone.js`; a panel that always shows a "new" form opens on the phone from a "Nuevo" button shown there only.
  Done for the B2B screens (Guías, Facturas, Compras, Clientes / Productos / Proveedores). Hordex's split is 40 % list / 60 %
  record (Clientes).
  **(user's rule, 2026-11-23)** Such a screen has a blue **"Agregar Nuevo"** button above the list (always, not only on a
  phone), and opens with the **latest record selected** (the list's first row), its detail and buttons on the right; the
  new form only appears with "Agregar Nuevo" (on a phone nothing opens until a row is tapped).
- **Projects: four pillars as stages (user's rule, 2026-11-22):** Requerimiento, Análisis y Diseño, Implementación,
  Puesta en Marcha (`App\Support\ProjectPillars`; tests inside Implementación, support / closing inside Puesta en
  Marcha). A new project is born with them plus objective 1 "Definición del alcance del proyecto ..." and its meeting
  task; the standard templates are grouped in them and applying one fills these stages (never new ones by name).
- **Project members, any company (2026-11-22):** "Mis proyectos" (`/mis-proyectos`, account menu; `my/projects`,
  `my/tasks/{id}`) shows a member their projects (their tasks first, the rest read only); they record progress and upload
  documents only on tasks assigned to them (or as project manager). Membership opens the project's endpoints even
  across companies and without the Projects module (`ProjectTeamController::project/taskInScope`,
  `EnforceModuleFlags::memberRequest`). Project -> Configuración: links, web access addresses, members' credentials
  (standard password shown, changed ones never), WhatsApp text / one-device link, email through `CompanyMail`. Another
  company's member's login is shown only to the SuperAdmin.
- **Opening a record = a panel from the right, half the screen, compact (user's rule, 2026-11-22, first done for
  project tasks: `pages/projects/TaskDrawer.vue`):** name on top; what it is on the left; the informative fields
  (stage, assigned, status, dates) grouped on the right; then the activity log (`task_activities`: date and time +
  progress, filled by the assigned person); then documents, links and gallery. Full width on a phone.
- **Dropdown lists are never cut (user's rule, 2026-11-21):** an open `a-select` list is at least 260 px wide and a long
  option wraps instead of ending in "…" (global rule in `assets/theme.css`; the library ignores ConfigProvider's
  `dropdownMatchSelectWidth` for the width). In a narrow table cell give the select room or `:dropdown-match-select-width="false"`.
- **A page title can go in the top bar** (2026-11-21, Hordex: "usemos ese espacio"): `useBarTitle(fallback)`
  (`composables/useBarTitle.js`, sets `ui.barTitle`, cleared on unmount; the company's own menu label wins) shows it in bold
  next to the company name instead of a page header; hidden on a phone (it overlapped the logo). Every B2B screen uses it.
- **A migrated client's screens look like its earlier system (user's rule, 2026-11-20: "muy parecido a su sistema
  anterior para que no se queje o pida capacitación"):** same menu options, names and order, same first screen, same
  board layout; Murano's extra screens hidden for its daily role.
- **No language button in the top bar, anywhere (user's rule, 2026-11-10).** It repeated the language of Settings / Profile:
  `show_language` is 0 in every company and the switch and the header-icon key are gone. Don't bring it back.
- **The alerts bell is each company's choice, off by default (user's rule, 2026-11-10).** System Settings -> General -> "Mostrar
  alertas" (`settings.alerts_enabled`, SuperAdmin or `setting_system`) and, when on, WHICH alerts (`settings.alerts_types`; at least
  one, only those of the company's modules: `PendingWorkController::types()` / `saveTypes()` / `config()`). Off or nothing picked =
  no bell (`pendingWork.enabled`). A new alert type joins that catalog; it is never shown to a company that didn't pick it.
- **A header icon that belongs to a module shows only when the company has that module on (user's rule, 2026-11-20).**
  Clock in / out = attendance = the HRM module (`hrm`): no HRM, no clock icon (`AppTopbar` `canClock` uses
  `auth.moduleEnabled('hrm')`) and `attendance_self` refuses it on the server. A new header icon tied to a module checks
  that module the same way, besides the role's permission and the header-icon switch.
- **Country and phone fields (user's rule, 2026-11-21):** a country is chosen from the list (`<CountrySelect>`, global
  component; stores the English name as before, so `DateFormats` keeps setting the date format from it; a new record
  starts in the company's country, `auth.user.company_country` from `App\Support\Countries`), and every phone is
  `<PhoneInput>` (global: calling-code select + number, stored "+51 987654321", the company's code by default, or the
  form's own country with `:country`). The company form asks the country first and requires it. Never a bare `<a-input>`
  for a phone or a country in a new form.
- **Dropdowns are alphabetically sorted by default.** Any `<a-select>`/combobox
  option list (Vue `computed` building `{value, label}` options) must be
  sorted alphabetically by its displayed label, using the shared
  `sortByLabel()` helper (`resources/src/lib/filterOptions.js`) -- wrap the
  options array in it rather than writing an ad-hoc `.sort()`. Apply this
  when creating a NEW dropdown, not just when fixing an existing one.
  Exceptions need a deliberate reason (e.g. a "Manage Menu" admin-defined
  order, or a list where recency/relevance genuinely matters more than
  alphabetical) -- default to alphabetical unless there's a reason not to.
- **Dates follow the company's country and can be typed (user's rule,
  2026-10-25).** `settings.date_format` comes from `companies.country`
  (`App\Support\DateFormats`: Peru / Spanish-speaking DD-MM-YYYY, USA
  MM-DD-YYYY; set again when the country changes). `<a-date-picker>` and
  `<a-range-picker>` are replaced app-wide by `components/CompanyDatePicker.js`
  (main.js): they show that format with a "dd-mm-aaaa" hint and accept typing
  with or without separators, 2- or 4-digit year (`lib/dateInput.js`); the
  stored `value-format` never changes. Don't hard-code a display `format` on a
  new date field -- the wrapper sets it.
- **Links to another module's page respect the role** (2026-10-06): use
  `<PermLink :to="..." permission="Sales_view">` (global component,
  `components/PermLink.vue`) instead of a bare `<router-link>` -- a user whose
  role can't open the target sees plain text, never a link to "no access".
  Use the target route's `meta.permission`.
- **Lists come back as they were left (user's rule, 2026-10-13).** A list
  with filters registers them with `useListState(key, { filters, datePreset,
  ... }, crud)` (`composables/useListState.js`) during setup, before its first
  fetch: when the user returns with Back / Forward (the page's Back =
  `$goBack`, or the browser's) the filters, dates, page, page size, search
  and sort are restored; opening the list from the menu starts fresh. Forms
  opened from a list return with `goBack(router, '/list')` on **Save** and
  **Cancel** (never a bare `router.push('/list')`, which drops the filters).
  Done for Sales, Purchases, Quotations, Customers, Suppliers -- apply it to
  any list that gets filters.
- **Every list / table page uses our standard table (user's rule, 2026-11-15, Goku: "cuando debo crear un formulario de
  tabla y ponerle filtro debo usar el standard"):** `DataTable` + `useCrudTable` (`components/DataTable.vue`), never a bare
  `<a-table>`: it brings the search box, column chooser, width, density, refresh and server sorting (`sorter: true` + the
  column's `dataIndex`; the endpoint takes `page` / `limit` / `SortField` / `SortType` / `search` and answers
  `{ <rows>, totalRows }`). The page's filters go in DataTable's `#filters` slot, **beside the search**, never in a card of
  their own; the date filter there is the full `PresetRangeFilter` (preset buttons + Start / End fields), **never `compact`**.
  Examples: KT-Log, Change history (2026-11-15).
  **Every table row is ONE line (user's convention, 2026-12-02):** no cell wraps to a second line (DNI, phone, names...):
  `white-space: nowrap` + ellipsis on the cells, the column's `ellipsis` title shows the whole text on hover, and the columns
  get the width their content needs. **The standard table does it for every list** (`DataTable.vue`: in Fit to width -- the default -- the columns share the width, every cell is `nowrap` + ellipsis with the whole text on hover; it used to wrap into 2-3 lines); a column that must wrap on purpose (a long note) sets `wrap: true`.
- **Date range filters: our own filter is the standard (user's rule,
  2026-10-05).** Every list / report / dashboard that filters by a date range
  uses Murano's date filter -- the shared preset buttons (All, Today, This
  Week ... Last Year, `lib/datePresets.js`; double-click = the user's default
  ★, `lib/datePresetDefault.js`; dropdown on phones) plus the editable
  **Start date ... to ... End date** fields -- never a bare `<a-range-picker>`
  or two separate From / To `<a-date-picker>`s, and never a new ad-hoc
  filter. Use, in this order:
  - **`PresetRangeFilter`** (`resources/src/components/PresetRangeFilter.vue`)
    -- drop-in for `<a-range-picker v-model:value="range"
    value-format="YYYY-MM-DD" @change="reload">` (`allow-all`, `compact`,
    `apply-default` props). The default for any new page.
  - **`DateRangePicker`** -- reports that keep dayjs values or need
    `show-time` (it renders PresetRangeFilter, plain picker only with time).
  - **`DatePresetButtons` + `DateRangeFields`** -- only for pages that keep
    their own preset key / `applyPreset()` (Sales, Purchases, Customers, POS
    Sales, Bookings, Payments report, Dashboard).
  Applies when creating a NEW page/filter and when touching an old one (swap
  it). Date *fields* where data is typed in (a contract's start/end, a leave,
  a holiday) are not filters and keep `<a-date-picker>`.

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
  Home PC -> Home); ask only if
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

## Hard Rules

1. Never modify billing's code or `dbbilling` — read-only source of truth for
   porting logic/data structure only.
2. Murano's own new code/architecture is kept; billing is adapted to fit it,
   not the reverse.
3. Every form/query touching company-scoped data must respect the
   SuperAdmin-vs-Admin multicompany rule above.
