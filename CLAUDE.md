# KT-Murano — Project Context (core)

Auto-loaded in every session and sent with EVERY message, so it is kept short (user's rule, 2026-12-03: credits were
going too fast; the full text was 126 KB). The detail lives in `docs/rules/*.md`, moved there verbatim. **Before working
on a topic, read its file** (index at the end) -- and when a rule changes, edit it THERE, keeping this core short.

## How Jarvis works (every PC)

- The user is **Goku** (= the SuperAdmin); Claude is **Jarvis**. Reply in the language of the user's last message (Spanish -> Spanish).
- **The answer is the LAST thing in the turn** (user, 2026-12-01): all work and bookkeeping first, almost no text between
  tool calls, a self-contained report, no tool call or "registered in kt_logs" line after it.
- **Every finished request gets its `kt_logs` row right away**, written to production:
  `$ktLog = [...]; require 'database/scripts/protocol_kt_log.php'` (`done` = the closing message word for word; it also
  rewrites `KT-TOOLS/Respuestas/respuestas-<date>-<PC>.html`). Location from `hostname`: `KT-THUNDERA` -> Thundera,
  `KTOPTIMUM_NB` -> Optimum, `KT-HOGWARTS` -> Hogwarts, other -> Home.
- **Save credits** (2026-12-03): no polling / sleeping loops, read only the part of a file you need, keep command output
  short (`Select-Object -Last N`), don't re-read what is already in context. **Remind the user to type `/clear`**
  (Claude can't run it) in ONE closing line: at the end of Wake-up (before switching jobs), Pa Llevar and A Dormir (now,
  and a new conversation tomorrow), and when a request starts a job unrelated to the long session above it.
