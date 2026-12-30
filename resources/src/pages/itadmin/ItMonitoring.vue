<template>
  <!-- IT Admin -> Monitoring (2026-12-13): Murano's own Nagios-like monitor (it does not read a Nagios server). Location pills,
       Status tiles, Services, Alerts, Charts and Setup (checks, the local agent). New hard alerts pop up with a beep.
       Embedded in the location (locationId) and in a device (assetId). -->
  <div class="mon">
    <div v-if="!locationId && !assetId" class="mon-pills">
      <a :class="['pill', { on: !loc }]" @click="loc = null">{{ L('All locations', 'Todas las ubicaciones') }}</a>
      <a v-for="l in data?.locations || []" :key="l.id" :class="['pill', { on: loc === l.id }]" @click="loc = l.id">
        {{ l.name }}
        <span v-if="l.critical" class="b crit">{{ l.critical }}</span><span v-if="l.warning" class="b warn">{{ l.warning }}</span>
        <span v-if="l.unknown" class="b unk">{{ l.unknown }}</span>
      </a>
      <span class="mon-upd">{{ L('Updated', 'Actualizado') }} {{ updatedAt }} · <a @click="load">{{ L('Refresh', 'Actualizar') }}</a></span>
    </div>

    <ItTabs id="mon" v-model="tab" :tabs="tabs" sub>
      <template #status>
        <!-- HTD-IT v349: the count cards hidden until asked for; the choice follows the user -->
        <div class="bar"><a-button size="small" @click="toggleCards">{{ showCards ? L('Hide cards', 'Ocultar tarjetas') : L('Show cards', 'Mostrar tarjetas') }}</a-button></div>
        <div v-if="showCards" class="tiles">
          <div v-for="t in tiles" :key="t.k" class="tile" :style="{ borderTopColor: t.c }" @click="t.state !== undefined && openServices(t.state)">
            <div class="n" :style="{ color: t.c }">{{ data?.tiles?.[t.k] ?? 0 }}</div>
            <div class="l">{{ t.l }}</div>
          </div>
        </div>
        <template v-if="nagiosMode">
          <p class="muted">{{ L('Mode: Nagios -- the state below is read live from the company\'s Nagios servers (Setup -> Settings). Murano\'s own checks are paused.',
            'Modo: Nagios -- el estado de abajo se lee en vivo de los servidores Nagios de la compañía (Configuración -> Ajustes). Los chequeos propios de Murano están en pausa.') }}
            <a @click="loadNagios(true)">{{ L('Refresh', 'Actualizar') }}</a></p>
          <div v-for="e in nagios.errors" :key="e" class="danger">{{ e }}</div>
          <div class="tiles">
            <div v-for="(n, k) in nagios.tiles" :key="k" class="tile" @click="ngFilter = ngFilter === k ? '' : k"><div class="n">{{ n }}</div><div class="l">{{ k.toUpperCase() }}</div></div>
          </div>
          <a-table class="it-tbl" size="small" :data-source="ngRows" :columns="ngCols" :pagination="{ pageSize: 50 }" :row-key="r => r.server + r.host + (r.service || '')" :loading="ngLoading">
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'state'"><span :class="['st', ngClass(record.state)]">{{ record.state }}</span>{{ record.acked ? ' ✔' : '' }}{{ record.downtime ? ' ⏸' : '' }}</template>
              <template v-else-if="column.key === 'last'">{{ record.last_check ? dateTime(record.last_check) : '—' }}</template>
              <template v-else-if="column.key === 'dur'">{{ since(record.since) }}</template>
            </template>
          </a-table>
        </template>
        <template v-else>
        <h3 class="sec-h">{{ L('Current problems', 'Problemas actuales') }}</h3>
        <a-table class="it-tbl" size="small" :data-source="problems" :columns="svcCols" :pagination="false" row-key="id" :loading="loading"
                 :locale="{ emptyText: L('No problems: everything is OK', 'Sin problemas: todo está OK') }">
          <template #bodyCell="{ column, record }"><component :is="cell(column, record)" /></template>
        </a-table>
        </template>
      </template>

      <template #hosts>
        <div class="bar">
          <span class="muted">{{ L('The host state is its PING check. The services link says why; the alerts link shows its history.',
            'El estado del host es su chequeo de PING. El enlace de servicios dice por qué; el de alertas muestra su historial.') }}</span>
          <a-radio-group v-model:value="scope" size="small" button-style="solid" class="bar-end">
            <a-radio-button value="local">{{ L('Devices (local)', 'Equipos (locales)') }} ({{ scopeCount.local }})</a-radio-button>
            <a-radio-button value="external">{{ L('Services (external)', 'Servicios (externos)') }} ({{ scopeCount.external }})</a-radio-button>
            <a-radio-button value="all">{{ L('All', 'Todos') }} ({{ hostRows.length }})</a-radio-button>
          </a-radio-group>
        </div>
        <a-table class="it-tbl" size="small" :data-source="scopedHosts" :columns="hostCols" :pagination="false" row-key="key" :loading="loading">
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'state'"><span :class="['st', 's' + (record.hostState ?? 'p')]">{{ record.ping ? hostName(record.hostState) : '—' }}</span></template>
            <template v-else-if="column.key === 'name'"><span :title="record.name">{{ record.name }}</span><span v-if="record.group" class="muted"> · {{ record.group }}</span></template>
            <template v-else-if="column.key === 'mon'"><span class="mons" :title="record.types.join(', ')"><span v-for="t in record.types" :key="t" class="ty">{{ t }}</span></span></template>
            <template v-else-if="column.key === 'n'">
              <a :title="L('Checks now', 'Chequeos ahora')" @click="openHost(record, 'checks')">{{ record.checks.length }}<b v-if="record.problems" :class="'pb' + record.worst"> · {{ record.problems }} {{ record.problems === 1 ? L('problem', 'problema') : L('problems', 'problemas') }}</b></a>
            </template>
            <template v-else-if="column.key === 'alerts'">
              <a v-if="record.alerts30" :title="L('Alerts of the last 30 days', 'Alertas de los últimos 30 días')" @click="openHost(record, 'alerts')"><span :class="['st', 's' + record.lastAlert.last_alert_state]">{{ stName(record.lastAlert.last_alert_state) }}</span>
                {{ L(since(record.lastAlert.last_alert_at) + ' ago', 'hace ' + since(record.lastAlert.last_alert_at)) }} · {{ record.alerts30 }}</a>
              <a v-else class="muted" @click="openHost(record, 'alerts')">{{ L('none in 30 d', 'ninguna en 30 d') }}</a>
            </template>
            <template v-else-if="column.key === 'branch'">
              <a-select v-if="can.manage" :value="record.location_id" size="small" allow-clear :options="locOpts" :placeholder="L('No branch', 'Sin sucursal')"
                        style="width: 100%" @change="v => hostSet(record, 'location_id', v ?? null)" />
              <span v-else>{{ record.location }}</span>
            </template>
            <template v-else-if="column.key === 'htype'">
              <a-select v-if="can.manage" :value="record.type_override || ''" size="small" :options="typeOverrideOpts" style="width: 100%"
                        @change="v => hostSet(record, 'type_override', v || null)" />
              <span v-else>{{ record.type_override || L('Auto', 'Auto') }}</span>
            </template>
            <template v-else-if="column.key === 'hact'">
              <span v-if="can.manage" class="acts">
                <a :title="L('Add a check to this host', 'Agregar un chequeo a este host')" @click="addToHost(record)">+ {{ L('check', 'chequeo') }}</a>
                <a :title="L('Copy this device: the same checks for another address', 'Copiar este equipo: los mismos chequeos para otra dirección')" @click="openClone(record)">⧉ {{ L('Copy', 'Copiar') }}</a>
              </span>
            </template>
          </template>
          <template #expandedRowRender="{ record }">
            <div v-if="can.manage" class="bar sub-bar"><a-button size="small" @click="addToHost(record)">+ {{ L('Check for this host', 'Chequeo para este host') }}</a-button></div>
            <a-table class="it-tbl" size="small" :data-source="record.checks" :columns="svcCols" :pagination="false" row-key="id">
              <template #bodyCell="{ column, record: r }"><component :is="cell(column, r)" /></template>
            </a-table>
          </template>
        </a-table>
      </template>

      <template #services>
        <div class="bar">
          <a-select v-model:value="stateFilter" style="width: 180px" :options="stateOpts" />
          <a-input v-model:value="search" :placeholder="L('Search check, target, device', 'Buscar chequeo, destino, equipo')" allow-clear style="width: 260px" />
          <a-button v-if="can.manage" type="primary" @click="edit(null)">+ {{ L('Add check', 'Agregar chequeo') }}</a-button>
        </div>
        <a-table class="it-tbl" size="small" :data-source="services" :columns="svcCols" :pagination="{ pageSize: 50, size: 'small' }" row-key="id" :loading="loading"
                 :locale="{ emptyText: L('No checks yet: add one or create them from the devices (Setup)', 'Aún no hay chequeos: agrega uno o créalos desde los equipos (Configuración)') }">
          <template #bodyCell="{ column, record }"><component :is="cell(column, record)" /></template>
        </a-table>
      </template>

      <template #alerts>
        <div class="bar">
          <DateRangePicker v-model:value="range" value-format="YYYY-MM-DD" :allow-clear="false" @change="loadEvents" />
          <a-select v-model:value="kind" style="width: 170px" :options="kindOpts" @change="loadEvents" />
        </div>
        <a-table class="it-tbl" size="small" :data-source="events" :columns="evCols" :pagination="{ pageSize: 50, size: 'small' }" row-key="id" :loading="evLoading">
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'when'">{{ dateTime(record.created_at) }}</template>
            <template v-else-if="column.key === 'kind'"><span :class="['kind', record.kind]">{{ kindLabel(record.kind) }}</span></template>
            <template v-else-if="column.key === 'state'"><span :class="['st', 's' + record.state]">{{ stName(record.state) }}</span>
              <span v-if="record.prev_state !== null && record.kind !== 'ack' && record.kind !== 'downtime'" class="muted"> ← {{ stName(record.prev_state) }}</span></template>
            <template v-else-if="column.key === 'check'"><a @click="showChart(record.check_id)">{{ record.check_name }}</a></template>
            <template v-else-if="column.key === 'notified'">{{ record.notified ? '✉' : '' }}</template>
          </template>
        </a-table>
      </template>

      <template #charts>
        <div class="bar">
          <a-select v-model:value="chartId" show-search option-filter-prop="label" style="width: 360px" :options="checkOpts" :placeholder="L('Pick a check', 'Elige un chequeo')" @change="loadChart" />
          <a-radio-group v-model:value="chartDays" size="small" @change="loadChart">
            <a-radio-button :value="1">24 h</a-radio-button><a-radio-button :value="7">7 {{ L('days', 'días') }}</a-radio-button><a-radio-button :value="30">30 {{ L('days', 'días') }}</a-radio-button>
          </a-radio-group>
        </div>
        <div v-if="chart" class="chart-sum">
          <span><b>{{ chart.summary.availability ?? '—' }}%</b> {{ L('available', 'disponible') }}</span>
          <span>{{ L('Average', 'Promedio') }} <b>{{ chart.summary.avg_ms ?? '—' }} ms</b></span>
          <span>{{ L('Max', 'Máx') }} <b>{{ chart.summary.max_ms ?? '—' }} ms</b></span>
          <span>{{ chart.summary.checks }} {{ L('results', 'resultados') }}</span>
          <span class="st s1">{{ chart.summary.warning }} WARNING</span><span class="st s2">{{ chart.summary.critical }} CRITICAL</span>
        </div>
        <svg v-if="chart && chart.points.length" class="chart" :viewBox="`0 0 ${CW} ${CH}`" preserveAspectRatio="none">
          <line v-for="g in grid" :key="g.y" x1="40" :x2="CW" :y1="g.y" :y2="g.y" stroke="#e5e7eb" />
          <text v-for="g in grid" :key="'t' + g.y" x="2" :y="g.y + 4" font-size="11" fill="#64748b">{{ g.v }}</text>
          <polyline :points="line" fill="none" stroke="#0078d4" stroke-width="1.5" />
          <rect v-for="(b, i) in bands" :key="i" :x="b.x" :y="CH - 8" :width="b.w" height="8" :fill="b.c" />
        </svg>
        <div v-else-if="chartId" class="muted">{{ L('No results in this period yet.', 'Aún no hay resultados en este período.') }}</div>
      </template>

      <template #setup>
        <h3 class="sec-h">{{ L('Settings', 'Ajustes') }}</h3>
        <div v-if="cfg" class="frm">
          <label>{{ L('Monitoring', 'Monitoreo') }}</label>
          <a-radio-group v-model:value="cfg.mode" :disabled="!can.manage">
            <a-radio value="murano">{{ L('Murano monitor (these checks)', 'Monitor de Murano (estos chequeos)') }}</a-radio>
            <a-radio value="nagios">{{ L('Nagios (read the Nagios servers)', 'Nagios (leer los servidores Nagios)') }}</a-radio>
          </a-radio-group>
          <label>{{ L('SNMP community', 'Comunidad SNMP') }}</label>
          <div><a-input-password v-model:value="cfg.snmp_community" :placeholder="cfg.snmp_community_set ? L('(saved -- type to change)', '(guardada -- escribe para cambiar)') : ''" style="width: 220px" />
            <a-select v-model:value="cfg.snmp_version" :options="[{ value: 1, label: 'v1' }, { value: 2, label: 'v2c' }]" style="width: 80px; margin-left: 6px" /></div>
          <label>{{ L('NSClient password', 'Clave NSClient') }}</label>
          <div><a-input-password v-model:value="cfg.nsclient_password" :placeholder="cfg.nsclient_password_set ? L('(saved -- type to change)', '(guardada -- escribe para cambiar)') : ''" style="width: 220px" />
            {{ L('port', 'puerto') }} <a-input-number v-model:value="cfg.nsclient_port" :min="1" :max="65535" /></div>
          <label>{{ L('NSClient allowed hosts', 'Hosts permitidos NSClient') }}</label>
          <a-input v-model:value="cfg.nsclient_allowed_hosts" style="max-width: 420px" :placeholder="L('IPs that read NSClient, comma separated', 'IPs que leen NSClient, separadas por coma')" />
          <label></label><div><a-button v-if="can.manage" type="primary" @click="saveCfg">{{ L('Save settings', 'Guardar ajustes') }}</a-button></div>
        </div>
        <template v-if="can.manage">
          <!-- 2026-12-24 (HTD-IT v340): Monitoring -> Installer, NSClient++ on a Windows PC in one ZIP -->
          <h3 class="sec-h">{{ L('NSClient++ installer (Windows)', 'Instalador NSClient++ (Windows)') }}</h3>
          <p class="muted">{{ L('Sets up a Windows PC or server so the monitor can read it (CPU, disk, memory, services, uptime): it installs NSClient++ if missing, lets in the allowed hosts, sets the port and the NSClient password of these settings, opens the firewall and restarts the service.',
            'Prepara una PC o servidor Windows para que el monitor lo lea (CPU, disco, memoria, servicios, uptime): instala NSClient++ si falta, deja entrar a los hosts permitidos, pone el puerto y la clave NSClient de estos ajustes, abre el firewall y reinicia el servicio.') }}</p>
          <ol v-if="inst" class="steps">
            <li>{{ L('Download the ZIP and extract it on the PC (not from inside the zip).', 'Descarga el ZIP y descomprímelo en la PC (no desde dentro del zip).') }}</li>
            <li>{{ L('Right-click monitor-install.cmd -> Run as administrator.', 'Clic derecho en monitor-install.cmd -> Ejecutar como administrador.') }}</li>
            <li>{{ L('Done: the monitor reads it on its next check.', 'Listo: el monitor lo lee en su próximo chequeo.') }}</li>
          </ol>
          <div v-if="inst" class="muted">
            {{ L('Allowed hosts', 'Hosts permitidos') }}: <b>{{ inst.allowed.join(', ') || '—' }}</b> · {{ L('port', 'puerto') }} {{ inst.port }} ·
            {{ inst.password_set ? L('NSClient password: included', 'Clave NSClient: incluida') : L('no NSClient password set', 'sin clave NSClient') }} ·
            {{ inst.msi ? L(`installer included (${inst.msi})`, `instalador incluido (${inst.msi})`) : L('the installer is downloaded from the official site', 'el instalador se descarga del sitio oficial') }}
          </div>
          <a-button style="margin-top: 6px" :disabled="!inst?.allowed?.length" :loading="zipLoading" @click="downloadZip">⬇ {{ L('Download the ZIP', 'Descargar el ZIP') }}</a-button>
          <span v-if="inst && !inst.allowed.length" class="danger" style="margin-left: 8px">{{ L('Set the NSClient allowed hosts first.', 'Primero pon los hosts permitidos de NSClient.') }}</span>
        </template>
        <h3 class="sec-h">{{ L('Nagios servers', 'Servidores Nagios') }}</h3>
        <p class="muted">{{ L('Read only (JSON CGIs). Used by the Nagios mode and to import their hosts and services as Murano checks.', 'Solo lectura (CGIs JSON). Se usan en el modo Nagios y para importar sus hosts y servicios como chequeos de Murano.') }}
          <span v-if="cfg?.imported">· {{ cfg.imported }} {{ L('imported checks', 'chequeos importados') }}</span></p>
        <a-table class="it-tbl" size="small" :data-source="cfg?.nagios || []" :columns="ngSrvCols" :pagination="false" row-key="id">
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'last'">{{ record.last_import_at ? dateTime(record.last_import_at) : '—' }}</template>
            <template v-else-if="column.key === 'act'">
              <span v-if="can.manage" class="acts"><a @click="importNg(record, false)">{{ L('Preview import', 'Vista previa') }}</a><a @click="importNg(record, true)">{{ L('Import', 'Importar') }}</a>
                <a @click="editNg(record)">✎</a><a class="danger" @click="deleteNg(record)">🗑</a></span>
            </template>
          </template>
        </a-table>
        <a-button v-if="can.manage" size="small" style="margin-top: 6px" @click="editNg(null)">+ {{ L('Add Nagios server', 'Agregar servidor Nagios') }}</a-button>
        <pre v-if="importReport" class="cmd">{{ importReport }}</pre>
        <h3 class="sec-h">{{ L('Local agent', 'Agente local') }}</h3>
        <p class="muted">{{ L('The agent is a task on a PC of the location (runs as SYSTEM, no window, also with the screen locked): every few minutes it runs the checks of that location -- ping, ports, web pages of the LAN -- and sends the results. The server checks public targets (web, SSL, DNS, ports) every 10 minutes.',
          'El agente es una tarea en una PC de la ubicación (corre como SYSTEM, sin ventana, también con la pantalla bloqueada): cada pocos minutos corre los chequeos de esa ubicación -- ping, puertos, páginas web de la red local -- y envía los resultados. El servidor revisa lo público (web, SSL, DNS, puertos) cada 10 minutos.') }}</p>
        <div v-if="!agentLoc" class="muted">{{ L('Pick a location above.', 'Elige una ubicación arriba.') }}</div>
        <template v-else>
          <div v-if="agent" class="agent-on">
            ✓ {{ L('Agent active', 'Agente activo') }}: {{ L('every', 'cada') }} {{ agent.every_min }} min ·
            {{ agent.computer || L('not reported yet', 'aún no reporta') }}{{ agent.last_seen_at ? ' · ' + L('last report', 'último reporte') + ' ' + dateTime(agent.last_seen_at) : '' }}
            <a v-if="can.manage" class="danger" @click="revoke">{{ L('Stop the agent', 'Detener el agente') }}</a>
          </div>
          <div v-if="can.manage" class="bar">
            <span>{{ L('Run every', 'Correr cada') }}</span>
            <a-select v-model:value="every" style="width: 110px" :options="[1, 2, 3, 5, 10, 15].map(v => ({ value: v, label: v + ' min' }))" />
            <a-button type="primary" @click="install">{{ agent ? L('New install command', 'Nuevo comando de instalación') : L('Install the agent', 'Instalar el agente') }}</a-button>
          </div>
          <div v-if="command" class="cmd">
            <p>{{ L('Paste it in cmd opened AS ADMINISTRATOR on a PC of this location that stays on:', 'Pégalo en cmd abierto COMO ADMINISTRADOR en una PC de esta ubicación que quede prendida:') }}</p>
            <pre>{{ command }}</pre>
            <a-button size="small" @click="copy(command)">{{ L('Copy', 'Copiar') }}</a-button>
          </div>
          <h3 class="sec-h">{{ L('Checks from the devices', 'Chequeos desde los equipos') }}</h3>
          <p class="muted">{{ L('A ping check (by the agent) for every active firewall, router, switch, access point, server and printer of the location with an IP that has no check yet.',
            'Un chequeo de ping (por el agente) para cada firewall, router, switch, access point, servidor e impresora activo de la ubicación con IP que aún no tiene chequeo.') }}</p>
          <a-button v-if="can.manage" @click="seed">{{ L('Create ping checks', 'Crear chequeos de ping') }}</a-button>
        </template>
      </template>
    </ItTabs>

    <a-modal v-model:open="formOpen" :title="form.id ? L('Edit check', 'Editar chequeo') : L('Add check', 'Agregar chequeo')" :ok-text="L('Save', 'Guardar')" :cancel-text="L('Cancel', 'Cancelar')" width="960px" @ok="save">
      <!-- 2026-12-24 (HTD-IT v344): two columns -- the service (name, where, how often) | what it checks -->
      <div class="frm-2col">
      <div>
        <h3 class="sec-h">{{ L('Service', 'Servicio') }}</h3>
        <div class="frm">
        <label>{{ L('Name', 'Nombre') }}</label><a-input v-model:value="form.name" />
        <label>{{ L('Location', 'Ubicación') }}</label><a-select v-model:value="form.location_id" allow-clear :options="locOpts" @change="loadAssets" />
        <label>{{ L('Device', 'Equipo') }}</label><a-select v-model:value="form.asset_id" allow-clear show-search option-filter-prop="label" :options="assetOpts" />
        <label>{{ L('Host type', 'Tipo de host') }}</label><a-select v-model:value="form.type_override" :options="typeOverrideOpts" />
        <label>{{ L('Host group', 'Grupo de hosts') }}</label><a-input v-model:value="form.host_group" />
        <label>{{ L('Run by', 'Lo corre') }}</label>
        <a-radio-group v-model:value="form.runner"><a-radio value="agent" :disabled="serverOnly.includes(form.type)">{{ L('Local agent', 'Agente local') }}</a-radio><a-radio value="server">{{ L('Server', 'Servidor') }}</a-radio></a-radio-group>
        <label>{{ L('Every', 'Cada') }}</label><div><a-input-number v-model:value="form.interval_min" :min="1" :max="1440" style="width: 70px" /> min · {{ L('re-check', 're-chequear') }} <a-input-number v-model:value="form.retry_min" :min="1" :max="1440" style="width: 70px" /> min</div>
        <label>{{ L('Alert after', 'Alerta tras') }}</label><div><a-input-number v-model:value="form.max_attempts" :min="1" :max="10" style="width: 70px" /> {{ L('failed checks in a row', 'fallas seguidas') }}</div>
        <label>{{ L('Active', 'Activo') }}</label><div><a-switch v-model:checked="form.enabled" /> &nbsp; {{ L('E-mail alerts', 'Correo de alertas') }} <a-switch v-model:checked="form.notify" /></div>
        </div>
      </div>
      <div>
        <h3 class="sec-h">{{ L('What it checks', 'Qué chequea') }}</h3>
        <div class="frm">
        <label>{{ L('Type', 'Tipo') }}</label><a-select v-model:value="form.type" :options="typeOpts" @change="onType" />
        <label>{{ L('Target', 'Destino') }}</label><a-input v-model:value="form.target" :placeholder="targetHint" />
        <template v-if="form.type === 'snmp'">
          <label>OID</label><a-input v-model:value="form.params.oid" placeholder="1.3.6.1.2.1.1.3.0" />
          <label>{{ L('Label', 'Etiqueta') }}</label><a-input v-model:value="form.params.label" />
          <label>{{ L('Warning / critical at', 'Warning / crítico desde') }}</label><div><a-input v-model:value="form.params.w" style="width: 90px" /> / <a-input v-model:value="form.params.c" style="width: 90px" />
            {{ L('or text expected', 'o texto esperado') }} <a-input v-model:value="form.params.expect" style="width: 140px" /></div>
        </template>
        <template v-if="form.type === 'nt'">
          <label>{{ L('Variable', 'Variable') }}</label><a-select v-model:value="form.params.variable" :options="ntVars" />
          <label>-l</label><a-input v-model:value="form.params.l" :placeholder="L('CPULOAD: 5,80,90 · disk: C · service / process names', 'CPULOAD: 5,80,90 · disco: C · nombres de servicio / proceso')" />
          <label>{{ L('Warning / critical', 'Warning / crítico') }}</label><div><a-input v-model:value="form.params.w" style="width: 90px" /> / <a-input v-model:value="form.params.c" style="width: 90px" /></div>
        </template>
        <template v-if="form.type === 'qnap'">
          <label>{{ L('Item', 'Elemento') }}</label><a-select v-model:value="form.params.what" :options="qnapItems" />
          <template v-if="['cputemp', 'systemp', 'hdtemp'].includes(form.params.what)"><label>{{ L('Warning / critical', 'Warning / crítico') }}</label>
            <div><a-input v-model:value="form.params.w" style="width: 90px" /> / <a-input v-model:value="form.params.c" style="width: 90px" /> <a-select v-model:value="form.params.unit" :options="[{ value: 'C', label: '°C' }, { value: 'F', label: '°F' }]" style="width: 70px" /></div></template>
          <template v-if="form.params.what === 'fan'"><label>RPM min / max</label><div><a-input v-model:value="form.params.min" style="width: 90px" /> / <a-input v-model:value="form.params.max" style="width: 90px" /></div></template>
        </template>
        <template v-if="['snmp', 'printer', 'qnap', 'nt'].includes(form.type)">
          <label>{{ form.type === 'nt' ? L('Own password', 'Clave propia') : L('Own community', 'Comunidad propia') }}</label>
          <div><a-input-password v-model:value="form.secret" style="width: 220px" :placeholder="form.has_secret ? L('(saved -- type to change)', '(guardada -- escribe para cambiar)') : L('empty = the company\'s (Setup)', 'vacío = la de la compañía (Configuración)')" />
            <a-checkbox v-if="form.has_secret" v-model:checked="form.clear_secret" style="margin-left: 6px">{{ L('Remove', 'Quitar') }}</a-checkbox></div>
        </template>
        <template v-if="form.type === 'tcp' || form.type === 'ssl' || form.type === 'ssh' || form.type === 'nt'"><label>{{ L('Port', 'Puerto') }}</label><a-input-number v-model:value="form.port" :min="1" :max="65535" /></template>
        <template v-if="form.type === 'http' || form.type === 'dns'"><label>{{ form.type === 'http' ? L('Text that must be in the page', 'Texto que debe estar en la página') : L('Expected IP', 'IP esperada') }}</label><a-input v-model:value="form.expect" /></template>
        <template v-if="['ping', 'tcp', 'http'].includes(form.type)"><label>{{ L('Warning / critical at', 'Warning / crítico desde') }}</label>
          <div><a-input-number v-model:value="form.warn_ms" :min="1" /> / <a-input-number v-model:value="form.crit_ms" :min="1" /> ms</div></template>
        <template v-if="form.type === 'ssl'"><label>{{ L('Warn days before expiry', 'Avisar días antes de vencer') }}</label><a-input-number v-model:value="form.ssl_warn_days" :min="1" :max="365" /></template>
        </div>
      </div>
      </div>
    </a-modal>

    <a-modal v-model:open="cloneOpen" :title="L('Copy an existing device', 'Copiar un equipo existente')" :ok-text="L('Create the copy', 'Crear la copia')" :cancel-text="L('Cancel', 'Cancelar')" @ok="saveClone">
      <p class="muted">{{ L(`Every check of "${cl.src?.name}" (${cl.src?.checks?.length || 0}) again for another device: its address and name replace the old ones in each check.`,
        `Cada chequeo de "${cl.src?.name}" (${cl.src?.checks?.length || 0}) otra vez para otro equipo: su dirección y nombre reemplazan a los anteriores en cada chequeo.`) }}</p>
      <div class="frm">
        <label>{{ L('New name', 'Nombre nuevo') }}</label><a-input v-model:value="cl.name" />
        <label>{{ L('New address', 'Dirección nueva') }}</label><a-input v-model:value="cl.target" :placeholder="cl.src?.address" />
        <label>{{ L('Branch', 'Sucursal') }}</label><a-select v-model:value="cl.location_id" allow-clear :options="locOpts" />
      </div>
    </a-modal>

    <a-modal v-model:open="ngOpen" :title="L('Nagios server', 'Servidor Nagios')" :ok-text="L('Save', 'Guardar')" :cancel-text="L('Cancel', 'Cancelar')" @ok="saveNg">
      <div class="frm">
        <label>{{ L('Name', 'Nombre') }}</label><a-input v-model:value="ng.name" />
        <label>URL</label><a-input v-model:value="ng.url" placeholder="https://nagios.example.com/nagios" />
        <label>{{ L('Username', 'Usuario') }}</label><a-input v-model:value="ng.username" />
        <label>{{ L('Password', 'Clave') }}</label><a-input-password v-model:value="ng.password" :placeholder="ng.password_set ? L('(saved -- type to change)', '(guardada -- escribe para cambiar)') : ''" />
        <label>{{ L('Verify SSL', 'Verificar SSL') }}</label><a-switch v-model:checked="ng.verify_ssl" />
      </div>
    </a-modal>

    <a-modal v-model:open="dtOpen" :title="L('Scheduled downtime', 'Mantenimiento programado')" :ok-text="L('Save', 'Guardar')" :cancel-text="L('Cancel', 'Cancelar')" @ok="saveDowntime">
      <p class="muted">{{ L('During the downtime the check keeps running, but its alerts send no e-mail.', 'Durante el mantenimiento el chequeo sigue corriendo, pero sus alertas no envían correo.') }}</p>
      <div class="frm">
        <label>{{ L('Hours', 'Horas') }}</label><a-input-number v-model:value="dt.hours" :min="0" :max="720" />
        <label>{{ L('Note', 'Nota') }}</label><a-input v-model:value="dt.note" />
      </div>
    </a-modal>
  </div>
