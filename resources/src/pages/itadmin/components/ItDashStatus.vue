<template>
  <!-- IT Dashboard -> "Devices status" / "Services status" (HTD-IT v339, 2026-12-23): the monitored hosts of a group, problems
       first; the card shows the first rows, "See more" opens all of them (Services grouped By branch / By service type). -->
  <section class="itd-card ids">
    <h3><i class="fa-solid" :class="group === 'services' ? 'fa-cloud' : 'fa-server'"></i> {{ title }}
      <small>{{ status.problems ? L(`${status.problems} with problems`, `${status.problems} con problemas`) : L('all clear', 'todo bien') }} · {{ status.total }} {{ L('monitored', 'monitoreados') }}</small>
      <a v-if="status.total > limit" class="ids-more" role="button" tabindex="0" @click="open = true">{{ L('See more', 'Ver más') }} ({{ status.total }})</a>
    </h3>
    <div v-if="!status.total" class="ids-empty">{{ L('Nothing monitored in this group yet.', 'Todavía no hay nada monitoreado en este grupo.') }}</div>
    <table v-else class="ids-table">
      <tbody>
        <tr v-for="h in status.items.slice(0, limit)" :key="h.key" :class="'is-' + h.severity" :title="h.info">
          <td class="ids-state"><a role="button" tabindex="0" class="ids-pill" :title="L('Why it has this state', 'Por qué tiene este estado')" @click="openFrame(h.panel, { title: h.name })">{{ stateName(h.state) }}</a></td>
          <td class="ids-name"><a role="button" tabindex="0" @click="openFrame(h.url, { title: h.name })">{{ h.name }}</a></td>
          <td class="ids-ip"><a-dropdown v-if="h.ip" :trigger="['click']"><a role="button" tabindex="0">{{ h.ip }}</a>
            <template #overlay><a-menu @click="({ key }) => ipAction(key, h)"><a-menu-item key="ping">Ping</a-menu-item>
              <a-menu-item key="https">{{ L('Open', 'Abrir') }} https</a-menu-item><a-menu-item key="http">{{ L('Open', 'Abrir') }} http</a-menu-item></a-menu></template></a-dropdown></td>
          <td class="ids-type">{{ typeName(h.type) }}</td>
          <td class="ids-branch">{{ h.branchSlug }}</td>
          <td class="ids-since">{{ h.severity === 'ok' ? '' : h.since }}</td>
        </tr>
      </tbody>
    </table>

    <a-modal v-model:open="open" :title="title" :footer="null" width="920px" centered>
      <a-tabs v-if="group === 'services'" v-model:activeKey="by" size="small">
        <a-tab-pane key="branch" :tab="L('By branch', 'Por ubicación')" />
        <a-tab-pane key="type" :tab="L('By service type', 'Por tipo de servicio')" />
      </a-tabs>
      <div class="ids-modal">
        <template v-for="g in groups" :key="g.label">
          <div v-if="g.label" class="ids-group">{{ g.label }} <small>{{ g.items.length }}</small></div>
          <table class="ids-table is-full">
            <thead><tr><th>{{ L('State', 'Estado') }}</th><th>{{ L('Name', 'Nombre') }}</th><th>IP</th><th>{{ L('Type', 'Tipo') }}</th><th>{{ L('Location', 'Ubicación') }}</th>
              <th>{{ L('Since', 'Desde') }}</th><th>{{ L('Information', 'Información') }}</th></tr></thead>
            <tbody>
              <tr v-for="h in g.items" :key="h.key" :class="'is-' + h.severity">
                <td class="ids-state"><a role="button" tabindex="0" class="ids-pill" :title="L('Why it has this state', 'Por qué tiene este estado')" @click="openFrame(h.panel, { title: h.name })">{{ stateName(h.state) }}</a></td>
                <td class="ids-name"><a role="button" tabindex="0" @click="openFrame(h.url, { title: h.name })">{{ h.name }}</a></td>
                <td class="ids-ip"><a-dropdown v-if="h.ip" :trigger="['click']"><a role="button" tabindex="0">{{ h.ip }}</a>
            <template #overlay><a-menu @click="({ key }) => ipAction(key, h)"><a-menu-item key="ping">Ping</a-menu-item>
              <a-menu-item key="https">{{ L('Open', 'Abrir') }} https</a-menu-item><a-menu-item key="http">{{ L('Open', 'Abrir') }} http</a-menu-item></a-menu></template></a-dropdown></td><td>{{ typeName(h.type) }}</td><td>{{ h.branch }}</td>
                <td class="ids-since">{{ h.severity === 'ok' ? '' : h.since }}</td>
                <td class="ids-info" :title="h.info">{{ h.info }}</td>
              </tr>
            </tbody>
          </table>
        </template>
      </div>
    </a-modal>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue';
