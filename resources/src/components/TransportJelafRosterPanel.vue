<template>
  <!-- "Rol de salidas" (2026-12-15): Jelaf Programación's roster (who drives each departure) with the arrival estimated from
       "Tiempos entre oficinas". App\Services\TransportJelafBoards::roster. The range filters pilots / days / departed without
       pilot; "Buses ahora" and "Próximas sin piloto" always look from now to 7 days ahead. Live: every list opens its rows. -->
  <div>
    <a-card v-if="data.enabled" :bordered="false" :body-style="{ padding: '8px' }">
      <a-spin :spinning="loading">
        <TransportStrip :items="tiles" :toggle="false" />
        <div v-if="coverNote" class="jr-note">{{ coverNote }}</div>
        <div class="jr-grid">
          <div class="jr-box">
            <h3 class="sec-h">{{ tr('Buses now', 'Buses ahora') }} <small>{{ tr('next departure and when each bus is free', 'próxima salida y cuándo queda libre cada bus') }}</small></h3>
            <a-table :columns="fleetCols" :data-source="(data.fleet || []).slice(0, TOP)" row-key="plate" size="small" :pagination="false" class="jr-table"
              :custom-row="r => ({ onClick: () => openList(`${tr('Bus', 'Bus')} ${r.plate}`, (data.upcoming || []).filter(x => x.plate === r.plate)), class: 'jr-click' })" />
            <a v-if="(data.fleet || []).length > TOP" class="jr-all" @click="all = { title: tr('Buses now', 'Buses ahora'), rows: keyed(data.fleet, 'plate'), cols: fleetCols }">{{ tr(`See all (${data.fleet.length})`, `Ver todos (${data.fleet.length})`) }}</a>
          </div>
          <div class="jr-box">
            <h3 class="sec-h">{{ tr('Pilots', 'Pilotos') }} <small>{{ tr('departures and hours on the road in the period', 'salidas y horas de ruta en el período') }}</small></h3>
            <a-table :columns="pilotCols" :data-source="(data.pilots || []).slice(0, TOP)" row-key="name" size="small" :pagination="false" class="jr-table"
              :custom-row="r => ({ onClick: () => openList(`${tr('Pilot', 'Piloto')} ${r.name}`, (data.rows || []).filter(x => x.driver === r.name)), class: 'jr-click' })" />
            <a v-if="(data.pilots || []).length > TOP" class="jr-all" @click="all = { title: tr('Pilots', 'Pilotos'), rows: data.pilots, cols: pilotCols, pick: r => openList(`${tr('Pilot', 'Piloto')} ${r.name}`, (data.rows || []).filter(x => x.driver === r.name)) }">{{ tr(`See all (${data.pilots.length})`, `Ver todos (${data.pilots.length})`) }}</a>
          </div>
          <div class="jr-box">
            <h3 class="sec-h">{{ tr('Departures per day', 'Salidas por día') }} <small>{{ tr('dark = without pilot', 'oscuro = sin piloto') }}</small></h3>
            <div class="jr-days">
              <a-tooltip v-for="d in data.days" :key="d.name" :title="`${date(d.name)}: ${d.departures} ${tr('departures', 'salidas')} · ${d.no_driver} ${tr('without pilot', 'sin piloto')}`">
                <div class="jr-day jr-click" @click="openList(`${tr('Departures of', 'Salidas del')} ${date(d.name)}`, (data.rows || []).filter(x => x.day === d.name))">
                  <span class="jr-nd" :style="{ height: dayPct(d.no_driver) + '%' }" /><span :style="{ height: dayPct(d.departures - d.no_driver) + '%' }" />
                  <small v-if="(data.days || []).length <= 31">{{ dayjs(d.name).format('DD') }}</small>
                </div>
              </a-tooltip>
            </div>
          </div>
          <div class="jr-box">
            <h3 class="sec-h">{{ tr('Next 7 days, pilot to be scheduled', 'Próximos 7 días por programar piloto') }} <small>{{ data.totals?.soon_no_driver || 0 }} / {{ data.totals?.soon || 0 }}</small></h3>
            <a-table :columns="depCols" :data-source="soonNoDriver.slice(0, TOP)" row-key="name" size="small" :pagination="false" class="jr-table" />
            <a v-if="soonNoDriver.length > TOP" class="jr-all" @click="openList(tr('Next 7 days, pilot to be scheduled', 'Próximos 7 días por programar piloto'), soonNoDriver)">{{ tr(`See all (${soonNoDriver.length})`, `Ver todos (${soonNoDriver.length})`) }}</a>
          </div>
        </div>
        <div class="jr-note">{{ tr('Arrival = departure + Jelaf\'s time between offices for the route and service. Jelaf\'s roster has no hostess filled in.',
          'Llegada = salida + el tiempo entre oficinas de Jelaf para la ruta y el servicio. El rol de Jelaf no trae terramoza.') }}</div>
        <JelafDetailModal v-if="all" :title="all.title" :groups="all.rows" :group-cols="all.cols" @close="all = null" @pick="r => { const p = all.pick; all = null; p && p(r); }" />
        <div v-if="gapNote" class="j-red-band">{{ gapNote }}</div>
      </a-spin>
    </a-card>
    <a-empty v-else-if="!loading" :description="tr('Pick a company with Transport in the top bar to see this.', 'Elige una compañía con Transporte en la barra superior para ver esto.')" />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import dayjs from 'dayjs';
