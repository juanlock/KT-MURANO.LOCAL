<template>
  <!-- Flota (user, 2026-11-27 / 2026-12-04): fleet KPIs, then the analysis sections (alerts by date, buses without recent
       maintenance, maintenance per bus, efficiency per bus), and the detailed buses table at the bottom. All from real data:
       vehicle_maintenances + transport_fuel_loads + the departures run. -->
  <div class="fl">
    <a-spin :spinning="loading">
      <!-- Summary / Buses switch on the cards' line and one-line cards (user, 2026-12-05: more buses on the screen). -->
      <div class="fl-top">
        <a-segmented v-model:value="flTab" class="fl-switch" :options="[{ value: 'summary', label: L('Summary', 'Resumen') }, { value: 'buses', label: L('Buses', 'Buses') }]" />
        <TransportStrip :items="tiles" :toggle="false" class="fl-strip" />
      </div>

      <div v-show="flTab === 'summary'" ref="gridEl" class="fl-grid4">
        <!-- Pending alerts (user, 2026-12-05): not by date -- an alert stays until someone attends it. Loaded twice the same
             day, a bus that left with no fuel, a load that fed no departure. -->
        <div class="fl-box" style="--fl-c: #C0392B">
          <div class="fl-band"><span>{{ L('Pending alerts', 'Alertas pendientes') }}</span>
            <a-tooltip :title="L('Fuel-record issues still not attended (last 90 days). Click a row to open the bus; ✓ marks it attended and it stops showing.', 'Problemas del registro de combustible aún no atendidos (últimos 90 días). Clic en una fila para abrir el bus; ✓ la marca como atendida y deja de mostrarse.')"><InfoCircleOutlined class="fl-i" /></a-tooltip>
            <b class="fl-count">{{ (fb.alerts || []).length }}</b>
          </div>
          <!-- Table convention (frontend.md): one line per row, no scroll on a board; what does not fit goes to "Ver todos". -->
          <table class="fl-t fl-al-t">
            <colgroup><col style="width: 92px"><col style="width: 90px"><col><col style="width: 34px"></colgroup>
            <thead><tr><th>{{ L('Date', 'Fecha') }}</th><th>Bus</th><th>{{ L('Alert', 'Alerta') }}</th><th /></tr></thead>
            <tbody>
              <tr v-for="a in (fb.alerts || []).slice(0, ALERTS_SHOWN)" :key="a.bus_id + a.kind + a.date" class="fl-row" @click="openAlert(a)">
                <td>{{ fmt.date(a.date) }}</td>
                <td><b>{{ a.bus }}</b></td>
                <td class="fl-ell"><a-tooltip :title="alertText(a)"><span class="fl-dot" :class="a.kind === 'no_fuel' ? 'bad' : 'warn'" />{{ alertShort(a) }}</a-tooltip></td>
                <td class="r" @click.stop>
                  <a-popconfirm :title="L('Mark this alert as attended?', '¿Marcar esta alerta como atendida?')" :ok-text="L('Yes', 'Sí')" :cancel-text="L('No', 'No')" @confirm="attend(a)">
                    <a-tooltip :title="L('Attended', 'Atendida')"><a-button size="small" type="text" class="fl-ack"><CheckOutlined /></a-button></a-tooltip>
                  </a-popconfirm>
                </td>
              </tr>
              <tr v-if="!(fb.alerts || []).length"><td colspan="4" class="fl-ok-row">{{ L('No pending alerts.', 'Sin alertas pendientes.') }}</td></tr>
            </tbody>
          </table>
          <a v-if="(fb.alerts || []).length > ALERTS_SHOWN" class="fl-all" @click="alertsAll = true">{{ L(`See all (${fb.alerts.length})`, `Ver todos (${fb.alerts.length})`) }}</a>
        </div>

        <!-- Maintenances per bus and month (user, 2026-12-05): buses down, the last 12 months across, the count in each
             cell (darker = more); every cell is live: a click opens that bus's maintenances of that month. -->
        <div class="fl-box" style="--fl-c: #0E7C86">
          <div class="fl-band"><span>{{ L('Maintenances', 'Mantenimientos') }}</span><small class="hm-leg">{{ L('P preventive · R repair · T tyres · I insurance', 'P preventivo · R reparación · Ll llantas · S seguro') }} · <b class="hm-red">{{ L(`red = over the average (${hmAvg.toFixed(1)})`, `rojo = sobre el promedio (${hmAvg.toFixed(1)})`) }}</b></small>
            <a-tooltip :title="L('How many maintenances each bus had in each of the last 12 months (vehicle_maintenances). Click a cell for those invoices; click the bus for all of them.', 'Cuántos mantenimientos tuvo cada bus en cada uno de los últimos 12 meses. Clic en una celda para ver esas facturas; clic en el bus para verlas todas.')"><InfoCircleOutlined class="fl-i" /></a-tooltip>
          </div>
          <div>
            <table class="fl-t fl-hm">
              <thead><tr><th>Bus</th><th v-for="k in monthKeys" :key="k" class="c">{{ monthLabel(k) }}</th><th class="c">Σ</th></tr></thead>
              <tbody>
                <tr v-for="b in maintGrid.slice(0, GRID_SHOWN)" :key="b.id">
                  <td class="fl-row" @click="openMaint(b)"><b>{{ b.name }}</b></td>
                  <td v-for="k in monthKeys" :key="k" class="c fl-hm-c" :style="hmStyle(b.months?.[k]?.n)"
                    :class="{ 'fl-row': b.months?.[k]?.n }" @click="b.months?.[k]?.n && openMaint(b, k)">
                    <a-tooltip v-if="b.months?.[k]?.n" :title="hmTip(b, k)"><div class="hm-n">{{ b.months[k].n }}</div><div class="hm-t">{{ hmTypes(b, k) }}</div></a-tooltip>
                  </td>
                  <td class="c"><b>{{ b.total12 || '' }}</b></td>
                </tr>
              </tbody>
            </table>
            <a v-if="maintGrid.length > GRID_SHOWN" class="fl-all" @click="listAll = 'grid'">{{ L(`See all (${maintGrid.length})`, `Ver todos (${maintGrid.length})`) }}</a>
          </div>
        </div>

        <!-- Efficiency ranking: km per gallon on the routes it ran, the most efficient first. Click = its fuel loads. -->
        <div class="fl-box" style="--fl-c: #2E7D32">
          <div class="fl-band"><span>{{ L('Efficiency per bus (km per gallon)', 'Eficiencia por bus (km por galón)') }}</span>
            <a-tooltip :title="effHelp"><InfoCircleOutlined class="fl-i" /></a-tooltip>
          </div>
          <div>
            <table class="fl-t fl-rank">
              <tbody>
                <tr v-for="(b, i) in effRank.slice(0, ALERTS_SHOWN)" :key="b.id" class="fl-row" @click="openById(b.id)">
                  <td class="fl-pos">{{ i + 1 }}</td>
                  <td class="fl-rb"><b>{{ b.name }}</b><i class="fl-track" :style="{ width: trackW(b.km_gal, effMax), background: effDot(i) }" /></td>
                  <td class="fl-rv r"><b :style="{ color: effDot(i) }">{{ b.km_gal }}</b> <small>km/gal · {{ b.trips }} {{ L('dep.', 'sal.') }}</small></td>
                </tr>
                <tr v-if="!effRank.length"><td colspan="3" class="fl-empty">{{ L('Not enough validated fuel to measure efficiency.', 'No hay suficiente combustible validado para medir la eficiencia.') }}</td></tr>
              </tbody>
            </table>
            <a v-if="effRank.length > ALERTS_SHOWN" class="fl-all" @click="listAll = 'eff'">{{ L(`See all (${effRank.length})`, `Ver todos (${effRank.length})`) }}</a>
          </div>
        </div>
        <!-- Maintenance spend per bus and month (user, 2026-12-05: bigger, "por mes" like the grid above): S/ in each cell,
             the services below; live cells open that month's invoices. -->
        <div class="fl-box" style="--fl-c: #6A3FA0">
          <div class="fl-band"><span>{{ fb.money ? L('Maintenance spend (S/)', 'Gasto de mantenimiento (S/)') : L('Gallons loaded', 'Galones cargados') }}</span><small class="hm-leg"><b class="hm-red">{{ L(`red = over the average (${fb.money ? 'S/ ' + money0(spendAvg) : money0(spendAvg) + ' gal'})`, `rojo = sobre el promedio (${fb.money ? 'S/ ' + money0(spendAvg) : money0(spendAvg) + ' gal'})`) }}</b></small>
            <a-tooltip :title="fb.money ? L('What each bus spent on maintenance in each of the last 12 months, the one that spends most first. Click a cell for those invoices.', 'Lo que gastó cada bus en mantenimiento en cada uno de los últimos 12 meses, el que más gasta primero. Clic en una celda para ver esas facturas.') : L('Gallons loaded (Repsol) by each bus in each of the last 12 months, the one that loads most first. Click for the bus loads.', 'Galones cargados (Repsol) por cada bus en cada uno de los últimos 12 meses, el que más carga primero. Clic para ver las cargas del bus.')"><InfoCircleOutlined class="fl-i" /></a-tooltip>
          </div>
          <div>
            <table class="fl-t fl-hm">
              <thead><tr><th>Bus</th><th v-for="k in monthKeys" :key="k" class="c">{{ monthLabel(k) }}</th><th class="c">Σ</th></tr></thead>
              <tbody>
                <tr v-for="b in spendGrid.slice(0, GRID_SHOWN)" :key="b.id">
                  <td class="fl-row" @click="openMaint(b)"><b>{{ b.name }}</b></td>
                  <td v-for="k in monthKeys" :key="k" class="c fl-hm-c" :style="spendStyle(b.cells[k])" :class="{ 'fl-row': b.cells[k] }"
                    @click="b.cells[k] && spendClick(b, k)">
                    <template v-if="b.cells[k]"><div class="hm-n">{{ b.cells[k].top }}</div><div class="hm-t">{{ b.cells[k].sub }}</div></template>
                  </td>
                  <td class="c"><b>{{ kS(b.sum12) }}</b></td>
                </tr>
              </tbody>
            </table>
            <a v-if="spendGrid.length > GRID_SHOWN" class="fl-all" @click="listAll = 'spend'">{{ L(`See all (${spendGrid.length})`, `Ver todos (${spendGrid.length})`) }}</a>
          </div>
        </div>
      </div>

      <!-- The detailed buses table, in its own tab (user, 2026-12-05). -->
      <div v-show="flTab === 'buses'" ref="busesEl" class="fl-box" style="--fl-c: #1F5FA8">
        <div class="fl-band"><span>{{ L('BUSES', 'BUSES') }}</span>
          <a-segmented v-model:value="busSort" size="small" :options="busSortOptions" class="fl-sort" />
        </div>
        <div class="fl-fit">
          <table class="fl-t fl-buses">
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
              <tr v-for="b in buses.slice(0, BUSES_SHOWN)" :key="b.id" :class="{ bad: !b.ok }" class="fl-row" @click="openBus(b)">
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
          <a v-if="buses.length > BUSES_SHOWN" class="fl-all" @click="busesAll = true">{{ L(`See all (${buses.length})`, `Ver todos (${buses.length})`) }}</a>
        </div>
      </div>
    </a-spin>

    <!-- "Ver todos" of the other three boxes (the board shows the first 10, no scroll). -->
    <a-modal :open="!!listAll" :footer="null" :width="['grid', 'spend'].includes(listAll) ? '96vw' : '760px'" :style="{ top: '16px', maxWidth: '1400px' }" :title="listTitle" @cancel="listAll = null">
      <div class="fl-scroll fl-modal">
        <!-- Usage list (user, 2026-12-05): every bus by km run in 90 days, the most used first; a row opens its fuel. -->
        <table v-if="listAll === 'usage'" class="fl-t">
          <thead><tr><th class="c">#</th><th>Bus</th><th>{{ L('Depot', 'Sede') }}</th><th class="r">Km</th><th class="r">{{ L('Gallons', 'Galones') }}</th><th class="r">km/gal</th><th class="r">{{ L('Departures', 'Salidas') }}</th></tr></thead>
          <tbody>
            <tr v-for="(b, i) in usageList" :key="b.id" class="fl-row" @click="listAll = null; openById(b.id)">
              <td class="c">{{ i + 1 }}</td><td><b>{{ b.name }}</b> <small>{{ b.plate }}</small></td><td>{{ b.sede || '—' }}</td>
              <td class="r"><b>{{ money0(b.km) }}</b></td><td class="r">{{ money0(b.gallons) }}</td><td class="r">{{ b.km_gal ?? '—' }}</td><td class="r">{{ b.trips }}</td>
            </tr>
          </tbody>
        </table>
        <table v-else-if="listAll === 'spend'" class="fl-t fl-hm">
          <thead><tr><th>Bus</th><th v-for="k in monthKeys" :key="k" class="c">{{ monthLabel(k) }}</th><th class="c">Σ</th></tr></thead>
          <tbody>
            <tr v-for="b in spendGrid" :key="b.id">
              <td class="fl-row" @click="listAll = null; openMaint(b)"><b>{{ b.name }}</b></td>
              <td v-for="k in monthKeys" :key="k" class="c fl-hm-c" :style="spendStyle(b.cells[k])" :class="{ 'fl-row': b.cells[k] }"
                @click="b.cells[k] && (listAll = null, spendClick(b, k))">
                <template v-if="b.cells[k]"><div class="hm-n">{{ b.cells[k].top }}</div><div class="hm-t">{{ b.cells[k].sub }}</div></template>
              </td>
              <td class="c"><b>{{ kS(b.sum12) }}</b></td>
            </tr>
          </tbody>
        </table>
        <table v-else-if="listAll === 'grid'" class="fl-t fl-hm">
          <thead><tr><th>Bus</th><th v-for="k in monthKeys" :key="k" class="c">{{ monthLabel(k) }}</th><th class="c">Σ</th></tr></thead>
          <tbody>
            <tr v-for="b in maintGrid" :key="b.id">
              <td class="fl-row" @click="listAll = null; openMaint(b)"><b>{{ b.name }}</b></td>
              <td v-for="k in monthKeys" :key="k" class="c fl-hm-c" :style="hmStyle(b.months?.[k]?.n)" :class="{ 'fl-row': b.months?.[k]?.n }"
                @click="b.months?.[k]?.n && (listAll = null, openMaint(b, k))"><template v-if="b.months?.[k]?.n"><div class="hm-n" :title="hmTip(b, k)">{{ b.months[k].n }}</div><div class="hm-t">{{ hmTypes(b, k) }}</div></template></td>
              <td class="c"><b>{{ b.total12 || '' }}</b></td>
            </tr>
          </tbody>
        </table>
        <table v-else-if="listAll === 'no_maint'" class="fl-t">
          <thead><tr><th>Bus</th><th>{{ L('Depot', 'Sede') }}</th><th>{{ L('Last service', 'Último servicio') }}</th><th class="r">{{ L('Days', 'Días') }}</th><th>{{ L('Status', 'Estado') }}</th></tr></thead>
          <tbody>
            <tr v-for="b in fb.no_maint || []" :key="b.id" class="fl-row" @click="listAll = null; openMaint(b)">
              <td><b>{{ b.name }}</b></td><td>{{ b.sede || '—' }}</td><td>{{ b.last_service ? fmt.date(b.last_service) : L('none', 'ninguno') }}</td>
              <td class="r">{{ b.days_since ?? '—' }}</td>
              <td><span class="fl-al" :class="b.overdue ? 'bad' : 'warn'">{{ b.overdue ? L('overdue', 'vencido') : L('no recent service', 'sin servicio reciente') }}</span></td>
            </tr>
          </tbody>
        </table>
        <table v-else class="fl-t fl-rank">
          <tbody>
            <template v-if="listAll === 'maint'">
              <tr v-for="(b, i) in maintRank" :key="b.id" class="fl-row" @click="listAll = null; openMaint(b)">
                <td class="fl-pos">{{ i + 1 }}</td><td class="fl-rb"><b>{{ b.name }}</b><i class="fl-track" :style="{ width: trackW(fb.money ? b.service_cost : b.services, maintMax) }" /></td>
                <td class="fl-rv r"><b>{{ fb.money ? 'S/ ' + money0(b.service_cost) : b.services }}</b><small v-if="fb.money"> · {{ b.services }} {{ L('svc', 'serv') }}</small></td>
              </tr>
            </template>
            <template v-else>
              <tr v-for="(b, i) in effRank" :key="b.id" class="fl-row" @click="listAll = null; openById(b.id)">
                <td class="fl-pos">{{ i + 1 }}</td><td class="fl-rb"><b>{{ b.name }}</b><i class="fl-track" :style="{ width: trackW(b.km_gal, effMax), background: effDot(i) }" /></td>
                <td class="fl-rv r"><b :style="{ color: effDot(i) }">{{ b.km_gal }}</b> <small>km/gal · {{ b.trips }} {{ L('dep.', 'sal.') }}</small></td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </a-modal>

    <!-- Ver todos of the Buses tab (the tab shows the rows that fit the screen). -->
    <a-modal v-model:open="busesAll" :footer="null" width="96vw" :style="{ top: '16px', maxWidth: '1400px' }" :title="L(`All buses (${buses.length})`, `Todos los buses (${buses.length})`)">
      <div class="fl-scroll fl-modal">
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
              <tr v-for="b in buses" @click.capture="busesAll = false" :key="b.id" :class="{ bad: !b.ok }" class="fl-row" @click="openBus(b)">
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
    </a-modal>

    <!-- Which buses are idle (the "Parados" card). -->
    <a-modal v-model:open="idleOpen" :footer="null" width="640px" :title="L(`Days idle per bus — ${idleList.length} idle 3+ days`, `Días parado por bus — ${idleList.length} parados 3+ días`)">
      <table class="fl-t">
        <thead><tr><th>Bus</th><th>{{ L('Where it is', 'Dónde está') }}</th><th class="r">{{ L('Days idle', 'Días parado') }}</th><th>{{ L('Last trip', 'Último viaje') }}</th></tr></thead>
        <tbody>
          <tr v-for="b in idleAll" :key="b.id" class="fl-row" :class="{ bad: b.idle_days === null || b.idle_days >= 3 }" @click="idleOpen = false; openBus(b)">
            <td><b>{{ b.name }}</b> <small>{{ b.plate }}</small></td><td>{{ place(b.where) }}</td>
            <td class="r">{{ b.idle_days ?? L('never', 'nunca') }}</td><td><small>{{ b.last ? fmt.dateTime(b.last) : '—' }} {{ b.last_route || '' }}</small></td>
          </tr>
        </tbody>
      </table>
    </a-modal>

    <!-- Every pending alert (the board shows the ones that fit). -->
    <a-modal v-model:open="alertsAll" :footer="null" width="760px" :title="L(`Pending alerts (${(fb.alerts || []).length})`, `Alertas pendientes (${(fb.alerts || []).length})`)">
      <div class="fl-scroll fl-modal">
        <table class="fl-t">
          <thead><tr><th>{{ L('Date', 'Fecha') }}</th><th>Bus</th><th>{{ L('Alert', 'Alerta') }}</th><th /></tr></thead>
          <tbody>
            <tr v-for="a in fb.alerts || []" :key="a.bus_id + a.kind + a.date" class="fl-row" @click="openAlert(a)">
              <td>{{ fmt.date(a.date) }}</td>
              <td><b>{{ a.bus }}</b></td>
              <td><span class="fl-dot" :class="a.kind === 'no_fuel' ? 'bad' : 'warn'" />{{ alertText(a) }}</td>
              <td class="r" @click.stop>
                <a-popconfirm :title="L('Mark this alert as attended?', '¿Marcar esta alerta como atendida?')" :ok-text="L('Yes', 'Sí')" :cancel-text="L('No', 'No')" @confirm="attend(a)">
                  <a-button size="small" type="text" class="fl-ack"><CheckOutlined /></a-button>
                </a-popconfirm>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </a-modal>

    <!-- One bus's Repsol loads (the user, 2026-11-30): cards with its km, then every load. TransportFuelController::vehicle.
         Opened from an alert (user, 2026-12-05) it shows only that alert's loads; "Ver todo" shows the whole period. -->
    <a-modal v-model:open="busOpen" :footer="null" width="96vw" :style="{ top: '16px', maxWidth: '1400px' }" :title="busTitle">
      <a-spin :spinning="busLoading">
        <template v-if="busData">
          <!-- The modal shows a date range, so it has the date filter (user, 2026-12-05). -->
          <div class="fl-range">
            <span class="fl-range-l">{{ L('Dates', 'Fechas') }}</span>
            <PresetRangeFilter v-model:value="busRange" compact :apply-default="false" @change="onBusRange" />
            <a-button v-if="focus" size="small" @click="setAlertRange">{{ L('Alert days', 'Días de la alerta') }}</a-button>
            <a-button size="small" @click="setLast30">{{ L('Last 30 days', 'Últimos 30 días') }}</a-button>
          </div>
          <TransportStrip :items="busTiles" :toggle="false" />
          <div v-if="focus" class="fl-focus">
            <span class="fl-dot" :class="focus.kind === 'no_fuel' ? 'bad' : 'warn'" />
            <b>{{ alertText(focus) }}</b> · {{ fmt.date(focus.date) }}
            <span v-if="focusWhy" class="fl-why">{{ focusWhy }}</span>
          </div>
          <a-empty v-if="!busRows.length" :description="focus && isAlertRange ? L('No Repsol load in those days: that is the alert.', 'Ninguna carga Repsol en esos días: esa es la alerta.') : L('No Repsol loads for this bus in the period.', 'Sin cargas de Repsol para este bus en el período.')" />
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
                <tr v-for="r in busRows" :key="r.id" :class="{ bad: r.why.length }">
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

    <!-- One bus's maintenance invoices (user, 2026-12-04): click on a bus in the maintenance ranking or the "no recent service" list. -->
    <a-modal v-model:open="maintOpen" :footer="null" width="96vw" :style="{ top: '16px', maxWidth: '1500px' }"
      :title="maintData ? `${maintData.bus.name} · ${maintData.bus.plate_number}${maintData.bus.model ? ' · ' + maintData.bus.model : ''} · ${L('maintenance', 'mantenimiento')}${maintMonth ? ' · ' + monthLabel(maintMonth) + ' ' + maintMonth.slice(0, 4) : ''}` : ''">
      <a-spin :spinning="maintLoading">
        <template v-if="maintData">
          <div class="fl-mx">
            <TransportStrip :items="maintTiles" :toggle="false" class="fl-strip" />
            <!-- Excel of the rows shown (user, 2026-12-05): one value per cell. -->
            <a-button :disabled="!maintRows.length" @click="exportMaint"><FileExcelOutlined /> Excel</a-button>
          </div>
          <div v-if="maintMonth" class="fl-focus"><b>{{ L(`Only ${monthLabel(maintMonth)} ${maintMonth.slice(0, 4)}`, `Solo ${monthLabel(maintMonth)} ${maintMonth.slice(0, 4)}`) }}</b> · {{ maintRows.length }}<a-button size="small" class="fl-focus-b" @click="maintMonth = null">{{ L(`See all (${maintData.rows.length})`, `Ver todo (${maintData.rows.length})`) }}</a-button></div>
          <a-empty v-if="!maintRows.length" :description="L('No maintenance recorded for this bus.', 'Sin mantenimientos registrados para este bus.')" />
          <div v-else class="fl-scroll fl-modal">
            <table class="fl-t">
              <colgroup><col style="width: 92px"><col style="width: 96px"><col><col style="width: 200px"><col style="width: 96px"><col v-if="maintData.money" style="width: 96px"><col v-if="maintData.money" style="width: 90px"><col style="width: 104px"><col style="width: 86px"><col style="width: 92px"></colgroup>
              <thead>
                <tr>
                  <th>{{ L('Date', 'Fecha') }}</th><th>{{ L('Type', 'Tipo') }}</th><th>{{ L('What it was', 'En qué consistió') }}</th><th>{{ L('Vendor / workshop', 'Proveedor / taller') }}</th>
                  <th class="r">{{ L('Odometer', 'Kilometraje') }}</th><th v-if="maintData.money" class="r">{{ L('Labor', 'Mano de obra') }}</th><th v-if="maintData.money" class="r">{{ L('Cost', 'Costo') }}</th>
                  <th>{{ L('Next service', 'Próximo servicio') }}</th><th>{{ L('Status', 'Estado') }}</th><th>{{ L('Invoice / purchase', 'Factura / compra') }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="r in maintRows" :key="r.id">
                  <td class="nw">{{ fmt.date(r.service_date) }}</td>
                  <td><span class="fl-tag">{{ typeName(r.type) }}</span></td>
                  <td :title="(r.title || '') + (r.notes ? ' · ' + r.notes : '')">{{ r.title || '—' }}<small v-if="r.notes"> · {{ r.notes }}</small></td>
                  <td class="nw">{{ r.vendor || '—' }}<small v-if="r.performed_by"> · {{ r.performed_by === 'workshop' ? L('workshop', 'taller') : r.performed_by }}</small></td>
                  <td class="r">{{ r.odometer ? money0(r.odometer) : '—' }}</td>
                  <td v-if="maintData.money" class="r">{{ r.labor_cost != null ? money0(r.labor_cost) : '—' }}</td>
                  <td v-if="maintData.money" class="r"><b class="fuel-ok">{{ money0(r.cost) }}</b></td>
                  <td class="nw"><small>{{ r.next_service_date ? fmt.date(r.next_service_date) : '—' }}</small></td>
                  <td><span class="fl-tag">{{ r.status }}</span></td>
                  <td><small>{{ r.purchase_id ? '#' + r.purchase_id : '—' }}</small></td>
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
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import dayjs from 'dayjs';
import { message } from 'ant-design-vue';
import { InfoCircleOutlined, CheckOutlined, FileExcelOutlined } from '@ant-design/icons-vue';
import { exportExcel } from '../lib/exporters';
import http from '../lib/http';
import TransportStrip from './TransportStrip.vue';
import PresetRangeFilter from './PresetRangeFilter.vue';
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
const fb = ref({ buses: [], sedes: [], alerts: [], no_maint: [] });
const loading = ref(false);
async function load() {
  loading.value = true;
  try {
    const [prog, board] = await Promise.all([
      http.get('transport/programming', { start: dayjs().format('YYYY-MM-DD') }),
      http.get('transport/fuel/fleet-board', { days: 90 }),
    ]);
    data.value = prog;
    fb.value = board;
  } catch (e) { message.error(e?.data?.message || L('Could not load.', 'No se pudo cargar.')); }
  loading.value = false;
}
onMounted(load);

const flTab = ref('summary');
// Attend one alert (user, 2026-12-05): it disappears from the list for everyone.
async function attend(a) {
  try {
    await http.post('transport/fuel/fleet-alerts/attend', { bus_id: a.bus_id, kind: a.kind, date: a.date });
    fb.value.alerts = (fb.value.alerts || []).filter(x => !(x.bus_id === a.bus_id && x.kind === a.kind && x.date === a.date));
    message.success(L('Alert attended.', 'Alerta atendida.'));
  } catch (e) { message.error(e?.data?.message || L('Could not save.', 'No se pudo guardar.')); }
}

// ---- fuel and drivers per bus (2026-11-30): Repsol's loads of the last 30 days, the pilots of its departures.
const fuel = ref({ buses: {}, money: false });
async function loadFuel() {
  try { fuel.value = await http.get('transport/fuel/fleet', { days: 30 }); } catch (e) { fuel.value = { buses: {}, money: false }; }
}
onMounted(loadFuel);
const fuelOf = b => fuel.value.buses?.[b.id] || { loads: 0, drivers: [], drivers_n: 0 };
const DRIVERS_HELP = computed(() => L('The pilots of its departures. No data yet: AuraSoft does not send the pilot and Repsol\'s report brings the driver column empty (asked to Mayte in the project).',
  'Los pilotos de sus salidas. Aún sin dato: AuraSoft no envía el piloto y el reporte de Repsol trae vacía la columna conductor (preguntado a Mayte en el proyecto).'));
const effHelp = computed(() => L('Efficiency = km of the departures run with validated Repsol fuel ÷ the gallons of those loads, over the last 90 days. The higher, the less it consumes per km. The fleet does about 11.5 km/gal.',
  'Eficiencia = km de las salidas realizadas con combustible Repsol validado ÷ los galones de esas cargas, en los últimos 90 días. A mayor valor, menos consume por km. La flota hace unos 11.5 km/gal.'));

const busOpen = ref(false);
const busLoading = ref(false);
const busData = ref(null);
const busDays = ref(30);
const focus = ref(null);     // the alert the modal was opened from (null = the plain bus view)
const busId = ref(null);
const busRange = ref(null);  // ['YYYY-MM-DD', 'YYYY-MM-DD'] -- what the modal shows
const D = d => d.format('YYYY-MM-DD');
// The server answers "the last N days up to today": ask for enough days to reach the range's start.
async function fetchBus() {
  const start = busRange.value?.[0] ? dayjs(busRange.value[0]) : dayjs().subtract(30, 'day');
  busDays.value = Math.min(366, Math.max(1, dayjs().diff(start, 'day') + 1));
  busLoading.value = true;
  try { busData.value = await http.get(`transport/fuel/vehicle/${busId.value}`, { days: busDays.value }); } catch (e) { message.error(e?.data?.message || L('Could not load.', 'No se pudo cargar.')); busOpen.value = false; }
  busLoading.value = false;
}
async function openBus(b, alert = null) {
  focus.value = alert;
  busId.value = b.id;
  busData.value = null;
  busOpen.value = true;
  if (alert) setAlertRange(false); else busRange.value = [D(dayjs().subtract(29, 'day')), D(dayjs())];
  await fetchBus();
}
function setAlertRange(reload = true) {
  const r = focusRange.value;
  if (!r) return;
  busRange.value = [D(r[0]), D(r[1])];
  if (reload) fetchBus();
}
function setLast30() { busRange.value = [D(dayjs().subtract(29, 'day')), D(dayjs())]; fetchBus(); }
function onBusRange() { if (busRange.value?.[0]) fetchBus(); else setLast30(); }
const isAlertRange = computed(() => !!focusRange.value && busRange.value?.[0] === D(focusRange.value[0]) && busRange.value?.[1] === D(focusRange.value[1]));
// The server's cards cover "the last N days up to today"; any other range adds the rows shown instead.
const rangeIsServer = computed(() => !busRange.value || busRange.value[1] === D(dayjs()));
const openById = id => id && openBus({ id });
const openAlert = a => { alertsAll.value = false; openBus({ id: a.bus_id }, a); };
// The days an alert is about: "cargó 2 veces" = that day and the day before (the two loads < 20 h apart);
// "salió sin combustible" = the 5 days before the departure and its day (where a load should have been).
const focusRange = computed(() => {
  const a = focus.value;
  if (!a) return null;
  const d = dayjs(a.date);
  return a.kind === 'twice' ? [d.subtract(1, 'day'), d.endOf('day')] : a.kind === 'idle' ? [d.startOf('day'), d.endOf('day')] : [d.subtract(5, 'day'), d.endOf('day')];
});
const focusHelp = computed(() => (focus.value?.kind === 'no_fuel'
  ? L('loads of the 5 days before the departure', 'cargas de los 5 días antes de la salida')
  : focus.value?.kind === 'twice' ? L('the loads of that day and the day before', 'las cargas de ese día y el anterior') : L('the loads of that day', 'las cargas de ese día')));
// Why it is an alert, in words (user, 2026-12-05).
const focusWhy = computed(() => {
  const a = focus.value;
  if (!a) return '';
  // Short and direct (user, 2026-12-05: "el vehículo ocupa 100 galones y con esta carga se supone que cargó 130, más que su capacidad").
  if (a.kind === 'twice' && a.gal2 != null) {
    if (a.tank_gal && a.gal > a.tank_gal) {
      return L(`The bus holds about ${a.tank_gal} gal and in ${a.hours} h it loaded ${a.gal} gal (${a.gal1} + ${a.gal2}): more than its tank.`,
        `El bus tiene un tanque de unos ${a.tank_gal} gal y en ${a.hours} h cargó ${a.gal} gal (${a.gal1} + ${a.gal2}): más que su capacidad.`);
    }
    return L(`Between both loads the bus ran ${money0(a.km_between)} km, about ${a.used_gal} gal, but the second load was ${a.gal2} gal: ${Math.max(0, a.gal2 - a.used_gal).toFixed(0)} gal more than it spent.`,
      `Entre las dos cargas el bus recorrió ${money0(a.km_between)} km, unos ${a.used_gal} gal, pero en la segunda cargó ${a.gal2} gal: ${Math.max(0, a.gal2 - a.used_gal).toFixed(0)} gal más de lo que gastó.`);
  }
  if (a.kind === 'no_fuel') return L(`The bus left with no fuel enough for its route: no Repsol load covered ${a.n} departure(s) of that day.`, `El bus salió sin combustible suficiente para su ruta: ninguna carga Repsol cubre ${a.n} salida(s) de ese día.`);
  if (a.kind === 'idle') return L('This load was not followed by any departure of the bus.', 'A esta carga no le siguió ninguna salida del bus.');
  return '';
});
const busRows = computed(() => {
  const rows = busData.value?.rows || [];
  if (!busRange.value?.[0]) return rows;
  const from = dayjs(busRange.value[0]).startOf('day');
  const to = dayjs(busRange.value[1]).endOf('day');
  return rows.filter(r => !dayjs(r.at).isBefore(from) && !dayjs(r.at).isAfter(to));
});
const busTitle = computed(() => {
  const b = busData.value?.bus;
  if (!b) return '';
  const head = `${b.name} · ${b.plate_number}${b.model ? ' · ' + b.model : ''}`;
  const per = busRange.value?.[0] ? `${fmt.date(busRange.value[0])} – ${fmt.date(busRange.value[1])}` : '';
  return focus.value ? `${head} · ${L('alert of', 'alerta del')} ${fmt.date(focus.value.date)} · ${per}` : `${head} · ${L('fuel', 'combustible')} ${per}`;
});
const alertsAll = ref(false);
const listAll = ref(null);   // 'grid' | 'no_maint' | 'maint' | 'eff'
// ---- maintenances per bus x month (user, 2026-12-05)
const monthKeys = computed(() => fb.value.month_keys || []);
const MONTHS_ES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
const MONTHS_EN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const monthLabel = k => (es.value ? MONTHS_ES : MONTHS_EN)[Number(k.slice(5, 7)) - 1];
const MAINT_TYPES = { service: ['Preventive', 'Preventivo'], repair: ['Repair', 'Reparación'], tyres: ['Tyres', 'Llantas'], insurance: ['Insurance', 'Seguro'] };
const typeName = t => (MAINT_TYPES[t] ? L(...MAINT_TYPES[t]) : t);
const maintGrid = computed(() => (fb.value.buses || []).map(b => ({ ...b, total12: Object.values(b.months || {}).reduce((n, m) => n + m.n, 0) }))
  .sort((a, b) => b.total12 - a.total12));
const hmMax = computed(() => Math.max(1, ...maintGrid.value.flatMap(b => Object.values(b.months || {}).map(m => m.n))));
// Above the average (of the cells with maintenance) = red (user, 2026-12-05); the rest in the theme colour.
const avgOf = vals => (vals.length ? vals.reduce((a, b) => a + b, 0) / vals.length : 0);
const hmAvg = computed(() => avgOf(maintGrid.value.flatMap(b => Object.values(b.months || {}).map(m => m.n)).filter(Boolean)));
const cellStyle = (v, max, avg) => {
  const r = v / max;
  const base = v > avg ? '#D64550' : 'var(--kt-primary)';
  return { background: `color-mix(in srgb, ${base} ${Math.round(15 + r * 65)}%, #fff)`, color: r > 0.55 ? '#fff' : '#252423', fontWeight: v > avg ? 700 : null };
};
const hmStyle = n => (n ? cellStyle(n, hmMax.value, hmAvg.value) : null);
// Under the total, what kind they were (user, 2026-12-05): "2R 1P".
const TYPE_ABBR = { service: ['P', 'P'], repair: ['R', 'R'], tyres: ['T', 'Ll'], insurance: ['I', 'S'] };
const hmTypes = (b, k) => Object.entries(b.months[k].types).sort((x, y) => y[1] - x[1])
  .map(([t, n]) => `${n}${TYPE_ABBR[t] ? L(...TYPE_ABBR[t]) : t.charAt(0).toUpperCase()}`).join(' ');
// Spend grid (user, 2026-12-05): S/ per bus and month, the one that spends most first.
// Whoever sees no money (Operaciones) gets the gallons loaded per bus and month instead (user, 2026-12-05: the count of
// services only repeated the grid above). A cell: { v (value for colour / sort), top, sub, maint (opens invoices) }.
const spendCell = (b, k) => {
  if (fb.value.money) {
    const m = b.months?.[k];
    return m?.n ? { v: m.cost || 0, top: kS(m.cost || 0), sub: `${m.n} ${L('svc', 'serv')}`, maint: true } : null;
  }
  const g = b.gal_months?.[k];
  return g?.gal ? { v: g.gal, top: kS(g.gal), sub: `${g.n} ${L('loads', 'cargas')}` } : null;
};
const spendGrid = computed(() => (fb.value.buses || []).map(b => ({ ...b, cells: Object.fromEntries(monthKeys.value.map(k => [k, spendCell(b, k)])) }))
  .map(b => ({ ...b, sum12: Object.values(b.cells).reduce((n, c) => n + (c?.v || 0), 0) }))
  .filter(b => b.sum12 > 0).sort((a, b) => b.sum12 - a.sum12));
const spendVals = computed(() => spendGrid.value.flatMap(b => Object.values(b.cells).filter(Boolean).map(c => c.v)));
const spendMax = computed(() => Math.max(1, ...spendVals.value));
const spendAvg = computed(() => avgOf(spendVals.value));
const spendStyle = c => (c ? cellStyle(c.v, spendMax.value, spendAvg.value) : null);
const spendClick = (b, k) => (b.cells[k]?.maint ? openMaint(b, k) : openById(b.id));
const usageList = computed(() => [...(fb.value.buses || [])].sort((a, b) => (b.km || 0) - (a.km || 0)));
const kS = v => (v >= 1000 ? (v / 1000).toFixed(v >= 10000 ? 0 : 1) + 'k' : money0(v));
const GRID_ROW_H = 36;
const GRID_SHOWN = computed(() => Math.max(1, Math.floor(((avail.value - 8) / 2 - BOX_CHROME) / GRID_ROW_H)));
const hmTip = (b, k) => `${b.name} · ${monthLabel(k)} ${k.slice(0, 4)}: ` + Object.entries(b.months[k].types).map(([t, n]) => `${n} ${typeName(t)}`).join(', ');
const listTitle = computed(() => ({
  grid: L('Maintenances', 'Mantenimientos'),
  spend: fb.value.money ? L('Maintenance spend (S/)', 'Gasto de mantenimiento (S/)') : L('Gallons loaded per bus', 'Galones cargados por bus'),
  usage: L('Use per bus — km run in 90 days', 'Uso por bus — km recorridos en 90 días'),
  no_maint: L('Buses without recent maintenance', 'Buses sin mantenimiento reciente'),
  maint: fb.value.money ? L('Maintenance spend per bus', 'Gasto de mantenimiento por bus') : L('Maintenance frequency per bus', 'Frecuencia de mantenimiento por bus'),
  eff: L('Efficiency per bus (km per gallon)', 'Eficiencia por bus (km por galón)'),
}[listAll.value] || ''));
// A board fits one screen, no vertical bar (frontend.md, 1440x900 / 1366x768): each of the 2 rows of boxes gets half of
// the height left under the top bar, the cards and the tabs, and shows the rows that fit (the rest in "Ver todos").
// Measured, not guessed (user, 2026-12-05: "sigue mostrando barra"): the space from where the boxes start to the bottom
// of the window, minus the source bar under the board, the page padding and the boxes' own header / footer.
const ROW_H = 27;
const BOTTOM = 64;          // ReportSourceBar under the board + the page's bottom padding
const BOX_CHROME = 92;      // band + table header + "Ver todos" + borders
const avail = ref(500);
const gridEl = ref(null);
const busesEl = ref(null);
// Everything below the boxes (the board's help text, the source bar, paddings) is measured too, not guessed
// (2026-12-05: a fixed 64 px left the page 94 px too tall at 1366x768).
// Fill the page with rows until just before a vertical bar appears (user, 2026-12-05: "pon más buses hasta que cubran
// toda la página"). The footer sits at the bottom of a min-height page, so the empty space above it cannot be measured
// as "below": instead grow while the page does not scroll, and step back once it does.
const overflowPx = () => { const d = document.scrollingElement || document.documentElement; return d.scrollHeight - window.innerHeight; };
let measuring = false;
let again = false;
async function measure() {
  const el = flTab.value === 'buses' ? busesEl.value : gridEl.value;
  // Only with the data drawn: empty boxes never overflow and the loop would grow for nothing.
  if (!el || !el.offsetParent || loading.value || !(fb.value.buses || []).length) return;
  if (measuring) { again = true; return; }
  measuring = true;
  const frame = () => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));
  avail.value = 200;                       // start small, then grow
  await nextTick(); await frame();
  for (let i = 0; i < 40; i++) {
    const before = avail.value;
    avail.value += ROW_H;
    await nextTick(); await frame();
    if (overflowPx() > 0) { avail.value = before; await nextTick(); break; }
  }
  measuring = false;
  if (again) { again = false; measure(); }
}
// The Flota tab may mount hidden (another dashboard tab open): measure again when it becomes visible.
let io = null;
onMounted(() => {
  window.addEventListener('resize', measure);
  measure();
  if (window.IntersectionObserver) {
    io = new IntersectionObserver(es => es.some(e => e.isIntersecting) && measure());
    [gridEl.value, busesEl.value].forEach(el => el && io.observe(el));
  }
});
onBeforeUnmount(() => { window.removeEventListener('resize', measure); io?.disconnect(); });
watch([flTab, loading], measure);
const BUSES_SHOWN = computed(() => Math.max(3, Math.floor((avail.value - BOX_CHROME) / ROW_H)));
const busesAll = ref(false);
const ALERTS_SHOWN = computed(() => Math.max(1, Math.floor(((avail.value - 8) / 2 - BOX_CHROME) / ROW_H)));
const shortDate = d => dayjs(d).format('DD-MM');
const alertShort = a => (a.kind === 'twice' ? L(`Loaded twice · ${a.hours} h`, `Cargó 2 veces · ${a.hours} h`)
  : a.kind === 'idle' ? L(`Load fed no departure · ${a.gal} gal`, `Carga sin salida · ${a.gal} gal`)
    : L(`Left without fuel · ${a.n} dep.`, `Salió sin combustible · ${a.n} sal.`));
