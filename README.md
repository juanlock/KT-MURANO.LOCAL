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

### 2026-12-04 (Optimum)

- **Tableros de Turismo con la paleta de Turismo:** Cobertura, Ventas, Punto de venta, Pasajeros, Clientes, Gastos, Combustible, Personal, Producción y Flota quedaron con las bandas, cabeceras y resaltados en los colores del tema (azul por sede/dato, rojo egresos, verde ingresos), conservando los colores de alerta (rojo/verde/naranja).
- **Convención de "caja":** cuando un total tiene subpartes (Ingresos con Lima/Chiclayo, Egresos con sus rubros, Salidas con su dinero) va en un solo recuadro, el total arriba y las subdivisiones debajo.
- **Ventas:** quitados peaje y combustible (son costos, no ventas) de tarjetas y tablas; se agregó un gráfico de tendencia; la tabla del período se separó en dos, una por sentido; tarjeta de Ingresos más grande y legible.
- **Punto de venta:** separación entre Agencias y Online (Web) en la tabla; "Pasajes vendidos por" partido en 2 grupos (Agencias vs Online = Web + RedBus + Kupos).
- **Producción:** las tarjetas cambian según el sentido elegido; el aviso "Clic en un bus…" pasó a ser un ícono de ayuda.
- **Flota:** se confirma que la flota está en 2 sedes (Agencia Lima y Agencia Chiclayo). Secciones nuevas: alertas por fecha (cargó dos veces el mismo día, carga que no alimentó ninguna salida, salidas sin combustible), buses sin mantenimiento reciente, ranking de gasto de mantenimiento por bus y ranking del bus más eficiente (km por galón) con una ayuda que explica el cálculo. La tabla de buses bajó al final. Clic en un bus de mantenimiento abre sus facturas de servicio; clic en eficiencia o alertas abre sus cargas de combustible.

### 2026-12-04 (Thundera)

- **Programación:** los chips (reforzar, en pérdida, choques, solo plan, fuera de plan) se pueden abrir: listan las salidas con el motivo y siguen el botón de sentido. **Producción** muestra solo el sentido elegido, a todo el ancho.
- **Rentabilidad:** botón de sentido y secciones Lima → Chiclayo / Chiclayo → Lima / Total, como Producción. Al elegir un sentido, las tarjetas y los gráficos lo siguen. La sección Total muestra aparte los costos de los días sin viaje.
- **Rentabilidad con la paleta de Turismo, en tonos suaves:** bandas de sentido en su color; cabeceras Ingresos azul, Egresos rojo y Ganancia verde; tablas de ancho fijo sin barra horizontal; "Faltan datos" se abre como texto.
- Thundera: instalado Git for Windows (git en el PATH).

### 2026-12-03 (Optimum)

- Tableros "vivos": en Gastos, Rentabilidad por ruta, Reclamos y Combustible cada parte de un gráfico (recuadro, barra, porción, tarjeta, "Otros") abre su detalle en una ventana; las facturas de proveedor también se ven en ventana.
- Gastos: cada recuadro muestra su % y monto en S/; títulos con la moneda y nota bajo el gráfico cuando suma facturas en dólares convertidas a soles.
- Reclamos: botón "Lista de reclamos", tabla de los reclamos del rango (sin atender primero, "Ver todos") y motivos / agencias / servicio como gráficos de pie.
- Combustible: un cuadro por bus con días entre cargas, km por galón, cargas y salidas LIM-CHI / CHI-LIM del rango (reemplaza los puntos y las barras).
- Convenciones de tableros: nunca scroll, texto de 14 px o más, moneda en el título, gráfico de barras como última opción.
- Corregido en dev: el Wake-up había duplicado proveedores y facturas de Turismo al aplicar versiones dev de otras PCs (producción nunca los tuvo).

### 2026-12-02 (Optimum)