import http from '../lib/http';
import { useTransportCharts } from '../lib/transportCharts';
import { useFormat } from '../composables/useFormat';
import TransportStrip from './TransportStrip.vue';
import JelafDetailModal from './JelafDetailModal.vue';

const props = defineProps({ range: { type: Array, default: null } });
const { tr } = useTransportCharts();
const { date } = useFormat();

const loading = ref(false);
const data = ref({ enabled: false });
function period() {
  return { from: props.range?.[0] || dayjs().startOf('month').format('YYYY-MM-DD'), to: props.range?.[1] || dayjs().endOf('month').format('YYYY-MM-DD') };
}
async function load() {
  loading.value = true;
  try { data.value = await http.get('transport/jelaf-board/roster', period()); } catch (e) { data.value = { enabled: false }; } finally { loading.value = false; }
}
onMounted(load);
watch(() => props.range, load, { deep: true });

const TOP = 7;
const all = ref(null);
const keyed = (rows, k) => (rows || []).map(r => ({ ...r, name: r[k] }));
const openList = (title, rows) => { all.value = { title, rows: keyed(rows, 'id'), cols: depCols.value }; };
const soonNoDriver = computed(() => keyed((data.value.upcoming || []).filter(r => !r.driver), 'id'));
const dt = v => (v ? `${date(v.slice(0, 10))} ${v.slice(11, 16)}` : '—');
const hm = v => (v ? v.slice(11, 16) : '—');
const dayMax = computed(() => Math.max(1, ...(data.value.days || []).map(d => Number(d.departures))));
const dayPct = v => Math.round((Number(v) / dayMax.value) * 100);
const num = (key, title, w = 70) => ({ title, key, dataIndex: key, align: 'right', width: w });
const nobody = v => v || tr('— none —', '— sin asignar —');

const fleetCols = computed(() => [
  { title: tr('Plate', 'Placa'), key: 'plate', dataIndex: 'plate', width: 80 },
  { title: tr('Now', 'Ahora'), key: 'status', width: 130, ellipsis: true, customRender: ({ record }) => (record.status === 'road' ? `${tr('on road, free', 'en ruta, libre')} ${hm(record.free_at)}` : `${tr('in', 'en')} ${record.where || '—'}`) },
  { title: tr('Next departure', 'Próxima salida'), key: 'next', width: 120, customRender: ({ record }) => dt(record.next) },
  { title: tr('Route', 'Ruta'), key: 'next_route', dataIndex: 'next_route', ellipsis: true },
  { title: tr('Pilot', 'Piloto'), key: 'next_driver', dataIndex: 'next_driver', ellipsis: true, customRender: ({ value }) => nobody(value) },
]);
const pilotCols = computed(() => [
  { title: tr('Pilot', 'Piloto'), key: 'name', dataIndex: 'name', ellipsis: true },
  num('departures', tr('Dep.', 'Salidas'), 60), num('hours', tr('Hours', 'Horas'), 60), num('buses', tr('Buses', 'Buses'), 55),
  { title: tr('Last', 'Última'), key: 'last', width: 115, customRender: ({ value }) => dt(value) },
]);
const depCols = computed(() => [
  { title: tr('Departure', 'Salida'), key: 'departure', width: 115, customRender: ({ value }) => dt(value) },
  { title: tr('Route', 'Ruta'), key: 'route', dataIndex: 'route', ellipsis: true },
  { title: tr('Service', 'Servicio'), key: 'service', dataIndex: 'service', width: 100, ellipsis: true },
  { title: tr('Plate', 'Placa'), key: 'plate', dataIndex: 'plate', width: 75 },
  { title: tr('Pilot', 'Piloto'), key: 'driver', dataIndex: 'driver', ellipsis: true, customRender: ({ value }) => nobody(value) },
  { title: tr('Copilot', 'Copiloto'), key: 'copilot', dataIndex: 'copilot', ellipsis: true, customRender: ({ value }) => nobody(value) },
  { title: tr('Arrival', 'Llegada'), key: 'arrival', width: 115, customRender: ({ value }) => dt(value) },
]);
const coverNote = computed(() => {
  const a = data.value.available;
  return a?.from ? tr(`Jelaf roster loaded from ${date(a.from)} to ${date(a.to)}.`, `Rol de Jelaf cargado del ${date(a.from)} al ${date(a.to)}.`) : '';
});
const gapNote = computed(() => {
  const a = data.value.available;
  const p = period();
  if (!a?.from) return tr('There is no Jelaf roster yet.', 'Todavía no hay rol de salidas de Jelaf.');
  if (a.from <= p.from) return '';
  return tr(`Incomplete information: Jelaf roster only from ${date(a.from)}, not the whole period.`, `Información incompleta: el rol de Jelaf solo desde el ${date(a.from)}, no de todo el período.`);
});
const tiles = computed(() => {
  const t = data.value.totals || {};
  const list = (title, rows) => () => openList(title, rows);
  return [
    { label: tr('Departures', 'Salidas'), value: t.departures || 0, onClick: list(tr('Departures', 'Salidas'), data.value.rows || []) },
    { label: tr('Departed without pilot', 'Salieron sin piloto'), value: t.no_driver_done || 0, onClick: list(tr('Departed without pilot', 'Salieron sin piloto'), data.value.no_driver || []),
      help: tr('Departures of the period already gone whose pilot is not in Jelaf\'s roster.', 'Salidas del período que ya partieron sin piloto registrado en el rol de Jelaf.') },
    { label: tr('Next 7 days, pilot to be scheduled', 'Próx. 7 días por programar piloto'), value: `${t.soon_no_driver || 0} / ${t.soon || 0}`, onClick: list(tr('Next 7 days, pilot to be scheduled', 'Próximos 7 días por programar piloto'), soonNoDriver.value) },
    { label: tr('Pilots', 'Pilotos'), value: t.pilots || 0 },
    { label: tr('Departures per pilot', 'Salidas por piloto'), value: t.per_pilot || 0 },
    { label: tr('Buses', 'Buses'), value: t.buses || 0 },
    { label: tr('Hours on the road', 'Horas de ruta'), value: Number(t.hours || 0).toLocaleString('en-US'), help: tr('Sum of the route times of the departures (Jelaf\'s times between offices).', 'Suma de los tiempos de ruta de las salidas (tiempos entre oficinas de Jelaf).') },
    { label: tr('Buses on the road now', 'Buses en ruta ahora'), value: t.on_road || 0 },
  ];
});
</script>

