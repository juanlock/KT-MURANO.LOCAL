# Turismo Cautivo (1025) and the transport modules: open questions, operating model, roles, agencies, profit, monitoring, boards

(Moved verbatim from CLAUDE.md on 2026-12-03 to cut the cost of every message; CLAUDE.md keeps the core rules and an index.)

## Open with the user (2026-11-06, KT-HOGWARTS switched off for some weeks)

**Turismo Cautivo's presentation moved to Monday 2026-11-16, time not set yet (user, 2026-11-14):** everything that company sees must be in Spanish.
The user focuses on the dashboard; phone tests with the audience only if the chance comes -- then make, that day, fresh WhatsApp links
(one per phone, hostess preferred: no 30 s stop wait) and a test trip open at that hour (copy of a demo trip, tagged demo, note "Prueba"),
and delete the test trips afterwards. The 2026-11-14 test (trip 3743, Edward in Peru) was removed and its links revoked by Pa Llevar
on 2026-11-15. Lessons of that real-phone test (now fixed): WhatsApp's link preview took the link (a link is claimed only by a browser
POST); an iPhone standing still gives no speed (unknown speed + good fix = stopped, position polled every 10 s); a test trip must NOT
be tagged demo (the demo routine moves it); test My trip with the browser's own GPS (`localStorage mt_real_gps = '1'` turns the PC's
simulator off). Before it, check that
Reporte de salidas opens on real data. Only Reporte de salidas and Reclamos hold real data; the other transport tabs are demo.

Waiting for the user's answer -- bring these up, don't decide them alone (remove each one once settled):
1. **Daily departures screen: built 2026-11-10** (see Transport below). To ask the client at the meeting: who fills the report in each agency and when it is closed, whether every agency will sell on the POS, when toll and fuel are known, who gets the daily PDF.
2. **The questions for the meeting are ONE Murano form (2026-11-10; 2026-11-11: cut to 17 questions, "no quiero cansarlos", one link since
   only the owner and the supervisor answer):** "Cuestionario Nro. 1 - NOV 2026", `https://murano.kcoltech.com/f/tcpreguntas2026`, three tabs
   (Gerencia y administración, Agencias, Flota y operaciones), "Guardar" / "Guardar y enviar" on top (migrations 2026_11_10_170000,
   2026_11_11_120000 / 121000 / 140000; answers in Forms and emailed to juanlock@kcoltech.com). Forms gained: the layout element `tab`, the
   switch `save_draft` (what is typed stays on the device; "Guardar" stores it as a draft on the server -- `form_submissions.status` draft / sent,
   `resume_token` kept by the browser -- nobody notified; "Guardar y enviar" sends and notifies; both update the same submission). The 65 original
   questions are kept in the form's settings (`fields_v1`); the ones left out are asked at the meeting. The answers settle items 3, 5, 6 and 7.
3. **The client's data:** which 4 buses have deluxe seats (all 17 say 15; our guess 103, 104, 370, 380); name, plate and seats of
   the 2 missing buses; where each report's buses go; what CV is; Chiclayo's toll and fuel.
4. **2026-11-16:** the user reviews the Risks thresholds.
5. **Vehicle monitoring:** do the buses already have GPS, from which provider, and does it give access to its data? What the client considers late (10 min is ours)? A photo at every arrival, or only at the destination (every arrival is ours)? Keep the GPS trail 30 days (ours)?
6. **Terminals, the user asks the client (2026-11-06; nothing is built until answered):** the user describes a terminal as a small premises that stores the parcels for the next route, where passengers get on and off. Today terminals have no warehouse, staff or parcels. Does each have its own staff with a login, or is it run from the city's agency? Does it sell tickets and take money, or only board passengers and receive parcels? Is a parcel received at a terminal and picked up there by the bus (terminal -> bus -> terminal, with a history of where it is)? Do all 39 work like that, or are some only sales or stops: Móvil PNorte, Móvil Chiclayo, Oficina Galves?
   Also to check on the list: "Lambayeqye 2" (misspelt?), Ilo under Lima, Chimbote and Virú under Trujillo; coordinates missing for Ilo, Oficina Galves, Puente Nuevo, José Gálvez, La Pampa; most others are approximate.
