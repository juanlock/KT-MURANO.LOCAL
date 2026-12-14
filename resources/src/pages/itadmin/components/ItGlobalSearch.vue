<template>
  <!-- HTD-IT's global search ("Search everything…", 2026-12-13): in the top bar on every IT Admin screen; types 2+ letters ->
       GET itadmin/search, hits grouped by kind; a hit opens its record (?linked=<id>&qv=1). ↑ ↓ Enter, Esc closes. -->
  <div ref="root" class="gs">
    <i class="fa-solid fa-magnifying-glass gs-ico" />
    <input ref="inp" v-model="q" class="gs-in" :placeholder="L('Search everything…', 'Buscar en todo…')" @focus="open = !!q"
      @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="go(flat[sel])" @keydown.esc="open = false" />
    <div v-if="open && q.length >= 2" class="gs-pop">
      <div v-if="loading && !groups.length" class="gs-empty">{{ L('Searching…', 'Buscando…') }}</div>
      <div v-else-if="!groups.length" class="gs-empty">{{ L('Nothing found', 'Sin resultados') }}</div>
      <div v-for="g in groups" :key="g.key" class="gs-grp">
        <div class="gs-gh" :style="{ color: g.color }"><i :class="g.icon" /> {{ L(...g.label) }}</div>
        <a v-for="it in g.items" :key="it.to" class="gs-it" :class="{ on: flat[sel] === it }" @mousedown.prevent="go(it)" @mouseenter="sel = flat.indexOf(it)">
          <b>{{ it.title }}</b><small v-if="it.sub">{{ it.sub }}</small>
        </a>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';

const L = useTr();
const router = useRouter();
const q = ref('');
const open = ref(false);
const loading = ref(false);
const groups = ref([]);
const sel = ref(0);
const root = ref(null);
const inp = ref(null);
const flat = computed(() => groups.value.flatMap(g => g.items));

let timer = null, seq = 0;
watch(q, v => {
  open.value = !!v;
  clearTimeout(timer);
  if (v.trim().length < 2) { groups.value = []; return; }
  timer = setTimeout(async () => {
    const my = ++seq;
    loading.value = true;
    try { const r = await http.get('itadmin/search', { q: v.trim() }); if (my === seq) { groups.value = r.groups || []; sel.value = 0; } }
    catch { if (my === seq) groups.value = []; }
    finally { if (my === seq) loading.value = false; }
  }, 250);
});

function move(d) { if (flat.value.length) sel.value = (sel.value + d + flat.value.length) % flat.value.length; }
function go(it) { if (!it) return; open.value = false; inp.value?.blur(); router.push(it.to); }
const onDoc = e => { if (root.value && !root.value.contains(e.target)) open.value = false; };
onMounted(() => document.addEventListener('mousedown', onDoc));
onBeforeUnmount(() => document.removeEventListener('mousedown', onDoc));
</script>

<style scoped>
.gs { position: relative; display: flex; align-items: center; margin-left: 14px; }
.gs-ico { position: absolute; left: 10px; color: #94a3b8; font-size: 12px; }
.gs-in { width: 240px; height: 30px; padding: 0 10px 0 30px; border: 1px solid #c9b8e8; border-radius: 8px; outline: none; font-size: 13px; background: #fff; }
.gs-in:focus { border-color: #0078d4; box-shadow: 0 0 0 2px rgba(0, 120, 212, .15); width: 320px; }
.gs-pop { position: absolute; top: 36px; left: 0; z-index: 1100; width: 420px; max-height: 70vh; overflow: auto; background: #fff;
  border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 8px 24px rgba(15, 23, 42, .18); padding: 4px 0; }
.gs-empty { padding: 12px 14px; color: #64748b; }
.gs-gh { padding: 6px 12px 2px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; }
.gs-it { display: flex; flex-direction: column; padding: 4px 12px 4px 28px; cursor: pointer; color: #1e293b; }
.gs-it small { color: #64748b; font-size: 11px; }
.gs-it.on { background: #eff6fc; }
</style>