<style scoped>
.j-red-band { margin: 8px 0 0; padding: 7px 12px; border-radius: 6px; background: #cf1322; color: #fff; font-size: 13px; font-weight: 600; text-align: center; }
.jr-note { font-size: 11.5px; opacity: 0.65; margin: 4px 0; }
.jr-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-top: 6px; }
.jr-box { min-width: 0; background: color-mix(in srgb, var(--sc) 6%, #fff); border: 1px solid color-mix(in srgb, var(--sc) 35%, #fff); border-top: 4px solid var(--sc); border-radius: 10px; padding: 6px 8px 8px; box-shadow: 0 2px 8px rgba(30, 40, 90, 0.07); }
.jr-box > .sec-h { color: #fff !important; background: var(--sc) !important; border: none !important; margin: -6px -8px 6px; padding: 5px 9px; border-radius: 6px 6px 0 0; font-weight: 700; }
.jr-box .sec-h small { color: #fff; opacity: .85; font-weight: 400; }
.jr-box:nth-child(4n+1) { --sc: #4B49AC; } .jr-box:nth-child(4n+2) { --sc: #12a594; } .jr-box:nth-child(4n+3) { --sc: #3F8EF7; } .jr-box:nth-child(4n+4) { --sc: #e8891c; }
.jr-table :deep(.ant-table) { background: transparent; }
.jr-table :deep(.ant-table-thead > tr > th) { padding: 3px 5px !important; font-size: 11.5px; background: color-mix(in srgb, var(--sc) 22%, #fff) !important; color: var(--sc) !important; }
.jr-table :deep(.ant-table-tbody > tr > td) { padding: 2px 5px !important; font-size: 12.5px; white-space: nowrap; font-variant-numeric: tabular-nums; }
.jr-click { cursor: pointer; }
.jr-table :deep(tr.jr-click:hover > td) { background: color-mix(in srgb, var(--sc) 16%, #fff) !important; }
.jr-all { display: inline-block; margin-top: 4px; font-size: 12px; font-weight: 600; color: var(--sc); }
.jr-days { display: flex; align-items: flex-end; gap: 2px; height: 165px; }
.jr-day { flex: 1; height: 100%; display: flex; flex-direction: column-reverse; justify-content: flex-start; align-items: center; min-width: 2px; }
.jr-day span { width: 100%; background: color-mix(in srgb, var(--sc) 55%, #fff); min-height: 0; }
.jr-day span:last-of-type { border-radius: 3px 3px 0 0; }
.jr-day span.jr-nd { background: var(--sc); }
.jr-day small { font-size: 9.5px; opacity: .7; order: -1; }
</style>
