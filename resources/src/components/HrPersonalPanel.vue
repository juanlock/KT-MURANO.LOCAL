<template>
  <!-- Tablero "Personal" (2026-12-02, Mayte's November payroll): who works, what the payroll costs, the contracts to look at now
       (alerts) and the ones about to end (a card that opens the list, select and "Crear contrato"). -->
  <div class="hp">
    <a-spin :spinning="loading">
      <div class="cards">
        <div class="card c-navy"><span>{{ L('People', 'Personas') }}</span><b>{{ num(d.cards?.people) }}</b><small>{{ num(d.cards?.drivers) }} {{ L('drivers', 'conductores') }}</small></div>
        <div class="card c-purple"><span>{{ L('Monthly payroll', 'Planilla del mes') }}</span><b>S/ {{ money(d.cards?.payroll) }}</b><small>+ S/ {{ money(d.cards?.family_allowance) }} {{ L('family allowance', 'asig. familiar') }}</small></div>
        <div class="card c-orange click" @click="expOpen = true"><span>{{ L(`End in ${d.soon_days || 31} days`, `Vencen en ${d.soon_days || 31} días`) }}</span><b>{{ num(d.cards?.expiring) }}</b><small>{{ L('click: list and create contracts', 'clic: lista y crear contratos') }}</small></div>
        <div class="card c-red"><span>{{ L('Expired, not renewed', 'Vencidos sin renovar') }}</span><b>{{ num(d.cards?.expired) }}</b><small>{{ num(d.cards?.alerts) }} {{ L('alerts in total', 'alertas en total') }}</small></div>
      </div>

      <div class="grid">
        <a-card size="small" :title="L('Alerts', 'Alertas')" class="alerts">
          <template #extra><a-button v-if="expiredPeople.length" size="small" type="primary" danger @click="openCreate(expiredPeople)">{{ L('Renew the expired ones', 'Renovar los vencidos') }}</a-button></template>
          <table class="t">
            <thead><tr><th>{{ L('Alert', 'Alerta') }}</th><th>{{ L('Employee', 'Empleado') }}</th><th>{{ L('Position', 'Cargo') }}</th><th>{{ L('Detail', 'Detalle') }}</th><th /></tr></thead>
            <tbody>
              <tr v-for="(a, i) in d.alerts || []" :key="i">
                <td><span class="tag" :class="'k-' + a.kind">{{ KIND[a.kind]?.[es ? 1 : 0] }}</span></td>
                <td class="nm"><PermLink :to="`/hrm/employees/${a.employee_id}/details?tab=contracts`" permission="view_employee">{{ a.name }}</PermLink></td>
                <td class="mut">{{ a.position }}</td>
                <td>{{ a.detail }}</td>
                <td class="act">
                  <a-button v-if="a.kind === 'expired'" size="small" @click="openCreate([a])">{{ L('Renew', 'Renovar') }}</a-button>
                  <a-button v-else-if="a.kind === 'intern'" size="small" @click="openCreate([a], ['locacion_servicios'])">{{ L('Print services contract', 'Imprimir contrato de servicios') }}</a-button>
                </td>
              </tr>
              <tr v-if="!(d.alerts || []).length"><td colspan="5" class="mut">{{ L('No alerts.', 'Sin alertas.') }}</td></tr>
            </tbody>
          </table>
        </a-card>

        <a-card size="small" :title="L('Payroll by position', 'Planilla por cargo')" class="pos">
          <table class="t">
            <thead><tr><th>{{ L('Position', 'Cargo') }}</th><th class="r">{{ L('People', 'Pers.') }}</th><th class="r">S/</th></tr></thead>
            <tbody>
              <tr v-for="p in d.positions || []" :key="p.position"><td>{{ p.position }}</td><td class="r">{{ p.n }}</td><td class="r">{{ money0(p.amount) }}</td></tr>
            </tbody>
          </table>
        </a-card>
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
        <thead><tr><th /><th>{{ L('Employee', 'Empleado') }}</th><th>{{ L('Position', 'Cargo') }}</th><th>Sede</th><th>{{ L('Contract', 'Contrato') }}</th><th>{{ L('Ends', 'Vence') }}</th><th class="r">{{ L('Days', 'Días') }}</th><th class="r">S/</th></tr></thead>
        <tbody>
          <tr v-for="x in d.expiring || []" :key="x.employee_id" :class="{ on: sel.includes(x.employee_id) }" @click="toggle(x.employee_id)">
            <td><a-checkbox :checked="sel.includes(x.employee_id)" @click.stop @change="toggle(x.employee_id)" /></td>
            <td class="nm">{{ x.name }}</td><td class="mut">{{ x.position }}</td><td class="mut">{{ x.sede }}</td>
            <td class="mut">{{ x.period }}</td><td>{{ date(x.end) }}</td><td class="r" :class="{ bad: x.days <= 7 }">{{ x.days }}</td><td class="r">{{ money0(x.salary) }}</td>
          </tr>
        </tbody>
      </table>
    </a-modal>

    <HrContractModal :open="createOpen" :people="createPeople" :only="createOnly" @close="createOpen = false" @done="load" />
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import HrContractModal from './HrContractModal.vue';
import http from '../lib/http';
import { useFormat } from '../composables/useFormat';
import { useUiStore } from '../stores/ui';

const ui = useUiStore();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (en, s) => (es.value ? s : en);
const { date } = useFormat();
const num = v => Number(v || 0).toLocaleString('en-US');
const money = v => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const money0 = v => Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 0 });
const KIND = {
  expired: ['Expired', 'Vencido'], indefinite_end: ['Indefinite with end', 'Indefinido con término'], below_contract: ['Pay below contract', 'Sueldo menor al contrato'],
  intern: ['Intern', 'Practicante'], no_contract: ['No contract', 'Sin contrato'],
};
const d = ref({});
const loading = ref(false);
async function load() { loading.value = true; try { d.value = await http.get('hr/board'); } catch (e) { d.value = {}; } finally { loading.value = false; } }
onMounted(load);
const expiredPeople = computed(() => (d.value.alerts || []).filter(a => a.kind === 'expired'));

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
.cards { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
.card { border-radius: 8px; padding: 8px 10px; text-align: center; display: flex; flex-direction: column; gap: 2px; }
.card span { font-size: 12px; font-weight: 600; }
.card b { font-size: 21px; font-variant-numeric: tabular-nums; }
.card small { font-size: 11.5px; opacity: 0.8; }
.card.click { cursor: pointer; }
.card.click:hover { filter: brightness(0.96); }
.c-navy { background: rgba(30, 58, 138, 0.08); color: #1e3a8a; }
.c-purple { background: rgba(92, 46, 145, 0.08); color: #5c2e91; }
.c-orange { background: rgba(217, 119, 6, 0.1); color: #b45309; }
.c-red { background: rgba(198, 40, 40, 0.08); color: #c62828; }
.grid { display: grid; grid-template-columns: minmax(0, 2.2fr) minmax(0, 1fr); gap: 10px; }
/* The board fits one screen (user's rule): each table scrolls inside its card. */
.grid :deep(.ant-card-body) { max-height: calc(100vh - 330px); min-height: 240px; overflow: auto; }
.t thead th { position: sticky; top: 0; background: var(--ant-color-bg-container, #fff); z-index: 1; }
.t { width: 100%; border-collapse: collapse; font-size: 12px; }
.t th { text-align: left; font-size: 11.5px; opacity: 0.75; padding: 4px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.25); }
.t td { padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.12); }
.t tbody tr:nth-child(even) { background: rgba(128, 128, 128, 0.04); }
.r { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.nm { white-space: nowrap; font-weight: 600; }
.mut { opacity: 0.65; }
.bad { color: #c62828; font-weight: 700; }
.act { white-space: nowrap; text-align: right; }
.tag { display: inline-block; padding: 1px 7px; border-radius: 10px; font-size: 11px; font-weight: 600; white-space: nowrap; }
.k-expired { background: rgba(198, 40, 40, 0.12); color: #c62828; }
.k-indefinite_end, .k-below_contract { background: rgba(217, 119, 6, 0.13); color: #b45309; }
.k-intern, .k-no_contract { background: rgba(37, 99, 235, 0.1); color: #1d4ed8; }
.exp-top { display: flex; gap: 12px; align-items: center; margin-bottom: 8px; }
.exp-top .ant-btn { margin-left: auto; }
tr.on td { background: rgba(37, 99, 235, 0.08); }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } .cards { grid-template-columns: 1fr 1fr; } }
</style>