7. **Agencies without internet (the client's request, 2026-11-10; proposal given, nothing built):** agencies lose the internet for hours and their tablets / phones only reach the local network. Proposed: a small Murano server in each agency on its LAN, synced with production over HTTPS when the line is back. **The user's direction (2026-11-10), instead of seat quotas between agencies:** a **call center at the head office**; an agency without internet phones it, the call center sells / books in production, and the agency registers locally what it can (the passenger's or parcel's data, photos) and the sync updates production when the line returns. Numbering by agency series, uuid + idempotent sync. The POS's browser offline mode doesn't cover seat selling. Nothing built; the client's answers are in the questions document for 2026-11-15.
   **The client now prefers its module on its own hosting (2026-11-10):** (2026-12-04: the satellite now exists, built first for HORDEX -- `docs/rules/modules.md` "Local server / satellite".) Proposed, nothing built: a whole Murano install in "satellite mode" (one company, only the transport modules, the rest blocked by the code), activated with a key that the SuperAdmin creates in the central install (systemOnly screen); the central address and key are mandatory and only a SuperAdmin sees or changes them on the satellite; HTTPS sync with the central. On hardware the client controls this can't be enforced 100 % (they hold the code and the database): contract + key the central can revoke. Questions for the client are in the questions page.
   **The user's direction (2026-11-10): technical protection, not a contract.** Untrusted but necessary satellites: the client's hosting is their peace of mind, but they get ONLY what they need. Agreed so far: the satellite package carries no source (`.vue`, `resources/src`, scripts, docs, KT-TOOLS) -- only the compiled JS of its screens and the PHP it runs, each satellite reports its address / IP to the central; the central detects and shows satellites in a dashboard tab **for the SuperAdmin only** (approve / revoke); a login against the central when the satellite starts, and an unauthorized satellite is refused (signed permit that expires, offline grace). **No paid tools (user, 2026-11-10): no ionCube** -- free measures instead: minimal PHP, free obfuscation, the owner's figures / reports / profit only in the central, sync keys only in the signed permit. We will have access to the client's computer / hosting to install a cron job (the sync runs from cron). **Fixes reach a satellite only as patches from the central** (user, 2026-11-10: nobody edits code on a satellite): the repo stays readable, the package is obfuscated when built (light: comments out, local variables renamed, class / method / route names kept because Laravel calls them by name; the name map stays in the central to read errors), signed by the central, verified by the satellite before applying, with a backup and rollback; the Satellites tab shows each one's version. **Every satellite keeps a transaction journal** (who, when, which record, before / after, device; numbered and hash-chained so a gap or an edit shows) and the sync sends it to the central, together with its error log. **The user approved these recommendations (2026-11-10)**; building starts after the transport module. **Parked by the user until the transport module is finished; nothing built.**
   **No permit limit (user, 2026-12-24: "quita el limitador de permiso"):** a satellite never stops for days without syncing -- only a revoke stops it; the central emails the SuperAdmins after 4 days. Packages built before 2026-12-09 (HORDEX, 08-12) still check the permit date, so the central signs 10-year permits (`config/satellite.php` `permit_days` = 3650) and their next sync frees them.

8. **The owner decides whether agency supervisors see money (user's rule, 2026-11-11: sensitive, his call).** "Mi agencia" shows the
   agency's ticket and parcel amounts (S/) to its supervisor -- never profit or costs -- and **keeps showing them until the owner answers on
   2026-11-15** (user, 2026-11-11). The question is DUE-1 in the questionnaire (tab DUE, radio: yes / no amounts / at the meeting). The
   questionnaire's tabs carry who answers them: DUE owner, GER management, SUP agency supervisor, FLO fleet. DUE-3 asks his email for his own
   owner login. The Manager login (turismo-manager@kcoltech.com) is named **Julio Valladares** (the owner) for the presentation (migration
   2026_11_11_150000).
9. **Demo calibrated on Thundera, 2026-11-12 (user):** eight months of history since 2026-11-18 (`TransportDemoDay::HISTORY_DAYS = 243`; 182 before, 60 at first;
   the demo buses on the road leave a GPS trail every 2 min, `TransportDemoDay::gps`, `transport:demo-gps` every 10 min) and each trip
   filled 20 %-70 % of its seats (`demoFill`, was 30 %-100 %): ~S/ 2,750 of tickets a departure (the client's report of 04-11: S/ 2,522),
   ~20 departures a day over the 4 agencies = ~S/ 1.6 M of tickets a month; the owner's profit ~33 % (was ~50 %) with OUR cost assumptions.
   The hourly routine only works on trips from 3 days ago on (plus never-filled ones) and `seatState` indexes by id: 666 s -> 1.5 s. The first
   run on a database without the history takes ~5 min (317 s on Thundera; 158 s on the server). **In production (2026-11-12, user's yes):**
   built once over SSH (`transport:demo-day --company=1025`, production backup first) and `companies.demo_daily = 1` for Turismo, so the hourly
   `demo:daily` keeps it current -- `demo:daily` only refreshes companies with that switch on (until then only 1021 had it).

The monitoring has been tested with simulated GPS only: try it on a real phone with a real trip before the 15th.

Spanish review (2026-11-13): PDFs, the customer portal (485 texts) and the server's messages are done. **The API answers in the
screen's language:** the SPA sends `X-Locale` (`lib/http.js`, from `<html lang>`), `App\Http\Middleware\SetApiLocale` applies it, so
`__('English text')` in a controller + its row in `resources/lang/es.json` (and Laravel's validation messages) reach a Spanish screen in
Spanish -- a new controller message is written that way. Queued notifications set `$this->locale` to the company's `default_language`
(meetings, asset validation). Left out: the online store's messages (Turismo has no store) and hospital / school / MRP / integrations /
SuperAdmin-only screens. Not tried yet: a real send of the meeting and asset emails. (Production's `.env` has no `QUEUE_FAILED_DRIVER`: the default `database-uuids` applies and
its `failed_jobs` table has the `uuid` column -- checked 2026-11-10; writing `QUEUE_FAILED_DRIVER=database-uuids` only makes it explicit.)


- **"Control de Calidad" is a standard role of every company (user's rule, 2026-11-18): complaints are handled by quality
  control, never by the owner.** Its home is the complaints board (`/transport/quality`, `TransportQuality.vue`; forms_view) and
  it opens the forms; access login `{slug}-calidad@kcoltech.com` (access password), part of every demo. **Done only for Turismo
  Cautivo** (migration 2026_11_18_150000: role, turismo-calidad@, Daniel = login `operaciones`, email administracion@transportescautivo.com (his current one) moved to it).
  **Pending: apply it to every company** (CompanyRoles / CompanyLogins + the demos; a non-transport company needs a complaints
  page of its own -- the board today reads the transport complaints form).
  **At Turismo Cautivo it is merged into "Operaciones" (user's rule, 2026-11-18):** Daniel is the head of operations, so the agency
  Supervisor, Supervisor de flota and Control de Calidad roles became ONE role, Operaciones (`TransportAgencies::operations()`, home
  `/transport/fleet-board`, no profit); a company with that role never gets the three back (`supervisors()` / `fleetSupervisor()`
  skip it). Open with the user: keep Control de Calidad as the standard for the other companies, or Operaciones everywhere.
- **Turismo's agencies always in the order of the line (user's rule, 2026-11-19): LIMA, TRUJILLO, CHEPÉN, CHICLAYO** (or the
  reverse) -- every list, filter, button, dropdown, table and chart by agency, and route lists (origin, then destination on the
  line); never alphabetical (an exception to the dropdowns rule). `transport_locations.line_order` (1-4; a terminal has its
  agency's number; migration 2026_11_19_220000), `TransportAgencies::lineOrder($query, $alias)` (line, the agency before its
  terminals, then the name) and `lineMap()` for rows built in PHP; the screens keep the server's order (no `sortByLabel` on agency
  lists). Rankings stay by their value (best-selling routes, risks by level). A new agency / transport company: set its line_order.
- **Turismo Cautivo's operating model (user's points after the presentation, 2026-11-18; migration 2026_11_18_190000):** the line is
  Lima (start) <-> Chiclayo (end), Trujillo / Chepén are pass-through agencies run by ONE person (role **Agente de agencia**: POS,
  boarding, parcels, attendance); head office, HR and accounting in Chiclayo -- Mayte (role **Administración y Contabilidad**, login
  turismo-contabilidad@kcoltech.com until her email is known) and Daniel (Operaciones). **No hostesses, no snacks**
  (`settings.transport_hostesses` = 0, `transport_meal_cost` = 0); **one pilot**, a copilot only on trips over
  `settings.transport_copilot_after_h` (12 h; null = always 2, the old rule; `TransportController::crewRules()`); 19 buses and
  38 pilots, 85 % of the staff on the payroll, pilots included (demo pilots monthly, S/ 2,500); **never more than 38 on the
  payroll** -- when none of them can go, an **emergency pilot** is hired for that trip, paid per trip (user, 2026-11-19; demo
  `EMERGENCY_TRIP_RATE` S/ 200, ours). Company data from SUNAT (Req01, 2026-11-19): TURISMO CAUTIVO S.A.C., RUC 20601601282
  (`settings.vat_number`, shown as "RUC" on invoices and quotations), domicilio fiscal Cal. Los Insurgentes 221, Santiago de
  Surco, Lima; activity 4922; electronic Factura / Boleta from SUNAT's free portal since 2019 (Murano does not issue to SUNAT). **AuraSoft
  (ex Jelaf) sells under ANOTHER legal entity:** EMPRESA DE TRANSPORTES Y TURISMO GUIAME SEÑOR CAUTIVO S.A.C., RUC 20514963887
  (which one invoices is asked to Mayte, question adm_ruc). **~36 % of the ticket income is sold online** (AuraSoft's Liquidación
  General 01-10..24-11-2026: Web 21.6 %, RedBus 10.2 %, Kupos 3.9 %; the earlier "~80 %" was the client's guess). Tickets come from
  Jelaf / PeruBus (`transport_tickets.channel` agency / jelaf / perubus / phone; such a ticket has no sale:
  `sale_id` null; `settings.transport_channel_commission` JSON % per channel, unknown yet; **Jelaf is now called AuraSoft** (the client, 2026-11-23): in its
  "Reporte producción por bus" the column AURA SOFT = sold through AuraSoft itself, and NO REGISTRADO, REDBUS, KUPOS, CARRITOC,
  KIOSCO = other sellers on it; all are online sales channels. **PeruBus is NOT a sales channel** (Daniel, 2026-12-01): another
  interprovincial company; Turismo used to board at its terminal, which is why it shows in old Jelaf reports (the `perubus`
  channel value is only the old demo's; no screen shows it unless a real sale has it). Its Excels are imported in `/transport/aurasoft` (Archivos subidos; also the "Subir AuraSoft"
  button of Ventas del día): "Reporte producción por bus" -> trips, "Liquidación General" -> `transport_aurasoft_liquidations`
  (tab Ventas por punto de venta); the kind is detected from the file, a re-upload records what changed and never duplicates
  (`App\Support\AuraSoftImport` / `AuraSoftLiquidation`). AuraSoft's addresses and tutorial links: project 34 task #209); Jelaf also sends the passenger list
  per trip -- how its data reaches us is settled with Jelaf (meeting the week of 2026-11-23).
  **Jelaf Programación** (2026-12-07, `scautivo.2jelaf.net.pe/programacion`, user 359 = Administrador there, NOT limited by IP;
  login in `.env.jelaf` as `JELAF_PROG_*`): `App\Support\JelafProgClient` only READS (never save / update / delete). Report
  `roster` of `JelafSync` = Rol de salidas -> `transport_jelaf_roster` (bus, plate, pilot, co-pilots, hostess with licences,
  route, service, hour, workshop time; per programación number), 7 days back to 14 ahead, and report `times` = Tiempos
  entre oficinas -> `transport_jelaf_travel_times` (minutes per route and service); both in the **22:00** run (user,
  2026-12-07, it was 16:00 for an hour) and in their own tab **Programación** of Integración -> Jelaf automático
  (`JelafSync::GROUPS`: AuraSoft (reportes) | Programación). Hostesses are almost never registered in Jelaf (1 of 531 in
  Nov). Other readable lists there (not synced yet): Marcas/modelos, fleet units (`MantenimientoUnidades`), pólizas. **Pasajes**
  (`tscautivo.jelaf.net.pe/pasajes`) opens ONLY from Turismo's office IP, with a cashier login. **Built 2026-12-16 -- the
  "Puente Jelaf"** (kt_logs #3207 design): `App\Services\JelafBridge` + `C:\MuranoPuente\puente.ps1` on Dennis's PC
  (DESKTOP-VDGFI3J, Tailscale + SSH like the satellites #3153 / #3171 -- Jarvis installs and maintains it, the user runs
  nothing there). Scheduled task "Murano Puente Jelaf" as SYSTEM, **Mon-Fri 13:00 and 16:00, Sat 11:00** (user, 2026-12-17: the PC is on
  Mon-Fri 10-17, Sat 9-12; max 2 runs a day; no hourly "Completar" task) -- change: `instalar.ps1 -Semana 13:00,16:00 -Sabado 11:00`
  over SSH. Logs in as Pasajes user **359** (Dennis's; password stored DPAPI-machine-encrypted in config.json, never in
  git); it coexists with Dennis's own open session (same terminal 800, #3531). Reports: **LIQGEN** Liquidación General
  (per cashier) and **VENTAWEB** web/RedBus sales -- only JSON travels, Murano re-encodes the rows (no binaries: user's
  "cuidado con virus"); the PC deletes each file once uploaded. Backfills from 01-01 (60 days per run). One key per PC:
  `transport:jelaf-bridge-key --url=` (dev tests: this PC's Tailscale IP + host kt-murano.local). Also Jelaf and
  office-only: FacturaOnline (`seesc.guiamecautivo.com.pe/FacturaOnline`, "Jelaf Integradores", e-invoicing, login
  DNI/RUC + clave) -- not used yet. Asking Jelaf to widen JUAN LOCK TEMP's profile is **discarded** (they refuse) -- don't propose it again. The dashboard opens on **Reporte de
  salidas** (Mayte and Julio's first board), then **Mando operativo** (`transport_outlook`, also `/transport/outlook`: upcoming
  departures red / amber / green against variable and full cost, booking curve, marketing focus by week). The demo sells
  online ahead (`TransportDemoDay::advance`, 3 weeks: `AHEAD_DAYS`). The client fills the requirement workbooks
  `KT-TOOLS/files/Turismo Cautivo (1025)/03 Requerimientos del cliente/Formularios Req00-Req12 vigentes` (our values to confirm in green). Still to build: Jelaf import, the parcels
  module (labels, scan states, distribution panel, cargo vehicle), attendance by phone (GPS + selfie), the pass-through agent's
  screen, the maintenance history per vehicle.
- **Turismo Cautivo's six roles (user's rule, 2026-11-19: the client was overwhelmed, "focalizar en lo que tiene ahorita"; migration
  2026_11_19_120000):** **Director** (Julio, `turismo-director@kcoltech.com`: every board), **Manager** (Mayte, `turismo-manager@`:
  shown as "Administración" = roles.label, name stays Manager for the code, lib/roleLabel.js; every board since 2026-12-07 -- dashboard_tabs ["group:all"]: Director and Administración see the 3 groups, Operaciones only group:ops), **Operaciones** (Daniel: Mando operativo WITHOUT amounts --
  `TransportOutlook::withoutMoney` for any role without `transport_profit` --, Reclamos, Tablero de control, Tablero de transporte), **Agencia** (ticket office + parcels + boarding of each agency, home Mi parada; replaces Terminal POS and Agente de agencia --
  `TransportAgencies::posRole` returns it), **Piloto** (Mi viaje), **IT Admin** (configures transport; products and the transport setup
  screens are hidden from the others with `menu_hide:*`). Each role's dashboard = `roles.dashboard_tabs` (JSON, Roles -> "Pestañas del
  tablero"; null = every tab its permissions allow; `transport/owner` refuses a role whose list lacks `transport_owner`). Retired at Turismo:
  Administración y Contabilidad, Terminal POS, Tripulación, Mecánico, Info, Helpdesk, Website, Sales Agent, Online Store (logins disabled),
  the per-agency supervisor and calidad logins. Email Office off; Suppliers stays (the workshops are suppliers). Menu: "Módulos adicionales"
  hidden (Forms in Back Office), Salidas de hoy / fuel / assignments / fleet reports hidden. `CompanyRoles::syncManager` keeps the
  Manager's `menu_hide:*`. Requirement Excel files and flyers: one per role, `KT-TOOLS/files/Turismo Cautivo (1025)/06 Flyers por rol/` (sent copies in `03 Requerimientos del cliente/Enviados al cliente por rol/`). Folder map of `files/Turismo Cautivo (1025)` (2026-12-21): its `00 LEEME.txt`; `JELAF_INTEGRACION` and `puente` are read by code -- never rename them.

- **Transport agencies = Locations (user's rule, 2026-11-03):** each agency
  (`transport_locations` kind agency) has its warehouse
  (`transport_locations.warehouse_id`, `App\Support\TransportAgencies::sync`)
  -- sales, cash registers and users per agency. Its ticket office sells on
  the POS with a login of role **Terminal POS** (POS, own sales, customers,
  its register; home `/pos`) assigned to that agency only; only logins with
  every location (Manager, IT Admin) see all the agencies. The tourism type
  has POS and no Portfolio / Website / Gallery (its own website embeds the
  Murano forms). Demo: route tickets (`PAS-{route}` service products, sold at
  the origin agency), a cashier per agency (`{slug}-pos-{agency}@kcoltech.com`),
  passengers, and ticket sales filled up to the current hour by
  `TransportDemoDay::tickets` (`demo:daily`).
  **Is each trip worth it? (user's rules, 2026-11-04):** the dashboard's "Profit by
  route" block (`TransportProfitPanel.vue`, `App\Services\TransportProfit`, permission
  `transport_profit`): profit = tickets (`transport_tickets.price`) + parcels - crew pay -
  payroll (pilots', hostesses' and administrative staff's `employees.basic_salary` / 30, shared among each day's
  trips) - fuel - maintenance - depreciation - tolls - agency (`transport_locations.daily_cost`,
  S/ 50 a day at Turismo, shared among that day's departures; idle days in the totals) - meals (`settings.transport_meal_cost` per DELUXE (VIP) ticket sold, none for regular seats: snack and drink, S/ 10 at Turismo; user's rule, 2026-11-05). Maintenance and depreciation go by km (the
  bus's cost per km x the route's km; depreciation = (price - residual) / useful life);
  fuel = the trip's real `fuel_cost`, else the bus's cost per km, flagged estimated (the per-km Repsol share,
  `fuel_validated`, is for Ganancia / profit only). **Accounting reports use Repsol as it is** (user, 2026-12-21, Mayte's
  C0P967 18-12: "si te dan un valor obtenido por un reporte ese es el que prima"): Producción por bus, its round trips, Ventas
  del día and their Excel take `fuel_repsol` -- each load whole on the bus's first departure at or after it
  (`TransportFuel::allocateReal`, `transport_fuel_loads.trip_id`) -- and the per-km figure only as a helper (popup /
  column DETALLE COMBUSTIBLE, with the difference). Never averages on a report to reconcile. Reporte de salidas, Salidas
  diarias and Viajes also show the real load. Colours (2026-12-21, `lib/fuelSource.js`, `FuelLegend`): BLUE `validated` =
  Repsol's real load only; AMBER `per_km` (`TransportFuel::pick`) = calculated per km, never called "validado"; RED =
  typed or estimated. Dollar supplier invoices without their own rate: `TransportPayables::USD_ASSUMED` (3.75), marked
  `purchases.exchange_rate_assumed` and warned on Gastos / Cuentas por pagar / Proveedores / the invoice list (all 409 of
  2026 were imported that way). Every board that shows a derived figure says so (user's rule: "su reporte dice 100 y tu tablero
  103... el cliente empieza a desconfiar"); tolls =
  the trip's `transport_tolls`, else the route's `toll_cost`, flagged expected; missing
  data is listed, never guessed. A scheduled trip is "pending", not a loss. Buses have
  `seats` (POS blocks the seat over the limit; no seat map yet) and cargo limits;
  **parcels** (`transport_parcels`, `/transport/parcels`) are registered with the box's
  measures and refused when they don't fit; they do NOT go through Sales or the cash register
  yet. **Supervisor** role, one login per agency (`{slug}-super-{agency}@kcoltech.com`,
  `TransportAgencies::supervisors`, home `/transport/today`): runs, cancels or reschedules
  its agency's departures (`transport_trip_decisions`); rescheduled passengers keep their
  ticket, a cancellation lists who is affected, no refund and no email.
  **Transport works like an airline (user's rule, 2026-11-04):** a trip has stops
  (`transport_route_stops`, `App\Support\TransportLegs`): the Lima -> Chepén bus reaches Trujillo
  and leaves 25 minutes later, selling the seats emptied, so a seat is taken PER STRETCH and a
  short stretch is a ticket on a long trip (one set of costs; occupancy = passenger-km /
  seat-km). A ticket product `PAS-{route}` is the passenger's stretch; `PAS-{route}-VIP` = 20 %
  more, VIP seat (`vehicles.vip_seats`, the first N; `seats_lower` = first floor). A regular ticket
  gets a VIP seat only when no regular one is left. Boarding pass with a QR
  (`lib/transportPrint.js`), read at `/transport/boarding`. Parcels are sales of the agency
  (`App\Services\TransportParcelSale`); who registers one gives date, destination and measures, the
  system picks the first bus with room (`App\Services\TransportParcelAssign`, `transport:assign-parcels`) and the
  customer gets an estimate of 1 to 3 days; with cargo type, guide and public tracking
  (`/encomienda/{token}`, no names or prices). Every Nth trip free
  (`settings.transport_loyalty_every`, a notice + the line discount by hand). The workshop:
  `/fleet/parts`, `/fleet/plan` (due by km and date, alerts), parts used on each job.
  Payroll type `monthly` = a week's share of `basic_salary` + trips.
  **Charts on the dashboard (2026-11-05):** tabs "Indicators" and "Risks" (`TransportIndicatorsPanel.vue`, `App\Services\TransportIndicators`, permission
  `transport_profit`, same figures as Profit by route; the thresholds in `RISK` are ours, not the owner's) and tab "Complaints" (`TransportClaimsPanel.vue`,
  `App\Services\TransportClaims`, `forms_view`, section `transport_claims`): counts from the company's complaints-book form, never who complained or what they wrote.
  **337 of Turismo's complaints imported from the old forms system had their answers one field off** (the Agency field held the reason...): corrected on 2026-11-10
  (migration 2026_11_10_160000, user's yes); each corrected row keeps its original data in `form_submissions.notes` (Forms -> a submission -> "Ver original",
  forms_manage only); `down()` puts the originals back. `TransportClaims` keeps `LEGACY_KEYS` only as a fallback. Shared: `lib/transportCharts.js` (`useFitHeight`), `TransportChartBlock.vue`, `TransportStrip.vue`.
  **Departures report (2026-11-05):** tab "Reporte de salidas" (`TransportDeparturesPanel.vue`, `App\Services\TransportDepartures`): the content of Turismo's own Excel report per agency, designed as a board, not a copy of the sheet (user's rule): key figures, one row per bus with its boarding points in the client's codes (`transport_trip_boardings.label`), occupancy bar, small charts; a day with only demo trips or none shows the client's latest report;
  boarding points with their time per trip (`transport_trip_boardings`), the day's price (`transport_day_prices`, no screen yet). A trip from the client's report has
  `reported_passengers` / `reported_income` instead of tickets (none are made up); `TransportProfit` counts them. The client's answers (user, 2026-11-05): P.N. = terminal Puente Nuevo, T.Olivos = Terminal Los Olivos,
  toll and fuel are per stretch (they say: by distance and diesel cost), only 4 buses have deluxe seats, the fleet is 19 vehicles. Still open: where a report's buses go
  (Lima -> Chiclayo and back is our assumption), what CV is (stored under Cavassa, a guess), which 4 buses are deluxe (all still say 15), the 2 buses missing (17 loaded), Chiclayo's toll and fuel. The Risks thresholds are reviewed on 2026-11-16.
  **Vehicle monitoring (user's rules, 2026-11-06):** a trip's control points = its boarding points (else the route's origin), its stops and destination
  (`App\Services\TransportControl`, `TransportControlController`). **My trip** (`/transport/my-trip`, `transport_report`, pilots' and hostesses' home, made for the phone): "I left",
  "I arrived" **with a photo, always** (taken with the phone's camera, private, `files/company_{id}/transport/`), incidents. **A pilot never reports with the bus moving:** the screen is
  covered and the server refuses it (`drivingBlock`: no location, speed over 5 km/h, or moved since the last position); the hostess can. The phone's GPS (only during a trip, page open:
  the browser stops with the screen locked; needs HTTPS) sends every 45 s (`transport_vehicle_positions`, kept 30 days, `transport:prune-positions`), detects arrivals (stopped within
  600 m twice; the photo is then asked for) and departures. **Control board** (`components/TransportLiveBoard.vue`, `transport_monitor`; dashboard tab and `/transport/monitor`, one screen): the buses on
  the map with destination and delay, a list with the expected arrival and last report, photos, incidents; a hollow marker = no live position, the last terminal reported; a red line only for a
  breakdown or accident. `/transport/monitor` also has punctuality by route / bus / pilot. The first departure puts a trip on the road, the last arrival completes it; planned times are never changed. Late = over 10 minutes (ours, not the client's). Terminal coordinates are
  approximate and 8 places have none: until corrected, GPS detection misses or is off. A bus's own GPS (`source` = device) is not connected yet.
  **Emulated, on a developer PC only (2026-11-06):** `php artisan transport:monitor-demo` (`--loop` keeps the buses moving, `--clear` removes it; refuses any database but `dbmurano`; a Wake-up wipes it, run it again). My trip shows a GPS
  simulator on `.local` / `.test` / `127.*` / `localhost`, since the browser gives no location without HTTPS. **Open:** today a terminal has no warehouse, staff or parcels: tickets, parcels and logins are per agency; the user describes a terminal as a small premises that stores the parcels for the next route, where passengers get on and off.
  **Daily departures (user's yes, 2026-11-10):** `/transport/daily` (`TransportDaily.vue`, `TransportDailyController`, permissions `transport_departures_view` /`n  `_manage` (Supervisor, IT Admin, Manager) / `_reopen` (IT Admin, Manager)): the agency's day replaces the client's Excel. No schedule table: the day is copied from an earlier one`n  (times, routes, buses, boarding points); passengers / amount come from the POS tickets unless typed (`reported_*`); toll = one `transport_tolls` row "Reporte diario"`n  (other toll rows count, never lower); fuel = `fuel_cost`. **Close day** = one transaction: trips confirmed, the day's rows and totals kept in `transport_day_closures`,`n  then the private PDF (`files/company_{id}/transport/daily/`, `pdf.transport_daily`, landscape) and the email to `settings.transport_daily_emails`; a closed day is locked`n  (423) until reopened with a reason. A day with tickets / parcels on a trip: that trip is cancelled from Today's departures, not removed here.`n  **Pilots' fatigue (user's rules, 2026-11-13; replaces the sum of hours, which gave 14,569 h a year):** `App\Services\PilotFatigue` --
  alerts at the wheel: more than 12 h in a row (trips < 60 min apart = one stretch), 30 h in any 48 h, 46 h in any 72 h, no swap
  with the copilot on a trip over 6 h, two buses at once; limits per company in `settings.transport_fatigue` (the pencil in the
  list, `transport_manage`). At the wheel: short trip = first pilot of the crew; long trip = first pilot until the swap
  (`transport_trip_swaps`), the copilot after; no swap on record counts the first pilot all the way (demo trips and trips from
  2026-11-14; older ones count as swapped at half way). The swap is confirmed from **My trip** ("Cambio de piloto" card, bus
  stopped, `POST transport/control/trips/{id}/swap`) and shown on the control board (strip "Cambio atrasado", icon per bus).
  `PilotFatigueList.vue`: count per pilot in the period, a click = why (rule, dates, hours, trips). **Supervisor de flota**
  (role + login `{slug}-flota@kcoltech.com`, `TransportAgencies::fleetSupervisor`, permission `transport_fleet_board`, home
  `/transport/fleet-board` = pilots' alerts, control board, transport board; fleet maintenance; no money). **The demo's crews**
  (`TransportDemoDay::crew`): 2 pilots + 1 hostess at the origin agency and rested 10 h, never on two trips; new demo crew are paid
  per trip with no salary (profit unchanged); 1 trip in 40 a tired pilot, 1 long trip in 25 without swap.
  `php artisan transport:demo-day --company=ID --crew` remakes every demo crew (6 pilots had 1,017 overlapping trips).
  **Mi agencia (2026-11-11):** `/transport/agency` (`TransportAgency.vue`, `TransportAgencyController`, permission `transport_agency_view`: Supervisor, IT Admin,
  Manager): the agencies of the user's locations only -- summary (today / period, no profit or costs), parcels (`transport/parcels/board`, which follows the
  same agencies), complaints (`TransportClaims::compute` with the agency's and terminals' names) and incidents (`transport_trip_reports`: see, and create on a
  trip of theirs). Daily departures has "Todas las agencias" and Historial as a toggle in the table. The Turismo demo (`TransportDemoDay`) fills 60 days back
  and a week ahead with the client's own daily plan (`schedule()`), crew, control-point times and incidents (`control()`), parcels near the S/ 250,000.
  Dates shown on screen use `useFormat()` (`date`, `dateTime`, `dayMonth`): the company's format, never one written in the page.
  **Dashboard tabs in the owner's reading order (2026-11-11), the first one opens:** Resumen del negocio (follows the date filter since 2026-11-12: "Todos" = the month in progress + the
  last 12 months; a filter = the period's figures, the chart by day up to 62 days, else by month; "today" stays today; a click / double click on a
  bar or the line opens "por qué este monto": income and costs by kind, profit, routes, ▲▼ vs the bucket before; from `TransportProfit`), Reporte de salidas, Rentabilidad por ruta, **Gastos** (`TransportExpensesPanel.vue`, `App\Services\TransportExpenses`:
  the trips' costs by kind + Accounting -> Expenses of the agencies' locations, trend and vs the period before), Indicadores, Riesgos, Encomiendas,
  Reclamos, Tablero de control, Tablero de transporte. No "General" tab.
  **The owner's figures (2026-11-04):** the dashboard's "Business summary" block
  (`TransportOwnerPanel.vue`, `transport/owner`, section `transport_owner`): income and
  tickets today / month by agency, today's trips, the month's fleet costs, best-selling
  routes, what falls due on the buses; needs the `dashboard` permission (a pilot's
  `transport_view` never shows money). **Turismo Cautivo's menu has six groups**
  (migration 2026_11_04_121000): Pasajeros, Encomiendas (only the sales' shipments
  until that module exists), Flota y Logística, Back Office, Módulos adicionales,
  Configuración.

