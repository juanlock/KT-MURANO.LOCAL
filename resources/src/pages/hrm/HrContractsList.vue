<template>
  <!-- RRHH -> Contratos de empleados (user, 2026-12-07: "porque no se muestra ningun contrato"): every contract of
       employee_contracts with its state today; replaces the old screen of the empty "contracts" table. -->
  <div class="page hrc">
    <div class="hrc-tiles">
      <button v-for="s in STATES" :key="s.key" type="button" class="hrc-tile" :class="[s.key, { on: status === s.key }]" @click="pickStatus(s.key)">
        <b>{{ counts[s.key] || 0 }}</b><span>{{ tr(...s.label) }}</span>
      </button>
      <span class="hrc-grow" />
      <PermLink v-if="canTemplates" to="/hrm/contract-templates" permission="hr_contracts">
        <a-button><FileTextOutlined /> {{ tr('Contract templates', 'Plantillas de contratos') }}</a-button>
      </PermLink>
    </div>

    <DataTable :crud="crud" :columns="columns" table-key="hr-contracts" :row-click="r => view(r)" :selected-key="viewing?.id ?? null">
      <template #filters>
        <a-select v-model:value="status" style="width: 150px" :options="statusOptions" @change="reload" />
        <a-select v-model:value="modality" style="width: 170px" :options="modalityOptions" @change="reload" />
        <PresetRangeFilter v-model:value="range" allow-all @change="reload" />
      </template>
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'name'">
          <a @click="view(record)">{{ record.name }}</a>
        </template>
        <template v-else-if="column.key === 'modality'">{{ modalities[record.modality] || record.modality }}</template>
        <template v-else-if="column.key === 'start_date'">{{ date(record.start_date) }}</template>
        <template v-else-if="column.key === 'end_date'">{{ record.end_date ? date(record.end_date) : tr('Indefinite', 'Indefinido') }}</template>
        <template v-else-if="column.key === 'salary_contract'"><span class="num">{{ money(record.salary_contract) }}</span></template>
        <template v-else-if="column.key === 'real_salary'"><span class="num">{{ money(record.real_salary) }}</span></template>
        <template v-else-if="column.key === 'status'">
          <span class="hrc-st" :class="record.status"><i />{{ stateLabel(record.status) }}<template v-if="record.status === 'expiring'"> · {{ record.days_left }} {{ tr('d', 'd') }}</template></span>
        </template>
        <template v-else-if="column.key === 'signed'">
          <a v-if="record.signed" @click="view(record, 'signed')"><PaperClipOutlined /> {{ tr('Signed', 'Firmado') }}</a>
          <span v-else class="muted">—</span>
        </template>
        <template v-else-if="column.key === 'actions'">
          <a-tooltip :title="tr('Print', 'Imprimir')"><a-button type="text" size="small" @click="print(record)"><PrinterOutlined /></a-button></a-tooltip>
          <!-- "Contratos" (user, 2026-12-07): the person's Contratos tab. -->
          <PermLink :to="`/hrm/employees/${record.employee_id}/details?tab=contracts`" permission="view_employee">
            <a-tooltip :title="tr('Contracts', 'Contratos')"><a-button type="text" size="small"><SolutionOutlined /></a-button></a-tooltip>
          </PermLink>
        </template>
      </template>
    </DataTable>

    <!-- A click on a contract (user, 2026-12-07: "que te muestre un modal con el contrato, hecho por el sistema o el
         subido; no te debe enviar al listado de contratos de esa persona"). -->
    <HrContractViewer :contract="viewing" :initial="viewInitial" @close="viewing = null" />
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { message } from 'ant-design-vue';
import { FileTextOutlined, PrinterOutlined, PaperClipOutlined, SolutionOutlined } from '@ant-design/icons-vue';
import DataTable from '../../components/DataTable.vue';
import PresetRangeFilter from '../../components/PresetRangeFilter.vue';
import PermLink from '../../components/PermLink.vue';
import HrContractViewer from '../../components/HrContractViewer.vue';
import { useCrudTable } from '../../composables/useCrudTable';
import { useListState } from '../../composables/useListState';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { useSystemContext } from '../../lib/systemContext';
import { useTr } from '../../lib/useTr';
import { printHtml } from '../../lib/hrPrint';
import { useAuthStore } from '../../stores/auth';
import http from '../../lib/http';

const tr = useTr();
useBarTitle(() => tr('Employee contracts', 'Contratos de empleados'));
const auth = useAuthStore();
const { isSystem } = useSystemContext();
const { date, money } = useFormat();
const canTemplates = computed(() => auth.can('hr_contracts'));

const STATES = [
  { key: 'active', label: ['In force', 'Vigentes'] },
  { key: 'expiring', label: ['Ending soon', 'Por vencer'] },
  { key: 'expired', label: ['Expired, not renewed', 'Vencidos sin renovar'] },
  { key: 'renewed', label: ['Renewed (history)', 'Renovados (historial)'] },
  { key: 'future', label: ['Starting later', 'Por iniciar'] },
];
const stateLabel = s => { const x = STATES.find(o => o.key === s); return x ? tr(...x.label) : s; };

const status = ref('all');
const modality = ref('all');
const range = ref([]);
const crud = useCrudTable('hr/contracts-list', {
  rowsKey: 'contracts', sortField: 'end_date', limit: 50,
  params: () => ({ status: status.value === 'all' ? undefined : status.value, modality: modality.value === 'all' ? undefined : modality.value,
    from: range.value?.[0], to: range.value?.[1] }),
});
useListState('hr-contracts', { status, modality, range }, crud);
const reload = () => crud.reload();
const pickStatus = k => { status.value = status.value === k ? 'all' : k; reload(); };

const counts = computed(() => crud.payload.value?.counts || {});
const modalities = computed(() => crud.payload.value?.modalities || {});
const statusOptions = computed(() => [{ value: 'all', label: tr('Every state', 'Todos los estados') }, ...STATES.map(s => ({ value: s.key, label: tr(...s.label) }))]);
const modalityOptions = computed(() => [{ value: 'all', label: tr('Every type', 'Todas las modalidades') },
  ...Object.entries(modalities.value).map(([value, label]) => ({ value, label }))]);

const columns = computed(() => [
  ...(isSystem.value ? [{ title: tr('Company', 'Compañía'), key: 'company_name', dataIndex: 'company_name', sorter: true, width: 140, ellipsis: true }] : []),
  { title: tr('Employee', 'Empleado'), key: 'name', dataIndex: 'name', sorter: true, ellipsis: true, width: 230 },
  { title: 'DNI', key: 'dni', dataIndex: 'dni', sorter: true, width: 95 },
  { title: tr('Position', 'Cargo'), key: 'position_title', dataIndex: 'position_title', sorter: true, ellipsis: true, width: 190 },
  { title: tr('Site', 'Sede'), key: 'sede', dataIndex: 'sede', sorter: true, ellipsis: true, width: 120 },
  { title: tr('Type', 'Modalidad'), key: 'modality', dataIndex: 'modality', sorter: true, width: 130, ellipsis: true },
  { title: tr('Start', 'Inicio'), key: 'start_date', dataIndex: 'start_date', sorter: true, width: 100 },
  { title: tr('End', 'Fin'), key: 'end_date', dataIndex: 'end_date', sorter: true, width: 100 },
  { title: tr('Period', 'Periodo'), key: 'period_label', dataIndex: 'period_label', width: 90, ellipsis: true },
  { title: tr('Contract salary', 'Sueldo contrato'), key: 'salary_contract', dataIndex: 'salary_contract', sorter: true, align: 'right', width: 120 },
  { title: tr('Real salary', 'Sueldo real'), key: 'real_salary', dataIndex: 'real_salary', sorter: true, align: 'right', width: 110 },
  { title: tr('State', 'Estado'), key: 'status', dataIndex: 'status', width: 170 },
  { title: tr('Signed', 'Firmado'), key: 'signed', dataIndex: 'signed', width: 95 },
  { title: '', key: 'actions', width: 80 },
]);

// The contract's modal (components/HrContractViewer.vue): the signed one when there is one, else the system's.
const viewing = ref(null);
const viewInitial = ref('');
function view(r, mode) { viewInitial.value = mode || ''; viewing.value = r; }

async function print(r) {
  try {
    const res = await http.post('hr/contracts/print', { contract_ids: [r.id] });
    if (!printHtml(res.html)) message.warning(tr('Allow pop-ups to print.', 'Permita las ventanas emergentes para imprimir.'));
  } catch (e) { message.error(e?.data?.message || tr('Could not print.', 'No se pudo imprimir.')); }
}
</script>

<style scoped>
.hrc-tiles { display: flex; gap: 8px; align-items: center; margin-bottom: 10px; flex-wrap: wrap; }
.hrc-grow { flex: 1; }
.hrc-tile { display: flex; flex-direction: column; align-items: center; min-width: 120px; padding: 6px 12px; border-radius: 8px; border: 1px solid transparent; cursor: pointer; background: #f1f5f9; }
.hrc-tile b { font-size: 20px; line-height: 1.2; }
.hrc-tile span { font-size: 12px; }
.hrc-tile.active { background: #e8f5e9; color: #1b5e20; }
.hrc-tile.expiring { background: #fff4e0; color: #8a4b00; }
.hrc-tile.expired { background: #fdecec; color: #9b1c1c; }
.hrc-tile.renewed { background: #eef2f7; color: #475569; }
.hrc-tile.future { background: #e8f0fe; color: #1e3a8a; }
.hrc-tile.on { border-color: currentColor; }
.hrc-st { display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; }
.hrc-st i { width: 8px; height: 8px; border-radius: 50%; background: #94a3b8; }
.hrc-st.active i { background: #2e7d32; }
.hrc-st.expiring i { background: #ef8f00; }
.hrc-st.expired i { background: #d32f2f; }
.hrc-st.future i { background: #3b6fd8; }
.num { font-variant-numeric: tabular-nums; }
.muted { opacity: 0.45; }
</style>
