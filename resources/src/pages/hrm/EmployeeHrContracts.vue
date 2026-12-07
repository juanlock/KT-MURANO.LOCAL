<template>
  <!-- Contratos (2026-12-02): every contract of the person (the year rebuilt from the November payroll), print one with a
       model, upload the signed one, add one by hand or create the next one. -->
  <a-spin :spinning="loading">
    <div class="top">
      <a-button v-if="canEdit" type="primary" size="small" @click="createOpen = true"><PlusOutlined /> {{ L('Create contract', 'Crear contrato') }}</a-button>
      <a-button v-if="canEdit" size="small" @click="manualOpen = true">{{ L('Add one by hand', 'Agregar a mano') }}</a-button>
      <span class="mut">{{ L('Contracts rebuilt from the November payroll are marked; same position and salary.', 'Los contratos reconstruidos de la planilla de noviembre están marcados; mismo cargo y sueldo.') }}</span>
    </div>
    <table class="t">
      <thead><tr><th>{{ L('From', 'Desde') }}</th><th>{{ L('To', 'Hasta') }}</th><th>{{ L('Period', 'Periodo') }}</th><th>{{ L('Modality', 'Modalidad') }}</th>
        <th>{{ L('Position', 'Cargo') }}</th><th class="r">{{ L('Real salary', 'Sueldo real') }}</th><th>{{ L('Origin', 'Origen') }}</th><th>{{ L('Signed', 'Firmado') }}</th><th /></tr></thead>
      <tbody>
        <tr v-for="c in contracts" :key="c.id" class="row" :class="{ cur: isCurrent(c), past: c.end_date && c.end_date < today }" @click="onRow($event, c)">
          <td>{{ date(c.start_date) }}</td><td>{{ c.end_date ? date(c.end_date) : L('indefinite', 'indefinido') }}</td>
          <td class="mut">{{ c.period_label }}</td><td>{{ MOD[c.modality]?.[es ? 1 : 0] || c.modality }}</td>
          <td class="mut">{{ c.position_title }}</td><td class="r">{{ money(c.real_salary) }}</td>
          <td><span class="src" :class="c.source">{{ SRC[c.source]?.[es ? 1 : 0] || c.source }}</span></td>
          <td>
            <a v-if="c.signed_file" @click.stop="view(c, 'signed')"><PaperClipOutlined /> {{ c.signed_name || L('file', 'archivo') }}</a>
            <a-upload v-else-if="canEdit" :show-upload-list="false" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" :before-upload="file => upload(c, file)">
              <a-button size="small" type="link" :loading="busy === c.id"><UploadOutlined /> {{ L('Upload signed', 'Subir firmado') }}</a-button>
            </a-upload>
          </td>
          <td class="act">
            <a-tooltip :title="L('View contract', 'Ver contrato')"><a-button size="small" @click.stop="view(c)"><EyeOutlined /></a-button></a-tooltip>
            <a-dropdown>
              <a-button size="small"><PrinterOutlined /></a-button>
              <template #overlay><a-menu @click="({ key }) => print(c, key)"><a-menu-item v-for="t in templates" :key="t.key">{{ L('Print', 'Imprimir') }}: {{ t.name }}</a-menu-item></a-menu></template>
            </a-dropdown>
            <a-popconfirm v-if="canEdit" :title="L('Remove this contract?', '¿Quitar este contrato?')" @confirm="remove(c)"><a-button size="small" type="text" danger><DeleteOutlined /></a-button></a-popconfirm>
          </td>
        </tr>
        <tr v-if="!contracts.length"><td colspan="9" class="mut">{{ L('No contracts yet.', 'Aún sin contratos.') }}</td></tr>
      </tbody>
    </table>

    <a-modal v-model:open="manualOpen" :title="L('Add a contract', 'Agregar contrato')" :confirm-loading="busy === 'manual'" @ok="addManual">
      <a-form layout="vertical">
        <a-form-item :label="L('Modality', 'Modalidad')"><a-select v-model:value="m.modality" :options="Object.entries(MOD).map(([v, l]) => ({ value: v, label: l[es ? 1 : 0] }))" /></a-form-item>
        <a-form-item :label="L('From', 'Desde')"><a-date-picker v-model:value="m.start_date" value-format="YYYY-MM-DD" style="width: 100%" /></a-form-item>
        <a-form-item :label="L('To (empty = indefinite)', 'Hasta (vacío = indefinido)')"><a-date-picker v-model:value="m.end_date" value-format="YYYY-MM-DD" style="width: 100%" /></a-form-item>
        <a-form-item :label="L('Notes', 'Notas')"><a-input v-model:value="m.notes" /></a-form-item>
      </a-form>
    </a-modal>
    <!-- A click on a contract or the eye (user, 2026-12-07): the contract in a modal, the system's or the signed one. -->
    <HrContractViewer :contract="viewing" :initial="viewInitial" @close="viewing = null" />
    <HrContractModal :open="createOpen" :people="[{ employee_id: +employeeId, name: name }]" @close="createOpen = false" @done="load" />
  </a-spin>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import dayjs from 'dayjs';
