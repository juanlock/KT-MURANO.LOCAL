<template>
  <!-- The Excel of a board with its options (user's rule, 2026-12-01): header, colour, cards... -- what each user picks is
       saved on their account (users.ui_preferences, key "xlsx.<board>") and used the next time. The button exports with the
       saved options; the arrow shows them. -->
  <a-dropdown-button size="small" :loading="loading" :trigger="['click']" @click="run">
    <FileExcelOutlined /> Excel
    <template #overlay>
      <div class="xo" @click.stop>
        <div class="xo-t">{{ tr('Excel options (saved for you)', 'Opciones del Excel (se guardan para usted)') }}</div>
        <a-radio-group v-if="layouts.length" v-model:value="prefs.layout" size="small" class="xo-lay" @change="save">
          <a-radio v-for="l in layouts" :key="l.value" :value="l.value">{{ l.label }}</a-radio>
        </a-radio-group>
        <template v-if="!layouts.length || prefs.layout === layouts[0].value">
          <a-checkbox v-for="o in options" :key="o.key" v-model:checked="prefs[o.key]" @change="save">{{ o.label }}</a-checkbox>
        </template>
        <a-button type="primary" size="small" block class="xo-go" :loading="loading" @click="run"><FileExcelOutlined /> {{ tr('Download Excel', 'Descargar Excel') }}</a-button>
      </div>
    </template>
  </a-dropdown-button>
</template>

<script setup>
import { reactive } from 'vue';
import { FileExcelOutlined } from '@ant-design/icons-vue';
import { useTr } from '../lib/useTr';
import { getUserPref, setUserPref } from '../lib/userPrefs';

const props = defineProps({
  board: { type: String, required: true },
  // [{key, label, default}] -- e.g. header / color / cards
  options: { type: Array, default: () => [] },
  // [{value, label}] -- other layouts (the first one is the one the options apply to)
  layouts: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
});
const emit = defineEmits(['export']);
const tr = useTr();
const saved = getUserPref(`xlsx.${props.board}`) || {};
const prefs = reactive({
  ...Object.fromEntries(props.options.map(o => [o.key, saved[o.key] ?? (o.default ?? true)])),
  ...(props.layouts.length ? { layout: saved.layout ?? props.layouts[0].value } : {}),
});
function save() { setUserPref(`xlsx.${props.board}`, { ...prefs }); }
function run() { emit('export', { ...prefs }); }
</script>

<style scoped>
.xo { background: var(--ant-color-bg-elevated, #fff); padding: 10px 12px; border-radius: 8px; box-shadow: 0 6px 16px rgba(0, 0, 0, 0.12); display: flex; flex-direction: column; gap: 6px; min-width: 230px; }
.xo-t { font-weight: 700; font-size: 12px; }
.xo-lay { display: flex; flex-direction: column; gap: 2px; margin-bottom: 2px; }
.xo :deep(.ant-checkbox-wrapper) { margin-left: 0; }
.xo-go { margin-top: 4px; }
</style>
