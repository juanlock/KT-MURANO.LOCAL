<template>
  <!-- IT Admin -> WIFI of a location, as HTD-IT (2026-12-13, tile of the location's General): every office Wi-Fi network with its
       SSID per band and password, then the vault's Wi-Fi entries of that location. Passwords only to who has the vault
       permission (vault entries logged as viewed). A click on an SSID / password copies it. -->
  <a-spin :spinning="loading">
    <div v-if="d" class="wf">
      <h2><i class="fa-solid fa-wifi"></i> WIFI <span class="wf-loc">{{ d.location.name }}</span></h2>
      <p v-if="!d.can_see" class="wf-note"><i class="fa-solid fa-lock"></i> {{ L('Passwords are shown only to who may open Passwords.', 'Las contraseñas se muestran solo a quien puede abrir Contraseñas.') }}</p>

      <h3>{{ L('Wi-Fi networks', 'Redes Wi-Fi') }} <span>({{ d.networks.reduce((s, n) => s + Math.max(1, n.bands.length), 0) }})</span></h3>
      <p v-if="!d.networks.length" class="wf-empty">{{ L('No Wi-Fi network registered for this location.', 'No hay redes Wi-Fi registradas para esta ubicación.') }}</p>
      <table v-else class="it-ptbl wf-table">
        <thead><tr><th>{{ L('Network', 'Red') }}</th><th>{{ L('Range', 'Rango') }}</th><th>{{ L('Band', 'Banda') }}</th><th>SSID</th><th>{{ L('Password', 'Contraseña') }}</th><th>{{ L('On', 'Activa') }}</th><th>{{ L('Broadcast by', 'Emitida por') }}</th></tr></thead>
        <tbody>
          <template v-for="n in d.networks" :key="n.id">
            <tr v-for="(b, i) in (n.bands.length ? n.bands : [null])" :key="n.id + '-' + i">
              <template v-if="i === 0">
                <td :rowspan="Math.max(1, n.bands.length)"><a class="wf-name" @click.prevent="frame(`/itadmin/networks?open=${n.id}`, n.name)">{{ n.name }}</a></td>
                <td :rowspan="Math.max(1, n.bands.length)" class="wf-code">{{ n.range }}</td>
              </template>
              <template v-if="b">
                <td class="wf-code">{{ b.band }}</td>
                <td><span class="wf-copy" :title="L('Copy', 'Copiar')" @click="copy(b.ssid)">{{ b.ssid }}</span></td>
                <td>
                  <span v-if="!b.has_password" class="wf-muted">—</span>
                  <span v-else-if="d.can_see" class="wf-copy wf-pw" :title="L('Copy', 'Copiar')" @click="copy(b.password)">{{ b.password }}</span>
                  <span v-else class="wf-muted">●●●●●●</span>
                </td>
                <td><span v-if="b.enabled" class="wf-on">{{ L('On', 'Sí') }}</span><span v-else class="wf-off">{{ L('Off', 'No') }}</span></td>
              </template>
              <td v-else colspan="4" class="wf-muted">{{ L('No SSID saved — add it in the network\'s Wi-Fi section.', 'Sin SSID guardado — agrégalo en la sección Wi-Fi de la red.') }}</td>
              <td v-if="i === 0" :rowspan="Math.max(1, n.bands.length)">{{ n.broadcast_by || '—' }}</td>
            </tr>
          </template>
        </tbody>
      </table>

      <h3>{{ L('Wi-Fi in Passwords', 'Wi-Fi en Contraseñas') }} <span>({{ d.vault.length }})</span></h3>
      <p v-if="!d.vault.length" class="wf-empty">{{ L('No Wi-Fi entry in Passwords for this location.', 'No hay entradas Wi-Fi en Contraseñas para esta ubicación.') }}</p>
      <table v-else class="it-ptbl wf-table">
        <thead><tr><th>{{ L('Name', 'Nombre') }}</th><th>{{ L('SSID / user', 'SSID / usuario') }}</th><th>{{ L('Password', 'Contraseña') }}</th><th>{{ L('Notes', 'Notas') }}</th></tr></thead>
        <tbody>
          <tr v-for="c in d.vault" :key="c.id">
            <td><a v-if="d.can_see" class="wf-name" @click.prevent="frame(`/itadmin/passwords?open=${c.id}`, c.name, true)">{{ c.name }}</a><template v-else>{{ c.name }}</template></td>
            <td><span v-if="c.username" class="wf-copy" :title="L('Copy', 'Copiar')" @click="copy(c.username)">{{ c.username }}</span><span v-else class="wf-muted">—</span></td>
            <td>
              <span v-if="!c.has_password" class="wf-muted">—</span>
              <span v-else-if="d.can_see" class="wf-copy wf-pw" :title="L('Copy', 'Copiar')" @click="copy(c.password)">{{ c.password }}</span>
              <span v-else class="wf-muted">●●●●●●</span>
            </td>
            <td class="wf-notes">{{ c.notes }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <a-empty v-else-if="!loading && !locationId" :description="L('Pick a location.', 'Elige una ubicación.')" />
  </a-spin>
</template>

<script setup>
import './itLook.css';
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { useBarTitle } from '../../composables/useBarTitle';
import { useTr } from '../../lib/useTr';
import { openFrame } from './components/frameModal';

const L = useTr();
const route = useRoute();
const d = ref(null);
const loading = ref(false);
const locationId = computed(() => Number(route.query.location_id) || null);
useBarTitle(() => (d.value ? `WIFI — ${d.value.location.name}` : 'WIFI'));
const frame = (url, title, form = false) => openFrame(url, { title, form, onSaved: load });
function copy(v) { if (!v) return; navigator.clipboard?.writeText(String(v)); message.success(L('Copied', 'Copiado')); }
async function load() {
  if (!locationId.value) { d.value = null; return; }
  loading.value = true;
  try { d.value = await http.get(`itadmin/locations/${locationId.value}/wifi`); } catch (e) { message.error(e?.data?.message || e.message); } finally { loading.value = false; }
}
watch(locationId, load);
onMounted(load);
</script>

<style scoped>
.wf { padding: 10px 12px; }
.wf h2 { font-size: 16px; font-weight: 700; color: #0063b1; margin: 0 0 8px; display: flex; align-items: center; gap: 8px; }
.wf-loc { font-size: 12px; padding: 1px 10px; border-radius: 999px; background: rgba(0,99,177,.14); color: #0063b1; }
.wf h3 { font-size: 13px; font-weight: 700; margin: 12px 0 6px; }
.wf h3 span { color: #6b7280; font-weight: 400; }
.wf-note { color: #6b7280; font-size: 12.5px; }
.wf-empty { color: #6b7280; }
.wf-table { width: 100%; border-collapse: separate; border-spacing: 0; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; font-size: 12.5px; }
.wf-table th { background: rgba(3,131,135,.14); color: #038387; text-align: left; padding: 5px 8px; font-weight: 700; }
.wf-table td { padding: 4px 8px; border-top: 1px solid #e5e7eb; vertical-align: top; overflow-wrap: anywhere; }
.wf-table tbody tr:hover td { background: rgba(3,131,135,.06); }
.wf-name { color: #0078d4; font-weight: 700; cursor: pointer; }
.wf-code { white-space: nowrap; font-variant-numeric: tabular-nums; }
.wf-copy { cursor: copy; border-bottom: 1px dashed rgba(0,120,212,.4); }
.wf-pw { font-family: Consolas, monospace; color: #5c2d91; font-weight: 600; }
.wf-muted { color: #6b7280; }
.wf-on { color: #107c10; font-weight: 700; }
.wf-off { color: #a4262c; font-weight: 700; }
.wf-notes { color: #4b5563; }
</style>