</template>

<script setup>
import './itLook.css';
import { computed, h, onMounted, onUnmounted, ref, watch } from 'vue';
import { message, notification } from 'ant-design-vue';
import { useRoute } from 'vue-router';
import dayjs from 'dayjs';
import http from '../../lib/http';
import { useBarTitle } from '../../composables/useBarTitle';
import { useFormat } from '../../composables/useFormat';
import { useTr } from '../../lib/useTr';
import { sortByLabel } from '../../lib/filterOptions';
import DateRangePicker from '../../components/DateRangePicker.vue';
import ItTabs from './components/ItTabs.vue';
import { openFrame } from './components/frameModal';
import { getUserPref, setUserPref } from '../../lib/userPrefs';

const props = defineProps({ locationId: { type: Number, default: null }, assetId: { type: Number, default: null } });
const L = useTr();
const { dateTime } = useFormat();
if (!props.locationId && !props.assetId) useBarTitle(() => L('Monitoring', 'Monitoreo'));

const data = ref(null);
const loading = ref(false);
const loc = ref(props.locationId || Number(useRoute().query.location_id) || null);
const tab = ref(!props.locationId && !props.assetId && useRoute().query.src === 'services' ? 'services' : useRoute().query.src === 'hosts' ? 'hosts' : 'status');
const can = computed(() => data.value?.can || {});
const updatedAt = ref('');
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
function copy(t) { navigator.clipboard?.writeText(t); message.success(L('Copied', 'Copiado')); }

