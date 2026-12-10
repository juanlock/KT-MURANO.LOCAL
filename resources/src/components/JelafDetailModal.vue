<template>
  <!-- The detail behind a value of Canales / Devoluciones (user's rule "vivo", 2026-12-03 / 2026-12-10): either the whole
       list of a section (groups -- each row opens its lines) or the lines of one value, one per row, each with "Abrir". -->
  <a-modal :open="true" :title="title" :footer="null" width="1180px" @cancel="emit('close')">
    <template v-if="groups">
      <a-table :columns="groupCols" :data-source="groups" row-key="name" size="small" :pagination="false" :scroll="{ y: 'calc(100vh - 260px)' }"
        :custom-row="r => ({ onClick: () => emit('pick', r), style: 'cursor: pointer' })" class="jd-table" />
    </template>
    <a-spin v-else :spinning="loading">
      <div class="jd-head">
        {{ tr(`${data.total} line(s)`, `${data.total} línea(s)`) }}<span v-if="data.total > data.shown"> · {{ tr(`showing the first ${data.shown}`, `se muestran las primeras ${data.shown}`) }}</span>
        <span v-if="sum"> · {{ tr('Amount', 'Importe') }}: <b>{{ money(sum) }}</b></span>
      </div>
      <a-table :columns="cols" :data-source="data.rows" :row-key="(r, i) => i" size="small" :pagination="{ pageSize: 50, size: 'small', showSizeChanger: false }"
        :scroll="{ x: 'max-content', y: 'calc(100vh - 320px)' }" class="jd-table">
        <template #bodyCell="{ column, record }">
          <a-button v-if="column.key === 'open'" size="small" @click="rec = record">{{ tr('Open', 'Abrir') }}</a-button>
        </template>
      </a-table>
    </a-spin>
    <a-modal v-if="rec" :open="true" :title="`${rec.doc || ''} · ${rec.name || ''}`" :footer="null" width="640px" @cancel="rec = null">
      <a-descriptions :column="1" size="small" bordered>
        <a-descriptions-item v-for="(v, k) in rec.fields" :key="k" :label="k">{{ v }}</a-descriptions-item>
      </a-descriptions>
    </a-modal>
  </a-modal>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import http from '../lib/http';
import { useTransportCharts } from '../lib/transportCharts';
import { useFormat } from '../composables/useFormat';

const props = defineProps({
  title: { type: String, default: '' },
  params: { type: Object, default: null },
  groups: { type: Array, default: null },
  groupCols: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'pick']);
const { money, tr } = useTransportCharts();
const { date } = useFormat();
const loading = ref(false);
const data = ref({ total: 0, shown: 0, rows: [] });
const rec = ref(null);
onMounted(async () => {
  if (!props.params) return;
  loading.value = true;
  try { data.value = await http.get('transport/jelaf-board/detail', props.params); } catch (e) { data.value = { total: 0, shown: 0, rows: [] }; } finally { loading.value = false; }
});
const sum = computed(() => data.value.rows.reduce((a, r) => a + Number(r.amount || 0), 0));
const plain = v => money(Number(v || 0)).replace(/^[^\d-]+/, '');
const cols = computed(() => [
  { title: tr('Date', 'Fecha'), key: 'day', dataIndex: 'day', width: 92, customRender: ({ value }) => date(value) },
  { title: tr('Document', 'Documento'), key: 'doc', dataIndex: 'doc', width: 130 },
  { title: 'DNI / RUC', key: 'dni', dataIndex: 'dni', width: 105 },
  { title: tr('Name', 'Nombre'), key: 'name', dataIndex: 'name', width: 230, ellipsis: true },
  { title: tr('Route', 'Ruta'), key: 'route', dataIndex: 'route', width: 150, ellipsis: true },
  { title: tr('Trip', 'Viaje'), key: 'trip', dataIndex: 'trip', width: 90 },
  { title: tr('Point of sale', 'Punto de venta'), key: 'point', dataIndex: 'point', width: 130, ellipsis: true },
  { title: tr('Channel / reason', 'Canal / motivo'), key: 'channel', dataIndex: 'channel', width: 130, ellipsis: true },
  { title: tr('User', 'Usuario'), key: 'cashier', dataIndex: 'cashier', width: 160, ellipsis: true },
  { title: tr('Amount', 'Importe'), key: 'amount', dataIndex: 'amount', width: 85, align: 'right', customRender: ({ value }) => plain(value) },
  { title: '', key: 'open', width: 70, align: 'center' },
]);
</script>

<style scoped>
.jd-head { font-size: 12.5px; margin-bottom: 6px; opacity: 0.8; }
.jd-table :deep(.ant-table-tbody > tr > td) { padding: 3px 6px !important; font-size: 12.5px; white-space: nowrap; }
.jd-table :deep(.ant-table-thead > tr > th) { padding: 4px 6px !important; font-size: 12px; }
</style>
