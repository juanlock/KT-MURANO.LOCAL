<template>
  <!-- HTD-IT's frame modal (2026-12-12): one per stacked frame, z-index above Ant's modals. -->
  <div v-for="(f, i) in frameState.stack" :key="f.id" class="itf-backdrop" :style="{ zIndex: 1100 + i * 2 }" @mousedown.self="closeOrBack(f)">
    <div class="itf-box" :class="{ 'is-full': full }">
      <div class="itf-head">
        <span class="itf-title">{{ f.title }}</span>
        <span class="itf-sp" />
        <button class="itf-btn" :title="full ? tr('Normal size', 'Tamaño normal') : tr('Full screen', 'Pantalla completa')" @click="toggleFull">⤢</button>
        <button class="itf-btn" :title="tr('Close', 'Cerrar')" @click="closeOrBack(f)">✕</button>
      </div>
      <iframe :ref="el => (frames[f.id] = el)" class="itf-frame" :src="f.url" @load="onLoad(f)" />
    </div>
  </div>
</template>

<script setup>
/** Mounted once in AdminLayout (top window only, never inside an embed). See frameModal.js for the rules. */
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { closeFrame, frameState } from './frameModal';
import { useTr } from '../../../lib/useTr';

const tr = useTr();
const frames = {};
const full = ref(localStorage.getItem('itFrameFull') === '1');
const toggleFull = () => { full.value = !full.value; localStorage.setItem('itFrameFull', full.value ? '1' : '0'); };

function currentPath(f) {
  try { const l = frames[f.id]?.contentWindow?.location; return l ? l.pathname + l.search : f.url; } catch (e) { return f.url; }
}
function onLoad(f) {
  const now = currentPath(f);
  // A /create page that lands on the record's edit page = saved; a form whose frame leaves its path = done.
  const firstPath = f.first.split('?')[0];
  if (f.form && now.split('?')[0] !== firstPath) { f.saved = true; closeFrame(); return; }
  f.url = now;
  // Esc inside the frame closes it too.
  try { frames[f.id].contentWindow.addEventListener('keydown', e => { if (e.key === 'Escape') closeOrBack(f); }); } catch (e) { /* noop */ }
}
function closeOrBack(f) {
  const now = currentPath(f);
  if (!f.form && now.split('?')[0] !== f.first.split('?')[0]) {
    try { frames[f.id].contentWindow.location.replace(f.first); return; } catch (e) { /* fall through */ }
  }
  closeFrame();
}
function onKey(e) {
  if (e.key === 'Escape' && frameState.stack.length) closeOrBack(frameState.stack[frameState.stack.length - 1]);
}
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<style scoped>
.itf-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, .45); display: flex; align-items: center; justify-content: center; }
.itf-box { width: min(1280px, 94vw); height: 90vh; background: #fff; border-radius: 8px; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 12px 40px rgba(0, 0, 0, .3); }
.itf-box.is-full { width: 100vw; height: 100vh; border-radius: 0; }
.itf-head { display: flex; align-items: center; gap: 6px; padding: 6px 10px; border-bottom: 1px solid #e5e7eb; background: #f8fafc; }
.itf-title { font-weight: 600; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.itf-sp { flex: 1; }
.itf-btn { border: 0; background: transparent; font-size: 16px; line-height: 1; padding: 4px 8px; border-radius: 4px; cursor: pointer; color: #334155; }
.itf-btn:hover { background: #e2e8f0; }
.itf-frame { flex: 1; width: 100%; border: 0; }
</style>