const ST = { 0: 'OK', 1: 'WARNING', 2: 'CRITICAL', 3: 'UNKNOWN' };
const stName = s => (s === null || s === undefined ? 'PENDING' : ST[s]);
const tabs = computed(() => [
  { key: 'status', label: L('Status', 'Estado'), icon: 'fa-solid fa-heart-pulse', color: '#d13438' },
  { key: 'hosts', label: L('Hosts', 'Hosts'), icon: 'fa-solid fa-server', color: '#5c2d91', hidden: !!props.assetId || nagiosMode.value },
  { key: 'services', label: L('Service checks', 'Chequeos de servicio'), icon: 'fa-solid fa-list-check', color: '#0078d4' },
  { key: 'alerts', label: L('Alerts', 'Alertas'), icon: 'fa-solid fa-bell', color: '#ca5010' },
  { key: 'charts', label: L('Charts', 'Gráficos'), icon: 'fa-solid fa-chart-line', color: '#038387' },
  { key: 'setup', label: L('Setup', 'Configuración'), icon: 'fa-solid fa-gear', color: '#475569', hidden: !!props.assetId },
]);
const tiles = computed(() => [
  { k: 'hosts_up', l: L('Hosts up', 'Hosts arriba'), c: '#107c10' },
  { k: 'hosts_down', l: L('Hosts down', 'Hosts caídos'), c: '#a4262c' },
  { k: 'ok', l: 'OK', c: '#107c10', state: '0' },
  { k: 'warning', l: 'WARNING', c: '#ca5010', state: '1' },
  { k: 'critical', l: 'CRITICAL', c: '#a4262c', state: '2' },
  { k: 'unknown', l: 'UNKNOWN', c: '#6b21a8', state: '3' },
  { k: 'pending', l: L('Pending', 'Pendientes'), c: '#64748b', state: 'p' },
  { k: 'acked', l: L('Acknowledged', 'Reconocidos'), c: '#0e7490', state: 'ack' },
  { k: 'downtime', l: L('In downtime', 'En mantenimiento'), c: '#475569', state: 'dt' },
]);

