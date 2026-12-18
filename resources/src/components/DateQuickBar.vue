<template>
  <!-- The standard date buttons (user, 2026-12-18): [Todo · Este año · Este mes]   [Año pasado · Mes pasado · Semana pasada ·
       Ayer]  HOY  [Mañana · Sig. semana · Resto del mes]   [Rango]. Hoy in the middle and highlighted; each button tells its
       exact dates on hover; Todo warns that it may take a while. Double-click a button = the user's default (★). -->
  <!-- Anchor (★) = double-click on the button itself, with ITS preset (2026-12-18 fix: the first click starts a reload
       that disabled the buttons, and a disabled <button> swallows the second click, so nothing could be anchored).
       While the page loads the buttons only look busy (.busy): clicks are ignored, the double-click still anchors. -->
  <div class="dq" :class="{ 'is-disabled': disabled }" :title="$t('tx_Double_click_a_date_button_to_make_it_your_default_on_every__9834a')">
    <div v-for="g in groups" :key="g.key" class="dq-group" :class="`dq-${g.key}`">
      <a-tooltip v-for="p in g.items" :key="p.value" :title="hint(p.value)" :mouse-enter-delay="0.35">
        <button type="button" class="dq-btn" :class="{ on: value === p.value, today: p.value === 'today', busy: disabled }"
                :disabled="!!(blocked && blocked(p.value))" @click="!disabled && value !== p.value && emit('pick', p.value)"
                @dblclick.stop="emit('star', p.value)">
          <WarningOutlined v-if="p.value === 'all'" class="dq-warn" />
          {{ $t(p.labelKey) }}<StarFilled v-if="starred === p.value" class="dq-star" />
        </button>
      </a-tooltip>
    </div>
    <div v-if="showRange" class="dq-group dq-range">
      <a-tooltip :title="tr('Any dates: pick From and To', 'Cualquier fecha: elija Desde y Hasta')" :mouse-enter-delay="0.35">
        <button type="button" class="dq-btn" :class="{ on: rangeOn }" :disabled="disabled" @click="emit('range')">
          <CalendarOutlined /> {{ tr('Range', 'Rango') }}
        </button>
      </a-tooltip>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import 'dayjs/locale/es';
import { useUiStore } from '../stores/ui';
import { StarFilled, WarningOutlined, CalendarOutlined } from '@ant-design/icons-vue';
import { DATE_PRESETS, presetRange } from '../lib/datePresets';
import { savedDatePreset } from '../lib/datePresetDefault';
import { useTr } from '../lib/useTr';

const props = defineProps({
  value: { type: String, default: null },       // the active preset ('today'…), null = a custom range
  disabled: { type: Boolean, default: false },
  allowAll: { type: Boolean, default: true },
  blocked: { type: Function, default: null },    // a preset the page can't use (e.g. the past on a board that looks ahead)
  showRange: { type: Boolean, default: true },
  rangeOn: { type: Boolean, default: false },
});
const emit = defineEmits(['pick', 'range', 'star']);
const tr = useTr();
const starred = computed(() => savedDatePreset.value);

const groups = computed(() => ['wide', 'past', 'today', 'future'].map(key => ({
  key,
  items: DATE_PRESETS.filter(p => p.group === key && (props.allowAll || p.value !== 'all')),
})).filter(g => g.items.length));

const ui = useUiStore();
const fmt = d => d.locale(ui.locale === 'es' ? 'es' : 'en').format('ddd DD MMM YYYY');
function hint(preset) {
  if (preset === 'all') return tr('Every record, with no date limit — may take a while to load', 'Todos los registros, sin límite de fecha — puede demorar en cargar');
  const [a, b] = presetRange(preset);
  if (!a) return '';
  return a.isSame(b, 'day') ? fmt(a) : `${tr('From', 'Del')} ${fmt(a)} ${tr('to', 'al')} ${fmt(b)}`;
}
</script>

<style scoped>
.dq { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 10px; max-width: 100%; }
.dq-group { display: inline-flex; border: 1px solid #d9d9d9; border-radius: 8px; overflow: hidden; background: #fff; }
.dq-btn { border: 0; border-right: 1px solid #f0f0f0; background: transparent; padding: 3px 11px; font-size: 13px; line-height: 22px;
  color: #374151; cursor: pointer; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; }
.dq-group .dq-btn:last-child, .dq-group > :last-child .dq-btn { border-right: 0; }
.dq-btn:hover:not(:disabled):not(.on) { background: #f0f5ff; color: #1d4ed8; }
.dq-btn:disabled { color: #c0c4cc; cursor: not-allowed; }
.dq-btn.on { background: var(--ant-color-primary, #1677ff); color: #fff; }
/* Hoy: the centre of the bar, always marked */
.dq-today { border-color: var(--ant-color-primary, #1677ff); box-shadow: 0 0 0 2px color-mix(in srgb, var(--ant-color-primary, #1677ff) 18%, transparent); }
.dq-btn.today { font-weight: 700; padding: 3px 18px; text-transform: uppercase; letter-spacing: .03em; color: var(--ant-color-primary, #1677ff); }
.dq-btn.today.on { color: #fff; }
.dq-wide { background: #fafafa; }
.dq-warn { color: #d97706; font-size: 12px; }
.dq-btn.on .dq-warn { color: #fff; }
.dq-star { font-size: 10px; color: #faad14; }
.dq-range .dq-btn { color: #4b5563; }
.dq-range .dq-btn.on { color: #fff; }
.is-disabled { opacity: .7; }
.dq-btn.busy { cursor: progress; }
</style>
