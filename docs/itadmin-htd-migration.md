# IT Admin ← HTD-IT (2026-12-09): migración completa

Pedido del usuario (2026-12-12): que el módulo `itadmin` quede **idéntico** a HTD-IT (`D:\WEBSITES-LOCAL\HTD-IT.LOCAL`)
con todo lo que cambió después del 28-11 (v223–v281), con verificación exhaustiva, sin paradas por fase.

**Decisiones del usuario:**
- Datos demo = una compañía **ficticia**, no los datos reales de HTD.
- Quitar lo que Murano agregó y HTD-IT no tiene.
- Arreglar los errores que ya tiene el módulo de Murano.
- Hacer todo y mostrarlo al final.
- **Nagios = módulo propio `nagios`**, que hace lo mismo que el de HTD-IT. El usuario lo configura después desde una PC
  dentro de la red del cliente.

**Fuente de la especificación:** el inventario de HTD-IT de esta sesión, secciones 0–8: menú, pantallas, convenciones de
UI, Nagios, scan v2, FloorMap, IT Dashboard, tablas y cambios v223–v281. Para los formularios campo por campo, la fuente es
`resources/views/admin/<module>/_form.blade.php` de HTD-IT.

Estado: `[x]` hecho · `[~]` en curso · `[ ]` pendiente.

## 0. Base
- [x] Menú con el árbol de HTD-IT al 09-12 (commit 46628c562).
- [x] Botones rápidos [IT Proc] (teal) y [Apps] (purple) arriba del grupo; íconos de HTD-IT por opción.
- [x] ~~Quitar la pantalla Ubicaciones~~: HTD-IT SÍ la tiene ("Locations table", botón en la cabecera del IT Dashboard). Se queda.

## 1. Estándar de UI (afecta a todas las pantallas)
- [x] **Frame modal**: el registro relacionado se abre en un modal con iframe-like (componente Vue). Cerrar vuelve a la
  lista si se navegó dentro; si se guardó, recarga la tabla de atrás; ⤢ pantalla completa (recordado).
- [x] **Folder tabs**: componente de pestañas con banda tintada al 10 %, la pestaña abierta blanca con marco de su color,
  sub-pestañas chicas solo texto, pestaña en el hash de la URL.
- [~] **Tabla HTD** (12-12: ItTable también en Assets y Networks; celdas Sí/No y con formato arregladas; el registro se abre en modal sobre la lista a todo el ancho; ItTable en todos los catálogos de ItCatalog con switch de Status, Acciones, columnas ocultas, filtros = columnas, Export; falta edición en línea, `?linked=`, y pasar Assets / Networks / Vault / Locations): Status (switch) + Actions primero; primera columna de datos en azul negrita (abre vista rápida); filas
  de una línea con autosize (3 pasos); tooltips flotantes; título "Título (N)"; toolbar texto a la izquierda / íconos a la
  derecha, compacta sin scroll; **filtros = columnas** con sugerencias; "Show inactive"; columnas ocultas `~`;
  show/hide (Show all · Hide all · Reset); agrupar por 1–2 columnas; ordenar por varias; edición en línea;
  **Export ▾ PDF / Excel**; `?linked=ids`.
