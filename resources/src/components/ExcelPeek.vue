<template>
  <!-- A piece of a project's Excel around one cell, drawn as in Excel (2026-12-01): what a question is about, so the person
       answering doesn't have to remember a file sent days ago. project_files/{doc}/window. -->
  <a-modal :open="open" :title="title || tr('Where it comes from', 'De dónde sale')" :width="isPhone ? '100%' : 980" :footer="null"
    :body-style="{ padding: '10px 14px' }" @cancel="$emit('close')">
    <div class="xp-h">
      <FileExcelOutlined class="xp-ico" />
      <div class="xp-t">
        <b>{{ fileName }}</b>
        <div v-if="where" class="xp-sub">{{ where }}</div>
        <div v-else class="xp-sub">{{ tr('Sheet', 'Hoja') }} <b>{{ w?.sheet || sheet }}</b><template v-if="cell"> · {{ tr('cell', 'celda') }} <b>{{ cell }}</b></template></div>
      </div>
      <a-button v-if="docId" size="small" @click="download"><DownloadOutlined /> {{ tr('Download the file', 'Bajar el archivo') }}</a-button>
    </div>
    <a-spin :spinning="loading">
      <div v-if="w && w.found" class="xl">
        <table>
          <thead><tr><th class="xl-c" /><th v-for="(c, i) in w.cols" :key="c" :class="{ 'xl-hit': i === ci }">{{ c }}</th></tr></thead>
          <tbody>
            <tr v-for="r in w.rows" :key="r.n" :class="{ 'xl-head': r.head, 'xl-row': r.n === w.row }">
              <td class="xl-c">{{ r.n }}</td>
              <td v-for="(v, i) in r.cells" :key="i" :class="{ 'xl-cell': r.n === w.row && i === ci }" :title="v">{{ v }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-else-if="!loading" class="xp-none">{{ tr('That part of the file could not be shown; download it to look at it.', 'No se pudo mostrar esa parte del archivo; bájelo para verlo.') }}</div>
    </a-spin>
    <div class="xp-legend"><span class="lg c" /> {{ tr('The cell the question is about', 'La celda de la pregunta') }} <span class="lg r" /> {{ tr('Its row', 'Su fila') }}</div>
  </a-modal>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { DownloadOutlined, FileExcelOutlined } from '@ant-design/icons-vue';
import http from '../lib/http';
import { useTr } from '../lib/useTr';
import { useIsPhone } from '../lib/useIsPhone';

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
  docId: { type: Number, default: null },
  fileName: { type: String, default: '' },
  sheet: { type: String, default: '' },
  cell: { type: String, default: '' },
  where: { type: String, default: '' },
});
defineEmits(['close']);
const tr = useTr();
const isPhone = useIsPhone();
const loading = ref(false);
const w = ref(null);
const ci = computed(() => (w.value ? w.value.cols.indexOf(w.value.col) : -1));

watch(() => [props.open, props.docId, props.sheet, props.cell], async ([open]) => {
  if (!open || !props.docId) return;
  loading.value = true;
  w.value = null;
  try { w.value = await http.get(`project_files/${props.docId}/window`, { sheet: props.sheet, cell: props.cell }); } catch (e) { w.value = null; } finally { loading.value = false; }
}, { immediate: true });

function download() { http.download(`project_files/${props.docId}?download=1`, props.fileName || 'archivo.xlsx'); }
</script>

<style scoped>
.xp-h { display: flex; align-items: center; gap: 10px; margin-bottom: 8px; }
.xp-ico { font-size: 26px; color: #15803d; }
.xp-t { flex: 1; min-width: 0; }
.xp-sub { font-size: 12.5px; color: #555; }
.xp-none { padding: 20px; color: #888; border: 1px dashed rgba(128, 128, 128, 0.35); border-radius: 6px; text-align: center; }
.xp-legend { margin-top: 8px; font-size: 11.5px; color: #666; display: flex; align-items: center; gap: 6px; }
.lg { display: inline-block; width: 12px; height: 12px; border-radius: 2px; margin-left: 8px; }
.lg.c { background: #fecaca; border: 2px solid #dc2626; }
.lg.r { background: #fef9c3; }
.xl { overflow: auto; max-width: 100%; max-height: 60vh; border: 1px solid #c7c7c7; }
.xl table { border-collapse: collapse; font-size: 11.5px; font-family: Calibri, 'Segoe UI', sans-serif; font-variant-numeric: tabular-nums; background: #fff; color: #222; }
.xl th { background: #f0f0f0; color: #555; font-weight: 400; border: 1px solid #d4d4d4; padding: 1px 6px; position: sticky; top: 0; }
.xl th.xl-hit { background: #dbeafe; color: #1d4ed8; font-weight: 700; }
.xl td { border: 1px solid #e2e2e2; padding: 2px 6px; white-space: nowrap; max-width: 160px; overflow: hidden; text-overflow: ellipsis; }
.xl .xl-c { background: #f0f0f0; color: #555; text-align: center; min-width: 28px; }
.xl tr.xl-head td { font-weight: 700; background: #eef2ff; }
.xl tr.xl-row td { background: #fef9c3; }
.xl td.xl-cell { background: #fecaca !important; outline: 2px solid #dc2626; outline-offset: -2px; font-weight: 700; color: #991b1b; }
</style>
