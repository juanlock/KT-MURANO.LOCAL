<template>
  <div class="page fuel">
    <!-- What is held now: every Repsol load received, whatever file brought it. -->
    <div v-if="held && held.n" class="held">
      <span><b>{{ num(held.n) }}</b> {{ L('loads held', 'cargas guardadas') }}</span>
      <span>{{ date(held.d1) }} – {{ date(held.d2) }}</span>
      <span><b>{{ num(Math.round(held.gallons)) }}</b> {{ L('gallons', 'galones') }}</span>
      <span>S/ <b>{{ money(held.amount) }}</b></span>
      <span><b>{{ num(validatedTrips) }}</b> {{ L('departures validated', 'salidas validadas') }}</span>
      <span v-if="Number(held.no_bus)">{{ num(held.no_bus) }} {{ L('of other vehicles', 'de otros vehículos') }}</span>
      <a-tooltip :title="L('Each load counts once (its Repsol dispatch note): when two files bring it, only its invoice and billing status are refreshed. On the accounting reports (Production by bus, Day sales) each load goes whole to the first departure of its bus after it; Profit shares it by km. Those departures show their fuel in blue.', 'Cada carga cuenta una sola vez (su nota de despacho de Repsol): si dos archivos la traen, solo se actualizan su factura y su estado de facturación. En los reportes de cuadre (Producción por bus, Ventas del día) cada carga va completa a la primera salida de su bus después de cargar; Ganancia la reparte por km. Esas salidas muestran su combustible en azul.')">
        <InfoCircleOutlined class="i" />
      </a-tooltip>
    </div>

    <!-- Loads that reach no report (2026-12-21): plates that are no bus of Murano. -->
    <a-alert v-if="noBus.length" type="warning" show-icon class="nobus">
      <template #message>
        {{ L(`${noBus.length} Repsol plates are not buses of Murano: S/ ${money(noBusAmount)} in ${num(noBusLoads)} loads reach no report.`,
          `${noBus.length} placas de Repsol no son buses de Murano: S/ ${money(noBusAmount)} en ${num(noBusLoads)} cargas no entran a ningún reporte.`) }}
        <template v-if="noBusFleet.length"><b>{{ L(`${noBusFleet.length} of them are marked as buses (${noBusFleet.map(p => p.plate).join(', ')}): add them to the fleet or fix the plate.`,
          `${noBusFleet.length} figuran como buses (${noBusFleet.map(p => p.plate).join(', ')}): agréguelos a la flota o corrija la placa.`) }}</b></template>
        <a-popover placement="bottomLeft">
          <template #content>
            <table class="nobus-t">
              <tr><th>{{ L('Plate', 'Placa') }}</th><th>{{ L('Repsol group', 'Grupo Repsol') }}</th><th class="r">{{ L('Loads', 'Cargas') }}</th><th class="r">S/</th><th>{{ L('Period', 'Período') }}</th></tr>
              <tr v-for="p in noBus" :key="p.plate" :class="{ fleet: p.is_bus }">
                <td>{{ p.plate || '—' }}</td><td>{{ p.cost_center || '—' }}</td><td class="r">{{ num(p.n) }}</td><td class="r">{{ money(p.amount) }}</td><td>{{ date(p.d1) }} – {{ date(p.d2) }}</td>
              </tr>
            </table>
          </template>
          <a class="nobus-a">{{ L('See plates', 'Ver placas') }}</a>
        </a-popover>
      </template>
    </a-alert>

    <a-card size="small" class="panel">
      <div class="side-head">
        <h3>{{ L('Files uploaded', 'Archivos subidos') }}</h3>
        <a-space :size="6">
          <a-tooltip :title="L('Share the loads among the departures again (after a bus was added or departures changed).', 'Volver a repartir las cargas entre las salidas (después de agregar un bus o cambiar salidas).')">
            <a-button size="small" :loading="busy === 'alloc'" @click="reallocate"><SyncOutlined /> {{ L('Share again', 'Repartir de nuevo') }}</a-button>
          </a-tooltip>
          <a-upload :show-upload-list="false" accept=".xlsx,.xls" :before-upload="upload">
            <a-button type="primary" size="small" :loading="uploading"><UploadOutlined /> {{ L('Upload Repsol file', 'Subir archivo Repsol') }}</a-button>
          </a-upload>
        </a-space>
      </div>
      <DataTable :crud="crud" :columns="columns" compact-toolbar table-key="fuel-imports">
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'created_at'">{{ dateTime(record.created_at) }}</template>
          <template v-else-if="column.key === 'period'"><span class="nowrap">{{ date(record.period_from) }} – {{ date(record.period_to) }}</span></template>
          <template v-else-if="column.key === 'rows'">
            {{ record.rows_total }}
            <span class="mini"><span class="c-new">+{{ record.rows_new }}</span> <span class="c-upd">~{{ record.rows_updated }}</span> <span class="c-same">={{ record.rows_same }}</span></span>
          </template>
          <template v-else-if="column.key === 'gallons'"><span class="n">{{ num(Math.round(record.gallons)) }}</span></template>
          <template v-else-if="column.key === 'amount'"><span class="n">{{ money(record.amount) }}</span></template>
          <template v-else-if="column.key === 'actions'">
            <span class="acts" @click.stop>
              <a-tooltip :title="L('Download the uploaded file', 'Descargar el archivo subido')"><a-button size="small" type="text" @click="downloadFile(record)"><DownloadOutlined /></a-button></a-tooltip>
              <a-popconfirm :title="L('Remove this upload and the loads it brought first? The departures lose that validated fuel.', '¿Quitar esta subida y las cargas que trajo primero? Las salidas pierden ese combustible validado.')"
                :ok-text="L('Remove', 'Quitar')" :cancel-text="L('No', 'No')" @confirm="remove(record)">
                <a-tooltip :title="L('Remove', 'Quitar')"><a-button size="small" type="text" danger><DeleteOutlined /></a-button></a-tooltip>
              </a-popconfirm>
            </span>
          </template>
        </template>
      </DataTable>
      <div v-if="!crud.rows.value?.length" class="hint">
        <p>{{ L('In Repsol\'s fleet portal, download the "Reporte Consumo Tarjeta" (Excel) for the dates you want and upload it here as it comes. If the dates overlap an earlier file, the loads are not repeated.', 'En el portal de flota de Repsol, descargue el «Reporte Consumo Tarjeta» (Excel) de las fechas que quiera y súbalo aquí tal cual. Si las fechas se cruzan con un archivo anterior, las cargas no se repiten.') }}</p>
      </div>
    </a-card>

    <a-card size="small" class="panel">
      <div class="side-head"><h3>{{ L('Loads', 'Cargas') }}</h3>
        <span class="sum">{{ num(Math.round(loadsSum.gallons)) }} gal · S/ {{ money(loadsSum.amount) }}</span>
      </div>
      <DataTable :crud="loadsCrud" :columns="loadColumns" compact-toolbar table-key="fuel-loads">
        <template #filters>
          <PresetRangeFilter v-model:value="range" value-format="YYYY-MM-DD" allow-all :apply-default="false" @change="reloadLoads" />
          <a-select v-model:value="vehicle" allow-clear size="small" style="width: 150px" :placeholder="L('Vehicle', 'Vehículo')" :options="vehicleOptions" @change="reloadLoads" />
          <a-segmented v-model:value="flag" size="small" :options="flagOptions" @change="reloadLoads" />
        </template>
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'loaded_at'">{{ dateTime(record.loaded_at) }}</template>
          <template v-else-if="column.key === 'plate'"><b>{{ record.bus ? record.bus.replace(/^Bus\s+/i, '') : record.plate }}</b> <span class="mut">{{ record.bus ? record.plate : record.cost_center }}</span></template>
          <template v-else-if="column.key === 'gallons'"><span :class="{ bad: Number(record.gallons) > BIG }">{{ Number(record.gallons).toFixed(1) }}</span></template>
          <template v-else-if="column.key === 'unit_price'">{{ Number(record.unit_price).toFixed(2) }}</template>
          <template v-else-if="column.key === 'amount'"><span class="fuel-ok">{{ money(record.amount) }}</span></template>
          <template v-else-if="column.key === 'odometer'">{{ record.odometer ? num(Math.round(record.odometer)) : '—' }}</template>
          <template v-else-if="column.key === 'trips'">
            <span v-if="record.trips === null" class="mut">—</span>
            <span v-else :class="{ bad: Number(record.trips) === 0 }">{{ record.trips }}</span>
          </template>
          <template v-else-if="column.key === 'billing_status'"><span :class="{ mut: !/^No/i.test(record.billing_status || '') }">{{ record.billing_status }}</span> <span class="mut">{{ record.invoice }}</span></template>
        </template>
      </DataTable>
    </a-card>
  </div>
