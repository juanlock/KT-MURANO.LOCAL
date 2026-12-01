---
description: Protocolo Preparación -- before a meeting / presentation, check for broken links and screens that open wrong, especially in the boards (user's rule, 2026-12-01). Triggers on "Jarvis, protocolo preparación" / "prepara la reunión" / "revisa links rotos".
---

Run Protocol Preparación (user's rule, 2026-12-01, after Combustible Repsol opened on the dashboard in Mayte's meeting:
its menu option had no row in `MIGRATED_ROUTES` and went to the old `/#/app/...` address). Dev only, production untouched.

0. **Which PC** -- `hostname`. **Who** -- the login(s) that will present or use the screens (ask only if not clear from the
   conversation; e.g. Turismo: `mayte_turismo`, `turismo-director`, `operaciones`).

1. **Static check (code, no server)** -- `node database/scripts/protocol_link_check.cjs`:
   - MENU: a menu entry `to: '/app/...'` without its `MIGRATED_ROUTES` row (= lands on the dashboard);
   - LINKS: in-app links (`to=`, `router.push`, menu map) to a route that doesn't exist;
   - CRUD: a `useCrudTable` never fetched; HASH: old `#/app/...` links.
   Fix every finding (a missing map row, a wrong path) before going on.

2. **Build** -- `npm run build` (the live check runs the compiled app).

3. **Live check, per login** --
   `php artisan tinker --execute="$checkLogin = '<username>'; require '<repo>\database\scripts\protocol_panel_check.php';"` then
   `node database/scripts/protocol_panel_check.cjs` (long timeout): opens every option of that login's menu and every board
   tab, as the login sees them. BROKEN = redirect elsewhere, "Página no disponible", JS error, API error >= 400 -> fix.
   EMPTY = a table that opened with no rows: look at each one -- right (no data yet) or wrong (never loaded, a filter that
   hides everything, e.g. "Este mes" on the 1st). Report file: `KT-TOOLS/Temp/panel_check_<user>_<date>.json`.

4. **Data the meeting will show** -- the boards open on today's data from this morning's copy: say which boards look empty
   or odd for the presentation and why (the client hasn't uploaded, a cost missing...).

5. **Report in the chat**: what was checked (logins, options, boards), what was broken and fixed, what is empty and why, and
   whether the fixes need a deploy (only with the user's yes -- "súbelo").
