<template>
  <div class="page db-page">
    <!-- IT Admin -> IT Dashboard (2026-11-29, from HTD-IT's command board): the company's IT on one screen. -->
    <a-spin :spinning="loading">
      <template v-if="data">
        <div class="db-kpis">
          <component :is="k.link ? 'router-link' : 'div'" v-for="k in data.kpis" :key="k.key" :to="k.link || undefined" class="db-kpi" :class="{ bad: k.bad && k.value, warn: k.warn && k.value }">
            <div class="v">{{ k.money ? money(k.value) : k.value }}</div>
            <div class="l">{{ kpiName(k.key) }}</div>
          </component>
        </div>
        <div class="db-tools">
          <a-switch v-model:checked="asTable" size="small" /> <span>{{ L('Show as tables', 'Ver como tablas') }}</span>
        </div>
        <a-row :gutter="12">
          <a-col :xs="24" :lg="12">
            <div class="db-card">
              <div class="db-t">{{ L('Devices per location', 'Equipos por ubicación') }}</div>
              <apexchart v-if="!asTable" type="bar" height="260" :options="devicesChart.options" :series="devicesChart.series" />
              <a-table v-else :data-source="data.devices" :columns="deviceCols" size="small" :pagination="false" row-key="location" />
            </div>
          </a-col>
          <a-col :xs="24" :lg="12">
            <div class="db-card">
              <div class="db-t">{{ L('Internet download per location (Mbps)', 'Bajada de internet por ubicación (Mbps)') }}</div>
              <apexchart v-if="!asTable" type="bar" height="260" :options="bwChart.options" :series="bwChart.series" />
              <a-table v-else :data-source="data.bandwidth" :columns="bwCols" size="small" :pagination="false" row-key="location" />
            </div>
          </a-col>
          <a-col :xs="24" :lg="14">
            <div class="db-card">
              <div class="db-t">{{ L('Renewals — next 12 months', 'Vencimientos — próximos 12 meses') }}</div>
              <apexchart v-if="!asTable" type="bar" height="240" :options="renewChart.options" :series="renewChart.series" />
              <a-table v-else :data-source="data.renewal_items" :columns="renewCols" size="small" :pagination="{ pageSize: 8, size: 'small' }" row-key="name">
                <template #bodyCell="{ column, record }">
                  <template v-if="column.key === 'date'">{{ date(record.date) }}</template>
                  <template v-else-if="column.key === 'kind'">{{ kindName(record.kind) }}</template>
                  <template v-else-if="column.key === 'name'"><router-link :to="record.link">{{ record.name }}</router-link></template>
                </template>
              </a-table>
            </div>
          </a-col>
          <a-col :xs="24" :lg="10">
            <div class="db-card">
              <div class="db-t">{{ L('Coming up', 'Próximos') }}</div>
              <div v-for="i in data.renewal_items.slice(0, 9)" :key="i.kind + i.name + i.date" class="db-next">
                <span class="db-date">{{ date(i.date) }}</span>
                <a-tag class="db-kind">{{ kindName(i.kind) }}</a-tag>
                <router-link :to="i.link">{{ i.name }}</router-link>
              </div>
              <div v-if="!data.renewal_items.length" class="db-muted">{{ L('Nothing ends in the next 12 months.', 'Nada vence en los próximos 12 meses.') }}</div>
            </div>
          </a-col>
          <a-col :span="24">
            <div class="db-card">
              <div class="db-t">{{ L('Health per location', 'Salud por ubicación') }}</div>
              <a-table :data-source="data.health" :columns="healthCols" size="small" :pagination="false" row-key="location_id">
                <template #bodyCell="{ column, record }">
                  <template v-if="column.key === 'location'"><router-link :to="`/itadmin/network-map?location_id=${record.location_id}`"><b>{{ record.location }}</b></router-link></template>
                  <template v-else-if="record.checks[column.key]">
                    <router-link :to="record.checks[column.key].link" class="db-check" :class="record.checks[column.key].level">
                      <component :is="ICON[record.checks[column.key].level]" />
                      {{ checkText(column.key, record.checks[column.key]) }}
                    </router-link>
                  </template>
                </template>
              </a-table>
            </div>
          </a-col>
        </a-row>
      </template>
    </a-spin>
  </div>
</template>

<script setup>
/**
 * IT Dashboard (itadmin/dashboard, ItDashboardController). Charts use the validated categorical palette in fixed order (dataviz
 * reference: blue, orange, aqua, yellow, magenta, green, violet); the contrast WARN of the light slots is relieved by the legend,
 * the tooltips and the "show as tables" switch. Health uses the status colours, always with an icon and a word.
 */
import { computed, onMounted, ref } from 'vue';
import { message } from 'ant-design-vue';
import { CheckCircleFilled, CloseCircleFilled, ExclamationCircleFilled } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { useTr } from '../../lib/useTr';

const L = useTr();
useBarTitle(() => 'IT Dashboard');
const { date, money } = useFormat();
const data = ref(null);
const loading = ref(false);
const asTable = ref(false);
const SERIES = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2'];
const ICON = { good: CheckCircleFilled, warning: ExclamationCircleFilled, critical: CloseCircleFilled };
const CAT_ES = { computers: 'Computadoras', phones: 'Teléfonos', printers: 'Impresoras', network: 'Red y firewalls', servers: 'Servidores', mobiles: 'Móviles', devices: 'Otros equipos' };
const KIND = { licenses: ['Licenses', 'Licencias'], services: ['IT services', 'Servicios IT'], isp: ['ISP lines', 'Líneas ISP'], providers: ['Providers', 'Proveedores'], warranties: ['Warranties', 'Garantías'] };
const kindName = k => L(...(KIND[k] || [k, k]));
const kpiName = k => L(...({ devices: ['Active devices', 'Equipos activos'], locations: ['Locations', 'Ubicaciones'], networks: ['Networks', 'Redes'], isp: ['Internet lines', 'Líneas de internet'],
  licenses: ['Licenses', 'Licencias'], services: ['IT services', 'Servicios IT'], warranty: ['Warranties expired', 'Garantías vencidas'], renewals90: ['Ending in 90 days', 'Vencen en 90 días'],
  monthly: ['Monthly cost (lines + licenses)', 'Costo mensual (líneas + licencias)'] }[k] || [k, k]));
const catName = c => L(c.label, CAT_ES[c.key] || c.label);

const base = (extra = {}) => ({
  chart: { toolbar: { show: false }, fontFamily: 'inherit', stacked: true, animations: { enabled: false } },
  plotOptions: { bar: { borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last', columnWidth: '55%', barHeight: '60%' } },
  stroke: { show: true, width: 2, colors: ['#ffffff'] },                      // 2px surface gap between stacked segments
  dataLabels: { enabled: false },
  grid: { borderColor: '#eeeeee', strokeDashArray: 0 },
  legend: { position: 'top', horizontalAlign: 'left', fontSize: '12px', labels: { colors: '#666666' } },
  tooltip: { shared: true, intersect: false },
  xaxis: { labels: { style: { colors: '#666666', fontSize: '11px' } }, axisBorder: { color: '#dddddd' }, axisTicks: { color: '#dddddd' } },
  yaxis: { labels: { style: { colors: '#666666', fontSize: '11px' } } },
  ...extra,
});
const devicesChart = computed(() => {
  const cats = data.value?.categories || [];
  return { series: cats.map(c => ({ name: catName(c), data: data.value.devices.map(r => r[c.key]) })),
    options: base({ colors: SERIES, plotOptions: { bar: { horizontal: true, borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last', barHeight: '60%' } },
      xaxis: { categories: data.value.devices.map(r => r.location), labels: { style: { colors: '#666666', fontSize: '11px' } } } }) };
});
const bwChart = computed(() => ({
  series: [{ name: L('Primary', 'Principal'), data: data.value.bandwidth.map(r => r.primary) }, { name: L('Backup', 'Respaldo'), data: data.value.bandwidth.map(r => r.backup) }],
  options: base({ colors: SERIES.slice(0, 2), chart: { toolbar: { show: false }, fontFamily: 'inherit', stacked: false, animations: { enabled: false } },
    xaxis: { categories: data.value.bandwidth.map(r => r.location), labels: { style: { colors: '#666666', fontSize: '11px' } } } }),
}));
const MONTHS_ES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'set', 'oct', 'nov', 'dic'];
const MONTHS_EN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const renewChart = computed(() => {
  const kinds = Object.keys(KIND);
  return { series: kinds.map(k => ({ name: kindName(k), data: data.value.renewals.map(m => m[k]) })),
    options: base({ colors: SERIES.slice(0, kinds.length),
      xaxis: { categories: data.value.renewals.map(m => { const n = Number(m.month.slice(5)) - 1; return `${L(MONTHS_EN[n], MONTHS_ES[n])} ${m.month.slice(2, 4)}`; }),
        labels: { style: { colors: '#666666', fontSize: '11px' } } },
      yaxis: { labels: { style: { colors: '#666666', fontSize: '11px' }, formatter: v => Math.round(v) } } }) };
});
const deviceCols = computed(() => [{ title: L('Location', 'Ubicación'), dataIndex: 'location', key: 'location' },
  ...(data.value?.categories || []).map(c => ({ title: catName(c), dataIndex: c.key, key: c.key, align: 'center' }))]);
const bwCols = computed(() => [{ title: L('Location', 'Ubicación'), dataIndex: 'location', key: 'location' },
  { title: L('Primary', 'Principal'), dataIndex: 'primary', key: 'primary', align: 'right' }, { title: L('Backup', 'Respaldo'), dataIndex: 'backup', key: 'backup', align: 'right' }]);
const renewCols = computed(() => [{ title: L('Date', 'Fecha'), key: 'date', width: 110 }, { title: L('Kind', 'Tipo'), key: 'kind', width: 120 }, { title: L('What', 'Qué'), key: 'name' }]);
const healthCols = computed(() => [
  { title: L('Location', 'Ubicación'), key: 'location' }, { title: L('Last scan', 'Último escaneo'), key: 'scan' }, { title: L('Scans to review', 'Escaneos por revisar'), key: 'pending' },
  { title: L('Duplicated IPs', 'IPs duplicadas'), key: 'duplicates' }, { title: L('IP outside every network', 'IP fuera de toda red'), key: 'no_network' },
  { title: L('Warranties expired', 'Garantías vencidas'), key: 'warranty' }, { title: L('Internet lines', 'Líneas de internet'), key: 'backup_line' },
]);
function checkText(key, c) {
  if (key === 'scan') return c.value === null ? L('never', 'nunca') : L(`${c.value} days ago`, `hace ${c.value} días`);
  if (key === 'backup_line') return c.value === 0 ? L('none', 'ninguna') : c.level === 'warning' ? L(`${c.value}, no backup`, `${c.value}, sin respaldo`) : String(c.value);
  return String(c.value);
}
onMounted(async () => {
  loading.value = true;
  try { data.value = await http.get('itadmin/dashboard'); } catch (e) { message.error(e?.data?.message || e.message); } finally { loading.value = false; }
});
</script>

<style scoped>
.db-kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 8px; margin-bottom: 8px; }
.db-kpi { display: block; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px; text-align: center; color: #191919; }
.db-kpi .v { font-size: 22px; font-weight: 800; }
.db-kpi .l { font-size: 11px; color: #666666; }
.db-kpi.bad .v { color: #dc3c3d; }
.db-kpi.warn .v { color: #b45309; }
.db-tools { display: flex; align-items: center; gap: 6px; font-size: 12px; color: #666666; margin-bottom: 6px; justify-content: flex-end; }
.db-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px 12px; margin-bottom: 12px; }
.db-t { font-weight: 700; font-size: 13px; margin-bottom: 4px; }
.db-next { display: flex; align-items: center; gap: 6px; font-size: 12px; padding: 3px 0; border-bottom: 1px solid #f3f4f6; }
.db-date { color: #666666; width: 82px; flex: none; }
.db-kind { font-size: 10px; line-height: 16px; }
.db-muted { color: #666666; font-size: 12px; }
.db-check { font-size: 12px; display: inline-flex; align-items: center; gap: 4px; color: #191919; }
.db-check.good :deep(.anticon) { color: #0aac23; }
.db-check.warning :deep(.anticon) { color: #d28e05; }
.db-check.critical :deep(.anticon) { color: #dc3c3d; }
</style>