</template>

<script setup>
/**
 * Integración -> Combustible Repsol (2026-11-30, Turismo Cautivo): Repsol has no connector, so the administration uploads
 * the fleet card's "Reporte Consumo Tarjeta" Excel here. Every file is kept; every load counts once (its dispatch note) and
 * is shared among the departures of its bus (TransportFuel::allocate) -- their fuel turns blue (validated) on every board.
 * Server: TransportFuelController.
 */
import { ref, computed, onMounted, nextTick } from 'vue';
import { message } from 'ant-design-vue';
import { UploadOutlined, DownloadOutlined, InfoCircleOutlined, DeleteOutlined, SyncOutlined } from '@ant-design/icons-vue';
import DataTable from '../../components/DataTable.vue';
import PresetRangeFilter from '../../components/PresetRangeFilter.vue';
import { useCrudTable } from '../../composables/useCrudTable';
import { useFormat } from '../../composables/useFormat';
import { useBarTitle } from '../../composables/useBarTitle';
import { useUiStore } from '../../stores/ui';
import { getActingCompanyId } from '../../lib/actingCompany';
import { sortByLabel } from '../../lib/filterOptions';
import http from '../../lib/http';

const ui = useUiStore();
const L = (en, es) => (String(ui.locale || 'en').startsWith('es') ? es : en);
useBarTitle(L('Repsol fuel', 'Combustible Repsol'));
const { date, dateTime } = useFormat();
const num = v => Number(v || 0).toLocaleString('en-US');
const money = v => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const BIG = 170;
const busy = ref('');

