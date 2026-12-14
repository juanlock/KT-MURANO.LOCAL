<template>
  <!-- HTD-IT's "services format" (location summary, 2026-12-08: "no red table inside a tab"): a title with its count, then
       one folding row per record -- head = name (opens its form) · type chips · make / model · peek value; body = 4 columns.
       kind: device (firewalls, routers, switches, servers: IPs · Logins · VPN client · Notes), network (Addressing · DHCP ·
       Path & Wi-Fi · Notes) or phone (Assigned to · Number & line · Network · Notes). -->
  <div class="iar">
    <h5 class="iar-subh">
      <i :class="`fa-solid ${icon}`"></i> {{ title }} <small>{{ items.length }}</small>
      <button v-if="addUrl" type="button" class="iar-add" @click="emit('open', addUrl, addLabel)"><i class="fa-solid fa-plus"></i> {{ addLabel }}</button>
    </h5>
    <p v-if="!items.length" class="iar-none">{{ empty }}</p>
    <div v-for="x in items" :key="x.id" class="iar-row">
      <div class="iar-head" role="button" tabindex="0" @click="toggle(x.id)" @keydown.enter="toggle(x.id)">
        <i class="fa-solid fa-chevron-right iar-caret" :class="{ open: !folded[x.id] }"></i>
        <template v-if="kind === 'network'">
          <span class="iar-link" @click.stop="emit('open', `/itadmin/networks?open=${x.id}`, x.name)">{{ x.name }}</span>
          <span class="iar-chip is-svc">{{ x.type }}</span>
          <small v-if="medium(x)">{{ medium(x) }}</small>
          <span class="iar-peek"><span class="mono iar-copy" @click.stop="copy(`${x.network_address}/${x.cidr}`)"><i class="fa-solid fa-sitemap"></i> {{ x.network_address }}/{{ x.cidr }}</span></span>
          <button type="button" class="iar-btn" @click.stop="emit('open', `/itadmin/ip-addresses?location_id=${x.location_id || ''}&network_id=${x.id}`, `IPs — ${x.name}`)"><i class="fa-solid fa-list-ol"></i> IPs</button>
        </template>
        <template v-else>
          <span class="iar-link" @click.stop="emit('open', `/itadmin/assets?open=${x.id}`, x.asset_tag)">{{ x.asset_tag }}</span>
          <span v-if="kind === 'device' || x.type !== 'Phone'" class="iar-chip is-dev">{{ x.type }}</span>
          <small v-if="make(x)">{{ make(x) }}</small>
          <small v-if="kind === 'phone' && who(x)">· {{ who(x) }}</small>
          <span class="iar-peek">
            <template v-if="kind === 'phone'">
              <span v-if="det(x).extension" class="iar-copy" @click.stop="copy(det(x).extension)"><i class="fa-solid fa-hashtag"></i> {{ det(x).extension }}</span>
              <span v-if="det(x).phone_number && det(x).phone_number !== det(x).extension" class="iar-copy" @click.stop="copy(det(x).phone_number)"><i class="fa-solid fa-phone"></i> {{ det(x).phone_number }}</span>
              <span v-else-if="x.ip_address" class="mono iar-copy" @click.stop="copy(x.ip_address)"><i class="fa-solid fa-network-wired"></i> {{ x.ip_address }}</span>
            </template>
            <span v-else-if="x.ip_address" class="mono iar-copy" @click.stop="copy(x.ip_address)"><i class="fa-solid fa-network-wired"></i> {{ x.ip_address }}</span>
          </span>
        </template>
      </div>

      <div v-show="!folded[x.id]" class="iar-cols">
        <!-- network -->
        <template v-if="kind === 'network'">
          <div class="iar-col">
            <div class="iar-kv"><small>{{ L('Network', 'Red') }}</small><span class="mono iar-copy" @click="copy(`${x.network_address}/${x.cidr}`)">{{ x.network_address }}/{{ x.cidr }}</span></div>
            <div class="iar-kv"><small>{{ L('Mask', 'Máscara') }}</small><span class="mono">{{ mask(x.cidr) }}</span></div>
            <div v-if="x.gateway" class="iar-kv"><small>Gateway</small><span class="mono iar-copy" @click="copy(x.gateway)">{{ x.gateway }}</span></div>
            <div v-if="x.vlan" class="iar-kv"><small>VLAN</small>{{ x.vlan }}</div>
            <div v-if="x.dns1 || x.dns2" class="iar-kv"><small>DNS</small><span class="mono">{{ [x.dns1, x.dns2].filter(Boolean).join(' · ') }}</span></div>
          </div>
          <div class="iar-col">
            <div class="iar-kv"><small>DHCP</small>{{ x.dhcp_enabled ? L('Yes', 'Sí') : 'No' }}</div>
            <div v-if="x.dhcp_enabled && (x.dhcp_start || x.dhcp_end)" class="iar-kv"><small>{{ L('Range', 'Rango') }}</small><span class="mono">{{ x.dhcp_start }} – {{ x.dhcp_end }}</span></div>
            <div v-if="x.dhcp_enabled && x.dhcp_server_tag" class="iar-kv"><small>{{ L('Server', 'Servidor') }}</small>{{ x.dhcp_server_tag }}</div>
          </div>
          <div class="iar-col">
            <div v-if="x.linked_tag" class="iar-kv"><small>Firewall</small><span class="iar-link" @click="emit('open', `/itadmin/assets?open=${x.linked_asset_id}`, x.linked_tag)">{{ x.linked_tag }}</span></div>
            <div v-if="x.managed_tag" class="iar-kv"><small>{{ L('Device', 'Equipo') }}</small><span class="iar-link" @click="emit('open', `/itadmin/assets?open=${x.managed_by_asset_id}`, x.managed_tag)">{{ x.managed_tag }}</span></div>
            <div v-if="internet(x)" class="iar-kv"><small>Internet</small>{{ internet(x) }}</div>
            <div v-for="s in ssids(x)" :key="s[0]" class="iar-kv"><small>SSID {{ s[0] }}</small><span class="iar-copy" @click="copy(s[1])">{{ s[1] }}</span></div>
            <span v-if="!x.linked_tag && !x.managed_tag && !internet(x) && !ssids(x).length" class="iar-none">{{ L('Not linked yet', 'Sin vincular todavía') }}</span>
          </div>
        </template>

        <!-- phone -->
        <template v-else-if="kind === 'phone'">
          <div class="iar-col">
            <small class="iar-coltitle">{{ L('Assigned to', 'Asignado a') }}</small>
            <template v-if="x.employee_id">
              <div><span class="iar-link" @click="emit('open', `/itadmin/employees/${x.employee_id}`, x.employee)">{{ x.employee }}</span></div>
              <div v-if="det(x).extension" class="iar-kv"><small>Ext</small><span class="iar-copy" @click="copy(det(x).extension)">{{ det(x).extension }}</span></div>
              <div v-if="x.employee_phone" class="iar-kv"><small>{{ L('Phone', 'Teléfono') }}</small><span class="iar-copy" @click="copy(x.employee_phone)">{{ x.employee_phone }}</span></div>
              <div v-if="x.employee_email" class="iar-kv"><small>Email</small><span class="iar-copy" @click="copy(x.employee_email)">{{ x.employee_email }}</span></div>
            </template>
            <div v-else-if="x.assigned_note">{{ x.assigned_note }}</div>
            <span v-else class="iar-none">{{ L('Not assigned', 'Sin asignar') }}</span>
          </div>
          <div class="iar-col">
            <div v-for="f in lineFields(x)" :key="f[0]" class="iar-kv"><small>{{ f[0] }}</small><span class="iar-copy" @click="copy(f[1])">{{ f[1] }}</span></div>
            <span v-if="!lineFields(x).length" class="iar-none">{{ L('No line data', 'Sin datos de línea') }}</span>
          </div>
          <div class="iar-col">
            <div v-if="x.ip_address" class="iar-kv"><small>IP</small><span class="mono iar-copy" @click="copy(x.ip_address)">{{ x.ip_address }}</span></div>
            <div v-if="det(x).mac" class="iar-kv"><small>MAC</small><span class="mono">{{ det(x).mac }}</span></div>
            <div v-if="x.serial_number" class="iar-kv"><small>{{ L('Serial #', 'N.º serie') }}</small><span class="iar-copy" @click="copy(x.serial_number)">{{ x.serial_number }}</span></div>
            <span v-if="!x.ip_address && !det(x).mac && !x.serial_number" class="iar-none">{{ L('No network data', 'Sin datos de red') }}</span>
          </div>
        </template>

        <!-- device -->
        <template v-else>
          <div class="iar-col">
            <div v-if="x.ip_address" class="iar-kv"><small>LAN IP</small><span class="mono iar-copy" @click="copy(x.ip_address)">{{ x.ip_address }}</span></div>
            <div v-else-if="x.no_ip" class="iar-kv"><small>LAN IP</small><span class="iar-none">{{ L('No IP (unmanaged)', 'Sin IP (no administrable)') }}</span></div>
            <div v-if="x.mgmt_ip_address" class="iar-kv"><small>Mgmt IP</small><span class="mono iar-copy" @click="copy(x.mgmt_ip_address)">{{ x.mgmt_ip_address }}</span></div>
            <div v-if="x.wifi_ip_address" class="iar-kv"><small>Wi-Fi IP</small><span class="mono iar-copy" @click="copy(x.wifi_ip_address)">{{ x.wifi_ip_address }}</span></div>
            <div v-if="det(x).firmware_os || det(x).os" class="iar-kv"><small>OS</small>{{ det(x).firmware_os || det(x).os }}</div>
            <div v-if="x.serial_number" class="iar-kv"><small>{{ L('Serial #', 'N.º serie') }}</small><span class="iar-copy" @click="copy(x.serial_number)">{{ x.serial_number }}</span></div>
            <span v-if="!x.ip_address && !x.no_ip && !x.mgmt_ip_address && !x.wifi_ip_address && !x.serial_number" class="iar-none">{{ L('No IP', 'Sin IP') }}</span>
          </div>
          <div v-for="grp in [['Logins', L('Logins', 'Accesos'), loginsOf(x, false), L('No login saved', 'Sin accesos guardados')], ['VPN', L('VPN client', 'Cliente VPN'), loginsOf(x, true), '—']]" :key="grp[0]" class="iar-col">
            <small class="iar-coltitle">{{ grp[1] }}{{ grp[0] === 'VPN' && grp[2].length ? ` · ${grp[2].length}` : '' }}</small>
            <div v-for="c in grp[2]" :key="c.id" class="iar-login">
              <b><i :class="`fa-solid ${grp[0] === 'VPN' ? 'fa-user' : 'fa-key'}`"></i> {{ loginName(c, x) }}</b>
              <template v-if="canPins">
                <span><small>{{ L('User', 'Usuario') }}</small><span v-if="c.username" class="iar-copy" @click="copy(c.username)">{{ c.username }}</span><span v-else class="iar-none">—</span></span>
                <span><small>{{ L('Password', 'Contraseña') }}</small>
                  <span v-if="!c.has_password" class="iar-none">—</span>
                  <span v-else-if="shown[c.id] != null" class="iar-copy" @click="copy(shown[c.id])">{{ shown[c.id] }}</span>
                  <a v-else class="iar-reveal" @click="reveal(c)"><i class="fa-solid fa-eye"></i> {{ L('Show', 'Ver') }}</a>
                </span>
              </template>
              <span v-else class="iar-none"><i class="fa-solid fa-lock"></i> {{ L('in the vault', 'en el baúl') }}</span>
            </div>
            <span v-if="!grp[2].length" class="iar-none">{{ grp[3] }}</span>
          </div>
        </template>

        <!-- notes (every kind) -->
        <div class="iar-col">
          <small class="iar-coltitle">{{ L('Notes', 'Notas') }}</small>
          <div v-if="(x.notes || '').trim()" class="iar-notes" :class="{ open: notesOpen[x.id] }" @click="notesOpen[x.id] = !notesOpen[x.id]">{{ x.notes }}</div>
          <span v-else class="iar-none">—</span>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { reactive } from 'vue';
