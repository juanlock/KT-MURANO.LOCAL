# Multicompany: glossary, SuperAdmin / AdminSystem, menus, lists, roles

(Moved verbatim from CLAUDE.md on 2026-12-03 to cut the cost of every message; CLAUDE.md keeps the core rules and an index.)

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


