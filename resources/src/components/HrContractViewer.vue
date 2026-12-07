<template>
  <!-- One RRHH contract in a modal (user, 2026-12-07: "al darle click a uno debe mostrarse su contrato"): the signed
       (uploaded) file when there is one, else the one the system prints; both when both exist. Used by HRM -> Contratos de
       empleados and the employee's Contratos tab. contract = { id, name?, position_title, start_date, end_date, signed }. -->
  <a-modal :open="!!contract" :width="900" :footer="null" destroy-on-close @cancel="$emit('close')">
    <template #title>
      <span>{{ contract?.name || tr('Contract', 'Contrato') }}</span>
      <span class="hcv-sub"> · {{ contract?.position_title || '—' }} · {{ contract ? date(contract.start_date) : '' }} – {{ contract?.end_date ? date(contract.end_date) : tr('Indefinite', 'Indefinido') }}</span>
    </template>
    <div class="hcv-bar">
      <a-segmented v-model:value="mode" :options="options" @change="load" />
      <span class="hcv-grow" />
      <a-button v-if="mode === 'system'" size="small" @click="print"><PrinterOutlined /> {{ tr('Print', 'Imprimir') }}</a-button>
      <a-button v-else size="small" @click="download"><DownloadOutlined /> {{ tr('Download', 'Descargar') }}</a-button>
    </div>
    <a-spin :spinning="loading">
      <iframe v-if="mode === 'system'" class="hcv-frame" :srcdoc="html" sandbox="allow-same-origin" />
      <template v-else>
        <img v-if="type.startsWith('image/')" :src="url" class="hcv-img" alt="" />
        <iframe v-else-if="type === 'application/pdf'" class="hcv-frame" :src="url" />
        <a-empty v-else-if="!loading" :description="tr('This file cannot be shown here: download it.', 'Este archivo no se puede mostrar aquí: descárguelo.')" />
      </template>
    </a-spin>
  </a-modal>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { message } from 'ant-design-vue';
import { PrinterOutlined, DownloadOutlined } from '@ant-design/icons-vue';
import { useFormat } from '../composables/useFormat';
import { useTr } from '../lib/useTr';
import { printHtml } from '../lib/hrPrint';
import http from '../lib/http';

const props = defineProps({ contract: { type: Object, default: null }, initial: { type: String, default: '' } });
defineEmits(['close']);
const tr = useTr();
const { date } = useFormat();

const mode = ref('system');
const html = ref('');
const url = ref('');
const type = ref('');
const loading = ref(false);
const options = computed(() => [{ value: 'system', label: tr('Made by the system', 'Hecho por el sistema') },
  ...(props.contract?.signed ? [{ value: 'signed', label: tr('Signed (uploaded)', 'Firmado (subido)') }] : [])]);

function reset() {
  if (url.value) URL.revokeObjectURL(url.value);
  html.value = ''; url.value = ''; type.value = '';
}
watch(() => props.contract, c => {
  reset();
  if (!c) return;
  mode.value = props.initial || (c.signed ? 'signed' : 'system');
  load();
}, { immediate: true });

async function load() {
  const c = props.contract;
  if (!c) return;
  loading.value = true;
  try {
    if (mode.value === 'system') {
      if (!html.value) html.value = (await http.post('hr/contracts/print', { contract_ids: [c.id] })).html;
    } else if (!url.value) {
      const b = await http.blob(`hr/contracts/${c.id}/file`, true);
      type.value = b.type || '';
      url.value = URL.createObjectURL(b);
    }
  } catch (e) { message.error(e?.data?.message || tr('Could not open it.', 'No se pudo abrir.')); }
  finally { loading.value = false; }
}
function print() {
  if (html.value && !printHtml(html.value)) message.warning(tr('Allow pop-ups to print.', 'Permita las ventanas emergentes para imprimir.'));
}
async function download() {
  try { await http.download(`hr/contracts/${props.contract.id}/file`, props.contract.signed_name || `contrato-${props.contract.id}`); }
  catch (e) { message.error(tr('Could not download it.', 'No se pudo descargar.')); }
}
</script>

<style scoped>
.hcv-sub { font-weight: 400; font-size: 13px; opacity: 0.6; }
.hcv-bar { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
.hcv-grow { flex: 1; }
.hcv-frame { width: 100%; height: 70vh; border: 1px solid rgba(128, 128, 128, 0.25); border-radius: 6px; background: #fff; }
.hcv-img { display: block; max-width: 100%; max-height: 70vh; margin: 0 auto; }
</style>