import { message } from 'ant-design-vue';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';

const props = defineProps({
  kind: { type: String, default: 'device' }, // device | network | phone
  title: String, icon: String, items: { type: Array, default: () => [] }, empty: String,
  canPins: Boolean, addUrl: String, addLabel: String,
});
const emit = defineEmits(['open']);
const L = useTr();
const folded = reactive({});
const notesOpen = reactive({});
const shown = reactive({});
const toggle = id => { folded[id] = !folded[id]; };

const copy = async v => { try { await navigator.clipboard.writeText(String(v)); message.success(L('Copied', 'Copiado')); } catch { /* no clipboard */ } };
const det = x => { if (x._det) return x._det; let o = {}; try { o = typeof x.details === 'string' ? JSON.parse(x.details || '{}') || {} : (x.details || {}); } catch { o = {}; } x._det = o; return o; };
const make = x => [x.manufacturer, x.model].filter(Boolean).join(' ');
const who = x => x.employee || x.assigned_note;
const medium = x => [x.is_wired ? L('Wired', 'Cableada') : null, x.is_wifi ? 'Wi-Fi' : null].filter(Boolean).join(' + ');
const mask = c => { const n = Number(c); if (!(n >= 0 && n <= 32)) return '—'; const m = n ? (0xFFFFFFFF << (32 - n)) >>> 0 : 0; return [24, 16, 8, 0].map(s => (m >>> s) & 255).join('.'); };
const ssids = x => [['2.4 GHz', x.wifi24_ssid, x.wifi24_enabled], ['5 GHz', x.wifi5_ssid, x.wifi5_enabled], ['6 GHz', x.wifi6_ssid, x.wifi6_enabled]]
  .filter(b => b[1] && b[2] !== 0 && b[2] !== false);
