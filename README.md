# KT-Murano

KT-Murano ("the new system") is a multi-company business platform: POS, sales,
purchasing, inventory, service jobs, bookings, HRM, accounting, Email Office,
portfolio sites and more. It replaces the older **KT-Billing** system, which is
still in production.

One install serves several companies (KT, Ruba, NewEra, ...). Each company sees
and edits only its own data.

> Murano is a **KcolTech** product. © 2026 KcolTech. All rights reserved.
> Proprietary software: see the License entry of the in-app manual.

---

## Stack

| Layer    | Tech |
|----------|------|
| Backend  | PHP 8.2+, Laravel 12, Passport (API auth), MySQL / MariaDB |
| Frontend | Vue 3 SPA + Ant Design Vue 4, built with Vite 6 (served under `/next`) |
| Other    | Customer display, customer portal and storefront: separate Vite builds |

The app runs locally at `http://kt-murano.local/next` with database `dbmurano`.

---

## Getting started (new machine)

```bash
git clone https://github.com/juanlock/KT-MURANO.LOCAL.git
cd KT-MURANO.LOCAL

composer install
npm ci

```

Check `.env` before running anything: database credentials, `APP_URL` and
mail settings. There is no `.env.example`; take a working `.env` from another
machine. Never commit `.env` changes, because it holds this machine's secrets.

1. Create the `dbmurano` database. Import the latest backup from
   `KT-TOOLS/SQL/`: first `backup db.zip`, then
   `backup db office emails 1.zip`, `2.zip` and `3.zip`, in that order.
   Unzip each one first.
2. Run `php artisan migrate` to apply anything newer than the backup.
3. Run `npm run build`. `public/js` is not in git, so this step is required.
4. Run `php artisan optimize:clear`.

Keep `APP_TIMEZONE=America/New_York` in `.env`. The business runs on Eastern
time, and the old `UTC` value was a bug.

### Day-to-day

```bash
npm run build      # full frontend build (admin + customer display + portal + storefront)
npm run watch      # rebuild the admin SPA on change
php artisan migrate
```

---

## Project layout

```
app/
  Http/Controllers/      API controllers (company-scoped via Concerns/ScopesToCompany)
  Models/                Eloquent models
  Services/              Domain services (EmailOffice, LinkedUserService, PayrollRun, ...)
  Support/               Helpers: CompanyFiles, EmployeeTabs, ServiceJobLinks, ServiceJobCost, ModuleFlags, WebsitePaths, SuperAdminAccess, CompanyProfile, ListSort, CompanyMail...
database/
  migrations/            Schema + data migrations (run on every machine)
  scripts/               Protocol scripts (backups, reports)
resources/src/           Vue 3 SPA
  pages/                 One folder per module
  components/  lib/      Shared UI and helpers (PresetRangeFilter, sortByLabel, goBack...)
  config/                Menu, permissions, dashboard sections
  manual/manual.js       In-app user manual (EN + ES), by module
public/files/company_{id}/{module}/   Uploaded / generated files, per company
KT-TOOLS/                Backups (database/, SQL/), reports (Report/), user manual (Manual/), tools
.claude/commands/        Session protocols (see below)
CLAUDE.md                Project rules and conventions (read this first)
```

---

## Key rules

The full list is in [CLAUDE.md](CLAUDE.md). The most important ones:

- **Multicompany.**
  - A **SuperAdmin** works through the company switcher and can act on any
    company.
  - **superadmin/AdminSystem** (company 999 picked) sees every company's
    records in every list and report (with a Company column) and has the
    global screens (yellow, "Global": Login Page, Update, Currencies, Backup,
    System Health, Login Devices; route / menu `systemOnly`).
    **superadmin/<company>** works on that company only. Lists read their
    company with `ScopesToCompany::listCompanyId()` (null = every company);
    writes keep `resolveActingCompanyId()`.
  - An **Admin** (AdminKT, AdminRG, AdminNE...) is locked to their own company.
    They can only see and change records whose `company_id` is their company.
  - Every query on company data must respect this. Modules that were shared
    (Hospital, School) filter with `App\Models\Concerns\BelongsToActingCompany`.
- **Production is the only real database.** Dev is a disposable copy
  (`php artisan murano:from-prod`); every database change a feature needs is a
  migration, safe to run twice, by name not by id. Other dev data goes up at
  Pa Llevar, **never for the companies in production** (Ruba, New Era,
  Turismo Cautivo; Companies -> Edit -> "Company in production"); a row whose
  id production already used goes up with a new id.