const showCards = ref(getUserPref('itMonCards') === true);
function toggleCards() { showCards.value = !showCards.value; setUserPref('itMonCards', showCards.value); }

const params = () => ({ location_id: loc.value || undefined, asset_id: props.assetId || undefined });
async function load() {
  loading.value = true;
  try {
    data.value = await http.get('itadmin/monitoring', params());
    updatedAt.value = dayjs().format('HH:mm:ss');
    if (lastEvent === null) lastEvent = data.value.last_event_id;
  } catch (e) { message.error(errorOf(e)); } finally { loading.value = false; }
}
watch(loc, () => { command.value = ''; load(); if (tab.value === 'alerts') loadEvents(); });

// ---- services
const stateFilter = ref('all');
const search = ref('');
const stateOpts = computed(() => [{ value: 'all', label: L('All states', 'Todos los estados') }, { value: 'problems', label: L('Problems only', 'Solo problemas') },
  { value: '0', label: 'OK' }, { value: '1', label: 'WARNING' }, { value: '2', label: 'CRITICAL' }, { value: '3', label: 'UNKNOWN' }, { value: 'p', label: L('Pending', 'Pendientes') },
  { value: 'ack', label: L('Acknowledged', 'Reconocidos') }, { value: 'dt', label: L('In downtime', 'En mantenimiento') }, { value: 'off', label: L('Disabled', 'Desactivados') }]);
