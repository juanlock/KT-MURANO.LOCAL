# PayPal, Call center, B2B / Hordex, user manual, Online Store vs Website, Portfolio catalogs

(Moved verbatim from CLAUDE.md on 2026-12-03 to cut the cost of every message; CLAUDE.md keeps the core rules and an index.)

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

### Local server / satellite (user's request, 2026-12-04, first for HORDEX)

- **What:** a company's own Murano on its PC (Windows + MySQL; **the user sets up the web server and restores the DB by hand**),
  working without internet; it **sends its changes to production every hour** (`sincronizar.bat` in the Windows Task Scheduler
  -> `php artisan satellite:sync`). Production is the mirror; data only goes satellite -> central (v1).
- **Where:** Companies -> Edit -> step **Servidor local** (SuperAdmin only, `components/CompanySatellite.vue`): its .env data
  (DB host / port / name / user / password, local address), status **draft -> active -> revoked**, **Descargar instalador (.zip)**
  (the code without its source + `.env` ready + signed permit + `instalar.bat` / `sincronizar.bat` / `LEEME.txt`), **Descargar
  base de datos (.sql.gz)** (only that company's rows + shared catalogs; never other companies, the SuperAdmin's login, tokens,
  logs, or the central's passwords / keys; encrypted values re-encrypted with the satellite's own APP_KEY), and the latest syncs.
- **Active = the company writes only there:** `SatelliteGuard` answers 423 to its people's POST / PUT / DELETE in the central
  (reading stays open; the SuperAdmin is never stopped). Activate FIRST, then download the database (nothing done in the
  central is left out). A new database download restarts the satellite's journal and id map: restore it right away.
- **How it syncs:** MySQL triggers on the synced tables (`Satellite::TABLES`: sales, purchases, products, clients, providers, the
  B2B tables, `settings.b2b_settings` counters) write `sat_changes` (who = `@sat_user`, hash-chained). Rows born on the satellite
  get ids from 1 000 000 000; the central gives them its own id (`satellite_id_map`) and translates the foreign keys. A failing
  change stops the batch (retried next hour, nothing lost); every change is kept in `satellite_journal`, every run in `satellite_syncs`.
- **Protection (the client's technician is Windows admin -- user's answer, 2026-12-04):** no `resources/src`, docs, scripts,
  seeders, tests, KT-TOOLS or .git; PHP without comments; only the modules in `config('satellite.modules')` work
  (`ModuleFlags`); an Ed25519 permit signed by the central (phpseclib, no extension) renewed by each sync, 7 days + 3 of grace,
  revocable. It deters and leaves a trace; an admin of that PC can still read the PHP (no paid encoder, user's rule 2026-11-10).
- Users are not synced (v1): create logins in the central and download a new database, or ask for a change.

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

- **Website Management is the SuperAdmin's only; companies have "Admin Website" (user's rule, 2027-01-01):** a company never
  chooses, imports or redesigns its website (menu and routes `superAdminOnly`, API `StoreSettingPolicy::build`, raw HTML
  sections included). It manages what is inside in **Admin Website** (`/website/admin`, permission `website_content`,
  `pages/website/AdminWebsite.vue`): Content (lists, `WebsiteContent`), Texts and pictures (`SitePagesEditor`), Menu,
  Structure (`SiteStructure`: order / hide / add sections, new pages; the site's own sections are hidden, never deleted) and
  Contact form. Appearance (notice on top, Google, colours) is a tab there for the SuperAdmin only.
  The module switch `website` (Settings -> Modules) is **Admin Website** (off = no public website either); Website Management
  is not a module (`noModule` in menu.js): the SuperAdmin always has it.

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


