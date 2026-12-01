<template>
  <!--
    The agenda's drill-down (user, 2026-11-30: "un usuario que solo llena información no se pondrá a leer y buscar el error"):
    the cases of one difference on the left; for the case picked, the piece of Mayte's Excel and of Murano's side by side,
    as in Excel, with the cell that differs marked; what to do at the foot.
  -->
  <a-modal :open="open" :title="title" :width="isPhone ? '100%' : 1200" :footer="null" :body-style="{ padding: '10px 14px' }" @cancel="$emit('close')">
    <div v-if="fix" class="dd-fix"><BulbOutlined /> <b>{{ tr('What to do', 'Qué hacer') }}:</b> {{ fix }}</div>
    <a-spin :spinning="loading">
      <div v-if="!loading && !rows.length" class="dd-empty">{{ tr('No cell-level detail for this difference.', 'Esta diferencia no tiene detalle por celda.') }}</div>
      <div v-else class="dd-wrap">
        <div class="dd-list">
          <div class="dd-list-h">{{ rows.length }} {{ rows.length === 1 ? tr('case', 'caso') : tr('cases', 'casos') }}</div>
          <div v-for="(r, i) in rows" :key="i" class="dd-item" :class="{ on: i === pick }" @click="choose(i)">
            <div class="dd-item-t"><span class="dd-n">{{ i + 1 }}</span> {{ tr('Sheet', 'Hoja') }} <b>{{ r.sheet }}</b>
              <span class="dd-vals"><span class="m">{{ r.mv || '—' }}</span> → <span class="u">{{ r.uv || '—' }}</span></span></div>
            <div class="dd-item-w">{{ r.why }}</div>
          </div>
        </div>
        <div v-if="cur" class="dd-main">
          <div class="dd-why"><b>{{ tr('Case', 'Caso') }} {{ pick + 1 }}:</b> {{ cur.why }}</div>
          <div class="dd-sheets">
            <div class="dd-sheet">
              <div class="dd-sheet-h m">{{ tr("Mayte's Excel", 'Excel de Mayte') }} — {{ tr('sheet', 'hoja') }} {{ cur.sheet }} <span v-if="cur.mcell">· {{ tr('cell', 'celda') }} {{ cur.mcell }}</span>
                <span class="dd-v">{{ cur.mv || '—' }}</span></div>
              <XlGrid v-if="win.m && win.m.found" :w="win.m" mark="m" />
              <div v-else-if="!cur.mcell" class="dd-none">{{ tr("Not in Mayte's Excel", 'No está en el Excel de Mayte') }}</div>
              <div v-else class="dd-none"><a-spin size="small" /></div>
            </div>
            <div class="dd-sheet">
              <div class="dd-sheet-h u">{{ tr("Murano's Excel (AuraSoft)", 'Excel de Murano (AuraSoft)') }} — {{ tr('sheet', 'hoja') }} {{ cur.us }} <span v-if="cur.ucell">· {{ tr('cell', 'celda') }} {{ cur.ucell }}</span>
                <span class="dd-v">{{ cur.uv || '—' }}</span></div>
              <XlGrid v-if="win.u && win.u.found" :w="win.u" mark="u" />
              <div v-else-if="!cur.ucell" class="dd-none">{{ tr('Not in Murano (AuraSoft has no such departure)', 'No está en Murano (AuraSoft no tiene esa salida)') }}</div>
              <div v-else class="dd-none"><a-spin size="small" /></div>
            </div>
          </div>
          <div class="dd-legend"><span class="lg m"></span> {{ tr("Mayte's value", 'Valor de Mayte') }} <span class="lg u"></span> {{ tr('Value in AuraSoft / Murano', 'Valor en AuraSoft / Murano') }} <span class="lg r"></span> {{ tr('Row of the case', 'Fila del caso') }}</div>
        </div>
      </div>
    </a-spin>
  </a-modal>
</template>

<script setup>
import { ref, computed, watch, h } from 'vue';
import { BulbOutlined } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';
import { useIsPhone } from '../../lib/useIsPhone';

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
  // {diff, mayte, murano}: project_documents ids of the section.
  src: { type: Object, default: null },
  // {cols, match}: which rows of the differences workbook.
  drill: { type: Object, default: null },
  fix: { type: String, default: '' },
});
defineEmits(['close']);
const tr = useTr();
const isPhone = useIsPhone();

const loading = ref(false);
const rows = ref([]);
const pick = ref(0);
const win = ref({ m: null, u: null });
const cur = computed(() => rows.value[pick.value] || null);

async function load() {
  rows.value = []; pick.value = 0; win.value = { m: null, u: null };
  if (!props.src?.diff || !props.drill) return;
  loading.value = true;
  try {
    const data = await http.get(`project_files/${props.src.diff}/diffs`, { cols: props.drill.cols || '', match: props.drill.match || '' });
    rows.value = data?.rows || [];
  } finally { loading.value = false; }
  if (rows.value.length) choose(0);
}

let seq = 0;
async function choose(i) {
  pick.value = i;
  const r = rows.value[i];
  const n = ++seq;
  win.value = { m: null, u: null };
  const get = (doc, sheet, cell) => (doc && cell ? http.get(`project_files/${doc}/window`, { sheet, cell }).catch(() => null) : Promise.resolve(null));
  const [m, u] = await Promise.all([get(props.src.mayte, r.sheet, r.mcell), get(props.src.murano, r.us || r.sheet, r.ucell)]);
  if (n === seq) win.value = { m, u };
}

