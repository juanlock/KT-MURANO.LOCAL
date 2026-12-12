<template>
  <!-- HTD-IT's folder tabs (2026-12-12, `components/tabs.blade.php` + the FOLDER TABS block of htd-table.css):
       the band is the open tab's colour at 10 %, the open tab is white framed in its colour and joins its framed
       content; sub-tabs are smaller, text only, unframed; no count after the name (it goes in the tooltip). -->
  <div class="itt" :class="{ 'itt--sub': sub }" :style="{ '--cur': curColor }">
    <div class="itt-band">
      <template v-for="tab in visibleTabs" :key="tab.key">
        <button
          type="button"
          class="itt-tab"
          :class="{ 'is-open': tab.key === current, 'is-reveal': tab.reveal }"
          :style="{ '--c': tab.color || defaultColor }"
          :title="tab.title || (tab.badge != null ? `${tab.label} (${tab.badge})` : tab.label)"
          @click="select(tab.key)"
        >
          <i v-if="tab.icon && !sub" :class="tab.icon" class="itt-ic" />
          <span>{{ tab.label }}</span>
        </button>
      </template>
    </div>
    <div class="itt-body">
      <slot :name="current" :tab="currentTab" />
      <slot :current="current" />
    </div>
  </div>
</template>

<script setup>
import '@fortawesome/fontawesome-free/css/all.min.css';
/**
 * <ItTabs id="ls" :tabs="[{ key, label, icon, color, badge, title, hidden, reveal }]" v-model="tab" sub>
 *   <template #general>...</template>
 * </ItTabs>
 * The open tab is kept in the URL hash `#{id}={key}` (several tab sets share the hash) and in v-model.
 * Emits `shown` (HTD-IT's `htd:tab-shown`).
 */
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps({
  id: { type: String, required: true },
  tabs: { type: Array, required: true },
  modelValue: { type: String, default: '' },
  sub: { type: Boolean, default: false },
  start: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue', 'shown']);
const defaultColor = '#0078d4';

const visibleTabs = computed(() => props.tabs.filter(t => !t.hidden));

function fromHash() {
  const parts = (window.location.hash || '').replace(/^#/, '').split('&');
  const hit = parts.find(p => p.startsWith(props.id + '='));
  return hit ? decodeURIComponent(hit.split('=')[1]) : '';
}
function toHash(key) {
  const parts = (window.location.hash || '').replace(/^#/, '').split('&').filter(p => p && !p.startsWith(props.id + '='));
  parts.push(`${props.id}=${encodeURIComponent(key)}`);
  history.replaceState(history.state, '', `${window.location.pathname}${window.location.search}#${parts.join('&')}`);
}

const current = ref('');
function valid(k) { return visibleTabs.value.some(t => t.key === k); }
function select(key) {
  if (!valid(key)) return;
  current.value = key;
  toHash(key);
  emit('update:modelValue', key);
  emit('shown', key);
}
onMounted(() => {
  const k = [props.modelValue, fromHash(), props.start].find(valid) || visibleTabs.value[0]?.key || '';
  current.value = k;
  if (k) emit('shown', k);
});
watch(() => props.modelValue, v => { if (v && v !== current.value && valid(v)) current.value = v; });
watch(visibleTabs, () => { if (!valid(current.value)) select(visibleTabs.value[0]?.key); });

const currentTab = computed(() => visibleTabs.value.find(t => t.key === current.value));
const curColor = computed(() => currentTab.value?.color || defaultColor);
defineExpose({ select, current });
</script>

<style scoped>
.itt-band {
  display: flex; flex-wrap: wrap; gap: 2px; align-items: flex-end;
  padding: 4px 6px 0; background: color-mix(in srgb, var(--cur) 10%, transparent); border-radius: 6px 6px 0 0;
}
.itt-tab {
  display: inline-flex; align-items: center; gap: 6px; white-space: nowrap;
  padding: 6px 12px; border: 1px solid transparent; border-bottom: 0; border-radius: 6px 6px 0 0;
  background: transparent; color: #334155; font-size: 13px; cursor: pointer; position: relative; top: 1px;
}
.itt-tab:hover { color: var(--c); }
.itt-tab.is-open { background: #fff; color: var(--c); font-weight: 600; border-color: var(--c); z-index: 1; }
.itt-tab.is-reveal { color: #64748b; font-style: italic; }
.itt-ic { font-size: 13px; }
.itt-body { border: 1px solid var(--cur); border-radius: 0 0 6px 6px; padding: 12px; background: #fff; }

/* Sub-tabs: smaller, text only, unframed content. */
.itt--sub .itt-band { background: transparent; padding: 0 0 0 2px; border-bottom: 1px solid #e5e7eb; }
.itt--sub .itt-tab { padding: 4px 10px; font-size: 12px; top: 0; border: 0; border-bottom: 2px solid transparent; border-radius: 0; }
.itt--sub .itt-tab.is-open { background: transparent; border-bottom-color: var(--c); }
.itt--sub .itt-body { border: 0; padding: 10px 0 0; }
</style>
