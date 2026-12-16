<template>
  <!-- One line on top of a board (user's request, 2026-11-25: "ponle títulos acorde a de dónde lo saca y si usa filtros"):
       the board's name, where its figures come from (with AuraSoft's latest file) and the filters it follows. The whole
       detail in the (i) popup, so the board still fits one screen. -->
  <!-- Each board's purpose at its foot, on a tinted background (the user, 2026-11-26). -->
  <div v-if="goal" class="rsb-goal"><b>{{ info.title }}:</b> {{ goal }}</div>
  <!-- Which Jelaf menu and option fills the board (user, 2026-12-15: "en cada tablero, en la parte de abajo, de qué menú,
       opción de Jelaf se usa para llenar esta información"). -->
  <div class="rsb-jelaf"><b>Jelaf:</b> {{ jelafLine }}</div>
  <!-- Not live (user, 2026-12-16: "un mensaje abajo de cada tablero que no tiene la información al momento ... la última
       actualización, en un texto rojo negritas"). -->
  <!-- Which days the filter covers (user, 2026-12-16: "cuando uno selecciona 7 días, de qué día a qué día"). -->
  <div v-if="periodText" class="rsb-period">📅 {{ periodText }}</div>
  <div v-if="freshText" class="rsb-fresh">⏱ {{ freshText }}</div>
  <div v-if="!noLine" class="rsb">
    <span class="rsb-title">{{ info.title }}</span>
    <span class="rsb-sep">·</span>
    <span class="rsb-lbl">{{ es ? 'Fuente:' : 'Source:' }}</span>
    <span class="rsb-val">{{ info.source }}</span>
    <span class="rsb-sep">·</span>
    <span class="rsb-lbl">{{ es ? 'Filtro:' : 'Filter:' }}</span>
    <span class="rsb-val">{{ filterText }}</span>
    <a-tooltip placement="bottomLeft" overlay-class-name="rsb-tip">
      <template #title>
        <div class="rsb-tip-body">
          <div><b>{{ info.title }}</b></div>
          <div>{{ info.source }}</div>
          <div v-for="(f, i) in files" :key="i" class="rsb-file">
            📄 {{ f.label }}: <template v-if="f.name">{{ f.name }} — {{ es ? 'subido' : 'uploaded' }} {{ fmt.dateTime(f.at) }}<template v-if="f.by"> ({{ f.by }})</template>.
              {{ es ? 'Datos del' : 'Data from' }} {{ fmt.date(f.from) }} {{ es ? 'al' : 'to' }} {{ fmt.date(f.to) }}</template>
            <template v-else>{{ es ? 'todavía no se subió ningún archivo' : 'no file uploaded yet' }}</template>
            <div v-if="f.periods.length > 1" class="rsb-per">
              {{ es ? 'Fechas con archivo:' : 'Dates with a file:' }}
              <span v-for="(p, j) in f.periods" :key="j">{{ j ? '; ' : ' ' }}{{ fmt.date(p.from) }} – {{ fmt.date(p.to) }}</span>
            </div>
          </div>
          <div v-if="info.files.includes('production')" class="rsb-per">{{ es
            ? 'Las fechas sin «Reporte producción por bus» vienen del reporte del día del cliente: solo pasajeros y monto, sin encomiendas ni exceso.'
            : 'Dates without a «Production per bus» file come from the client\'s daily report: passengers and amount only, no parcels or excess.' }}</div>
          <div style="margin-top: 4px">{{ es ? 'Filtro:' : 'Filter:' }} {{ filterText }}</div>
          <div v-if="info.note">{{ info.note }}</div>
        </div>
      </template>
      <InfoCircleOutlined class="rsb-i" />
    </a-tooltip>
  </div>
</template>

<script>
const cache = { p: null, at: 0 };
const fresh = { p: null, at: 0 };
</script>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { InfoCircleOutlined } from '@ant-design/icons-vue';
import dayjs from 'dayjs';
import http from '../lib/http';
import { useFormat } from '../composables/useFormat';
import { useUiStore } from '../stores/ui';

const props = defineProps({
  board: { type: String, required: true }, // the dashboard tab key
  range: { type: Array, default: null }, // [from, to] YYYY-MM-DD; null = all dates
  // Only the goal, without the "Fuente / Filtro" line (2026-11-27: off on every board, the user: "saca la línea que se repite abajo"; the source and dates stay in the boards' own notes).
  noLine: { type: Boolean, default: true },
});

const fmt = useFormat();
const es = computed(() => useUiStore().locale === 'es');
const L = (e, s) => (es.value ? s : e);

// Shared by the bars opened within a minute (each tab mounts its own): one request.
const sources = ref(null);
onMounted(async () => {
  if (!cache.p || Date.now() - cache.at > 60000) { cache.at = Date.now(); cache.p = http.get('transport/report-sources').catch(() => ({})); }
  const r = await cache.p;
  sources.value = r?.sources || {};
  if (!fresh.p || Date.now() - fresh.at > 60000) { fresh.at = Date.now(); fresh.p = http.get('transport/jelaf-freshness').catch(() => ({})); }
  freshAt.value = await fresh.p;
});
const freshAt = ref(null);

const AURA = {
  production: () => L('AuraSoft "Production per bus" report', 'AuraSoft «Reporte producción por bus»'),
  liquidation: () => L('AuraSoft "General settlement"', 'AuraSoft «Liquidación General»'),
  detail: () => L('AuraSoft "Detailed settlement"', 'AuraSoft «Liquidación Detallada»'),
  parcels: () => L('AuraSoft "Parcels to deliver" kardex', 'AuraSoft «Kardex de encomiendas por entregar»'),
};
const MURANO_TRIPS = () => L('Murano departures (loaded from AuraSoft\'s production report)', 'salidas de Murano (cargadas del «Reporte producción por bus» de AuraSoft)');

// What each board reads and which date it follows: range = the period, day = the period's last day, none = the current state.
const BOARDS = {
  transport_daysales: { t: ['Sales', 'Ventas'], s: () => `${AURA.production()} + ${L('fuel and tolls typed in Murano', 'combustible y peajes registrados en Murano')}`, files: ['production'], date: 'range' },
  transport_production: { t: ['Production per bus', 'Producción por bus'], s: () => `${AURA.production()} + ${L('fuel and tolls typed in Murano', 'combustible y peajes registrados en Murano')}`, files: ['production'], date: 'range' },
  transport_pointsales: { t: ['Sales by point of sale', 'Ventas por punto de venta'], s: () => AURA.liquidation(), files: ['liquidation'], date: 'range' },
  transport_cashbook: { t: ['Cash and customers', 'Caja y clientes'], s: () => AURA.detail(), files: ['detail'], date: 'range' },
  transport_customers: { t: ['Passengers', 'Pasajeros'], s: () => `${AURA.detail()} (${L('DNI / RUC of each sale', 'DNI / RUC de cada venta')})`, files: ['detail'], date: 'range' },
  transport_aura_parcels: { t: ['Parcels', 'Encomiendas'], s: () => AURA.parcels(), files: ['parcels'], date: 'none',
    n: () => L('It shows the latest kardex uploaded per branch; the date filter does not apply.', 'Muestra el último kardex subido de cada sucursal; el filtro de fechas no se aplica.') },
  transport_fleet: { t: ['Fleet', 'Flota'], s: () => L('Jelaf\'s Control de Embarque of the last 30 days + the fleet\'s papers and workshop jobs', 'el Control de Embarque de Jelaf de los últimos 30 días + los papeles y trabajos de taller de la flota'), files: [], date: 'none',
    n: () => L('Always the last 30 days; the date filter does not apply.', 'Siempre los últimos 30 días; el filtro de fechas no se aplica.') },
  transport_programming: { t: ['Programming', 'Programación'], s: () => L('the plan of Programación de buses + Jelaf\'s Control de Embarque (seats sold ahead, every night for the next 14 days)', 'el plan de Programación de buses + el Control de Embarque de Jelaf (pasajes vendidos por adelantado, cada noche para los próximos 14 días)'), files: [], date: 'none',
    n: () => L('Its own week picker is inside the board; the forecast uses the 2026 sales curve.', 'La semana se elige dentro del tablero; el pronóstico usa la curva de ventas de 2026.') },
  transport_departures: { t: ['Departures report', 'Reporte de salidas'], s: () => MURANO_TRIPS(), files: ['production'], date: 'day',
    n: () => L('Its own agency filter is inside the board.', 'El filtro de agencia está dentro del tablero.') },
  transport_outlook: { t: ['Operations outlook', 'Mando operativo'], s: () => L('Jelaf seats sold ahead (Control de Embarque, every night) + the expenses of each route (last 30 days)', 'pasajes vendidos por adelantado de Jelaf (Control de Embarque, cada noche) + los egresos de cada ruta (últimos 30 días)'), files: [], date: 'none',
    n: () => L('Always from today on; the date filter does not apply.', 'Siempre de hoy en adelante; el filtro de fechas no se aplica.') },
  transport_owner: { t: ['Business summary', 'Resumen del negocio'], s: () => `${MURANO_TRIPS()} + ${L('the buses\' costs in Murano', 'los costos de los buses en Murano')}`, files: ['production'], date: 'range' },
  transport_profit: { t: ['Profit by route', 'Rentabilidad por ruta'], s: () => `${MURANO_TRIPS()} + ${L('costs in Murano (payroll, fuel, tolls, maintenance)', 'costos en Murano (planilla, combustible, peajes, mantenimiento)')}`, files: ['production'], date: 'range' },
  transport_suppliers: { t: ['Suppliers', 'Proveedores'], s: () => L('Supplier invoices (Back Office -> Facturas de proveedores) -- dollars in soles at each invoice\'s rate; what is owed, as of today', 'Facturas de proveedores (Back Office -> Facturas de proveedores) -- dólares en soles al tipo de cambio de cada factura; lo que se debe, a hoy'), files: [], date: 'range' },
  transport_payables: { t: ['Billing', 'Facturación'], s: () => L('Supplier invoices (Back Office -> Facturas de proveedores; Mayte\'s «PAGO DE PROVEEDORES» workbook imported) -- dollars in soles at each invoice\'s rate', 'Facturas de proveedores (Back Office -> Facturas de proveedores; libro «PAGO DE PROVEEDORES» de Mayte importado) -- dólares en soles al tipo de cambio de cada factura'), files: [], date: 'range' },
  transport_fuel: { t: ['Fuel', 'Combustible'], s: () => L('Repsol fleet card «Reporte Consumo Tarjeta» (uploaded by hand in Integración -> Combustible Repsol) + the departures\' costs', 'Tarjeta de flota Repsol «Reporte Consumo Tarjeta» (se sube a mano en Integración -> Combustible Repsol) + egresos de las salidas'), files: [], date: 'range' },
  transport_expenses: { t: ['Expenses', 'Gastos'], s: () => L('Murano: the departures\' costs + Accounting -> Expenses of the agencies', 'Murano: costos de las salidas + Contabilidad -> Gastos de las agencias'), files: [], date: 'range' },
  transport_indicators: { t: ['Indicators', 'Indicadores'], s: () => `${MURANO_TRIPS()} + ${L('costs in Murano', 'costos en Murano')}`, files: ['production'], date: 'range' },
  transport_risks: { t: ['Risks', 'Riesgos'], s: () => `${MURANO_TRIPS()} + ${L('costs in Murano', 'costos en Murano')}`, files: ['production'], date: 'range',
    n: () => L('The risk thresholds are ours, not yet confirmed by the owner.', 'Los umbrales de riesgo son nuestros, aún sin confirmar por el dueño.') },
  transport_parcels: { t: ['Parcels', 'Encomiendas'], s: () => L('Murano parcels (registered in Murano or loaded with the departures)', 'encomiendas de Murano (registradas en Murano o cargadas con las salidas)'), files: ['production'], date: 'range',
    n: () => L('Its own agency filter is inside the board.', 'El filtro de agencia está dentro del tablero.') },
  transport_claims: { t: ['Complaints', 'Reclamos'], s: () => L('Murano Forms: the complaints book (the website\'s form)', 'Formularios de Murano: el libro de reclamaciones (formulario del website)'), files: [], date: 'range' },
  transport_contacts: { t: ['Contact us', 'Contáctenos'], s: () => L('Murano Forms: the website\'s contact form', 'Formularios de Murano: el formulario de contacto del website'), files: [], date: 'range' },
  transport_monitor: { t: ['BusTrack', 'BusTrack'], s: () => L('the pilots\' reports in My trip and the phones\' GPS', 'los reportes de los pilotos en «Mi viaje» y el GPS de sus teléfonos'), files: [], date: 'none',
    n: () => L('Its own day picker is inside the board.', 'El día se elige dentro del tablero.') },
  transport_channels: { t: ['Channels', 'Canales'], s: () => L('Jelaf reports downloaded every night', 'reportes de Jelaf bajados cada noche'), files: [], date: 'range' },
  transport_refunds: { t: ['Refunds and changes', 'Devoluciones y cambios'], s: () => L('Jelaf reports downloaded every night', 'reportes de Jelaf bajados cada noche'), files: [], date: 'range' },
  transport_units: { t: ['Bus settlement', 'Liquidación por bus'], s: () => L('Jelaf reports downloaded every night', 'reportes de Jelaf bajados cada noche'), files: [], date: 'range' },
  transport_roster: { t: ['Roster', 'Rol de salidas'], s: () => L('Jelaf Programación, downloaded every night and during the day', 'Jelaf Programación, bajado cada noche y durante el día'), files: [], date: 'range' },
  transport_hr: { t: ['Staff', 'Personal'], s: () => L('Murano HR', 'Recursos Humanos de Murano'), files: [], date: 'none' },
  transport: { t: ['Agencies', 'Agencias'], s: () => L('Murano departures, buses and crews', 'salidas, buses y tripulaciones de Murano'), files: [], date: 'range' },
};

// What each board is for (the user, 2026-11-26: "cada tablero debe mostrar abajo su objetivo").
const GOALS = {
  transport_daysales: ['shows how much each departure sold on the selected day or days, Lima and Chiclayo side by side, like the daily sales report; a period shows one row per day and a click opens that day.', 'muestra cuánto vendió cada salida en el día o los días seleccionados, Lima y Chiclayo lado a lado, como el reporte diario de ventas; un período muestra una fila por día y un clic abre ese día.'],
  transport_production: ['sums up per bus and period the tickets, parcels, excess, tolls and fuel, to know how much each unit produced.', 'resume por bus y período los pasajes, encomiendas, exceso, peajes y combustible, para saber cuánto produjo cada unidad.'],
  transport_pointsales: ['shows how much each point of sale and each cashier sold, and the cash each one hands in.', 'muestra cuánto vendió cada punto de venta y cada cajero, y el efectivo que entrega cada uno.'],
  transport_cashbook: ['shows the cash movements (income, expenses, cards) and the customers with the DNI / RUC of each sale.', 'muestra los movimientos de caja (ingresos, egresos, tarjetas) y los clientes con el DNI / RUC de cada venta.'],
  transport_customers: ['shows who buys, how much and how often, from the sales with DNI / RUC.', 'muestra quiénes compran, cuánto y cada cuánto, a partir de las ventas con DNI / RUC.'],
  transport_aura_parcels: ['shows the parcels still to deliver at each branch, from the latest kardex uploaded.', 'muestra las encomiendas pendientes de entregar en cada sucursal, según el último kardex subido.'],
  transport_departures: ['is each agency\'s daily departures report (bus, boarding points, passengers, amount), as the company keeps it in Excel.', 'es el reporte diario de salidas de cada agencia (bus, embarques, pasajeros, monto), como la empresa lo lleva en su Excel.'],
  transport_outlook: ['prevents the loss before it happens: it looks at every departure of today and the next days (the weeks up to 14 days) and says which ones will lose money if they leave as they are.', 'sirve para evitar la pérdida antes de que pase: mira cada salida de hoy y los próximos días (las semanas hasta 14 días) y dice cuáles van a perder dinero si salen como están.'],
  transport_owner: ['shows how the business is going: income, expenses and profit of the period, by day or month, and where the money comes from.', 'muestra cómo va el negocio: ingresos, egresos y ganancia del período, por día o por mes, y de dónde viene el dinero.'],
  transport_profit: ['shows per route and per departure whether it made or lost money, with its income and expenses.', 'muestra por ruta y por salida si ganó o perdió dinero, con sus ingresos y egresos.'],
  transport_payables: ['shows the supplier invoices received and paid, the monthly spend split into fuel, maintenance and services, what falls due week by week so the payments can be planned, the main suppliers and the maintenance of each bus.', 'muestra las facturas de proveedores recibidas y pagadas, el gasto mensual separado en combustible, mantenimiento y servicios, lo que vence semana a semana para programar los pagos, los principales proveedores y el mantenimiento de cada bus.'],
  transport_suppliers: ['shows the suppliers: the most used, who is owed the most today, the spend per day, week or month with how many suppliers, and each type of service with its suppliers and how much it depends on the main one.', 'muestra los proveedores: los más consumidos, a quién más se le debe hoy, el consumo por día, semana o mes con cuántos proveedores, y cada tipo de servicio con sus proveedores y cuánto depende del principal.'],
  transport_fuel: ['shows what the fuel really costs (Repsol\'s loads), how the gallon\'s price moves the profit, each bus\'s loading rhythm and anomalies, the fuel per route and per passenger and the km per gallon of each bus.', 'muestra lo que de verdad cuesta el combustible (cargas de Repsol), cómo el precio del galón mueve la ganancia, el ritmo de carga y las anomalías de cada bus, el combustible por tramo y por pasajero y los km por galón de cada bus.'],
  transport_expenses: ['shows where the money goes: the departures\' costs and the agencies\' expenses, their trend and the comparison with the period before.', 'muestra en qué se va el dinero: los egresos de las salidas y de las agencias, su tendencia y la comparación con el período anterior.'],
  transport_indicators: ['shows the operation\'s key figures (occupancy, income per passenger, cost per km) and how they move.', 'muestra los indicadores clave de la operación (ocupación, ingreso por pasajero, costo por km) y cómo evolucionan.'],
  transport_risks: ['points out the routes, buses and departures that put the profit at risk.', 'señala las rutas, buses y salidas que ponen en riesgo la ganancia.'],
  transport_parcels: ['shows the parcels sent per agency and their income.', 'muestra las encomiendas enviadas por agencia y su ingreso.'],
  transport_contacts: ['shows what people ask most through the website, who is still waiting for an answer and how fast they are attended, and lets each topic answer by itself.', 'muestra qué es lo que más pregunta la gente por el website, quién sigue esperando respuesta y qué tan rápido se atiende, y permite que cada motivo se responda solo.'],
  transport_claims: ['shows how many complaints there are, why and at which agency, and whether the service gets better or worse (complaints per 1,000 passengers).', 'muestra cuántos reclamos hay, por qué y en qué agencia, y si el servicio mejora o empeora (reclamos por cada 1,000 pasajeros).'],
  transport_monitor: ['follows live the buses on the road (the pilot\'s phone GPS), their delay and their departure and arrival reports.', 'sigue en vivo los buses en ruta (GPS del celular del piloto), su atraso y sus reportes de salida y llegada.'],
  transport: ['shows each agency with its departures, terminals and incidents, the fleet right now and the routes with distance, time, tolls and fuel.', 'muestra cada agencia con sus salidas, terminales e incidencias, la flota de ahora y las rutas con su distancia, tiempo, peajes y combustible.'],
  transport_fleet: ['is for knowing each bus: how much it is used, where it is, how full it travels and what keeps it off the road (workshop, papers due), to pick the right one when programming.', 'sirve para conocer cada bus: cuánto se usa, dónde está, qué tan lleno viaja y qué lo saca de la ruta (taller, papeles por vencer), para escoger el adecuado al programar.'],
  transport_channels: ['shows how the tickets are sold: by channel, point of sale, payment and cashier, what each channel costs in commission, and the online sales per platform.', 'muestra cómo se venden los pasajes: por canal, punto de venta, forma de pago y cajero, cuánto cuesta cada canal en comisión, y las ventas por internet por plataforma.'],
  transport_refunds: ['shows the money that goes back or changes: credit notes, refunds, open-date tickets, postponed tickets and documents still to collect.', 'muestra el dinero que se devuelve o cambia: notas de crédito, reintegros, fecha abierta, boletos postergados y documentos por cobrar.'],
  transport_roster: ['shows who drives each departure, the departures without a pilot (gone and in the next 7 days), each pilot\'s load and when each bus is free.', 'muestra quién maneja cada salida, las salidas sin piloto (ya partidas y de los próximos 7 días), la carga de cada piloto y cuándo queda libre cada bus.'],
  transport_units: ['shows what each bus produced in Jelaf\'s settlement: tickets and parcels, the commission taken off and the net, per bus, destination and day.', 'muestra lo que produjo cada bus según la liquidación de Jelaf: pasajes y encomiendas, la comisión descontada y el neto, por bus, destino y día.'],
  transport_programming: ['is for programming the buses: the week with what each departure sold and is expected to carry, whether it made or lost money, and changing bus, time or terminal per date.', 'sirve para programar los buses: muestra la semana con lo vendido y lo esperado de cada salida, si ganó o perdió dinero, y permite cambiar bus, hora o terminal por fecha.'],
};
const goal = computed(() => (GOALS[props.board] ? L(...GOALS[props.board]) : ''));

// Jelaf menu -> option behind each board. RG = Reporte Gerencial (scautivo.2jelaf.net.pe); GX = in Jelaf but hidden in
// the user's menu (Jelaf's own number); PROG = Jelaf SoftProgramación; LIQ = tscautivo.jelaf.net.pe, uploaded by hand.
const RG = 'Reporte Gerencial';
const J = {
  G01: `${RG} → G01 Reporte Producción Para Bus`, G02: `${RG} → G02 Reporte Ventas Web`, G03: `${RG} → G03 Liquidación Detallada Excesos`,
  G04: `${RG} → G04 Tarjetas de Crédito (venta y encomiendas)`, G05: `${RG} → G05 Pasajeros Frecuentes`, G06: `${RG} → G06 Documentos Anulados`,
  G07: `${RG} → G07 Pasajeros en Fecha Abierta`, G08: `${RG} → G08 Consolidado Pasajes`, G09: `${RG} → G09 Informes de Caja (gastos e ingresos)`,
  G10: `${RG} → G10 Conciliación Dctos. por Cobrar`, G12: `${RG} → G12 Nota de Crédito`, G13: `${RG} → G13 Boletos Postergados`,
  G17: `${RG} → G17 Reintegros`, G18: `${RG} → G18 Históricos Fecha Abierta`, G21: `${RG} → G21 Listado de Boletos por Módulo`,
  GX20: `${RG} → GX20 Lista Boletos Comisión`, GX24: `${RG} → GX24 Reporte por Punto de Venta y Sucursal`, GX29: `${RG} → GX29 Detracciones Encomiendas (mensual)`,
  GX34: `${RG} → GX34 Liquidación de Unidades (por boleto)`,
  R1: 'Reportes Pasajes → R1 Control de Embarque Resumido', R2: 'Reportes Pasajes → R2 Control de Embarque Detallado',
  ROL: 'SoftProgramación → Rol de salidas', TIMES: 'SoftProgramación → Tiempos entre oficinas',
  LIQG: () => L('Pasajes → Liquidación → Liquidación General (tscautivo; Turismo\'s PC sends it every day at 18:00, Puente Jelaf)', 'Pasajes → Liquidación → Liquidación General (tscautivo; la envía la PC de Turismo cada día a las 18:00, Puente Jelaf)'),
  LIQD: () => L('Liquidación Detallada (tscautivo, uploaded by hand)', 'Liquidación Detallada (tscautivo, se sube a mano)'),
  KARDEX: () => L('Kardex de encomiendas (uploaded by hand)', 'Kardex de encomiendas (se sube a mano)'),
};
const JELAF = {
  transport_daysales: ['G01'], transport_production: ['G01'], transport_departures: ['G01'], transport_owner: ['G01'], transport_profit: ['G01'],
  transport_indicators: ['G01'], transport_risks: ['G01'], transport_parcels: ['G01'],
  transport_pointsales: ['LIQG'], transport_cashbook: ['LIQD', 'GX24', 'G06', 'G09', 'G04', 'G03'], transport_customers: ['LIQD', 'G05'],
  transport_aura_parcels: ['KARDEX'], transport_programming: ['R2'], transport_outlook: ['R2'], transport_fleet: ['R1', 'R2'],
  transport_channels: ['G08', 'G21', 'GX20', 'G02'], transport_refunds: ['G07', 'G10', 'G12', 'G13', 'G17', 'G18', 'GX29'],
  transport_units: ['GX34'], transport_roster: ['ROL', 'TIMES'],
};
const jelafLine = computed(() => {
  const list = JELAF[props.board];
  if (!list) return L('this board does not use Jelaf reports.', 'este tablero no usa reportes de Jelaf.');
  return list.map(k => (typeof J[k] === 'function' ? J[k]() : J[k])).join(' · ');
});
// The filter's days spelled out: from which weekday to which, and whether it looks back from today, ahead from today or
// is a Monday-to-Sunday week.
const DOW = { es: ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'], en: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] };
const periodText = computed(() => {
  const r = props.range;
  if (info.value.date === 'none' || !r || !r[0] || !r[1]) return '';
  const a = dayjs(r[0]); const b = dayjs(r[1]); const today = dayjs().format('YYYY-MM-DD');
  const day = d => `${DOW[es.value ? 'es' : 'en'][d.day()]} ${fmt.date(d.format('YYYY-MM-DD'))}`;
  if (info.value.date === 'day' || a.isSame(b, 'day')) return `${L('Day', 'Día')}: ${day(b)}${b.format('YYYY-MM-DD') === today ? L(' (today)', ' (hoy)') : ''}.`;
  let how = '';
  if (a.day() === 1 && b.day() === 0 && b.diff(a, 'day') === 6) how = L('Monday to Sunday', 'de lunes a domingo');
  else if (b.format('YYYY-MM-DD') === today) how = L('from today backwards', 'de hoy hacia atrás');
  else if (a.format('YYYY-MM-DD') === today) how = L('from today onwards', 'de hoy en adelante');
  const n = b.diff(a, 'day') + 1;
  return `${L('From', 'Del')} ${day(a)} ${L('to', 'al')} ${day(b)} · ${n} ${L('days', 'días')}${how ? ` (${how})` : ''}.`;
});
// When the board's Jelaf data arrived: the server's 22:00 import, Turismo's PC (18:00) or files uploaded by hand.
const freshText = computed(() => {
  const list = JELAF[props.board];
  if (!list || !freshAt.value) return '';
  const when = v => (v ? fmt.dateTime(v) : L('not yet', 'todavía no'));
  const parts = [];
  if (list.some(k => !['LIQG', 'LIQD', 'KARDEX'].includes(k))) {
    parts.push(L(`last update ${when(freshAt.value.night)} (Jelaf, once a day)`, `última actualización ${when(freshAt.value.night)} (Jelaf, una vez al día)`));
  }
  if (list.includes('LIQG')) {
    parts.push(L(`last update ${when(freshAt.value.bridge)} (every day at 18:00 from Turismo's PC)`, `última actualización ${when(freshAt.value.bridge)} (cada día a las 18:00 desde la PC de Turismo)`));
  }
  if (list.some(k => ['LIQD', 'KARDEX'].includes(k))) parts.push(L('the hand-uploaded files up to their last upload', 'los archivos que se suben a mano, hasta su última carga'));
  return L('Not real time: ', 'No es en tiempo real: ') + parts.join('; ') + '.';
});
const info = computed(() => {
  const b = BOARDS[props.board] || { t: [props.board, props.board], s: () => 'Murano', files: [], date: 'range' };
  return { title: L(...b.t), source: b.s(), note: b.n ? b.n() : '', date: b.date, files: b.files };
});

const files = computed(() => info.value.files.map(k => {
  const s = sources.value?.[k] || {};
  return { label: AURA[k](), name: s.last_name, at: s.last_at, by: s.last_by, from: s.from, to: s.to, periods: s.periods || [] };
}));

const filterText = computed(() => {
  const r = props.range;
  const agencies = L('agencies of your login', 'agencias de tu usuario');
  if (info.value.date === 'none') return `${L('no date filter', 'sin filtro de fechas')} · ${agencies}`;
  if (!r || !r[0] || !r[1]) return `${L('all dates', 'todas las fechas')} · ${agencies}`;
  if (info.value.date === 'day') return `${L('day', 'día')} ${fmt.date(r[1])} (${L('last day of the period', 'último día del período')}) · ${agencies}`;
  if (r[0] === r[1]) return `${fmt.date(r[0])} · ${agencies}`;
  return `${fmt.date(r[0])} ${L('to', 'al')} ${fmt.date(r[1])} · ${agencies}`;
});
</script>

<style scoped>
.rsb { display: flex; align-items: center; gap: 6px; font-size: 12px; line-height: 20px; margin: -4px 0 6px; white-space: nowrap; overflow: hidden; color: var(--ant-color-text-secondary, rgba(0, 0, 0, 0.55)); }
.rsb-title { font-weight: 600; color: var(--ant-color-text, inherit); }
.rsb-lbl { opacity: 0.8; }
.rsb-val { overflow: hidden; text-overflow: ellipsis; min-width: 0; }
.rsb-sep { opacity: 0.5; }
.rsb-i { cursor: help; flex: none; }
.rsb-tip-body { font-size: 12px; line-height: 18px; }
.rsb-file { margin-top: 2px; }
.rsb-per { margin-top: 2px; opacity: 0.85; }
.rsb-goal { margin: 10px 0 6px; padding: 8px 14px; border-radius: 8px; background: #eef5ff; border: 1px solid #d6e6fb; font-size: 13px; color: #1f2a3c; line-height: 1.45; }
.rsb-goal b { color: #12239e; }
.rsb-jelaf { margin: 0 0 6px; padding: 5px 14px; border-radius: 8px; background: #f6f7f9; border: 1px solid #e4e7ec; font-size: 12px; color: #475467; line-height: 1.45; }
.rsb-jelaf b { color: #344054; }
.rsb-period { margin: 0 0 4px; padding: 0 14px; font-size: 12px; font-weight: 600; color: #344054; line-height: 1.45; }
.rsb-fresh { margin: 0 0 6px; padding: 2px 14px; font-size: 12px; font-weight: 700; color: #cf1322; line-height: 1.45; }
</style>