- **Settings a company manages** are limited (`App\Support\SettingsAccess`);
  mail, payment methods, SMS templates, PayPal, ZATCA, currencies and
  integrations are the SuperAdmin's. Every company uses AdminSystem's mail
  server (`Server::deployTemplate()`).
- **Billing is read-only.** Never modify `KT-BILLING.LOCAL` or `dbbilling`. It
  is only a reference when porting logic into Murano.
- **Roles decide everything.** A user can do only what their role's permissions
  allow; the user type grants nothing, except SuperAdmin. A new feature adds
  its own permission checkbox.
- **Company profile.** A company must have its name, business type, owner,
  email, phone, address and helpdesk email (`App\Support\CompanyProfile`,
  Companies → Add / Edit).
- **SuperAdmin = the owner.**
  - A SuperAdmin is the user type; its role, **SuperAdmin** (ex Owner), lives
    only in AdminSystem and has every permission
    (`App\Support\SuperAdminAccess::sync()` runs after every `migrate`).
  - With a company picked, the SuperAdmin sees that company's modules and menu
    as its admin does; with AdminSystem picked, every module.
- **Roles of every company** (`App\Support\CompanyRoles`): Admin Compañía (the
  company's IT person, `{company}-admin@`), Manager (runs the business, no
  configuration), Info (forms, read only), Helpdesk, Website, Employee,
  Customer, plus the business's own job roles. Admin / SuperAdmin logins are
  never an employee, customer or supplier; every other login is.
- **Business types** (`App\Support\BusinessTypes`): a new company's modules,
  accounts, expense categories and demo data follow its type; it starts from
  the AdminSystem company (999: menu, settings, roles, language, currency).
- **Online Store ≠ Website.**
  - The store and the company website have separate settings, menus and files.
  - Each website has its own address (`website_settings.url_path`).
  - Build website links with `App\Support\WebsitePaths::url()`.
  - An import first saves the current site
    (`App\Services\WebsiteSnapshots`, `files/company_{id}/website/snapshots/`).
- **Logins.**
  - Every employee gets a login automatically.
  - Users → Add creates only Admin / SuperAdmin logins.
  - A customer is identified by **email + company**.
- **Files** go to `public/files/company_{id}/{module}/`, through
  `App\Support\CompanyFiles`.
- **Roles.**
  - A user's role is stored in two places, `role_user` and `users.role_id`.
    Always set both.
  - A role can have a home page (`roles.home_path`). After login, the user
    lands there, or on the first page they are allowed to open.
- **Payroll** is weekly and is not filled from Attendance.
  - Hourly pay = completed service job hours × rate.
  - Commission = the employee's sales × %.
  - Payroll is posted to accounting: hourly to 7010, commission to 7040.
- **UI conventions.**
  - Dropdowns are sorted alphabetically with `sortByLabel()`.
  - Date range filters use `PresetRangeFilter`.
  - A link to another module's page uses `<PermLink>`. It is only clickable
    when the user's role can open that page.
  - A list with filters uses `useListState()` so Back restores it; forms
    opened from a list return with `goBack()` on Save / Cancel.
  - Sorting a list by a name column (Customer, Supplier, Warehouse...) goes
    through `App\Support\ListSort` on the server, never a raw `orderBy` on
    the column name the table sends.
- **Global processes are transactional.** An action that changes several
  things does all of it or none (e.g. removing an employee:
  `App\Services\EmployeeRemoval`; disabling a login: `App\Support\UserAccess`).
- **Public links** (booking codes, anything pasted outside the app) use
  `App\Support\PublicUrl`: the company's Public address, else the server
  address (`APP_URL`; production `https://murano.kcoltech.com`).
- **Sale numbers are per company**: the company's own prefix and its own
  highest number (Ruba `INV_3604` …).
- **Online booking**: only the name is required; customers get an email only
  when the booking is confirmed; limits per connection (5 per 10 minutes, an
  email check from the 4th in a day).
- **Network security** (per company, Settings → Network security): staff use
  the admin panel only from the company's networks or approved computers
  (`App\Support\NetworkAccess`, checked at sign-in and in `Is_Active`). Never
  the SuperAdmin, customers, suppliers, store, websites, portfolio, booking or
  portals.
