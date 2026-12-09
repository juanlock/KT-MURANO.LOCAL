# People, logins, roles, permissions, payroll, transactional processes, employee tabs

(Moved verbatim from CLAUDE.md on 2026-12-03 to cut the cost of every message; CLAUDE.md keeps the core rules and an index.)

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
  'customer')`); no screen ever lists companies. **Sign in with the email** (user's rule, 2026-12-08) only when the login's
  ROLE is a **system user** (`roles.is_system_user`, Roles -> "Usuario de sistema"; on by name for SuperAdmin, IT
  Admin, Manager, Director, Operaciones, Supervisor Call Center) and no other system user has that email (`LoginLookup::isSystemUser` / `find`). Every
  other role (employees, pilots, customers, suppliers, sales agents, online store, info / website / helpdesk) signs in
  with the username only; its email may repeat across companies and is for "forgot password" (which takes the
  username, or a system user's email). The old per-login switch `users.email_login` is no longer read (Company logins
  shows a read-only "Sistema" tag). The SuperAdmin juanlock@hotmail.com always; juanlock@gmail.com is only its recovery
  mailbox, never a sign-in. Standard / demo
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

- **Employee details: View / Edit per tab** (`employee_tab_{tab}_{view|edit}`,
  Roles -> HRM -> Employees; edit needs view), enforced server-side by
  `App\Support\EmployeeTabs` (also the company + own-record boundary for the
  endpoints behind the tabs). A new tab on that page gets its own pair of
  permissions.


- **RRHH contracts and their templates (user, 2026-12-07):** HRM -> "Contratos de empleados" (`/contracts`,
  `pages/hrm/HrContractsList.vue`, `GET hr/contracts-list`) lists `employee_contracts` -- one row per contract, its state
  today (Vigente, Por vencer = ends within `HrContracts::SOON_DAYS`, Vencido sin renovar, Renovado = a later contract exists,
  Por iniciar), print, signed file, the employee's Contratos tab. The old generic `contracts` screens (an empty table) are
  retired from the router and menu. HRM -> "Plantillas de contratos" (`/hrm/contract-templates`, `HrContractTemplates.vue`):
  the text as it prints (contenteditable, keeps tables / alignment; or HTML) + "Insertar dato" (`HrContracts::PLACEHOLDERS`),
  preview with a real employee. Editing a general model (company_id null) saves the company's own copy by key; "Restaurar
  original" deletes the copy. Bodies pass `HrContracts::cleanBody()` (RequestSafety lets `$.body` through for these URIs).
  Permission `hr_contracts` for both.