import { message } from 'ant-design-vue';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';
import { openFrame } from './frameModal';

const props = defineProps({
  title: { type: String, required: true },
  group: { type: String, default: 'devices' },
  status: { type: Object, required: true },
  limit: { type: Number, default: 8 },
});
const L = useTr();
const open = ref(false);
const by = ref('branch');

const STATES = { OK: ['OK', 'OK'], WARNING: ['WARNING', 'ADVERTENCIA'], CRITICAL: ['CRITICAL', 'CRÍTICO'], UNKNOWN: ['UNKNOWN', 'DESCONOCIDO'] };
const TYPES = { Computer: 'Computadora', Printer: 'Impresora', Server: 'Servidor', Firewall: 'Firewall', Network: 'Red', Phone: 'Teléfono', Mobile: 'Móvil', Device: 'Equipo', Web: 'Web' };
const stateName = s => L(...(STATES[s] || [s, s]));
const typeName = t => L(t, TYPES[t] || t);

// IP menu (HTD-IT v346): ping from the server; the page of the device in a new tab.
async function ipAction(key, h) {
  if (key !== 'ping') { window.open(`${key}://${h.ip}`, '_blank', 'noopener'); return; }
  const done = message.loading(`Ping ${h.ip}…`, 0);
  try {
    const r = await http.post('itadmin/dashboard/ping', { ip: h.ip });
    if (r.ok) message.success(`${h.ip}: ${r.rta} ms · ${L('loss', 'pérdida')} ${r.loss}%`, 6); else message.warning(`${h.ip}: ${r.note}`, 8);
  } catch (e) { message.error(e?.data?.message || e.message); } finally { done(); }
}

// The modal: Devices = one list; Services = grouped by branch or by service type (problems first inside each group).
const groups = computed(() => {
  const items = props.status.items || [];
  if (props.group !== 'services') return [{ label: '', items }];
  const m = new Map();
  items.forEach(h => {
    const k = by.value === 'type' ? typeName(h.type) : h.branch;
    if (!m.has(k)) m.set(k, []);
    m.get(k).push(h);
  });
  return [...m.entries()].sort((a, b) => String(a[0]).localeCompare(String(b[0]))).map(([label, list]) => ({ label, items: list }));
});
</script>

<style scoped>
.ids h3 { display: flex; align-items: baseline; gap: 8px; margin: 0 0 6px; font-size: 14px; font-weight: 800; }
.ids h3 > i { color: #0078d4; }
.ids h3 small { font-size: 11.5px; font-weight: 500; color: #6b7280; }
.ids-more { margin-left: auto; font-size: 12px; font-weight: 700; color: #0078d4; cursor: pointer; }
.ids-empty { font-size: 12px; color: #6b7280; font-style: italic; }
.ids-table { width: 100%; border-collapse: collapse; font-size: 12px; table-layout: auto; }
.ids-table th { text-align: left; font-size: 11px; color: #6b7280; padding: 3px 6px; border-bottom: 1px solid #e1e0d9; white-space: nowrap; position: sticky; top: 0; background: #fff; }
.ids-table td { padding: 3px 6px; border-bottom: 1px solid #f0efea; white-space: nowrap; }
.ids-name a { font-weight: 700; color: inherit; cursor: pointer; text-decoration: underline; text-underline-offset: 2px; }
.ids-ip a { color: inherit; cursor: pointer; }
.ids-ip a:hover { text-decoration: underline; }
a.ids-pill { cursor: pointer; }
.ids-ip, .ids-since { font-variant-numeric: tabular-nums; color: #555; }
.ids-type, .ids-branch { color: #6b7280; }
.ids-info { max-width: 320px; overflow: hidden; text-overflow: ellipsis; color: #555; }
.ids-pill { display: inline-block; min-width: 64px; padding: 0 6px; border-radius: 4px; font-size: 10.5px; font-weight: 800; text-align: center; }
tr.is-crit .ids-pill { background: #d03b3b; color: #fff; }
tr.is-warn .ids-pill { background: #fab219; color: #3a2a00; }
tr.is-ok .ids-pill { background: #e8f5e9; color: #107c10; }
tr.is-crit td { background: color-mix(in srgb, #d03b3b 5%, transparent); }
.ids-modal { max-height: 62vh; overflow-y: auto; }
.ids-group { margin: 10px 0 2px; font-weight: 800; font-size: 12.5px; color: #0078d4; }
.ids-group small { color: #6b7280; font-weight: 600; }
</style>