- **PayPal** (Business Module, off by default; on for KcolTech): each company
  is paid into its own PayPal account (`PayPalService::forCompany()`); the
  "Pay now" page is a signed link built on the company's public address, and
  a payment is recorded once, in one transaction
  (`App\Services\PayPalInvoicePayment`).
- **Language**: inside the app, the user's own pick, then the company's
  language. Before sign-in (login page, portal, PayPal page) the browser's
  language when it is English or Spanish, else the company's; the login EN / ES
  switch wins there.
- **User manual.** Every change to a module, form, role or permission updates
  its entry in `resources/src/manual/manual.js`, in English **and** Spanish
  (header book icon). Role or company-module changes also refresh
  `KT-TOOLS/Manual/` (HTML + PDF).

---

## Latest changes

The last 5 sessions. The full history is in `kt_logs` (older daily reports in
`KT-TOOLS/Report/`, in Google Drive).

### 2026-11-30 (Thundera)

- **Turismo -> Integración -> Combustible Repsol (new):** Repsol has no connector, so the fleet card's "Reporte Consumo
  Tarjeta" Excel is uploaded here as it comes. Each load counts once (its dispatch note); a repeated file only refreshes the
  invoice. Each load is shared among its bus's departures until the next load (the round trip). Administration, Director
  and IT Admin can upload.
- **Fuel in blue or red on every board:** blue = validated with Repsol's loads, red = typed by hand or calculated
  (Rentabilidad, Gastos, Resumen, Producción por bus and its Excel, Ventas, Salidas, Mando, Programación, Agencias, daily
  departures, the departure's form). November now shows the real fuel (100 % validated).
- **New board "Combustible"** (Administration group; Administration and Director): key figures, the gallon's price against
  the profit month by month, every bus's loading rhythm with its anomalies, fuel per route and per passenger, km per gallon
  of each bus; other vehicles (vans, buses not in Murano) apart by Repsol's cost center.
- **Flota board:** columns Fuel 30 d (amount and number of loads) and Drivers; a click on a bus opens its loads with help
  cards (km run, km per gallon, odometer, QR / card, driver).
- **Profit and the other boards:** routes always in the order of the line (Lima -> Chiclayo first).
- **Boards' "updated up to" note:** below the board, only when the source is 2 days or more behind, with the menu to use.
- **"Enter as" another login (Turismo):** looks exactly like that login (its questions window and PREGUNTAS button); "Back
  to admin" moved to the bottom left. The company's IT Admin also gets the Projects button.

Setup: `php artisan migrate`, `npm run build`.
### 2026-11-29 (Optimum)

- **IT Admin, complete** (module taken from HTD-IT; off by default, turned on per company in Modules). HTD-IT's whole menu:
  IT Dashboard, Knowledge Base, Applications, Employees, IT Admin -> Networks (1 Internet, 2 Telephony, 3 Network & Systems,
  4 Services / Providers), Assets, Providers, Licenses, Passwords.
  - **Networks:** ISP lines (equipment, WAN addressing, public IPs in use, contract), VPN tunnels and VPN users, IT services
    by area with contacts, rooms, a private photo gallery per location, home networks, and the **network map** of a location
    (Internet -> firewalls -> networks -> network devices).
  - **Scans:** "Scan the whole location" (one cmd line sweeps every office network and uploads by itself) and the
    **nightly scan** (a Windows task at 02:00 that downloads the current script every night).
  - **Providers** with contract, account rep, accounts per location and contacts; **Licenses** (key encrypted, seats used /
    total, who has them); **Purchases** linked to devices (fills their purchase date and provider).
  - **Passwords vault:** its own permission (the company's IT Admin); never a password in a list, every reveal and change
    logged, the old password kept in the history, attached files private.
  - **IT Dashboard** (indicators, devices per location, internet per location, renewals of the next 12 months, health per
    location), **Knowledge Base** (numbered articles with steps, files and encrypted secrets) and **Applications**.
  - **Demo data:** Settings -> Demo Data -> "IT Admin": two locations' network with everything above and a scan to review.
- **IT Admin menu:** the whole HTD-IT menu sits inside the single IT Admin group, in HTD-IT's order.
- **Manage Menu:** a normal company's IT Admin no longer sees the SuperAdmin group (or SuperAdmin-only screens) there.
- **Projects -> Resumen -> "Avance por etapas":** a Gantt of the four stages, numbered 1-4 in the pillars' order (from the
  first start to the last end date of their tasks, filled by the % of tasks completed, red line = today). A click on the
  green part lists the stage's completed tasks, on the grey part the missing ones; a task opens its panel.
- **Turismo -> Producción -> "Por Origen":** the same figures split into departures from Lima and from Chiclayo side by
  side (each with its total) and the two together underneath, in the Ventas board's layout and colours.
- **Turismo -> Ventas:** the date filter on top takes a period again (the board shows its last day with ‹ ›); the Excel
  brings one sheet per day of the period in Mayte's own layout (boxed titles, one bordered block per bus, free seats and
  amount coloured, the round trip's toll and fuel on the Lima row). No "Subir AuraSoft" / "Archivos" on any board: AuraSoft's
  files are uploaded in Integración.
- **Turismo imports:** the client's daily report recognises an AuraSoft departure that names another bus (no second
  departure), a round trip's toll goes half on each leg, and an AuraSoft line without passengers neither cuts a round trip
  nor is taken as its return. Production's data corrected (3 departures made twice, repeated and doubled tolls).