- [x] Tablas dentro de modales y pestañas con el look de "Networks IP" (12-13: clase it-tbl en itLook.css para las 11 a-table sueltas de IP Addresses, Monitoring, Networks, Scans y Vault; quedan las <table> a mano de Dashboard, Employee, KB, WIFI y AppCards).
- [x] Paleta Fluent (12-13: los últimos rojos / ámbar / verdes / azul / violeta Tailwind de 11 pantallas pasados a Fluent) (blue #0078d4, green #107c10, red #d13438, orange #ca5010, purple #8764b8, teal #038387…).

## 2. Pantallas (lista + formulario idénticos)
Para cada una: columnas en el orden de HTD-IT (`~` ocultas), filtros, toolbar y formulario con sus pestañas y secciones.
- [x] Branch Locations (12-12: General con mapa, teléfono principal + anexos, mosaicos A→Z, A quién llamar; NetMap incrustado;
  áreas en formato de filas; Home Networks; registros en frame modal; faltan FloorMap y Alerts = secciones 4 y 5) (página de red de la ubicación = Location summary con pestañas General · NetMap · FloorMap ·
  1·Internet · 2·Telephony · 3·Network & Systems · 4·Services/Providers · Employees · Home Networks · Alerts).
- [x] Location General (12-13: foto principal con Cambiar / Agregar y foto de fachada junto al mapa —pegar Ctrl+V o subir, quitar—, ambas de la Gallery): foto principal, grilla (Office, Manager, teléfonos, Address + Maps, Billing, foto de fachada),
  teléfonos de la gente, **tiles** (Overview solo, luego A→Z con conteo), "Who to call when something fails".
- [x] Area rows ("services format") (12-13: `components/ItAreaRows.vue` en la ubicación — Firewalls / routers, Desk phones, Mobiles, Switches & APs, Servers, Networks IP: fila plegable con cabecera (nombre que abre su formulario, tipo, marca / modelo, IP o número) y 4 columnas: IPs · Logins · VPN client · Notes / Addressing · DHCP · Path & Wi-Fi · Notes / Assigned to · Line · Network · Notes; contraseñas del baúl solo con itadmin_passwords y con [Ver] registrado; + Network abre /itadmin/networks?new=1. 12-13 también Services N / Providers N por área con `components/ItAreaServices.vue`: + Service, fila plegable por servicio (Soporte · Cuenta y contrato · Links · Notas), proveedores por área según su tipo (PROVIDER_AREAS) en tarjetas, los de todas las ubicaciones marcados, "Vincular un proveedor a <ubicación>" (POST itadmin/locations/{id}/link-provider = pestaña de sucursal) y + Proveedor nuevo. Falta: Computers & printers sigue en lista simple).
- [x] ISP Connections (12-12: lista con las columnas de HTD-IT y 20 ocultas `~`; formulario 1·General Info (tarjeta del proveedor: soporte, cuenta en la ubicación, contactos, ✎) + 2·Services Provided (tarjeta de la línea → modal Service [Providers · Account · Service · Contract] / Equipment Service [WAN addressing · Equipment], otras líneas y servicios del proveedor en la ubicación en frame modal, "+ Service ▾" con Internet / Air 5G / Voz / Cable TV / Otro precargados). Sin Office, Photos ni Tickets (Murano no tiene oficina por línea; fotos con Gallery; tickets no existen)
- [x] VPN tunnels + Firewall VPN users (12-12/13: túneles con las columnas de HTD-IT — Name · Side A · Side B · Type · Locations y 15 ocultas —; formulario Tunnel (tipo, estado, **clave precompartida en el baúl**, visible solo con permiso de contraseñas y con registro) · Side A / B (firewall → conexión ISP → IP pública → redes protegidas; la ubicación sale del firewall) · Encryption con las sugerencias de HTD-IT · Notes; sin "la otra parte" libre. Usuarios VPN: Firewall · Person · Username · IP, contraseña al baúl ("VPN client", se apaga con el usuario), IP fija dentro del pool VPN del firewall y sin repetir, usuario único por firewall. Falta: Screenshots del túnel y la sección VPN client dentro del firewall)
- [~] Assets por categoría (12-12: lista en ItTable con las columnas de HTD-IT y su orden, detalles del tipo como `d_{key}` (OS visibles, el resto ocultos), IP duplicada en rojo, Workplace solo en Computers, Wi-Fi / ISP IP fuera de Firewalls / Network, 9 ocultas; Status = Active ⇄ Retired; registro en modal con pestañas Details · Photos & files (fotos en it_photos.asset_id). Falta: Antivirus y Remote access (llegan con sus importaciones CSV), Nagios (sección 5), User / Password de impresoras desde el baúl, login "Local administrator" por defecto en computadoras nuevas, edición en línea)
- [~] IP Networks (12-12: lista en ItTable con las columnas de HTD-IT — Network range, Usable range, Gateway, VLAN, DHCP, Firewall, Type, Medium — y 14 ocultas; formulario con las secciones de HTD-IT: Network · Addressing · IPs of this network · Firewall (Internet access all / one / none, o la conexión ISP si es WAN) · Device linked · DHCP (servidor, rango, opciones) · Wi-Fi por banda · Notes; migración 2026_12_12_210000 con managed_by_asset_id, dhcp_server_asset_id, dhcp_options, isp_mode, source_note; Export ▾ Excel / PDF de la lista de IPs. Falta: "path" (el camino de la red hasta internet) y Department / Branch (Murano no tiene oficinas))
- [x] **IP Address** (12-12, `ItIpAddresses.vue`): ubicación → una pestaña por red (sin las redes de casa), tabla de todas las IPs del host con una fila por equipo (Actions · IP address · Mask · Gateway · State · Device · Type · Hostname · Interface · Date modified · Notes), duplicadas en rojo, Add (propone la primera IP libre) / Remove / Historial, "Hide free ⇄ Show free", Scans de la red en el frame modal, buscador. Sin el selector de equipos por segmento del diálogo de HTD-IT (aquí un buscador).
- [x] Home Networks / home offices (12-13: lista `ItHomeNetworks.vue` con las columnas de HTD-IT — Person · Location · Address · Home network · Router IP · Router · Internet · # Devices · Devices · VPN user y 6 ocultas —; formulario `ItHomeOffice.vue` en el frame modal con las 10 pestañas Employee · Address · Internet (ISP) · Router & Wi-Fi · Devices · Map · Services · VPN · Pictures & documents · Notes; Save crea / vincula router RTR-HOME-*, red LAN-HOME, equipos marcados (los desmarcados salen), impresora / teléfono / firewall de casa, línea de internet de la casa (`it_isp_connections.home_network_id`) con su login del portal en el baúl, y el usuario VPN en el firewall de casa. Falta: IPs públicas de la línea asignadas a equipos, anexo / teléfono de emergencia del empleado (Murano no los tiene), foto principal ★)
- [x] Licenses (12-13: License ID LIC-#### por compañía (automático, sin repetir); columnas de HTD-IT Code · Type · License Description · Account · Assigned to · Location · Assigned Date · Provider · Expires · Cancel by · Monthly · Status + 4 ocultas; estados Active / Available / Inactive ("Expired" = filtro por fecha); formulario License · Subscription & renewal · Notes & reference; fechas en pastilla roja (vencida) / naranja (Expires ≤ 60 días, Cancel by ≤ 30); los Status de todas las listas en pastilla de color. La clave sigue cifrada (HTD-IT la muestra en una columna; aquí no se lista). Falta: Department (Murano no tiene), Location (as entered) (solo de importaciones), revisión de personas)
- [x] Passwords (12-13: ItTable con las columnas de HTD-IT — Name · Category · Application · Location · Provider · Device · Employee · Username · Phone linked · URL · Updated + 9 ocultas —, Status con switch (registrado), Actions = revelar (modal, registrado, se oculta a los 30 s) · editar · eliminar; formulario en modal con las secciones Location · Linked to · Login (Username y Password lado a lado, Phone linked nuevo, More passwords, PINs / secretos, Files) · Notes · Password history · Access log (últimos 15); `?ctx=1` con los vínculos en la URL abre una entrada nueva sin Location / Linked to; categorías + VPN client y Portal. Sin la columna Company de HTD (HTD / RWS no aplica))
- [x] Services = it_services ∪ ISP (12-13: lista = servicios + líneas ISP que no son de casa (las líneas abren su formulario ISP en el frame modal, su switch / borrar van a ISP); columnas de HTD-IT Service · IT area · Type · IT / Other · Provider · Support · Ticket · Account # · Contract end · Location + 15 ocultas; conteos por área incluyen las líneas; formulario Service · Support & tickets · People · Account (teléfono de la cuenta nuevo) · Contract · Notes. Falta: tarjeta del proveedor y logins del baúl dentro del formulario, columna Company (no aplica))
- [x] Providers + **Providers Multi-Location** (12-13: Code PRV-#### por compañía (automático, sin repetir); ubicación principal + otras ubicaciones; columnas de HTD-IT Code · Name · IT area · Service type · Location · Bandwidth · Monthly cost · Contract end · Auto renew · Contract status + 23 ocultas; formulario Provider · Billing · Support · Contacts · Other locations · Notes & reference con los campos nuevos (también provee, ancho de banda, circuito, bloque de IPs, estado del contrato, facturación); Multi-Location = la misma lista con los activos en 2+ ubicaciones, sin filtros. Falta: pestañas por ubicación dentro del formulario, sección "Services from …" y Photos del proveedor)
- [x] Applications (12-13: Cards ⇄ List (Cards por defecto, recordado) sobre las mismas filas filtradas; modal de información General · Logins (los accesos del baúl, revelar uno a uno con registro, editar / agregar en el frame modal) · Procedures (artículos de la KB de la app, abren en el frame) · Application page (el formulario); columnas de HTD-IT Application · Category · Used by · Logins · URL · Support + 8 ocultas. Sin Tickets (no hay tickets). Cards muestra la página actual de la lista)
- [x] Knowledge Base (12-13: picker como HTD-IT — título con N procedimientos, Picker Mode (apagado al entrar) con grupos principales = categorías con 5+ activos y su ícono, Other; lista izquierda con categorías, búsqueda en número / título / texto / pasos con "en el texto", Inactivos también; procedimiento a la derecha (?article=) con Expand / Collapse, Edit y Add en el mismo grupo, chips, galería de miniaturas en una línea con slider (‹ › ← → Esc, ventana propia), pasos Step · Description · Notes, adjuntos; contraseñas `[[kb-secret:N]]` = ****** (clic = revelar con permiso, registrado); `kb-file:N` en img / a. Formulario en la misma sección: General (contenido enriquecido Quill, color del título Normal / Rojo / Verde, varias Aplicaciones en chips) · Steps · Images & files (códigos para copiar) · Passwords. Table Mode con ItTable y las columnas de HTD-IT + 7 ocultas, switch de Status. HTML saneado (HTMLPurifier al guardar, DOMPurify al mostrar). `?only=1` desde Procedures de una aplicación. Migración 2026_12_13_110000 (highlight texto, it_kb_article_applications, source); demo con FIREWALL / PCS / SERVERS. Falta: edición en línea en Table Mode)
- [x] Rooms (12-13: columnas de HTD-IT Room · Kind · Location · Devices + Notes / Created ocultas, switch de Status. Falta: edición en línea)
- [x] Purchases (12-13: columnas de HTD-IT Date · Brand · Model · Item · Qty · Unit price · Assets · Bought by · State + 13 ocultas; filtros State (Pending) y Kind (Devices) activos por defecto; botones por fila ＋ Asset (formulario de equipo precargado en el frame modal, queda ligado) · 🔗 Link (sugeridos por modelo, búsqueda, ligados con ×) · ⊘ Non-inventory · ↺ Pending; Upload CSV del reporte de pedidos de Amazon Business (revisar → importar, re-ejecutable, canceladas / gratis omitidas); migración 2026_12_13_120000 (asin, class, source, line_key, handled_by / at))
- [x] Gallery (12-13: tarjetas por ubicación con N fotos · N videos y Main set / No main; página de la ubicación (`?location_id=`) con Photo / Main (featured), arrastrar o buscar, un archivo por pedido, JPG / PNG / WEBP + MP4 / MOV / M4V / WEBM guardados tal cual (privados), repetidos omitidos por SHA-1; orden Newest / Oldest / Name A–Z / Z–A; Select → Assign to asset / Unassign / All; por foto Make main ★, girar ⟲ ⟳ (se guarda), asignar a equipo 🔗 (búsqueda por etiqueta / hostname / modelo / serie), borrar; visor a pantalla completa con slideshow (espacio, ← →, Esc, tira de miniaturas). Migración 2026_12_13_170000 (kind main/front/photo, media_type, file_name). Se quitaron Room y Caption de la pantalla (HTD-IT no los tiene)).
- [x] Employee modal (12-13, `ItEmployee.vue` en /itadmin/employees/:id, se abre al hacer clic en una persona de la ubicación): banner (foto, nombre, cargo, departamento, ubicación, desde, ID, alertas) + navegador con estado ✓ ⚠ ● y conteos; Contact (Ext · DID External · Mobile · Home phone · Emergency · Main phone de la ubicación · E-mail · AD user, editable aquí; ext, DID, casa, emergencia y AD en la tabla propia `it_employee_info` — migración 2026_12_13_180000 —, ext por defecto = la del teléfono de escritorio; e-mail / celular solo con edit_employee) · Home address (de Murano, editable con edit_employee, Maps) · Devices · Licenses (tabla) · Home office (dirección / línea / facturación editables, internet, router, red, equipos, VPN; si tiene computadoras Home sin home office, "créalo") · Passwords (solo con permiso del baúl, Mostrar / Copiar registrados) · Attendance del año (‹ año ›, presente, días libres por tipo, tabla de permisos aprobados con programados, pendientes) con asistencia y permisos de Murano. Falta: ring groups (Murano no los tiene) y separar "Work Assignments" (Murano no tiene ese tipo).
- [x] WIFI por ubicación (12-13, `ItWifi.vue` en /itadmin/wifi?location_id=, mosaico WIFI en el General con el número de SSID): redes Wi-Fi de la ubicación (sin las de casa) con Network · Range · Band · SSID · Password · On · Broadcast by (los AP / routers en esa red; si ninguno, todos los AP de la ubicación), y "Wi-Fi in Passwords" (entradas Wi-Fi del baúl de la ubicación, registradas como vistas). Contraseñas solo con permiso del baúl; clic copia.

## 3. Escaneo v2
(12-13: hecho. Carpeta en la PC `C:\MURANO-SCAN` (pending \ sent), archivo `.scan`, marca `#MURANO-SCAN 2`, tarea `ITAdmin-Network-Scan`, MURANO-REVOKED; migración 2026_12_13_190000 (schedule_day / schedule_time, public_ip, win_user, pc_info, alert); página `ItLocationScan.vue` en /itadmin/locations/:id/scan (el botón del NetMap la abre en el frame modal; el modal viejo se quitó). Sin usuarios de escaneo it-scan-* ni su cierre de sesión por inactividad: Murano no los tiene.)
- [x] Comando cmd de una línea → batch (PowerShell en línea, tarjetas `#IF`, ping sweep, `#PUBLIC`, tracert, arp),
  cola offline `C:\<APP>-SCAN\pending|sent`, subida multipart.
- [x] Ingesta v2: elegir red por tarjeta, red nueva inactiva + ALERTA, alerta de "otra ubicación", `pcInfo`.
- [x] Agente semanal / diario (tarea programada SYSTEM, run.cmd que funciona offline, revocar).
- [x] Página de escaneo de la ubicación (comando, estado cada 4 s, aviso con pitido, caja de escaneo automático).
- [x] Bandeja de Scan imports (columnas nuevas) y Review con multi-selección y tipos de conflicto.

## 4. FloorMap y IT Dashboard
- [x] (2026-12-13) Tabla `it_floor_maps`; editor completo (Desk / Room / Block / Label / Printer / Legend, fondo, zoom, panel lateral,
  teclado, View / Edit, guardar JSON); pestaña FloorMap en la ubicación. Hecho: ItFloorMapController + floorMap/floorMapEditor.js
  (ES / EN, solo vista sin itadmin_manage, borrar solo SuperAdmin, fondo privado) + /itadmin/floor-maps.
- [x] IT Dashboard igual a HTD (12-12): cabecera + "Locations table", botones por ubicación, KPIs, Internet por ubicación,
  Renewals 12 meses, Health por ubicación (cada celda abre en el frame modal), Devices per location, Indicators (Licenses,
  Contracts). Las listas aceptan los filtros de la URL. Falta: KPI / columna de Nagios (sección 5) y Open tickets (no hay tickets).

## 5. Monitoreo propio (como Nagios, NO lee un Nagios) -- decisión del usuario 2026-12-13
- [x] (2026-12-13) Chequeos ping / puerto TCP / HTTP(S) con texto esperado / certificado SSL / DNS, por equipo, línea ISP o destino libre;
  umbrales warning / crítico en ms, intervalo, reintentos (soft -> hard como Nagios), activo, correo.
- [x] Estados OK / WARNING / CRITICAL / UNKNOWN / PENDING; alertas = cambios hard + recuperaciones; reconocer (ack con nota);
  mantenimiento programado (sin correo); correo a los usuarios con `itadmin_monitor` (permiso nuevo, IT Admin y Manager).
- [x] Dos caminos: el **servidor** (`itadmin:monitor` cada 10 min: HTTP / TCP / SSL / DNS públicos; Hostinger no hace ICMP) y el
  **agente local** (tarea `ITAdmin-Monitoring` como SYSTEM cada 1-15 min, `C:\MURANO-MONITOR`, baja su script con los chequeos y
  sube resultados; detenido = MURANO-REVOKED borra su tarea). Agente 20 min callado -> sus chequeos UNKNOWN + alerta.
- [x] Pantalla `/itadmin/monitoring`: pills por ubicación con contadores, pestañas Estado (9 tiles + problemas actuales) ·
  Servicios · Alertas (rango) · Gráficos (ms + franja de estado, 24 h / 7 / 30 días, disponibilidad) · Configuración (agente,
  crear pings desde los equipos). Popup + pitido de alertas nuevas. Pestaña Monitoreo en la ubicación. Resultados 45 días.
- [x] (2026-12-13) Pestaña Monitoreo en el equipo (modal del equipo) y KPI "Alertas de monitoreo" en el IT Dashboard.
- [x] (2026-12-29) HTD-IT v346-v360 + Phone Directory:
  - Monitoreo -> Hosts: Equipos (locales) / Servicios (externos) / Todos, columnas Monitoreo / Servicios / Alertas (30 días); panel del host
    (`ItMonHost.vue`: Chequeos ahora · Historial de alertas · Registro de chequeos, `it_monitor_results.output`); tarjetas de Estado ocultas por
    defecto (preferencia del usuario). IT Dashboard: el estado abre el panel; menú de la IP (ping desde el servidor, https, http).
  - Redes IP -> lista de IPs: marcar y "Agregar al monitor" (ping por el agente de la ubicación, cada 1 min, alerta tras 2 fallas).
  - Home office: teléfono principal en Empleado, "+ Nuevo empleado" (`ItQuickEmployee.vue`; correos y claves al baúl), "+ Nueva PC / equipo",
    pestaña Accesos; un equipo de casa sin IP conserva su red. Redes de casa: "Nombre (Ciudad)". Ubicación -> A quién llamar: n.º de cuenta.
  - Directorio telefónico (`/itadmin/phone-directory`, `App\Support\ItAdmin\PhoneDirectory`).
  - NO portado: v361 (datos de HTD) y v362-v366 (asistencia / feriados / correos de RR. HH.: no son IT Admin).

## 6. Datos demo
- [x] Compañía ficticia "Altamira Logistics (IT demo)" (#1031 en dev): `php artisan itadmin:demo-company` (se puede correr
  dos veces). 8 ubicaciones, 12 redes, 66 equipos, 9 líneas ISP, 7 VPN, proveedores, servicios, licencias, baúl, KB, un
  escaneo. Admin `itdemo-admin@demo.test`.
- [x] FloorMap de demo (Piso 3 de Main office) y Monitoreo de demo (7 chequeos, AP-02 caído, impresora lenta, 24 h) -- 2026-12-13.

## 7. Errores del módulo actual (arreglar)
- [x] Compras: filtro de estado sobre `state`; `is_device` en el formulario.
- [x] Baúl: ver el secreto y las claves adicionales.
- [x] Filtro de ubicación ignorado en applications / purchases / vpn-users; "Expired" en licencias.
- [~] Compras ordenadas por fecha descendente; columnas sin UI (provider del equipo, etc.); URLs clickeables.

## 8. Verificación
- [ ] Pantalla por pantalla: captura de HTD-IT y de Murano lado a lado, lista de diferencias = 0.
