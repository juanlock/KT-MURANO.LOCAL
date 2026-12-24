<template>
  <div class="page itd">
    <!-- IT Admin -> IT Dashboard, identical to HTD-IT's on 2026-12-09 (admin/locations/dashboard.blade.php): header with
         "Locations table", location buttons + KPIs, Internet per location, Renewals 12 months, Health per location (each
         cell opens what it measures in the frame modal), Devices per location, Indicators. -->
    <a-spin :spinning="loading">
      <div class="itd-head">
        <h2><i class="fa-solid fa-gauge-high"></i> IT Dashboard</h2>
        <span class="itd-sub">{{ L('Every location', 'Todas las ubicaciones') }} · {{ L('active records', 'registros activos') }} · {{ date(new Date()) }}</span>
        <router-link to="/itadmin/locations" class="itd-btn itd-right" :title="L('The Locations table (filters)', 'La tabla de ubicaciones (filtros)')">
          <i class="fa-solid fa-table-list"></i> {{ L('Locations table', 'Tabla de ubicaciones') }}
        </router-link>
        <!-- HTD-IT v345: today's attendance, beside the Locations table -->
        <PermLink to="/hrm/attendance-sheet" permission="attendance_sheet" class="itd-btn" :title="L('Today\'s attendance', 'La asistencia de hoy')">
          <i class="fa-solid fa-user-clock"></i> {{ L('Attendance', 'Asistencia') }}
        </PermLink>
      </div>

      <template v-if="data">
        <div class="itd-top">
          <div class="itd-locs">
            <router-link v-for="r in data.rows" :key="r.id" :to="`/itadmin/locations/${r.id}`" class="itd-loc" :style="{ '--c': r.color }"
              :title="L('Open the network of', 'Abrir la red de') + ' ' + r.name">
              <b>{{ r.slug }}</b><span>{{ r.name }}</span>
            </router-link>
          </div>
          <div class="itd-kpis">
            <component :is="k.link ? 'router-link' : 'div'" v-for="k in data.kpis" :key="k.key" :to="k.link || undefined" class="itd-kpi"
              :class="[k.status ? 'is-' + k.status : '', { 'is-chart': k.chart, 'is-col4': k.key === 'ngServices' }]"
              :role="k.chart ? 'button' : undefined" :title="k.chart ? L('Open the chart of the most alerts', 'Abrir el gráfico de más alertas') : undefined"
              @click="k.chart && (alertsGroup = k.chart, alertsOpen = true)">
              <span class="itd-kpi-label"><i class="fa-solid" :class="KPI[k.key][2]"></i> {{ L(KPI[k.key][0], KPI[k.key][1]) }}</span>
              <b class="itd-kpi-value">{{ k.money ? '$' + num(k.value) : num(k.value) }}</b>
              <span class="itd-kpi-note"><template v-if="k.status && k.status !== 'good'"><i class="fa-solid" :class="STATUS_ICON[k.status]"></i> {{ L('needs attention', 'requiere atención') }} · </template>{{ kpiNote(k) }}</span>
            </component>
          </div>
        </div>

        <div class="itd-grid">
          <!-- Monitor status (HTD-IT v339): Devices (local LAN) | Services (external), problems first -->
          <ItDashStatus style="order: 1" group="devices" :title="L('Devices status', 'Estado de equipos')" :status="data.deviceStatus" />
          <ItDashStatus style="order: 1" group="services" :title="L('Services status', 'Estado de servicios')" :status="data.serviceStatus" />

          <!-- Devices per location: at the end of the board -->
          <section class="itd-card is-wide" style="order: 10">
            <h3><i class="fa-solid fa-laptop"></i> {{ L('Devices per location', 'Equipos por ubicación') }} <small>{{ L('active, by kind', 'activos, por tipo') }}</small></h3>
            <div class="itd-legend"><span v-for="(s, i) in data.deviceSeries" :key="s.key"><i :style="{ background: `var(--s${i + 1})` }"></i>{{ devName(s) }}</span></div>
            <div class="itd-bars">
              <div v-for="r in data.rows" :key="r.id" class="itd-bar-row">
                <span class="itd-bar-label"><i :style="{ background: r.color }"></i>{{ r.slug }}</span>
                <span class="itd-bar-track">
                  <span class="itd-bar" :style="{ width: pct(r.deviceTotal, maxDev) }">
                    <template v-for="(s, i) in data.deviceSeries" :key="s.key">
                      <router-link v-if="r.devices[s.key] > 0" class="itd-seg" :to="`/itadmin/assets/${s.key}?location_id=${r.id}`"
                        :style="{ flex: r.devices[s.key], background: `var(--s${i + 1})` }" :title="`${r.name} — ${devName(s)}: ${r.devices[s.key]}`" />
                    </template>
                  </span>
                  <b class="itd-bar-total">{{ r.deviceTotal }}</b>
                </span>
              </div>
            </div>
            <details class="itd-table"><summary>{{ L('Table', 'Tabla') }}</summary>
              <table><thead><tr><th>{{ L('Location', 'Ubicación') }}</th><th v-for="s in data.deviceSeries" :key="s.key">{{ devName(s) }}</th><th>Total</th></tr></thead>
                <tbody><tr v-for="r in data.rows" :key="r.id"><td>{{ r.name }}</td><td v-for="s in data.deviceSeries" :key="s.key">{{ r.devices[s.key] }}</td><td><b>{{ r.deviceTotal }}</b></td></tr></tbody></table>
            </details>
          </section>

          <!-- Internet per location: primary vs backup download -->
          <section class="itd-card">
            <h3><i class="fa-solid fa-globe"></i> {{ L('Internet per location', 'Internet por ubicación') }} <small>{{ L('download Mbps', 'Mbps de bajada') }}</small></h3>
            <div class="itd-legend"><span><i style="background: var(--s1)"></i>{{ L('Primary', 'Principal') }}</span><span><i style="background: var(--s2)"></i>{{ L('Backup / failover', 'Respaldo') }}</span></div>
            <div class="itd-bars">
              <div v-for="r in data.rows" :key="r.id" class="itd-bar-row">
                <span class="itd-bar-label"><i :style="{ background: r.color }"></i>{{ r.slug }}</span>
                <span class="itd-bar-track">
                  <template v-if="r.primaryMbps + r.backupMbps > 0">
                    <span class="itd-bar" :style="{ width: pct(r.primaryMbps + r.backupMbps, maxMbps) }">
                      <span v-if="r.primaryMbps" class="itd-seg" :style="{ flex: r.primaryMbps, background: 'var(--s1)' }" :title="`${r.name} — ${L('primary', 'principal')}: ${num(r.primaryMbps)} Mbps`"></span>
                      <span v-if="r.backupMbps" class="itd-seg" :style="{ flex: r.backupMbps, background: 'var(--s2)' }" :title="`${r.name} — ${L('backup', 'respaldo')}: ${num(r.backupMbps)} Mbps`"></span>
                    </span>
                    <b class="itd-bar-total">{{ num(r.primaryMbps + r.backupMbps) }}</b>
                  </template>
                  <span v-else class="itd-none">{{ L('no bandwidth recorded', 'sin ancho de banda registrado') }}</span>
                </span>
              </div>
            </div>
            <details class="itd-table"><summary>{{ L('Table', 'Tabla') }}</summary>
              <table><thead><tr><th>{{ L('Location', 'Ubicación') }}</th><th>{{ L('Primary', 'Principal') }}</th><th>{{ L('Backup', 'Respaldo') }}</th></tr></thead>
                <tbody><tr v-for="r in data.rows" :key="r.id"><td>{{ r.name }}</td><td>{{ num(r.primaryMbps) }}</td><td>{{ num(r.backupMbps) }}</td></tr></tbody></table>
            </details>
          </section>

          <!-- Renewals: next 12 months -->
          <section class="itd-card">
            <h3><i class="fa-solid fa-calendar-days"></i> {{ L('Renewals — next 12 months', 'Renovaciones — próximos 12 meses') }} <small>{{ L('what ends each month', 'qué vence cada mes') }}</small></h3>
            <div class="itd-legend"><span v-for="(s, i) in data.renewalSeries" :key="s.key"><i :style="{ background: `var(--s${i + 1})` }"></i>{{ renName(s.key) }}</span></div>
            <div class="itd-cols">
              <div v-for="m in data.months" :key="m.label + m.year" class="itd-col" :title="monthTip(m)">
                <span class="itd-col-val">{{ sum(m) || '' }}</span>
                <span class="itd-col-stack" :style="{ height: pct(sum(m), maxRen) }">
                  <template v-for="(s, i) in [...data.renewalSeries].reverse()" :key="s.key">
                    <span v-if="m.n[s.key]" :style="{ flex: m.n[s.key], background: `var(--s${data.renewalSeries.length - i})` }"></span>
                  </template>
                </span>
                <span class="itd-col-label">{{ monthName(m) }}</span>
              </div>
            </div>
            <details class="itd-table"><summary>{{ L('Table', 'Tabla') }}</summary>
              <table><thead><tr><th>{{ L('Month', 'Mes') }}</th><th v-for="s in data.renewalSeries" :key="s.key">{{ renName(s.key) }}</th></tr></thead>
                <tbody><tr v-for="m in data.months" :key="m.label + m.year"><td>{{ monthName(m) }} {{ m.year }}</td><td v-for="s in data.renewalSeries" :key="s.key">{{ m.n[s.key] }}</td></tr></tbody></table>
            </details>
          </section>

          <!-- Health per location: status colour + icon + word, each cell opens what it measures -->
          <section class="itd-card is-wide" style="order: 5">
            <h3><i class="fa-solid fa-heart-pulse"></i> {{ L('Health per location', 'Salud por ubicación') }}
              <small class="itd-keys"><span class="is-good"><i class="fa-solid fa-circle-check"></i> {{ L('good', 'bien') }}</span>
                <span class="is-warning"><i class="fa-solid fa-triangle-exclamation"></i> {{ L('check', 'revisar') }}</span>
                <span class="is-critical"><i class="fa-solid fa-circle-xmark"></i> {{ L('fix', 'corregir') }}</span></small></h3>
            <div class="itd-health-wrap">
              <table class="itd-health">
                <thead><tr><th>{{ L('Location', 'Ubicación') }}</th><th v-for="(c, k) in CHECKS" :key="k"><i class="fa-solid" :class="c[2]"></i> {{ L(c[0], c[1]) }}</th></tr></thead>
                <tbody>
                  <tr v-for="r in data.rows" :key="r.id">
                    <th><router-link :to="`/itadmin/locations/${r.id}`" :title="L('Open the network of', 'Abrir la red de') + ' ' + r.name"><i :style="{ background: r.color }"></i>{{ r.slug }}</router-link></th>
                    <td v-for="(c, k) in CHECKS" :key="k" :class="'is-' + r.health[k][0]">
                      <span class="itd-hlink" role="button" tabindex="0" @click="openFrame(r.links[k], { title: `${L(c[0], c[1])} — ${r.name}` })">
                        <i class="fa-solid" :class="STATUS_ICON[r.health[k][0]]"></i> {{ healthText(r.health[k][1]) }}
                      </span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>
        </div>

        <!-- Indicators: one card per module, each number opens its list already filtered -->
        <h3 class="ind-head"><i class="fa-solid fa-list-check"></i> {{ L('Indicators', 'Indicadores') }}</h3>
        <div class="ind-grid">
          <section class="ind-card" style="--c: #5c2d91">
            <router-link :to="data.indicators.licenses.link" class="ind-top">
              <span class="ind-icon"><i class="fa-solid fa-key"></i></span><span class="ind-title">{{ L('Licenses', 'Licencias') }}</span>
              <strong class="ind-total">{{ data.indicators.licenses.total }}</strong>
            </router-link>
            <div class="ind-tiles">
              <router-link v-for="[k, n, url, tone] in data.indicators.licenses.tiles" :key="k" :to="url" class="ind-tile" :class="['is-' + tone, { 'is-zero': !n }]" :title="L(...LIC[k][1])">
                <strong>{{ n }}</strong><span>{{ L(...LIC[k][0]) }}</span>
              </router-link>
            </div>
          </section>
          <section class="ind-card" style="--c: #038387">
            <div class="ind-top">
              <span class="ind-icon"><i class="fa-solid fa-file-signature"></i></span><span class="ind-title">{{ L('Contracts', 'Contratos') }}</span>
              <strong class="ind-total">{{ data.indicators.contracts.total }}<small>{{ L('with an end date', 'con fecha de fin') }}</small></strong>
            </div>
            <div class="ind-rows">
              <template v-for="row in data.indicators.contracts.rows" :key="row.key">
                <span class="ind-rowlabel">{{ L(...CON_ROW[row.key]) }}</span>
                <router-link v-for="[k, n, url, tone] in row.cells" :key="k" :to="url" class="ind-tile" :class="['is-' + tone, { 'is-zero': !n }]">
                  <strong>{{ n }}</strong><span>{{ conCell(k) }}</span>
                </router-link>
              </template>
            </div>
          </section>
        </div>
      </template>
    </a-spin>
    <ItDashAlerts v-model:open="alertsOpen" :group="alertsGroup" />
  </div>
