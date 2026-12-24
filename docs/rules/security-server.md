# Login security, Hostinger limits / CDN, mail guard, production scheduler, network security

(Moved verbatim from CLAUDE.md on 2026-12-03 to cut the cost of every message; CLAUDE.md keeps the core rules and an index.)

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
  password reset also unlocks. **Standard passwords are never recognized**
  (user's rule, 2026-12-24: saying "you used a standard password" tells an attacker
  how to get in): no check at sign-in, none in the password rules, no screen text
  mentions them. A forced change happens only when an admin ticked "must change"
  (`users.must_change_password`; never demos nor `password_locked`), and its screen
  just says "Choose a new password to continue". **Password rules** for every
  password a person chooses (forced change, Profile, reset links, portal): 8+ with
  letters and numbers, not the email, not one of the last 3 (`password_histories`);
  passwords an admin sets for someone else are not checked. **Two-step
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
  hPanel cron `/usr/bin/php <PROD_PATH>/artisan schedule:run` (since PHP 8.4, 2026-12-08: `/opt/alt/php84/usr/bin/php`, the console `php` stays 8.3) (Hostinger has no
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

