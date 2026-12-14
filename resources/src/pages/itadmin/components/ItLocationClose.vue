<template>
  <!-- "Where does everything go?" before a location is switched off or deleted (HTD-IT's office-close dialog, 2026-12-14). -->
  <a-modal :open="open" :width="720" :title="title" :ok-text="mode === 'delete' ? L('Delete location', 'Eliminar ubicación') : L('Switch off', 'Apagar')"
    :ok-button-props="{ danger: mode === 'delete', disabled: loading }" :cancel-text="L('Cancel', 'Cancelar')" :confirm-loading="saving" @ok="apply" @cancel="emit('close', false)">
    <a-spin :spinning="loading">
      <p v-if="!sections.length && !loading" class="lc-help">{{ L('Nothing is linked to this location.', 'No hay nada vinculado a esta ubicación.') }}</p>
      <template v-else>
        <p class="lc-help">{{ mode === 'delete'
          ? L('The location disappears: every record (active or not) must go to another location. Its rooms, floor maps, scans and monitoring are deleted with it.',
              'La ubicación desaparece: cada registro (activo o no) debe pasar a otra ubicación. Sus salas, planos, escaneos y monitoreo se eliminan con ella.')
          : L('Only active records are asked about: move them, keep them with the switched-off location (as history) or deactivate them.',
              'Solo se preguntan los registros activos: muévelos, déjalos con la ubicación apagada (como historial) o desactívalos.') }}</p>
        <table class="lc-tbl">
          <tr v-for="s in sections" :key="s.key">
            <td class="lc-what"><b>{{ s.label }}</b> <span class="lc-n">{{ s.count }}</span>
              <div class="lc-sample">{{ s.sample.join(' · ') }}{{ s.count > s.sample.length ? ' …' : '' }}</div></td>
            <td class="lc-to"><a-select v-model:value="choice[s.key]" style="width: 100%" :options="optsOf(s)" :placeholder="L('Where do they go?', '¿A dónde van?')" /></td>
          </tr>
        </table>
        <p v-if="!targets.length" class="lc-warn">{{ L('There is no other active location to move them to.', 'No hay otra ubicación activa a donde moverlos.') }}</p>
      </template>
    </a-spin>
  </a-modal>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { message } from 'ant-design-vue';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';
import { sortByLabel } from '../../../lib/filterOptions';

const props = defineProps({ open: Boolean, locationId: { type: Number, default: null }, mode: { type: String, default: 'off' } });
const emit = defineEmits(['close']);
const L = useTr();
const loading = ref(false), saving = ref(false), name = ref(''), sections = ref([]), targets = ref([]);
const choice = reactive({});
const title = computed(() => (props.mode === 'delete' ? L(`Delete ${name.value}: where does everything go?`, `Eliminar ${name.value}: ¿a dónde va todo?`)
  : L(`Switch off ${name.value}: where does everything go?`, `Apagar ${name.value}: ¿a dónde va todo?`)));
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };

const optsOf = s => [
  ...(s.can_keep ? [{ value: 'keep', label: L('Keep (with the switched-off location)', 'Dejar (con la ubicación apagada)') }] : []),
  ...(s.can_off ? [{ value: 'off', label: L('Deactivate', 'Desactivar') }] : []),
  ...sortByLabel(targets.value.map(t => ({ value: String(t.id), label: L('Move to ', 'Mover a ') + t.name }))),
];

watch(() => props.open, async on => {
  if (!on) return;
  Object.keys(choice).forEach(k => delete choice[k]);
  sections.value = []; loading.value = true;
  try {
    const r = await http.get(`itadmin/locations/${props.locationId}/close`, { params: { mode: props.mode } });
    name.value = r.location; sections.value = r.sections; targets.value = r.targets;
  } catch (e) { message.error(errorOf(e)); emit('close', false); } finally { loading.value = false; }
});

async function apply() {
  saving.value = true;
  try {
    const r = await http.post(`itadmin/locations/${props.locationId}/close`, { mode: props.mode, choice: { ...choice } });
    message.success({ content: (r.log || []).join(' · '), duration: 6 });
    emit('close', true);
  } catch (e) { message.error(errorOf(e)); } finally { saving.value = false; }
}
</script>

<style scoped>
.lc-help { color: #64748b; font-size: 12.5px; }
.lc-tbl { width: 100%; border-collapse: collapse; }
.lc-tbl td { padding: 6px 4px; border-bottom: 1px solid #eef0f3; vertical-align: top; }
.lc-what { width: 55%; }
.lc-n { display: inline-block; min-width: 20px; padding: 0 6px; border-radius: 999px; background: #dbeafe; color: #1e40af; font-size: 11.5px; text-align: center; }
.lc-sample { color: #64748b; font-size: 11.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 360px; }
.lc-warn { color: #d13438; margin-top: 8px; }
</style>