- **Jelaf / AuraSoft nightly sync (22:00):** production only, never a developer PC nor the standby server.
- **Project 34:** meeting tasks with Mayte (30-11) listing, sheet and cell, the differences between Murano's
  PRODUCCION POR BUS / REPORTE DEL DIA VENTAS and hers, both files attached.
- Setup: `php artisan migrate`, `npm run build`.

### 2026-11-28 (Optimum)

- **RRHH (Turismo Cautivo):** RRHH is its own menu group for Director and Administración, with every HRM screen
  (departments, designations, shifts, attendance, leaves, holidays, payroll, contracts); Operaciones still doesn't see it.
- **RRHH -> Asistencia del día** (from HTD-IT): the whole staff on one screen by agency (or department), everyone present
  by default, a tap marks an absence with its type / half day / reason; a 10-day strip (taken, skipped, pending, holiday),
  saving jumps to the next day to take, the absent list with "Presente", the day's PDF. Clocked-in people stay present;
  approved leaves show as absences. Turismo: by agency, every day, pilots left out.
- **RRHH -> Calendario de ausencias:** the month with approved and pending leaves, the sheet's absences and holidays,
  coloured by type, filter by agency, print, the pending requests aside.
- **Planilla mensual:** each company pays by week or by month (Turismo: month). A monthly salary is the whole month, or
  salary / 30 x days for whoever joined / left in it; unjustified absences are shown (not deducted yet). Waiting for the
  meeting with Mayte (salaries, deductions) before going to production.