function openServices(s) { stateFilter.value = s; tab.value = 'services'; }
const checks = computed(() => data.value?.checks || []);
const problems = computed(() => checks.value.filter(c => c.enabled && c.state > 0));
const services = computed(() => {
  const q = search.value.trim().toLowerCase();
  return checks.value.filter(c => {
    const f = stateFilter.value;
    if (f === 'problems' && !(c.state > 0)) return false;
    if (['0', '1', '2', '3'].includes(f) && String(c.state) !== f) return false;
    if (f === 'p' && c.state !== null) return false;
    if (f === 'ack' && !c.acked) return false;
    if (f === 'dt' && !c.in_downtime) return false;
    if (f === 'off' && c.enabled) return false;
    return !q || [c.name, c.target, c.asset, c.location, c.last_output].some(v => (v || '').toLowerCase().includes(q));
  });
});
function since(t) {
  if (!t) return '';
  const m = dayjs().diff(dayjs(t), 'minute');
  if (m < 60) return `${m}m`;
  if (m < 1440) return `${Math.floor(m / 60)}h ${m % 60}m`;
  return `${Math.floor(m / 1440)}d ${Math.floor((m % 1440) / 60)}h`;
}
const svcCols = computed(() => [
  { key: 'state', title: L('State', 'Estado'), width: 110 },
  ...(props.locationId || props.assetId ? [] : [{ key: 'location', title: L('Location', 'Ubicación'), dataIndex: 'location', width: 140, ellipsis: true }]),
  { key: 'name', title: L('Check', 'Chequeo'), width: 220, ellipsis: true },
  { key: 'target', title: L('Target', 'Destino'), width: 190, ellipsis: true },
  { key: 'last', title: L('Last check', 'Último chequeo'), width: 140 },
  { key: 'dur', title: L('Duration', 'Duración'), width: 90 },
  { key: 'att', title: L('Attempt', 'Intento'), width: 80 },
  { key: 'out', title: L('Status information', 'Información'), ellipsis: true },
  { key: 'act', title: '', width: 190 },
]);
function cell(col, r) {
  switch (col.key) {
    case 'state': return () => h('span', [h('span', { class: ['st', r.enabled ? 's' + (r.state ?? 'p') : 'soff'] }, r.enabled ? stName(r.state) : L('OFF', 'APAGADO')),
      r.acked ? h('span', { class: 'ico', title: L('Acknowledged', 'Reconocido') + (r.ack_note ? ': ' + r.ack_note : '') }, ' ✔') : null,
      r.in_downtime ? h('span', { class: 'ico', title: L('Downtime until', 'Mantenimiento hasta') + ' ' + dateTime(r.downtime_until) }, ' ⏸') : null]);
    case 'location': return () => r.location || '';
    case 'name': return () => h('span', [h('a', { onClick: () => showChart(r.id) }, r.name), r.asset ? h('span', { class: 'muted' }, ' · ' + r.asset) : null]);
    case 'target': return () => h('span', [h('span', { class: 'ty' }, r.type.toUpperCase()), ' ', r.target + (r.port ? ':' + r.port : ''), r.runner === 'server' ? h('span', { class: 'muted', title: L('Run by the server', 'Lo corre el servidor') }, ' ☁') : null]);
    case 'last': return () => (r.last_check_at ? dateTime(r.last_check_at) : '—');
    case 'dur': return () => since(r.last_change_at);
    case 'att': return () => (r.state ? `${r.attempt}/${r.max_attempts}${r.state_type === 'soft' ? ' (soft)' : ''}` : '');
    case 'out': return () => h('span', { title: r.last_output }, r.last_output || '');
    case 'act': return () => h('span', { class: 'acts' }, [
      can.value.monitor && r.state > 0 && !r.acked ? h('a', { onClick: () => ack(r) }, L('Ack', 'Reconocer')) : null,
      can.value.monitor && r.acked ? h('a', { onClick: () => act(r, 'unack') }, L('Un-ack', 'Quitar')) : null,
      can.value.monitor ? h('a', { onClick: () => openDowntime(r) }, r.in_downtime ? '⏸ ' + L('End', 'Fin') : '⏸') : null,
      can.value.monitor && r.runner === 'server' ? h('a', { onClick: () => act(r, 'run'), title: L('Check now', 'Chequear ahora') }, '↻') : null,
      can.value.manage ? h('a', { onClick: () => edit(r) }, '✎') : null,
      can.value.manage ? h('a', { class: 'danger', onClick: () => remove(r) }, '🗑') : null]);
  }
  return () => '';
}
async function act(r, action, body = {}) {
  try { const x = await http.post(`itadmin/monitoring/checks/${r.id}/${action}`, body); if (x?.message) message.info(x.message); await load(); } catch (e) { message.error(errorOf(e)); }
}
function ack(r) {
  const note = window.prompt(L('Acknowledge: a note (who is on it, what is being done)', 'Reconocer: una nota (quién lo atiende, qué se hace)'), '');
  if (note !== null) act(r, 'ack', { note });
}
const dtOpen = ref(false);
const dt = ref({ hours: 2, note: '' });
let dtRow = null;
function openDowntime(r) {
  if (r.in_downtime) { act(r, 'downtime', { hours: 0 }); return; }
  dtRow = r; dt.value = { hours: 2, note: '' }; dtOpen.value = true;
}
async function saveDowntime() { await act(dtRow, 'downtime', dt.value); dtOpen.value = false; }
async function remove(r) {
  if (!window.confirm(L(`Delete the check "${r.name}" and its history?`, `¿Eliminar el chequeo "${r.name}" y su historial?`))) return;
  try { await http.delete(`itadmin/monitoring/checks/${r.id}`); await load(); } catch (e) { message.error(errorOf(e)); }
}

// ---- add / edit
const formOpen = ref(false);
const form = ref({});
const assets = ref([]);
const typeOpts = [{ value: 'ping', label: 'PING' }, { value: 'tcp', label: L('TCP port', 'Puerto TCP') }, { value: 'http', label: 'HTTP / HTTPS' },
  { value: 'ssl', label: L('SSL certificate', 'Certificado SSL') }, { value: 'dns', label: 'DNS' }, { value: 'ssh', label: 'SSH' },
  { value: 'snmp', label: L('SNMP value (OID)', 'Valor SNMP (OID)') }, { value: 'nt', label: L('Windows server (NSClient)', 'Servidor Windows (NSClient)') },
  { value: 'printer', label: L('Printer (SNMP)', 'Impresora (SNMP)') }, { value: 'qnap', label: 'QNAP NAS (SNMP)' }];
