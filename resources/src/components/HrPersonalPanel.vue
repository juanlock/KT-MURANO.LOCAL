<template>
  <!-- Tablero "Personal" (2026-12-02): a control board, not a list -- the staff's key indicators at a glance (cost, weight on
       income, drivers per bus, contract health, turnover), the alerts to act on, and three small charts (who the payroll is,
       contracts ending in the next weeks, hires per month). The contracts about to end open from their card / chart. -->
  <div class="hp">
    <a-spin :spinning="loading">
      <div class="cards">
        <div class="card c-navy"><span>{{ L('People', 'Personas') }}</span><b>{{ num(k.people) }}</b><small>{{ num(k.drivers) }} {{ L('drivers', 'conductores') }}</small></div>
        <div class="card c-purple"><span>{{ L('Monthly payroll', 'Planilla del mes') }}</span><b>S/ {{ money0(k.payroll) }}</b><small>S/ {{ money0(k.avg_salary) }} {{ L('per person', 'por persona') }}</small></div>
        <div class="card c-teal">
          <span>{{ L('Payroll / income', 'Planilla / ingresos') }}</span><b>{{ k.payroll_vs_income != null ? k.payroll_vs_income + ' %' : '—' }}</b>
          <small v-if="k.income_month">{{ L('income', 'ingresos') }} {{ k.income_label }}: S/ {{ money0(k.income_month) }}</small><small v-else>{{ L('no income data', 'sin ingresos del mes') }}</small>
        </div>
        <div class="card c-blue"><span>{{ L('Drivers per bus', 'Conductores por bus') }}</span><b>{{ k.drivers_per_bus ?? '—' }}</b><small>{{ num(k.drivers) }} / {{ num(k.buses) }} {{ L('buses', 'buses') }}</small></div>
        <div class="card c-orange click" @click="expOpen = true">
          <span>{{ L(`End in ${d.soon_days || 31} days`, `Vencen en ${d.soon_days || 31} días`) }}</span><b>{{ num(d.cards?.expiring) }}</b><small>{{ k.valid_pct }} % {{ L('of contracts in force', 'de contratos vigentes') }} ›</small>
        </div>
        <div class="card c-red"><span>{{ L('Expired, not renewed', 'Vencidos sin renovar') }}</span><b>{{ num(d.cards?.expired) }}</b><small>{{ k.temporary_pct }} % {{ L('temporary', 'temporales') }} · {{ num(k.one_month) }} {{ L('of 1 month', 'de 1 mes') }}</small></div>
        <div class="card c-green"><span>{{ L('Hired this year', 'Ingresaron este año') }}</span><b>{{ num(k.new_this_year) }}</b><small>{{ k.new_pct }} % · {{ L('avg. tenure', 'antigüedad media') }} {{ k.tenure_avg ?? '—' }} {{ L('yrs', 'años') }}</small></div>
      </div>

      <div class="grid">
        <a-card size="small" class="alerts">
          <template #title>
            <a-segmented v-model:value="leftTab" size="small" :options="[{ value: 'alerts', label: L(`Alerts (${(d.alerts || []).length})`, `Alertas (${(d.alerts || []).length})`) },
              { value: 'claims', label: L(`Complaints on trips / drivers (${(d.claims || []).length})`, `Reclamos sobre viajes / choferes (${(d.claims || []).length})`) }]" />
          </template>
          <template #extra><a-button v-if="leftTab === 'alerts' && expiredPeople.length" size="small" type="primary" danger @click="openCreate(expiredPeople)">{{ L('Renew the expired ones', 'Renovar los vencidos') }}</a-button></template>
          <!-- Complaints that point at a trip (their ticket, found in Jelaf's boarding control) or at the driver (their text). -->
          <table v-if="leftTab === 'claims'" class="t">
            <thead><tr><th>{{ L('Date', 'Fecha') }}</th><th>{{ L('Reason', 'Motivo') }}</th><th>{{ L('Trip', 'Viaje') }}</th><th>{{ L('Driver', 'Chofer') }}</th><th>{{ L('What it says', 'Qué dice') }}</th><th /></tr></thead>
            <tbody>
              <tr v-for="c in d.claims || []" :key="c.id">
                <td class="nw">{{ date(c.date) }}<div class="mut">N° {{ c.number }}</div></td>
                <td class="det">{{ c.reason || c.type }}</td>
                <td class="nw"><template v-if="c.trip"><b>{{ c.trip.bus }}</b> · {{ date(c.trip.date) }} {{ c.trip.time }}<div class="mut">{{ c.trip.route }}</div></template>
                  <span v-else class="mut">{{ L('ticket not found', 'boleta no encontrada') }}</span></td>
                <td class="nw"><template v-if="c.drivers.length">{{ c.drivers.map(x => x.name).join(', ') }}</template><span v-else-if="c.trip" class="mut">{{ L('not recorded', 'sin registrar') }}</span></td>
                <td class="det"><span v-if="c.mentions_driver" class="tag k-expired">{{ L('mentions the driver', 'menciona al chofer') }}</span> <span class="mut">{{ c.excerpt }}</span></td>
                <td><span class="tag" :class="c.attended ? 'k-ok' : 'k-indefinite_end'">{{ c.attended ? L('attended', 'atendido') : L('pending', 'pendiente') }}</span></td>
              </tr>
              <tr v-if="!(d.claims || []).length"><td colspan="6" class="mut">{{ L('No complaints on trips or drivers in the last 120 days.', 'Sin reclamos sobre viajes o choferes en los últimos 120 días.') }}</td></tr>
            </tbody>
          </table>
          <table v-else class="t">
            <thead><tr><th>{{ L('Alert', 'Alerta') }}</th><th>{{ L('Employee', 'Empleado') }}</th><th>{{ L('Position', 'Cargo') }}</th><th>{{ L('Detail', 'Detalle') }}</th><th /></tr></thead>
            <tbody>
              <tr v-for="(a, i) in d.alerts || []" :key="i">
                <td><span class="tag" :class="'k-' + a.kind">{{ KIND[a.kind]?.[es ? 1 : 0] }}</span></td>
                <td class="nm"><PermLink :to="`/hrm/employees/${a.employee_id}/details?tab=contracts`" permission="view_employee">{{ a.name }}</PermLink></td>
                <td class="mut">{{ a.position }}</td>
                <td class="det">{{ a.detail }}</td>
                <td class="act">
                  <a-button v-if="a.kind === 'expired'" size="small" @click="openCreate([a])">{{ L('Renew', 'Renovar') }}</a-button>
                  <a-button v-else-if="a.kind === 'intern'" size="small" @click="openCreate([a], ['locacion_servicios'])">{{ L('Services contract', 'Contrato de servicios') }}</a-button>
                </td>
              </tr>
              <tr v-if="!(d.alerts || []).length"><td colspan="5" class="mut">{{ L('No alerts.', 'Sin alertas.') }}</td></tr>
            </tbody>
          </table>
        </a-card>

        <div class="side">
          <!-- Who the payroll is: people and share of the cost per area -->
          <a-card size="small" :title="L('Payroll by area', 'Planilla por área')">
            <div v-for="a in areaRows" :key="a.key" class="bar-row">
              <span class="bl">{{ a.label }} <small>{{ a.n }}</small></span>
              <span class="bt"><span class="bf" :style="{ width: a.pct + '%', background: a.color }" /></span>
              <span class="bv">{{ a.pct }} %<small>S/ {{ money0(a.amount) }}</small></span>
            </div>
          </a-card>
          <!-- Contracts ending in each of the next 8 weeks (a click opens the list) -->
          <a-card size="small" :title="L('Contracts ending, next 8 weeks', 'Vencimientos, próximas 8 semanas')">
            <div class="cols click" @click="expOpen = true">
              <div v-for="w in d.weeks || []" :key="w.from" class="col" :title="`${date(w.from)} – ${date(w.to)}: ${w.n}`">
                <span class="cv">{{ w.n || '' }}</span>
                <span class="cb" :style="{ height: barH(w.n, maxWeek) }" :class="{ hot: w.n >= 8 }" />
                <span class="cl">{{ dm(w.from) }}</span>
              </div>
            </div>
          </a-card>
          <!-- Hires per month this year (the people on today's payroll) -->
          <a-card size="small" :title="L('Hires per month (today\'s staff)', 'Ingresos por mes (personal actual)')">
            <div class="cols">
              <div v-for="(n, i) in d.hires_by_month || []" :key="i" class="col" :title="`${MES[i]}: ${n}`">
                <span class="cv">{{ n || '' }}</span>
                <span class="cb green" :style="{ height: barH(n, maxHire) }" />
                <span class="cl">{{ MES[i] }}</span>
              </div>
            </div>
          </a-card>
        </div>
      </div>
    </a-spin>

    <!-- The contracts about to end: select one or several, then "Crear contrato" -->
    <a-modal v-model:open="expOpen" :title="L(`Contracts ending in the next ${d.soon_days || 31} days`, `Contratos que vencen en los próximos ${d.soon_days || 31} días`)" :footer="null" width="980px">
      <div class="exp-top">
        <a-checkbox :checked="allSel" :indeterminate="sel.length > 0 && !allSel" @change="toggleAll">{{ L('Select all', 'Seleccionar todos') }}</a-checkbox>
        <span class="mut">{{ sel.length }} {{ L('selected', 'seleccionados') }}</span>
        <a-button type="primary" :disabled="!sel.length" @click="openCreate(d.expiring.filter(x => sel.includes(x.employee_id)))">{{ L('Create contract', 'Crear contrato') }}</a-button>
      </div>
      <table class="t">
        <thead><tr><th /><th>{{ L('Employee', 'Empleado') }}</th><th>{{ L('Position', 'Cargo') }}</th><th>Sede</th><th>{{ L('Contract', 'Contrato') }}</th><th>{{ L('Ends', 'Vence') }}</th><th class="r">{{ L('Days', 'Días') }}</th></tr></thead>
        <tbody>
          <tr v-for="x in d.expiring || []" :key="x.employee_id" :class="{ on: sel.includes(x.employee_id) }" @click="toggle(x.employee_id)">
            <td><a-checkbox :checked="sel.includes(x.employee_id)" @click.stop @change="toggle(x.employee_id)" /></td>
            <td class="nm">{{ x.name }}</td><td class="mut">{{ x.position }}</td><td class="mut">{{ x.sede }}</td>
            <td class="mut">{{ x.period }}</td><td>{{ date(x.end) }}</td><td class="r" :class="{ bad: x.days <= 7 }">{{ x.days }}</td>
          </tr>
        </tbody>
      </table>
    </a-modal>

    <HrContractModal :open="createOpen" :people="createPeople" :only="createOnly" @close="createOpen = false" @done="load" />
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import dayjs from 'dayjs';
import HrContractModal from './HrContractModal.vue';
import http from '../lib/http';
import { useFormat } from '../composables/useFormat';
import { useUiStore } from '../stores/ui';

const ui = useUiStore();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (en, s) => (es.value ? s : en);
const { date } = useFormat();
const num = v => Number(v || 0).toLocaleString('en-US');
const money0 = v => Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 0 });
const dm = v => dayjs(v).format('DD-MM');
const MES = computed(() => (es.value ? ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Set', 'Oct', 'Nov', 'Dic'] : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'])).value;
const KIND = {
  expired: ['Expired', 'Vencido'], indefinite_end: ['Indefinite with end', 'Indefinido con término'], below_contract: ['Pay below contract', 'Sueldo menor al contrato'],
  intern: ['Intern', 'Practicante'], no_contract: ['No contract', 'Sin contrato'],
};
const d = ref({});
const k = computed(() => d.value.kpis || {});
const loading = ref(false);
async function load() { loading.value = true; try { d.value = await http.get('hr/board'); } catch (e) { d.value = {}; } finally { loading.value = false; } }
onMounted(load);
const leftTab = ref('alerts');
const expiredPeople = computed(() => (d.value.alerts || []).filter(a => a.kind === 'expired'));
const AREA = { drivers: ['Drivers', 'Conductores', '#1e3a8a'], counters: ['Ticket offices', 'Ventanilla', '#0f766e'], workshop: ['Workshop and fleet', 'Taller y flota', '#b45309'], admin: ['Management and others', 'Gerencia y otros', '#5c2e91'] };
const areaRows = computed(() => {
  const total = Object.values(d.value.areas || {}).reduce((n, a) => n + Number(a.amount || 0), 0) || 1;
  return Object.entries(d.value.areas || {}).map(([key, a]) => ({ key, label: AREA[key][es.value ? 1 : 0], color: AREA[key][2], n: a.n, amount: a.amount, pct: Math.round(a.amount / total * 100) }));
});
const maxWeek = computed(() => Math.max(1, ...(d.value.weeks || []).map(w => w.n)));
const maxHire = computed(() => Math.max(1, ...(d.value.hires_by_month || [])));
const barH = (n, max) => `${Math.max(n ? 6 : 0, Math.round((n / max) * 64))}px`;

