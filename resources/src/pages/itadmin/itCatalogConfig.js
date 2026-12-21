/**
 * IT Admin phase 2 (2026-11-29, from HTD-IT): what ItCatalog.vue shows for each kind -- title, list columns and the form's
 * sections (same fields as App\Support\ItAdmin\ItCatalog). Labels are [English, Spanish]. Field types: text, textarea, number,
 * money, date, switch, email, ip, select (options: a static list, or a source of /itadmin/options: locations, providers, devices
 * (filtered by `types`), isps, employees, networks), multinet (several networks of the side's location), children (rows).
 */
const status = { key: 'status', label: ['Status', 'Estado'], type: 'select', options: 'status', span: 6 };
const notes = { key: 'notes', label: ['Notes', 'Notas'], type: 'textarea', span: 24 };
const location = (required = true) => ({ key: 'location_id', label: ['Location', 'Ubicación'], type: 'select', options: 'locations', required, span: 8 });

export const KINDS = {
  providers: {
    // HTD-IT ProvidersController: Code · Name · IT area · Service type · Location (home + other locations) · Bandwidth · Monthly cost ·
    // Contract end · Auto renew · Contract status; every other field hidden. Providers Multi-Location = the same list, ?multi.
    title: ['Providers', 'Proveedores'],
    columns: [
      { edit: true, key: 'name', label: ['Name', 'Nombre'], sort: true, main: true }, { edit: true, key: 'service_type', label: ['Service type', 'Tipo de servicio'] },
      { edit: true, key: 'bandwidth', label: ['Bandwidth', 'Ancho de banda'] },
      { edit: true, key: 'monthly_cost', label: ['Monthly cost', 'Costo mensual'], money: true, align: 'right' },
      { edit: true, key: 'contract_end', label: ['Contract end', 'Fin de contrato'], date: true, pill: 60 }, { edit: true, key: 'auto_renew', label: ['Auto renew', 'Renovación automática'], bool: true },
      { edit: true, key: 'contract_status', label: ['Contract status', 'Estado del contrato'] },
      { key: 'all_locations', label: ['MultiBranch', 'MultiBranch'], bool: true }, { key: 'main_phone', label: ['Main phone', 'Teléfono principal'] }, { key: 'service_description', label: ['Service description', 'Descripción del servicio'] },
      { key: 'source_note', label: ['Source', 'Origen'] }, { key: 'area', label: ['IT area', 'Área IT'], map: 'areas' },
      { key: 'provider_code', label: ['Code', 'Código'], hidden: true }, { edit: 'location_id', key: 'locations', label: ['Location', 'Ubicación'], hidden: true },
      ...[['account_number', 'Account #', 'N.º de cuenta'], ['circuit_id', 'Circuit ID', 'ID de circuito'], ['static_ip_block', 'Static IP block', 'Bloque de IPs fijas'],
        ['contract_start', 'Contract start', 'Inicio de contrato', { date: true }], ['support_phone', 'Support phone', 'Teléfono de soporte'],
        ['support_email', 'Support e-mail', 'Correo de soporte'], ['portal_url', 'Portal URL', 'URL del portal'], ['account_rep', 'Account rep', 'Ejecutivo de cuenta'],
        ['rep_phone', 'Rep phone', 'Teléfono del ejecutivo'], ['sla', 'SLA', 'SLA'], ['other_service_types', 'Also provides', 'También provee'], ['address', 'Address', 'Dirección'],
        ['website', 'Website', 'Sitio web'], ['billing_address', 'Billing address', 'Dirección de facturación'], ['billing_phone', 'Billing phone', 'Teléfono de facturación'],
        ['billing_email', 'Billing e-mail', 'Correo de facturación'], ['phone', 'Phone', 'Teléfono'], ['email', 'E-mail', 'Correo'], ['notes', 'Notes', 'Notas'],
        ['created_at', 'Created', 'Creado', { date: true }]]
        .map(([key, en, es, x]) => ({ key, label: [en, es], hidden: true, ...(x || {}) })),
    ],
    sections: [
      { title: ['Provider', 'Proveedor'], fields: [
        { key: 'name', label: ['Name', 'Nombre'], required: true, span: 10 },
        { key: 'service_type', label: ['Service type (sets the IT area)', 'Tipo de servicio (define el área IT)'], type: 'select', options: 'provider_types', span: 8 }, status,
        { key: 'other_service_types', label: ['Also provides', 'También provee'], type: 'tags', options: 'service_types', span: 10 },
        { key: 'location_id', label: ['Location', 'Ubicación'], type: 'select', options: 'locations', span: 8 },
        // MultiBranch (HTD-IT 2026-12-17, was "Serves every location"): shown in every location and listed in Applications.
        { key: 'all_locations', label: ['MultiBranch (every location + Applications)', 'MultiBranch (todas las ubicaciones + Aplicaciones)'], type: 'switch', span: 6 },
        { key: 'main_phone', label: ['Main phone', 'Teléfono principal'], span: 8 }, { key: 'phone', label: ['Other phone', 'Otro teléfono'], span: 8 }, { key: 'email', label: ['E-mail', 'Correo'], type: 'email', span: 8 }, { key: 'website', label: ['Website', 'Sitio web'], span: 8 },
        { key: 'address', label: ['Address', 'Dirección'], type: 'textarea', span: 12 }, { key: 'service_description', label: ['Service description', 'Descripción del servicio'], type: 'textarea', span: 12 },
        { key: 'bandwidth', label: ['Bandwidth', 'Ancho de banda'], span: 8 }, { key: 'circuit_id', label: ['Circuit ID', 'ID de circuito'], span: 8 },
        { key: 'static_ip_block', label: ['Static IP block', 'Bloque de IPs fijas'], span: 8 },
      ] },
      { title: ['Billing', 'Facturación'], fields: [
        { key: 'account_number', label: ['Account #', 'N.º de cuenta'], span: 6 }, { key: 'monthly_cost', label: ['Monthly cost', 'Costo mensual'], type: 'money', span: 6 },
        { key: 'contract_start', label: ['Contract start', 'Inicio de contrato'], type: 'date', span: 6 }, { key: 'contract_end', label: ['Contract end', 'Fin de contrato'], type: 'date', span: 6 },
        { key: 'auto_renew', label: ['Auto renew', 'Renovación automática'], type: 'switch', span: 6 },
        { key: 'contract_status', label: ['Contract status', 'Estado del contrato'], type: 'select', options: [['Active', ['Active', 'Vigente']], ['Month to month', ['Month to month', 'Mes a mes']], ['Expired', ['Expired', 'Vencido']], ['Cancelled', ['Cancelled', 'Cancelado']]], span: 6 },
        { key: 'billing_phone', label: ['Billing phone', 'Teléfono de facturación'], span: 6 }, { key: 'billing_email', label: ['Billing e-mail', 'Correo de facturación'], type: 'email', span: 6 },
        { key: 'billing_address', label: ['Billing address', 'Dirección de facturación'], type: 'textarea', span: 24 },
      ] },
      { title: ['Support — the same for every location', 'Soporte — el mismo para todas las ubicaciones'], fields: [
        { key: 'support_phone', label: ['Support phone', 'Teléfono de soporte'], span: 6 }, { key: 'support_email', label: ['Support e-mail', 'Correo de soporte'], type: 'email', span: 6 },
        { key: 'portal_url', label: ['Portal URL', 'URL del portal'], span: 12 },
        { key: 'account_rep', label: ['Account rep', 'Ejecutivo de cuenta'], span: 8 }, { key: 'rep_phone', label: ['Rep phone', 'Teléfono del ejecutivo'], span: 8 }, { key: 'sla', label: ['SLA', 'SLA'], span: 8 },
      ] },
      { title: ['Contacts', 'Contactos'], fields: [
        { key: 'contacts', label: ['Contacts', 'Contactos'], type: 'children', span: 24, fields: [
          { key: 'name', label: ['Name', 'Nombre'], span: 5 }, { key: 'role', label: ['Role', 'Cargo'], span: 4 }, { key: 'phone', label: ['Phone', 'Teléfono'], span: 4 },
          { key: 'mobile', label: ['Mobile', 'Celular'], span: 4 }, { key: 'email', label: ['Email', 'Correo'], span: 6 }] },
      ] },
      { title: ['Other locations this provider serves', 'Otras ubicaciones que atiende'], fields: [
        { key: 'branches', label: ['Locations', 'Ubicaciones'], type: 'children', span: 24, fields: [
          { key: 'location_id', label: ['Location', 'Ubicación'], type: 'select', options: 'locations', span: 5 }, { key: 'account_number', label: ['Account #', 'N.º de cuenta'], span: 4 },
          { key: 'circuit_id', label: ['Circuit', 'Circuito'], span: 4 }, { key: 'bandwidth', label: ['Bandwidth', 'Velocidad'], span: 3 },
          { key: 'monthly_cost', label: ['Monthly', 'Mensual'], span: 3 }, { key: 'support_phone', label: ['Support', 'Soporte'], span: 4 }] },
      ] },
      { title: ['Notes & reference', 'Notas y referencia'], fields: [
        { ...notes, span: 16 }, { key: 'provider_code', label: ['Code (empty = next PRV-####)', 'Código (vacío = siguiente PRV-####)'], span: 8 },
      ] },
    ],
  },
  licenses: {
    // HTD-IT LicensesController: Code · Type · License Description · Account · Assigned to · Location · Assigned Date · Provider ·
    // Expires · Cancel by · Monthly · Status; the rest hidden. The key stays encrypted (never a list column).
    title: ['Licenses', 'Licencias'],
    columns: [
      { edit: true, key: 'product', label: ['License Description', 'Descripción de la licencia'], sort: true, main: true },
      { edit: true, key: 'account', label: ['Account', 'Cuenta'] }, { edit: true, key: 'date_added', label: ['Assigned Date', 'Fecha de asignación'], date: true },
      { key: 'people_names', label: ['Assigned to', 'Asignada a'] }, { edit: true, key: 'status', label: ['Status', 'Estado'], tag: true },
      { edit: 'provider_id', key: 'provider', label: ['Provider', 'Proveedor'] }, { edit: true, key: 'notes', label: ['Notes', 'Notas'] },
      { edit: true, key: 'expiration_date', label: ['Expires', 'Vence'], date: true, pill: 60 }, { edit: true, key: 'cancel_by', label: ['Cancel by', 'Cancelar antes de'], date: true, pill: 30 },
      { edit: true, key: 'monthly_cost', label: ['Monthly', 'Mensual'], money: true, align: 'right' },
      { edit: true, key: 'type', label: ['Type', 'Tipo'], hidden: true }, { key: 'license_code', label: ['Code', 'Código'], hidden: true },
      { edit: 'location_id', key: 'location', label: ['Location', 'Ubicación'], hidden: true },
      { key: 'application', label: ['Application', 'Aplicación'], hidden: true }, { key: 'auto_renew', label: ['Auto-renew', 'Renovación automática'], hidden: true, bool: true },
      { key: 'source_note', label: ['Source', 'Origen'], hidden: true },
    ],
    sections: [
      { title: ['License', 'Licencia'], fields: [
        { key: 'location_id', label: ['Location', 'Ubicación'], type: 'select', options: 'locations', span: 8 },
        { key: 'application_id', label: ['Application', 'Aplicación'], type: 'select', options: 'applications', span: 8 },
        { key: 'type', label: ['Type', 'Tipo'], type: 'select', options: 'license_types', free: true, required: true, span: 8 },
        { key: 'status', label: ['Status', 'Estado'], type: 'select', options: [['Active', ['Active', 'Activa']], ['Available', ['Available', 'Disponible']], ['Inactive', ['Inactive', 'Inactiva']]], span: 6 },
        { key: 'product', label: ['License description', 'Descripción de la licencia'], span: 10 }, { key: 'account', label: ['Account', 'Cuenta'], span: 8 },
        { key: 'date_added', label: ['Assigned Date', 'Fecha de asignación'], type: 'date', span: 6 },
        { key: 'serial_number', label: ['Serial / ID / Product Key (encrypted)', 'Serie / ID / Clave del producto (cifrada)'], type: 'secret', span: 18 },
        { key: 'people', label: ['Assigned to', 'Asignada a'], type: 'children', span: 24, fields: [
          { key: 'employee_id', label: ['Employee', 'Empleado'], type: 'select', options: 'employees', span: 9 },
          { key: 'asset_id', label: ['Device', 'Equipo'], type: 'select', options: 'devices', span: 8 }, { key: 'assigned_on', label: ['Since (yyyy-mm-dd)', 'Desde (aaaa-mm-dd)'], span: 6 }] },
      ] },
      { title: ['Subscription & renewal', 'Suscripción y renovación'], fields: [
        { key: 'provider_id', label: ['Provider', 'Proveedor'], type: 'select', options: 'providers', span: 8 },
        { key: 'monthly_cost', label: ['Monthly cost', 'Costo mensual'], type: 'money', span: 5 }, { key: 'auto_renew', label: ['Auto-renew', 'Renovación automática'], type: 'switch', span: 3 },
        { key: 'expiration_date', label: ['Expiration date', 'Fecha de vencimiento'], type: 'date', span: 4 }, { key: 'cancel_by', label: ['Cancel by', 'Cancelar antes de'], type: 'date', span: 4 },
      ] },
      { title: ['Notes & reference', 'Notas y referencia'], fields: [
        { ...notes, span: 16 }, { key: 'license_code', label: ['License ID (empty = next LIC-####)', 'ID de licencia (vacío = siguiente LIC-####)'], span: 8 },
      ] },
    ],
  },
  applications: {
    title: ['Applications', 'Aplicaciones'],
    // HTD-IT Applications: Application · Category · Used by · Logins · URL · Support; the rest hidden. Cards view by default.
    cards: true,
    columns: [
      { edit: true, key: 'name', label: ['Application', 'Aplicación'], sort: true, main: true }, { edit: true, key: 'category', label: ['Category', 'Categoría'] },
      { key: 'used_by', label: ['Used by', 'La usan'] }, { key: 'logins', label: ['Logins', 'Accesos'], num: true, align: 'center' },
      { edit: true, key: 'url', label: ['URL', 'URL'] }, { edit: true, key: 'support_phone', label: ['Support', 'Soporte'] },
      { key: 'provider', label: ['Provider', 'Proveedor'], hidden: true }, { key: 'description', label: ['Description', 'Descripción'], hidden: true },
      { key: 'support_url', label: ['Support site', 'Sitio de soporte'], hidden: true }, { key: 'support_email', label: ['Support e-mail', 'Correo de soporte'], hidden: true },
      { key: 'licenses', label: ['Licenses', 'Licencias'], num: true, hidden: true }, { key: 'notes', label: ['Notes', 'Notas'], hidden: true },
      { key: 'source_note', label: ['Source', 'Origen'], hidden: true }, { key: 'created_at', label: ['Created', 'Creado'], date: true, hidden: true },
    ],
    sections: [
      { fields: [
        { key: 'name', label: ['Name', 'Nombre'], required: true, span: 10 }, { key: 'category', label: ['Category', 'Categoría'], type: 'select', options: 'app_categories', free: true, span: 8 },
        status, { key: 'used_by', label: ['Used by (area / team)', 'La usan (área / equipo)'], span: 10 }, { key: 'provider_id', label: ['Provider', 'Proveedor'], type: 'select', options: 'providers', span: 8 },
        { key: 'sort_order', label: ['Order', 'Orden'], type: 'number', span: 6 }, { key: 'url', label: ['Address', 'Dirección'], span: 24 },
        // HTD-IT 2026-12-17: the logo's background (black for a transparent logo that needs a dark backdrop) and its size in the tile.
        { key: 'logo_bg', label: ['Logo background', 'Fondo del logo'], type: 'select', options: [['white', ['White', 'Blanco']], ['black', ['Black', 'Negro']], ['transparent', ['Transparent', 'Transparente']]], span: 8 },
        { key: 'logo_scale', label: ['Logo size (%)', 'Tamaño del logo (%)'], type: 'number', span: 6 },
        { key: 'description', label: ['Description', 'Descripción'], type: 'textarea', span: 24 },
      ] },
      { title: ['Support', 'Soporte'], fields: [
        { key: 'support_phone', label: ['Support phone', 'Teléfono de soporte'], span: 8 }, { key: 'support_email', label: ['Support email', 'Correo de soporte'], type: 'email', span: 8 },
        { key: 'support_url', label: ['Support site', 'Sitio de soporte'], span: 8 },
        { key: 'contacts', label: ['Contacts', 'Contactos'], type: 'children', span: 24, fields: [
          { key: 'kind', label: ['Kind', 'Tipo'], type: 'select', options: [['Support', ['Support', 'Soporte']], ['Sales', ['Sales', 'Ventas']], ['Account', ['Account', 'Cuenta']]], span: 4 },
          { key: 'name', label: ['Name', 'Nombre'], span: 5 }, { key: 'phone', label: ['Phone', 'Teléfono'], span: 4 }, { key: 'ivr', label: ['IVR / ext.', 'IVR / anexo'], span: 4 },
          { key: 'email', label: ['Email', 'Correo'], span: 6 }] },
        { key: 'links', label: ['Links', 'Enlaces'], type: 'children', span: 24, fields: [
          { key: 'label', label: ['Label', 'Nombre'], span: 8 }, { key: 'url', label: ['Address', 'Dirección'], span: 15 }] },
        notes,
      ] },
    ],
  },
  purchases: {
    title: ['Purchases', 'Compras'],
    // HTD-IT's list (2026-12-13): State (fixed, before Actions, isStatus) · Date · Brand · Model · Item · Qty · Unit price · Assets ·
    // Bought by, the rest hidden; newest order first.
    noStatus: true,
    columns: [
      { key: 'state', label: ['State', 'Estado'], tag: true, lead: true },
      { key: 'order_date', label: ['Date', 'Fecha'], date: true, sort: true, main: true }, { key: 'brand', label: ['Brand', 'Marca'] }, { key: 'model', label: ['Model', 'Modelo'] },
      { key: 'title', label: ['Item', 'Artículo'] }, { key: 'quantity', label: ['Qty', 'Cant.'], num: true, align: 'center' },
      { key: 'unit_price', label: ['Unit price', 'Precio unitario'], money: true, align: 'right' }, { key: 'total', label: ['Total', 'Total'], money: true, align: 'right', hidden: true },
      { key: 'linked', label: ['Assets', 'Equipos'], mono: true }, { key: 'buyer', label: ['Bought by', 'Comprado por'] },
      { key: 'class', label: ['Category', 'Categoría'], hidden: true }, { key: 'order_id', label: ['Order #', 'N.º de pedido'], hidden: true },
      { key: 'source', label: ['Source', 'Origen'], hidden: true }, { key: 'provider', label: ['Provider', 'Proveedor'], hidden: true },
      { key: 'asin', label: ['ASIN', 'ASIN'], hidden: true }, { key: 'part_number', label: ['Part #', 'N.º de parte'], hidden: true },
      { key: 'category', label: ['Product category', 'Categoría del producto'], hidden: true }, { key: 'is_device', label: ['Device', 'Equipo'], bool: true, hidden: true },
      { key: 'received_date', label: ['Received', 'Recibido'], date: true, hidden: true }, { key: 'handled_by', label: ['Handled by', 'Atendido por'], hidden: true },
      { key: 'handled_at', label: ['Handled at', 'Atendido el'], date: true, hidden: true }, { key: 'created_at', label: ['Created', 'Creado'], date: true, hidden: true },
    ],
    sections: [
      { fields: [
        { key: 'title', label: ['Item', 'Artículo'], required: true, span: 24 }, { key: 'provider_id', label: ['Provider', 'Proveedor'], type: 'select', options: 'providers', span: 8 },
        { key: 'order_id', label: ['Order #', 'N.º de pedido'], span: 8 }, { key: 'order_date', label: ['Ordered', 'Pedido'], type: 'date', span: 8 },
        { key: 'brand', label: ['Brand', 'Marca'], span: 6 }, { key: 'model', label: ['Model', 'Modelo'], span: 6 }, { key: 'part_number', label: ['Part #', 'N.º de parte'], span: 6 },
        { key: 'class', label: ['Category', 'Categoría'], span: 6 }, { key: 'is_device', label: ['Is a device', 'Es un equipo'], type: 'switch', span: 6 }, { key: 'quantity', label: ['Quantity', 'Cantidad'], type: 'number', span: 6 },
        { key: 'unit_price', label: ['Unit price', 'Precio unitario'], type: 'money', span: 6 }, { key: 'total', label: ['Total', 'Total'], type: 'money', span: 6 },
        { key: 'buyer', label: ['Bought by', 'Comprado por'], span: 6 }, { key: 'received_date', label: ['Received', 'Recibido'], type: 'date', span: 6 },
        { key: 'state', label: ['State', 'Estado'], type: 'select', options: [['pending', ['Pending', 'Pendiente']], ['assets', ['Assets', 'Equipos']], ['non_inventory', ['Non-inventory', 'No inventariable']]], span: 6 },
      ] },
      { title: ['Devices it bought', 'Equipos que compró'], fields: [
        { key: 'assets', label: ['Linked devices (fill their purchase date and provider)', 'Equipos ligados (completa su fecha de compra y proveedor)'], type: 'children', span: 24,
          fields: [{ key: 'asset_id', label: ['Device', 'Equipo'], type: 'select', options: 'devices', span: 20 }] },
        notes,
      ] },
    ],
  },
  rooms: {
    title: ['Rooms', 'Salas'],
    columns: [
      // HTD-IT's list: Room · Kind · Location · Devices (+ Notes, Created hidden); Status = the switch
      { key: 'name', label: ['Room', 'Sala'], sort: true, main: true }, { key: 'kind', label: ['Kind', 'Tipo'], map: 'room_kinds' },
      { key: 'location', label: ['Location', 'Ubicación'] }, { key: 'assets_count', label: ['Devices', 'Equipos'], num: true },
      { key: 'notes', label: ['Notes', 'Notas'], hidden: true }, { key: 'created_at', label: ['Created', 'Creado'], date: true, hidden: true },
    ],
    sections: [{ fields: [location(), { key: 'name', label: ['Name', 'Nombre'], required: true, span: 10 },
      { key: 'kind', label: ['Kind', 'Tipo'], type: 'select', options: 'room_kinds', span: 6 }, status, notes] }],
  },
  isp: {
    title: ['ISP connections by office', 'Conexiones ISP por oficina'],
    columns: [
      { edit: true, key: 'name', label: ['Connection', 'Conexión'], sort: true, main: true }, { edit: 'location_id', key: 'location', label: ['Location', 'Ubicación'] },
      { edit: true, key: 'role', label: ['Role', 'Rol'], tag: true }, { edit: true, key: 'connection_type', label: ['Type', 'Tipo'] },
      { edit: 'provider_id', key: 'provider', label: ['Provider', 'Proveedor'] }, { edit: true, key: 'account_number', label: ['Account #', 'N.º de cuenta'] },
      { key: 'bandwidth', label: ['Bandwidth', 'Ancho de banda'] }, { key: 'wan', label: ['ISP range', 'Rango del ISP'], mono: true },
      { key: 'static', label: ['Static block', 'Bloque estático'], mono: true }, { key: 'networks_count', label: ['Networks', 'Redes'], num: true },
      { key: 'router', label: ['ISP router', 'Router del ISP'], hidden: true },
      { key: 'firewall', label: ['Firewall', 'Firewall'], hidden: true },
      { key: 'handoff_mode', label: ['Line arrives', 'Llega la línea'], hidden: true },
      { key: 'public_ip', label: ['Public IP', 'IP pública'], hidden: true, mono: true },
      { key: 'wan_gateway', label: ['WAN gateway', 'Gateway WAN'], hidden: true, mono: true },
      { key: 'dynamic_ip', label: ['Dynamic IP', 'IP dinámica'], hidden: true, bool: true },
      { key: 'dns1', label: ['DNS 1', 'DNS 1'], hidden: true, mono: true },
      { key: 'dns2', label: ['DNS 2', 'DNS 2'], hidden: true, mono: true },
      { key: 'bandwidth_down', label: ['Down (Mbps)', 'Bajada (Mbps)'], hidden: true, num: true },
      { key: 'bandwidth_up', label: ['Up (Mbps)', 'Subida (Mbps)'], hidden: true, num: true },
      { key: 'circuit_id', label: ['Circuit ID', 'ID de circuito'], hidden: true },
      { key: 'account_email', label: ['Account e-mail', 'Correo de la cuenta'], hidden: true },
      { key: 'account_phone', label: ['Account phone', 'Teléfono de la cuenta'], hidden: true },
      { key: 'portal_url', label: ['Portal URL', 'URL del portal'], hidden: true },
      { key: 'install_date', label: ['Installed', 'Instalada'], hidden: true, date: true },
      { key: 'contract_term', label: ['Contract term', 'Plazo del contrato'], hidden: true },
      { key: 'contract_end', label: ['Contract end', 'Fin de contrato'], hidden: true, date: true },
      { key: 'monthly_cost', label: ['Monthly cost', 'Costo mensual'], hidden: true, money: true },
      { key: 'notes', label: ['Notes', 'Notas'], hidden: true },
      { key: 'created_at', label: ['Created', 'Creado'], hidden: true, date: true },
    ],
    sections: [
      { title: ['Line', 'Línea'], fields: [
        { key: 'name', label: ['Name', 'Nombre'], required: true, span: 8 }, location(), { key: 'provider_id', label: ['Provider', 'Proveedor'], type: 'select', options: 'providers', span: 8 },
        { key: 'role', label: ['Role', 'Rol'], type: 'select', options: 'isp_roles', span: 6 }, { key: 'connection_type', label: ['Type', 'Tipo'], type: 'select', options: 'connection_types', span: 6 },
        { key: 'bandwidth_down', label: ['Download (Mbps)', 'Bajada (Mbps)'], type: 'number', span: 6 }, { key: 'bandwidth_up', label: ['Upload (Mbps)', 'Subida (Mbps)'], type: 'number', span: 6 },
      ] },
      { title: ['Equipment', 'Equipos'], fields: [
        { key: 'firewall_asset_id', label: ['Firewall', 'Firewall'], type: 'select', options: 'devices', types: ['Firewall'], byLocation: true, span: 8 },
        { key: 'router_asset_id', label: ['ISP router / modem', 'Router / módem del ISP'], type: 'select', options: 'devices', types: ['Router'], byLocation: true, span: 8 },
        { key: 'handoff_mode', label: ['Hand-off', 'Entrega'], type: 'select', options: [['direct', ['Straight to the firewall', 'Directo al firewall']], ['router', ['Through the ISP router', 'Por el router del ISP']]], span: 8 },
      ] },
      { title: ['Addressing', 'Direccionamiento'], fields: [
        { key: 'dynamic_ip', label: ['Dynamic IP', 'IP dinámica'], type: 'switch', span: 4 },
        { key: 'wan_ip', label: ['WAN IP', 'IP WAN'], type: 'ip', span: 6 }, { key: 'wan_cidr', label: ['Prefix (/)', 'Prefijo (/)'], type: 'number', span: 4 },
        { key: 'wan_gateway', label: ['Gateway', 'Puerta de enlace'], type: 'ip', span: 5 }, { key: 'public_ip', label: ['Public IP', 'IP pública'], type: 'ip', span: 5 },
        { key: 'static_block', label: ['Static block', 'Bloque estático'], type: 'ip', span: 6 }, { key: 'static_block_cidr', label: ['Block prefix', 'Prefijo del bloque'], type: 'number', span: 4 },
        { key: 'dns1', label: ['DNS 1', 'DNS 1'], type: 'ip', span: 5 }, { key: 'dns2', label: ['DNS 2', 'DNS 2'], type: 'ip', span: 5 },
        { key: 'ips', label: ['Public IPs in use', 'IPs públicas en uso'], type: 'children', span: 24,
          fields: [{ key: 'ip', label: ['IP', 'IP'], type: 'ip', span: 7 }, { key: 'label', label: ['Used for', 'Uso'], span: 9 },
            { key: 'asset_id', label: ['Device', 'Equipo'], type: 'select', options: 'devices', span: 7 }] },
      ] },
      { title: ['Account and contract', 'Cuenta y contrato'], fields: [
        { key: 'account_number', label: ['Account #', 'N.º de cuenta'], span: 6 }, { key: 'circuit_id', label: ['Circuit ID', 'ID de circuito'], span: 6 },
        { key: 'account_phone', label: ['Account phone', 'Teléfono de la cuenta'], span: 6 }, { key: 'account_email', label: ['Account email', 'Correo de la cuenta'], type: 'email', span: 6 },
        { key: 'portal_url', label: ['Portal', 'Portal'], span: 12 }, { key: 'monthly_cost', label: ['Monthly cost', 'Costo mensual'], type: 'money', span: 6 },
        { key: 'install_date', label: ['Installed', 'Instalada'], type: 'date', span: 6 }, { key: 'contract_term', label: ['Term', 'Plazo'], span: 6 },
        { key: 'contract_end', label: ['Contract ends', 'Fin de contrato'], type: 'date', span: 6 }, status, notes,
      ] },
    ],
  },
  vpn: {
    // HTD-IT VpnTunnelsController: Status · Actions · Name · Side A · Side B · Type · Locations; every other field hidden.
    title: ['VPN tunnels', 'Túneles VPN'],
    columns: [
      { key: 'name', label: ['Name', 'Nombre'], sort: true, main: true },
      { key: 'side_a', label: ['Side A', 'Extremo A'] }, { key: 'side_b', label: ['Side B', 'Extremo B'] },
      { key: 'tunnel_type', label: ['Type', 'Tipo'] }, { key: 'locations', label: ['Locations', 'Ubicaciones'] },
      { key: 'a_isp', label: ['A · ISP', 'A · ISP'], hidden: true }, { key: 'a_public_ip', label: ['A · Public IP', 'A · IP pública'], hidden: true, mono: true },
      { key: 'b_isp', label: ['B · ISP', 'B · ISP'], hidden: true }, { key: 'b_public_ip', label: ['B · Public IP', 'B · IP pública'], hidden: true, mono: true },
      ...[['p1_encryption', 'P1 encryption', 'F1 cifrado'], ['p1_hash', 'P1 hash', 'F1 hash'], ['p1_dh_group', 'P1 DH group', 'F1 grupo DH'], ['p1_lifetime', 'P1 lifetime', 'F1 vida'],
        ['p2_encryption', 'P2 encryption', 'F2 cifrado'], ['p2_hash', 'P2 hash', 'F2 hash'], ['p2_pfs', 'P2 PFS', 'F2 PFS'], ['p2_lifetime', 'P2 lifetime', 'F2 vida']]
        .map(([key, en, es]) => ({ key, label: [en, es], hidden: true })),
      { key: 'notes', label: ['Notes', 'Notas'], hidden: true }, { key: 'source_note', label: ['Source', 'Origen'], hidden: true },
      { key: 'created_at', label: ['Created', 'Creado'], hidden: true, date: true },
    ],
    sections: [
      { title: ['Tunnel', 'Túnel'], fields: [
        { key: 'name', label: ['Name', 'Nombre'], required: true, span: 8 },
        { key: 'tunnel_type', label: ['Connection type', 'Tipo de conexión'], type: 'select', options: 'tunnel_types', span: 8 }, { ...status, span: 8 },
        // Kept in the Passwords vault (it_credentials.vpn_id, encrypted, every view logged); only whoever opens the vault sees it.
        { key: 'preshared_key', label: ['Pre-shared key (validation code)', 'Clave precompartida (código de validación)'], perm: 'passwords', span: 24 },
      ] },
      // Each side = firewall → its ISP connection → public IP → protected networks; the location comes from the firewall.
      ...['a', 'b'].map(s => ({ title: [`Side ${s.toUpperCase()} — firewall → its ISP connection → public IP → protected networks`, `Extremo ${s.toUpperCase()} — firewall → su conexión ISP → IP pública → redes protegidas`], fields: [
        { key: `${s}_firewall_asset_id`, label: ['Firewall', 'Firewall'], type: 'select', options: 'devices', types: ['Firewall'], withLocation: true, required: s === 'a', span: 6 },
        { key: `${s}_isp_id`, label: ['ISP connection', 'Conexión ISP'], type: 'select', options: 'isps', byFirewall: `${s}_firewall_asset_id`, span: 6 },
        { key: `${s}_public_ip`, label: ['Public IP', 'IP pública'], type: 'ip', span: 6 },
        { key: `${s}_network_ids`, label: ['Protected networks', 'Redes protegidas'], type: 'multinet', byFirewall: `${s}_firewall_asset_id`, span: 6 },
      ] })),
      { title: ['Encryption — IKE (phase 1) · IPsec (phase 2)', 'Cifrado — IKE (fase 1) · IPsec (fase 2)'], fields: [
        { key: 'p1_encryption', label: ['Phase 1 encryption', 'Cifrado fase 1'], type: 'select', options: 'encryption', free: true, span: 6 },
        { key: 'p1_hash', label: ['Phase 1 hash', 'Hash fase 1'], type: 'select', options: 'hash', free: true, span: 6 },
        { key: 'p1_dh_group', label: ['Phase 1 DH group', 'Grupo DH fase 1'], type: 'select', options: 'dh', free: true, span: 6 },
        { key: 'p1_lifetime', label: ['Phase 1 lifetime', 'Vida fase 1'], type: 'select', options: 'lifetime', free: true, span: 6 },
        { key: 'p2_encryption', label: ['Phase 2 encryption', 'Cifrado fase 2'], type: 'select', options: 'encryption', free: true, span: 6 },
        { key: 'p2_hash', label: ['Phase 2 hash', 'Hash fase 2'], type: 'select', options: 'hash', free: true, span: 6 },
        { key: 'p2_pfs', label: ['Phase 2 PFS group', 'Grupo PFS fase 2'], type: 'select', options: 'dh', free: true, span: 6 },
        { key: 'p2_lifetime', label: ['Phase 2 lifetime', 'Vida fase 2'], type: 'select', options: 'lifetime', free: true, span: 6 },
      ] },
      { title: ['Notes', 'Notas'], fields: [{ ...notes, label: ['Notes', 'Notas'] }] },
    ],
  },
  'vpn-users': {
    // HTD-IT "Firewall VPN users": firewall · person · username · IP · status; the password lives in the Passwords vault.
    title: ['Firewall VPN users', 'Usuarios VPN del firewall'],
    columns: [
      { key: 'firewall', label: ['Firewall', 'Firewall'], sort: true, main: true }, { key: 'person', label: ['Person', 'Persona'] },
      { key: 'username', label: ['Username', 'Usuario'], mono: true }, { key: 'ip', label: ['IP', 'IP'], mono: true },
      { key: 'notes', label: ['Notes', 'Notas'], hidden: true }, { key: 'created_at', label: ['Created', 'Creado'], hidden: true, date: true },
    ],
    sections: [{ fields: [
      { key: 'firewall_asset_id', label: ['Firewall', 'Firewall'], type: 'select', options: 'devices', types: ['Firewall'], withLocation: true, required: true, span: 8 },
      { key: 'employee_id', label: ['Employee', 'Empleado'], type: 'select', options: 'employees', span: 8 },
      { key: 'name', label: ['Name (if not an employee)', 'Nombre (si no es empleado)'], span: 8 },
      { key: 'username', label: ['Username', 'Usuario'], required: true, span: 8 },
      { key: 'password', label: ['Password', 'Contraseña'], type: 'secret', perm: 'passwords', span: 8 },
      { key: 'ip_mode', label: ['IP', 'IP'], type: 'select', options: [['dhcp', ['DHCP (pool)', 'DHCP (pool)']], ['static', ['Static', 'Fija']]], span: 4 },
      { key: 'ip_address', label: ['Static IP', 'IP fija'], type: 'ip', span: 4 }, status, notes,
    ] }],
  },
  services: {
    // HTD-IT ItServicesController: it_services ∪ the ISP connections (rows src = isp open the ISP form). Service · IT area · Type ·
    // IT / Other · Provider · Support · Ticket · Account # · Contract end · Location; the rest hidden.
    title: ['IT Services', 'Servicios IT'],
    rowKey: 'uid',
    columns: [
      { edit: true, key: 'name', label: ['Service', 'Servicio'], sort: true, main: true }, { key: 'area', label: ['IT area', 'Área IT'], map: 'areas' },
      { edit: true, key: 'category', label: ['Type', 'Tipo'] }, { key: 'it_kind', label: ['IT / Other', 'IT / Otro'] },
      { edit: 'provider_id', key: 'provider', label: ['Provider', 'Proveedor'] }, { edit: true, key: 'support_phone', label: ['Support', 'Soporte'] },
      { key: 'ticket', label: ['Ticket', 'Ticket'], link: true }, { edit: true, key: 'account_number', label: ['Account #', 'N.º de cuenta'] },
      { edit: true, key: 'contract_end', label: ['Contract end', 'Fin de contrato'], date: true, pill: 60 }, { key: 'location', label: ['Location', 'Ubicación'], empty: ['All', 'Todas'] },
      { edit: true, key: 'description', label: ['What it covers', 'Qué cubre'], hidden: true }, { edit: true, key: 'support_email', label: ['Support e-mail', 'Correo de soporte'], hidden: true },
      { edit: true, key: 'ticket_url', label: ['Ticket URL', 'URL de tickets'], hidden: true }, { edit: true, key: 'portal_url', label: ['Portal URL', 'URL del portal'], hidden: true },
      { edit: true, key: 'account_phone', label: ['Account phone', 'Teléfono de la cuenta'], hidden: true }, { edit: true, key: 'cost', label: ['Cost', 'Costo'], money: true, hidden: true },
      { edit: true, key: 'billing_frequency', label: ['Billing', 'Facturación'], hidden: true }, { edit: true, key: 'contract_start', label: ['Contract start', 'Inicio de contrato'], date: true, hidden: true },
      { edit: true, key: 'contract_term', label: ['Contract term', 'Plazo'], hidden: true }, { key: 'auto_renew', label: ['Auto-renew', 'Renovación automática'], bool: true, hidden: true },
      { edit: true, key: 'cancellation_notice', label: ['Cancellation notice', 'Aviso de cancelación'], hidden: true }, { edit: true, key: 'contract_number', label: ['Contract #', 'N.º de contrato'], hidden: true },
      { edit: true, key: 'notes', label: ['Notes', 'Notas'], hidden: true }, { key: 'source_note', label: ['Source', 'Origen'], hidden: true },
      { key: 'created_at', label: ['Created', 'Creado'], date: true, hidden: true },
    ],
    sections: [
      { title: ['Service', 'Servicio'], fields: [
        { key: 'name', label: ['Service', 'Servicio'], required: true, span: 10 }, { key: 'category', label: ['Type (sets the IT area)', 'Tipo (define el área IT)'], type: 'select', options: 'service_categories', span: 8 },
        status, { key: 'provider_id', label: ['Provider', 'Proveedor'], type: 'select', options: 'providers', span: 8 },
        { key: 'location_id', label: ['Location (empty = all)', 'Ubicación (vacío = todas)'], type: 'select', options: 'locations', span: 8 },
        { key: 'description', label: ['What it covers', 'Qué cubre'], type: 'textarea', span: 24 },
      ] },
      { title: ['Support & tickets', 'Soporte y tickets'], fields: [
        { key: 'support_phone', label: ['Support phone', 'Teléfono de soporte'], span: 6 }, { key: 'support_email', label: ['Support e-mail', 'Correo de soporte'], type: 'email', span: 6 },
        { key: 'ticket_url', label: ['Ticket URL', 'URL de tickets'], span: 6 }, { key: 'portal_url', label: ['Portal URL', 'URL del portal'], span: 6 },
      ] },
      { title: ['People — account manager, technician, billing…', 'Personas — ejecutivo de cuenta, técnico, facturación…'], fields: [
        { key: 'contacts', label: ['People', 'Personas'], type: 'children', span: 24, fields: [
          { key: 'name', label: ['Name', 'Nombre'], span: 5 }, { key: 'role', label: ['Role', 'Cargo'], span: 4 }, { key: 'phone', label: ['Phone', 'Teléfono'], span: 4 },
          { key: 'ivr', label: ['IVR / extension', 'IVR / anexo'], span: 4 }, { key: 'email', label: ['Email', 'Correo'], span: 6 }] },
      ] },
      { title: ['Account', 'Cuenta'], fields: [
        { key: 'account_number', label: ['Account #', 'N.º de cuenta'], span: 8 }, { key: 'account_phone', label: ['Account phone', 'Teléfono de la cuenta'], span: 8 },
      ] },
      { title: ['Contract', 'Contrato'], fields: [
        { key: 'cost', label: ['Cost', 'Costo'], type: 'money', span: 6 }, { key: 'billing_frequency', label: ['Billing', 'Facturación'], type: 'select', options: 'billing', span: 6 },
        { key: 'contract_number', label: ['Contract #', 'N.º de contrato'], span: 6 }, { key: 'contract_term', label: ['Term', 'Plazo'], span: 6 },
        { key: 'contract_start', label: ['Starts', 'Inicio'], type: 'date', span: 6 }, { key: 'contract_end', label: ['Ends', 'Fin'], type: 'date', span: 6 },
        { key: 'auto_renew', label: ['Auto-renews', 'Renovación automática'], type: 'switch', span: 6 }, { key: 'cancellation_notice', label: ['Cancellation notice', 'Aviso de cancelación'], span: 6 },
      ] },
      { title: ['Notes', 'Notas'], fields: [notes] },
    ],
  },
};

export const ROOM_KINDS = { main: ['Main', 'Principal'], it: ['IT room', 'Cuarto de TI'], storage: ['Storage', 'Almacén'], other: ['Other', 'Otra'] };
export const AREA_ES = { internet: '1 · Acceso a Internet', telephony: '2 · Telefonía', systems: '3 · Red y Sistemas', building: '4 · Servicios / Proveedores' };
