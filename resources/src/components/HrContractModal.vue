<template>
  <!-- "Crear contrato" (2026-12-02): pick a model and the length, then the selected employees' contracts are created and printed. -->
  <a-modal :open="open" :title="L('Create contract', 'Crear contrato')" :ok-text="L('Create and print', 'Crear e imprimir')" :cancel-text="L('Cancel', 'Cancelar')"
    :confirm-loading="busy" width="560px" @ok="go" @cancel="$emit('close')">
    <div class="who">{{ L(`${people.length} employee(s)`, `${people.length} empleado(s)`) }}: <b>{{ people.slice(0, 6).map(p => p.name).join(', ') }}</b><span v-if="people.length > 6"> … (+{{ people.length - 6 }})</span></div>
    <h4>{{ L('Contract model', 'Plantilla del contrato') }}</h4>
    <a-radio-group v-model:value="tpl" class="tpls">
      <a-radio v-for="t in shown" :key="t.key" :value="t.key">{{ t.name }}</a-radio>
    </a-radio-group>
    <h4>{{ L('Length', 'Duración') }}</h4>
    <a-segmented v-model:value="months" :options="[1, 2, 3, 6, 12].map(m => ({ value: m, label: m === 1 ? L('1 month', '1 mes') : L(`${m} months`, `${m} meses`) }))" />
    <p class="hint">{{ L('Each new contract starts the day after the current one ends, with today\'s position, sede and salary. The models are to be reviewed by the company\'s labour adviser.', 'Cada contrato nuevo empieza al día siguiente de que termina el actual, con el cargo, la sede y el sueldo de hoy. Las plantillas deben ser revisadas por el asesor laboral de la empresa.') }}</p>
  </a-modal>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { message } from 'ant-design-vue';
import http from '../lib/http';
import { printHtml } from '../lib/hrPrint';
import { useUiStore } from '../stores/ui';

const props = defineProps({ open: Boolean, people: { type: Array, default: () => [] }, only: { type: Array, default: null }, defaultMonths: { type: Number, default: 3 } });
const emit = defineEmits(['close', 'done']);
const ui = useUiStore();
const L = (en, es) => (String(ui.locale || 'en').startsWith('es') ? es : en);
const templates = ref([]);
const tpl = ref(null);
const months = ref(3);
const busy = ref(false);
const shown = computed(() => (props.only ? templates.value.filter(t => props.only.includes(t.key)) : templates.value));
watch(() => props.open, async o => {
  if (!o) return;
  months.value = props.defaultMonths || 3;
  if (!templates.value.length) templates.value = await http.get('hr/contract-templates');
  tpl.value = shown.value[0]?.key || null;
});
async function go() {
  if (!tpl.value) { message.warning(L('Pick a model.', 'Elija una plantilla.')); return; }
  busy.value = true;
  try {
    const r = await http.post('hr/contracts/create', { employee_ids: props.people.map(p => p.employee_id), template_key: tpl.value, months: months.value });
    if (!printHtml(r.html)) message.warning(L('Allow pop-ups to print.', 'Permita las ventanas emergentes para imprimir.'));
    message.success(L(`${r.ids.length} contract(s) created`, `${r.ids.length} contrato(s) creado(s)`));
    emit('done');
    emit('close');
  } catch (e) { message.error(e?.data?.message || L('Could not create them.', 'No se pudieron crear.')); } finally { busy.value = false; }
}
</script>

<style scoped>
.who { font-size: 12.5px; margin-bottom: 8px; }
h4 { margin: 10px 0 4px; font-size: 13px; }
.tpls { display: flex; flex-direction: column; gap: 4px; }
.hint { margin-top: 10px; font-size: 11.5px; opacity: 0.7; }
</style>