- **Every table row on one line:** the standard table no longer wraps text into 2-3 lines; columns share the width and a
  long value ends in "…" (whole on hover). A column can be marked to never be cut (the supplier's name).
- **Boards:** a red line beside the period when a range makes a board slow (seconds running while it loads, how long it
  took after); always shown for 6 months or more. In Ventas it sits beside "Período … días con salidas".
- **Jelaf automático:** one tab per report with its own import and history (Excel to download); "Actualizar todo" stays on
  top. The automatic Pasajeros Frecuentes folder is now `Nocturno--AUTOMATICO`; uploaded AuraSoft / Repsol Excels are
  copied into KT-TOOLS so every PC has them.
- **Proveedores (Turismo):** small indicator cards, coloured filter buttons (debt, overdue, by type), a Type column; a click
  on the name opens the supplier's card (purchases with date, paid with and when, pending; general data, RUC with SUNAT,
  contact and logo edited right there).
- **Factura:** Supplier and Concept in two columns (the name never cut, it opens the supplier's card); the detail opens
  only on a click; status as coloured buttons with Agregar Nuevo / Programación / Importar on the right.
- **Programación de pagos:** a month calendar with the Wednesdays (payment day) marked and what falls due each one (a click
  filters to that day), Soles / Dollars tabs, columns to pick, Type, select invoices to record their payment with the bank,
  PDF and Excel.
- **Answers page:** one per day and PC with the full request and the answer (`KT-TOOLS/Respuestas`).

Setup: `php artisan migrate`, `npm run build`.
### 2026-12-02 (Thundera)

- **Turismo -> Back Office -> ASUNTOS FINANCIEROS (new group):** **Factura** (supplier invoices: weekly sheet / whole-year
  import, RUC looked up in SUNAT, attachments, several buses per invoice with the amount shared, Pagado + payment date,
  pay several at once, import note at the foot as system information) and **Proveedores** (each supplier with its invoices
  and what is owed; merge repeated suppliers, with a history and "Revertir" for the IT Admin only).
- **Factura's buses read from the whole concept:** "200-220", "300 AL 330", "LBUS 170", "BBS 180"... every fleet number
  counts (never an amount).
- **New board "Facturación"** (Administration group: Director, Manager, IT Admin): invoices received, paid, owed, overdue,
  monthly spending by kind, due by week, by supplier and maintenance by bus; every card and bar opens its list.
- **Gastos** now adds the supplier invoices not counted before (premises, services, insurance...; fuel and bus repairs
  already come from the trips).
- **Tablero móvil (Julio):** Resumen details Ingresos (tickets, parcels, excess) and Egresos; Ventas shows parcels; each
  departure's expenses include staff, maintenance and depreciation; the red band shows only when a cost is really missing.
- **Boards with a date filter:** a red note beside the period when that range makes the board slow.
- **Tables never get a horizontal bar:** the modal / list grows instead.
- **Wake-up** brings the AuraSoft reports the server downloads at 22:00 into KT-TOOLS (Turismo's JELAF_INTEGRACION).

Setup: `php artisan migrate`, `npm run build`.

### 2026-12-01 (Optimum)

- **Tablero móvil:** Ventas shows each departure's profit or loss in green / red and opens its income and expenses;
  Reclamos lists each complaint in a few words (tap = full text, never the person's data) and says when the last one
  came; Cobertura has Próximos 7 días / Esta semana / Siguiente semana; no menu on that screen; "Hola, <name>";
  small Actualizar and Salir buttons at the foot.
- **AuraSoft lines without passengers** (only excess or parcels) are no longer departures: "no salió", no fuel, toll or
  loss (12 since March); project 34 task #224 asks Mayte which bus carried them.
- **Settings -> Logins de la compañía** in every company (IT Admin and SuperAdmin): Link web (browser, username filled
  in, password asked) and Link móvil (no password, one phone only). The SuperAdmin with a company picked can use it too.
- **Turismo's menu by default:** dark, colour #5c2e91, menu in the top bar (applied once per person and browser).
- **Jelaf automático:** an Excel column to download what each import brought (several files in a .zip).
- **KT-TOOLS pull** no longer waits forever when a folder differs only in upper / lower case.

Setup: `php artisan migrate`, `npm run build`.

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
