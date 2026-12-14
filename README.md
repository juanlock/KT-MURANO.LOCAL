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

### 2026-12-13 (Optimum)

- IT Admin igual a HTD-IT (2.ª pasada): galería, ficha de empleado, WIFI por ubicación, escaneo de red v2, FloorMap, monitoreo propio tipo Nagios (pestaña en el equipo y KPI en el Dashboard), paleta Fluent y tablas con el look de Networks IP.
- IT Admin, página de la ubicación: cada área con filas plegables (firewalls, teléfonos, móviles, switches, servidores, redes) y sus Servicios / Proveedores, con vincular proveedor a la ubicación.
- Todas las tablas: columnas redimensionables a mano (arrastrar o doble clic), guardado por usuario.
- Logins de la compañía: columnas de enlaces de teléfono / tablet que no se cortan; se puede quitar el enlace propio.
- Importar sitio web: un dominio sin barra final ya no pierde el host.
- Setup: `php artisan migrate` (migraciones de IT Admin del 12-13); el monitoreo corre con el scheduler (`itadmin:monitor` cada 10 min).

### 2026-12-12 (Optimum)
- **Logins Empresas muestra todos los logins** de Murano (empleados, pilotos, clientes, proveedores, vendedores, tienda): filtro por tipo, interruptor del portal del cliente y de activo / desactivado.
- **El dominio propio de una compañía abre su website** en la raíz (www.vanclem.com), sin pasar por la tienda online.
- La página "You're offline" del POS se repara sola cuando el equipo tiene internet.
- Vanclem y Giselle Dulces con su dominio en Murano; giselledulces.com servido como website importado.

### 2026-12-11 (Optimum)
- **Logins de acceso iguales en todas las compañías:** IT Admin (el SuperAdmin de la compañía) = `{compañía}-admin@kcoltech.com` con su clave estándar sin pedir cambio; Manager (todos los módulos) = info@ de su dominio (Hordex: hordex@qnet.com.pe); Helpdesk = helpdesk@ de su dominio. Se eliminan los logins y roles Info y Website. Turismo y KcolTech Net reciben su info@; los usuarios personales no cambian.
- El IT Admin y el Manager de las compañías nuevas entran con su email (Guimac no podía).
- **Agregar / Editar compañía con los mismos pasos:** en el paso 1 van la clave del Manager, el login y la clave del IT Admin; en Helpdesk, un solo email (recibe los correos y es el login del agente); en Defaults, también la clave de proveedores, vendedores y tienda. Al crear, todo viene lleno con los valores estándar para confirmar o cambiar. El Servidor local salió del modal (botón propio en la lista).
- **SuperAdmin → Logins Empresas** (nueva): los logins de acceso de todas las compañías con email, usuario, rol (cambiable), acceso, si entra con email, la clave si es estándar y botón para cambiarla.
- El grupo de menú **SuperAdmin** sale en orden alfabético.
- **El aspecto del menú es de cada usuario:** color, tipo de menú, contraído y demás se guardan en la cuenta; otro login abierto en el mismo navegador ya no lo cambia.
- Setup: Optimum tiene ahora Git para Windows instalado.

### 2026-12-10 (Optimum)
- **Carpetas de Jelaf ordenadas como su menú:** una carpeta por reporte con el mismo número y nombre (R1, R2, G01…G22; GX24 y GX34 para los que no salen en el menú), cada una con «Bajados por Juan» y «Bajados por Jarvis--AUTOMATICO», y un LEEME con el enlace, las variables y el horario.
- **Más reportes automáticos de Jelaf:** ventas web, boletos postergados, excesos, liquidación de unidades, informes de caja, tarjetas de crédito y 13 reportes más del menú (fecha abierta, consolidado de pasajes, etc.), uno por uno y con pausas.
- Jelaf corre **una sola vez al día, 22:00 hora de Perú**, en producción.
- La bajada de todo el año (desde el 01-01) corre aparte en DreamHost, sin cargar a producción.
- Tablero de Turismo → Administración: pestañas nuevas **Canales** (venta por canal, forma de pago, puntos, cajeros, servicio, por día y alertas de asientos con DNI inventado) y **Devoluciones** (notas de crédito, reintegros, fecha abierta, por cobrar, detracciones), vivas: cada tarjeta y fila abre su detalle.
- **Pasajeros** ya muestra diciembre (pasajes de Jelaf) y carga en ~1 s; el aviso de demora sale desde 3 s.
- Franja roja abajo cuando faltan datos, con los días que hay y los huecos reales. Grupos de pestañas en una sola línea.
- Webs importadas en su propio dominio con direcciones cortas (`/about.html`). New Era, Ruba, Guimac y kcoltech.net ya se sirven desde Murano.

### 2026-12-09 (Thundera)
- Compañías: icono **Satélite** (solo SuperAdmin, compañías preparadas como servidor local) con el instalador paso a paso en pestañas XAMPP / WAMP / IIS: descargas en orden, vhost / IIS / php.ini / hosts, base de datos, paquete, comandos en orden y comandos de rescate.
- Satélite: no pide verificación en 2 pasos, muestra solo sus módulos, sus `.bat` usan el PHP de XAMPP si no está en el PATH, la nube siempre con https y el instalador deja el icono en el escritorio.
- Sitio web: importar desde la computadora (ZIP o carpeta); al importar (dirección, ZIP o plantilla) el formulario de contacto se conecta solo a «Contáctenos». Nueva plantilla «KcolTech Net».
- Login: una página caducada ya no muestra «Page Expired»: vuelve al login (o a la página) con un aviso.
- API: 112 rutas que apuntaban a funciones inexistentes, quitadas.
- Setup: instaladores del satélite en `https://murano.kcoltech.com/descargas/satelite/` (fuera de git).
- **SuperAdmin → Sincronización de satélites:** todos los satélites (un tab por cada uno), su estado en tarjetas (al día / días sin sincronizar, últimas 24 h, pendientes, versión e IP) y la tabla de sincronizaciones. Si un satélite pasa 4 días sin sincronizar, llega un correo al SuperAdmin cada mañana mientras dure.
- Satélite: el icono del escritorio abre Murano **como aplicación** (ventana propia, sin barra del navegador) con el icono de Murano, y borra los accesos viejos. El asistente tiene un **Paso 4 · Soporte remoto** (Tailscale con auth key + SSH solo por Tailscale, con las llaves de todas las PCs de dev; IP y usuario se guardan una vez), los servicios que arrancan con la PC en opción 1 (XAMPP/WAMP) u opción 2 (MariaDB aparte), y comandos que sirven con Windows en español.
- Logins de la empresa: nunca barra horizontal ni cortes; el correo y los botones del usuario en columnas propias. Las tablas reparten el espacio sobrante a las columnas que se cortarían.
- El menú del SuperAdmin ya no cambia al elegir una compañía con menú predefinido (HORDEX, Turismo): ese menú es solo para los usuarios de la compañía.
- Setup: cada PC de dev necesita Tailscale con la cuenta de KcolTech y su llave de soporte en `config/satellite/support_keys.pub` (hoy solo Thundera).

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