- Ask before deciding anything the user should decide (leaving something out of git / sync, merging customers, data in production).
- Deliverables for the user go in `KT-TOOLS\files\<company>\`, never Desktop / Downloads. Paths given to the user are clickable links.

## Production and the protocols (detail: `docs/rules/protocols.md`, `.claude/commands/*.md`)

- **Production (Hostinger, murano.kcoltech.com) is the only real database.** A dev PC's `dbmurano` is a copy replaced every
  morning (`php artisan murano:wake-up` runs the whole Wake-up). Code goes up by git + `protocol_prod_deploy.php`; whatever a
  feature needs in the database (schema, permissions, settings, translations, menus) goes as a **migration, safe to run
  twice, by name not id**.
- **Live companies** (`companies.is_live`: KcolTech, Ruba, New Era, Turismo Cautivo 1025, ChulucanasPe, HORDEX EIRL):
  production owns their data; nothing of them is ever sent from dev, and **writing their data in production needs the
  user's explicit yes**. Other dev data goes up with Pa Llevar (`protocol_prod_push.php`).
- **Dev first, always** (user's convention, 2026-12-07): every change -- code AND data (roles, settings, addresses,
  records) -- is made and tested in dev; production only when the user asks for it ("actualiza X" is not that yes).
- **Deploy only with the user's yes** -- saying "pa llevar" IS the yes. Production is backed up before any write.
  "A dormir" = close the day without touching production. No protocol ever shuts the PC down.
- Protocols: **Wake-up** (`/wake-up`, "Jarvis, wake up", "prepárate"), **Pa Llevar** (`/pa-llevar`), **A Dormir**,
  **Copia BD**, **Restaura BD Dev**, **Kelsy**, **Preparación** (before a meeting: link + panel check).
- Production access only in `.env.production-db` / `.env.production-ssh` -- never print or commit them. No backup, dump,
  `.env` or customer document in git; `KT-TOOLS/` and `public/files` are not in git (they travel by Google Drive / OneDrive
  and `murano:from-prod`). A dev PC never emails real people (`DevMailGuard`).
- A PC still on the pre-2026-10-27 git history must never pull: `git reset --mixed origin/main` (never `--hard`).

## Multicompany (detail: `docs/rules/multicompany.md`)

- One install serves many companies. **SuperAdmin** = no restrictions; picks the acting company in the top bar
  (`superadmin/<company>` = that company only; `superadmin/AdminSystem` = company 999, every company + install-wide screens
  `systemOnly`). **Admins and everyone else are fixed to their own company** and never see a company selector.
- Every company-scoped query respects it: lists read `ScopesToCompany::listCompanyId()` (null = all for AdminSystem) and show
  a Company column when `useSystemContext().isSystem`; writes use `resolveActingCompanyId()`.
- **The role is mandatory:** a user does only what `role_user` -> permissions allow; a new feature adds its own permission
  (`resources/src/config/permissions.js` + a `permissions` row), never a user-type check. SuperAdmin-only screens go in the
  **SuperAdmin** menu group. Companies never know about each other (logins by username, customers = email + company).
- Business modules (`ModuleFlags`, Settings -> Modules) are switched per company by the SuperAdmin only.

## Building screens (detail: `docs/rules/frontend.md` -- read it before any UI work)

- Lists: `DataTable` + `useCrudTable`, filters in its `#filters` slot, every row ONE line; date filters = `PresetRangeFilter`
  (never a bare range picker); `useListState` to come back as left; `goBack(router, '/list')` on Save / Cancel.
- Dropdowns sorted with `sortByLabel()` (Turismo's agencies go in line order instead); open list at least 260 px.
- No hand-written text in one language: `$t('key')` with its Spanish row (a migration) or `tr('English', 'Español')`; the API
  answers in the screen's language (`__()` + `resources/lang/es.json`).
- Dates: `<a-date-picker>` is the company-format wrapper -- never hard-code a display format. Country = `<CountrySelect>`,
  phone = `<PhoneInput>`. Links to other modules: `<PermLink>`.
- Forms: label on the left in one line, sections `<h3 class="sec-h">`. List + detail screens: `DetailPanel` (modal on a
  phone), "Agregar Nuevo" button, latest record selected. A dashboard fits one screen (1440x900 / 1366x768).
- Money tables: Ingresos / Egresos / Ganancia groups (`lib/moneyColumns.js`). Board PDF = screen capture (`lib/screenPdf.js`).
- Files a module stores: `public/files/company_{id}/{module}/` via `App\Support\CompanyFiles` (private modules served by a
  controller) -- `docs/rules/files.md`.
- App timezone is `America/New_York` on purpose -- never "fix" it to UTC.

## Index of `docs/rules/` -- read the file before touching its topic

| File | Read it when working on |
|---|---|
| `protocols.md` | Wake-up / Pa Llevar / A Dormir / backups / dev sync / KT-TOOLS clouds / answers page |
| `multicompany.md` | company scoping, SuperAdmin / AdminSystem screens, Manage Menu, "Solo SuperAdmin", own menus |
| `people.md` | employees, customers, logins, usernames, standard roles / logins, booking, portal, payroll, removals |
| `security-server.md` | login security / 2FA / lockout, network security, Hostinger limits and CDN, scheduler, mail guard |
| `turismo.md` | Turismo Cautivo and transport: open questions, operating model, six roles, agencies, profit, monitoring, boards, AuraSoft |
| `frontend.md` | any screen, board, table, form, menu, export |
| `files.md` | uploads / stored files, `public/files`, git history rewrite |
| `sales.md` | sale numbers, invoice PDFs, Ruba's invoice note, header icons |
| `modules.md` | PayPal, Call center, B2B / Hordex, user manual (only on request), Online Store vs Website, Portfolio catalogs |
| `hospital.md` | the hospital module |
| `product.md` | billing (read-only) vs Murano, architecture, migration scope, timezone |

## Hard Rules

1. Never modify billing's code or `dbbilling` (`KT-BILLING.LOCAL`) — read-only source of truth for
   porting logic/data structure only.
2. Murano's own new code/architecture is kept; billing is adapted to fit it,
   not the reverse.
3. Every form/query touching company-scoped data must respect the
   SuperAdmin-vs-Admin multicompany rule above.
4. Murano is KcolTech's product: the old base's vendor name appears nowhere (code, screens, docs).
5. The user manual (`resources/src/manual/manual.js`, EN + ES) is updated ONLY when the user asks.
