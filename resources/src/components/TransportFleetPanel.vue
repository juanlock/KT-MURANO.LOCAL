<template>
  <!-- Flota (the user, 2026-11-27, Operaciones): the buses table that was under Programación, with the fleet's key figures
       on top. Same data as Programación (`transport/programming` -> buses: the last 30 days of Control de Embarque). -->
  <div class="fl">
    <a-spin :spinning="loading">
      <TransportStrip :items="tiles" :toggle="false" />
      <div class="fl-box">
        <div class="fl-band"><span>{{ L('BUSES', 'BUSES') }}</span>
          <a-segmented v-model:value="busSort" size="small" :options="busSortOptions" class="fl-sort" />
        </div>
        <div class="fl-scroll">
          <table class="fl-t">
            <thead>
              <tr>
                <th>Bus</th><th class="c">{{ L('Seats', 'Asientos') }}</th><th>{{ L('Where it is', 'Dónde está') }}</th><th>{{ L('Last trip', 'Último viaje') }}</th>
                <th class="c">{{ L('Trips 30 d', 'Viajes 30 d') }}</th><th class="c">{{ L('Passengers 30 d', 'Pasajeros 30 d') }}</th><th>{{ L('Occupancy 30 d', 'Ocupación 30 d') }}</th>
                <th v-if="money" class="r">{{ L('Tickets 30 d', 'Pasajes 30 d') }}</th>
                <th class="r"><a-tooltip :title="L('Repsol fleet card loads of the last 30 days (Integración -> Combustible Repsol). Click a bus for its loads.', 'Cargas de la tarjeta Repsol de los últimos 30 días (Integración -> Combustible Repsol). Clic en un bus para ver sus cargas.')"><span class="fl-h">{{ L('Fuel 30 d', 'Combustible 30 d') }}</span></a-tooltip></th>
                <th><a-tooltip :title="DRIVERS_HELP"><span class="fl-h">{{ L('Drivers', 'Conductores') }}</span></a-tooltip></th>
                <th class="c">{{ L('This week', 'Esta semana') }}</th><th>{{ L('Status', 'Estado') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="b in buses" :key="b.id" :class="{ bad: !b.ok }" class="fl-row" @click="openBus(b)">
                <td><b>{{ b.name }}</b> <small>{{ b.plate }}</small></td>
                <td class="c">{{ b.seats || '—' }}</td>
                <td>{{ place(b.where) }}<small v-if="b.idle_days !== null"> · {{ b.idle_days === 0 ? L('today', 'hoy') : L(`${b.idle_days} d ago`, `hace ${b.idle_days} d`) }}</small></td>
                <td><small>{{ b.last ? fmt.dateTime(b.last) : '—' }} {{ b.last_route || '' }}</small></td>
                <td class="c">{{ b.trips }}</td>
                <td class="c">{{ b.pax }}</td>
                <td><div class="fl-occ"><div class="fl-bar"><i :style="{ width: occW(b), background: occColor(b) }" /></div><span>{{ b.occupancy !== null ? Math.round(b.occupancy * 100) + ' %' : '—' }}</span></div></td>
                <td v-if="money" class="r">{{ b.amount ? 'S/ ' + money0(b.amount) : '—' }}</td>
                <td class="r"><template v-if="fuelOf(b).loads"><b class="fuel-ok">{{ fuel.money ? 'S/ ' + money0(fuelOf(b).amount) : money0(fuelOf(b).gallons) + ' gal' }}</b> <small>{{ fuelOf(b).loads }} {{ L('loads', 'cargas') }}</small></template><small v-else>—</small></td>
                <td><a-tooltip v-if="fuelOf(b).drivers_n" :title="fuelOf(b).drivers.join(', ')"><span>{{ fuelOf(b).drivers_n }} · {{ fuelOf(b).drivers[0] }}<template v-if="fuelOf(b).drivers_n > 1">…</template></span></a-tooltip><small v-else :title="DRIVERS_HELP">{{ L('no data', 'sin dato') }}</small></td>
                <td class="c">{{ b.week_sure }}<small v-if="b.week_usual" :title="L('in the base timetable', 'en el horario base')"> +{{ b.week_usual }}</small></td>
                <td>
                  <span v-if="!b.alerts.length" class="fl-ok">{{ L('Available', 'Disponible') }}</span>
                  <span v-for="(a, i) in b.alerts" :key="i" class="fl-al" :class="a[0]">{{ a[1] }}</span>
                </td>
              </tr>
              <tr v-if="!buses.length"><td :colspan="money ? 12 : 11" class="fl-empty">{{ L('No buses.', 'No hay buses.') }}</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </a-spin>

    <!-- One bus's Repsol loads (the user, 2026-11-30): cards with its km, then every load -- where, who served it, QR or
         card, odometer and who drove it. TransportFuelController::vehicle. -->
    <a-modal v-model:open="busOpen" :footer="null" width="96vw" :style="{ top: '16px', maxWidth: '1400px' }"
      :title="busData ? `${busData.bus.name} · ${busData.bus.plate_number}${busData.bus.model ? ' · ' + busData.bus.model : ''} · ${L('fuel of the last 30 days', 'combustible de los últimos 30 días')}` : ''">
      <a-spin :spinning="busLoading">
        <template v-if="busData">
          <TransportStrip :items="busTiles" :toggle="false" />
          <a-empty v-if="!busData.rows.length" :description="L('No Repsol loads for this bus in the last 30 days.', 'Sin cargas de Repsol para este bus en los últimos 30 días.')" />
          <div v-else class="fl-scroll fl-modal">
            <table class="fl-t">
              <thead>
                <tr>
                  <th>{{ L('Date', 'Fecha') }}</th><th>{{ L('Branch / station', 'Sucursal / estación') }}</th><th class="r">Gal</th>
                  <th v-if="busData.money" class="r">{{ L('S/ per gal', 'S/ por gal') }}</th><th v-if="busData.money" class="r">{{ L('Amount', 'Importe') }}</th>
                  <th>{{ L('Served by', 'Lo atendió') }}</th><th>{{ L('Card', 'Tarjeta') }}</th><th class="r">{{ L('Odometer', 'Kilometraje') }}</th>
                  <th>{{ L('Driver', 'Conductor') }}</th><th>{{ L('Departures it fed', 'Salidas que alimentó') }}</th><th>{{ L('Dispatch / invoice', 'Despacho / factura') }}</th><th>{{ L('Alert', 'Alerta') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in busData.rows" :key="r.id" :class="{ bad: r.why.length }">
                  <td>{{ fmt.dateTime(r.at) }}<small v-if="r.hours != null"> · {{ L(`${r.hours} h after`, `${r.hours} h después`) }}</small></td>
                  <td>{{ r.city }} <small>· {{ r.station }}</small></td>
                  <td class="r">{{ Number(r.gallons).toFixed(1) }}</td>
                  <td v-if="busData.money" class="r">{{ Number(r.unit_price).toFixed(2) }}</td>
                  <td v-if="busData.money" class="r"><b class="fuel-ok">{{ money0(r.amount) }}</b></td>
                  <td>{{ titleCase(r.seller) || '—' }}</td>
                  <td><span class="fl-tag" :class="{ qr: r.identification === 'QR' }">{{ r.identification === 'QR' ? 'QR' : L('Card', 'Tarjeta física') }}</span><small v-if="r.channel === 'Manual'"> · {{ L('manual', 'manual') }}</small></td>
                  <td class="r">{{ r.odometer ? money0(r.odometer) : '—' }}</td>
                  <td><template v-if="r.drivers.length">{{ r.drivers.join(', ') }} <small>{{ r.driver_from === 'repsol' ? 'Repsol' : L('departure', 'salida') }}</small></template><small v-else :title="DRIVERS_HELP">{{ L('no data', 'sin dato') }}</small></td>
                  <td><small v-if="!r.trips.length">—</small><div v-for="(t, i) in r.trips" :key="i"><small>{{ fmt.dateTime(t.at) }} {{ t.route }}</small></div></td>
                  <td><small>{{ r.dispatch_note }}<br>{{ r.invoice || r.billing_status }}</small></td>
                  <td><span v-for="w in r.why" :key="w" class="fl-al bad">{{ whyName(w, r) }}</span></td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </a-spin>
    </a-modal>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import dayjs from 'dayjs';
import { message } from 'ant-design-vue';
import http from '../lib/http';
import TransportStrip from './TransportStrip.vue';
import { useFormat } from '../composables/useFormat';
import { useUiStore } from '../stores/ui';
import { useAuthStore } from '../stores/auth';

const ui = useUiStore();
const auth = useAuthStore();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (e, s) => (es.value ? s : e);
const fmt = useFormat();
const money = computed(() => auth.can?.('transport_profit') ?? false);
const money0 = n => Math.round(Number(n || 0)).toLocaleString('es-PE');
const place = w => (w ? (w === 'LIMA' ? 'Lima' : w.charAt(0) + w.slice(1).toLowerCase()) : '—');

const data = ref({ buses: [] });
const loading = ref(false);
async function load() {
  loading.value = true;
  try { data.value = await http.get('transport/programming', { start: dayjs().format('YYYY-MM-DD') }); } catch (e) { message.error(e?.data?.message || L('Could not load.', 'No se pudo cargar.')); }
  loading.value = false;
}
onMounted(load);

// ---- fuel and drivers per bus (2026-11-30): Repsol's loads of the last 30 days, the pilots of its departures.
const fuel = ref({ buses: {}, money: false });
async function loadFuel() {
  try { fuel.value = await http.get('transport/fuel/fleet', { days: 30 }); } catch (e) { fuel.value = { buses: {}, money: false }; }
}
onMounted(loadFuel);
const fuelOf = b => fuel.value.buses?.[b.id] || { loads: 0, drivers: [], drivers_n: 0 };
const DRIVERS_HELP = computed(() => L('The pilots of its departures. No data yet: AuraSoft does not send the pilot and Repsol\'s report brings the driver column empty (asked to Mayte in the project).',
  'Los pilotos de sus salidas. Aún sin dato: AuraSoft no envía el piloto y el reporte de Repsol trae vacía la columna conductor (preguntado a Mayte en el proyecto).'));
const busOpen = ref(false);
const busLoading = ref(false);
const busData = ref(null);
async function openBus(b) {
  busOpen.value = true;
  busLoading.value = true;
  busData.value = null;
  try { busData.value = await http.get(`transport/fuel/vehicle/${b.id}`, { days: 30 }); } catch (e) { message.error(e?.data?.message || L('Could not load.', 'No se pudo cargar.')); busOpen.value = false; }
  busLoading.value = false;
}
const titleCase = s => String(s || '').toLowerCase().replace(/(^|\s)\S/g, x => x.toUpperCase());
const whyName = (w, r) => ({ close: L(`${r.hours} h after the one before`, `${r.hours} h después de la anterior`), big: L('over 170 gal', 'más de 170 gal'), idle: L('fed no departure', 'no alimentó ninguna salida') }[w] || w);
// The help cards above the loads: the km the bus ran and what its odometer says.
const busTiles = computed(() => {
  const c = busData.value?.cards || {};
  const m = busData.value?.money;
  const t = [
    { label: L('Loads', 'Cargas'), value: c.loads ?? 0, help: L(`${c.qr || 0} by QR, ${(c.loads || 0) - (c.qr || 0)} with the physical card; ${c.manual || 0} recorded by hand at the station.`, `${c.qr || 0} con QR, ${(c.loads || 0) - (c.qr || 0)} con tarjeta física; ${c.manual || 0} registradas a mano en el grifo.`) },
    { label: L('Gallons', 'Galones'), value: money0(c.gallons) },
  ];
  if (m) t.push({ label: L('Fuel', 'Combustible'), value: 'S/ ' + money0(c.amount) });
  t.push(
    { label: L('Km run', 'Km recorridos'), value: money0(c.km_run), help: L(`The routes' km of its ${c.trips || 0} departures in the period.`, `Los km de ruta de sus ${c.trips || 0} salidas del período.`) },
    { label: L('Km per gallon', 'Km por galón'), value: c.km_gal ?? '—', help: L('Km of the departures fed by Repsol loads ÷ their gallons. The fleet does about 11.5.', 'Km de las salidas que alimentaron las cargas de Repsol ÷ sus galones. La flota hace unos 11.5.') },
  );
  if (m) t.push({ label: L('S/ per km', 'S/ por km'), value: c.per_km != null ? 'S/ ' + Number(c.per_km).toFixed(2) : '—' });
  t.push(
    { label: L('Odometer', 'Kilometraje'), value: c.odo_last ? money0(c.odo_last) : '—', level: c.odo_ok < (c.odo_total || 0) / 2 ? 'warn' : null,
      help: L(`Last reliable odometer typed at the station. ${c.odo_ok || 0} of ${c.odo_total || 0} loads have a usable one${c.odo_km ? `; it shows ${money0(c.odo_km)} km in the period` : ''}. The station often types 0, 1 or extra digits.`,
        `Último kilometraje confiable escrito en el grifo. ${c.odo_ok || 0} de ${c.odo_total || 0} cargas tienen uno utilizable${c.odo_km ? `; marca ${money0(c.odo_km)} km en el período` : ''}. En el grifo suelen escribir 0, 1 o dígitos de más.`) },
    { label: L('Driver known', 'Con conductor'), value: `${c.drivers_known || 0}/${c.loads || 0}`, help: DRIVERS_HELP.value },
    { label: L('Alerts', 'Alertas'), value: c.anomalies || 0, level: c.anomalies ? 'warn' : 'ok' },
  );
  return t;
});

const busSort = ref('most');
const busSortOptions = computed(() => [{ value: 'most', label: L('Most used', 'Más usados') }, { value: 'least', label: L('Least used', 'Menos usados') },
  { value: 'where', label: L('By place', 'Por lugar') }, { value: 'status', label: L('Status', 'Estado') }]);
const buses = computed(() => {
  const list = [...(data.value.buses || [])];
  const by = { most: (a, b) => b.trips - a.trips, least: (a, b) => a.trips - b.trips, where: (a, b) => String(a.where).localeCompare(String(b.where)) || b.trips - a.trips,
    status: (a, b) => Number(a.ok) - Number(b.ok) || b.alerts.length - a.alerts.length };
  return list.sort(by[busSort.value]);
});
const occW = b => (b.occupancy !== null ? Math.min(100, Math.round(b.occupancy * 100)) + '%' : '0%');
// Power BI colours: green full, blue fair, orange low.
const occColor = b => (b.occupancy === null ? '#c8c6c4' : b.occupancy >= 0.8 ? '#1AAB40' : b.occupancy >= 0.55 ? '#118DFF' : '#E66C37');

const tiles = computed(() => {
  const list = data.value.buses || [];
  const used = list.filter(b => b.trips > 0);
  const trips = list.reduce((n, b) => n + b.trips, 0);
  const seatTrips = list.reduce((n, b) => n + b.trips * (b.seats || 0), 0);
  const pax = list.reduce((n, b) => n + b.pax, 0);
  const idle = list.filter(b => b.idle_days === null || b.idle_days >= 3).length;
  const t = [
    { label: L('Buses', 'Buses'), value: list.length },
    { label: L('Available', 'Disponibles'), value: list.filter(b => b.ok).length },
    { label: L('With alerts', 'Con alertas'), value: list.filter(b => b.alerts.length).length },
    { label: L('Idle 3+ days', 'Parados 3+ días'), value: idle },
    { label: L('Trips 30 d', 'Viajes 30 d'), value: trips.toLocaleString('es-PE') },
    { label: L('Trips per bus', 'Viajes por bus'), value: used.length ? (trips / used.length).toFixed(1) : '—' },
    { label: L('Occupancy 30 d', 'Ocupación 30 d'), value: seatTrips ? `${Math.round((pax / seatTrips) * 100)} %` : '—' },
  ];
  if (money.value) t.push({ label: L('Tickets 30 d', 'Pasajes 30 d'), value: `S/ ${money0(list.reduce((n, b) => n + b.amount, 0))}` });
  return t;
});
</script>

<style scoped>
.fl-box { margin-top: 8px; border: 1px solid #e1e4e8; border-radius: 8px; overflow: hidden; background: #fff; }
.fl-band { display: flex; align-items: center; gap: 10px; padding: 6px 12px; background: #f3f4f6; border-bottom: 1px solid #e1e4e8; }
.fl-band span { font-size: 12px; font-weight: 800; letter-spacing: .12em; color: #12239e; }
.fl-sort { margin-left: auto; }
.fl-scroll { overflow: auto; max-height: calc(100vh - 360px); }
.fl-t { width: 100%; border-collapse: collapse; font-size: 12.5px; color: #252423; }
.fl-t th { position: sticky; top: 0; background: #fafbfc; text-align: left; font-size: 11px; color: #605e5c; padding: 6px 10px; border-bottom: 1px solid #e1e4e8; font-weight: 600; white-space: nowrap; }
.fl-t td { padding: 4px 10px; border-bottom: 1px solid #f0f1f3; white-space: nowrap; font-variant-numeric: tabular-nums; }
.fl-t td small { color: #98a2b3; }
.fl-t .c { text-align: center; }
.fl-t .r { text-align: right; }
.fl-t tr.bad td { background: rgba(214, 69, 80, 0.08); }
.fl-t tbody tr:hover td { background: #f5f8fc; }
.fl-occ { display: flex; align-items: center; gap: 6px; max-width: 170px; }
.fl-occ span { font-size: 11px; color: #605e5c; min-width: 34px; }
.fl-bar { position: relative; flex: 1; height: 5px; background: #eef1f5; border-radius: 3px; overflow: hidden; }
.fl-bar i { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 3px; }
.fl-ok { font-size: 11px; color: #1aab40; font-weight: 600; }
.fl-al { font-size: 10.5px; border-radius: 4px; padding: 0 5px; margin-right: 4px; }
.fl-al.bad { background: #fde8e8; color: #b42318; }
.fl-al.warn { background: #fff1e0; color: #b45f06; }
.fl-empty { text-align: center; color: #98a2b3; padding: 24px; }
.fl-row { cursor: pointer; }
.fl-h { cursor: help; border-bottom: 1px dotted #98a2b3; }
.fl-modal { margin-top: 8px; max-height: calc(100vh - 280px); border: 1px solid #e1e4e8; border-radius: 8px; }
.fl-tag { font-size: 10.5px; border-radius: 4px; padding: 0 5px; background: #eef1f5; color: #475467; }
.fl-tag.qr { background: #e0f0ff; color: #0b6bcb; }
</style>