const serverOnly = computed(() => data.value?.server_only || ['snmp', 'nt', 'printer', 'qnap']);
const ntVars = ['CPULOAD', 'USEDDISKSPACE', 'MEMUSE', 'UPTIME', 'SERVICESTATE', 'PROCSTATE', 'FILEAGE', 'CLIENTVERSION'].map(v => ({ value: v, label: v }));
const qnapItems = ['cputemp', 'systemp', 'hdtemp', 'hdstatus', 'fan', 'raidstatus', 'powerstatus', 'lunstatus', 'sysinfo'].map(v => ({ value: v, label: v }));
const targetHint = computed(() => ({ ssh: '192.168.1.10', snmp: '192.168.1.1', nt: '192.168.1.5', printer: '192.168.1.50', qnap: '192.168.1.20', ping: '192.168.1.1', tcp: '192.168.1.10', http: 'https://www.example.com', ssl: 'www.example.com', dns: 'www.example.com' }[form.value.type] || ''));
const locOpts = computed(() => sortByLabel((data.value?.locations || []).map(l => ({ value: l.id, label: l.name }))));
const assetOpts = computed(() => sortByLabel(assets.value.map(a => ({ value: a.id, label: `${a.asset_tag || a.id} · ${a.type}${a.ip_address ? ' · ' + a.ip_address : ''}` }))));
async function loadAssets() {
  assets.value = [];
  if (!form.value.location_id) return;
  try { assets.value = (await http.get('itadmin/monitoring/assets', { location_id: form.value.location_id })).rows; } catch (e) { /* the list stays empty */ }
}
function onType(t) {
  if (serverOnly.value.includes(t)) form.value.runner = 'server';
  if (t === 'ssh' && !form.value.port) form.value.port = 22;
  if (t === 'nt' && !form.value.port) form.value.port = 12489;
  if (t === 'ssl' && !form.value.port) form.value.port = 443;
  if (['ssl', 'dns', 'http'].includes(t) && !form.value.id && !form.value.location_id) form.value.runner = 'server';
}
function edit(r) {
  form.value = r ? { ...r, enabled: !!r.enabled, notify: !!r.notify, params: { ...(r.params || {}) }, secret: '', clear_secret: false, retry_min: r.retry_min || 1, type_override: r.type_override || '' }
    : { id: null, params: {}, secret: '', clear_secret: false, retry_min: 1, host_group: '', name: '', type_override: '', type: 'ping', target: '', port: null, expect: '', warn_ms: 100, crit_ms: 500, ssl_warn_days: 21, runner: 'agent', interval_min: 5, max_attempts: 3,
      enabled: true, notify: true, location_id: loc.value || props.locationId || null, asset_id: props.assetId || null };
  formOpen.value = true;
  loadAssets();
}
async function save() {
  const f = form.value;
  const body = { name: f.name, type: f.type, target: f.target, port: f.port || null, expect: f.expect || null, warn_ms: f.warn_ms || null, crit_ms: f.crit_ms || null,
    ssl_warn_days: f.ssl_warn_days || 21, runner: f.runner, interval_min: f.interval_min, max_attempts: f.max_attempts, enabled: !!f.enabled, notify: !!f.notify,
    location_id: f.location_id || null, asset_id: f.asset_id || null, params: f.params || {}, secret: f.secret || null, clear_secret: !!f.clear_secret,
    retry_min: f.retry_min || 1, host_group: f.host_group || null, type_override: f.type_override || null };
  try {
    await (f.id ? http.post(`itadmin/monitoring/checks/${f.id}`, body) : http.post('itadmin/monitoring/checks', body));
    formOpen.value = false; message.success(L('Check saved', 'Chequeo guardado')); await load();
  } catch (e) { message.error(errorOf(e)); }
}

