# Systems, timezone, the product and its architecture, migration from billing

(Moved verbatim from CLAUDE.md on 2026-12-03 to cut the cost of every message; CLAUDE.md keeps the core rules and an index.)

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