</template>

<script setup>
import './itLook.css';
/**
 * IT Admin -> IT Dashboard (rebuilt 2026-12-12 identical to HTD-IT's board; data: ItDashboardController).
 * HTD's "Nagios alerts" = the KPI Monitoring alerts (own monitor, 2026-12-13). "Open tickets" is not here: IT Admin has no tickets.
 */
import { computed, onMounted, ref } from 'vue';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { useTr } from '../../lib/useTr';
import { openFrame } from './components/frameModal';
import ItDashStatus from './components/ItDashStatus.vue';
import ItDashAlerts from './components/ItDashAlerts.vue';

const L = useTr();
const alertsOpen = ref(false);
const alertsGroup = ref('devices');
useBarTitle(() => 'IT Dashboard');
const { date } = useFormat();
const data = ref(null);
const loading = ref(false);

const STATUS_ICON = { good: 'fa-circle-check', warning: 'fa-triangle-exclamation', serious: 'fa-circle-exclamation', critical: 'fa-circle-xmark' };
const KPI = {
  devices: ['Active devices', 'Equipos activos', 'fa-laptop'], people: ['Employees', 'Empleados', 'fa-users'], isp: ['Internet lines', 'Líneas de internet', 'fa-globe'],
  renew: ['Contracts / Leases', 'Contratos / Arriendos', 'fa-calendar-xmark'],
  cost: ['Monthly IT cost', 'Costo mensual de TI', 'fa-dollar-sign'],
  ngDevices: ['Alerts - Devices', 'Alertas - Equipos', 'fa-server'], ngServices: ['Alerts - Services', 'Alertas - Servicios', 'fa-cloud'],
};
const CHECKS = {
  backup: ['Internet backup', 'Respaldo de internet', 'fa-globe'], firewall: ['Firewall', 'Firewall', 'fa-shield-halved'], ha: ['Firewall HA', 'Firewall HA', 'fa-clone'],
  contracts: ['Contracts', 'Contratos', 'fa-file-signature'], scan: ['Last network scan', 'Último escaneo de red', 'fa-satellite-dish'],
  ipnet: ['Devices on a network', 'Equipos en una red', 'fa-sitemap'], alerts: ['Alerts', 'Alertas', 'fa-bell'],
};
const DEV_ES = { computers: 'Computadoras', phones: 'Teléfonos', printers: 'Impresoras', network: 'Red y firewalls', servers: 'Servidores', mobiles: 'Móviles', devices: 'Otros equipos' };
const REN = { isp: ['Internet contracts', 'Contratos de internet'], providers: ['Provider contracts', 'Contratos de proveedores'], services: ['Service contracts', 'Contratos de servicios'],
  licenses: ['Licenses', 'Licencias'], warranties: ['Warranties', 'Garantías'] };
