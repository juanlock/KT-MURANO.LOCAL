<template>
  <!-- IT Admin -> Scan a whole location, as HTD-IT's network-scans/location (2026-12-13): the command is ready on arrival (cmd,
       not PowerShell) and uploads by itself; the status is checked every 4 s and a beep + "Scan finished" tell when the result
       arrives. Below: the automatic scan of an office PC on the day / time picked (runs as SYSTEM, works offline). -->
  <a-spin :spinning="loading">
    <div v-if="info" class="lsc">
      <h2><i class="fa-solid fa-satellite-dish"></i> {{ L('Scan', 'Escanear') }} {{ info.location?.name }}
        <span class="lsc-nav"><router-link :to="`/itadmin/scans?location_id=${id}&all=1`">{{ L('Scan imports of this location', 'Escaneos importados de esta ubicación') }}</router-link></span></h2>
      <p class="lsc-nets">
        <span v-for="n in info.networks" :key="n.id">{{ n.name }} <small>{{ n.cidr }}</small></span>
        <em v-if="!info.networks.length">{{ L('This location has no network registered yet: the scan creates the ones of the PC\'s cards (inactive, with an alert).', 'Esta ubicación aún no tiene redes: el escaneo crea las de las tarjetas de la PC (inactivas, con alerta).') }}</em>
      </p>

      <section v-if="can.scan" class="lsc-box" style="--k: #107c10">
        <h3>1 · {{ L('Paste this in a Windows', 'Pega esto en una ventana') }} <strong>cmd</strong> {{ L('window (NOT PowerShell) on a PC of this office and press Enter', 'de Windows (NO PowerShell) en una PC de esta oficina y presiona Enter') }}
          <small>{{ L('Start → type cmd → Enter', 'Inicio → escribe cmd → Enter') }}</small></h3>
        <code>{{ command || L('Preparing…', 'Preparando…') }}</code>
        <button type="button" class="lsc-btn" :disabled="!command" @click="copy(command)"><i class="fa-regular fa-copy"></i> {{ L('Copy', 'Copiar') }}</button>
        <p class="lsc-hint">{{ L(
          'Nothing else to do: a window scans the networks of every card of this PC (LAN, Wi-Fi, VPN), reads its public IP and its route to the server, saves it in C:\\MURANO-SCAN (date-location-PC.scan), uploads it by itself — together with any scan kept there from days the server could not be reached — and closes. A network of another location, or one not registered, is ALERTED in the result.',
          'Nada más que hacer: una ventana escanea las redes de cada tarjeta de esta PC (LAN, Wi-Fi, VPN), lee su IP pública y su ruta al servidor, lo guarda en C:\\MURANO-SCAN (fecha-ubicación-PC.scan), lo sube sola — junto con los escaneos guardados ahí de días en que no se llegó al servidor — y se cierra. Una red de otra ubicación, o no registrada, sale con ALERTA en el resultado.') }}</p>
      </section>
      <section v-if="can.scan" class="lsc-box lsc-status" :class="{ 'is-busy': state === 'busy', 'is-done': state === 'done' }" style="--k: #0078d4">
        <h3>2 · {{ L('Status', 'Estado') }}</h3>
        <p class="lsc-state">
          <template v-if="state === 'done'"><i class="fa-solid fa-circle-check"></i> {{ result }}</template>
          <template v-else-if="state === 'expired'"><i class="fa-solid fa-hourglass-end"></i> {{ L('This command expired: reload the page for a new one.', 'Este comando venció: recarga la página para uno nuevo.') }}</template>
          <template v-else><i class="fa-regular fa-clock"></i> {{ L('Waiting for the command to be pasted in cmd (not PowerShell — it gives an error there)…', 'Esperando que el comando se pegue en cmd (no PowerShell — ahí da error)…') }}</template>
        </p>
      </section>

      <section class="lsc-box" style="--k: #8764b8">
        <h3>{{ L('Automatic scan', 'Escaneo automático') }} <small>{{ L('an office PC scans and uploads by itself on the day and time you pick — runs as a service (SYSTEM): no one signs in, a locked screen does not stop it', 'una PC de la oficina escanea y sube sola el día y la hora que elijas — corre como servicio (SYSTEM): nadie inicia sesión, la pantalla bloqueada no la detiene') }}</small></h3>
        <p v-if="info.agent" class="lsc-agent"><span class="lsc-pill">{{ L('On', 'Activo') }}</span>
          <strong>{{ info.agent.label }}</strong>{{ info.agent.computer ? ' · ' + info.agent.computer : '' }} ·
          {{ L('last run', 'última corrida') }} {{ info.agent.last_seen_at ? dateTime(info.agent.last_seen_at) : L('not yet', 'aún no') }}
          <template v-if="info.agent.last_result"> · {{ info.agent.last_result }}</template></p>
        <p v-else class="lsc-agent"><span class="lsc-pill is-off">{{ L('Off', 'Apagado') }}</span> {{ L('Not installed on any PC of this location.', 'No está instalado en ninguna PC de esta ubicación.') }}</p>
        <div v-if="agentCommand">
          <p class="lsc-hint">{{ L(
            'On the PC that will scan (it must be on at that time — signed in and locked is fine): open cmd as administrator, paste this and press Enter. It installs the task as SYSTEM and runs it once now. No server, no problem: it scans anyway, keeps the file in C:\\MURANO-SCAN\\pending and uploads every kept file on the next run that reaches the server.',
            'En la PC que escaneará (debe estar encendida a esa hora — con sesión bloqueada está bien): abre cmd como administrador, pega esto y presiona Enter. Instala la tarea como SYSTEM y la corre una vez ahora. Sin servidor no hay problema: escanea igual, guarda el archivo en C:\\MURANO-SCAN\\pending y sube todos los guardados en la siguiente corrida que llegue al servidor.') }}</p>
          <code>{{ agentCommand }}</code>
          <button type="button" class="lsc-btn" @click="copy(agentCommand)"><i class="fa-regular fa-copy"></i> {{ L('Copy', 'Copiar') }}</button>
        </div>
        <p v-if="can.scan" class="lsc-when">
          <label>{{ L('Day', 'Día') }}
            <select v-model="day"><option v-for="d in DAYS" :key="d[0]" :value="d[0]">{{ d[1] }}</option></select></label>
          <label>{{ L('Time', 'Hora') }} <input v-model="time" type="time" step="900" /></label>
          <button type="button" class="lsc-btn" style="--k: #8764b8" @click="installAgent"><i class="fa-solid fa-calendar-week"></i>
            {{ info.agent ? L('Change day / time or install on another PC', 'Cambiar día / hora o instalar en otra PC') : L('Set up the automatic scan', 'Configurar el escaneo automático') }}</button>
          <a-popconfirm v-if="info.agent" :title="L('Stop the automatic scan? The PC\'s task stops uploading.', '¿Detener el escaneo automático? La tarea de la PC deja de subir.')" @confirm="revokeAgent">
            <button type="button" class="lsc-btn is-red"><i class="fa-solid fa-ban"></i> {{ L('Stop it', 'Detenerlo') }}</button>
          </a-popconfirm>
        </p>
        <p class="lsc-hint">{{ L('To remove the task from that PC: schtasks /delete /tn ITAdmin-Network-Scan /f', 'Para quitar la tarea de esa PC: schtasks /delete /tn ITAdmin-Network-Scan /f') }}</p>
      </section>
    </div>
    <div v-if="doneBox" class="lsc-done">
      <div>
        <i class="fa-solid fa-circle-check"></i>
        <h3>{{ L('Scan finished', 'Escaneo terminado') }}</h3>
        <p :class="{ 'is-alert': /ALERT/.test(result) }">{{ result }}</p>
        <button type="button" class="lsc-btn" @click="doneBox = false">OK</button>
        <router-link class="lsc-btn" style="--k: #0078d4; margin-left: 6px" :to="`/itadmin/scans?location_id=${id}`">{{ L('Review', 'Revisar') }}</router-link>
      </div>
    </div>
  </a-spin>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { message } from 'ant-design-vue';