const expOpen = ref(false);
const sel = ref([]);
const allSel = computed(() => (d.value.expiring || []).length > 0 && sel.value.length === d.value.expiring.length);
const toggle = id => { sel.value = sel.value.includes(id) ? sel.value.filter(x => x !== id) : [...sel.value, id]; };
const toggleAll = () => { sel.value = allSel.value ? [] : (d.value.expiring || []).map(x => x.employee_id); };

const createOpen = ref(false);
const createPeople = ref([]);
const createOnly = ref(null);
// Renewals offer the two employment models; the intern only the services contract (the user, 2026-12-02).
function openCreate(people, only = ['necesidades_mercado', 'renovacion']) { createPeople.value = people; createOnly.value = only; createOpen.value = true; }
</script>

<style scoped>
.hp { display: flex; flex-direction: column; gap: 10px; }
.cards { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 8px; }
.card { border-radius: 8px; padding: 8px 8px; text-align: center; display: flex; flex-direction: column; gap: 2px; }
.card span { font-size: 12px; font-weight: 600; }
.card b { font-size: 21px; font-variant-numeric: tabular-nums; }
.card small { font-size: 11px; opacity: 0.85; }
.card.click, .cols.click { cursor: pointer; }
.card.click:hover { filter: brightness(0.96); }
.c-navy { background: rgba(30, 58, 138, 0.08); color: #1e3a8a; }
.c-purple { background: rgba(92, 46, 145, 0.08); color: #5c2e91; }
.c-teal { background: rgba(15, 118, 110, 0.09); color: #0f766e; }
.c-blue { background: rgba(37, 99, 235, 0.08); color: #1d4ed8; }
.c-orange { background: rgba(217, 119, 6, 0.1); color: #b45309; }
.c-red { background: rgba(198, 40, 40, 0.08); color: #c62828; }
.c-green { background: rgba(18, 135, 58, 0.09); color: #12873a; }
.grid { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr); gap: 10px; }
.alerts :deep(.ant-card-body) { max-height: calc(100vh - 330px); min-height: 240px; overflow: auto; }
.side { display: flex; flex-direction: column; gap: 10px; }
.t { width: 100%; border-collapse: collapse; font-size: 12px; }
.t th { text-align: left; font-size: 11.5px; opacity: 0.75; padding: 4px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.25); position: sticky; top: 0; background: var(--ant-color-bg-container, #fff); z-index: 1; }
.t td { padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.12); }
.t tbody tr:nth-child(even) { background: rgba(128, 128, 128, 0.04); }
.r { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.nm { white-space: nowrap; font-weight: 600; }
.det { font-size: 11.5px; }
.mut { opacity: 0.65; }
.bad { color: #c62828; font-weight: 700; }
.act { white-space: nowrap; text-align: right; }
.tag { display: inline-block; padding: 1px 7px; border-radius: 10px; font-size: 11px; font-weight: 600; white-space: nowrap; }
.k-expired { background: rgba(198, 40, 40, 0.12); color: #c62828; }
.k-indefinite_end, .k-below_contract { background: rgba(217, 119, 6, 0.13); color: #b45309; }
.k-intern, .k-no_contract { background: rgba(37, 99, 235, 0.1); color: #1d4ed8; }
.k-ok { background: rgba(18, 135, 58, 0.1); color: #12873a; }
.nw { white-space: nowrap; }
/* horizontal bars (area) */
.bar-row { display: grid; grid-template-columns: 130px 1fr 92px; align-items: center; gap: 8px; margin: 5px 0; font-size: 12px; }
.bl small, .bv small { display: block; font-size: 10.5px; opacity: 0.65; }
.bt { height: 12px; border-radius: 6px; background: rgba(128, 128, 128, 0.12); overflow: hidden; }
.bf { display: block; height: 100%; border-radius: 6px; }
.bv { text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; }
/* vertical bars (weeks / months) */
.cols { display: flex; align-items: flex-end; gap: 6px; height: 96px; }
.col { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; }
.cb { width: 70%; border-radius: 4px 4px 0 0; background: #d97706; }
.cb.hot { background: #c62828; }
.cb.green { background: #12873a; }
.cv { font-size: 11px; font-weight: 700; margin-bottom: 2px; }
.cl { font-size: 10.5px; opacity: 0.7; margin-top: 3px; white-space: nowrap; }
.exp-top { display: flex; gap: 12px; align-items: center; margin-bottom: 8px; }
.exp-top .ant-btn { margin-left: auto; }
tr.on td { background: rgba(37, 99, 235, 0.08); }
@media (max-width: 1100px) { .cards { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } .cards { grid-template-columns: 1fr 1fr; } }
</style>