const LIC = {
  assigned: [['Assigned', 'Asignadas'], ['In use — Active', 'En uso — Activas']], available: [['Not assigned', 'Sin asignar'], ['Free — Available', 'Libres — Disponibles']],
  expired: [['Expired', 'Vencidas'], ['Expiration date already passed', 'La fecha de vencimiento ya pasó']],
  exp60: [['Expire in 60 days', 'Vencen en 60 días'], ['Expiring within the next 60 days', 'Vencen en los próximos 60 días']],
  inactive: [['Inactive', 'Inactivas'], ['Expired or cancelled', 'Vencidas o canceladas']],
};
const CON_ROW = { isp: ['ISP', 'ISP'], providers: ['Providers', 'Proveedores'], services: ['Services', 'Servicios'] };
const MONTHS_ES = { Jan: 'Ene', Apr: 'Abr', Aug: 'Ago', Dec: 'Dic' };

const num = v => Number(v || 0).toLocaleString('en-US');
const pct = (v, max) => `${Math.round((v / max) * 10000) / 100}%`;
const sum = m => Object.values(m.n).reduce((a, b) => a + b, 0);
const devName = s => L(s.label, DEV_ES[s.key] || s.label);
const renName = k => L(...(REN[k] || [k, k]));
const monthName = m => L(m.label, MONTHS_ES[m.label] || m.label);
const monthTip = m => `${monthName(m)} ${m.year}: ` + (sum(m)
  ? data.value.renewalSeries.filter(s => m.n[s.key]).map(s => `${renName(s.key)} ${m.n[s.key]}`).join(' · ')
  : L('nothing ends', 'nada vence'));
