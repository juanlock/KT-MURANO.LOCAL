<template>
  <!-- IT Admin -> the employee at a glance, as HTD-IT's employees/summary (2026-12-13): a BANNER (photo · name · pills · alerts ·
       Edit), a NAVIGATOR with each section's state (✓ complete · ⚠ missing · ● pending · count) and the chosen section.
       A phone / e-mail / address click copies it. Opened in the frame modal by a click on a person. -->
  <a-spin :spinning="loading">
    <div v-if="d" class="es">
      <section class="es-banner">
        <img :src="avatar" alt="" class="es-photo" />
        <div class="es-id">
          <h2>{{ name }}</h2>
          <div class="es-pills">
            <span class="es-pill" style="--p: #8764b8"><i class="fa-solid fa-briefcase"></i> {{ e.designation || e.position_title || L('No job title', 'Sin cargo') }}</span>
            <span class="es-pill" style="--p: #038387"><i class="fa-solid fa-building"></i> {{ e.department || L('No department', 'Sin departamento') }}</span>
            <span v-if="d.location" class="es-pill is-solid" style="--p: #0078d4">{{ d.location.code || d.location.name }}</span>
            <span v-if="e.joining_date" class="es-pill" style="--p: #64748b"><i class="fa-regular fa-calendar"></i> {{ L('since', 'desde') }} {{ date(e.joining_date) }}</span>
            <span class="es-pill" style="--p: #64748b"><i class="fa-solid fa-id-badge"></i> {{ e.id }}</span>
          </div>
          <div v-if="alerts.length" class="es-alerts">
            <span v-for="a in alerts" :key="a[2]" class="es-alert" :class="'is-' + a[0]"><i class="fa-solid" :class="a[1]"></i> {{ a[2] }}</span>
          </div>
        </div>
        <button v-if="d.can.manage" type="button" class="es-edit" @click="go('contact'); startEdit('contact')"><i class="fa-regular fa-pen-to-square"></i> {{ L('Edit', 'Editar') }}</button>
      </section>

      <div class="es-body">
        <nav class="es-nav">
          <button v-for="n in nav" :key="n.key" type="button" class="es-navbtn" :class="{ 'is-active': tab === n.key }" :style="{ '--n': n.color }" :title="`${n.label} — ${STATE[n.state][2]}`" @click="go(n.key)">
            <i class="fa-solid es-state" :class="STATE[n.state][0]" :style="{ color: STATE[n.state][1] }"></i>
            <i class="fa-solid es-navicon" :class="n.icon"></i>
            <span>{{ n.label }}</span>
            <b v-if="n.badge" class="es-badge">{{ n.badge }}</b>
          </button>
        </nav>

        <div class="es-panes">
          <!-- Contact -->
          <section v-if="tab === 'contact'" class="es-pane" style="--s: #0078d4">
            <h3><i class="fa-solid fa-address-book"></i> {{ L('Contact', 'Contacto') }}
              <button v-if="d.can.manage && edit !== 'contact'" type="button" class="es-pedit" @click="startEdit('contact')"><i class="fa-regular fa-pen-to-square"></i> {{ L('Edit', 'Editar') }}</button></h3>
            <div v-if="edit === 'contact'" class="es-form">
              <label>Ext<a-input v-model:value="f.ext" :maxlength="20" /></label>
              <label :title="L('Phone ring groups, separated by ;', 'Grupos de timbrado, separados por ;')">{{ L('Group', 'Grupo') }}<a-textarea v-model:value="f.ring_groups" :maxlength="2000" :auto-size="{ minRows: 1, maxRows: 4 }" /></label>
              <label>{{ L('DID External', 'DID externo') }}<a-input v-model:value="f.did_phone" :maxlength="150" /></label>
              <label>{{ L('Mobile', 'Celular') }}<a-input v-model:value="f.phone" :maxlength="150" :disabled="!d.can.hr" /></label>
              <label>{{ L('Home phone', 'Teléfono de casa') }}<a-input v-model:value="f.home_phone" :maxlength="150" /></label>
              <label>{{ L('Emergency phone', 'Teléfono de emergencia') }}<a-input v-model:value="f.emergency_phone" :maxlength="150" /></label>
              <label>E-mail<a-input v-model:value="f.email" :maxlength="191" :disabled="!d.can.hr" /></label>
              <label>{{ L('AD user', 'Usuario AD') }}<a-input v-model:value="f.ad_username" :maxlength="100" /></label>
              <div class="es-form-actions"><button type="button" class="es-cancel" @click="edit = null">{{ L('Cancel', 'Cancelar') }}</button>
                <button type="button" class="es-save" :disabled="saving" @click="save('contact')"><i class="fa-solid fa-check"></i> {{ L('Save', 'Guardar') }}</button></div>
            </div>
            <div v-else class="es-lines">
              <div><i class="fa-solid fa-hashtag"></i><small>Ext</small><b v-if="d.info.ext" class="es-ext">{{ d.info.ext }}</b><span v-else class="es-none">—</span></div>
              <div v-if="d.info.ring_groups"><i class="fa-solid fa-people-group"></i><small>{{ L('Group', 'Grupo') }}</small><span class="es-groups">{{ d.info.ring_groups.split(';').map(s => s.trim()).filter(Boolean).join(' · ') }}</span></div>
              <div><i class="fa-solid fa-phone"></i><small>{{ L('DID External', 'DID externo') }}</small><Copy :v="d.info.did_phone" /></div>
              <div><i class="fa-solid fa-mobile-screen"></i><small>{{ L('Mobile', 'Celular') }}</small><Copy :v="e.phone" /></div>
              <div><i class="fa-solid fa-house-chimney"></i><small>{{ L('Home phone', 'Teléfono de casa') }}</small><Copy :v="d.info.home_phone" /></div>
              <div><i class="fa-solid fa-truck-medical"></i><small>{{ L('Emergency', 'Emergencia') }}</small><Copy :v="d.info.emergency_phone" /></div>
              <div><i class="fa-solid fa-building"></i><small>{{ L('Main phone', 'Teléfono principal') }}</small>
                <span><Copy :v="d.location?.main_phone" /><small v-if="d.location" class="es-ref">{{ d.location.code || d.location.name }}</small></span></div>
              <div><i class="fa-solid fa-envelope"></i><small>E-mail</small><Copy :v="e.email" /></div>
              <div><i class="fa-solid fa-user-shield"></i><small>{{ L('AD user', 'Usuario AD') }}</small><Copy :v="d.info.ad_username" /></div>
            </div>
          </section>

          <!-- Home address -->
          <section v-if="tab === 'address'" class="es-pane" style="--s: #038387">
            <h3><i class="fa-solid fa-house"></i> {{ L('Home address', 'Dirección de casa') }}
              <a v-if="mapQuery" class="es-map" :href="`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(mapQuery)}`" target="_blank" rel="noopener noreferrer" :title="L('Open in Google Maps', 'Abrir en Google Maps')"><i class="fa-solid fa-map-location-dot"></i> Maps</a>
              <button v-if="d.can.manage && d.can.hr && edit !== 'address'" type="button" class="es-pedit" @click="startEdit('address')"><i class="fa-regular fa-pen-to-square"></i> {{ L('Edit', 'Editar') }}</button>
            </h3>
            <div v-if="edit === 'address'" class="es-form">
              <label class="is-wide">{{ L('Street', 'Calle') }}<a-input v-model:value="f.address" :maxlength="300" /></label>
              <label>{{ L('Town', 'Ciudad') }}<a-input v-model:value="f.city" :maxlength="100" /></label>
              <label>{{ L('State', 'Estado / Provincia') }}<a-input v-model:value="f.province" :maxlength="100" /></label>
              <label>{{ L('ZIP', 'Código postal') }}<a-input v-model:value="f.zipcode" :maxlength="20" /></label>
              <div class="es-form-actions"><button type="button" class="es-cancel" @click="edit = null">{{ L('Cancel', 'Cancelar') }}</button>
                <button type="button" class="es-save" :disabled="saving" @click="save('address')"><i class="fa-solid fa-check"></i> {{ L('Save', 'Guardar') }}</button></div>
            </div>
            <div v-else-if="e.address" class="es-lines">
              <div><i class="fa-solid fa-road"></i><small>{{ L('Street', 'Calle') }}</small><Copy :v="e.address" /></div>
              <div><i class="fa-solid fa-city"></i><small>{{ L('Town', 'Ciudad') }}</small><span v-if="e.city">{{ e.city }}</span><span v-else class="es-none">—</span></div>
              <div><i class="fa-solid fa-flag"></i><small>{{ L('State', 'Estado / Provincia') }}</small><span v-if="e.province">{{ e.province }}</span><span v-else class="es-none">—</span></div>
              <div><i class="fa-solid fa-envelopes-bulk"></i><small>{{ L('ZIP', 'Código postal') }}</small><Copy :v="e.zipcode" /></div>
            </div>
            <p v-else class="es-empty"><i class="fa-solid fa-triangle-exclamation"></i> {{ L('No home address yet — click Edit to add it.', 'Aún no hay dirección de casa — haz clic en Editar para agregarla.') }}</p>
          </section>

          <!-- Devices -->
          <section v-if="tab === 'devices'" class="es-pane" style="--s: #8764b8">
            <h3><i class="fa-solid fa-laptop"></i> {{ L('Devices', 'Equipos') }} <small>{{ d.devices.length }}</small></h3>
            <a v-for="a in d.devices" :key="a.id" class="es-row" @click.prevent="frame(`/itadmin/assets?open=${a.id}`, a.asset_tag, true)">
              <i class="fa-solid fa-microchip"></i>
              <span><b>{{ a.asset_tag }}</b> · {{ a.type }}
                <small>{{ [[a.manufacturer, a.model].filter(Boolean).join(' '), a.ip_address, a.work_mode && a.work_mode !== 'Office' ? a.work_mode : null].filter(Boolean).join(' · ') }}</small></span>
            </a>
            <p v-if="!d.devices.length" class="es-empty">{{ L('No device assigned.', 'Sin equipos asignados.') }}</p>
          </section>

          <!-- Licenses -->
          <section v-if="tab === 'licenses'" class="es-pane" style="--s: #5c2d91">
            <h3><i class="fa-solid fa-key"></i> {{ L('Licenses', 'Licencias') }} <small>{{ d.licenses.length }}</small></h3>
            <table v-if="d.licenses.length" class="it-ptbl es-pwt">
              <thead><tr><th>{{ L('License', 'Licencia') }}</th><th>{{ L('Application', 'Aplicación') }}</th><th>{{ L('Type', 'Tipo') }}</th><th>{{ L('Serial', 'Serie') }}</th><th>{{ L('Account', 'Cuenta') }}</th><th>{{ L('Assigned', 'Asignada') }}</th><th>{{ L('Expires', 'Vence') }}</th><th>Status</th></tr></thead>
              <tbody>
                <tr v-for="x in d.licenses" :key="x.id" :class="{ 'is-off': x.status === 'Inactive' }">
                  <td><a @click.prevent="frame(`/itadmin/licenses?open=${x.id}`, x.license_code, true)">{{ x.license_code }}</a> <small class="es-ref">{{ x.product }}</small></td>
                  <td>{{ x.application || '—' }}</td><td>{{ x.type || '—' }}</td><td>{{ x.serial_number || '—' }}</td><td>{{ x.account || '—' }}</td>
                  <td>{{ x.assigned_on ? date(x.assigned_on) : '—' }}</td><td>{{ x.expiration_date ? date(x.expiration_date) : '—' }}</td><td>{{ x.status }}</td>
                </tr>
              </tbody>
            </table>
            <p v-else class="es-empty">{{ L('No license assigned.', 'Sin licencias asignadas.') }}</p>
          </section>

          <!-- Home office -->
          <section v-if="tab === 'home'" class="es-pane" style="--s: #ca5010">
            <h3><i class="fa-solid fa-house-laptop"></i> {{ L('Home office', 'Trabajo en casa') }}</h3>
            <div v-for="h in d.homes" :key="h.id" class="es-home">
              <div class="es-home-head"><b>{{ h.name }}</b>
                <button v-if="d.can.manage && edit !== 'home' + h.id" type="button" class="es-pedit" @click="startEdit('home' + h.id, h)"><i class="fa-regular fa-pen-to-square"></i> {{ L('Edit', 'Editar') }}</button></div>
              <div v-if="edit === 'home' + h.id" class="es-form">
                <label class="is-wide">{{ L('Address', 'Dirección') }}<a-textarea v-model:value="f.home_address" :rows="2" :maxlength="1000" :placeholder="L('Street, city, state, ZIP', 'Calle, ciudad, estado, código postal')" /></label>
                <label>{{ L('Home office phone line', 'Línea telefónica de la casa') }}<a-input v-model:value="f.home_phone" :maxlength="150" /></label>
                <label class="is-wide">{{ L('Billing address', 'Dirección de facturación') }}<a-textarea v-model:value="f.home_billing_address" :rows="2" :maxlength="1000" :placeholder="L('Empty = same as the address', 'Vacío = igual a la dirección')" /></label>
                <div class="es-form-actions"><button type="button" class="es-cancel" @click="edit = null">{{ L('Cancel', 'Cancelar') }}</button>
                  <button type="button" class="es-save" :disabled="saving" @click="save('home' + h.id)"><i class="fa-solid fa-check"></i> {{ L('Save', 'Guardar') }}</button></div>
              </div>
              <div v-else class="es-lines">
                <div><i class="fa-solid fa-location-dot"></i><small>{{ L('Address', 'Dirección') }}</small>
                  <span v-if="h.home_address" style="white-space: pre-line">{{ h.home_address }}</span><span v-else class="es-none">{{ L('not set — click Edit', 'sin dato — haz clic en Editar') }}</span></div>
                <div><i class="fa-solid fa-phone"></i><small>{{ L('Phone line', 'Línea telefónica') }}</small><span><Copy :v="h.home_phone" /><small v-if="h.home_phone && lineProvider(h)" class="es-ref">{{ lineProvider(h) }}</small></span></div>
                <div><i class="fa-solid fa-file-invoice"></i><small>{{ L('Billing address', 'Dirección de facturación') }}</small>
                  <span v-if="h.home_billing_address" style="white-space: pre-line">{{ h.home_billing_address }}</span><span v-else class="es-none">{{ h.home_address ? L('same as the address', 'igual a la dirección') : '—' }}</span></div>
                <div><i class="fa-solid fa-globe"></i><small>Internet</small>
                  <span>
                    <a v-for="i in h.isps" :key="i.id" class="es-link" @click.prevent="frame(`/itadmin/isp?open=${i.id}`, i.name, true)">{{ i.provider || i.name }}{{ i.bandwidth_down ? ' · ' + i.bandwidth_down : '' }}</a>
                    <span v-if="!h.isps.length && h.router_make" class="es-none">{{ h.router_make }} ({{ L('no line recorded', 'sin línea registrada') }})</span>
                  </span></div>
                <div><i class="fa-solid fa-tower-broadcast"></i><small>Router</small>{{ h.router_tag ? [h.router_tag, h.router_model].filter(Boolean).join(' · ') : '—' }}</div>
                <div><i class="fa-solid fa-network-wired"></i><small>{{ L('Network', 'Red') }}</small>{{ h.network_address }}/{{ h.cidr }}{{ h.gateway ? ' · gw ' + h.gateway : '' }}</div>
                <div><i class="fa-solid fa-laptop"></i><small>{{ L('Devices', 'Equipos') }}</small>{{ h.devices.map(x => `${x.asset_tag} · ${x.type}`).join(', ') || '—' }}</div>
              </div>
            </div>
            <p v-if="!d.homes.length" class="es-empty"><i class="fa-solid fa-triangle-exclamation"></i>
              {{ L(`${name} has ${d.home_computers} Home computer(s) but no home office yet —`, `${name} tiene ${d.home_computers} computadora(s) en casa pero aún no tiene home office —`) }}
              <a @click.prevent="frame(`/itadmin/home-offices/new?employee_id=${e.id}${d.location ? '&location_id=' + d.location.id : ''}`, L('Home office', 'Trabajo en casa'), true)">{{ L('create it', 'créalo') }}</a>.</p>
            <div v-if="d.vpn.length" class="es-lines"><div><i class="fa-solid fa-user-shield"></i><small>VPN</small>
              {{ d.vpn.map(v => `${v.username} @ ${v.firewall || '?'} · ${v.ip_mode === 'static' ? (v.ip_address || 'static') : 'DHCP'}${v.status === 'Active' ? '' : ' (' + L('off', 'apagado') + ')'}`).join(', ') }}</div></div>
          </section>

          <!-- Passwords (no secret here: Show / Copy go through the vault's logged reveal) -->
          <section v-if="tab === 'passwords'" class="es-pane" style="--s: #ca5010">
            <h3><i class="fa-solid fa-lock"></i> {{ L('Passwords', 'Contraseñas') }} <small>{{ d.passwords.length }}</small></h3>
            <table v-if="d.passwords.length" class="it-ptbl es-pwt">
              <thead><tr><th>{{ L('Name', 'Nombre') }}</th><th>{{ L('Type', 'Tipo') }}</th><th>{{ L('App / Device', 'App / Equipo') }}</th><th>{{ L('User', 'Usuario') }}</th><th>{{ L('Password', 'Contraseña') }}</th><th>{{ L('Registered', 'Registrada') }}</th></tr></thead>
              <tbody>
                <tr v-for="p in d.passwords" :key="p.id" :class="{ 'is-off': p.status === 'Inactive' }">
                  <td><a @click.prevent="frame(`/itadmin/passwords?open=${p.id}`, p.name, true)">{{ p.name }}</a>{{ p.status === 'Inactive' ? ' (' + L('inactive', 'inactiva') + ')' : '' }}</td>
                  <td><span class="es-pwkind" :style="{ '--k': kind(p)[2] }"><i class="fa-solid" :class="kind(p)[1]"></i> {{ kind(p)[0] }}</span>
                    <small v-if="(p.application || p.asset) && p.category && p.category !== kind(p)[0]" class="es-ref">{{ p.category }}</small></td>
                  <td>{{ p.application || p.asset || '—' }}</td>
                  <td class="es-pwuser">{{ p.username || '—' }}</td>
                  <td class="es-pwcell"><span class="es-pwval">{{ shown[p.id] ?? '••••••••' }}</span>
                    <button type="button" :title="L('Show (logged)', 'Mostrar (se registra)')" @click="reveal(p, false)"><i class="fa-regular fa-eye"></i></button>
                    <button type="button" :title="L('Copy (logged)', 'Copiar (se registra)')" @click="reveal(p, true)"><i class="fa-regular fa-copy"></i></button></td>
                  <td>{{ p.created_at ? date(p.created_at) : '—' }}</td>
                </tr>
              </tbody>
            </table>
            <p v-else class="es-empty">{{ L('No password linked to this person.', 'No hay contraseñas ligadas a esta persona.') }}</p>
          </section>

          <!-- Attendance -->
          <section v-if="tab === 'attendance'" class="es-pane" style="--s: #107c10">
            <h3><i class="fa-solid fa-calendar-check"></i> {{ L('Attendance', 'Asistencia') }} {{ att.year }}
              <span class="es-year"><a @click="year = att.year - 1; load()">‹ {{ att.year - 1 }}</a><a v-if="att.year < thisYear" @click="year = att.year + 1; load()">{{ att.year + 1 }} ›</a></span></h3>
            <div class="es-tiles">
              <span class="is-green"><b>{{ att.present }}</b> {{ L('present', 'presente') }}</span>
              <span class="is-red"><b>{{ num(att.off_total) }}</b> {{ L('days off', 'días libres') }}</span>
              <span v-if="att.pending.length" class="is-amber"><b>{{ att.pending.length }}</b> {{ L('pending', 'pendientes') }}</span>
            </div>
            <div v-if="Object.keys(att.by_type).length" class="es-types">
              <span v-for="(n, t) in att.by_type" :key="t">{{ t }} <b>{{ num(n) }}</b></span>
            </div>
            <template v-if="att.leaves.length">
              <div class="es-lvtitle">{{ L('Days off', 'Días libres') }} <span>({{ att.leaves.length }})</span>
                <em v-if="schedDays" class="es-lvkey">{{ L('scheduled (future)', 'programados (futuro)') }}</em></div>
              <table class="it-ptbl es-lv">
                <thead>
                  <tr><th colspan="2" class="is-grp">{{ L('Start Date', 'Inicio') }}</th><th colspan="2" class="is-grp">{{ L('End Date', 'Fin') }}</th>
                    <th rowspan="2" class="is-num">{{ L('Days', 'Días') }}</th><th rowspan="2">{{ L('Type', 'Tipo') }}</th><th rowspan="2">{{ L('Description', 'Descripción') }}</th></tr>
                  <tr><th class="is-sub">{{ L('Day', 'Día') }}</th><th class="is-sub">{{ L('Date', 'Fecha') }}</th><th class="is-sub">{{ L('Day', 'Día') }}</th><th class="is-sub">{{ L('Date', 'Fecha') }}</th></tr>
                </thead>
                <tbody>
                  <tr v-for="(x, i) in att.leaves" :key="i" :class="{ 'is-sched': x.scheduled }" :title="x.scheduled ? L('Scheduled — not taken yet', 'Programado — aún no tomado') : ''">
                    <td class="is-dow">{{ dow(x.from) }}</td><td class="is-date">{{ date(x.from) }}</td><td class="is-dow">{{ dow(x.to) }}</td><td class="is-date">{{ date(x.to) }}</td>
                    <td class="is-num">{{ num(x.days) }}</td><td>{{ x.type }}</td><td class="is-desc" :title="x.reason">{{ x.reason || '—' }}</td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr><td colspan="4">{{ L('Total days used', 'Total de días usados') }} {{ att.year }}</td><td class="is-num">{{ num(att.off_total) }}</td><td colspan="2"></td></tr>
                  <tr v-if="schedDays" class="is-sched"><td colspan="4">{{ L('Scheduled (future)', 'Programados (futuro)') }}</td><td class="is-num">{{ num(schedDays) }}</td><td colspan="2"></td></tr>
                </tfoot>
              </table>
            </template>
            <div v-if="att.pending.length" class="es-recent">
              <small>{{ L('Pending requests', 'Solicitudes pendientes') }}</small>
              <div v-for="(x, i) in att.pending" :key="i"><b>{{ dow(x.from) }} {{ date(x.from) }}</b> {{ x.type }}</div>
            </div>
          </section>
        </div>
      </div>
    </div>
  </a-spin>
</template>

<script setup>
import './itLook.css';
import { computed, defineComponent, h, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { useBarTitle } from '../../composables/useBarTitle';
import { useFormat } from '../../composables/useFormat';
import { useTr } from '../../lib/useTr';
import { openFrame } from './components/frameModal';

const L = useTr();
const route = useRoute();
const { date } = useFormat();
const d = ref(null);
const loading = ref(false);
const year = ref(null);
const thisYear = new Date().getFullYear();
const e = computed(() => d.value?.employee || {});
const att = computed(() => d.value?.attendance || {});
const name = computed(() => [e.value.firstname, e.value.lastname].filter(Boolean).join(' '));
useBarTitle(() => name.value || L('Employee', 'Empleado'));
const avatar = computed(() => { const a = e.value.avatar || 'no_avatar.png'; return a.includes('/') ? (a.startsWith('/') ? a : `/${a}`) : `/images/avatar/${a}`; });
const mapQuery = computed(() => [e.value.address, e.value.city, [e.value.province, e.value.zipcode].filter(Boolean).join(' ')].filter(Boolean).join(', '));
const schedDays = computed(() => (att.value.leaves || []).filter(x => x.scheduled).reduce((s, x) => s + x.days, 0));
const errorOf = x => { const errs = x?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || x?.data?.message || x.message; };

const Copy = defineComponent({
  props: { v: { type: [String, Number], default: null } },
  setup: p => () => (p.v ? h('span', { class: 'es-copy', title: L('Click to copy', 'Clic para copiar'), onClick: () => { navigator.clipboard?.writeText(String(p.v)); message.success(L('Copied', 'Copiado')); } }, String(p.v)) : h('span', { class: 'es-none' }, '—')),
});
const num = n => { const x = Number(n); return Number.isFinite(x) ? String(Math.round(x * 100) / 100) : n; };
const dow = s => (s ? new Date(`${String(s).slice(0, 10)}T12:00:00`).toLocaleDateString(undefined, { weekday: 'short' }) : '');
const frame = (url, title, form = false) => openFrame(url, { title, form, onSaved: load });
const kind = p => (p.application ? ['App', 'fa-window-maximize', '#0078d4'] : p.asset ? [L('Device', 'Equipo'), 'fa-laptop', '#038387'] : [p.category || L('Other', 'Otro'), 'fa-key', '#8764b8']);
const lineProvider = hn => hn.isps.map(i => i.provider || i.name).find(Boolean) || hn.router_make;

const STATE = {
  ok: ['fa-circle-check', '#107c10', L('Complete', 'Completo')], warn: ['fa-triangle-exclamation', '#ca5010', L('Something is missing', 'Falta algo')],
  pending: ['fa-circle', '#ca5010', L('Pending', 'Pendiente')], none: ['fa-circle', '#94a3b8', L('Nothing yet', 'Nada aún')],
};
const hasPhone = computed(() => !!(d.value?.info.did_phone || e.value.phone || d.value?.info.ext));
const alerts = computed(() => {
  if (!d.value) return [];
  const a = [];
  if (e.value.leaving_date && new Date(e.value.leaving_date) <= new Date()) a.push(['red', 'fa-user-slash', L('Inactive employee', 'Empleado inactivo')]);
  if (!e.value.email) a.push(['amber', 'fa-envelope', L('No e-mail', 'Sin e-mail')]);
  if (!hasPhone.value) a.push(['amber', 'fa-phone-slash', L('No phone', 'Sin teléfono')]);
  if (!e.value.address) a.push(['amber', 'fa-house', L('No home address', 'Sin dirección de casa')]);
  const p = att.value.pending?.length;
  if (p) a.push(['amber', 'fa-hourglass-half', L(`${p} pending leave request(s)`, `${p} solicitud(es) de permiso pendiente(s)`)]);
  if (!d.value.devices.length) a.push(['slate', 'fa-laptop', L('No device assigned', 'Sin equipos asignados')]);
  return a;
});
const nav = computed(() => {
  if (!d.value) return [];
  const n = [
    { key: 'contact', label: L('Contact', 'Contacto'), icon: 'fa-address-book', color: '#0078d4', state: e.value.email && hasPhone.value ? 'ok' : 'warn' },
    { key: 'address', label: L('Home address', 'Dirección de casa'), icon: 'fa-house', color: '#038387', state: e.value.address ? 'ok' : 'warn' },
    { key: 'devices', label: L('Devices', 'Equipos'), icon: 'fa-laptop', color: '#8764b8', state: d.value.devices.length ? 'ok' : 'none', badge: d.value.devices.length },
    { key: 'licenses', label: L('Licenses', 'Licencias'), icon: 'fa-key', color: '#5c2d91', state: d.value.licenses.length ? 'ok' : 'none', badge: d.value.licenses.length },
  ];
  if (d.value.homes.length || d.value.home_computers) n.push({ key: 'home', label: L('Home office', 'Trabajo en casa'), icon: 'fa-house-laptop', color: '#ca5010', state: d.value.homes.length && d.value.homes.every(x => x.home_address) ? 'ok' : 'warn', badge: d.value.homes.length || null });
  if (d.value.passwords) n.push({ key: 'passwords', label: L('Passwords', 'Contraseñas'), icon: 'fa-lock', color: '#ca5010', state: d.value.passwords.length ? 'ok' : 'none', badge: d.value.passwords.length });
  n.push({ key: 'attendance', label: `${L('Attendance', 'Asistencia')} ${att.value.year}`, icon: 'fa-calendar-check', color: '#107c10', state: att.value.pending?.length ? 'pending' : 'ok', badge: att.value.pending?.length || null });
  return n;
});
const tab = ref(String(route.query.tab || 'contact'));
function go(k) { tab.value = k; edit.value = null; }

// Edit right here
const edit = ref(null);
const f = reactive({});
const saving = ref(false);
function startEdit(sec, home = null) {
  Object.keys(f).forEach(k => delete f[k]);
  if (sec === 'contact') Object.assign(f, { ext: d.value.info.own_ext ?? d.value.info.ext, ring_groups: d.value.info.ring_groups, did_phone: d.value.info.did_phone, phone: e.value.phone, home_phone: d.value.info.home_phone, emergency_phone: d.value.info.emergency_phone, email: e.value.email, ad_username: d.value.info.ad_username });
  else if (sec === 'address') Object.assign(f, { address: e.value.address, city: e.value.city, province: e.value.province, zipcode: e.value.zipcode });
  else if (home) Object.assign(f, { home_address: home.home_address, home_phone: home.home_phone, home_billing_address: home.home_billing_address });
  edit.value = sec;
}
async function save(sec) {
  saving.value = true;
  try { await http.post(`itadmin/employees/${e.value.id}/summary/${sec}`, { ...f }); message.success(L('Saved', 'Guardado')); edit.value = null; await load(); } catch (x) { message.error(errorOf(x)); } finally { saving.value = false; }
}

// Passwords: Show / Copy through the vault's reveal (logged)
const shown = reactive({});
async function reveal(p, copy) {
  try {
    const r = await http.post(`itadmin/vault/${p.id}/reveal`);
    if (copy) { await navigator.clipboard?.writeText(r.password || ''); message.success(L('Copied (logged)', 'Copiada (registrado)')); } else { shown[p.id] = r.password || '—'; setTimeout(() => { delete shown[p.id]; }, 30000); }
  } catch (x) { message.error(errorOf(x)); }
}

async function load() {
  loading.value = true;
  try { d.value = await http.get(`itadmin/employees/${route.params.id}/summary`, year.value ? { year: year.value } : {}); } catch (x) { message.error(errorOf(x)); } finally { loading.value = false; }
}
onMounted(load);
</script>

<style scoped>
.es { font-size: 14px; }
.es-banner { display: flex; align-items: center; gap: 14px; padding: 12px 14px; border: 1px solid #e5e7eb; border-radius: 10px; background: linear-gradient(90deg, rgba(0,120,212,.06), transparent); }
.es-photo { width: 64px; height: 64px; border-radius: 50%; object-fit: cover; border: 2px solid #fff; box-shadow: 0 0 0 1px #e5e7eb; }
.es-id { flex: 1; min-width: 0; }
.es-id h2 { margin: 0 0 4px; font-size: 20px; font-weight: 700; }
.es-pills { display: flex; flex-wrap: wrap; gap: 5px; }
.es-pill { display: inline-flex; align-items: center; gap: 5px; padding: 1px 9px; border-radius: 999px; border: 1px solid color-mix(in srgb, var(--p) 35%, transparent); background: color-mix(in srgb, var(--p) 9%, #fff); color: var(--p); font-size: 12px; font-weight: 600; }
.es-pill.is-solid { background: var(--p); color: #fff; }
.es-alerts { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 6px; }
.es-alert { padding: 1px 8px; border-radius: 6px; font-size: 11.5px; font-weight: 600; }
.es-alert.is-red { background: #fde7e9; color: #a4262c; } .es-alert.is-amber { background: #fff4ce; color: #8a5300; } .es-alert.is-slate { background: #f1f5f9; color: #475569; }
.es-edit, .es-pedit { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border: 1px solid #0078d4; border-radius: 6px; background: #fff; color: #0078d4; font-size: 12.5px; font-weight: 600; cursor: pointer; }
.es-edit:hover, .es-pedit:hover { background: #0078d4; color: #fff; }
.es-pedit { margin-left: auto; font-size: 12px; padding: 2px 8px; }
.es-body { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 12px; margin-top: 12px; }
@media (max-width: 760px) { .es-body { grid-template-columns: 1fr; } }
.es-nav { display: flex; flex-direction: column; gap: 4px; }
.es-navbtn { display: flex; align-items: center; gap: 8px; padding: 7px 10px; border: 1px solid #e5e7eb; border-left: 4px solid var(--n); border-radius: 8px; background: #fff; text-align: left; cursor: pointer; font-size: 13px; }
.es-navbtn:hover { background: color-mix(in srgb, var(--n) 6%, #fff); }
.es-navbtn.is-active { background: color-mix(in srgb, var(--n) 12%, #fff); font-weight: 700; }
.es-navicon { color: var(--n); width: 16px; text-align: center; }
.es-state { font-size: 11px; }
.es-badge { margin-left: auto; padding: 0 7px; border-radius: 999px; background: var(--n); color: #fff; font-size: 11px; }
.es-pane { border: 1px solid color-mix(in srgb, var(--s) 30%, #e5e7eb); border-top: 3px solid var(--s); border-radius: 10px; padding: 10px 14px; min-height: 240px; }
.es-pane h3 { display: flex; align-items: center; gap: 8px; margin: 0 0 10px; font-size: 15px; font-weight: 700; }
.es-pane h3 > i { color: var(--s); } .es-pane h3 small { color: #6b7280; font-weight: 500; }
.es-lines { display: flex; flex-direction: column; gap: 6px; }
.es-lines > div { display: grid; grid-template-columns: 18px 150px minmax(0, 1fr); align-items: baseline; gap: 6px; }
.es-lines > div > i { color: var(--s); }
.es-lines small { font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .03em; }
.es-ext { font-size: 16px; color: #0078d4; }
.es-copy { cursor: copy; border-bottom: 1px dashed #cbd5e1; } .es-copy:hover { color: #0078d4; }
.es-none { color: #9ca3af; }
.es-ref { margin-left: 6px; color: #6b7280; font-size: 11.5px; }
.es-empty { color: #6b7280; } .es-empty i { color: #ca5010; }
.es-map { font-size: 12px; font-weight: 600; color: #038387; }
.es-form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 14px; }
.es-form label { display: flex; flex-direction: column; gap: 3px; font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; }
.es-form .is-wide { grid-column: 1 / -1; }
.es-form-actions { grid-column: 1 / -1; display: flex; justify-content: flex-end; gap: 8px; }
.es-cancel, .es-save { padding: 4px 14px; border-radius: 6px; font-weight: 600; cursor: pointer; }
.es-cancel { border: 1px solid #d1d5db; background: #fff; } .es-save { border: 1px solid #107c10; background: #107c10; color: #fff; }
.es-row { display: flex; gap: 10px; align-items: baseline; padding: 6px 8px; border-bottom: 1px solid #f1f5f9; color: inherit; cursor: pointer; }
.es-row:hover { background: #f8fafc; } .es-row > i { color: var(--s); } .es-row small { display: block; color: #6b7280; }
.es-home { border: 1px solid #f1e3d3; border-radius: 8px; padding: 8px 10px; margin-bottom: 8px; }
.es-home-head { display: flex; align-items: center; margin-bottom: 6px; }
.es-link { margin-right: 8px; cursor: pointer; }
.es-pwt, .es-lv { border-collapse: separate; border-spacing: 0; font-size: 12.5px; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; }
.es-pwt { width: 100%; }
.es-pwt th, .es-lv th { background: color-mix(in srgb, var(--s) 14%, #fff); text-align: left; font-weight: 700; padding: 4px 10px; }
.es-pwt td, .es-lv td { padding: 4px 10px; border-top: 1px solid #f1f5f9; }
.es-pwt tbody tr:nth-child(even), .es-lv tbody tr:nth-child(even) { background: #fafafa; }
.es-pwt tr.is-off { opacity: .55; }
.es-pwt a { cursor: pointer; font-weight: 600; }
.es-pwkind { color: var(--k); font-weight: 600; }
.es-pwcell { white-space: nowrap; } .es-pwcell button { border: 0; background: transparent; color: #6b7280; cursor: pointer; padding: 0 4px; }
.es-pwval { font-family: monospace; margin-right: 4px; }
.es-year { margin-left: auto; display: inline-flex; gap: 10px; font-size: 12.5px; font-weight: 600; } .es-year a { cursor: pointer; }
.es-tiles { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
.es-tiles span { padding: 3px 10px; border-radius: 8px; background: #f1f5f9; font-size: 12.5px; }
.es-tiles .is-green { background: #dff6dd; } .es-tiles .is-red { background: #fde7e9; } .es-tiles .is-amber { background: #fff4ce; }
.es-types { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 6px; }
.es-types span { padding: 1px 8px; border: 1px solid #e5e7eb; border-radius: 6px; font-size: 12px; }
.es-lvtitle { margin: 10px 2px 4px; font-size: 13px; font-weight: 700; } .es-lvtitle span { font-weight: 500; color: #6b7280; }
.es-lvkey { margin-left: 8px; font-style: normal; font-size: 11px; color: #8a5300; background: #fff4ce; padding: 0 6px; border-radius: 4px; }
.es-lv th.is-grp { text-align: center; } .es-lv th.is-sub { font-size: 11px; font-weight: 600; padding: 2px 10px; }
.es-lv .is-num { text-align: right; } .es-lv .is-dow { color: #6b7280; }
.es-lv .is-desc { max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.es-lv tr.is-sched { background: #fffbeb !important; font-style: italic; }
.es-lv tfoot td { font-weight: 700; background: #f8fafc; }
.es-recent { margin-top: 10px; } .es-recent small { font-weight: 700; color: #8a5300; text-transform: uppercase; font-size: 11px; }
</style>