const crud = useCrudTable('transport/fuel', { rowsKey: 'rows', sortField: 'created_at', sortType: 'desc', limit: 20 });
const held = computed(() => crud.payload.value?.held || null);
const noBus = computed(() => crud.payload.value?.no_bus_plates || []);
const noBusFleet = computed(() => noBus.value.filter(p => p.is_bus));
const noBusAmount = computed(() => noBus.value.reduce((s, p) => s + Number(p.amount || 0), 0));
const noBusLoads = computed(() => noBus.value.reduce((s, p) => s + Number(p.n || 0), 0));
const validatedTrips = computed(() => crud.payload.value?.validated_trips || 0);
const columns = computed(() => [
  { title: L('Uploaded', 'Subido'), key: 'created_at', dataIndex: 'created_at', sorter: true, width: 132 },
  { title: L('File', 'Archivo'), key: 'original_name', dataIndex: 'original_name', sorter: true, ellipsis: { showTitle: true } },
  { title: L('Period', 'Período'), key: 'period', dataIndex: 'period_from', width: 178 },
  { title: L('Loads', 'Cargas'), key: 'rows', dataIndex: 'rows_total', width: 130 },
  { title: L('Gallons', 'Galones'), key: 'gallons', dataIndex: 'gallons', width: 90, align: 'right' },
  { title: 'S/', key: 'amount', dataIndex: 'amount', sorter: true, width: 110, align: 'right' },
  { title: L('Uploaded by', 'Subido por'), key: 'uploaded_by', dataIndex: 'uploaded_by', width: 124, ellipsis: true },
  { title: L('Actions', 'Acciones'), key: 'actions', width: 90, align: 'center' },
]);

// ---- the loads
const range = ref(null);
const vehicle = ref(undefined);
const flag = ref('all');
const flagOptions = computed(() => [
  { value: 'all', label: L('All', 'Todas') }, { value: 'idle', label: L('Fed no departure', 'Sin salida') },
  { value: 'big', label: L(`Over ${BIG} gal`, `Más de ${BIG} gal`) }, { value: 'unbilled', label: L('Not invoiced', 'No facturadas') },
]);
const loadsCrud = useCrudTable('transport/fuel/loads', {
  rowsKey: 'rows', sortField: 'loaded_at', sortType: 'desc', limit: 50,
  params: () => ({ from: range.value?.[0], to: range.value?.[1], vehicle: vehicle.value, flag: flag.value === 'all' ? undefined : flag.value }),
});
const loadsSum = computed(() => loadsCrud.payload.value?.sum || { gallons: 0, amount: 0 });
const vehicleOptions = computed(() => [
  ...sortByLabel((loadsCrud.payload.value?.vehicles || []).map(v => ({ value: String(v.id), label: `${v.name} (${v.plate_number})` }))),
  { value: 'none', label: L('Other vehicles', 'Otros vehículos') },
]);
function reloadLoads() { loadsCrud.page.value = 1; loadsCrud.fetchRows(); }
const loadColumns = computed(() => [
  { title: L('Date', 'Fecha'), key: 'loaded_at', dataIndex: 'loaded_at', sorter: true, width: 132 },
  { title: L('Vehicle', 'Vehículo'), key: 'plate', dataIndex: 'plate', sorter: true, width: 150 },
  { title: L('City', 'Ciudad'), key: 'city', dataIndex: 'city', sorter: true, width: 90 },
  { title: L('Station', 'Estación'), key: 'station', dataIndex: 'station', sorter: true, width: 120, ellipsis: true },
  { title: L('Gallons', 'Galones'), key: 'gallons', dataIndex: 'gallons', sorter: true, width: 80, align: 'right' },
  { title: L('S/ per gal', 'S/ por gal'), key: 'unit_price', dataIndex: 'unit_price', sorter: true, width: 80, align: 'right' },
  { title: 'S/', key: 'amount', dataIndex: 'amount', sorter: true, width: 96, align: 'right' },
  { title: L('Odometer', 'Kilometraje'), key: 'odometer', dataIndex: 'odometer', sorter: true, width: 96, align: 'right' },
  { title: L('Departures fed', 'Salidas'), key: 'trips', dataIndex: 'trips', sorter: true, width: 72, align: 'right' },
  { title: L('Dispatch note', 'Nota de despacho'), key: 'dispatch_note', dataIndex: 'dispatch_note', width: 130 },
  { title: L('Invoice', 'Facturación'), key: 'billing_status', dataIndex: 'billing_status', sorter: true, width: 190, ellipsis: true },
]);

