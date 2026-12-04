<template>
  <!-- Programación (2026-11-26): the week like Operaciones' Excel -- a column per day, Lima's side then the north's, a card
       per departure with Jelaf's sold seats, the forecast and what to do (App\Services\TransportProgramming). -->
  <div class="pg">
    <div class="pg-top">
      <div class="pg-nav">
        <a-button size="small" @click="move(-7)"><LeftOutlined /></a-button>
        <b class="pg-week">{{ weekLabel }}</b>
        <a-button size="small" @click="move(7)"><RightOutlined /></a-button>
        <a-button size="small" @click="go(today)">{{ L('This week', 'Esta semana') }}</a-button>
        <!-- What the colours mean (the user, 2026-11-26: as a helper, not on the board). -->
        <a-popover placement="bottomLeft" trigger="hover" :overlay-style="{ maxWidth: '440px' }">
          <template #content>
            <div class="pg-legend">
              <h4>{{ L('How to read a row', 'Cómo leer una fila') }}</h4>
              <p>{{ L('Example "11→39/46": 11 tickets sold so far, 39 expected when the bus leaves, 46 seats.', 'Ejemplo «11→39/46»: 11 pasajes vendidos hasta ahora, 39 que se esperan cuando salga el bus, 46 asientos.') }}</p>
              <div><i style="background: #27507d" /> {{ L('Dark part of the bar: sold', 'Parte oscura de la barra: vendido') }}</div>
              <div><i style="background: #c9d5e4" /> {{ L('Light part: still expected (forecast)', 'Parte clara: lo que aún se espera (pronóstico)') }}</div>
              <h4>{{ L('Colours', 'Colores') }}</h4>
              <p>{{ L('Departures that already left (a past day, or today over an hour ago) — by what they carried:', 'Salidas que ya partieron (día pasado, u hoy hace más de una hora) — por lo que llevaron:') }}</p>
              <div><i style="background: #d92d20" /> {{ L(`Red: it lost money (its income did not cover its costs; without its costs in Murano: under ${Math.round(be * 100)} % occupancy)`, `Rojo: perdió dinero (sus ingresos no cubrieron sus egresos; si Murano no tiene sus egresos: menos del ${Math.round(be * 100)} % de ocupación)`) }}</div>
              <div><i style="background: #2f6fd6" /> {{ L('Blue: it made money, bus not full', 'Azul: ganó dinero, bus no lleno') }}</div>
              <div><i style="background: #2e9e5b" /> {{ L('Green: full bus (100 %)', 'Verde: bus lleno (100 %)') }}</div>
              <div><i style="background: transparent" /> {{ L('Click a departure: income vs costs, sales by channel.', 'Clic en una salida: ingresos y egresos, ventas por canal.') }}</div>
              <p style="margin-top: 6px">{{ L('Departures still to come:', 'Salidas que aún no parten:') }}</p>
              <div><i style="background: #f28c13" /> {{ L('Orange: dark = sold so far, light = forecast', 'Naranja: oscuro = vendido hasta ahora, claro = pronóstico') }}</div>
              <div><i style="background: transparent; border: 1px solid #d92d20" /> {{ L('Time in red: the bus is in two places', 'Hora en rojo: el bus está en dos lugares') }}</div>
              <p v-if="data.break_even?.costs" class="pg-be">{{ L(`${Math.round(be * 100)} % covers the costs: last 30 days, costs S/ ${money0(data.break_even.costs)} against S/ ${money0(data.break_even.tickets_income)} of tickets at ${Math.round(data.break_even.occupancy * 100)} % occupancy (fuel partly estimated, maintenance not loaded yet).`,
                `${Math.round(be * 100)} % cubre los egresos: últimos 30 días, egresos S/ ${money0(data.break_even.costs)} frente a S/ ${money0(data.break_even.tickets_income)} de pasajes con ${Math.round(data.break_even.occupancy * 100)} % de ocupación (combustible en parte estimado, mantenimiento aún sin cargar).`) }}</p>
              <h4>{{ L('How the forecast is made', 'Cómo se calcula el pronóstico') }}</h4>
              <p>{{ L('Expected = sold + what usually still comes.', 'Esperados = vendidos + lo que todavía suele venderse.') }}</p>
              <p>{{ L('1) Usual passengers: the average this departure carried (same direction, weekday and hour) over the last 8 weeks.', '1) Pasajeros habituales: el promedio que llevó esta salida (mismo sentido, día de la semana y hora) en las últimas 8 semanas.') }}</p>
              <p>{{ L('2) How much is usually sold already: in 2026, the day before a departure about 40 % of its tickets were sold; 4 days before, 17 %.', '2) Cuánto suele estar vendido ya: en 2026, un día antes de la salida estaba vendido cerca del 40 % de sus pasajes; 4 días antes, el 17 %.') }}</p>
              <p>{{ L('Example: Friday, 1 day before: 11 sold + 46 usual × 60 % still to come ≈ 39 expected of 46 seats.', 'Ejemplo: viernes, a 1 día: 11 vendidos + 46 habituales × 60 % que aún falta ≈ 39 esperados de 46 asientos.') }}</p>
              <p>{{ L('Rest the mouse on a bar to see its own numbers.', 'Pase el mouse sobre una barra para ver sus propios números.') }}</p>
            </div>
          </template>
          <span class="pg-legend-i"><InfoCircleOutlined /> {{ L('How to read it', 'Cómo leerlo') }}</span>
        </a-popover>
      </div>
      <div class="pg-chips">
        <!-- Live chips (user, 2026-12-04): a click lists the departures behind the number; they follow the direction button. -->
        <span v-for="c in CHIPS" :key="c.key" class="pg-chip live" :class="c.key === 'conflicts' ? (chipRows[c.key].length ? 'c-bad' : 'c-ok') : c.cls"
          :title="L(...c.help)" @click="chip = c.key"><b>{{ chipRows[c.key].length }}</b> {{ L(...c.name) }}</span>
      </div>
      <div class="pg-tools">
        <span class="pg-at" :title="L('Seats sold ahead come from Jelaf each night at 22:00', 'Los pasajes vendidos por adelantado llegan de Jelaf cada noche a las 22:00')">
          {{ L('Sold as of', 'Vendidos al') }} {{ data.ahead_at ? fmt.dateTime(data.ahead_at) : '—' }}
        </span>
        <a-button size="small" :loading="exporting" @click="exportWeek"><FileExcelOutlined /> Excel</a-button>
      </div>
    </div>

    <a-spin :spinning="loading">
      <!-- Two bands (user, 2026-11-26): LIMA → CHICLAYO on top, CHICLAYO → LIMA below, the days as columns. Each day is the
           Excel's grid: the service / bus on the left, the time under the terminal it leaves from (CAVASSA, PZ NORTE,
           OLIVOS -- CIX, LAMBAYEQUE), and under it a thin bar of the seats sold (that date, that hour). -->
      <div class="pg-wrap">
        <div class="pg-grid pg-heads">
          <div v-for="d in data.days" :key="d.date" class="pg-dh" :class="{ past: d.past, today: d.today }">
            <div class="pg-dname">{{ d.label }}<span v-if="d.today" class="pg-tag-today">{{ L('today', 'hoy') }}</span></div>
            <div class="pg-dsub">
              <template v-if="d.past">{{ d.sold }} pax · {{ pct(d.sold, d.seats) }}</template>
              <template v-else>{{ d.sold }} {{ L('sold', 'vend.') }} → {{ d.forecast }} · {{ pct(d.forecast, d.seats) }}</template>
            </div>
          </div>
        </div>
        <template v-for="side in SIDES.filter(x => showSide(x.key))" :key="side.key">
          <div class="pg-band"><span>{{ L(side.en, side.es) }}</span></div>
          <div class="pg-grid pg-lists">
            <div v-for="d in data.days" :key="d.date + side.key" class="pg-col" :class="{ past: d.past, today: d.today }">
              <div class="pg-tr pg-th" :style="cols(side.key)">
                <span />
                <span v-for="t in tcols(side.key)" :key="t" :title="t">{{ short(t) }}</span>
                <span class="r">{{ L('sold', 'vend.') }}</span>
              </div>
              <!-- One line per departure (the user, 2026-11-26: both bands on one screen): bus and service, the time under its
                   terminal, sold → expected / seats, and a thin bar along the bottom; hovering shows the numbers, a click the panel. -->
              <a-popover
                v-for="x in d.departures.filter(x => x.side === side.key)" :key="x.key" placement="right" :mouse-enter-delay="0.3"
                :overlay-style="{ maxWidth: '340px' }" :title="`${ampm(x.time)} · ${x.bus || ''} ${x.tag || ''}`"
              >
                    <template #content>
                      <!-- Hover = a small table (the user, 2026-11-26): seats, sold (how), excess + parcels, income, costs, total. -->
                      <table class="pg-ht">
                        <tr><td>{{ L('Seats', 'Asientos') }}</td><td class="r">{{ x.seats || '—' }}</td></tr>
                        <tr><td>{{ L('Sold', 'Vendidos') }}</td><td class="r"><b>{{ x.sold }}</b><template v-if="x.seats"> ({{ pct(x.sold, x.seats) }})</template></td></tr>
                        <tr v-if="Object.keys(x.channels || {}).length" class="pg-ht-sub"><td colspan="2">({{ Object.entries(x.channels).sort((a, b) => b[1].n - a[1].n).map(([k, v]) => `${chName(k)} ${v.n}`).join(' · ') }})</td></tr>
                        <tr v-if="!x.gone"><td>{{ L('Forecast', 'Pronóstico') }}</td><td class="r">{{ x.forecast }}<template v-if="x.seats"> ({{ pct(x.forecast, x.seats) }})</template></td></tr>
                        <tr v-if="!x.gone && x.fc_usual !== null" class="pg-ht-sub"><td colspan="2">({{ L(`${x.sold} sold + ${Math.round(x.fc_usual)} usual × ${Math.round((1 - x.fc_r) * 100)} % still to come`, `${x.sold} vendidos + ${Math.round(x.fc_usual)} habituales × ${Math.round((1 - x.fc_r) * 100)} % que aún falta`) }})</td></tr>
                        <tr><td>{{ L('Parcels', 'Encomiendas') }}</td><td class="r">{{ x.money ? 'S/ ' + money0(x.money.income.parcels) : '—' }}</td></tr>
                        <tr><td>{{ L('Excess', 'Excesos') }}</td><td class="r">{{ x.money ? 'S/ ' + money0(x.money.income.excess || 0) : '—' }}</td></tr>
                        <tr class="pg-ht-sep"><td>{{ L('Income', 'Ingresos') }}</td><td class="r">S/ {{ money0(x.money ? x.money.income.total : x.amount) }}</td></tr>
                        <tr><td>{{ L('Costs', 'Egresos') }}</td><td class="r">{{ x.money ? '− S/ ' + money0(x.money.costs.total) : '—' }}</td></tr>
                        <tr class="pg-ht-tot" :class="x.money ? (x.money.profit < 0 ? 'neg' : 'pos') : ''"><td>Total</td><td class="r">{{ x.money ? (x.money.profit < 0 ? '− ' : '') + 'S/ ' + money0(Math.abs(x.money.profit)) : '—' }}</td></tr>
                      </table>
                    </template>
                <div class="pg-row-d" :class="[cls(x), { removed: x.removed, planonly: x.source === 'plan' }]" @click="open(x, d)">
                  <div class="pg-tr" :style="cols(side.key)">
                    <span class="pg-who" :title="(x.bus || '') + (x.tag ? ' · ' + x.tag : '')">
                      <b :class="{ tentative: x.bus_from === 'base', none: !x.bus }">{{ x.bus ? busNo(x.bus) : '—' }}</b><small v-if="x.tag">{{ tagShort(x.tag) }}</small>
                    </span>
                    <span v-for="t in tcols(side.key)" :key="t" class="pg-t" :class="{ on: stopTime(x, t, side.key) }">{{ stopTime(x, t, side.key) ? hm12(stopTime(x, t, side.key)) : '' }}</span>
                    <span class="pg-num">{{ x.sold }}<template v-if="!x.gone && x.forecast !== x.sold">→<b>{{ x.forecast }}</b></template><small v-if="x.seats">/{{ x.seats }}</small><WarningFilled v-if="x.alerts.length" class="pg-warn" /><span v-if="x.added" class="pg-flag">R</span><span v-else-if="x.changed" class="pg-flag">C</span></span>
                  </div>
                  <div class="pg-line"><i class="fc" :style="{ width: w(x.forecast, x.seats) }" /><i class="sd" :style="{ width: w(x.sold, x.seats) }" /></div>
                </div>
              </a-popover>
              <a v-if="canAdd(d)" class="pg-add" @click="openAdd(d, side.key)"><PlusOutlined /> {{ L('departure', 'salida') }}</a>
            </div>
          </div>
        </template>
        <!-- The price helper under each day, as in the Excel: the plan's prices and what Jelaf's tickets were sold at. -->
        <div class="pg-grid pg-prices">
          <div v-for="d in data.days" :key="d.date + 'p'" class="pg-col" :class="{ today: d.today }">
            <template v-if="Object.keys(d.prices || {}).length">
              <div v-for="(cls2, rk) in d.prices" :key="rk" class="pg-price">
                <b>{{ rk }}</b> <span v-for="(v, c) in cls2" :key="c">{{ c === 'SOFACAMA' ? 'Sofa' : c === 'SEMICAMA' ? 'Semi' : c }} {{ v !== null && v !== '' ? 'S/' + v : '—' }}</span>
              </div>
            </template>
            <div v-else class="pg-price muted">{{ L('No plan price', 'Sin precio en el plan') }}</div>
            <div class="pg-price paid" :title="L('Average price of the tickets sold for that day (Jelaf)', 'Precio promedio de los pasajes vendidos para ese día (Jelaf)')">
              {{ L('Sold at', 'Cobrado') }}: <span>LIM {{ d.paid?.lima ? 'S/' + Math.round(d.paid.lima) : '—' }}</span> <span>CIX {{ d.paid?.chiclayo ? 'S/' + Math.round(d.paid.chiclayo) : '—' }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- The buses table moved to its own tab, Operaciones -> Flota (user, 2026-11-27). -->
    </a-spin>

    <!-- One departure (2026-11-26, the user's order): what to do, the data, programming in its own bordered box, the sales
         as a table (the agency's cashiers in a helper), the bus's photo, then source and note at the end. -->
    <a-drawer root-class-name="pg-drawer" :open="!!sel" :width="560" :title="sel ? `${selDay.label} · ${ampm(sel.time)} · ${L(sideName(sel.side).en, sideName(sel.side).es)}` : ''" @close="sel = null">
      <template v-if="sel">
        <div v-if="sel.suggest" class="pg-sug" :class="sel.suggest">
          <b>{{ sel.suggest === 'reinforce' ? L('Reinforce', 'Reforzar') : L('Low occupancy', 'Baja ocupación') }}</b>
          — {{ sel.suggest === 'reinforce'
            ? L(`about ${sel.forecast} passengers expected for ${sel.seats} seats: add a bus or move it to a bigger one.`, `se esperan unos ${sel.forecast} pasajeros para ${sel.seats} asientos: agregar un bus o pasar a uno más grande.`)
            : L(`about ${sel.forecast} passengers expected for ${sel.seats} seats: merge with a near departure or use a smaller bus.`, `se esperan unos ${sel.forecast} pasajeros para ${sel.seats} asientos: juntar con una salida cercana o usar un bus más chico.`) }}
        </div>
        <a-alert v-for="(a, i) in sel.alerts" :key="i" type="error" show-icon :message="a" style="margin-bottom: 8px; padding: 4px 10px" />

        <dl class="pg-dl">
          <dt>{{ L('Bus', 'Bus') }}</dt>
          <dd>{{ sel.bus || L('not assigned yet', 'aún sin asignar') }}<small v-if="sel.plate"> · {{ sel.plate }}</small>
            <small v-if="sel.bus_from === 'base'"> · {{ L('usual bus of the base timetable', 'bus habitual del horario base') }}</small>
            <small v-else-if="sel.bus_from === 'jelaf'"> · Jelaf</small></dd>
          <dt>{{ L('Service', 'Servicio') }}</dt><dd>{{ sel.tag || '—' }}</dd>
          <dt>{{ L('Leaves from', 'Sale de') }}</dt><dd>{{ sel.terminal || '—' }}<small v-if="sel.boardings?.length"> · {{ sel.boardings.map(b => `${b.terminal} ${ampm(b.time)}`).join(', ') }}</small></dd>
          <dt>{{ L('Route', 'Ruta') }}</dt><dd>{{ sel.route || '—' }}</dd>
          <dt>{{ L('Sold', 'Vendidos') }}</dt><dd><b>{{ sel.sold }}</b><template v-if="sel.seats"> / {{ sel.seats }} {{ L('seats', 'asientos') }} ({{ pct(sel.sold, sel.seats) }})</template><template v-if="selDay.past"> · {{ sel.boarded }} {{ L('boarded', 'embarcaron') }}</template></dd>
          <template v-if="!selDay.past"><dt>{{ L('Forecast', 'Pronóstico') }}</dt><dd><b>{{ sel.forecast }}</b> {{ L('expected', 'esperados') }}<template v-if="sel.seats"> ({{ pct(sel.forecast, sel.seats) }} {{ L('of the seats', 'de los asientos') }})</template>
            <div v-if="sel.fc_usual !== null" class="pg-fc">
              {{ L(`${sel.sold} sold + ${Math.round(sel.fc_usual)} usual × ${Math.round((1 - sel.fc_r) * 100)} % still to come ≈ ${sel.forecast}`,
                   `${sel.sold} vendidos + ${Math.round(sel.fc_usual)} habituales × ${Math.round((1 - sel.fc_r) * 100)} % que aún falta ≈ ${sel.forecast}`) }}
              <small>{{ L(`${selDay.days_left} day(s) before; this departure carried ${Math.round(sel.fc_usual)} on average (same direction, weekday and hour, last 8 weeks); usually ${Math.round(sel.fc_r * 100)} % is already sold at this point.`,
                `A ${selDay.days_left} día(s) de la salida; esta salida llevó ${Math.round(sel.fc_usual)} en promedio (mismo sentido, día y hora, últimas 8 semanas); a esta altura suele estar vendido el ${Math.round(sel.fc_r * 100)} %.`) }}</small>
            </div></dd></template>
        </dl>

        <!-- Programming this date: its own bordered box. -->
        <div v-if="data.can_edit && !selDay.past" class="pg-box">
          <div class="pg-box-t">{{ L('Program this date', 'Programar esta fecha') }}</div>
          <a-form layout="vertical">
            <div class="pg-row">
              <a-form-item :label="L('Bus', 'Bus')" style="flex: 1"><a-select v-model:value="edit.vehicle_id" :options="busOptions" allow-clear show-search option-filter-prop="label" /></a-form-item>
              <a-form-item :label="L('Time', 'Hora')" style="width: 100px"><a-input v-model:value="edit.time" placeholder="18:30" /></a-form-item>
            </div>
            <div class="pg-row">
              <a-form-item :label="L('Leaves from', 'Sale de')" style="flex: 1"><a-select v-model:value="edit.terminal" :options="terminalOptions(sel.side)" /></a-form-item>
              <a-form-item :label="L('Service', 'Servicio')" style="width: 150px"><a-select v-model:value="edit.tag" :options="tagOptions" allow-clear /></a-form-item>
            </div>
            <a-form-item :label="L('Note (why)', 'Nota (por qué)')"><a-input v-model:value="edit.note" :maxlength="250" /></a-form-item>
            <div class="pg-actions">
              <a-button v-if="sel.slot_id" type="primary" :loading="saving" @click="save('change')">{{ L('Save change', 'Guardar cambio') }}</a-button>
              <a-button :loading="saving" @click="reinforce">{{ L('Add reinforcement', 'Agregar refuerzo') }}</a-button>
              <a-popconfirm v-if="sel.slot_id && !sel.removed" :title="L('Remove this departure on this date?', '¿Quitar esta salida en esta fecha?')" @confirm="save('remove')">
                <a-button danger :loading="saving">{{ L('Remove for the day', 'Quitar del día') }}</a-button>
              </a-popconfirm>
              <a-button v-if="sel.change_id" :loading="saving" @click="undo(sel.change_id)">{{ L('Undo change', 'Deshacer cambio') }}</a-button>
            </div>
            <div v-if="!sel.slot_id && !sel.added" class="pg-hint">{{ L('Not in the plan: add it to the plan in Programación de buses to change it.', 'No está en el plan: agréguela en Programación de buses para cambiarla.') }}</div>
          </a-form>
        </div>

        <!-- A departure that already ran: income and expenses (TransportProfit). The user's words, 2026-11-26: "ingresos" and
             "egresos" (never "gastos"), each block with its lines indented and its total, the result on its colour. -->
        <template v-if="sel.gone && sel.money">
          <div class="pg-h">{{ L('Income and expenses', 'Ingresos y egresos') }}</div>
          <table class="pg-stable pg-ie">
            <tbody>
              <tr class="pg-ie-h"><td colspan="2">{{ L('Income', 'Ingresos') }}</td></tr>
              <!-- The standard lines (2026-11-27, lib/moneyColumns.js). -->
              <tr v-for="c in INCOME_COLS" :key="c.key" class="pg-ie-l"><td>{{ L(c.en, c.es) }}</td><td class="r">S/ {{ money(sel.money.income[c.key] || 0) }}</td></tr>
              <tr class="pg-ie-t"><td>{{ L('Total income', 'Total ingresos') }}</td><td class="r">S/ {{ money(sel.money.income.total) }}</td></tr>
              <tr class="pg-ie-h"><td colspan="2">{{ L('Expenses', 'Egresos') }}</td></tr>
              <tr v-for="c in EXPENSE_COLS" :key="c.key" class="pg-ie-l" :class="{ 'pg-nodata': !expenseOf(sel.money.costs, c) }">
                <td>{{ L(c.en, c.es) }}<small v-if="sel.money.estimated?.includes(c.key)" class="pg-est"> {{ L('estimated', 'estimado') }}</small><a-tooltip v-if="!expenseOf(sel.money.costs, c)" :title="noDataHelp(c.key === 'staff' ? 'payroll' : c.key, es)"><InfoCircleOutlined class="pg-ni" /></a-tooltip></td>
                <td class="r" :class="c.key === 'fuel' ? fuelCls(sel.money.fuel_src) : ''" :title="c.key === 'fuel' ? fuelTip(sel.money.fuel_src) : ''">S/ {{ money(expenseOf(sel.money.costs, c)) }}</td>
              </tr>
              <tr class="pg-ie-t"><td>{{ L('Total expenses', 'Total egresos') }}</td><td class="r">S/ {{ money(sel.money.costs.total) }}</td></tr>
            </tbody>
            <tfoot><tr :class="sel.money.profit < 0 ? 'neg' : 'pos'"><td>{{ sel.money.profit < 0 ? L('Loss', 'Pérdida') : L('Profit', 'Ganancia') }}</td><td class="r">S/ {{ money(sel.money.profit) }}</td></tr></tfoot>
          </table>
          <div v-if="sel.money.break_even_seats" class="pg-need">
            {{ L(`It needed ${sel.money.break_even_seats} passengers to cover its expenses; it carried ${sel.sold}.`, `Necesitaba ${sel.money.break_even_seats} pasajeros para cubrir sus egresos; llevó ${sel.sold}.`) }}
            <template v-if="sel.money.km"> · {{ sel.money.km }} km</template>
          </div>
        </template>
        <!-- The bar explained: the tickets sold by channel, as a table. -->
        <div class="pg-h">{{ L('Tickets sold by channel', 'Pasajes vendidos por canal') }}</div>
        <table v-if="channelRows.length" class="pg-stable">
          <thead><tr><th>{{ L('Channel', 'Canal') }}</th><th class="r">{{ L('Tickets', 'Pasajes') }}</th><th class="r">%</th><th class="r">{{ L('Amount', 'Monto') }}</th></tr></thead>
          <tbody>
            <tr v-for="c in channelRows" :key="c.key">
              <td><span class="dot" :style="{ background: c.color }" />{{ c.label }}
                <a-tooltip v-if="c.key === 'Agencia' && Object.keys(sel.sellers || {}).length" :title="Object.entries(sel.sellers).map(([k, v]) => `${k}: ${v}`).join(' · ')">
                  <InfoCircleOutlined class="pg-i" />
                </a-tooltip>
              </td>
              <td class="r">{{ c.n }}</td><td class="r">{{ pct(c.n, sel.sold) }}</td><td class="r">S/ {{ money(c.amount) }}</td>
            </tr>
          </tbody>
          <tfoot><tr><td>Total</td><td class="r">{{ sel.sold }}</td><td class="r">100 %</td><td class="r">S/ {{ money(sel.amount) }}</td></tr></tfoot>
        </table>
        <div v-else class="pg-muted">{{ L('Nothing sold yet in Jelaf.', 'Aún sin ventas en Jelaf.') }}</div>
        <div v-if="Object.keys(sel.by_point || {}).length" class="pg-muted"><b>{{ L('Boarding at', 'Embarcan en') }}:</b> {{ Object.entries(sel.by_point).map(([k, v]) => `${k} ${v}`).join(' · ') }}</div>

        <!-- The bus (the one being picked in the box, else the departure's), for a visual hint. -->
        <div class="pg-h">{{ L('The bus', 'El bus') }}</div>
        <div class="pg-photo">
          <img v-if="photoBus?.image" :src="photoBus.image" :alt="photoBus.name" />
          <div v-else class="pg-nophoto"><CarOutlined /><span>{{ photoBus ? L('No photo of this bus', 'Sin foto de este bus') : L('No bus assigned', 'Sin bus asignado') }}</span></div>
          <div v-if="photoBus" class="pg-photo-cap"><b>{{ photoBus.name }}</b> · {{ photoBus.plate }}<template v-if="photoBus.seats"> · {{ photoBus.seats }} {{ L('seats', 'asientos') }}</template><template v-if="photoBus.model"> · {{ photoBus.model }}</template></div>
        </div>

        <dl class="pg-dl pg-end">
          <dt>{{ L('Source', 'Origen') }}</dt>
          <dd>{{ sel.source === 'both' ? L('Plan + Jelaf', 'Plan + Jelaf') : sel.source === 'plan' ? L('Plan only (not open in Jelaf / nothing sold)', 'Solo plan (sin abrir en Jelaf / sin ventas)') : L('Jelaf only (not in the plan)', 'Solo Jelaf (no está en el plan)') }}
            <small v-if="sel.programacion"> · {{ L('programming', 'programación') }} {{ sel.programacion }}</small>
            <small> · {{ L('sales: Jelaf, Control de Embarque', 'ventas: Jelaf, Control de Embarque') }}</small></dd>
          <template v-if="sel.note"><dt>{{ L('Note', 'Nota') }}</dt><dd>{{ sel.note }}</dd></template>
        </dl>
      </template>
    </a-drawer>

    <!-- The departures behind a chip; a row opens the departure's panel. -->
    <a-modal :open="!!chip" :width="720" :footer="null" :title="chipDef ? `${chipRows[chip].length} · ${L(...chipDef.name)}` : ''" @cancel="chip = null">
      <template v-if="chipDef">
        <p class="pg-chip-help">{{ L(...chipDef.help) }}</p>
        <div v-if="!chipRows[chip].length" class="pg-chip-none">{{ L('None this week.', 'Ninguna esta semana.') }}</div>
        <table v-else class="pg-chip-t">
          <thead><tr><th>{{ L('Day', 'Día') }}</th><th>{{ L('Time', 'Hora') }}</th><th>{{ L('Direction', 'Sentido') }}</th><th>Bus</th><th class="r">{{ L('Sold', 'Vend.') }}</th><th>{{ L('Why', 'Por qué') }}</th></tr></thead>
          <tbody>
            <tr v-for="r in chipRows[chip]" :key="r.d.date + r.x.key" @click="chip = null; open(r.x, r.d)">
              <td>{{ r.d.label }}</td><td>{{ ampm(r.x.time) }}</td>
              <td>{{ r.x.side === 'lima' ? 'LIM → CIX' : 'CIX → LIM' }}</td>
              <td>{{ r.x.bus ? busNo(r.x.bus) : '—' }}<small v-if="r.x.tag"> {{ r.x.tag }}</small></td>
              <td class="r">{{ r.x.sold }}<template v-if="!r.x.gone && r.x.forecast !== r.x.sold">→{{ r.x.forecast }}</template><small v-if="r.x.seats">/{{ r.x.seats }}</small></td>
              <td class="why" :title="chipWhy(r.x)">{{ chipWhy(r.x) }}</td>
            </tr>
          </tbody>
        </table>
      </template>
    </a-modal>

    <!-- A new departure (reinforcement) on a date and side. -->
    <a-modal :open="!!adding" :title="adding ? `${L('New departure', 'Nueva salida')} · ${adding.day.label} · ${L(sideName(adding.side).en, sideName(adding.side).es)}` : ''"
      :confirm-loading="saving" :ok-text="L('Add', 'Agregar')" @ok="saveAdd" @cancel="adding = null">
      <a-form v-if="adding" layout="vertical" size="small">
        <div class="pg-row">
          <a-form-item :label="L('Time', 'Hora')" style="width: 100px"><a-input v-model:value="adding.time" placeholder="18:30" /></a-form-item>
          <a-form-item :label="L('Terminal', 'Terminal')" style="flex: 1"><a-select v-model:value="adding.terminal" :options="terminalOptions(adding.side)" /></a-form-item>
          <a-form-item :label="L('Service', 'Servicio')" style="width: 120px"><a-select v-model:value="adding.tag" :options="tagOptions" allow-clear /></a-form-item>
        </div>
        <a-form-item :label="L('Bus', 'Bus')"><a-select v-model:value="adding.vehicle_id" :options="busOptions" allow-clear show-search option-filter-prop="label" /></a-form-item>
        <a-form-item :label="L('Note (why)', 'Nota (por qué)')"><a-input v-model:value="adding.note" :maxlength="250" /></a-form-item>
      </a-form>
    </a-modal>
  </div>
</template>

<script setup>
import { fuelCls, fuelTip } from '../lib/fuelSource';
import { computed, onMounted, reactive, ref } from 'vue';
import dayjs from 'dayjs';
import { message } from 'ant-design-vue';
import { LeftOutlined, RightOutlined, FileExcelOutlined, PlusOutlined, WarningFilled, InfoCircleOutlined, CarOutlined } from '@ant-design/icons-vue';
import http from '../lib/http';
import { getActingCompanyId } from '../lib/actingCompany';
import { useFormat } from '../composables/useFormat';
import { useUiStore } from '../stores/ui';
import { sortByLabel } from '../lib/filterOptions';
import { noDataHelp, COST_KINDS_ALWAYS } from '../lib/transportNoData';
import { INCOME_COLS, EXPENSE_COLS, expenseOf } from '../lib/moneyColumns';

const ui = useUiStore();
const es = computed(() => String(ui.locale || 'en').startsWith('es'));
const L = (e, s) => (es.value ? s : e);
const fmt = useFormat();
import { showSide } from '../lib/boardDirection';
const SIDES = [{ key: 'lima', en: 'LIMA → CHICLAYO', es: 'LIMA → CHICLAYO' }, { key: 'chiclayo', en: 'CHICLAYO → LIMA', es: 'CHICLAYO → LIMA' }];
const sideName = k => SIDES.find(x => x.key === k) || SIDES[0];

const today = dayjs().format('YYYY-MM-DD');
const start = ref(today);
const data = ref({ days: [], summary: {}, vehicles: [], tags: [], terminals: {} });
const loading = ref(false);
const s = computed(() => data.value.summary || {});
const weekLabel = computed(() => (data.value.from ? `${dayjs(data.value.from).format('DD/MM')} – ${dayjs(data.value.to).format('DD/MM/YYYY')}` : ''));

async function load() {
  loading.value = true;
  try { data.value = await http.get('transport/programming', { start: start.value }); } catch (e) { message.error(e?.data?.message || L('Could not load.', 'No se pudo cargar.')); }
  loading.value = false;
}
function go(d) { start.value = d; load(); }
function move(n) { go(dayjs(data.value.from || start.value).add(n, 'day').format('YYYY-MM-DD')); }
onMounted(load);

const ampm = t => (t ? dayjs(`2000-01-01 ${t}`).format('h:mm A') : '');
const busNo = b => String(b).replace(/^Bus\s+/i, '');
const pct = (a, b) => (b ? `${Math.round((a / b) * 100)} %` : '—');
const w = (a, b) => (b ? `${Math.min(100, Math.round((a / b) * 100))}%` : '0%');
const money0 = v => Number(v || 0).toLocaleString('es-PE', { maximumFractionDigits: 0 });
const money = v => Number(v || 0).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
// Colour = the share of the seats: sold for a past day / today, the forecast for one to come (the user, 2026-11-26):
// under 80 % red, 80-89 % green, 90 % or more orange (reinforce); a bus clash marks the time red.
// Colours (the user, 2026-11-26): a departure that already left (a past day, or today over an hour ago) by what it carried --
// red under the break-even (it lost money), blue from it to a full bus, green full; one still to come in orange (sold dark,
// forecast light). A bus clash marks the time red.
const be = computed(() => data.value.break_even?.rate ?? 0.6);
const occ = x => (x.seats ? x.sold / x.seats : null);
function cls(x) {
  let lvl = 'st-fut';
  if (x.gone && x.source === 'plan') {
    lvl = 'st-na';   // in the plan but it did not run (nothing in Jelaf)
  } else if (x.gone) {
    const o = occ(x);
    // Its own income vs costs when Murano has the trip (TransportProfit), else the break-even occupancy.
    const lost = x.money ? x.money.profit < 0 : (o !== null && o < be.value);
    lvl = lost ? 'st-red' : o === null ? 'st-blue' : o >= 1 ? 'st-full' : 'st-blue';
  }
  return x.alerts.length ? `${lvl} st-bad` : lvl;
}
// ---- the live chips: the same rules the server counts with (TransportProgramming::week summary), on the shown direction.
const CHIPS = [
  { key: 'reinforce', cls: 'c-hi', name: ['reinforce', 'reforzar'], help: ['Forecast at 90 % of the seats or more: add a bus.', 'Pronóstico de 90 % de los asientos o más: conviene agregar un bus.'] },
  { key: 'loss', cls: 'c-bad', name: ['at a loss', 'en pérdida'], help: ['Departures that already left and did not cover their costs (income under costs, or under the break-even occupancy when the trip has no costs yet).', 'Salidas que ya partieron y no cubrieron sus egresos (ingresos menores que egresos, o por debajo de la ocupación de equilibrio si el viaje aún no tiene egresos).'] },
  { key: 'conflicts', cls: '', name: ['double assignments', 'doble asignación'], help: ['The same bus on two departures it cannot make: it leaves twice from the same side within 20 h, or from the other end less than 10 h later (it cannot arrive in time). Change the bus of one of them.', 'El mismo bus en dos salidas que no puede cumplir: sale dos veces del mismo lado en menos de 20 h, o sale del otro extremo menos de 10 h después (no alcanza a llegar). Cambia el bus de una de las dos.'] },
  { key: 'plan_only', cls: 'c-plain', name: ['plan only', 'solo plan'], help: ['In the plan, nothing sold / not open in Jelaf yet (days to come).', 'En el plan, sin ventas / aún no abierta en Jelaf (días por venir).'] },
  { key: 'jelaf_only', cls: 'c-plain', name: ['Jelaf only', 'fuera de plan'], help: ['Open in Jelaf, not in the plan (days to come).', 'Abierta en Jelaf, no está en el plan (días por venir).'] },
];
const chip = ref(null);
const chipDef = computed(() => CHIPS.find(c => c.key === chip.value) || null);
const isLoss = x => x.gone && x.source !== 'plan' && (x.money ? x.money.profit < 0 : (x.seats && x.sold / x.seats < be.value));
const chipRows = computed(() => {
  const out = Object.fromEntries(CHIPS.map(c => [c.key, []]));
  for (const d of data.value.days || []) {
    for (const x of d.departures || []) {
      if (x.removed || !showSide(x.side)) continue;
      const r = { d, x };
      if (x.suggest === 'reinforce') out.reinforce.push(r);
      if (isLoss(x)) out.loss.push(r);
      if (x.alerts?.length) out.conflicts.push(r);
      if (!d.past && x.source === 'plan') out.plan_only.push(r);
      if (!d.past && x.source === 'jelaf') out.jelaf_only.push(r);
    }
  }
  return out;
});
function chipWhy(x) {
  if (chip.value === 'conflicts') return x.alerts.join(' · ');
  if (chip.value === 'loss') return x.money ? `${L('Result', 'Resultado')} − S/ ${money0(Math.abs(x.money.profit))}` : `${pct(x.sold, x.seats)} < ${Math.round(be.value * 100)} %`;
  if (chip.value === 'reinforce') return `${L('Forecast', 'Pronóstico')} ${pct(x.forecast, x.seats)}`;
  return chip.value === 'plan_only' ? L('Not open in Jelaf', 'Sin abrir en Jelaf') : L('Not in the plan', 'No está en el plan');
}
const bySold = d => d.past;
const canAdd = d => data.value.can_edit && !d.past;

const busOptions = computed(() => sortByLabel((data.value.vehicles || []).map(v => ({ value: v.id, label: `${v.name}${v.seats ? ` · ${v.seats} as.` : ''}${v.plate ? ` · ${v.plate}` : ''}` }))));
const tagOptions = computed(() => (data.value.tags || []).map(t => ({ value: t, label: t })));
const terminalOptions = side => (data.value.terminals?.[side] || []).map(t => ({ value: t, label: t }));

// The terminal columns of a side, as the Excel has them.
const tcols = side => data.value.terminal_cols?.[side] || [];
// A departure's time per column; one leaving from a terminal without a column shows its time in the first one.
const stopTime = (x, t, side) => x.stops?.[t]?.time || (t === tcols(side)[0] && !tcols(side).some(c => x.stops?.[c]?.time) ? x.time : null);
const cols = side => ({ gridTemplateColumns: `46px repeat(${tcols(side).length}, minmax(22px, 1fr)) minmax(38px, 1.15fr)` });
const tagShort = t => ({ MASTER: 'MAS', 'EJEC VIP': 'VIP', EJEC: 'EJE', PREM: 'PRE', PREMIUM: 'PRE', TRUX: 'TRX', OPC: 'OPC' }[String(t).toUpperCase()] || String(t).slice(0, 3).toUpperCase());
const SHORT = { CAVASSA: 'CAV', 'PZ NORTE': 'PZN', OLIVOS: 'OLI', CIX: 'CIX', LAMBAYEQUE: 'LAMB' };
const short = t => SHORT[t] || t.charAt(0) + t.slice(1, 6).toLowerCase();
// "18:30" -> "6:30" (evening departures; a morning one keeps its "a").
const hm12 = t => { const [h, m] = t.split(':').map(Number); return `${h % 12 || 12}:${String(m).padStart(2, '0')}${h < 12 ? 'a' : ''}`; };

// ---- the buses
const busSort = ref('most');
const busSortOptions = computed(() => [{ value: 'most', label: L('Most used', 'Más usados') }, { value: 'least', label: L('Least used', 'Menos usados') },
  { value: 'where', label: L('By place', 'Por lugar') }, { value: 'status', label: L('Status', 'Estado') }]);
const buses = computed(() => {
  const list = [...(data.value.buses || [])];
  const by = { most: (a, b) => b.trips - a.trips, least: (a, b) => a.trips - b.trips, where: (a, b) => String(a.where).localeCompare(String(b.where)) || b.trips - a.trips,
    status: (a, b) => Number(a.ok) - Number(b.ok) || b.alerts.length - a.alerts.length };
  return list.sort(by[busSort.value]);
});
// Sales channels of the open departure, the agency first.
const CHANNELS = { Agencia: ['Agency', 'Agencia', '#152d4a'], Web: ['Web', 'Web', '#f28c13'], RedBus: ['RedBus', 'RedBus', '#d92d20'],
  PeruBus: ['PeruBus', 'PeruBus', '#7a5af8'], Kupos: ['Kupos Peru', 'Kupos Perú', '#0ba5ec'], Kiosco: ['Kiosk', 'Kiosco', '#2e9e5b'], Carritoc: ['Carritoc', 'Carritoc', '#98a2b3'] };
const channelRows = computed(() => Object.entries(sel.value?.channels || {})
  .map(([key, v]) => ({ key, n: v.n, amount: v.amount, label: L((CHANNELS[key] || [key, key])[0], (CHANNELS[key] || [key, key])[1]), color: (CHANNELS[key] || [0, 0, '#98a2b3'])[2] }))
  .sort((a, b) => (a.key === 'Agencia' ? -1 : b.key === 'Agencia' ? 1 : b.n - a.n)));

// The bus shown in the panel: the one being picked, else the departure's.
const photoBus = computed(() => (data.value.vehicles || []).find(v => v.id === (edit.vehicle_id || sel.value?.vehicle_id)) || null);

// Kinds with no real data yet stay listed with 0 and their helper (2026-11-27).
const NO_DATA_ROWS = COST_KINDS_ALWAYS;
const costKeys = ['fuel', 'tolls', 'payroll', 'staff', 'depreciation', 'maintenance', 'agency', 'meals'];
const COSTS = { fuel: ['Fuel', 'Combustible'], tolls: ['Tolls', 'Peajes'], payroll: ['Payroll (share of the day)', 'Planilla (parte del día)'], staff: ['Crew pay', 'Pago a tripulación'],
  depreciation: ['Bus depreciation', 'Depreciación del bus'], maintenance: ['Maintenance', 'Mantenimiento'], agency: ['Agency (share of the day)', 'Agencia (parte del día)'], meals: ['Meals', 'Alimentación'] };
const costName = k => L(...(COSTS[k] || [k, k]));
const chName = k => L((CHANNELS[k] || [k, k])[0], (CHANNELS[k] || [k, k])[1]);

// ---- one departure
const sel = ref(null);
const selDay = ref(null);
const edit = reactive({ vehicle_id: null, time: '', tag: null, terminal: null, note: '' });
const saving = ref(false);
function open(x, d) {
  sel.value = x; selDay.value = d;
  Object.assign(edit, { vehicle_id: x.vehicle_id || null, time: x.time || '', tag: x.tag || null, terminal: x.terminal || null, note: x.note || '' });
}
async function post(body) {
  saving.value = true;
  try { await http.post('transport/programming/changes', body); message.success(L('Saved.', 'Guardado.')); sel.value = null; adding.value = null; await load(); } catch (e) { message.error(e?.data?.message || L('Could not save.', 'No se pudo guardar.')); }
  saving.value = false;
}
function save(action) {
  post({ day: selDay.value.date, action, slot_id: sel.value.slot_id, side: sel.value.side, vehicle_id: edit.vehicle_id, time: edit.time, tag: edit.tag, terminal: edit.terminal, note: edit.note });
}
function reinforce() {
  // A reinforcement next to this departure: same side, terminal and service, a quarter of an hour later.
  const t = dayjs(`2000-01-01 ${sel.value.time}`).add(15, 'minute').format('HH:mm');
  adding.value = { day: selDay.value, side: sel.value.side, time: t, terminal: sel.value.terminal || terminalOptions(sel.value.side)[0]?.value, tag: sel.value.tag, vehicle_id: null,
    note: L(`Reinforcement of the ${ampm(sel.value.time)}`, `Refuerzo de la de ${ampm(sel.value.time)}`) };
  sel.value = null;
}
async function undo(id) {
  saving.value = true;
  try { await http.delete(`transport/programming/changes/${id}`); message.success(L('Undone.', 'Deshecho.')); sel.value = null; await load(); } catch (e) { message.error(e?.data?.message || 'Error'); }
  saving.value = false;
}

// ---- new departure
const adding = ref(null);
function openAdd(d, side) {
  adding.value = { day: d, side, time: '', terminal: terminalOptions(side)[0]?.value, tag: null, vehicle_id: null, note: '' };
}
function saveAdd() {
  const a = adding.value;
  post({ day: a.day.date, action: 'add', side: a.side, terminal: a.terminal, time: a.time, tag: a.tag, vehicle_id: a.vehicle_id, note: a.note });
}

const exporting = ref(false);
async function exportWeek() {
  exporting.value = true;
  try {
    const cid = getActingCompanyId();
    const q = new URLSearchParams({ start: data.value.from || start.value, ...(cid ? { company_id: cid } : {}) });
    await http.download(`transport/programming/export?${q}`, `Programacion ${dayjs(data.value.from).format('DD-MM-YYYY')}.xlsx`);
  } catch (e) { message.error(L('The file could not be made.', 'No se pudo generar el archivo.')); }
  exporting.value = false;
}
</script>

<style scoped>
/* Navy and orange, the board bar's palette (2026-11-26). */
.pg { --navy: #152d4a; --navy2: #27507d; --orange: #f28c13; --orange2: #f9a83a; --line: #e3e8ef; }
.pg-top { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 8px; }
.pg-nav { display: flex; align-items: center; gap: 6px; }
.pg-week { color: var(--navy); font-size: 14px; min-width: 140px; text-align: center; }
.pg-chips { display: flex; gap: 5px; flex-wrap: wrap; flex: 1; justify-content: center; min-width: 0; }
.pg-chip { font-size: 11.5px; padding: 2px 7px; border-radius: 999px; background: #f2f5f9; color: #475467; white-space: nowrap; }
.pg-chip b { font-size: 13px; }
.pg-chip.c-hi { background: #fff1e0; color: #b45f06; }
.pg-chip.c-lo { background: #eaf0f7; color: #344e6f; }
.pg-chip.c-bad { background: #fde8e8; color: #b42318; }
.pg-chip.c-ok { background: #e8f6ee; color: #1f7a45; }
.pg-chip.live { cursor: pointer; }
.pg-chip.live:hover { filter: brightness(0.95); text-decoration: underline; }
.pg-chip-help { font-size: 12px; color: #667085; margin: 0 0 8px; }
.pg-chip-none { padding: 16px; text-align: center; color: #98a2b3; }
.pg-chip-t { width: 100%; border-collapse: collapse; font-size: 12.5px; table-layout: fixed; }
.pg-chip-t th { text-align: left; font-weight: 600; color: #667085; border-bottom: 1px solid #eaecf0; padding: 4px 6px; }
.pg-chip-t th:nth-child(1) { width: 70px; } .pg-chip-t th:nth-child(2) { width: 72px; } .pg-chip-t th:nth-child(3) { width: 82px; }
.pg-chip-t th:nth-child(4) { width: 90px; } .pg-chip-t th:nth-child(5) { width: 70px; }
.pg-chip-t td { padding: 4px 6px; border-bottom: 1px solid #f2f4f7; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pg-chip-t tbody tr { cursor: pointer; }
.pg-chip-t tbody tr:hover { background: #f5f8ff; }
.pg-chip-t .r { text-align: right; }
.pg-tools { display: flex; align-items: center; gap: 8px; }
.pg-at { font-size: 11.5px; color: #667085; }

/* Light layout (2026-11-26, "muy cargada"): no boxes nor side lines -- day heads, two route bands, rows split by a hairline. */
.pg-wrap { border: 1px solid var(--line); border-radius: 10px; overflow: hidden; background: #fff; }
.pg-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); }
.pg-heads { background: linear-gradient(100deg, var(--navy), var(--navy2)); }
.pg-dh { color: #fff; padding: 6px 10px 7px; border-left: 1px solid rgba(255, 255, 255, .12); }
.pg-dh:first-child { border-left: none; }
.pg-dh.today { background: linear-gradient(180deg, var(--orange2), var(--orange)); }
.pg-dh.past { opacity: .75; }
.pg-dname { font-weight: 700; font-size: 13px; display: flex; align-items: center; gap: 6px; }
.pg-tag-today { font-size: 10px; text-transform: uppercase; background: rgba(255, 255, 255, .25); border-radius: 4px; padding: 0 4px; }
.pg-dsub { font-size: 11px; opacity: .9; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pg-band { display: flex; align-items: center; gap: 10px; padding: 5px 12px; background: #f6f8fb; border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); }
.pg-band span { font-size: 12px; font-weight: 800; letter-spacing: .12em; color: var(--navy); }
.pg-band::after { content: ''; flex: 1; height: 2px; background: linear-gradient(90deg, var(--orange), transparent); border-radius: 2px; }
.pg-lists { max-height: calc(50vh - 120px); min-height: 160px; overflow-y: auto; }
.pg-col { border-left: 1px solid #f0f2f5; padding: 2px 0 4px; min-width: 0; }
.pg-col:first-child { border-left: none; }
.pg-col.today { background: #fffaf2; }
.pg-col.past { opacity: .72; }
.pg-row-d { padding: 4px 9px 5px; cursor: pointer; border-bottom: 1px solid #f2f4f7; transition: background-color .15s; }
.pg-row-d:hover { background: #eef3fa; }
.pg-row-d.planonly .pg-time { color: #98a2b3; }
.pg-row-d.removed { opacity: .45; text-decoration: line-through; }
.pg-l1 { display: flex; align-items: center; gap: 5px; font-size: 11.5px; white-space: nowrap; overflow: hidden; }
.pg-time { color: var(--navy); font-size: 12px; }
.pg-bus { font-weight: 600; color: #344054; }
.pg-bus.tentative { font-weight: 500; color: #8a94a6; font-style: italic; }
.pg-bus.none { color: #c0c6d0; }
.pg-svc { font-size: 9.5px; color: #7b8798; letter-spacing: .03em; overflow: hidden; text-overflow: ellipsis; }
.pg-warn { color: #d92d20; font-size: 11px; }
.pg-flag { font-size: 9.5px; background: var(--orange); color: #fff; border-radius: 3px; padding: 0 3px; }
.pg-l2 { display: flex; align-items: center; gap: 6px; margin-top: 2px; }
.pg-bar { position: relative; flex: 1; height: 4px; background: #eef1f5; border-radius: 2px; overflow: hidden; }
.pg-bar i { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 2px; }
.pg-bar .fc { background: #c9d5e4; }
.pg-bar .sd { background: var(--navy2); }
.pg-num { font-size: 11px; color: #667085; font-variant-numeric: tabular-nums; white-space: nowrap; }
.pg-num small { color: #b0b8c4; }
.pg-num b { color: #344054; }
/* What to do, in colour only: orange = reinforce, slate = low, red = bus clash. */
.st-hi .pg-bar .fc { background: rgba(242, 140, 19, .45); }
.st-hi .pg-bar .sd { background: var(--orange); }
.st-hi .pg-num b { color: #c46a06; }
.st-lo .pg-bar .sd { background: #9fb0c6; }
.st-lo .pg-num b { color: #7b8ba3; }
.st-bad .pg-time { color: #d92d20; }
.pg-add { display: block; padding: 3px 9px; font-size: 11px; color: #98a2b3; }
.pg-add:hover { color: var(--orange); }
/* The day's grid like the Excel: service / bus, then a column per terminal. */
.pg-tr { display: grid; align-items: center; column-gap: 2px; }
.pg-th { padding: 3px 9px 2px; font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #98a2b3; border-bottom: 1px solid #eef1f5; }
.pg-th span { text-align: center; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pg-who { display: flex; flex-direction: column; line-height: 1.1; min-width: 0; }
.pg-who b { font-size: 11.5px; color: #344054; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pg-who b.tentative { font-weight: 500; color: #8a94a6; font-style: italic; }
.pg-who b.none { color: #c0c6d0; }
.pg-who small { font-size: 9px; color: #8a94a6; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pg-t { text-align: center; font-size: 11.5px; color: transparent; font-variant-numeric: tabular-nums; }
.pg-t.on { color: var(--navy); font-weight: 600; }
.st-bad .pg-t.on { color: #d92d20; }
.pg-row-d.planonly .pg-t.on { color: #98a2b3; }
.pg-prices { border-top: 1px solid var(--line); background: #fbfcfe; }
.pg-prices .pg-col { padding: 4px 9px 5px; }
.pg-price { font-size: 10.5px; color: #475467; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pg-price b { color: var(--navy); }
.pg-price span + span { margin-left: 4px; }
.pg-price.muted { color: #b0b8c4; }
.pg-price.paid { color: #c46a06; }
.pg-buses { margin-top: 10px; border: 1px solid var(--line); border-radius: 10px; overflow: hidden; background: #fff; }
.pg-band-b { border-top: none; }
.pg-bsort { margin-left: auto; order: 3; }
.pg-band-b::after { order: 2; }
.pg-btable { width: 100%; border-collapse: collapse; font-size: 12px; }
.pg-btable th { text-align: left; font-size: 10.5px; text-transform: uppercase; letter-spacing: .04em; color: #98a2b3; padding: 5px 10px; border-bottom: 1px solid var(--line); font-weight: 700; }
.pg-btable td { padding: 4px 10px; border-bottom: 1px solid #f2f4f7; color: #344054; }
.pg-btable td small { color: #98a2b3; }
.pg-btable .r { text-align: right; font-variant-numeric: tabular-nums; }
.pg-btable tr.bad td { background: #fff8f7; }
.pg-btable tr:hover td { background: #f5f8fc; }
.pg-occ { display: flex; align-items: center; gap: 6px; max-width: 160px; }
.pg-occ span { font-size: 11px; color: #667085; min-width: 34px; }
.pg-ok { font-size: 11px; color: #1f7a45; }
.pg-al { font-size: 10.5px; border-radius: 4px; padding: 0 5px; margin-right: 4px; }
.pg-al.bad { background: #fde8e8; color: #b42318; }
.pg-al.warn { background: #fff1e0; color: #b45f06; }
/* Bar colours by the share of the seats. */
.st-ok .pg-bar .sd { background: #2e9e5b; }
.st-ok .pg-bar .fc { background: rgba(46, 158, 91, .3); }
.st-ok .pg-num b { color: #1f7a45; }
.st-red .pg-bar .sd { background: #d92d20; }
.st-red .pg-bar .fc { background: rgba(217, 45, 32, .25); }
.st-red .pg-num b { color: #b42318; }
.pg-ch { margin: 6px 0 10px; }
.pg-chbar { display: flex; height: 10px; border-radius: 5px; overflow: hidden; background: #eef1f5; margin-bottom: 6px; }
.pg-chbar i { display: block; height: 100%; }
.pg-chrow { display: grid; grid-template-columns: 12px 1fr 50px 80px; gap: 6px; align-items: center; font-size: 12.5px; padding: 2px 0; }
.pg-chrow .dot { width: 10px; height: 10px; border-radius: 3px; }
.pg-chrow .r { text-align: right; font-variant-numeric: tabular-nums; }
.pg-sellers { font-size: 11.5px; color: #667085; margin: 2px 0 0 18px; }
.pg-h { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #98a2b3; margin: 10px 0 4px; }
/* The departure panel (2026-11-26): roomier, programming in a bordered box, sales as a table, the bus's photo. */
.pg-dl { grid-template-columns: 120px 1fr !important; gap: 6px 12px !important; font-size: 13.5px !important; margin-bottom: 14px !important; }
.pg-box { border: 1px solid #d0d9e6; border-radius: 10px; padding: 12px 14px 10px; margin: 4px 0 16px; background: #fbfcfe; }
.pg-box-t { font-size: 12px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: var(--navy); margin-bottom: 8px; }
.pg-box :deep(.ant-form-item) { margin-bottom: 10px; }
.pg-stable { width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 6px; }
.pg-stable th { text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #98a2b3; padding: 5px 8px; border-bottom: 1px solid var(--line); }
.pg-stable td { padding: 6px 8px; border-bottom: 1px solid #f2f4f7; }
.pg-stable .r { text-align: right; font-variant-numeric: tabular-nums; }
.pg-stable tfoot td { font-weight: 700; border-bottom: none; border-top: 1px solid var(--line); }
.pg-stable .dot { display: inline-block; width: 9px; height: 9px; border-radius: 3px; margin-right: 7px; }
.pg-i { color: #98a2b3; margin-left: 5px; cursor: help; }
.pg-muted { font-size: 12px; color: #667085; margin-bottom: 6px; }
.pg-photo { border: 1px solid var(--line); border-radius: 10px; overflow: hidden; margin-bottom: 14px; }
.pg-photo img { display: block; width: 100%; max-height: 240px; object-fit: cover; background: #f2f5f9; }
.pg-nophoto { height: 120px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; color: #b0b8c4; background: #f6f8fb; font-size: 12px; }
.pg-nophoto :deep(.anticon) { font-size: 32px; }
.pg-photo-cap { padding: 6px 10px; font-size: 12.5px; color: #475467; border-top: 1px solid var(--line); }
.pg-end { margin-top: 4px; padding-top: 10px; border-top: 1px dashed var(--line); font-size: 12.5px !important; }
.pg-legend-i { color: #27507d; font-size: 12px; cursor: help; margin-left: 4px; white-space: nowrap; }
.pg-legend p { margin: 0 0 6px; font-size: 12.5px; color: #344054; }
.pg-legend h4 { margin: 8px 0 4px; font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: #f28c13; }
.pg-legend h4:first-child { margin-top: 0; }
.pg-fc { margin-top: 4px; padding: 6px 8px; background: #f6f8fb; border-radius: 6px; font-size: 12.5px; }
.pg-fc small { display: block; color: #667085; margin-top: 2px; }
.pg-legend div { display: flex; align-items: center; gap: 7px; font-size: 12.5px; line-height: 21px; color: #344054; }
.pg-legend i { display: inline-block; width: 12px; height: 8px; border-radius: 2px; }
.pg-hov { font-size: 12.5px; color: #344054; }
.pg-hov-r { display: flex; justify-content: space-between; gap: 12px; }
.pg-hov-r span { color: #667085; }
.pg-hov-ch { font-size: 11.5px; color: #667085; margin: 0 0 6px; }
.pg-hov-ex { margin: 4px 0; padding: 6px 8px; background: #f6f8fb; border-radius: 6px; }
.pg-hov-ex small { display: block; color: #667085; margin-top: 2px; }
.pg-hov-c { font-size: 11px; color: #98a2b3; margin-top: 4px; }
/* Colours (2026-11-26): left = red / blue / green by what it carried; to come = orange. */
.pg-row-d .pg-bar .sd { background: #98a2b3; }
.st-red .pg-bar .sd { background: #d92d20 !important; }
.st-red .pg-num { color: #b42318; }
.st-blue .pg-bar .sd { background: #2f6fd6 !important; }
.st-blue .pg-num { color: #1d4ea8; }
.st-full .pg-bar .sd { background: #2e9e5b !important; }
.st-full .pg-num { color: #1f7a45; }
.st-fut .pg-bar .sd { background: #f28c13 !important; }
.st-fut .pg-bar .fc { background: rgba(242, 140, 19, .28) !important; }
.st-fut .pg-num b { color: #c46a06; }
.st-red .pg-bar .fc, .st-blue .pg-bar .fc, .st-full .pg-bar .fc { display: none; }
.pg-th span { color: #101828 !important; font-weight: 800 !important; font-size: 9px; letter-spacing: -.02em !important; overflow: visible !important; text-overflow: clip !important; }
.pg-be { font-size: 11.5px !important; color: #667085 !important; margin-top: 6px !important; }
.pg-stable tr.pg-sub td { background: #f6f8fb; }
.pg-stable tfoot tr.neg td { color: #b42318; }
.pg-stable tfoot tr.pos td { color: #1f7a45; }
.pg-est { color: #c46a06; font-size: 10.5px; margin-left: 5px; }
/* One line per departure (2026-11-26). */
.pg-row-d { padding: 3px 4px 0 !important; }
.pg-th { padding: 3px 4px 2px !important; }
.pg-row-d .pg-tr { min-height: 18px; }
.pg-who { flex-direction: row !important; align-items: baseline; gap: 3px; line-height: 1.2 !important; }
.pg-who small { font-size: 9px !important; letter-spacing: .02em; color: #667085 !important; font-weight: 600; }
.pg-row-d .pg-num { text-align: right; font-size: 10.5px; white-space: nowrap; overflow: hidden; }
.pg-row-d .pg-flag { margin-left: 2px; padding: 0 2px; }
.pg-row-d .pg-warn { margin-left: 2px; }
.pg-th .r { text-align: right; }
@media (max-width: 1400px) { .pg-th span { font-size: 8.5px !important; } .pg-row-d .pg-t, .pg-who b { font-size: 11px; } .pg-row-d .pg-num { font-size: 10px; } }
.pg-line { position: relative; height: 3px; margin: 2px -4px 0; background: #f0f3f7; }
.pg-line i { position: absolute; left: 0; top: 0; bottom: 0; }
.pg-line .fc { background: #c9d5e4; }
.pg-line .sd { background: #98a2b3; }
.st-red .pg-line .sd { background: #d92d20; }
.st-blue .pg-line .sd { background: #2f6fd6; }
.st-full .pg-line .sd { background: #2e9e5b; }
.st-fut .pg-line .sd { background: #f28c13; }
.st-fut .pg-line .fc { background: rgba(242, 140, 19, .28); }
.st-red .pg-line .fc, .st-blue .pg-line .fc, .st-full .pg-line .fc, .st-na .pg-line .fc { display: none; }
.st-na .pg-num, .st-na .pg-t.on { color: #b0b8c4 !important; }
.pg-lists { max-height: calc(50vh - 105px) !important; }
.pg-ht { border-collapse: collapse; font-size: 12.5px; color: #344054; min-width: 220px; }
.pg-ht td { padding: 2px 0; }
.pg-ht td.r { text-align: right; padding-left: 16px; font-variant-numeric: tabular-nums; white-space: nowrap; }
.pg-ht-sub td { font-size: 11px; color: #667085; padding-top: 0; }
.pg-ht-sep td { border-top: 1px solid #e3e8ef; padding-top: 4px; }
.pg-ht-tot td { border-top: 1px solid #c9d2de; font-weight: 700; padding-top: 4px; }
.pg-ht-tot.neg td { color: #b42318; }
.pg-ht-tot.pos td { color: #1f7a45; }
/* Income and expenses (2026-11-26): block heads, indented lines, block totals, the result on its colour in white. */
.pg-ie .pg-ie-h td { font-weight: 700; color: var(--navy); background: #f6f8fb; padding-top: 7px; }
.pg-ie .pg-ie-l td:first-child { padding-left: 22px; color: #475467; }
.pg-ie .pg-ie-l td.r { padding-right: 22px; color: #475467; }
.pg-ie .pg-ie-t td { font-weight: 700; border-top: 1px solid #d0d9e6; }
.pg-ie tfoot tr td { color: #fff !important; font-size: 14px; font-weight: 800; padding: 8px; }
.pg-ie tfoot tr.neg td { background: #d92d20; }
.pg-ie tfoot tr.pos td { background: #2e9e5b; }
.pg-ie tfoot tr td:first-child { border-radius: 6px 0 0 6px; }
.pg-ie tfoot tr td:last-child { border-radius: 0 6px 6px 0; }
.pg-need { border: 1px solid #d0d9e6; border-radius: 8px; padding: 8px 12px; margin: 8px 0 12px; font-size: 13.5px; color: #344054; background: #fbfcfe; }
.pg-sug { border-radius: 8px; padding: 8px 10px; margin-bottom: 8px; font-size: 13px; }
.pg-sug.reinforce { background: #fff1e0; color: #7a3e00; }
.pg-sug.low { background: #eaf0f7; color: #233b57; }
.pg-dl { display: grid; grid-template-columns: 110px 1fr; gap: 4px 10px; margin: 0; font-size: 13px; }
.pg-dl dt { color: #667085; }
.pg-dl dd { margin: 0; }
.pg-row { display: flex; gap: 8px; }
.pg-actions { display: flex; gap: 6px; flex-wrap: wrap; }
.pg-hint { margin-top: 8px; font-size: 12px; color: #667085; }
@media (max-width: 900px) { .pg-grid { grid-template-columns: 1fr; } .pg-lists { max-height: none; } }
.pg-nodata td { color: #98a2b3; }
.pg-ni { margin-left: 4px; cursor: help; color: #98a2b3; }
</style>

<style>
/* The departure panel's title on the boards' navy (2026-11-26). Unscoped: the drawer is rendered outside this component. */
.pg-drawer .ant-drawer-header { background: linear-gradient(100deg, #152d4a 0%, #1f3d63 60%, #27507d 100%); border-bottom: 3px solid #f28c13; }
.pg-drawer .ant-drawer-title { color: #fff; font-weight: 700; }
.pg-drawer .ant-drawer-close { color: rgba(255, 255, 255, 0.85); }
.pg-drawer .ant-drawer-close:hover { color: #fff; }
.pg-nodata td { color: #98a2b3; }
.pg-ni { margin-left: 4px; cursor: help; color: #98a2b3; }
</style>