<template>
  <!-- Información general (2026-12-02): joining date, DNI, position, sede and the salary -- a scale ("Conductor tipo A")
       sets its parts; the real salary = their total (what the boards count as staff cost). The photo is the page's. -->
  <a-spin :spinning="loading">
    <a-form v-if="f" layout="vertical" :disabled="!canEdit" class="gen">
      <div class="g3">
        <template v-if="!embedded">
          <a-form-item :label="L('Joining date', 'Fecha de ingreso')"><a-date-picker v-model:value="f.joining_date" value-format="YYYY-MM-DD" style="width: 100%" /></a-form-item>
          <a-form-item label="DNI"><a-input v-model:value="f.dni" :maxlength="20" /></a-form-item>
        </template>
        <a-form-item :label="L('Position (payroll)', 'Cargo (planilla)')"><a-input v-model:value="f.position_title" /></a-form-item>
        <a-form-item label="Sede"><a-input v-model:value="f.sede" /></a-form-item>
        <a-form-item :label="L('CTS account', 'Cuenta CTS')"><a-input v-model:value="f.cts_bank" /></a-form-item>
        <a-form-item :label="L('Family allowance', 'Asignación familiar')"><a-input-number v-model:value="f.family_allowance" :min="0" :precision="2" style="width: 100%" /></a-form-item>
      </div>
      <h4>{{ L('Salary', 'Sueldo') }}</h4>
      <a-form-item :label="L('Salary scale', 'Tipo de sueldo')">
        <a-select v-model:value="f.salary_scale_id" allow-clear :placeholder="L('Own salary (no scale)', 'Sueldo propio (sin tipo)')" :options="scaleOptions" @change="applyScale" />
      </a-form-item>
      <div class="g4">
        <a-form-item :label="L('Contract salary', 'Sueldo en contrato')"><a-input-number v-model:value="f.salary_contract" :min="0" :precision="2" :disabled="!!f.salary_scale_id" style="width: 100%" /></a-form-item>
        <a-form-item :label="L('Mobility', 'Movilidad')"><a-input-number v-model:value="f.salary_mobility" :min="0" :precision="2" :disabled="!!f.salary_scale_id" style="width: 100%" /></a-form-item>
        <a-form-item :label="L('Work condition', 'Condición de trabajo')"><a-input-number v-model:value="f.salary_condition" :min="0" :precision="2" :disabled="!!f.salary_scale_id" style="width: 100%" /></a-form-item>
        <a-form-item :label="L('Internal bonus', 'Bono interno')"><a-input-number v-model:value="f.salary_bonus" :min="0" :precision="2" :disabled="!!f.salary_scale_id" style="width: 100%" /></a-form-item>
      </div>
      <div class="real">{{ L('Real salary', 'Sueldo real') }}: <b>S/ {{ money(real) }}</b>
        <span v-if="payroll != null && Math.abs(payroll - real) > 0.005" class="diff">· {{ L('the payroll says', 'la planilla dice') }} S/ {{ money(payroll) }}</span></div>
      <a-button v-if="canEdit && !embedded" type="primary" :loading="saving" @click="save">{{ L('Save', 'Guardar') }}</a-button>
    </a-form>
  </a-spin>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { sortByLabel } from '../../lib/filterOptions';
import { useUiStore } from '../../stores/ui';

// embedded (2026-12-02): inside the employee's single "Información general" tab -- the joining date and DNI are in the
// page's own sections there, and the page's Save calls save() (no button of its own).
const props = defineProps({ employeeId: { type: [Number, String], required: true }, embedded: { type: Boolean, default: false } });
const emit = defineEmits(['saved']);
const ui = useUiStore();
const L = (en, es) => (String(ui.locale || 'en').startsWith('es') ? es : en);
const money = v => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const loading = ref(false);
const saving = ref(false);
const f = ref(null);
const scales = ref([]);
const canEdit = ref(false);
const scaleOptions = computed(() => sortByLabel(scales.value.map(s => ({ value: s.id,
  label: `${s.name} — S/ ${money(+s.salary_contract + +s.mobility + +s.work_condition + +s.internal_bonus)} (${money(s.salary_contract)} + ${money(s.mobility)} + ${money(s.work_condition)} + ${money(s.internal_bonus)})` }))));
const real = computed(() => ['salary_contract', 'salary_mobility', 'salary_condition', 'salary_bonus'].reduce((n, k) => n + Number(f.value?.[k] || 0), 0));
function applyScale(id) {
  const s = scales.value.find(x => x.id === id);
  if (!s) return;
  Object.assign(f.value, { salary_contract: +s.salary_contract, salary_mobility: +s.mobility, salary_condition: +s.work_condition, salary_bonus: +s.internal_bonus });
}
const payroll = ref(null);   // basic_salary as stored (the payroll's real salary)
function fill(r) {
  const e = r.employee || {};
  payroll.value = e.basic_salary != null ? +e.basic_salary : null;
  f.value = { joining_date: e.joining_date, dni: e.dni, position_title: e.position_title, sede: e.sede, cts_bank: e.cts_bank,
    family_allowance: e.family_allowance != null ? +e.family_allowance : null, salary_scale_id: e.salary_scale_id || undefined,
    salary_contract: +(e.salary_contract ?? e.basic_salary ?? 0), salary_mobility: +(e.salary_mobility || 0), salary_condition: +(e.salary_condition || 0), salary_bonus: +(e.salary_bonus || 0) };
  scales.value = r.scales || [];
  canEdit.value = !!r.can?.general_edit;
}
async function load() { loading.value = true; try { fill(await http.get(`employees/${props.employeeId}/hr`)); } finally { loading.value = false; } }
async function save() {
  if (!canEdit.value) return true;
  saving.value = true;
  try {
    const body = { ...f.value, salary_scale_id: f.value.salary_scale_id || null };
    if (props.embedded) { delete body.dni; delete body.joining_date; }   // the page's own fields
    fill(await http.put(`employees/${props.employeeId}/hr`, body));
    if (!props.embedded) message.success(L('Saved', 'Guardado'));
    emit('saved');
    return true;
  } catch (e) { message.error(e?.data?.message || L('Could not save.', 'No se pudo guardar.')); return false; } finally { saving.value = false; }
}
defineExpose({ save, reload: load });
onMounted(load);
</script>

<style scoped>
.gen h4 { margin: 6px 0; font-size: 13px; }
.g3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0 12px; }
.g4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0 12px; }
.gen :deep(.ant-form-item) { margin-bottom: 8px; }
.real { margin: 4px 0 10px; font-size: 13px; }
.diff { color: #c62828; font-weight: 600; margin-left: 4px; }
@media (max-width: 768px) { .g3, .g4 { grid-template-columns: 1fr 1fr; } }
</style>
