<template>
  <!-- Tablero móvil (user, 2026-12-01): Julio, Turismo's Director, looks at the business from his phone. An older person:
       six big buttons, big figures, only what matters, nothing to edit; each view can be shared (image or WhatsApp text). -->
  <div class="mv">
    <header class="mv-top">
      <button v-if="view" class="mv-back" @click="view = ''"><LeftOutlined /></button>
      <div class="mv-title">
        <b>{{ view ? VIEWS.find(v => v.key === view).label : tr('Hello', 'Hola') + (firstName ? ', ' + firstName : '') }}</b>
        <span>{{ view ? subtitle : tr('Your business today', 'Su negocio hoy') }}</span>
      </div>
      <button v-if="view" class="mv-share" :disabled="sharing" @click="shareImage"><ShareAltOutlined /></button>
    </header>

    <!-- home: the six buttons -->
    <div v-if="!view" class="mv-home">
      <button v-for="v in VIEWS" :key="v.key" class="mv-btn" :style="{ '--c': v.color }" @click="open(v.key)">
        <component :is="v.icon" class="mv-ic" />
        <span>{{ v.label }}</span>
      </button>
      <a class="mv-full" @click.prevent="goFull">{{ tr('Open the full dashboard', 'Ver el tablero completo') }}</a>
    </div>

    <div v-else ref="sheet" class="mv-sheet">
      <!-- period chips (not on Cobertura / Ventas, which have their own day) -->
      <div v-if="usesPeriod" class="mv-chips">
        <button v-for="p in PERIODS" :key="p.key" :class="{ on: period === p.key }" @click="setPeriod(p.key)">{{ p.label }}</button>
      </div>
      <!-- Cobertura: the next 7 days, this week or next week (2026-12-01: "opción para siguiente semana") -->
      <div v-if="view === 'cobertura'" class="mv-chips">
        <button v-for="c in COVER" :key="c.key" :class="{ on: cover === c.key }" @click="setCover(c.key)">{{ c.label }}</button>
      </div>
      <!-- From which day to which, right under the period buttons (user, 2026-12-16: "debajo del row de hoy, ayer, 7 días..."). -->
      <div v-if="periodNote" class="mv-period">📅 {{ periodNote }}</div>
      <div v-if="view === 'ventas'" class="mv-day">
        <button :disabled="!sales?.prev" @click="loadSales(sales.prev)"><LeftOutlined /></button>
        <b>{{ dayLabel(salesDate) }}</b>
        <button :disabled="!sales?.next" @click="loadSales(sales.next)"><RightOutlined /></button>
      </div>

      <a-spin :spinning="loading">
        <!-- RESUMEN -->
        <template v-if="view === 'resumen' && prod">
          <div class="mv-big" :class="result >= 0 ? 'pos' : 'neg'">
            <span>{{ result >= 0 ? tr('Profit', 'Ganancia') : tr('Loss', 'Pérdida') }}</span>
            <b>S/ {{ money(Math.abs(result)) }}</b>
          </div>
          <div class="mv-grid">
            <div class="mv-card inc"><span>{{ tr('Income', 'Ingresos') }}</span><b>S/ {{ money(prod.totals.income) }}</b></div>
            <div class="mv-card cost"><span>{{ tr('Expenses', 'Egresos') }}</span><b>S/ {{ money(exp?.total || 0) }}</b></div>
            <div class="mv-card"><span>{{ tr('Passengers', 'Pasajeros') }}</span><b>{{ num(prod.totals.pax) }}</b></div>
            <div class="mv-card"><span>{{ tr('Occupancy', 'Ocupación') }}</span><b>{{ prod.totals.occupancy ?? 0 }} %</b></div>
            <div class="mv-card"><span>{{ tr('Departures', 'Salidas') }}</span><b>{{ num(prod.totals.trips) }}</b></div>
            <div class="mv-card"><span>{{ tr('Complaints', 'Reclamos') }}</span><b>{{ num(claims?.total || 0) }}</b></div>
          </div>
          <!-- Where the income and the expenses come from (Julio, 2026-12-02: "que se detalle los ingresos y egresos") -->
          <div class="mv-list">
            <div class="mv-head inc">{{ tr('Income', 'Ingresos') }} <small>S/ {{ money(prod.totals.income) }}</small></div>
            <div v-for="r in incomeRows" :key="r.key" class="mv-row bar inc"><span>{{ r.name }}</span><b>S/ {{ money(r.amount) }}</b><small>{{ share(r.amount, prod.totals.income) }} %</small>
              <i :style="{ width: share(r.amount, prod.totals.income) + '%' }" /></div>
          </div>
          <div class="mv-list">
            <div class="mv-head cost">{{ tr('Expenses', 'Egresos') }} <small>S/ {{ money(exp?.total || 0) }}</small></div>
            <div v-for="r in costRows" :key="r.key" class="mv-row bar"><span>{{ r.name }}</span><b>S/ {{ money(r.amount) }}</b><small>{{ share(r.amount, exp?.total) }} %</small>
              <i :style="{ width: share(r.amount, exp?.total) + '%' }" /></div>
            <div v-if="!costRows.length" class="mv-empty">{{ tr('No expenses in this period', 'Sin egresos en este período') }}</div>
          </div>
          <div class="mv-list">
            <div class="mv-head">{{ tr('By direction', 'Por dirección') }}</div>
            <div class="mv-row"><span>Lima → Chiclayo</span><b>S/ {{ money(prod.totals.lima) }}</b><small>{{ prod.totals.occ_lima ?? '—' }} %</small></div>
            <div class="mv-row"><span>Chiclayo → Lima</span><b>S/ {{ money(prod.totals.chiclayo) }}</b><small>{{ prod.totals.occ_chiclayo ?? '—' }} %</small></div>
          </div>
          <p v-if="gapText" class="mv-warn">{{ gapText }}</p>
          <p v-else class="mv-note">{{ tr('Expenses include staff, maintenance, depreciation and the supplier invoices (premises, services, insurance...).', 'Los egresos incluyen personal, mantenimiento, depreciación y las facturas de proveedores (locales, servicios, seguros...).') }}</p>
        </template>

        <!-- COBERTURA: the coming days, sold seats vs what covers the costs -->
        <template v-if="view === 'cobertura' && out">
          <div class="mv-big" :class="(out.summary?.result || 0) >= 0 ? 'pos' : 'neg'">
            <span>{{ COVER.find(c => c.key === cover).long }}, {{ tr('as sold today', 'con lo vendido hoy') }}</span>
            <b>{{ num(out.summary?.sold) }} / {{ num(out.summary?.seats) }} {{ tr('seats', 'asientos') }}</b>
          </div>
          <div class="mv-list">
            <template v-for="d in coverDays" :key="d.date">
              <div class="mv-row tap" @click="openDay = openDay === d.date ? '' : d.date">
                <span>{{ dayLabel(d.date) }}</span>
                <b>{{ pct(d.sold, d.seats) }} %</b>
                <small :class="d.result >= 0 ? 'pos' : 'neg'">{{ d.result >= 0 ? '+' : '−' }}S/ {{ money(Math.abs(d.result)) }}</small>
              </div>
              <div v-if="openDay === d.date" class="mv-sub">
                <div v-for="r in out.rows.filter(x => x.date === d.date)" :key="r.date + r.time + r.bus + r.side" class="mv-subrow">
                  <span>{{ r.time }} {{ r.side === 'lima' ? 'LIM→CIX' : 'CIX→LIM' }} · {{ busNo(r.bus) }}</span>
                  <b>{{ r.sold }}/{{ r.seats }}</b>
                  <small :class="r.result >= 0 ? 'pos' : 'neg'">{{ r.result >= 0 ? '+' : '−' }}{{ money(Math.abs(r.result)) }}</small>
                </div>
              </div>
            </template>
          </div>
          <p class="mv-note">{{ tr('% = seats sold so far. The amount is the expected result (sold + what usually sells): green profit, red loss. Tap a day to see its departures.', '% = asientos vendidos hasta hoy. El monto es lo que se espera ganar (lo vendido + lo que suele venderse): verde ganancia, rojo pérdida. Toque un día para ver sus salidas.') }}</p>
        </template>

        <!-- VENTAS: one day, Lima and Chiclayo -->
        <template v-if="view === 'ventas' && sales">
          <div class="mv-big inc">
            <span>{{ sales.ahead ? tr('Sold so far (advance sales)', 'Vendido hasta ahora (venta anticipada)') : tr('Sold that day', 'Vendido ese día') }}</span>
            <b>S/ {{ money(salesTotal.amount) }}</b>
          </div>
          <!-- A day still ahead (user, 2026-12-17): Jelaf's advance sales, tickets only -->
          <div v-if="sales.ahead" class="mv-ahead">{{ tr('Day still ahead: tickets sold so far according to Jelaf. Parcels, excess baggage and the profit are known after the trip.',
            'Día por venir: pasajes vendidos hasta ahora según Jelaf. Encomiendas, excesos y la ganancia se conocen después del viaje.') }}</div>
          <div v-if="sales.ahead" class="mv-grid">
            <div class="mv-card"><span>{{ tr('Passengers', 'Pasajeros') }}</span><b>{{ num(salesTotal.pax) }}</b></div>
            <div class="mv-card"><span>{{ tr('Departures', 'Salidas') }}</span><b>{{ (sales.lima || []).length + (sales.chiclayo || []).length }}</b></div>
          </div>
          <!-- Tickets, parcels and excess baggage apart (Julio, 2026-12-02: "que se agregue la información de encomiendas") -->
          <div v-else class="mv-grid three">
            <div class="mv-card"><span>{{ tr('Tickets', 'Pasajes') }}</span><b>S/ {{ money(salesTotal.tickets) }}</b></div>
            <div class="mv-card"><span>{{ tr('Parcels', 'Encomiendas') }}</span><b>S/ {{ money(salesTotal.parcels) }}</b></div>
            <div class="mv-card"><span>{{ tr('Excess', 'Excesos') }}</span><b>S/ {{ money(salesTotal.excess) }}</b></div>
          </div>
          <div v-for="side in ['lima', 'chiclayo']" :key="side" class="mv-list">
            <div class="mv-head">{{ side === 'lima' ? 'Lima → Chiclayo' : 'Chiclayo → Lima' }}
              <small>{{ num(sideSum(side).pax) }} {{ tr('pax', 'pas.') }} · S/ {{ money(sideSum(side).amount) }}</small></div>
            <div v-if="!sales.ahead" class="mv-split">{{ tr('Tickets', 'Pasajes') }} S/ {{ money(sideSum(side).tickets) }} · {{ tr('Parcels', 'Encomiendas') }} S/ {{ money(sideSum(side).parcels) }}
              · {{ tr('Excess', 'Excesos') }} S/ {{ money(sideSum(side).excess) }}</div>
            <!-- What each column is (2026-12-01: "no sé si ese monto es ganancia o pérdida") -->
            <div v-if="(sales[side] || []).length" class="mv-cols"><span>{{ tr('Time · Bus', 'Hora · Bus') }}</span><span>{{ tr('Sold', 'Vendidos') }}</span><span>{{ sales.ahead ? tr('Sold so far', 'Vendido hasta ahora') : tr('Profit / loss', 'Ganancia / pérdida') }}</span></div>
            <div v-for="b in sales[side] || []" :key="b.id" class="mv-row sale" :class="{ tap: !sales.ahead }" @click="!sales.ahead && (tripOpen = { ...b, side })">
              <span>{{ hour(b.points?.[0]?.at) }} · {{ busNo(b.bus) }}</span>
              <b>{{ b.pax }}/{{ b.seats || '?' }}</b>
              <small v-if="sales.ahead" class="mv-res">S/ {{ money(b.amount) }}</small>
              <small v-else class="mv-res" :class="tripResult(b) >= 0 ? 'pos' : 'neg'">{{ tripResult(b) >= 0 ? '+' : '−' }}S/ {{ money(Math.abs(tripResult(b))) }}
                <i>{{ tr('income', 'ingreso') }} {{ money(tripIncome(b)) }}<template v-if="Number(b.parcels)"> · {{ tr('parc.', 'encom.') }} {{ money(b.parcels) }}</template></i></small>
            </div>
            <div v-if="!(sales[side] || []).length" class="mv-empty">{{ tr('No departures', 'Sin salidas') }}</div>
          </div>
        </template>

        <!-- GASTOS -->
        <template v-if="view === 'gastos' && exp">
          <div class="mv-big cost">
            <span>{{ tr('Expenses', 'Egresos') }}<template v-if="exp.previous"> · {{ change(exp.total, exp.previous) }}</template></span>
            <b>S/ {{ money(exp.total) }}</b>
          </div>
          <div class="mv-list">
            <div v-for="k in exp.kinds" :key="k.key" class="mv-row bar">
              <span>{{ k.name }}</span><b>S/ {{ money(k.amount) }}</b><small>{{ k.share }} %</small>
              <i :style="{ width: Math.min(100, k.share) + '%' }" />
            </div>
          </div>
          <div class="mv-grid two">
            <div class="mv-card"><span>{{ tr('Per departure', 'Por salida') }}</span><b>S/ {{ money(exp.per_trip) }}</b></div>
            <div class="mv-card"><span>{{ tr('Of income', 'Del ingreso') }}</span><b>{{ exp.of_income ?? '—' }} %</b></div>
          </div>
          <p v-if="gapText" class="mv-warn">{{ gapText }}</p>
        </template>

        <!-- PRODUCCIÓN: each bus, best first -->
        <template v-if="view === 'produccion' && prod">
          <div class="mv-big" :class="prod.totals.net >= 0 ? 'pos' : 'neg'">
            <span>{{ tr('Income − fuel − tolls', 'Ingreso − combustible − peaje') }}</span>
            <b>S/ {{ money(prod.totals.net) }}</b>
          </div>
          <!-- Each bus, split by direction like the board (user, 2026-12-04): Lima → Chiclayo and Chiclayo → Lima apart. -->
          <div v-for="side in ['lima', 'chiclayo']" :key="side" class="mv-list">
            <div class="mv-head">{{ side === 'lima' ? 'Lima → Chiclayo' : 'Chiclayo → Lima' }}
              <small>{{ busesBySide(side).length }} {{ tr('buses', 'buses') }} · S/ {{ money(prod.totals[side]) }}
                <template v-if="prod.totals['occ_' + side] != null"> · {{ prod.totals['occ_' + side] }} %</template></small></div>
            <div v-for="b in busesBySide(side)" :key="b.vehicle_id" class="mv-row">
              <span>Bus {{ busNo(b.bus) }} <small class="mut">{{ b[side].trips }} {{ tr('dep.', 'sal.') }} · {{ b[side].occupancy ?? 0 }} %</small></span>
              <b :class="b[side].net >= 0 ? 'pos' : 'neg'">{{ b[side].net >= 0 ? '' : '−' }}S/ {{ money(Math.abs(b[side].net)) }}</b>
            </div>
            <div v-if="!busesBySide(side).length" class="mv-empty">{{ tr('No departures', 'Sin salidas') }}</div>
          </div>
        </template>

        <!-- SALIDAS (2026-12-16): Jelaf's Rol de salidas -- what leaves next, without pilot, and where each bus is. -->
        <template v-if="view === 'salidas' && roster">
          <div class="mv-grid two">
            <div class="mv-card"><span>{{ tr('Next departures', 'Próximas salidas') }}</span><b>{{ num(roster.totals?.soon) }}</b></div>
            <!-- "Por programar piloto", not "Sin piloto": pilots are assigned during the day (user, 2026-12-16: "para que no se alerte el usuario"). -->
            <div class="mv-card"><span>{{ tr('Pilot to be scheduled', 'Por programar piloto') }}</span><b>{{ num(roster.totals?.soon_no_driver) }}</b></div>
            <div class="mv-card"><span>{{ tr('Buses on the road', 'Buses en ruta') }}</span><b>{{ num(roster.totals?.on_road) }}</b></div>
            <div class="mv-card"><span>{{ tr('Tight turnarounds', 'Vueltas justas') }}</span><b :class="{ neg: roster.totals?.tight }">{{ num(roster.totals?.tight) }}</b></div>
          </div>
          <div class="mv-list">
            <div class="mv-head">{{ tr('Next departures', 'Próximas salidas') }}</div>
            <div v-for="d in (roster.upcoming || []).slice(0, 20)" :key="d.id + d.departure" class="mv-row">
              <span>{{ hour(d.departure) }} {{ d.route }}<br><small class="mut">{{ dayLabel(d.day) }} · {{ tr('Bus', 'Bus') }} {{ d.bus || d.plate || '—' }}</small></span>
              <b class="mv-small" :class="{ mut: !d.driver }">{{ d.driver || tr('Pilot to be scheduled', 'Por programar piloto') }}</b>
            </div>
            <div v-if="!(roster.upcoming || []).length" class="mv-empty">{{ tr('No departures ahead', 'Sin salidas por delante') }}</div>
          </div>
          <div v-if="(roster.fleet || []).length" class="mv-list">
            <div class="mv-head">{{ tr('Each bus', 'Cada bus') }}</div>
            <div v-for="b in roster.fleet" :key="b.plate" class="mv-row">
              <span>{{ tr('Bus', 'Bus') }} {{ b.bus || b.plate }}<br><small class="mut">{{ b.status === 'road' ? tr('on the road until', 'en ruta hasta') + ' ' + hour(b.free_at) : tr('free', 'libre') + (b.where ? ' ' + tr('in', 'en') + ' ' + b.where : '') }}</small></span>
              <b class="mv-small">{{ b.next ? hour(b.next) : '—' }}</b>
            </div>
          </div>
        </template>

        <!-- PUNTOS DE VENTA (2026-12-16): the Liquidación General -- income and what each branch / point hands in. -->
        <template v-if="view === 'puntos' && pts">
          <div class="mv-big pos">
            <span>{{ tr('Income', 'Ingresos') }}<template v-if="pts.online_pct != null"> · {{ pts.online_pct }} % {{ tr('online', 'por internet') }}</template></span>
            <b>S/ {{ money(pts.totals?.income) }}</b>
          </div>
          <div class="mv-grid two">
            <div class="mv-card"><span>{{ tr('Expenses', 'Egresos') }}</span><b>S/ {{ money(pts.totals?.expenses) }}</b></div>
            <div class="mv-card"><span>{{ tr('They hand in', 'Entregan') }}</span><b>S/ {{ money(pts.totals?.net) }}</b></div>
          </div>
          <div class="mv-list">
            <div class="mv-head">{{ tr('By branch (tap to see its points)', 'Por sucursal (toque para ver sus puntos)') }}</div>
            <template v-for="b in (pts.branches || [])" :key="b.name">
              <div class="mv-row" @click="openBranch = openBranch === b.name ? '' : b.name">
                <span>{{ b.name }}<br><small class="mut">{{ tr('hands in', 'entrega') }} S/ {{ money(b.net) }}</small></span>
                <b>S/ {{ money(b.income) }}</b>
              </div>
              <template v-if="openBranch === b.name">
                <div v-for="p in b.points" :key="p.name" class="mv-row mv-sub">
                  <span>{{ p.name }}<br><small class="mut">{{ (p.cashiers || []).length }} {{ tr('cashiers', 'cajeros') }} · {{ tr('hands in', 'entrega') }} S/ {{ money(p.net) }}</small></span>
                  <b class="mv-small">S/ {{ money(p.income) }}</b>
                </div>
              </template>
            </template>
            <div v-if="!(pts.branches || []).length" class="mv-empty">{{ tr('No settlement in this period', 'Sin liquidación en este período') }}</div>
          </div>
        </template>

        <!-- Not live: the last update in bold red under every view fed by Jelaf (user, 2026-12-16). Reclamos is live. -->
        <div v-if="freshNote" class="mv-fresh">⏱ {{ freshNote }}</div>

        <!-- RECLAMOS -->
        <template v-if="view === 'reclamos' && claims">
          <div class="mv-big" :class="claims.total ? 'neg' : 'pos'">
            <span>{{ tr('Complaints', 'Reclamos') }}<template v-if="claims.previous != null"> · {{ tr('before', 'antes') }} {{ claims.previous }}</template></span>
            <b>{{ num(claims.total) }}</b>
          </div>
          <div class="mv-grid two">
            <div class="mv-card"><span>{{ tr('Attended', 'Atendidos') }}</span><b>{{ num(claims.attended) }}</b></div>
            <div class="mv-card"><span>{{ tr('Unread', 'Sin leer') }}</span><b :class="{ neg: claims.unread }">{{ num(claims.unread) }}</b></div>
          </div>
          <div v-if="!claims.total" class="mv-empty big">{{ tr('None in this period', 'Ninguno en este período') }}<template v-if="claims.last_at">.
            {{ tr('The last one came on', 'El último llegó el') }} {{ dayLabel(claims.last_at) }}.</template></div>
          <!-- Each complaint in a few words (2026-12-01: "un resumen de cada reclamo"); a tap opens it. -->
          <div v-if="(claims.list || []).length" class="mv-list">
            <div class="mv-head">{{ tr('Each complaint', 'Cada reclamo') }}</div>
            <div v-for="c in claims.list" :key="c.id" class="mv-claim" @click="claimOpen = c">
              <div class="mv-claim-t">
                <span class="mv-tag" :class="c.type">{{ typeLabel(c.type) }}</span>
                <b>{{ c.reason || tr('No reason given', 'Sin motivo') }}</b>
              </div>
              <div class="mv-claim-m">{{ dayLabel(c.at) }} {{ hour(c.at) }}<template v-if="c.agency"> · {{ c.agency }}</template>
                <span :class="c.attended ? 'pos' : 'neg'"> · {{ c.attended ? tr('attended', 'atendido') : tr('not attended', 'sin atender') }}</span></div>
              <div v-if="c.text" class="mv-claim-x">{{ c.text }}</div>
            </div>
          </div>
          <div v-if="(claims.reasons || []).length" class="mv-list">
            <div class="mv-head">{{ tr('Main reasons', 'Motivos principales') }}</div>
            <div v-for="r in (claims.reasons || []).filter(r => r.name).slice(0, 6)" :key="r.label || r.name" class="mv-row">
              <span>{{ r.label || r.name }}</span><b>{{ r.count ?? r.n ?? r.value }}</b>
            </div>
          </div>
        </template>
      </a-spin>
    </div>

    <!-- Small refresh at the foot (2026-12-01): the latest version of Murano and fresh figures, staying on the same view. -->
    <div class="mv-foot">
      <button class="mv-refresh" :disabled="refreshing" @click="refresh"><ReloadOutlined :spin="refreshing" /> {{ tr('Refresh', 'Actualizar') }}</button>
      <!-- Sign out (2026-12-01): this screen has no top bar, so the exit lives here. -->
      <button class="mv-refresh" @click="signOut"><LogoutOutlined /> {{ tr('Sign out', 'Salir') }}</button>
    </div>

    <!-- A departure of Ventas: where its result comes from (2026-12-01) -->
    <a-modal :open="!!tripOpen" :footer="null" width="100%" :style="{ maxWidth: '520px', top: '12px' }" @cancel="tripOpen = null"
      :title="tripOpen ? `${hour(tripOpen.points?.[0]?.at)} · Bus ${busNo(tripOpen.bus)} · ${tripOpen.side === 'lima' ? 'Lima → Chiclayo' : 'Chiclayo → Lima'}` : ''">
      <template v-if="tripOpen">
        <div class="mv-big" :class="tripResult(tripOpen) >= 0 ? 'pos' : 'neg'">
          <span>{{ tripResult(tripOpen) >= 0 ? tr('Profit of the departure', 'Ganancia de la salida') : tr('Loss of the departure', 'Pérdida de la salida') }}</span>
          <b>{{ tripResult(tripOpen) >= 0 ? '' : '−' }}S/ {{ money(Math.abs(tripResult(tripOpen))) }}</b>
        </div>
        <div class="mv-list">
          <div class="mv-head inc">{{ tr('Income', 'Ingresos') }} <small>S/ {{ money(tripIncome(tripOpen)) }}</small></div>
          <div class="mv-row"><span>{{ tr('Tickets', 'Pasajes') }} ({{ tripOpen.pax }}/{{ tripOpen.seats }})</span><b>S/ {{ money(tripOpen.amount) }}</b><small /></div>
          <div class="mv-row"><span>{{ tr('Parcels', 'Encomiendas') }}</span><b>S/ {{ money(tripOpen.parcels) }}</b><small /></div>
          <div class="mv-row"><span>{{ tr('Excess baggage', 'Excesos') }}</span><b>S/ {{ money(tripOpen.excess) }}</b><small /></div>
        </div>
        <div class="mv-list">
          <div class="mv-head cost">{{ tr('Expenses', 'Egresos') }} <small>S/ {{ money(tripCost(tripOpen)) }}</small></div>
          <div class="mv-row"><span>{{ tr('Fuel', 'Combustible') }}</span><b>{{ tripOpen.fuel != null ? 'S/ ' + money(tripOpen.fuel) : tr('no data', 'sin dato') }}</b>
            <small>{{ tripOpen.fuel_est ? tr('estimated', 'estimado') : '' }}</small></div>
          <div class="mv-row"><span>{{ tr('Tolls', 'Peajes') }}</span><b>{{ tripOpen.toll != null ? 'S/ ' + money(tripOpen.toll) : tr('no data', 'sin dato') }}</b>
            <small>{{ tripOpen.toll_est ? tr('estimated', 'estimado') : '' }}</small></div>
          <template v-if="tripOpen.costs">
            <div class="mv-row"><span>{{ tr('Staff', 'Personal') }}</span><b>S/ {{ money(tripOpen.costs.staff) }}</b><small /></div>
            <div class="mv-row"><span>{{ tr('Maintenance', 'Mantenimiento') }}</span><b>S/ {{ money(tripOpen.costs.maintenance) }}</b><small>{{ tr('per km', 'por km') }}</small></div>
            <div class="mv-row"><span>{{ tr('Depreciation', 'Depreciación') }}</span><b>S/ {{ money(tripOpen.costs.depreciation) }}</b><small>{{ tr('per km', 'por km') }}</small></div>
            <div v-if="Number(tripOpen.costs.other)" class="mv-row"><span>{{ tr('Other', 'Otros') }}</span><b>S/ {{ money(tripOpen.costs.other) }}</b><small /></div>
          </template>
        </div>
        <p v-if="gapText" class="mv-warn">{{ gapText }}</p>
        <p v-else class="mv-note">{{ tr('Staff = the payroll shared among the day\'s departures. Premises, services and other supplier invoices are counted in Summary and Expenses, not per departure.', 'Personal = la planilla repartida entre las salidas del día. Locales, servicios y otras facturas de proveedores se cuentan en Resumen y Gastos, no por salida.') }}</p>
      </template>
    </a-modal>

    <!-- A complaint in full (what was written; never the person's data) -->
    <a-modal :open="!!claimOpen" :footer="null" width="100%" :style="{ maxWidth: '520px', top: '12px' }" @cancel="claimOpen = null"
      :title="claimOpen ? typeLabel(claimOpen.type) + ' · ' + dayLabel(claimOpen.at) + ' ' + hour(claimOpen.at) : ''">
      <template v-if="claimOpen">
        <div class="mv-list">
          <div class="mv-row"><span>{{ tr('Reason', 'Motivo') }}</span><b class="wrap">{{ claimOpen.reason || '—' }}</b></div>
          <div class="mv-row"><span>{{ tr('Agency', 'Agencia') }}</span><b>{{ claimOpen.agency || '—' }}</b></div>
          <div v-if="claimOpen.product" class="mv-row"><span>{{ tr('Service', 'Servicio') }}</span><b>{{ claimOpen.product }}</b></div>
          <div v-if="claimOpen.amount" class="mv-row"><span>{{ tr('Amount', 'Monto') }}</span><b>S/ {{ money(claimOpen.amount) }}</b></div>
          <div class="mv-row"><span>{{ tr('Status', 'Estado') }}</span><b :class="claimOpen.attended ? 'pos' : 'neg'">{{ claimOpen.attended ? tr('Attended', 'Atendido') : tr('Not attended', 'Sin atender') }}</b></div>
        </div>
        <div v-if="claimOpen.text" class="mv-claim-full">{{ claimOpen.text }}</div>
      </template>
    </a-modal>
  </div>
</template>

<script setup>
/**
 * /transport/movil -- the Director's phone board (2026-12-01). Read only; it reuses the boards' endpoints (transport/production,
 * expenses, claims, programming/outlook, day-sales), so it shows the same figures as the full dashboard. On a phone, the
 * dashboard route sends a role with transport_mobile_board here (router); "Ver el tablero completo" opens the full one.
 */
import { computed, ref, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { message, Modal } from 'ant-design-vue';
import dayjs from 'dayjs';
import { LeftOutlined, RightOutlined, ShareAltOutlined, DashboardOutlined, CalendarOutlined, ShoppingCartOutlined,
  WalletOutlined, CarOutlined, AlertOutlined, ReloadOutlined, LogoutOutlined, ClockCircleOutlined, ShopOutlined } from '@ant-design/icons-vue';
import http from '../../lib/http';
import { useTr } from '../../lib/useTr';
import { useAuthStore } from '../../stores/auth';

const tr = useTr();
const router = useRouter();
const auth = useAuthStore();
const firstName = computed(() => String(auth.user?.firstname || auth.user?.name || '').split(' ')[0]);

const VIEWS = [
  { key: 'resumen', label: tr('Summary', 'Resumen'), icon: DashboardOutlined, color: '#0b3d80' },
  { key: 'cobertura', label: tr('Coverage', 'Cobertura'), icon: CalendarOutlined, color: '#0f766e' },
  { key: 'ventas', label: tr('Sales', 'Ventas'), icon: ShoppingCartOutlined, color: '#12873a' },
  { key: 'gastos', label: tr('Expenses', 'Gastos'), icon: WalletOutlined, color: '#c2410c' },
  { key: 'produccion', label: tr('Production', 'Producción'), icon: CarOutlined, color: '#6d28d9' },
  { key: 'reclamos', label: tr('Complaints', 'Reclamos'), icon: AlertOutlined, color: '#be185d' },
  // 2026-12-16 (user: "agrega los tableros nuevos al móvil"): Jelaf's Rol de salidas and the Liquidación General by point of sale.
  { key: 'salidas', label: tr('Departures', 'Salidas'), icon: ClockCircleOutlined, color: '#0369a1' },
  { key: 'puntos', label: tr('Points of sale', 'Puntos de venta'), icon: ShopOutlined, color: '#a16207' },
];
const PERIODS = [
  { key: 'today', label: tr('Today', 'Hoy') }, { key: 'yesterday', label: tr('Yesterday', 'Ayer') },
  { key: 'week', label: tr('7 days', '7 días') }, { key: 'month', label: tr('This month', 'Este mes') },
  { key: 'last', label: tr('Last month', 'Mes pasado') },
];
const view = ref('');
const period = ref('week'); // the 1st of the month 'this month' is empty
const loading = ref(false);
const sharing = ref(false);
const sheet = ref(null);
const prod = ref(null);
const exp = ref(null);
const claims = ref(null);
const out = ref(null);
const sales = ref(null);
const roster = ref(null);
const pts = ref(null);
const openBranch = ref('');
const salesDate = ref(dayjs().format('YYYY-MM-DD'));
const openDay = ref('');
const tripOpen = ref(null);
const claimOpen = ref(null);
// Cobertura's range (2026-12-01): the next 7 days, the rest of this week, or next week (Monday to Sunday).
const COVER = [
  { key: 'next7', label: tr('Next 7 days', 'Próximos 7 días'), long: tr('Next 7 days', 'Próximos 7 días') },
  { key: 'week', label: tr('This week', 'Esta semana'), long: tr('Rest of this week', 'Lo que queda de esta semana') },
  { key: 'nextweek', label: tr('Next week', 'Siguiente semana'), long: tr('Next week', 'La siguiente semana') },
];
const cover = ref('next7');
function coverRange() {
  const t = dayjs();
  const toSunday = (7 - t.day()) % 7;   // 0 on a Sunday
  if (cover.value === 'week') return { from: t.format('YYYY-MM-DD'), days: toSunday + 1 };
  if (cover.value === 'nextweek') return { from: t.add(toSunday + 1, 'day').format('YYYY-MM-DD'), days: 7 };
  return { from: t.format('YYYY-MM-DD'), days: 7 };
}
function setCover(k) { cover.value = k; openDay.value = ''; load(); }
// A departure of Ventas: income, fuel + tolls, and what is left (2026-12-01: the amount said nothing on its own).
const tripIncome = b => Number(b.amount || 0) + Number(b.parcels || 0) + Number(b.excess || 0);
const tripCost = b => Number(b.fuel || 0) + Number(b.toll || 0)
  + (b.costs ? Number(b.costs.staff || 0) + Number(b.costs.maintenance || 0) + Number(b.costs.depreciation || 0) + Number(b.costs.other || 0) : 0);
const tripResult = b => tripIncome(b) - tripCost(b);
const typeLabel = t => (t === 'claim' ? tr('Claim', 'Reclamo') : t === 'complaint' ? tr('Complaint', 'Queja') : tr('Other', 'Otro'));

const money = v => Math.round(Number(v || 0)).toLocaleString('es-PE');
const num = v => Number(v || 0).toLocaleString('es-PE');
const busNo = s => (s ? String(s).replace(/^Bus\s+/i, '') : '—');
const pct = (a, b) => (Number(b) ? Math.round((Number(a) / Number(b)) * 100) : 0);
const hour = s => (s ? dayjs(s).format('h:mm A') : '');
const DOW = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
const MON = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'set', 'oct', 'nov', 'dic'];
const dayLabel = d => { const x = dayjs(d); return `${DOW[x.day()]} ${x.date()} ${MON[x.month()]}`; };
const change = (a, b) => { const c = Math.round(((Number(a) - Number(b)) / Number(b)) * 100); return `${c >= 0 ? '▲' : '▼'} ${Math.abs(c)} %`; };

function range() {
  const t = dayjs();
  switch (period.value) {
    case 'today': return [t, t];
    case 'yesterday': return [t.subtract(1, 'day'), t.subtract(1, 'day')];
    case 'week': return [t.subtract(6, 'day'), t];
    case 'last': return [t.subtract(1, 'month').startOf('month'), t.subtract(1, 'month').endOf('month')];
    default: return [t.startOf('month'), t];
  }
}
const q = () => { const [a, b] = range(); return { from: a.format('YYYY-MM-DD'), to: b.format('YYYY-MM-DD') }; };
const usesPeriod = computed(() => ['resumen', 'gastos', 'produccion', 'reclamos', 'puntos'].includes(view.value));
const subtitle = computed(() => {
  if (view.value === 'cobertura') return COVER.find(c => c.key === cover.value).label;
  if (view.value === 'ventas') return dayLabel(salesDate.value);
  if (view.value === 'salidas') return tr('Today and tomorrow', 'Hoy y mañana');
  return PERIODS.find(p => p.key === period.value).label;
});
const result = computed(() => Number(prod.value?.totals?.income || 0) - Number(exp.value?.total || 0));
// Buses of one direction (lima / chiclayo), best first -- each bus carries its per-side figures (b.lima, b.chiclayo).
const busesBySide = side => [...(prod.value?.buses || [])].filter(b => b[side]?.trips).sort((a, b) => (b[side].net || 0) - (a[side].net || 0));
const coverDays = computed(() => {
  const r = coverRange();
  const last = dayjs(r.from).add(r.days - 1, 'day').format('YYYY-MM-DD');
  return (out.value?.daily || []).filter(d => d.date >= r.from && d.date <= last && (!d.gone || d.date === dayjs().format('YYYY-MM-DD')));
});
const sideSum = side => (sales.value?.[side] || []).reduce((s, b) => ({ pax: s.pax + Number(b.pax || 0),
  tickets: s.tickets + Number(b.amount || 0), parcels: s.parcels + Number(b.parcels || 0), excess: s.excess + Number(b.excess || 0),
  amount: s.amount + Number(b.amount || 0) + Number(b.parcels || 0) + Number(b.excess || 0) }), { pax: 0, tickets: 0, parcels: 0, excess: 0, amount: 0 });
const salesTotal = computed(() => {
  const a = sideSum('lima'); const b = sideSum('chiclayo');
  return Object.fromEntries(Object.keys(a).map(k => [k, a[k] + b[k]]));
});
const share = (a, total) => (Number(total) ? Math.min(100, Math.round((Number(a) / Number(total)) * 100)) : 0);
// Resumen's Ingresos and Egresos (2026-12-02), grouped like every board (lib/moneyColumns: Combustible, Peajes, Personal,
// Depreciación, Mantenimiento, Otros gastos). Bus repairs / parts / tyres invoiced without a bus join Mantenimiento.
const incomeRows = computed(() => [
  { key: 'tickets', name: tr('Tickets', 'Pasajes'), amount: Number(prod.value?.totals?.tickets || 0) },
  { key: 'parcels', name: tr('Parcels', 'Encomiendas'), amount: Number(prod.value?.totals?.parcels || 0) },
  { key: 'excess', name: tr('Excess baggage', 'Excesos'), amount: Number(prod.value?.totals?.excess || 0) },
]);
const COST_GROUPS = [
  { key: 'fuel', name: tr('Fuel', 'Combustible'), of: ['fuel'] },
  { key: 'tolls', name: tr('Tolls', 'Peajes'), of: ['tolls'] },
  { key: 'staff', name: tr('Staff', 'Personal'), of: ['payroll', 'staff'] },
  { key: 'maintenance', name: tr('Maintenance', 'Mantenimiento'), of: ['maintenance', 'inv:mantenimiento', 'inv:reparacion', 'inv:repuestos', 'inv:llantas'] },
  { key: 'depreciation', name: tr('Depreciation', 'Depreciación'), of: ['depreciation'] },
  { key: 'premises', name: tr('Premises and terminals', 'Locales y terminales'), of: ['inv:local', 'agency'] },
];
const costRows = computed(() => {
  const kinds = exp.value?.kinds || [];
  const used = new Set();
  const rows = COST_GROUPS.map(g => {
    const amount = kinds.filter(k => g.of.includes(k.key)).reduce((s, k) => { used.add(k.key); return s + Number(k.amount || 0); }, 0);
    return { key: g.key, name: g.name, amount };
  });
  rows.push({ key: 'other', name: tr('Other expenses', 'Otros gastos'), amount: kinds.filter(k => !used.has(k.key)).reduce((s, k) => s + Number(k.amount || 0), 0) });
  return rows.filter(r => r.amount > 0).sort((a, b) => b.amount - a.amount);
});
// The red band only while some cost is really missing (transport/cost-gaps, the same check as the dashboard's).
const gaps = ref({ payroll: false, maintenance: false, depreciation: false });
const gapText = computed(() => {
  const g = [gaps.value.payroll ? tr('staff', 'personal') : '', gaps.value.maintenance ? tr('maintenance', 'mantenimiento') : ''].filter(Boolean);
  // Depreciation counts 0 until the buses' real cost is in (user, 2026-12-03).
  const dep = gaps.value.depreciation ? tr('The buses\' cost is needed to apply depreciation; today it counts 0. Formula (IAS 16, units of production): (cost − residual 20 %) ÷ 1,500,000 km × km driven.', 'Se necesita el costo de los buses para aplicar la depreciación; hoy se cuenta en 0. Fórmula (NIC 16, unidades de producción): (costo − residual 20 %) ÷ 1,500,000 km × km recorridos.') : '';
  const base = g.length ? tr(`The costs of ${g.join(' and ')} are still missing: the profit looks higher than it is.`, `Faltan los costos de ${g.join(' y ')}: la ganancia se ve mayor de lo que es.`) : '';
  return [base, dep].filter(Boolean).join(' ');
});

async function safe(fn) { try { return await fn(); } catch (e) { return null; } }
async function load() {
  loading.value = true;
  try {
    const p = q();
    if (view.value === 'resumen') {
      [prod.value, exp.value, claims.value] = await Promise.all([safe(() => http.get('transport/production', p)), safe(() => http.get('transport/expenses', p)), safe(() => http.get('transport/claims', p))]);
    } else if (view.value === 'produccion') prod.value = await safe(() => http.get('transport/production', p));
    else if (view.value === 'gastos') exp.value = await safe(() => http.get('transport/expenses', p));
    else if (view.value === 'reclamos') claims.value = await safe(() => http.get('transport/claims', { ...p, list: 1 }));
    else if (view.value === 'cobertura') out.value = await safe(() => http.get('transport/programming/outlook', coverRange()));
    else if (view.value === 'ventas') await loadSales(salesDate.value, true);
    else if (view.value === 'salidas') roster.value = await safe(() => http.get('transport/jelaf-board/roster', { from: dayjs().format('YYYY-MM-DD'), to: dayjs().add(1, 'day').format('YYYY-MM-DD') }));
    else if (view.value === 'puntos') pts.value = await safe(() => http.get('transport/point-sales', p));
  } finally { loading.value = false; }
}
async function loadSales(date, inner = false) {
  if (!inner) loading.value = true;
  try {
    sales.value = await safe(() => http.get('transport/day-sales', { date, costs: 1, ahead: 1 }));
    salesDate.value = sales.value?.date || date;
  } finally { if (!inner) loading.value = false; }
}
function open(k) { view.value = k; openDay.value = ''; load(); }
// Sign out, asked first; a mobile link signs in again on this same phone.
function signOut() {
  Modal.confirm({
    title: tr('Sign out of Murano?', '¿Salir de Murano?'),
    content: tr('To come back, open your link again on this phone.', 'Para volver, abra otra vez su link en este celular.'),
    okText: tr('Sign out', 'Salir'), cancelText: tr('Cancel', 'Cancelar'),
    onOk: async () => {
      try { window.localStorage.removeItem('murano_auth_cache_v1'); } catch (e) { /* storage blocked */ }
      try {
        await fetch('/logout', { method: 'POST', credentials: 'same-origin', headers: {
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
          'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
      } catch (e) { /* network error: still leave */ }
      window.location.href = '/login';
    },
  });
}
// Refresh = reload the page (new version + data) and come back to the same view / period / day.
const refreshing = ref(false);
const REFRESH_KEY = 'mv_refresh_state';
function refresh() {
  refreshing.value = true;
  try { sessionStorage.setItem(REFRESH_KEY, JSON.stringify({ view: view.value, period: period.value, cover: cover.value, date: salesDate.value })); } catch (e) { /* storage blocked */ }
  window.location.reload();
}
const periodNote = computed(() => {
  let a; let b;
  if (usesPeriod.value) [a, b] = range();
  else if (view.value === 'cobertura') { const r = coverRange(); a = dayjs(r.from); b = a.add(r.days - 1, 'day'); } else return '';
  // Short, following the button pressed (user, 2026-12-16: "más compacto: del Lun 13 Nov a Mié 20 Nov").
  const d = x => dayLabel(x).replace(/ ([a-z])/g, (m, c) => ` ${c.toUpperCase()}`);
  return a.isSame(b, 'day') ? d(a) : `${tr('From', 'Del')} ${d(a)} ${tr('to', 'a')} ${d(b)}`;
});
// When each view's data last arrived: Jelaf's 22:00 import, or Turismo's PC at 18:00 for Puntos de venta.
const fresh = ref(null);
const freshNote = computed(() => {
  if (!fresh.value || !view.value || view.value === 'reclamos') return '';
  const bridge = view.value === 'puntos';
  const at = bridge ? fresh.value.bridge : fresh.value.night;
  if (view.value === 'ventas' && sales.value?.ahead) {
    const a = sales.value.ahead_loaded_at;
    const w = a ? `${dayLabel(a)} ${hour(a)}` : tr('not yet', 'todavía no');
    return tr(`Not real time. Advance sales updated: ${w} (every hour, 06:00 to 23:00).`, `No es en tiempo real. Venta anticipada actualizada: ${w} (cada hora, de 6:00 a 23:00).`);
  }
  if (view.value === 'salidas') {
    const h = fresh.value.hourly;
    const w = h ? `${dayLabel(h)} ${hour(h)}` : tr('not yet', 'todavía no');
    return tr(`Not real time. Last update: ${w} (every hour, 06:00 to 23:00).`, `No es en tiempo real. Última actualización: ${w} (cada hora, de 6:00 a 23:00).`);
  }
  const when = at ? `${dayLabel(at)} ${hour(at)}` : tr('not yet', 'todavía no');
  return bridge
    ? tr(`Not real time. Last update: ${when} (every day at 18:00).`, `No es en tiempo real. Última actualización: ${when} (cada día a las 18:00).`)
    : tr(`Not real time. Last update: ${when} (once a day).`, `No es en tiempo real. Última actualización: ${when} (una vez al día).`);
});
onMounted(() => {
  http.get('transport/cost-gaps').then(r => { if (r) gaps.value = r; }).catch(() => {});
  http.get('transport/jelaf-freshness').then(r => { if (r) fresh.value = r; }).catch(() => {});
  let s = null;
  try { s = JSON.parse(sessionStorage.getItem(REFRESH_KEY) || 'null'); sessionStorage.removeItem(REFRESH_KEY); } catch (e) { s = null; }
  if (!s) return;
  if (s.period) period.value = s.period;
  if (s.cover) cover.value = s.cover;
  if (s.date) salesDate.value = s.date;
  if (s.view && VIEWS.some(v => v.key === s.view)) open(s.view);
});
function setPeriod(k) { period.value = k; load(); }
function goFull() { router.push({ path: '/dashboard', query: { full: 1 } }); }

// Share what is on screen as an image (WhatsApp takes it from the phone's share sheet); a computer downloads it.
async function shareImage() {
  if (!sheet.value) return;
  sharing.value = true;
  try {
    const { captureEl } = await import('../../lib/screenPdf');
    const canvas = await captureEl(sheet.value);
    const blob = await new Promise(r => canvas.toBlob(r, 'image/png'));
    const name = `${VIEWS.find(v => v.key === view.value).label} ${subtitle.value}.png`.replace(/[\\/:*?"<>|]/g, '-');
    const file = new File([blob], name, { type: 'image/png' });
    if (navigator.canShare && navigator.canShare({ files: [file] })) {
      await navigator.share({ files: [file], title: name });
    } else {
      const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name; a.click();
    }
  } catch (e) {
    if (e?.name !== 'AbortError') message.error(tr('It could not be shared.', 'No se pudo compartir.'));
  } finally { sharing.value = false; }
}
</script>

<style scoped>
.mv-sub { padding-left: 18px !important; opacity: .9; }
.mv-small { font-size: 14px !important; text-align: right; }
.mv { max-width: 560px; margin: 0 auto; padding: 0 2px 24px; font-size: 16px; color: #1f2937; }
.mv-top { display: flex; align-items: center; gap: 10px; padding: 8px 4px 12px; }
.mv-title { flex: 1; display: flex; flex-direction: column; line-height: 1.2; }
.mv-title b { font-size: 22px; color: #0b3d80; }
.mv-title span { font-size: 14px; color: #6b7280; }
.mv-back, .mv-share { width: 44px; height: 44px; border: none; border-radius: 12px; background: #eef3fb; color: #0b3d80; font-size: 20px; display: flex; align-items: center; justify-content: center; cursor: pointer; }
.mv-home { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.mv-btn { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; height: 120px; border: none; border-radius: 18px;
  background: var(--c); color: #fff; font-size: 19px; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12); }
.mv-ic { font-size: 34px; }
.mv-full { grid-column: 1 / -1; text-align: center; margin-top: 8px; font-size: 14px; color: #6b7280; }
.mv-sheet { background: #f5f7fb; border-radius: 14px; padding: 10px; }
.mv-chips { display: flex; gap: 6px; overflow-x: auto; padding-bottom: 8px; }
.mv-chips button { flex: none; border: none; border-radius: 18px; padding: 8px 14px; font-size: 15px; background: #fff; color: #374151; }
.mv-chips button.on { background: #0b3d80; color: #fff; font-weight: 600; }
.mv-day { display: flex; align-items: center; justify-content: space-between; padding-bottom: 8px; font-size: 18px; }
.mv-day button { width: 44px; height: 40px; border: none; border-radius: 10px; background: #fff; font-size: 18px; }
.mv-day button:disabled { opacity: 0.35; }
.mv-big { border-radius: 14px; padding: 14px 16px; margin-bottom: 10px; color: #fff; background: #1d4ed8; display: flex; flex-direction: column; }
.mv-big span { font-size: 14px; opacity: 0.92; }
.mv-big b { font-size: 32px; line-height: 1.15; font-variant-numeric: tabular-nums; }
.mv-big.pos, .mv-big.inc { background: #12873a; color: #fff !important; }
.mv-big.neg { background: #c62828; color: #fff !important; }
.mv-big.cost { background: #c2410c; }
.mv-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 10px; }
.mv-card { background: #fff; border-radius: 12px; padding: 10px 12px; display: flex; flex-direction: column; }
.mv-card span { font-size: 13px; color: #6b7280; }
.mv-card b { font-size: 21px; color: #1d4ed8; font-variant-numeric: tabular-nums; }
.mv-card.inc b { color: #12873a; }
.mv-card.cost b { color: #c2410c; }
.mv-list { background: #fff; border-radius: 12px; padding: 4px 12px; margin-bottom: 10px; }
.mv-head { font-weight: 700; color: #0b3d80; padding: 8px 0 4px; display: flex; justify-content: space-between; align-items: baseline; }
.mv-head small { font-weight: 400; color: #6b7280; font-size: 13px; }
.mv-row { position: relative; display: grid; grid-template-columns: 1fr auto auto; gap: 10px; align-items: baseline; padding: 10px 0; border-bottom: 1px solid #eef1f5; font-variant-numeric: tabular-nums; }
.mv-row:last-child { border-bottom: none; }
.mv-row b { font-size: 17px; }
.mv-row small { font-size: 13px; color: #6b7280; min-width: 64px; text-align: right; }
.mv-row.tap { cursor: pointer; }
.mv-row.bar i { position: absolute; left: 0; bottom: 3px; height: 4px; border-radius: 2px; background: #fdba74; }
.mv-sub { background: #f8fafc; border-radius: 8px; padding: 2px 8px; margin-bottom: 6px; }
.mv-subrow { display: grid; grid-template-columns: 1fr auto auto; gap: 8px; font-size: 14px; padding: 6px 0; font-variant-numeric: tabular-nums; }
.mv-subrow small { min-width: 56px; text-align: right; }
.pos { color: #12873a !important; }
.neg { color: #c62828 !important; }
.mut { color: #6b7280; font-size: 12px; font-weight: 400; }
.mv-period { margin: 0 4px 8px; font-size: 13px; font-weight: 600; color: #344054; }
.mv-ahead { margin: 0 4px 8px; font-size: 12px; color: #595959; line-height: 1.4; }
.mv-fresh { margin: 10px 4px 4px; font-size: 13px; font-weight: 700; color: #cf1322; line-height: 1.4; }
.mv-empty { color: #9ca3af; padding: 10px 0; font-size: 14px; }
.mv-note { font-size: 13px; color: #6b7280; margin: 4px 2px 0; }
.mv-foot { display: flex; justify-content: center; gap: 10px; margin-top: 14px; }
.mv-refresh { border: 1px solid #d1d5db; background: #fff; color: #4b5563; border-radius: 16px; padding: 5px 14px; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; cursor: pointer; }
.mv-refresh:disabled { opacity: 0.6; }
.mv-cols { display: grid; grid-template-columns: 1fr auto auto; gap: 10px; font-size: 12px; color: #6b7280; padding: 2px 0; border-bottom: 1px solid #eef1f5; }
.mv-cols span:last-child { min-width: 96px; text-align: right; }
.mv-res { display: flex; flex-direction: column; align-items: flex-end; font-weight: 700; font-size: 15px !important; min-width: 96px; }
.mv-res i { font-style: normal; font-weight: 400; font-size: 11px; color: #6b7280; }
.mv-head.inc { color: #12873a; }
.mv-head.cost { color: #c2410c; }
.mv-empty.big { background: #fff; border-radius: 12px; padding: 12px; margin-bottom: 10px; color: #374151; font-size: 15px; }
.mv-claim { padding: 10px 0; border-bottom: 1px solid #eef1f5; cursor: pointer; }
.mv-claim:last-child { border-bottom: none; }
.mv-claim-t { display: flex; gap: 8px; align-items: baseline; }
.mv-claim-t b { font-size: 15px; line-height: 1.25; }
.mv-claim-m { font-size: 13px; color: #6b7280; margin-top: 2px; }
.mv-claim-x { font-size: 14px; color: #374151; margin-top: 4px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.mv-claim-full { background: #fff; border-radius: 12px; padding: 12px; font-size: 15px; line-height: 1.45; white-space: pre-wrap; }
.mv-tag { flex: none; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 10px; background: #e5e7eb; color: #374151; }
.mv-tag.claim { background: #fee2e2; color: #b91c1c; }
.mv-tag.complaint { background: #ffedd5; color: #c2410c; }
b.wrap { white-space: normal; text-align: right; }
.mv-grid.three { grid-template-columns: 1fr 1fr 1fr; }
.mv-row.sale, .mv-cols { grid-template-columns: 1fr 64px 150px; }
.mv-row.sale b { text-align: center; }
.mv-cols span:nth-child(2) { text-align: center; }
.mv-grid.three .mv-card b { font-size: 17px; }
.mv-split { font-size: 13px; color: #6b7280; padding: 0 0 6px; border-bottom: 1px solid #eef1f5; }
.mv-row.bar.inc i { background: #86efac; }
.mv-warn { font-size: 13px; color: #fff; background: #c62828; border-radius: 8px; padding: 6px 10px; margin: 4px 0 0; }
</style>