const conCell = k => ({ active: L('Not ended', 'Vigentes'), expiring: L(`Ends ≤ ${data.value.indicators.contracts.days}d`, `Vence ≤ ${data.value.indicators.contracts.days}d`),
  expired: L('Ended', 'Vencidos'), none: L('No end', 'Sin fin') }[k]);
// The health texts come in English (as HTD): the Spanish screen translates the words, keeping numbers and dates.
const HEALTH_ES = [[/^(\d+) lines$/, '$1 líneas'], [/^only 1 line$/, 'solo 1 línea'], [/^no line$/, 'sin línea'], [/^(\d+) active$/, '$1 activos'], [/^none$/, 'ninguno'],
  [/^HA pair$/, 'par HA'], [/^single$/, 'uno solo'], [/^(\d+) expired$/, '$1 vencidos'], [/^ends ≤ 60 d$/, 'vence ≤ 60 d'], [/^none dated$/, 'sin fechas'],
  [/^current$/, 'vigentes'], [/^never$/, 'nunca'], [/^(\d+) open$/, '$1 abiertas']];
const healthText = t => {
  const es = L('en', 'es') === 'es';
  if (!es) return t;
  const hit = HEALTH_ES.find(([re]) => re.test(t));
  return hit ? t.replace(hit[0], hit[1]) : t;
};
const kpiNote = k => {
  if (k.key === 'isp') return L(`${num(k.mbps)} Mbps down · +${num(k.phones)} phones`, `${num(k.mbps)} Mbps de bajada · +${num(k.phones)} teléfonos`);
  if (k.key === 'cost') return L(`services + internet $${num(k.parts.services)} · licenses $${num(k.parts.licenses)}`,
    `servicios + internet $${num(k.parts.services)} · licencias $${num(k.parts.licenses)}`);
  return L(...k.note);
};