const titleCase = s => String(s || '').toLowerCase().replace(/(^|\s)\S/g, x => x.toUpperCase());
const whyName = (w, r) => ({ close: L(`${r.hours} h after the one before`, `${r.hours} h después de la anterior`), big: L('over 170 gal', 'más de 170 gal'), idle: L('fed no departure', 'no alimentó ninguna salida') }[w] || w);
const alertText = a => {
  if (a.kind === 'twice') return L(`Loaded twice (${a.hours} h apart) · ${a.gal} gal`, `Cargó 2 veces (a ${a.hours} h) · ${a.gal} gal`);
  if (a.kind === 'idle') return L(`A load that fed no departure · ${a.gal} gal`, `Carga que no alimentó ninguna salida · ${a.gal} gal`);
  return L(`Left without fuel enough for its route (${a.n} departure(s))`, `Salió sin combustible suficiente para su ruta (${a.n} salida(s))`);
};

// The help cards above the loads: the km the bus ran and what its odometer says.
const busTiles = computed(() => {
  const c = busData.value?.cards || {};
  const m = busData.value?.money;
  // Opened from an alert (user, 2026-12-05: "16 cargas de qué, desde cuándo"): the cards add only the loads shown.
  if (!rangeIsServer.value || isAlertRange.value) {
    const rows = busRows.value;
    const g = rows.reduce((n, r) => n + Number(r.gallons || 0), 0);
    const t = [
      { label: L('Loads', 'Cargas'), value: rows.length },
      { label: L('Gallons loaded', 'Galones cargados'), value: g.toFixed(1) },
    ];
    if (m) t.push({ label: L('Fuel', 'Combustible'), value: 'S/ ' + money0(rows.reduce((n, r) => n + Number(r.amount || 0), 0)) });
    if (focus.value?.tank_gal) t.push({ label: L('Tank (approx.)', 'Tanque (aprox.)'), value: `${focus.value.tank_gal} gal`, help: L('The bus\'s tank capacity in litres ÷ 3.785', 'Capacidad del tanque del bus en litros ÷ 3.785') });
    return t;
  }
  const P = '';
  const t = [
    { label: L('Loads', 'Cargas') + P, value: c.loads ?? 0, help: L(`${c.qr || 0} by QR, ${(c.loads || 0) - (c.qr || 0)} with the physical card; ${c.manual || 0} recorded by hand at the station.`, `${c.qr || 0} con QR, ${(c.loads || 0) - (c.qr || 0)} con tarjeta física; ${c.manual || 0} registradas a mano en el grifo.`) },
    { label: L('Gallons', 'Galones') + P, value: money0(c.gallons) },
  ];
  if (m) t.push({ label: L('Fuel', 'Combustible') + P, value: 'S/ ' + money0(c.amount) });
  t.push(
    { label: L('Km run', 'Km recorridos') + P, value: money0(c.km_run), help: L(`The routes' km of its ${c.trips || 0} departures in the period.`, `Los km de ruta de sus ${c.trips || 0} salidas del período.`) },
    { label: L('Km per gallon', 'Km por galón') + P, value: c.km_gal ?? '—', help: L('Km of the departures fed by Repsol loads ÷ their gallons. The fleet does about 11.5.', 'Km de las salidas que alimentaron las cargas de Repsol ÷ sus galones. La flota hace unos 11.5.') },
  );
  if (m) t.push({ label: L('S/ per km', 'S/ por km') + P, value: c.per_km != null ? 'S/ ' + Number(c.per_km).toFixed(2) : '—' });
  t.push(
    { label: L('Odometer', 'Kilometraje'), value: c.odo_last ? money0(c.odo_last) : '—', level: c.odo_ok < (c.odo_total || 0) / 2 ? 'warn' : null,
      help: L(`Last reliable odometer typed at the station. ${c.odo_ok || 0} of ${c.odo_total || 0} loads have a usable one${c.odo_km ? `; it shows ${money0(c.odo_km)} km in the period` : ''}. The station often types 0, 1 or extra digits.`,
        `Último kilometraje confiable escrito en el grifo. ${c.odo_ok || 0} de ${c.odo_total || 0} cargas tienen uno utilizable${c.odo_km ? `; marca ${money0(c.odo_km)} km en el período` : ''}. En el grifo suelen escribir 0, 1 o dígitos de más.`) },
    { label: L('Driver known', 'Con conductor') + P, value: `${c.drivers_known || 0}/${c.loads || 0}`, help: DRIVERS_HELP.value },
    { label: L('Alerts', 'Alertas') + P, value: c.anomalies || 0, level: c.anomalies ? 'warn' : 'ok' },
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
const occColor = b => (b.occupancy === null ? '#c8c6c4' : b.occupancy >= 0.8 ? '#1AAB40' : b.occupancy >= 0.55 ? '#118DFF' : '#E66C37');

// ---- the two analysis rankings (user, 2026-12-04: ranking tables, NOT bar charts). A thin track hints the magnitude.
const maintRank = computed(() => {
  const useCost = fb.value.money;
  return [...(fb.value.buses || [])].filter(b => (useCost ? b.service_cost : b.services))
    .sort((a, b) => (useCost ? (b.service_cost || 0) - (a.service_cost || 0) : b.services - a.services));
});
const maintMax = computed(() => Math.max(1, ...maintRank.value.map(b => (fb.value.money ? b.service_cost || 0 : b.services))));
const effRank = computed(() => [...(fb.value.buses || [])].filter(b => b.km_gal != null).sort((a, b) => b.km_gal - a.km_gal));
const effMax = computed(() => Math.max(1, ...effRank.value.map(b => b.km_gal)));
const trackW = (v, max) => Math.max(4, Math.round((Number(v || 0) / max) * 100)) + '%';
// The most efficient (first) in green, the least (last) in danger, the rest in the theme colour.
const effDot = i => (i === 0 ? '#1AAB40' : i === effRank.value.length - 1 ? '#D64550' : '#4B49AC');

// ---- maintenance invoices of one bus (user, 2026-12-04): a separate modal from the fuel one.
const maintOpen = ref(false);
const maintLoading = ref(false);
const maintData = ref(null);
const maintMonth = ref(null);   // 'YYYY-MM' when opened from a grid cell
const maintRows = computed(() => (maintData.value?.rows || []).filter(r => !maintMonth.value || String(r.service_date).startsWith(maintMonth.value)));
async function openMaint(b, month = null) {
  maintMonth.value = month;
  maintOpen.value = true;
  maintLoading.value = true;
  maintData.value = null;
  try { maintData.value = await http.get(`transport/fuel/vehicle/${b.id}/maintenances`, { days: 365 }); }
  catch (e) { message.error(e?.data?.message || L('Could not load.', 'No se pudo cargar.')); maintOpen.value = false; }
  maintLoading.value = false;
}
// Excel of the maintenance rows shown (the month filter included), one value per cell.
function exportMaint() {
  const d = maintData.value;
  if (!d) return;
  const cols = [
    { title: L('Date', 'Fecha'), key: 'service_date', exportValue: r => fmt.date(r.service_date) },
    { title: L('Type', 'Tipo'), key: 'type', exportValue: r => typeName(r.type) },
    { title: L('What it was', 'En qué consistió'), key: 'title' },
    { title: L('Notes', 'Notas'), key: 'notes' },
    { title: L('Vendor / workshop', 'Proveedor / taller'), key: 'vendor' },
    { title: L('Odometer', 'Kilometraje'), key: 'odometer' },
  ];
  if (d.money) cols.push({ title: L('Labor (S/)', 'Mano de obra (S/)'), key: 'labor_cost' }, { title: L('Cost (S/)', 'Costo (S/)'), key: 'cost' });
  cols.push({ title: L('Next service', 'Próximo servicio'), key: 'next_service_date', exportValue: r => (r.next_service_date ? fmt.date(r.next_service_date) : '') },
    { title: L('Status', 'Estado'), key: 'status' }, { title: L('Purchase', 'Compra'), key: 'purchase_id' });
  const name = `${L('Maintenance', 'Mantenimiento')} ${d.bus.name}${maintMonth.value ? ' ' + maintMonth.value : ''}`;
  exportExcel(name, cols, maintRows.value);
}
const maintTiles = computed(() => {
  const d = maintData.value || {};
  const t = [{ label: L('Services (12 mo)', 'Servicios (12 m)'), value: d.services ?? 0 },
    { label: L('Last service', 'Último servicio'), value: d.last_service ? fmt.date(d.last_service) : L('none', 'ninguno') }];
  if (d.money) t.push({ label: L('Total spent', 'Total gastado'), value: 'S/ ' + money0(d.total_cost) });
  return t;
});

// Four cards (user, 2026-12-05: "las tarjetas no me dicen nada"): buses per depot, the bus that ran most, the fleet's
// gallons and km, and the idle buses (click = which ones). Window: the fleet board's 90 days.
const idleList = computed(() => (data.value.buses || []).filter(b => b.idle_days === null || b.idle_days >= 3)
  .sort((a, b) => (b.idle_days ?? 9999) - (a.idle_days ?? 9999)));
const idleOpen = ref(false);
// The card's list (user, 2026-12-05): every bus, the one idle the longest first; 3+ days in red.
const idleAll = computed(() => [...(data.value.buses || [])].sort((a, b) => (b.idle_days ?? 9999) - (a.idle_days ?? 9999)));
const tiles = computed(() => {
  const fl = fb.value.buses || [];
  const top = [...fl].sort((a, b) => (b.km || 0) - (a.km || 0))[0];
  const km = fl.reduce((n, b) => n + (b.km || 0), 0);
  const gal = fl.reduce((n, b) => n + (b.gallons || 0), 0);
  return [
    { label: L('Buses per depot', 'Buses por sede'), value: fl.length,
      parts: (fb.value.sedes || []).map(s => ({ label: s.name || L('No depot', 'Sin sede'), value: s.buses })) },
    { label: L('Bus that ran most (90 d)', 'Bus que más recorrió (90 d)'), value: top?.km ? top.name : '—',
      parts: top?.km ? [{ label: 'km', value: money0(top.km) }, { label: L('gal', 'gal'), value: money0(top.gallons) }, { label: L('dep.', 'salidas'), value: top.trips }] : [],
      onClick: top?.km ? () => { listAll.value = 'usage'; } : null },
    { label: L('Fleet gallons and km (90 d)', 'Galones y km de la flota (90 d)'), value: `${money0(km)} km`,
      parts: [{ label: L('gallons', 'galones'), value: money0(gal) }, { label: 'km/gal', value: gal ? (km / gal).toFixed(1) : '—' }] },
    { label: L('Idle 3+ days', 'Parados 3+ días'), value: idleList.value.length, color: idleList.value.length ? '#D64550' : undefined, level: idleList.value.length ? 'bad' : undefined,
      note: idleList.value.length ? ' · ' + idleList.value.slice(0, 3).map(b => b.name.replace(/^Bus\s*/i, '')).join(', ') + (idleList.value.length > 3 ? '…' : '') : '',
      onClick: () => { idleOpen.value = true; } },
  ];
});
</script>

<style scoped>
.fl-sedes { display: flex; align-items: center; gap: 10px; margin: 8px 0 0; font-size: 12.5px; }
.fl-sede-l { color: var(--kt-primary); font-weight: 700; }
.fl-sede { padding: 2px 10px; border-radius: 999px; background: color-mix(in srgb, var(--kt-primary) 10%, #fff); color: var(--kt-primary); }
.fl-sede b { margin-left: 4px; }
.fl-grid2 { display: grid; gap: 8px; grid-template-columns: 1fr; margin-top: 8px; }
@media (min-width: 1000px) { .fl-grid2 { grid-template-columns: 1fr 1fr; } }
.fl-box { margin-top: 8px; border: 1px solid #e1e4e8; border-radius: 8px; overflow: hidden; background: #fff; }
.fl-grid2 .fl-box { margin-top: 0; }
.fl-tabs { margin-top: 2px; }
.fl-tabs :deep(.ant-tabs-nav) { margin-bottom: 4px; }
.fl-tabs :deep(.ant-tabs-tab) { padding: 3px 0; }
/* Compact cards so the board fits 1366x768 (frontend.md): lower padding, smaller figures and parts. */
.fl-mx { display: flex; align-items: center; gap: 8px; }
.fl-top { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; }
.fl-switch { flex: none; writing-mode: horizontal-tb; }
.fl-strip { flex: 1; min-width: 0; margin: 0; }
/* One-line cards: name + figure + parts side by side. */
.fl-strip :deep(.ts-grouped) { flex-direction: row; align-items: center; gap: 8px; }
.fl-strip :deep(.ts-grouped .ts-text) { width: auto; flex: none; }
.fl-strip :deep(.ts-parts) { margin-top: 0; flex: 1; }
.fl :deep(.ts-item) { padding: 4px 8px; }
.fl :deep(.ts-part) { display: flex; align-items: baseline; justify-content: center; gap: 5px; padding: 2px 6px; }
.fl :deep(.ts-value) { font-size: 17px; line-height: 1.2; }
.fl :deep(.ts-name) { font-size: 11px; }
.fl :deep(.ts-p-v) { font-size: 13px; }
.fl :deep(.ts-p-l) { font-size: 10px; }
@media (max-height: 800px) {
  .fl :deep(.ts-parts) { margin-top: 2px; }
  .fl :deep(.ts-part) { padding: 1px 6px; }
}
.fl-grid4 { display: grid; gap: 8px; grid-template-columns: 1fr; }
@media (min-width: 900px) { .fl-grid4 { grid-template-columns: 1fr 1fr; } }
.fl-grid4 .fl-box { margin-top: 0; display: flex; flex-direction: column; }
.fl-count { margin-left: auto; font-size: 12px; color: #b42318; }
.fl-hm { table-layout: fixed; }
.fl-hm th:first-child, .fl-hm td:first-child { width: 72px; }
.fl-hm th { padding: 4px 2px; text-align: center; }
.fl-hm td { padding: 2px; }
.fl-hm-c { border: 1px solid #fff; height: 36px; line-height: 1.1; }
.hm-n { font-size: 14.5px; font-weight: 700; }
.hm-t { font-size: 11px; font-weight: 600; opacity: .9; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.hm-red { color: #D64550; }
.hm-leg { margin-left: 10px; font-size: 10.5px; color: #667085; letter-spacing: 0; font-weight: normal; }
/* Row 1: alerts 30 % | maintenances per month 70 %; row 2: the two rankings half and half (user, 2026-12-05). */
@media (min-width: 900px) {
  .fl-grid4 { grid-template-columns: repeat(10, minmax(0, 1fr)); }
  .fl-grid4 > .fl-box:nth-child(1) { grid-column: span 3; }
  .fl-grid4 > .fl-box:nth-child(2) { grid-column: span 7; }
  .fl-grid4 > .fl-box:nth-child(3) { grid-column: span 3; }
  .fl-grid4 > .fl-box:nth-child(4) { grid-column: span 7; }
}
.fl-al-t { table-layout: fixed; }
.fl-al-t td { overflow: hidden; text-overflow: ellipsis; }
.fl-ell { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.fl-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 6px; vertical-align: middle; }
.fl-dot.bad { background: #d64550; }
.fl-dot.warn { background: #e8a33d; }
.fl-all { display: block; text-align: right; font-size: 12px; padding: 4px 12px 6px; }
.fl-focus { display: flex; align-items: center; gap: 6px; margin-top: 8px; padding: 6px 10px; border-radius: 6px; background: #fff7ec; font-size: 12.5px; }
.fl-focus .muted { color: #667085; }
.fl-focus-b { margin-left: auto; order: 9; }
.fl-focus { flex-wrap: wrap; }
.fl-range { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; }
.fl-range-l { font-weight: 700; color: var(--kt-primary); font-size: 12px; }
.fl-why { flex-basis: 100%; color: #b45f06; font-weight: 600; }
.fl-ack { color: #1aab40; }
.fl-band { display: flex; align-items: center; gap: 8px; padding: 6px 12px; background: color-mix(in srgb, var(--fl-c, var(--kt-primary)) 14%, #fff); border-bottom: 2px solid var(--fl-c, var(--kt-primary)); }
.fl-band span { font-size: 12px; font-weight: 800; letter-spacing: .08em; color: var(--fl-c, var(--kt-primary)); }
.fl-i { opacity: 0.5; cursor: help; color: var(--kt-primary); }
.fl-sort { margin-left: auto; }
.fl-scroll { overflow: auto; max-height: calc(100vh - 360px); }
.fl-mini { max-height: 300px; }
.fl-t { width: 100%; border-collapse: collapse; font-size: 12.5px; color: #252423; }
.fl-t th { position: sticky; top: 0; background: color-mix(in srgb, var(--fl-c, var(--kt-primary)) 12%, #fff); text-align: left; font-size: 11px; color: var(--fl-c, var(--kt-primary)); padding: 6px 10px; border-bottom: 1px solid color-mix(in srgb, var(--kt-primary) 24%, #fff); font-weight: 600; white-space: nowrap; }
.fl-t td { padding: 4px 10px; border-bottom: 1px solid #f0f1f3; white-space: nowrap; font-variant-numeric: tabular-nums; }
.fl-t td small { color: #98a2b3; }
.fl-t .c { text-align: center; }
.fl-t .r { text-align: right; }
.fl-t .nw { white-space: nowrap; }
.fl-t tr.bad td { background: rgba(214, 69, 80, 0.08); }
.fl-t tbody tr:hover td { background: color-mix(in srgb, var(--kt-primary) 7%, #fff); }
.fl-occ { display: flex; align-items: center; gap: 6px; max-width: 170px; }
.fl-occ span { font-size: 11px; color: #605e5c; min-width: 34px; }
.fl-bar { position: relative; flex: 1; height: 5px; background: #eef1f5; border-radius: 3px; overflow: hidden; }
.fl-bar i { position: absolute; left: 0; top: 0; bottom: 0; border-radius: 3px; }
.fl-ok { font-size: 11px; color: #1aab40; font-weight: 600; }
.fl-ok-row { text-align: center; color: #1aab40; padding: 16px; }
.fl-al { font-size: 10.5px; border-radius: 4px; padding: 0 5px; margin-right: 4px; }
.fl-al.bad { background: #fde8e8; color: #b42318; }
.fl-al.warn { background: #fff1e0; color: #b45f06; }
.fl-empty { text-align: center; color: #98a2b3; padding: 24px; }
.fl-note { font-size: 11.5px; color: #667085; padding: 2px 12px 8px; }
.fl-rank td { padding: 4px 10px; height: 27px; vertical-align: middle; }
.fl-fit { overflow: hidden; }
.fl-buses { table-layout: fixed; }
.fl-buses th, .fl-buses td { overflow: hidden; text-overflow: ellipsis; height: 27px; padding-top: 2px; padding-bottom: 2px; }
.fl-grid4 .fl-t td { height: 27px; padding-top: 2px; padding-bottom: 2px; }
.fl-pos { width: 26px; color: var(--kt-primary); font-weight: 800; text-align: center; }
.fl-rb { position: relative; width: 60%; }
.fl-rb b { position: relative; z-index: 1; }
.fl-track { position: absolute; left: 0; bottom: 3px; height: 4px; border-radius: 3px; background: color-mix(in srgb, var(--kt-primary) 55%, #fff); opacity: .5; }
.fl-rv { white-space: nowrap; }
.fl-rv b { font-size: 14px; }
.fl-row { cursor: pointer; }
.fl-h { cursor: help; border-bottom: 1px dotted #98a2b3; }
.fl-modal { overflow-x: hidden; margin-top: 8px; max-height: calc(100vh - 280px); border: 1px solid #e1e4e8; border-radius: 8px; }
.fl-tag { font-size: 10.5px; border-radius: 4px; padding: 0 5px; background: #eef1f5; color: #475467; }
/* Modal tables fit the modal: no horizontal bar (frontend.md); long text ends in … with the whole on hover. */
.fl-modal .fl-t { table-layout: fixed; }
.fl-modal .fl-t th, .fl-modal .fl-t td { overflow: hidden; text-overflow: ellipsis; }
.fl-modal .fl-t th { white-space: nowrap; }
.fl-tag.qr { background: #e0f0ff; color: #0b6bcb; }
.fuel-ok { color: #0b6bcb; }
</style>