// ---- hosts (2026-12-20, HTD-IT's host screens): the checks grouped by device / address
const hostName = s => (s === null || s === undefined ? 'PENDING' : s === 0 ? 'UP' : 'DOWN');
const hostRows = computed(() => {
  const m = new Map();
  checks.value.forEach(c => {
    const key = c.asset_id ? 'a' + c.asset_id : 't' + (c.nagios_host || c.target);
    if (!m.has(key)) m.set(key, { key, name: c.asset || c.nagios_host || c.target, address: c.target, location: c.location, location_id: c.location_id, group: c.host_group,
      asset_id: c.asset_id || null, host: c.asset_id ? null : (c.nagios_host || c.target), type_override: c.type_override || null, checks: [], ping: null });
    const h0 = m.get(key);
    h0.checks.push(c);
    if (!h0.type_override && c.type_override) h0.type_override = c.type_override;
    if (c.type === 'ping' && !h0.ping) { h0.ping = c; h0.address = c.target; }
  });
  return [...m.values()].map(x => {
    const states = x.checks.filter(c => c.enabled && c.state !== null).map(c => c.state);
    const alerted = x.checks.filter(c => c.last_alert_at).sort((a, b) => String(b.last_alert_at).localeCompare(String(a.last_alert_at)));
    return { ...x, hostState: x.ping?.state ?? null, worst: states.length ? Math.max(...states) : null, problems: states.filter(s => s > 0).length,
      types: [...new Set(x.checks.map(c => c.type.toUpperCase()))], alerts30: x.checks.reduce((n, c) => n + (c.alerts30 || 0), 0), lastAlert: alerted[0] || null,
      local: isPrivateIp(x.address) || (!!x.asset_id && !/^\d+(\.\d+){3}$/.test(x.address || '')) };
  }).sort((a, b) => (b.worst ?? -1) - (a.worst ?? -1) || String(a.name).localeCompare(String(b.name)));
});
// Devices (local) / Services (external): the dashboard's rule -- a private address, or a device known by its hostname, is local.
const isPrivateIp = ip => /^(10\.|127\.|169\.254\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/.test(ip || '');
const scope = ref('all');
const scopeCount = computed(() => { const local = hostRows.value.filter(r => r.local).length; return { local, external: hostRows.value.length - local }; });
const scopedHosts = computed(() => (scope.value === 'all' ? hostRows.value : hostRows.value.filter(r => r.local === (scope.value === 'local'))));
const openHost = (r, t) => openFrame(`/itadmin/monitoring/host?${r.asset_id ? `asset_id=${r.asset_id}` : `host=${encodeURIComponent(r.host)}`}&tab=${t}`, { title: r.name });
const hostCols = computed(() => [
  { key: 'state', title: L('Host', 'Host'), width: 80 }, { key: 'name', title: L('Name', 'Nombre'), dataIndex: 'name', ellipsis: true },
  { key: 'address', title: L('Address', 'Dirección'), dataIndex: 'address', width: 125, ellipsis: true },
  ...(props.locationId ? [] : [{ key: 'branch', title: L('Branch', 'Sucursal'), width: 130 }]),
  { key: 'htype', title: L('Type', 'Tipo'), width: 95 },
  { key: 'mon', title: L('Monitoring', 'Monitoreo'), width: 110 },
  { key: 'n', title: L('Services', 'Servicios'), width: 115 }, { key: 'alerts', title: L('Alerts', 'Alertas'), width: 190 },
  ...(can.value.manage ? [{ key: 'hact', title: '', width: 125 }] : []),
]);
// A host's Branch / Type on every one of its checks (2026-12-24, HTD-IT v340); Type "Auto" = none chosen.
const typeOverrideOpts = computed(() => [{ value: '', label: L('Auto', 'Auto') },
  ...(data.value?.type_overrides || []).map(t => ({ value: t, label: t }))]);
const hostRef = r => ({ asset_id: r.asset_id || undefined, host: r.asset_id ? undefined : r.host });
async function hostSet(r, field, value) {
  try {
    const x = await http.post('itadmin/monitoring/hosts/set', { ...hostRef(r), field, value });
    message.success(L(`${x.updated} checks updated`, `${x.updated} chequeos actualizados`)); await load();
  } catch (e) { message.error(errorOf(e)); }
}
function addToHost(r) {
  edit(null);
  Object.assign(form.value, { target: r.address || '', asset_id: r.asset_id || null, location_id: r.location_id || form.value.location_id, host_group: r.group || '',
    type_override: r.type_override || '', name: `${r.name} - ` });
  loadAssets();
}
// "Copy an existing device": the same checks for a new address
const cloneOpen = ref(false);
const cl = ref({});
function openClone(r) { cl.value = { src: r, name: '', target: '', location_id: r.location_id || null }; cloneOpen.value = true; }
async function saveClone() {
  const c = cl.value;
  if (!c.name || !c.target) { message.warning(L('Name and address are required', 'Nombre y dirección son obligatorios')); return; }
  try {
    const x = await http.post('itadmin/monitoring/hosts/clone', { ...hostRef(c.src), old_name: c.src.name, name: c.name, target: c.target, location_id: c.location_id || null });
    cloneOpen.value = false; message.success(L(`${x.created} checks created`, `${x.created} chequeos creados`)); await load();
  } catch (e) { message.error(errorOf(e)); }
}

// ---- settings + Nagios (2026-12-20, HTD-IT's Settings -> Monitoring and mode switch)
const cfg = ref(null);
const nagiosMode = computed(() => data.value?.mode === 'nagios');
async function loadCfg() {
  try { const r = await http.get('itadmin/monitoring/settings'); cfg.value = { ...r, snmp_community: '', nsclient_password: '' }; } catch (e) { /* stays hidden */ }
}
async function saveCfg() {
  const c = cfg.value;
  try {
    await http.post('itadmin/monitoring/settings', { mode: c.mode, snmp_version: c.snmp_version, nsclient_port: c.nsclient_port,
      snmp_community: c.snmp_community || null, nsclient_password: c.nsclient_password || null, nsclient_allowed_hosts: c.nsclient_allowed_hosts || '' });
    message.success(L('Settings saved', 'Ajustes guardados')); await loadCfg(); await load(); if (nagiosMode.value) loadNagios(true); if (can.value.manage) loadInstaller();
  } catch (e) { message.error(errorOf(e)); }
}
const ngSrvCols = computed(() => [{ key: 'name', title: L('Name', 'Nombre'), dataIndex: 'name', width: 160 }, { key: 'url', title: 'URL', dataIndex: 'url', ellipsis: true },
  { key: 'username', title: L('Username', 'Usuario'), dataIndex: 'username', width: 120 }, { key: 'last', title: L('Last import', 'Última importación'), width: 150 }, { key: 'act', title: '', width: 230 }]);
const ngOpen = ref(false);
const ng = ref({});
function editNg(r) { ng.value = r ? { ...r, password: '', verify_ssl: !!r.verify_ssl } : { id: null, name: 'Nagios', url: '', username: '', password: '', verify_ssl: false }; ngOpen.value = true; }
async function saveNg() {
  const n = ng.value;
  try {
    await http.post(n.id ? `itadmin/monitoring/nagios/${n.id}` : 'itadmin/monitoring/nagios', { name: n.name, url: n.url, username: n.username || null, password: n.password || null, verify_ssl: !!n.verify_ssl });
    ngOpen.value = false; await loadCfg();
  } catch (e) { message.error(errorOf(e)); }
}
async function deleteNg(r) {
  if (!window.confirm(L(`Remove the Nagios server "${r.name}"? Its imported checks stay.`, `¿Quitar el servidor Nagios "${r.name}"? Sus chequeos importados se quedan.`))) return;
  try { await http.delete(`itadmin/monitoring/nagios/${r.id}`); await loadCfg(); await load(); } catch (e) { message.error(errorOf(e)); }
}
const importReport = ref('');
async function importNg(r, force) {
  if (force && !window.confirm(L('Import its hosts and services as checks? Existing imported checks are updated.', '¿Importar sus hosts y servicios como chequeos? Los ya importados se actualizan.'))) return;
  try {
    const x = await http.post(`itadmin/monitoring/nagios/${r.id}/import`, { force });
    importReport.value = `${force ? L('Imported', 'Importado') : L('Preview (nothing written)', 'Vista previa (nada escrito)')} -- ${r.name}\n`
      + `Hosts: ${x.hosts_new} ${L('new', 'nuevos')} / ${x.hosts_updated} ${L('updated', 'actualizados')}\n`
      + `${L('Services', 'Servicios')}: ${x.services_new} ${L('new', 'nuevos')} / ${x.services_updated} ${L('updated', 'actualizados')}\n`
      + `${L('Not supported', 'No soportados')}: ${x.unsupported}${x.unsupported_list?.length ? '\n  ' + x.unsupported_list.join('\n  ') : ''}\n`
      + `${L('Secrets', 'Secretos')}: ${(x.secrets || []).join('; ') || '—'}`;
    if (force) { await loadCfg(); await load(); }
  } catch (e) { message.error(errorOf(e)); }
}
const nagios = ref({ rows: [], tiles: {}, errors: [] });
const ngLoading = ref(false);
const ngFilter = ref('');
async function loadNagios(fresh = false) {
  ngLoading.value = true;
  try { nagios.value = await http.get('itadmin/monitoring/nagios-status', { fresh: fresh ? 1 : undefined }); } catch (e) { message.error(errorOf(e)); } finally { ngLoading.value = false; }
}
const ngClass = s => ({ UP: 's0', OK: 's0', WARNING: 's1', DOWN: 's2', CRITICAL: 's2', UNREACHABLE: 's2', UNKNOWN: 's3' }[s] || 'sp');
const ngRows = computed(() => {
  const f = ngFilter.value.toUpperCase();
  return (nagios.value.rows || []).filter(r => !f || r.state === f || (f === 'DOWN' && r.state === 'UNREACHABLE'));
});
const ngCols = computed(() => [{ key: 'state', title: L('State', 'Estado'), width: 130 }, { key: 'server', title: 'Nagios', dataIndex: 'server', width: 110 },
  { key: 'host', title: 'Host', dataIndex: 'host', width: 180, ellipsis: true }, { key: 'service', title: L('Service', 'Servicio'), dataIndex: 'service', width: 200, ellipsis: true },
  { key: 'last', title: L('Last check', 'Último chequeo'), width: 140 }, { key: 'dur', title: L('Duration', 'Duración'), width: 90 },
  { key: 'attempt', title: L('Attempt', 'Intento'), dataIndex: 'attempt', width: 80 }, { key: 'output', title: L('Status information', 'Información'), dataIndex: 'output', ellipsis: true }]);
watch(nagiosMode, v => { if (v) loadNagios(); });
watch(tab, t => { if (t === 'setup' && !cfg.value) loadCfg(); if (t === 'setup' && can.value.manage) loadInstaller(); });
// NSClient++ installer (2026-12-24, HTD-IT v340): what the ZIP carries, and its download
const inst = ref(null);
const zipLoading = ref(false);
async function loadInstaller() { try { inst.value = await http.get('itadmin/monitoring/installer'); } catch (e) { /* the section stays without details */ } }
async function downloadZip() {
  zipLoading.value = true;
  try { await http.download('itadmin/monitoring/installer-zip', 'monitor-install.zip'); } catch (e) { message.error(L('The ZIP could not be built: check the allowed hosts.', 'No se pudo armar el ZIP: revisa los hosts permitidos.')); } finally { zipLoading.value = false; }
}

// ---- alerts
const range = ref([dayjs().subtract(6, 'day').format('YYYY-MM-DD'), dayjs().format('YYYY-MM-DD')]);
const kind = ref('');
const events = ref([]);
const evLoading = ref(false);
const kindOpts = computed(() => [{ value: '', label: L('Every event', 'Todos los eventos') }, { value: 'alert', label: L('Problems', 'Problemas') },
  { value: 'recovery', label: L('Recoveries', 'Recuperaciones') }, { value: 'ack', label: L('Acknowledged', 'Reconocidos') }, { value: 'downtime', label: L('Downtimes', 'Mantenimientos') }]);
const kindLabel = k => ({ alert: L('Problem', 'Problema'), recovery: L('Recovery', 'Recuperación'), ack: L('Acknowledged', 'Reconocido'), downtime: L('Downtime', 'Mantenimiento') }[k] || k);
const evCols = computed(() => [
  { key: 'when', title: L('Time', 'Hora'), width: 150 }, { key: 'kind', title: L('Event', 'Evento'), width: 120 }, { key: 'state', title: L('State', 'Estado'), width: 190 },
  ...(props.locationId || props.assetId ? [] : [{ key: 'location', title: L('Location', 'Ubicación'), dataIndex: 'location', width: 140, ellipsis: true }]),
  { key: 'check', title: L('Check', 'Chequeo'), width: 220, ellipsis: true }, { key: 'output', title: L('Information', 'Información'), dataIndex: 'output', ellipsis: true },
  { key: 'user', title: L('User', 'Usuario'), dataIndex: 'user', width: 110 }, { key: 'notified', title: '✉', width: 40 },
]);
async function loadEvents() {
  evLoading.value = true;
  try { events.value = (await http.get('itadmin/monitoring/events', { ...params(), from: range.value?.[0], to: range.value?.[1], kind: kind.value || undefined })).rows; }
  catch (e) { message.error(errorOf(e)); } finally { evLoading.value = false; }
}
watch(tab, t => { if (t === 'alerts') loadEvents(); if (t === 'charts' && chartId.value && !chart.value) loadChart(); });

// ---- charts
const CW = 1000;
const CH = 260;
const chartId = ref(null);
const chartDays = ref(1);
const chart = ref(null);
const checkOpts = computed(() => sortByLabel(checks.value.map(c => ({ value: c.id, label: `${c.name} (${c.type.toUpperCase()} ${c.target})` }))));
function showChart(id) { chartId.value = id; tab.value = 'charts'; loadChart(); }
async function loadChart() {
  if (!chartId.value) return;
  try { chart.value = await http.get(`itadmin/monitoring/checks/${chartId.value}/chart`, { days: chartDays.value }); } catch (e) { message.error(errorOf(e)); }
}
const maxMs = computed(() => Math.max(10, ...(chart.value?.points || []).map(p => Number(p.ms) || 0)));
const grid = computed(() => [0, 0.25, 0.5, 0.75, 1].map(f => ({ y: 10 + (CH - 30) * (1 - f), v: Math.round(maxMs.value * f) + ' ms' })));
const xs = computed(() => {
  const p = chart.value?.points || [];
  const t0 = dayjs().subtract(chartDays.value, 'day').valueOf();
  const span = dayjs().valueOf() - t0;
  return p.map(x => 40 + ((dayjs(x.t).valueOf() - t0) / span) * (CW - 40));
});
const line = computed(() => (chart.value?.points || []).filter(p => p.ms !== null)
  .map(p => `${(40 + ((dayjs(p.t).valueOf() - dayjs().subtract(chartDays.value, 'day').valueOf()) / (chartDays.value * 86400000)) * (CW - 40)).toFixed(1)},${(10 + (CH - 30) * (1 - (Number(p.ms) || 0) / maxMs.value)).toFixed(1)}`).join(' '));
const bands = computed(() => {
  const p = chart.value?.points || [];
  const C = { 0: '#107c10', 1: '#ca5010', 2: '#d13438', 3: '#a855f7' };
  return p.map((x, i) => ({ x: xs.value[i], w: Math.max(1, (xs.value[i + 1] ?? CW) - xs.value[i]), c: C[x.state] || '#cbd5e1' }));
});

// ---- setup: agent + seed
const every = ref(5);
const command = ref('');
const agentLoc = computed(() => loc.value || props.locationId);
const agent = computed(() => (data.value?.agents || []).find(a => a.location_id === agentLoc.value));
async function install() {
  try { const r = await http.post(`itadmin/monitoring/agents/${agentLoc.value}/install`, { every: every.value }); command.value = r.command; await load(); } catch (e) { message.error(errorOf(e)); }
}
async function revoke() {
  if (!window.confirm(L('Stop the agent of this location? On its next run the PC removes its task.', '¿Detener el agente de esta ubicación? En su próxima corrida la PC borra su tarea.'))) return;
  try { await http.post(`itadmin/monitoring/agents/${agentLoc.value}/revoke`); command.value = ''; await load(); } catch (e) { message.error(errorOf(e)); }
}
async function seed() {
  try { const r = await http.post('itadmin/monitoring/seed', { location_id: agentLoc.value }); message.success(L(`${r.created} checks created`, `${r.created} chequeos creados`)); await load(); } catch (e) { message.error(errorOf(e)); }
}

// ---- new hard alerts: popup + beep; the page refreshes every 60 s
let lastEvent = null;
function beep(high) {
  try {
    const a = new (window.AudioContext || window.webkitAudioContext)();
    [0, 0.25].forEach(t => { const o = a.createOscillator(); const g = a.createGain(); o.frequency.value = high ? 880 : 520; o.connect(g); g.connect(a.destination); g.gain.value = 0.15; o.start(a.currentTime + t); o.stop(a.currentTime + t + 0.15); });
  } catch (e) { /* no sound */ }
}
async function pollEvents() {
  if (lastEvent === null || document.hidden) return;
  try {
    const r = await http.get('itadmin/monitoring/poll', { since: lastEvent, location_id: loc.value || undefined });
    lastEvent = r.last_event_id;
    if (!r.rows.length) return;
    r.rows.forEach(e => notification[e.kind === 'recovery' ? 'success' : e.state === 2 ? 'error' : 'warning']({
      message: `${e.kind === 'recovery' ? L('RECOVERY', 'RECUPERADO') : stName(e.state)}: ${e.check_name}`,
      description: `${e.location ? e.location + ' · ' : ''}${e.output || ''}`, duration: 0, placement: 'bottomRight' }));
    beep(r.rows.some(e => e.kind === 'alert'));
    load();
  } catch (e) { /* keeps trying */ }
}
let t1 = null;
let t2 = null;
onMounted(() => { load(); t1 = setInterval(load, 60000); t2 = setInterval(pollEvents, 30000); });
onUnmounted(() => { clearInterval(t1); clearInterval(t2); });
</script>

<style scoped>
.mon-pills { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-bottom: 10px; }
.pill { padding: 3px 12px; border: 1px solid #cbd5e1; border-radius: 14px; color: #334155; white-space: nowrap; }
.pill.on { background: #0078d4; border-color: #0078d4; color: #fff; }
.b { display: inline-block; min-width: 18px; padding: 0 5px; margin-left: 4px; border-radius: 9px; font-size: 11px; color: #fff; text-align: center; }
.b.crit { background: #d13438; } .b.warn { background: #ca5010; } .b.unk { background: #9333ea; }
.mon-upd { margin-left: auto; color: #64748b; font-size: 12px; }
.tiles { display: grid; grid-template-columns: repeat(9, minmax(90px, 1fr)); gap: 8px; margin-bottom: 14px; }
.tile { border: 1px solid #e2e8f0; border-top: 4px solid; border-radius: 6px; padding: 8px 10px; background: #fff; cursor: pointer; }
.tile .n { font-size: 26px; font-weight: 700; line-height: 1.1; }
.tile .l { font-size: 12px; color: #475569; white-space: nowrap; }
.bar { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 10px; }
:deep(.st) { display: inline-block; padding: 0 7px; border-radius: 3px; font-size: 11px; font-weight: 700; color: #fff; white-space: nowrap; }
:deep(.s0) { background: #107c10; } :deep(.s1) { background: #ca5010; } :deep(.s2) { background: #d13438; } :deep(.s3) { background: #9333ea; } :deep(.sp) { background: #94a3b8; } :deep(.soff) { background: #cbd5e1; color: #334155; }
:deep(.ty) { font-size: 10px; font-weight: 700; color: #0369a1; background: #e0f2fe; padding: 0 4px; border-radius: 3px; }
:deep(.muted), .muted { color: #64748b; }
:deep(.acts) { display: flex; gap: 10px; white-space: nowrap; }
:deep(.danger), .danger { color: #d13438; }
.bar-end { margin-left: auto; }
.mons { display: flex; gap: 4px; overflow: hidden; white-space: nowrap; }
.pb1 { color: #ca5010; } .pb2 { color: #d13438; } .pb3 { color: #9333ea; }
.kind { font-weight: 600; } .kind.alert { color: #d13438; } .kind.recovery { color: #107c10; } .kind.ack { color: #0e7490; } .kind.downtime { color: #475569; }
.chart-sum { display: flex; gap: 18px; flex-wrap: wrap; align-items: center; margin-bottom: 6px; }
.chart { width: 100%; height: 280px; border: 1px solid #e2e8f0; border-radius: 6px; background: #fff; }
.agent-on { padding: 8px 12px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; margin-bottom: 10px; display: flex; gap: 12px; flex-wrap: wrap; }
.cmd pre { white-space: pre-wrap; word-break: break-all; background: #0f172a; color: #e2e8f0; padding: 10px; border-radius: 6px; font-size: 12px; max-height: 160px; overflow: auto; }
.frm { display: grid; grid-template-columns: 210px 1fr; gap: 8px 12px; align-items: center; }
.frm label { white-space: nowrap; color: #334155; }
.frm-2col { display: grid; grid-template-columns: 1fr 1fr; gap: 0 24px; }
.frm-2col .frm { grid-template-columns: 130px 1fr; }
.sub-bar { margin: 4px 0 6px; }
.steps { margin: 4px 0 6px 18px; padding: 0; }
</style>