import { message } from 'ant-design-vue';
import { PlusOutlined, UploadOutlined, PrinterOutlined, DeleteOutlined, PaperClipOutlined, EyeOutlined } from '@ant-design/icons-vue';
import HrContractModal from '../../components/HrContractModal.vue';
import HrContractViewer from '../../components/HrContractViewer.vue';
import http from '../../lib/http';
import { printHtml } from '../../lib/hrPrint';
import { useFormat } from '../../composables/useFormat';
import { useUiStore } from '../../stores/ui';

const props = defineProps({ employeeId: { type: [Number, String], required: true }, name: { type: String, default: '' } });
const ui = useUiStore();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (en, s) => (es.value ? s : en);
const { date } = useFormat();
const money = v => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const today = dayjs().format('YYYY-MM-DD');
const MOD = { fixed: ['Fixed term', 'Plazo fijo'], indefinite: ['Indefinite', 'Indefinido'], services: ['Services (civil)', 'Locación de servicios'], internship: ['Internship', 'Prácticas'] };
const SRC = { planilla: ['November payroll', 'Planilla nov.'], rebuilt: ['Rebuilt', 'Reconstruido'], manual: ['Murano', 'Murano'] };
const loading = ref(false);
const busy = ref(null);
const contracts = ref([]);
const templates = ref([]);
const canEdit = ref(false);
const isCurrent = c => c.start_date <= today && (!c.end_date || c.end_date >= today);
async function load() {
  loading.value = true;
  try { const r = await http.get(`employees/${props.employeeId}/hr`); contracts.value = r.contracts || []; templates.value = r.templates || []; canEdit.value = !!r.can?.contracts_edit; }
  finally { loading.value = false; }
}
onMounted(load);
const viewing = ref(null);
const viewInitial = ref('');
function view(c, mode) { viewInitial.value = mode || ''; viewing.value = { ...c, signed: !!c.signed_file, name: props.name }; }
// a click on the row opens the contract, except on its own buttons / links / upload
function onRow(e, c) { if (!e.target.closest('a, button, .ant-upload, .ant-dropdown-trigger')) view(c); }
async function print(c, key) {
  try { const r = await http.post('hr/contracts/print', { contract_ids: [c.id], template_key: key }); if (!printHtml(r.html)) message.warning(L('Allow pop-ups to print.', 'Permita las ventanas emergentes para imprimir.')); }
  catch (e) { message.error(e?.data?.message || L('Could not print.', 'No se pudo imprimir.')); }
}
async function upload(c, file) {
  busy.value = c.id;
  try { const fd = new FormData(); fd.append('file', file); await http.postForm(`hr/contracts/${c.id}/file`, fd); message.success(L('Signed contract uploaded', 'Contrato firmado subido')); await load(); }
  catch (e) { message.error(e?.data?.message || L('Could not upload it.', 'No se pudo subir.')); } finally { busy.value = null; }
  return false;
}
async function download(c) { try { await http.download(`hr/contracts/${c.id}/file`, c.signed_name || 'contrato'); } catch (e) { message.error(L('Could not download it.', 'No se pudo descargar.')); } }
async function remove(c) { try { await http.delete(`hr/contracts/${c.id}`); await load(); } catch (e) { message.error(e?.data?.message || L('Could not remove it.', 'No se pudo quitar.')); } }
const manualOpen = ref(false);
const createOpen = ref(false);
const m = reactive({ modality: 'fixed', start_date: today, end_date: null, notes: '' });
async function addManual() {
  busy.value = 'manual';
  try { const r = await http.post(`employees/${props.employeeId}/contracts`, { ...m }); contracts.value = r.contracts || []; manualOpen.value = false; }
  catch (e) { message.error(e?.data?.message || L('Could not save.', 'No se pudo guardar.')); } finally { busy.value = null; }
}
</script>

<style scoped>
.top { display: flex; gap: 8px; align-items: center; margin-bottom: 8px; flex-wrap: wrap; }
.mut { opacity: 0.65; font-size: 11.5px; }
.t { width: 100%; border-collapse: collapse; font-size: 12px; }
.t th { text-align: left; font-size: 11.5px; opacity: 0.75; padding: 4px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.25); }
.t td { padding: 3px 6px; border-bottom: 1px solid rgba(128, 128, 128, 0.12); white-space: nowrap; }
.t tr.row { cursor: pointer; }
.t tr.row:hover td { background: rgba(22, 119, 255, 0.06); }
.r { text-align: right; font-variant-numeric: tabular-nums; }
tr.cur td { background: rgba(18, 135, 58, 0.08); font-weight: 600; }
tr.past td { opacity: 0.8; }
.src { font-size: 11px; padding: 1px 6px; border-radius: 8px; background: rgba(128, 128, 128, 0.12); }
.src.planilla { background: rgba(37, 99, 235, 0.1); color: #1d4ed8; }
.src.rebuilt { background: rgba(217, 119, 6, 0.12); color: #b45309; }
.act { text-align: right; }
</style>