const internet = x => ({ none: L('No internet', 'Sin internet'), one: `${L('Via', 'Por')} ${x.isp_name || L('one ISP line', 'una línea ISP')}`, all: L("All the firewall's ISP lines", 'Todas las líneas ISP del firewall') })[x.isp_mode] || x.isp_name || null;
const lineFields = x => { const p = det(x); return [[L('Phone #', 'Teléfono'), p.phone_number], [L('Extension', 'Anexo'), p.extension], [L('Carrier', 'Operador'), p.carrier], ['IMEI', p.imei], [L('Storage', 'Almacenamiento'), p.storage]].filter(f => f[1]); };
const loginsOf = (x, vpn) => (x.logins || []).filter(c => (c.category === 'VPN client') === vpn);
// "FW-01 — Admin" -> "Admin", "VPN client — jdoe" -> "jdoe" (as HTD-IT)
const loginName = (c, x) => {
  let n = String(c.name || '');
  if (n.startsWith(`${x.asset_tag} —`)) n = n.slice(x.asset_tag.length + 2).trim();
  n = n.replace(/^VPN client\s*[—–-]\s*/i, '').replace(new RegExp(`\\s*\\(${x.asset_tag.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\)\\s*$`, 'i'), '').trim();
  return n || c.category || 'Login';
};
// The password comes from the vault on demand (logged there as "Revealed").
async function reveal(c) {
  try { const r = await http.post(`itadmin/vault/${c.id}/reveal`); shown[c.id] = r?.password ?? ''; } catch (e) { message.error(e?.data?.message || e.message); }
}
</script>