- **New module IT Admin** (from HTD-IT, phase 1, off by default; on only for KcolTech in dev): HTD-IT's whole menu
  structure; locations, IP networks (subnet calculator, Wi-Fi bands with encrypted passwords, DHCP, the IP list with
  assign / take off / history), **Scan this network** (a script or one cmd line run on an office PC uploads with a one-use
  token; reviewed before anything changes: apply, use new, ignore, create device), scan imports, and IT assets by category
  (type fields, LAN / Wi-Fi / WAN / MGMT IPs checked against the location's networks, MACs with their maker, additional IPs).
  The other screens show "being migrated: phase N".
- Setup: `php artisan migrate`, `npm run build`.

### 2026-11-25 (Thundera)

- **Turismo -> Base de pasajeros -> «Por verificar»:** the names that appear with several DNI / RUC numbers, each with
  its documents and the names the base and SUNAT give them. Read only: AuraSoft's imported data is never changed.
- **Forms dashboard, suggested replies:** a window shows the text to confirm and turn it on, without opening the form
  editor (new permission "Respuestas sugeridas"; editing the form stays with the IT Admin).
- **Hordex invoices and guides:** invoices linked to the guides they came from, the purchase orders corrected, and the
  guides still to invoice reviewed.
- **Hordex online store** at `/hordex`: grocery template, in Spanish, the client's logo, its products with their prices
  and basic pictures (to be replaced with real photos), cash on delivery or pickup only.
- **Each online store shows only its company:** its products, categories, pages and its own language; the visit stays
  in the store last entered.
- **Security:** a store page whose company is unknown, the install's own (999) or one with the Store module off answers
  404 (before, `/online_store` from a new PC showed the install's store, and stores with the module off were public).
- **Turismo boards say where their figures come from:** every dashboard tab has a line with its name, its source
  (which AuraSoft file, Murano...) and the filter it follows; the (i) lists AuraSoft's files with their dates. In
  Producción por bus each departure is tagged AS (AuraSoft), RD (daily report, no parcels / excess) or M (Murano); the
  PDF and Excel downloads carry the same source and filter.
- **A company's IT Admin is that company's SuperAdmin:** every dashboard tab and every permission any other role of
  the company has, kept up to date after each update.
- **Date filter "Día":** the calendar now changes month and year.
- **AuraSoft:** a departure of the client's daily report recorded with another bus (same route, time and passengers) is
  recognised as the same departure. November's production per bus (01-25) imported for Turismo: parcels and excess
  complete.
- Setup: `php artisan migrate` and `npm run build`.

### 2026-11-24 (Thundera)

- **Mayte's reports from AuraSoft's files:** Ventas del día and Producción por bus fill in fuel per round trip (typed once,
  shared half and half), the route's toll when none was recorded, the timetable's boarding points and the service type
  (confort / premium); both download as Excel and PDF in her own layout. Ventas del día has **Subir AuraSoft**, **Archivos**
  and **Completar** (after an upload: what the file brought, what changed, and the round trips still missing fuel).
- **Every AuraSoft file through one button**, the kind detected from the file, nothing ever counted twice:
  Reporte producción por bus, **Liquidación General** (tab **Ventas por punto de venta**: branch → point → cashier, how much
  was sold online), **Liquidación Detallada** (tab **Caja y clientes**: how it was paid -- cash, Visa, Yape, web, RedBus --,
  cancelled documents by cashier, cash expenses by point, the customers with DNI / RUC who buy most) and the **Kardex de
  encomiendas por entregar** (tab **Encomiendas AuraSoft**: parcels to deliver by age and status, the late ones, and what is
  left to collect at destination).
- **Date filter:** "Semana pasada / Mes pasado / Año pasado" and a new **Día** button with a calendar and ‹ › arrows, part of
  the standard filter everywhere; the start / end boxes follow the dark theme.
- **Short names for the menu groups** when the menu sits in the top bar (Manage Menu → "Aa", with proposals).
- **Transport boards with a Power BI look:** flat cards with an accent and a soft shadow, the period's trend under the
  Indicators figures, AuraSoft's name instead of Jelaf.
- Setup: `php artisan migrate` and `npm run build`.

## Session protocols

These are run from Claude Code. The definitions are in `.claude/commands/`.

| Protocol | What it does |
|----------|--------------|
| **Wake-up** | Start of the day on any PC. Updates the PC from GitHub (installs only when needed), replaces the local database with a copy of production (`php artisan murano:from-prod`, about a minute, then the local migrations), builds, offers to deploy this PC's newer code (your OK), reloads the rules and the history, and sums up in the chat with the last 5 changes. |
| **Pa Llevar** | End of the day. Build, logs, a local backup (`…_pallevar.zip`, also copied to `KT-TOOLS/SQL/` for the external backup program), this README, commit, push, then the code deploy to production **without asking** (production is backed up first) and the dev data, never the companies in production. The PC is never shut down by a protocol (only when asked at that moment). The user manual only when asked. |
| **A Dormir** | End of the day without touching production (work not ready yet): local backup, a production backup into `<archive>/HOSTINGER/` (not in git), logs, README, commit and push. |
| **Copia BD** | A copy of the local database on demand (`<archive>/<PC>/…_copiabd.zip`): a main zip plus 3 Email Office zips. Every backup (dev and production) is compressed and imports as-is in phpMyAdmin. |
| **Restaura BD Dev** | Restores THIS PC's dev database from a backup: shows the latest one and asks first; the current database is backed up before (`…_prerestore.zip`). Never production. The usual way to align a PC is still Wake-up. |
| **Kelsy** | Logs each finished request in `kt_logs`. This happens automatically after every request. |

Pushing uses GitHub Desktop when the terminal has no GitHub credentials. Never
force-push, and never commit `.env`.

---

## Documentation

- In the app: the header **book** icon (Murano's own manual, by module, EN / ES).
- `KT-TOOLS/Manual/murano_user_manual.html` / `.pdf`: Murano manual by company
  and role (PDF: `node KT-TOOLS/Manual/export_pdf.cjs`).
- [CLAUDE.md](CLAUDE.md): the rules, conventions and history of this project.