import http from '../../lib/http';
import { useBarTitle } from '../../composables/useBarTitle';
import { useFormat } from '../../composables/useFormat';
import { useTr } from '../../lib/useTr';

const L = useTr();
const route = useRoute();
const { dateTime } = useFormat();
const id = computed(() => Number(route.params.id));
const info = ref(null);
const can = ref({});
const loading = ref(false);
const command = ref('');
const scanId = ref(null);
const state = ref('waiting');
const result = ref('');
const doneBox = ref(false);
const agentCommand = ref('');
const day = ref('Monday');
const time = ref('02:00');
useBarTitle(() => `${L('Scan', 'Escanear')} ${info.value?.location?.name || ''}`);
const DAYS = [['Daily', L('Every day', 'Todos los días')], ['Monday', L('Monday', 'Lunes')], ['Tuesday', L('Tuesday', 'Martes')], ['Wednesday', L('Wednesday', 'Miércoles')],
  ['Thursday', L('Thursday', 'Jueves')], ['Friday', L('Friday', 'Viernes')], ['Saturday', L('Saturday', 'Sábado')], ['Sunday', L('Sunday', 'Domingo')]];
const errorOf = e => { const errs = e?.data?.errors; return (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message; };
function copy(t) { navigator.clipboard?.writeText(t); message.success(L('Copied', 'Copiado')); }

// A short beep when the result arrives (the person is at the other PC).
function beep() {
  try {
    const a = new (window.AudioContext || window.webkitAudioContext)();
    [0, 0.25].forEach(t => { const o = a.createOscillator(); const g = a.createGain(); o.frequency.value = 880; o.connect(g); g.connect(a.destination); g.gain.value = 0.15; o.start(a.currentTime + t); o.stop(a.currentTime + t + 0.15); });
  } catch (e) { /* no sound */ }
}
let poll = null;
async function check() {
  try {
    const s = await http.get(`itadmin/location-scans/${scanId.value}/status`);
    if (s.status === 'received') { state.value = 'done'; result.value = s.result || ''; doneBox.value = true; clearInterval(poll); beep(); }
    else if (s.expired) { state.value = 'expired'; clearInterval(poll); }
  } catch (e) { /* keeps trying */ }
}
async function loadInfo() {
  const r = await http.get(`itadmin/locations/${id.value}/scan`);
  info.value = r;
  if (r.agent) { day.value = r.agent.day; time.value = r.agent.time; agentCommand.value = r.agent.command || ''; }
}
async function installAgent() {
  try { const r = await http.post(`itadmin/locations/${id.value}/agent`, { day: day.value, time: time.value }); message.success(L(`Automatic scan ready (${r.label}): paste the command in cmd opened as administrator.`, `Escaneo automático listo (${r.label}): pega el comando en cmd abierto como administrador.`)); await loadInfo(); agentCommand.value = r.command; } catch (e) { message.error(errorOf(e)); }
}
async function revokeAgent() {
  try { await http.post(`itadmin/locations/${id.value}/agent-revoke`); agentCommand.value = ''; await loadInfo(); } catch (e) { message.error(errorOf(e)); }
}
onMounted(async () => {
  loading.value = true;
  try {
    can.value = (await http.get('itadmin/options')).can || {};
    await loadInfo();
    if (can.value.scan) {
      const r = await http.post(`itadmin/locations/${id.value}/scan`);
      command.value = r.command; scanId.value = r.id;
      poll = setInterval(check, 4000);
    }
  } catch (e) { message.error(errorOf(e)); } finally { loading.value = false; }
});
onUnmounted(() => clearInterval(poll));
</script>

<style scoped>
.lsc { max-width: 920px; padding: 10px; font-size: 13px; }
.lsc h2 { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px; margin: 0 0 6px; font-size: 17px; font-weight: 800; }
.lsc h2 i { color: #5c2d91; }
.lsc-nav { margin-left: auto; }
.lsc-nav a { padding: 3px 12px; border: 1px solid #0078d4; border-radius: 6px; background: #dbeafe; color: #0078d4; font-size: 12px; font-weight: 700; }
.lsc-nets { display: flex; flex-wrap: wrap; gap: 4px; margin: 0 0 10px; }
.lsc-nets span { padding: 1px 9px; border-radius: 999px; background: rgba(92,45,145,.12); color: #4338ca; font-size: 11.5px; font-weight: 700; }
.lsc-nets small { font-weight: 500; color: #6b7280; }
.lsc-box { margin-bottom: 10px; padding: 10px 12px; border: 1px solid #e5e7eb; border-left: 3px solid var(--k); border-radius: 8px; }
.lsc-box h3 { margin: 0 0 6px; font-size: 13.5px; font-weight: 800; color: var(--k); }
.lsc-box h3 small { display: block; font-size: 11.5px; font-weight: 500; color: #6b7280; }
.lsc-box p { margin: 4px 0; }
.lsc code { display: block; max-height: 120px; overflow: auto; padding: 6px 8px; border-radius: 6px; background: rgba(71,85,105,.12); font-size: 11.5px; overflow-wrap: anywhere; }
.lsc-btn { --k: #5c2d91; display: inline-block; margin-top: 5px; padding: 3px 12px; border: 1px solid var(--k); border-radius: 6px; background: color-mix(in srgb, var(--k) 12%, #fff); color: var(--k); font-size: 12px; font-weight: 700; cursor: pointer; }
.lsc-btn.is-red { --k: #d13438; }
.lsc-btn:disabled { opacity: .5; cursor: default; }
.lsc-when { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; }
.lsc-when label { display: inline-flex; align-items: center; gap: 5px; margin: 0; font-size: 12px; font-weight: 700; color: #5c2d91; }
.lsc-when select, .lsc-when input { padding: 2px 6px; border: 1px solid #c4b5fd; border-radius: 6px; background: #fff; font-size: 12px; }
.lsc-hint { font-size: 12px; color: #6b7280; }
.lsc-state { font-size: 14px; font-weight: 700; }
.lsc-status.is-busy { --k: #ca5010 !important; }
.lsc-status.is-done { --k: #107c10 !important; }
.lsc-pill { padding: 0 8px; border-radius: 999px; background: #d1fae5; color: #047857; font-size: 11px; font-weight: 800; }
.lsc-pill.is-off { background: #f1f5f9; color: #475569; }
.lsc-done { position: fixed; inset: 0; z-index: 1200; display: flex; align-items: center; justify-content: center; background: rgba(15,23,42,.45); }
.lsc-done > div { max-width: 460px; padding: 22px 26px; border-radius: 12px; background: #fff; text-align: center; box-shadow: 0 20px 50px rgba(0,0,0,.3); }
.lsc-done i { font-size: 40px; color: #107c10; }
.lsc-done h3 { margin: 8px 0 4px; font-size: 18px; font-weight: 800; }
.lsc-done p { max-height: 40vh; overflow: auto; overflow-wrap: anywhere; text-align: left; font-size: 12.5px; }
.lsc-done p.is-alert { color: #a4262c; }
</style>