<style scoped>
.iar { margin-top: 12px; }
.iar-subh { display: flex; align-items: center; gap: 6px; margin: 0 0 4px; font-size: 13px; font-weight: 700; color: #323130; }
.iar-subh i { color: var(--s, #0078d4); } .iar-subh small { color: #8a8886; font-weight: 600; }
.iar-add { margin-left: auto; border: 1px solid #107c10; color: #107c10; background: #fff; border-radius: 4px; padding: 0 8px; font-size: 11.5px; cursor: pointer; }
.iar-row { padding: 8px 0; border-bottom: 3px solid color-mix(in srgb, var(--s, #0078d4) 35%, transparent); }
.iar-row:last-child { border-bottom: 0; }
.iar-head { display: flex; align-items: center; gap: 8px; margin-bottom: 4px; font-size: 14px; cursor: pointer; white-space: nowrap; overflow: hidden; }
.iar-head > small { font-size: 11.5px; color: #605e5c; }
.iar-caret { font-size: 10px; color: #8a8886; transition: transform .15s; } .iar-caret.open { transform: rotate(90deg); }
.iar-link { color: #0078d4; font-weight: 700; cursor: pointer; } .iar-link:hover { text-decoration: underline; }
.iar-chip { padding: 0 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background: color-mix(in srgb, #64748b 14%, transparent); color: #475569; }
.iar-chip.is-dev { background: color-mix(in srgb, #ca5010 14%, transparent); color: #a4262c; }
.iar-chip.is-svc { background: color-mix(in srgb, #0078d4 14%, transparent); color: #005a9e; }
.iar-peek { display: inline-flex; gap: 12px; margin-left: 6px; font-size: 12.5px; color: #323130; }
.iar-peek i { color: #8a8886; margin-right: 3px; }
.iar-btn { margin-left: auto; border: 1px solid #5c2d91; color: #5c2d91; background: #fff; border-radius: 4px; padding: 0 8px; font-size: 11.5px; cursor: pointer; }
.iar-cols { display: grid; grid-template-columns: minmax(0, .9fr) minmax(0, 1.3fr) minmax(0, 1fr) minmax(0, 1fr); gap: 4px 14px; font-size: 12.5px; padding-left: 18px; }
.iar-col { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.iar-kv { display: grid; grid-template-columns: 90px minmax(0, 1fr); gap: 6px; align-items: baseline; overflow-wrap: anywhere; }
.iar-kv > small, .iar-login small { color: #8a8886; font-size: 10.5px; }
.iar-coltitle { display: block; margin-bottom: 3px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #8a8886; }
.iar-login { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 10px; padding: 2px 0; }
.iar-login + .iar-login { border-top: 1px dashed #e1dfdd; }
.iar-login > b { flex: 1 0 100%; font-weight: 700; } .iar-login > b i { color: var(--s, #0078d4); margin-right: 3px; font-size: 11px; }
.iar-login small { margin-right: 4px; }
.iar-copy { cursor: copy; } .iar-copy:hover { background: #fff4ce; }
.iar-reveal { color: #0078d4; cursor: pointer; font-size: 12px; }
.iar-none { color: #a19f9d; font-style: italic; }
.iar-notes { white-space: pre-wrap; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; cursor: pointer; }
.iar-notes.open { display: block; }
.mono { font-family: Consolas, 'Courier New', monospace; }
@media (max-width: 900px) { .iar-cols { grid-template-columns: 1fr 1fr; } }
</style>
