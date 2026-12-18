# Frontend conventions: boards, money, exports, forms, menus, tables, dropdowns, dates, lists

(Moved verbatim from CLAUDE.md on 2026-12-03 to cut the cost of every message; CLAUDE.md keeps the core rules and an index.)

## Frontend Conventions

(Reloaded by Wake-up, like the Development Standards.)

- **No coloured line on ANY side of a card (user's rule, 2026-12-03: "no me agrada la línea de la izquierda en un box"; then "no
  línea, bordes arriba o izquierda o derecha de una tarjeta, prefiero color y texto blanco si tienes que ponerle color").** Never
  `border-left / -top / -right: 2px+ solid <colour>` nor `box-shadow: inset ...` to mark a box, card, note, row or quote. When a
  card needs colour it is an almost transparent tint with the text in that hue (the Ventas tab standard below); no side lines.
  No small text in a card: 13px at least, the key figure (e.g. the %) is the big one.
- **Board sections: the "Ventas" tab standard, almost transparent (user, 2026-12-03, "compara los colores del tab Ventas... son
  casi transparentes, ese es el estándar"):** each section gets its own hue -- the title band in an almost transparent tint with
  the text in the hue's dark tone, the body white, a thin grey border all round (blue #e6f4ff / #0958d9, green #f6ffed / #389e0d,
  red #fff1f0 / #cf1322, purple #f9f0ff / #531dab, amber #fffbe6 / #ad6800, teal #e6fffb / #08979c --
  `TransportCashbookPanel.vue` `.t-*`). Sub-boxes inside a card: the same tint with the figure in the hue's colour. Never strong /
  saturated fills, and charts in soft tones too.
- **Charts: no plain bar lists (user, 2026-12-03, "las barras están casi fuera de uso"):** a share of a total is a donut with the
  total in the centre and a legend (amount + %) beside it, hover highlighting the slice (`TransportCashbookPanel.vue` "Cómo se pagó").
- **A card that is a sum shows its parts inside (user, 2026-12-03, Caja):** a total and the figures that make it up are one box --
  the total on top, its parts as sub-boxes joined by "+" (or "−" / "=" for a difference), each with its % and a one-line helper (i).
  A figure that is a PART of another says so ("20 % de las ventas"), never sits beside it as if it were added. No extra
  proportion bar when the sub-boxes are already coloured (user, 2026-12-03: "no tiene sentido si las tarjetas ya tienen color").
- **"Viva" / "vivo" = clickable to its detail (user, 2026-12-03):** when the user says a card or chart must be "viva", a click
  on it opens a modal with the detail behind its value -- the list of records it counts (one line per row, each with an "Abrir"
  button to see / edit the record in another modal) or an explanation of why it has that value. Cards: `TransportStrip` item
  `onClick` (hover shadow + "Clic para ver el detalle"). Example: Reclamos board (`TransportClaimsPanel.vue` +
  `FormSubmissionModal.vue`). New board cards should be live by default.
- **A live chart = EVERY part of it, ALWAYS in a modal (user, 2026-12-03, Gastos):** every box / bar / slice / point / legend
  name opens a modal with its detail (also "Otros": the list of what it groups, each with Abrir); never a jump to another
  screen (supplier invoices: `PayablesListModal`). Apex: `chart.events.dataPointSelection` (treemap, bar, donut) or `click`
  (area / line, by `dataPointIndex`), `legendClick` with `toggleDataSeries: false`. Example: `TransportExpensesPanel.vue`.
- **Text inside a chart is 14 px or more, or it is not shown (user, 2026-12-03):** a box / slice too small for a readable
  label keeps at least its % and amount (user, 2026-12-03: "por lo menos pon en cada cuadro el % y monto") and only its name
  goes to the helper (tooltip). The % and the amount are the big lines.
- **A board never scrolls, not even inside a block (user, 2026-12-03, Reclamos):** no vertical or horizontal scrollbar; a
  list on a board shows the rows that fit (the most urgent first) and a "Ver todos (N)" link opens the rest in a modal.
  Adding a block means shrinking the others.
- **The bar chart is the LAST option (user, 2026-12-03):** first a pie / donut or an area chart (the user's preference; squares were rejected on Reclamos), then a table / grid of squares (one per item with its figure,
  e.g. Combustible's rhythm per bus), cards, a treemap or a donut; bars only when nothing else reads better.
- **Every money chart says its currency** in the title ("(S/)" / "(US$)"), and when it adds dollar invoices converted to
  soles, a note UNDER the chart says how many, US$ -> S/ and at what rate (`TransportExpenses` returns `usd`).
- **Card content always centred (user, 2026-12-03):** title, figures and helpers of every card / KPI box are centred; a
  label-amount list inside a card (a subtraction) is a centred block. Tables / lists inside board sections keep their alignment.

- **Warehouses are scoped by the model (2026-11-05).** `Warehouse` has a global scope `company` on routes behind `auth:api` (like `Account`): an Admin sees their
  company's, a SuperAdmin the picked company's, AdminSystem all. Relations to a warehouse use `->withoutGlobalScope('company')`: old `product_warehouse` rows (1,305) point to other
  companies' warehouses and must not come back null. A new relation to Warehouse does the same.
- **Documents speak the company's language (2026-11-05).** `SetPdfLocale`: company's `default_language` on PDFs and printed documents (`resources/lang/{locale}/pdf.php`). Email and SMS
  templates: pool 999 per locale, Spanish rows now in Spanish. Bare `__('text')` keys: `resources/lang/es.json`.
- **Board cards are coloured (user's standard, 2026-11-26):** the key-figure cards of every board (`TransportStrip`) each
  have their own soft colour (navy, orange, teal, purple, green, blue, magenta), the label and the figure centred in that
  colour, no vertical line on the left. Every board shows its objective at its foot on a tinted box (`ReportSourceBar` GOALS),
  and a board that does not follow the date filter hides it (`Dashboard.vue` NO_DATE_TABS).
- **Money is always shown the same way (user's rule, 2026-11-27, `lib/moneyColumns.js`):** every table or detail with money
  has a group **Ingresos** (Pasajes, Encomiendas, Excesos, Total) and a group **Egresos** (Combustible, Peajes, Personal =
  planilla + pago por viaje, Depreciación, Otros = mantenimiento + agencia + refrigerios, Total), then **Ganancia / Pérdida**;
  "Egresos", never "Gastos"; Ingresos header green, Egresos orange. Headers: the first column and every header that stands
  alone or groups others (Ruta, Pasajes, Ingresos, Egresos, Ganancia) bigger and bold; the sub-headers under a group smaller. A cost without real data shows 0 with the
  `lib/transportNoData.js` helper. `TransportProfit` gives each trip `income.tickets / parcels / excess` apart.
- **Board exports (user's rule, 2026-12-01): the PDF is a print screen, the Excel is the one that gets customised.** The PDF
  of any board = what the user sees on screen, on one A4 landscape page (`lib/screenPdf.js`, html2canvas + jsPDF; the
  Dashboard's tab bar has a PDF button for every board; a board's own PDF button calls the same) -- never a text-only PDF.
  The Excel looks like the board (one value per cell, never several figures in one cell) and has options -- header with the
  date, colours, cards, another layout -- that each user's choice keeps (`components/ExcelOptionsButton.vue`, saved in
  `users.ui_preferences` key `xlsx.<board>`). Done: Ventas (como el tablero / planilla de Mayte), Producción (PDF), Programación
  (Excel one value per cell). Elements with class `no-print` are left out of the capture.
- **The boards' top (user's rule, 2026-12-01):** the dark bar holds ONLY the group titles and the boards' names. Under it, one
  tools line: "Filtrar por fecha" on the left; on the right the board's own buttons (Completar, Excel, Por Origen...), then
  the direction (Ambos / LIM → CIX / CIX → LIM, `lib/boardDirection.js`, boards with two directions), ONE PDF (the screen
  capture, with "una hoja / varias hojas / una dirección por hoja") and A− / A+. A board sends its buttons there with
  `<Teleport to="#bt-tools-slot" defer :disabled="!inBoard">` (`inject('boardTab')`); it never shows a second PDF button.
- **Every input form has the same layout (user's rule, 2026-12-02), from the employee's "Información general" tab:** the
  label on the LEFT of its field in ONE line (shorten a long label; it ends in "…" with the full text on hover), low rows,
  sections as `<h3 class="sec-h">` (a tinted band in the company colour). Global in `assets/theme.css`: every
  `.page .ant-form-vertical` form item at least 300 px wide switches to it (container query); narrower ones (phones,
  narrow grid cells) keep the label on top; `class="form-stacked"` opts a form out. A new form: one field per row in
  narrow panels (no 2-3 column grids under ~600 px), never a manual " *" in a label (antd marks required fields).
- **A dashboard fits one screen (user's rule, 2026-11-05).** Almost never a vertical or horizontal
  scroll: compact it, or move the rest to another tab. The critical information holds the center. No
  explanatory text on the board: it goes in an (i) popup (`a-tooltip`) or is cut down. Only a super critical
  message goes in the center, in ONE line on a red background; anything informational is a helper.
  Check it at 1440x900 and 1366x768 (`useFitHeight`, `lib/transportCharts.js`). A phone stacks the blocks.
- **No text written by hand in one language (user's rule, 2026-11-05: "todo debe ser español para esa empresa").**
  A screen's text goes through a translation key with its Spanish (a migration adds the row; `$t('key')`, or `t` from
  `i18n/index.js` in a script) or `tr('English', 'Español')`. Keys `tx_*` came from a sweep of the screens the companies use
  (migrations 2026_11_05_130000 / 130100); install-wide SuperAdmin screens (Update, Mail, SMS, Backup, Pay gateways) were
  left out. A stored name the code compares (`payment_methods.name`) stays as it is: only what is shown is translated
  (`looseTranslation`).
- **Collapsing the side menu = the menu goes to the top bar (user's rule, 2026-11-10).** On a computer (not a phone, not a hospital, which has its own button bar) the
  collapse button hides the side menu completely and its groups become buttons next to that button; a click opens the group's items in a popup there (nested
  groups as titled SECTIONS inside that same popup, never a second nested popup -- those lost their anchor and stayed on the page, 2026-12-02; the popup
  scrolls), what doesn't fit goes under "Más". The company's logo then replaces the person's picture on the account chip (a white logo on a plate of the primary colour,
  `lib/logoTone.js`) and leaves the left of the bar to the groups. Same tree, permissions and order as the side menu: `SidebarMenu` with `horizontal` (`AppTopbar` `topNav`,
  `AdminLayout` `topNav`). **The whole bar then takes the company's primary colour** (2026-11-10: it shows that the bar is now the
  menu): white text, the icon buttons on white chips. Rules that reach inside the bar go in an UNSCOPED `<style>` block (a scoped
  `:global(.a) .b` drops everything after `:global`).
- **Pin = icon rail (user's rule, 2026-11-20, from Hordex):** besides "collapse" (the hamburger: menu to the top bar), the
  side menu has a **pin** button (`ui.sidebarRail`, per browser): icons only, each group's submenu opens on hover. A
  company can start pinned (`settings.sidebar_collapsed_default`, once per browser session; Hordex). A whole group can be
  hidden for a role with `menu_hide:<group key>` (`lib/menuVisibility.js`), a screen with `menu_hide:<route>`.
- **List + detail screens on a phone (user's rule, 2026-11-21, every module):** the list on the left, the record on the
  right on a computer; **on a phone only**, the right side becomes a full-screen modal and the list takes the whole width.
  Use `components/DetailPanel.vue` as the right column (`:open`, `@close`, the column's span / xl as attrs) and
  `lib/useIsPhone.js`; a panel that always shows a "new" form opens on the phone from a "Nuevo" button shown there only.
  Done for the B2B screens (Guías, Facturas, Compras, Clientes / Productos / Proveedores). Hordex's split is 40 % list / 60 %
  record (Clientes).
  **(user's rule, 2026-11-23)** Such a screen has a blue **"Agregar Nuevo"** button above the list (always, not only on a
  phone), and opens with the **latest record selected** (the list's first row), its detail and buttons on the right; the
  new form only appears with "Agregar Nuevo" (on a phone nothing opens until a row is tapped).
- **Projects: four pillars as stages (user's rule, 2026-11-22):** Requerimiento, Análisis y Diseño, Implementación,
  Puesta en Marcha (`App\Support\ProjectPillars`; tests inside Implementación, support / closing inside Puesta en
  Marcha). A new project is born with them plus objective 1 "Definición del alcance del proyecto ..." and its meeting
  task; the standard templates are grouped in them and applying one fills these stages (never new ones by name).
- **Project members, any company (2026-11-22):** "Mis proyectos" (`/mis-proyectos`, account menu; `my/projects`,
  `my/tasks/{id}`) shows a member their projects (their tasks first, the rest read only); they record progress and upload
  documents only on tasks assigned to them (or as project manager). Membership opens the project's endpoints even
  across companies and without the Projects module (`ProjectTeamController::project/taskInScope`,
  `EnforceModuleFlags::memberRequest`). Project -> Configuración: links, web access addresses, members' credentials
  (standard password shown, changed ones never), WhatsApp text / one-device link, email through `CompanyMail`. Another
  company's member's login is shown only to the SuperAdmin.
- **Opening a record = a panel from the right, half the screen, compact (user's rule, 2026-11-22, first done for
  project tasks: `pages/projects/TaskDrawer.vue`):** name on top; what it is on the left; the informative fields
  (stage, assigned, status, dates) grouped on the right; then the activity log (`task_activities`: date and time +
  progress, filled by the assigned person); then documents, links and gallery. Full width on a phone.
- **Dropdown lists are never cut (user's rule, 2026-11-21):** an open `a-select` list is at least 260 px wide and a long
  option wraps instead of ending in "…" (global rule in `assets/theme.css`; the library ignores ConfigProvider's
  `dropdownMatchSelectWidth` for the width). In a narrow table cell give the select room or `:dropdown-match-select-width="false"`.
- **A page title can go in the top bar** (2026-11-21, Hordex: "usemos ese espacio"): `useBarTitle(fallback)`
  (`composables/useBarTitle.js`, sets `ui.barTitle`, cleared on unmount; the company's own menu label wins) shows it in bold
  next to the company name instead of a page header; hidden on a phone (it overlapped the logo). Every B2B screen uses it.
- **A migrated client's screens look like its earlier system (user's rule, 2026-11-20: "muy parecido a su sistema
  anterior para que no se queje o pida capacitación"):** same menu options, names and order, same first screen, same
  board layout; Murano's extra screens hidden for its daily role.
- **No language button in the top bar, anywhere (user's rule, 2026-11-10).** It repeated the language of Settings / Profile:
  `show_language` is 0 in every company and the switch and the header-icon key are gone. Don't bring it back.
- **The alerts bell is each company's choice, off by default (user's rule, 2026-11-10).** System Settings -> General -> "Mostrar
  alertas" (`settings.alerts_enabled`, SuperAdmin or `setting_system`) and, when on, WHICH alerts (`settings.alerts_types`; at least
  one, only those of the company's modules: `PendingWorkController::types()` / `saveTypes()` / `config()`). Off or nothing picked =
  no bell (`pendingWork.enabled`). A new alert type joins that catalog; it is never shown to a company that didn't pick it.
- **A header icon that belongs to a module shows only when the company has that module on (user's rule, 2026-11-20).**
  Clock in / out = attendance = the HRM module (`hrm`): no HRM, no clock icon (`AppTopbar` `canClock` uses
  `auth.moduleEnabled('hrm')`) and `attendance_self` refuses it on the server. A new header icon tied to a module checks
  that module the same way, besides the role's permission and the header-icon switch.
- **Country and phone fields (user's rule, 2026-11-21):** a country is chosen from the list (`<CountrySelect>`, global
  component; stores the English name as before, so `DateFormats` keeps setting the date format from it; a new record
  starts in the company's country, `auth.user.company_country` from `App\Support\Countries`), and every phone is
  `<PhoneInput>` (global: calling-code select + number, stored "+51 987654321", the company's code by default, or the
  form's own country with `:country`). The company form asks the country first and requires it. Never a bare `<a-input>`
  for a phone or a country in a new form.
- **Dropdowns are alphabetically sorted by default.** Any `<a-select>`/combobox
  option list (Vue `computed` building `{value, label}` options) must be
  sorted alphabetically by its displayed label, using the shared
  `sortByLabel()` helper (`resources/src/lib/filterOptions.js`) -- wrap the
  options array in it rather than writing an ad-hoc `.sort()`. Apply this
  when creating a NEW dropdown, not just when fixing an existing one.
  Exceptions need a deliberate reason (e.g. a "Manage Menu" admin-defined
  order, or a list where recency/relevance genuinely matters more than
  alphabetical) -- default to alphabetical unless there's a reason not to.
- **Dates follow the company's country and can be typed (user's rule,
  2026-10-25).** `settings.date_format` comes from `companies.country`
  (`App\Support\DateFormats`: Peru / Spanish-speaking DD-MM-YYYY, USA
  MM-DD-YYYY; set again when the country changes). `<a-date-picker>` and
  `<a-range-picker>` are replaced app-wide by `components/CompanyDatePicker.js`
  (main.js): they show that format with a "dd-mm-aaaa" hint and accept typing
  with or without separators, 2- or 4-digit year (`lib/dateInput.js`); the
  stored `value-format` never changes. Don't hard-code a display `format` on a
  new date field -- the wrapper sets it.
- **Links to another module's page respect the role** (2026-10-06): use
  `<PermLink :to="..." permission="Sales_view">` (global component,
  `components/PermLink.vue`) instead of a bare `<router-link>` -- a user whose
  role can't open the target sees plain text, never a link to "no access".
  Use the target route's `meta.permission`.
- **Lists come back as they were left (user's rule, 2026-10-13).** A list
  with filters registers them with `useListState(key, { filters, datePreset,
  ... }, crud)` (`composables/useListState.js`) during setup, before its first
  fetch: when the user returns with Back / Forward (the page's Back =
  `$goBack`, or the browser's) the filters, dates, page, page size, search
  and sort are restored; opening the list from the menu starts fresh. Forms
  opened from a list return with `goBack(router, '/list')` on **Save** and
  **Cancel** (never a bare `router.push('/list')`, which drops the filters).
  Done for Sales, Purchases, Quotations, Customers, Suppliers -- apply it to
  any list that gets filters.
- **Every list / table page uses our standard table (user's rule, 2026-11-15, Goku: "cuando debo crear un formulario de
  tabla y ponerle filtro debo usar el standard"):** `DataTable` + `useCrudTable` (`components/DataTable.vue`), never a bare
  `<a-table>`: it brings the search box, column chooser, width, density, refresh and server sorting (`sorter: true` + the
  column's `dataIndex`; the endpoint takes `page` / `limit` / `SortField` / `SortType` / `search` and answers
  `{ <rows>, totalRows }`). The page's filters go in DataTable's `#filters` slot, **beside the search**, never in a card of
  their own; the date filter there is the full `PresetRangeFilter` (preset buttons + Start / End fields), **never `compact`**.
  Examples: KT-Log, Change history (2026-11-15).
  **Every table row is ONE line (user's convention, 2026-12-02):** no cell wraps to a second line (DNI, phone, names...):
  `white-space: nowrap` + ellipsis on the cells, the column's `ellipsis` title shows the whole text on hover, and the columns
  get the width their content needs. **The standard table does it for every list** (`DataTable.vue`: in Fit to width -- the default -- the columns share the width, every cell is `nowrap` + ellipsis with the whole text on hover; it used to wrap into 2-3 lines); a column that must wrap on purpose (a long note) sets `wrap: true`.
- **Date range filters: our own filter is the standard (user's rule,
  2026-10-05).** Every list / report / dashboard that filters by a date range
  uses Murano's date filter -- the shared preset buttons (All, Today, This
  Week ... Last Year, `lib/datePresets.js`; double-click = the user's default
  ★, `lib/datePresetDefault.js`; dropdown on phones) plus the editable
  **Start date ... to ... End date** fields -- never a bare `<a-range-picker>`
  or two separate From / To `<a-date-picker>`s, and never a new ad-hoc
  filter. Use, in this order:
  - **`PresetRangeFilter`** (`resources/src/components/PresetRangeFilter.vue`)
    -- drop-in for `<a-range-picker v-model:value="range"
    value-format="YYYY-MM-DD" @change="reload">` (`allow-all`, `compact`,
    `apply-default` props). The default for any new page.
  - **`DateRangePicker`** -- reports that keep dayjs values or need
    `show-time` (it renders PresetRangeFilter, plain picker only with time).
  - **`DatePresetButtons` + `DateRangeFields`** -- only for pages that keep
    their own preset key / `applyPreset()` (Sales, Purchases, Customers, POS
    Sales, Bookings, Payments report, Dashboard).
  **The standard date bar (user, 2026-12-18)** -- `DateQuickBar.vue`, rendered by all three, left to right:
  `[⚠ Todos · Este año · Este mes] [Año pasado · Mes pasado · Semana pasada · Ayer] HOY [Mañana · Sig. semana ·
  Resto del mes] [Rango] [Día ‹ ›]`. HOY in the centre, highlighted; every button shows its exact dates on hover;
  Todos warns it may take a while; Rango shows the From / To fields. Este año / Este mes = from the 1st up to today;
  Semana pasada = today and the 6 days before; Sig. semana = today and the 6 days after; Resto del mes = today to month end. The list,
  order and ranges live ONLY in `lib/datePresets.js` -- never a page-made list of date buttons.
  Applies when creating a NEW page/filter and when touching an old one (swap
  it). Date *fields* where data is typed in (a contract's start/end, a leave,
  a holiday) are not filters and keep `<a-date-picker>`.

- **Tables: NEVER a horizontal scrollbar, and the first two columns are never cut (user's rule, 2026-12-09, after more than 10
  requests):** use `composables/useColumnWidths.js` -- the first two columns take the width their longest value needs, the
  others shrink to fit; the user drags a header edge to set a width and hides / shows columns (button Columnas), both saved
  on the account per table. If the table still does not fit a modal / drawer, the modal goes to full width (100vw).
- **Modals go to the far right (user, 2026-12-07):** a record / detail modal opens at the far right of the screen, full height (`<DetailPanel modal>` does it; a new modal follows the same rule). A list + detail screen whose panel would shrink the table and cut it (horizontal bar) uses `<DetailPanel modal>` so the table keeps its whole width.

## Column width by hand, every table (user's convention, 2026-12-13)
"Las tablas que cortan el contenido deben tener la opción de cambiar el ancho manualmente, con el mouse o un número."
`lib/tableResize.js` (installed in main.js) gives EVERY Ant table a handle on each header's right edge: drag = width,
double-click = type it in px (empty = automatic); saved per user / screen / table / column (`tbl_widths` user pref).
Tables with Ant's own resizable columns (`useColumnWidths`) keep theirs. Never turn it off for a screen; a new table needs nothing.