watch(() => props.open, (v) => { if (v) load(); });

// A piece of a sheet drawn like Excel: column letters, row numbers, the header row, the case's row and cell marked.
const XlGrid = (p) => {
  const w = p.w;
  const ci = w.cols.indexOf(w.col);
  return h('div', { class: 'xl' }, h('table', [
    h('thead', h('tr', [h('th', { class: 'xl-c' }), ...w.cols.map((c, i) => h('th', { class: i === ci ? 'xl-hit' : '' }, c))])),
    h('tbody', w.rows.map((r) => h('tr', { class: [r.head ? 'xl-head' : '', r.n === w.row ? 'xl-row' : ''] }, [
      h('td', { class: 'xl-c' }, r.n),
      ...r.cells.map((v, i) => h('td', { class: r.n === w.row && i === ci ? `xl-cell ${p.mark}` : '', title: v }, v)),
    ]))),
  ]));
};
XlGrid.props = ['w', 'mark'];
</script>

<style scoped>
.dd-fix { margin-bottom: 8px; padding: 6px 10px; border-radius: 6px; background: #ecfdf5; color: #065f46; font-size: 13px; }
.dd-empty { padding: 30px; text-align: center; color: #888; }
.dd-wrap { display: flex; gap: 10px; min-height: 380px; }
.dd-list { width: 290px; flex: none; max-height: 66vh; overflow: auto; border-right: 1px solid rgba(128, 128, 128, 0.2); padding-right: 6px; }
.dd-list-h { font-weight: 700; font-size: 12px; color: #4338ca; margin-bottom: 4px; }
.dd-item { padding: 5px 7px; border-radius: 6px; cursor: pointer; font-size: 12px; margin-bottom: 3px; }
.dd-item:hover { background: rgba(79, 70, 229, 0.06); }
.dd-item.on { background: rgba(79, 70, 229, 0.13); }
.dd-item-t { display: flex; align-items: center; gap: 4px; flex-wrap: wrap; }
.dd-n { display: inline-block; min-width: 18px; padding: 0 4px; border-radius: 9px; background: #4f46e5; color: #fff; font-size: 10.5px; text-align: center; }
.dd-vals { margin-left: auto; font-variant-numeric: tabular-nums; }
.dd-vals .m { color: #cf1322; font-weight: 600; }
.dd-vals .u { color: #15803d; font-weight: 600; }
.dd-item-w { color: #666; font-size: 11.5px; line-height: 1.3; margin-top: 2px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.dd-main { flex: 1; min-width: 0; }
.dd-why { padding: 6px 10px; border-radius: 6px; background: rgba(79, 70, 229, 0.07); font-size: 13px; margin-bottom: 8px; }
.dd-sheets { display: flex; flex-direction: column; gap: 10px; }
.dd-sheet-h { font-weight: 700; font-size: 12.5px; margin-bottom: 3px; display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
.dd-sheet-h.m { color: #b91c1c; }
.dd-sheet-h.u { color: #15803d; }
.dd-v { margin-left: auto; padding: 1px 8px; border-radius: 10px; background: currentColor; }
.dd-sheet-h.m .dd-v { background: #fee2e2; color: #b91c1c; }
.dd-sheet-h.u .dd-v { background: #dcfce7; color: #15803d; }
.dd-none { padding: 14px; color: #888; font-size: 12.5px; border: 1px dashed rgba(128, 128, 128, 0.35); border-radius: 6px; }
.dd-legend { margin-top: 8px; font-size: 11.5px; color: #666; display: flex; align-items: center; gap: 6px; }
.lg { display: inline-block; width: 12px; height: 12px; border-radius: 2px; margin-left: 8px; }
.lg.m { background: #fecaca; border: 2px solid #dc2626; }
.lg.u { background: #bbf7d0; border: 2px solid #16a34a; }
.lg.r { background: #fef9c3; }
.xl { overflow: auto; max-width: 100%; border: 1px solid #c7c7c7; }
.xl :deep(table) { border-collapse: collapse; font-size: 11.5px; font-family: Calibri, 'Segoe UI', sans-serif; font-variant-numeric: tabular-nums; background: #fff; color: #222; }
.xl :deep(th) { background: #f0f0f0; color: #555; font-weight: 400; border: 1px solid #d4d4d4; padding: 1px 6px; position: sticky; top: 0; }
.xl :deep(th.xl-hit) { background: #dbeafe; color: #1d4ed8; font-weight: 700; }
.xl :deep(td) { border: 1px solid #e2e2e2; padding: 2px 6px; white-space: nowrap; max-width: 150px; overflow: hidden; text-overflow: ellipsis; }
.xl :deep(.xl-c) { background: #f0f0f0; color: #555; text-align: center; min-width: 28px; }
.xl :deep(tr.xl-head td) { font-weight: 700; background: #eef2ff; }
.xl :deep(tr.xl-row td) { background: #fef9c3; }
.xl :deep(td.xl-cell.m) { background: #fecaca !important; outline: 2px solid #dc2626; outline-offset: -2px; font-weight: 700; color: #991b1b; }
.xl :deep(td.xl-cell.u) { background: #bbf7d0 !important; outline: 2px solid #16a34a; outline-offset: -2px; font-weight: 700; color: #14532d; }
@media (max-width: 760px) { .dd-wrap { flex-direction: column; } .dd-list { width: auto; max-height: 30vh; border-right: 0; } }
</style>
