<template>
  <!-- Jarvis's answers as they come (user, 2026-12-01: "en una pantalla aparte... todas las respuestas a medida que
       trabajamos, sin el ruido"): the day's requests and the closing message word for word, newest first, refreshed by
       itself every 15 s. kt_logs/feed. -->
  <div class="feed">
    <div class="f-bar">
      <b class="f-t">{{ tx('Jarvis answers', 'Respuestas de Jarvis') }}</b>
      <a-date-picker v-model:value="day" value-format="YYYY-MM-DD" size="small" :allow-clear="false" />
      <a-select v-model:value="location" size="small" allow-clear style="width: 150px" :placeholder="tx('Every PC', 'Todas las PC')"
        :options="(data.locations || []).map(v => ({ value: v, label: v }))" />
      <span class="muted">{{ (data.logs || []).length }} {{ tx('requests', 'pedidos') }} · {{ tx('updated', 'actualizado') }} {{ lastAt }}</span>
      <a-switch v-model:checked="auto" size="small" /> <span class="muted">{{ tx('live', 'en vivo') }}</span>
    </div>
    <div>
      <div v-if="loading && !(data.logs || []).length" class="muted">{{ tx('Loading…', 'Cargando…') }}</div>
      <div v-for="l in data.logs || []" :key="l.id" class="f-item" :class="{ fresh: fresh.has(l.id) }">
        <div class="f-h">#{{ l.id }} · {{ time(l.created_at) }} · {{ l.location }}<span v-if="l.category"> · {{ l.category }}</span></div>
        <div class="f-req"><b>{{ tx('You asked', 'Pediste') }}:</b> {{ l.request_user }}</div>
        <!-- eslint-disable-next-line vue/no-v-html -- escaped + DOMPurify (lib/markdown) -->
        <div class="md" v-html="markdown(l.done || '')"></div>
      </div>
      <a-empty v-if="!loading && !(data.logs || []).length" :description="tx('Nothing that day', 'Nada ese día')" />
    </div>
  </div>
</template>

<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue';
import dayjs from 'dayjs';
import { markdown } from '../../lib/markdown';
import { useUiStore } from '../../stores/ui';
import http from '../../lib/http';

const ui = useUiStore();
const tx = (en, es) => (ui.locale === 'es' ? es : en);
const day = ref(dayjs().format('YYYY-MM-DD'));
const location = ref(undefined);
const auto = ref(true);
const loading = ref(false);
const data = ref({});
const lastAt = ref('');
const fresh = ref(new Set());
const time = v => (v ? dayjs(v).format('hh:mm A') : '');

async function load() {
  loading.value = true;
  try {
    const before = new Set((data.value.logs || []).map(l => l.id));
    data.value = await http.get('kt_logs/feed', { date: day.value, location: location.value || '' });
    fresh.value = before.size ? new Set((data.value.logs || []).filter(l => !before.has(l.id)).map(l => l.id)) : new Set();
    lastAt.value = dayjs().format('hh:mm:ss A');
  } finally { loading.value = false; }
}
watch([day, location], () => { data.value = {}; load(); });
let timer = null;
onMounted(() => { load(); timer = setInterval(() => { if (auto.value && !document.hidden) load(); }, 15000); });
onBeforeUnmount(() => clearInterval(timer));
</script>

<style scoped>
.feed { max-width: 980px; margin: 0 auto; }
.f-bar { position: sticky; top: 0; z-index: 2; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; padding: 8px 0; background: var(--ant-color-bg-layout, #f5f6f8); }
.f-t { font-size: 16px; }
.muted { opacity: 0.65; font-size: 12px; }
.f-item { background: var(--ant-color-bg-container, #fff); border: 1px solid rgba(128, 128, 128, 0.2); border-radius: 10px; padding: 12px 16px; margin-bottom: 12px; }
.f-item.fresh { border-color: #52c41a; box-shadow: 0 0 0 2px rgba(82, 196, 26, 0.2); }
.f-h { font-size: 12px; font-weight: 700; color: #1677ff; margin-bottom: 4px; }
.f-req { font-size: 12.5px; opacity: 0.8; margin-bottom: 8px; padding: 6px 10px; border-left: 3px solid #d9d9d9; background: rgba(128, 128, 128, 0.06); white-space: pre-wrap; max-height: 120px; overflow: auto; }
.md { font-size: 14px; line-height: 1.6; }
.md :deep(p) { margin: 0 0 10px; }
.md :deep(ul), .md :deep(ol) { margin: 0 0 10px; padding-left: 22px; }
.md :deep(li) { margin: 2px 0; }
.md :deep(code) { font-size: 12px; padding: 1px 5px; border-radius: 4px; background: rgba(128, 128, 128, 0.15); }
.md :deep(.md-table) { border-collapse: collapse; width: 100%; margin: 6px 0 10px; font-size: 12.5px; }
.md :deep(.md-table th), .md :deep(.md-table td) { border: 1px solid rgba(128, 128, 128, 0.3); padding: 4px 8px; text-align: left; vertical-align: top; }
.md :deep(.md-table th) { background: rgba(128, 128, 128, 0.1); font-weight: 600; }
.md :deep(.md-h) { margin: 10px 0 4px; font-size: 14px; font-weight: 700; }
.md :deep(hr) { border: 0; border-top: 1px solid rgba(128, 128, 128, 0.3); margin: 10px 0; }
</style>