const maxDev = computed(() => Math.max(1, ...(data.value?.rows || []).map(r => r.deviceTotal)));
const maxMbps = computed(() => Math.max(1, ...(data.value?.rows || []).map(r => r.primaryMbps + r.backupMbps)));
const maxRen = computed(() => Math.max(1, ...(data.value?.months || []).map(sum)));

onMounted(async () => {
  loading.value = true;
  try { data.value = await http.get('itadmin/dashboard'); } catch (e) { message.error(e?.data?.message || e.message); } finally { loading.value = false; }
});
</script>

<style scoped>
/* HTD-IT's board styles (dataviz palette: categorical slots in fixed order; status colours reserved) */
.itd { --s1: #2a78d6; --s2: #eb6834; --s3: #1baf7a; --s4: #eda100; --s5: #e87ba4; --s6: #008300; --s7: #6250d6;
  --good: #0ca30c; --warning: #fab219; --serious: #ec835a; --critical: #d03b3b; --grid: #e1e0d9; --muted: #6b7280; --border: #e5e7eb; --panel: #fff; }
.itd-head { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
.itd-head h2 { margin: 0; font-size: 20px; font-weight: 800; color: #0078d4; }
.itd-sub { font-size: 12.5px; color: var(--muted); }
.itd-right { margin-left: auto; }
.itd-btn { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border: 1px solid #0078d4; border-radius: 6px; color: #0078d4; font-weight: 600; font-size: 12.5px; }
.itd-btn:hover { background: #0078d4; color: #fff; }
.itd-top { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 7fr); gap: 14px; align-items: start; margin-bottom: 14px; }
@media (max-width: 1000px) { .itd-top { grid-template-columns: 1fr; } }
.itd-locs { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; align-content: stretch; }
.itd-loc { display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; padding: 6px 8px; border-radius: 8px; min-width: 0;
  border: 1px solid color-mix(in srgb, var(--c) 70%, #000); background: color-mix(in srgb, var(--c) 82%, #000); color: #fff; }
.itd-loc b { font-size: 13px; font-weight: 800; color: #fff; }
.itd-loc span { max-width: 100%; font-size: 10.5px; color: rgba(255, 255, 255, .85); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.itd-loc:hover { background: color-mix(in srgb, var(--c) 60%, #000); box-shadow: 0 3px 10px rgba(0, 0, 0, .2); }
.itd-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 6px; }
.itd-kpi { display: flex; flex-direction: column; padding: 5px 9px; border: 1px solid var(--border); border-radius: 8px; background: var(--panel); color: inherit; min-width: 0; }
a.itd-kpi:hover { border-color: #0078d4; box-shadow: 0 4px 14px rgba(29, 78, 216, .12); }
.itd-kpi-label { font-size: 11px; font-weight: 700; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.itd-kpi-label i { color: #0078d4; margin-right: 3px; }
.itd-kpi-value { font-size: 19px; font-weight: 800; line-height: 1.15; }
.itd-kpi-note { font-size: 10.5px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.itd-kpi.is-warning { border-left: 4px solid var(--warning); } .itd-kpi.is-warning .itd-kpi-note i { color: #ca5010; }
.itd-kpi.is-serious { border-left: 4px solid var(--serious); } .itd-kpi.is-serious .itd-kpi-note i { color: var(--serious); }
.itd-kpi.is-good { border-left: 4px solid var(--good); }
/* HTD-IT v339: an Alerts card with a standing critical problem turns red; both open their chart; Alerts - Services sits in the 4th column */
.itd-kpi.is-critical { border-left: 4px solid var(--critical); background: color-mix(in srgb, var(--critical) 9%, #fff); }
.itd-kpi.is-critical .itd-kpi-value, .itd-kpi.is-critical .itd-kpi-note i { color: var(--critical); }
.itd-kpi.is-chart { cursor: pointer; }
.itd-kpi.is-chart:hover { border-color: #0078d4; box-shadow: 0 4px 14px rgba(29, 78, 216, .12); }
.itd-kpi.is-col4 { grid-column: 4; }
.itd-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.itd-card { padding: 12px 14px; border: 1px solid var(--border); border-radius: 10px; background: var(--panel); min-width: 0; }
.itd-card.is-wide { grid-column: 1 / -1; }
@media (max-width: 900px) { .itd-grid { grid-template-columns: 1fr; } }
.itd-card h3 { display: flex; align-items: baseline; gap: 8px; margin: 0 0 6px; font-size: 14px; font-weight: 800; }
.itd-card h3 > i { color: #0078d4; }
.itd-card h3 small { font-size: 11.5px; font-weight: 500; color: var(--muted); }
.itd-legend { display: flex; flex-wrap: wrap; gap: 4px 14px; margin-bottom: 8px; font-size: 12px; color: var(--muted); }
.itd-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 5px; vertical-align: -1px; }
.itd-bars { display: flex; flex-direction: column; gap: 6px; }
.itd-bar-row { display: grid; grid-template-columns: 74px minmax(0, 1fr); gap: 8px; align-items: center; }
.itd-bar-label { font-size: 12px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.itd-bar-label i, .itd-health th i { display: inline-block; width: 8px; height: 8px; border-radius: 999px; margin-right: 5px; }
.itd-bar-track { display: flex; align-items: center; gap: 6px; min-width: 0; border-left: 1px solid var(--grid); padding-left: 2px; }
.itd-bar { display: flex; gap: 2px; height: 16px; min-width: 4px; border-radius: 0 4px 4px 0; overflow: hidden; }
.itd-seg { display: block; min-width: 3px; }
.itd-seg:hover { filter: brightness(1.12); }
.itd-bar-total { font-size: 12px; font-weight: 700; font-variant-numeric: tabular-nums; }
.itd-none { font-size: 11.5px; color: var(--muted); font-style: italic; }
.itd-cols { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 6px; height: 170px; align-items: end; border-bottom: 1px solid var(--grid); padding-top: 14px; }
.itd-col { position: relative; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; height: 100%; }
.itd-col-stack { display: flex; flex-direction: column; gap: 2px; width: min(26px, 100%); border-radius: 4px 4px 0 0; overflow: hidden; min-height: 0; }
.itd-col-stack span { display: block; min-height: 3px; }
.itd-col-val { font-size: 11px; font-weight: 700; margin-bottom: 2px; font-variant-numeric: tabular-nums; }
.itd-col-label { position: absolute; bottom: -18px; font-size: 11px; color: var(--muted); }
.itd-col:hover .itd-col-stack { filter: brightness(1.12); }
.itd-card:has(.itd-cols) .itd-table { margin-top: 24px; }
.itd-table { margin-top: 8px; font-size: 12px; }
.itd-table summary { cursor: pointer; color: #0078d4; font-weight: 700; width: max-content; }
.itd-table table { width: 100%; margin-top: 6px; border-collapse: collapse; font-variant-numeric: tabular-nums; }
.itd-table th, .itd-table td { padding: 3px 6px; border-bottom: 1px solid var(--grid); text-align: right; }
.itd-table th:first-child, .itd-table td:first-child { text-align: left; }
.itd-keys { margin-left: auto; display: flex; gap: 10px; }
.itd-keys .is-good i, .itd-health td.is-good i { color: var(--good); }
.itd-keys .is-warning i, .itd-health td.is-warning i { color: #ca5010; }
.itd-keys .is-critical i, .itd-health td.is-critical i { color: var(--critical); }
.itd-health-wrap { overflow-x: auto; }
.itd-health { width: 100%; border-collapse: separate; border-spacing: 3px; font-size: 12.5px; }
.itd-health thead th { font-size: 11px; font-weight: 700; color: var(--muted); text-align: left; white-space: nowrap; padding: 2px 6px; }
.itd-health tbody th { text-align: left; white-space: nowrap; padding: 4px 6px; }
.itd-health tbody th a { color: inherit; font-weight: 800; }
.itd-health tbody th a:hover { text-decoration: underline; }
.itd-health td { padding: 5px 8px; border-radius: 6px; white-space: nowrap; }
.itd-health td.is-good { background: color-mix(in srgb, var(--good) 10%, transparent); }
.itd-health td.is-warning { background: color-mix(in srgb, var(--warning) 18%, transparent); }
.itd-health td.is-critical { background: color-mix(in srgb, var(--critical) 14%, transparent); font-weight: 700; }
.itd-hlink { cursor: pointer; text-decoration: underline; text-underline-offset: 2px; }
.itd-hlink:hover { text-decoration-thickness: 2px; }
.ind-head { display: flex; align-items: center; gap: 8px; margin: 18px 0 8px; font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); }
.ind-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 12px; }
.ind-card { padding: 10px 12px; border: 1px solid var(--border); border-top: 3px solid var(--c); border-radius: 10px; background: var(--panel); }
.ind-top { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; color: inherit; }
.ind-icon { display: inline-flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 8px; background: color-mix(in srgb, var(--c) 14%, transparent); color: var(--c); }
.ind-title { font-weight: 800; font-size: 13.5px; }
.ind-total { margin-left: auto; font-size: 20px; font-weight: 800; color: var(--c); display: flex; align-items: baseline; gap: 4px; }
.ind-total small { font-size: 10.5px; font-weight: 500; color: var(--muted); }
.ind-tiles { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 6px; }
.ind-rows { display: grid; grid-template-columns: auto repeat(4, minmax(0, 1fr)); gap: 6px; align-items: center; }
.ind-rowlabel { font-size: 12px; font-weight: 700; color: var(--muted); }
.ind-tile { display: flex; flex-direction: column; align-items: center; padding: 5px 4px; border-radius: 8px; color: inherit; text-align: center; min-width: 0; }
.ind-tile strong { font-size: 16px; font-weight: 800; }
.ind-tile span { font-size: 10.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
.ind-tile.is-green { background: #e8f5e9; color: #107c10; } .ind-tile.is-blue { background: #e6f0fb; color: #0078d4; }
.ind-tile.is-red { background: #fdecec; color: #d13438; } .ind-tile.is-amber { background: #fff4e0; color: #ca5010; }
.ind-tile.is-gray { background: #f1f2f4; color: #555; }
.ind-tile.is-zero { opacity: .55; }
.ind-tile:hover { filter: brightness(.96); }
</style>