// ---- upload / remove / share again
const uploading = ref(false);
async function upload(file) {
  uploading.value = true;
  try {
    const fd = new FormData();
    fd.append('file', file);
    const r = await http.postForm('transport/fuel', fd);
    const a = r.allocation || {};
    message.success(L(`${r.rows_total} loads: ${r.rows_new} new, ${r.rows_updated} changed, ${r.rows_same} already there. ${a.trips || 0} departures validated.`,
      `${r.rows_total} cargas: ${r.rows_new} nuevas, ${r.rows_updated} actualizadas, ${r.rows_same} ya estaban. ${a.trips || 0} salidas validadas.`), 8);
    await Promise.all([crud.fetchRows(), loadsCrud.fetchRows()]);
  } catch (e) {
    message.error(e?.data?.message || L('The file could not be imported.', 'No se pudo importar el archivo.'));
  } finally {
    uploading.value = false;
  }
  return false;
}
async function reallocate() {
  busy.value = 'alloc';
  try {
    const a = await http.post('transport/fuel/allocate', {});
    message.success(L(`${a.trips} departures validated with ${a.assigned} loads; ${a.unassigned} loads fed no departure.`, `${a.trips} salidas validadas con ${a.assigned} cargas; ${a.unassigned} cargas no alimentaron ninguna salida.`), 6);
    await Promise.all([crud.fetchRows(), loadsCrud.fetchRows()]);
  } catch (e) { message.error(e?.data?.message || L('It could not be done.', 'No se pudo hacer.')); } finally { busy.value = ''; }
}
// useCrudTable never fetches by itself: without this the "Files uploaded" list opened empty (2026-12-01, Mayte's meeting).
onMounted(async () => {
  // The loads open on ALL of them, newest first (the pinned ★ "this month" showed nothing on the 1st of the month).
  crud.fetchRows();
  await nextTick();
  loadsCrud.fetchRows();
});
async function downloadFile(rec) {
  try {
    const cid = getActingCompanyId();
    await http.download(`transport/fuel/${rec.id}/file${cid ? `?company_id=${cid}` : ''}`, rec.original_name);
  } catch (e) { message.error(L('The file could not be downloaded.', 'No se pudo descargar el archivo.')); }
}
async function remove(rec) {
  try {
    await http.delete(`transport/fuel/${rec.id}`);
    message.success(L('Upload removed', 'Subida quitada'));
    await Promise.all([crud.fetchRows(), loadsCrud.fetchRows()]);
  } catch (e) { message.error(e?.data?.message || L('It could not be removed.', 'No se pudo quitar.')); }
}
</script>

<style scoped>
.fuel { display: flex; flex-direction: column; gap: 10px; }
.held { display: flex; flex-wrap: wrap; gap: 6px 18px; align-items: center; font-size: 13px; padding: 6px 10px; border-radius: 6px; background: rgba(37, 99, 235, 0.07); }
.held .i { opacity: 0.6; cursor: help; }
.nobus { margin-top: 8px; font-size: 13px; }
.nobus-a { margin-left: 8px; }
.nobus-t { font-size: 12px; border-collapse: collapse; }
.nobus-t th, .nobus-t td { padding: 2px 8px; border-bottom: 1px solid rgba(0, 0, 0, 0.06); white-space: nowrap; }
.nobus-t th { text-align: left; }
.nobus-t .r { text-align: right; }
.nobus-t tr.fleet td { font-weight: 600; color: #b45309; }
.side-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px; }
.side-head h3 { margin: 0; font-size: 14px; }
.sum { font-size: 12px; opacity: 0.8; font-variant-numeric: tabular-nums; }
.nowrap { white-space: nowrap; }
.mini { margin-left: 6px; font-size: 11px; }
.c-new { color: #15803d; }
.c-upd { color: #b45309; }
.c-same { color: #6b7280; }
.n { font-variant-numeric: tabular-nums; }
.mut { opacity: 0.6; font-size: 11.5px; }
.bad { color: #dc2626; font-weight: 600; }
.acts { display: inline-flex; gap: 2px; }
.hint { font-size: 12.5px; opacity: 0.8; padding: 6px 4px 0; }
</style>
