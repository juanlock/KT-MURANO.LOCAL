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

### 2026-12-18 (Home)
- IT Admin igual a HTD-IT (17-12): menú 4 · Servicios con **Proveedores y servicios**, un árbol donde cada proveedor se despliega en sus líneas de internet y servicios (filtro por ubicación, búsqueda, ver inactivos, interruptor MultiBranch).
- **MultiBranch** (antes «Atiende todas las ubicaciones»): el proveedor aparece en todas las ubicaciones y su aplicación se crea sola en Aplicaciones, con logo.
- Proveedor con **Teléfono principal**; Aplicaciones con fondo (blanco / negro / transparente) y tamaño del logo.
- Resumen de la ubicación: mosaicos en **carpetas tipo iPhone**, **IP de equipos por red** (LAN / WIFI / WAN) y **claves Wi-Fi** bajo el teléfono principal (solo con permiso de contraseñas).
- Setup: migración nueva de IT Admin (corre sola en el deploy).
- Ventas del día (tablero, PDF y Excel): columnas **Pasajes, Encomiendas, Exceso y Total**.
- **Filtro estándar de fechas** en todas las pantallas: [Todos · Este año · Este mes] [Año pasado · Mes pasado · Semana pasada · Ayer] **HOY** [Mañana · Sig. semana · Resto del mes] [Rango], con las fechas exactas al pasar el mouse; cualquier botón se ancla (★) con doble clic.
- El botón **Actualizar** del tablero también trae la versión nueva de las pantallas.
- Sincronización de satélites: columnas **Nuevos / Cambiados / Borrados / Tablas** y pestaña del **puente Jelaf** con su versión; la PC de Dennis corre lun–vie 13:00 y 16:00 y sábado 11:00.

### 2026-12-17 (Home)
- Móvil de Turismo → Ventas: con la flecha › se pasa de hoy a los próximos 14 días; un día por venir muestra lo **vendido hasta ahora** (venta anticipada de Jelaf), pasajeros, salidas y cada bus con vendidos / asientos, sin ganancia.
- Jelaf: el **Rol de salidas** y la **venta anticipada** se actualizan **cada hora de 6:00 a 23:00** (hora de Perú, ~1,5 min por corrida); el resto sigue una vez a las 22:00. Los avisos rojos de esos tableros dicen «cada hora».

### 2026-12-16 (Home)
- Tableros de Turismo (web y móvil): debajo de cada tablero con datos de Jelaf, una línea roja «No es en tiempo real: última actualización …» para no confundir con datos al momento.
- «Sin piloto» pasa a **«Por programar piloto»** en las próximas salidas (web y móvil).
- Debajo de los botones de periodo (Hoy, Ayer, 7 días, Este mes, Mes pasado) una nota compacta del rango elegido: «Del Lun 10 Dic a Mié 16 Dic».
- Correo de la compañía: si el puerto 465 del servidor SMTP no responde, el envío sale por 587 (ya no se queda colgado).
- Links de acceso (celular / tablet): al vincularse guardan el equipo (tipo, sistema, navegador, modelo, pantalla, idioma, IP); al tocar el link en Logins se ve todo en un modal.
- Página de bienvenida del link: manual ilustrado paso a paso para crear el icono de Murano en iPad, iPhone y Android.
- Setup: migración de `login_links` (device_info, last_ip), corre sola en el deploy; `npm run build`.

### 2026-12-15 (Home)
- Tablero de Turismo → Operaciones: nueva pestaña **Rol de salidas** (Jelaf Programación): piloto de cada salida, salidas que partieron sin piloto y las de los próximos 7 días, carga y horas de cada piloto, y cuándo queda libre cada bus (llegada según los tiempos entre oficinas de Jelaf).
- Administración: nueva pestaña **Liq. por bus** (pasajes y encomiendas por placa, comisión y neto); en Caja, **Cobros y gastos de Jelaf** (gastos por punto y concepto, tarjetas, excesos); en Devoluciones, **boletos postergados**; en Canales, **ventas por internet** (plataformas, días de anticipación y rutas).
- Integración → Jelaf → AuraSoft: **una pestaña por archivo** también para los del catálogo (G07, G08, G10, G12, G17, G18, G21, GX20 y GX29), cada una con su historial, su descarga y «Importar ahora»; todas las pestañas permiten importar a mano.
- Al pie de cada tablero, la línea **«Jelaf:»** dice de qué menú y opción de Jelaf salen sus datos.
- Jelaf → nueva pestaña **Estadísticas**: una fila por cada corrida nocturna (inicio, fin, tiempos, reportes, archivos y registros) con su detalle en un modal.
- Jelaf deja de pedir los 4 reportes que llegaban vacíos (sus carpetas pasan a «--VACIO-EXCLUIDO»); las detracciones se piden una vez al mes.
- Todos los reportes de Jelaf cubren desde el 01-01: se cargó el año de Caja, el catálogo, los 6 reportes nuevos, Pasajeros Frecuentes y el Rol de salidas.
- Setup: `npm run build`. El año de Jelaf se carga en producción aparte (respaldo antes).

### 2026-12-14 (Optimum)
- Manuales: capítulo de IT Admin (menú, listas, equipos, cierre de ubicación, bóveda, monitoreo, Droplists; tickets por Helpdesk) y Turismo al día; manuales y flyers por tipo regenerados.
- Menú Manual → Su empresa: botón «Flyer Marketing (PDF)», el flyer para la web (sin datos sensibles, cifras ficticias), para todos los usuarios de la empresa.

- IT Admin igual a HTD-IT: listas desplegables editables por compañía (Droplists), cerrar / eliminar una ubicación preguntando a dónde va cada registro, grupos de timbrado del empleado, lista propia de Empleados de IT.
- IT Admin: fusionar duplicados, búsqueda global, documentos y foto del modelo en los equipos.
- La ficha de la ubicación como HTD: pestañas en su orden, mosaicos grandes con contador; Branch Locations (menú, Dashboard) abre la ficha.
- Menú de IT Admin con íconos por ítem, Branch Locations como enlace; menú lateral de Murano más compacto en altura.
- Tablas de IT Admin: los títulos de columna ya no se cortan.
- Setup: migraciones nuevas de IT Admin (corren solas en el deploy). Tickets quedan en Helpdesk.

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
