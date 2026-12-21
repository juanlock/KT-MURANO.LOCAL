<template>
  <!-- HTD-IT's list standard (2026-12-12; htd-table.js / htd-table.css / components/data-table.blade.php). -->
  <div class="itl" :class="{ 'itl--fit': autosize }">
    <div class="itl-title">
      <span class="itl-name">{{ title }}</span>
      <span class="itl-count">({{ total }})</span>
      <slot name="title-extra" />
      <!-- ?linked= (HTD-IT): the list opened from a record / a dashboard card shows exactly those records. -->
      <span v-if="linked" class="itl-linked"><i class="fa fa-link" /> {{ tr('Linked records', 'Registros vinculados') }} ·
        <a @click="showAllRecords">{{ tr('Show all', 'Mostrar todos') }}</a></span>
    </div>

    <div ref="toolbarEl" class="itl-toolbar" :class="{ 'is-compact': compact }">
      <div class="itl-left">
        <slot name="add" />
        <button class="itl-btn" :class="{ on: showFilters }" @click="showFilters = !showFilters">
          <i class="fa fa-filter" /><span class="itl-txt">{{ tr('Filters', 'Filtros') }}</span>
          <b v-if="activeFilterCount" class="itl-badge">{{ activeFilterCount }}</b>
        </button>
        <button v-if="isFiltered" class="itl-btn itl-btn--green" @click="resetAll">
          <i class="fa fa-rotate-left" /><span class="itl-txt">{{ tr('Reset', 'Restablecer') }}</span>
        </button>
        <a-dropdown :trigger="['click']">
          <button class="itl-btn" :class="{ on: groups.length }"><i class="fa fa-layer-group" /><span class="itl-txt">{{ tr('Group', 'Agrupar') }}</span></button>
          <template #overlay>
            <div class="itl-pop" @click.stop>
              <div v-for="n in 2" :key="n" class="itl-pop-row">
                <span>{{ n }}.</span>
                <a-select :value="groups[n - 1]" allow-clear size="small" style="width: 200px" :dropdown-style="{ minWidth: '260px' }"
                  :options="groupOptions" :placeholder="tr('Column', 'Columna')" @change="v => setGroup(n - 1, v)" />
              </div>
            </div>
          </template>
        </a-dropdown>
        <a-dropdown :trigger="['click']">
          <button class="itl-btn" :class="{ on: sorts.length }"><i class="fa fa-arrow-down-wide-short" /><span class="itl-txt">{{ tr('Sort', 'Ordenar') }}</span></button>
          <template #overlay>
            <div class="itl-pop" @click.stop>
              <div v-for="(s, i) in sortRows" :key="i" class="itl-pop-row">
                <a-select :value="s[0]" allow-clear size="small" style="width: 190px" :dropdown-style="{ minWidth: '260px' }"
                  :options="sortOptions" :placeholder="tr('Column', 'Columna')" @change="v => setSort(i, v, s[1])" />
                <a-select :value="s[1]" size="small" style="width: 90px" :options="dirOptions" @change="v => setSort(i, s[0], v)" />
              </div>
            </div>
          </template>
        </a-dropdown>
        <a-dropdown :trigger="['click']">
          <button class="itl-btn"><i class="fa fa-file-export" /><span class="itl-txt">{{ tr('Export', 'Exportar') }} ▾</span></button>
          <template #overlay>
            <a-menu @click="({ key }) => doExport(key)">
              <a-menu-item key="pdf">{{ tr('PDF (as the table looks)', 'PDF (como se ve la tabla)') }}</a-menu-item>
              <a-menu-item key="xlsx">{{ tr('Excel (.xlsx)', 'Excel (.xlsx)') }}</a-menu-item>
            </a-menu>
          </template>
        </a-dropdown>
        <slot name="toolbar" />
      </div>
      <div class="itl-right">
        <a-input v-if="showSearch" ref="searchEl" v-model:value="search" size="small" allow-clear class="itl-search"
          :placeholder="tr('Search…', 'Buscar…')" @press-enter="reload" @change="onSearchChange" />
        <button class="itl-ibtn" :class="{ on: showSearch }" :title="tr('Search', 'Buscar')" @click="toggleSearch"><i class="fa fa-magnifying-glass" /></button>
        <button class="itl-ibtn" :class="{ on: autosize }" :title="tr('Fit columns to the width', 'Ajustar columnas al ancho')" @click="autosize = !autosize"><i class="fa fa-arrows-left-right-to-line" /></button>
        <a-popover trigger="click" placement="bottomRight">
          <button class="itl-ibtn" :title="tr('Show / hide columns', 'Mostrar / ocultar columnas')">
            <i class="fa fa-table-columns" /><b v-if="hiddenCount" class="itl-badge">{{ hiddenCount }}</b>
          </button>
          <template #content>
            <div class="itl-cols">
              <div class="itl-cols-btns">
                <a @click="showAll">{{ tr('Show all', 'Mostrar todas') }}</a> ·
                <a @click="hideAll">{{ tr('Hide all', 'Ocultar todas') }}</a> ·
                <a @click="resetCols">{{ tr('Reset', 'Restablecer') }}</a>
              </div>
              <label v-for="c in columns.filter(c => !c.system)" :key="c.key" class="itl-col">
                <a-checkbox :checked="!hidden.includes(c.key)" :disabled="!!c.lockedReason" @change="e => toggleCol(c.key, e.target.checked)" />
                <span>{{ c.title }}</span>
                <small v-if="c.lockedReason" class="itl-muted"> · {{ c.lockedReason }}</small>
              </label>
            </div>
          </template>
        </a-popover>
      </div>
    </div>

    <!-- Filters = columns: one field per shown column; the only extra control is Show inactive. -->
    <div v-if="showFilters" class="itl-filters">
      <div v-for="c in filterColumns" :key="c.key" class="itl-f">
        <label>{{ c.title }}</label>
        <a-auto-complete v-model:value="colFilters[c.key]" size="small" allow-clear :options="suggestions[c.key] || []"
          :dropdown-style="{ minWidth: '260px' }" :placeholder="c.type === 'date' ? 'YYYY-MM-DD..YYYY-MM-DD' : ''"
          @focus="loadValues(c.key)" @select="reload" @change="onFilterChange" />
      </div>
      <div class="itl-f-end">
        <button class="itl-btn itl-btn--green" @click="clearFilters"><i class="fa fa-broom" />{{ tr('Clear', 'Limpiar') }}</button>
        <button v-if="hasStatus" class="itl-btn" :class="showInactive ? 'itl-btn--red' : 'itl-btn--orange'" @click="showInactive = !showInactive; reload()">
          {{ showInactive ? tr('Hide inactive', 'Ocultar inactivos') : tr('Show inactive', 'Mostrar inactivos') }}
        </button>
      </div>
    </div>

    <a-table
      class="itl-table"
      size="small"
      :row-key="r => r.__group ? r.__key : r[rowKey]"
      :columns="tableColumns"
      :data-source="displayRows"
      :loading="loading"
      :pagination="{ current: page, pageSize: limit, total, showSizeChanger: true, pageSizeOptions: ['25', '50', '100', '500'], size: 'small',
        showTotal: t => `${t}` }"
      :scroll="{ x: autosize ? undefined : 'max-content' }"
      :row-class-name="r => (r.__group ? 'itl-grp' : '')"
      @change="onTableChange"
    >
      <template #bodyCell="slotProps">
        <template v-if="slotProps.record.__group">
          <span v-if="slotProps.column.key === firstDataKey" class="itl-grp-label">
            <b>{{ slotProps.record.__label }}</b> <span class="itl-muted">({{ slotProps.record.__count }})</span>
          </span>
        </template>
        <template v-else-if="slotProps.column.key === '__status'">
          <!-- a list's own Status cell (Assets: HTD-IT's Online / Spare · room pill) replaces the switch -->
          <span v-if="slots.status" @click.stop><slot name="status" :record="slotProps.record" /></span>
          <a-switch v-else size="small" :checked="isActive(slotProps.record)" :loading="busyId === slotProps.record[rowKey]"
            @click="(v, e) => { e.stopPropagation(); toggleStatus(slotProps.record, v); }" />
        </template>
        <template v-else-if="slotProps.column.key === '__delete'">
          <span class="itl-actions" @click.stop><slot name="delete" :record="slotProps.record" /></span>
        </template>
        <template v-else-if="slotProps.column.key === '__actions'">
          <span class="itl-actions" @click.stop><slot name="actions" :record="slotProps.record" /></span>
        </template>
        <!-- HTD-IT's inline editing (htd-table.js decorateEditable): ✎ or double-click; Enter / leaving saves, Esc cancels. -->
        <span v-else-if="isEditing(slotProps.record, slotProps.column)" class="itl-editor" @click.stop @dblclick.stop>
          <a-select v-if="slotProps.column.editable.type === 'select'" ref="editorEl" v-model:value="ed.value" size="small" show-search allow-clear
            option-filter-prop="label" :options="ed.options" :loading="ed.loadingOpts" :default-open="true" style="width: 100%; min-width: 200px"
            :dropdown-style="{ minWidth: '260px' }" @change="saveEdit" @keydown.esc="cancelEdit" @blur="onEditorBlur" />
          <a-textarea v-else-if="slotProps.column.editable.type === 'textarea'" ref="editorEl" v-model:value="ed.value" :rows="3" size="small"
            style="min-width: 260px" @keydown.esc="cancelEdit" @keydown.enter.ctrl="saveEdit" @blur="onEditorBlur" />
          <a-input v-else ref="editorEl" v-model:value="ed.value" size="small" :type="slotProps.column.editable.type === 'date' ? 'date' : 'text'"
            style="min-width: 160px" @keydown.esc="cancelEdit" @press-enter="saveEdit" @blur="onEditorBlur" />
        </span>
        <template v-else>
          <span class="itl-cellwrap" :class="{ 'itl-cell-error': ed.errorAt === cellId(slotProps.record, slotProps.column) }"
              :title="ed.errorAt === cellId(slotProps.record, slotProps.column) ? ed.error : undefined"
              @dblclick="canEdit(slotProps.column) && openEdit(slotProps.record, slotProps.column)">
            <slot name="cell" v-bind="slotProps">
              <router-link v-if="slotProps.column.to && cellText(slotProps.record, slotProps.column) !== ''" class="itl-cell"
                :class="slotProps.column.cellClass ? slotProps.column.cellClass(slotProps.record) : ''" :to="slotProps.column.to(slotProps.record)"
                @click.stop>{{ cellText(slotProps.record, slotProps.column) }}</router-link>
              <a v-else-if="slotProps.column.href && cellText(slotProps.record, slotProps.column) !== ''" class="itl-cell" :href="slotProps.column.href(slotProps.record)"
                target="_blank" rel="noopener" @click.stop>{{ cellText(slotProps.record, slotProps.column) }}</a>
              <span
                v-else
                class="itl-cell"
                :class="[{ 'itl-first': slotProps.column.key === firstDataKey && quickView }, slotProps.column.cellClass ? slotProps.column.cellClass(slotProps.record) : '']"
                :title="cellText(slotProps.record, slotProps.column)"
                @click="slotProps.column.key === firstDataKey && quickView && quickView(slotProps.record)"
              >{{ cellText(slotProps.record, slotProps.column) }}</span>
            </slot>
              <button v-if="canEdit(slotProps.column)" type="button" class="itl-cell-edit" :title="tr('Edit (or double-click the cell)', 'Editar (o doble clic en la celda)')"
                @click.stop="openEdit(slotProps.record, slotProps.column)">✎</button>
          </span>
        </template>
      </template>
    </a-table>
  </div>
</template>

<script setup>
import '@fortawesome/fontawesome-free/css/all.min.css';
/**
 * <ItTable endpoint="itadmin/networks" storage-id="networks" title="IP Networks" :columns="cols" :params="() => ({ location })"
 *          :status-field="'status'" :status-toggle="row => http.post(...)" :quick-view="row => openFrame(...)">
 *   <template #add>…</template>
 *   <template #actions="{ record }">…</template>
 *   column.cellClass(record) -> extra class of a cell (date pills, colored tags).
 *   <template #cell="{ column, record }">…custom cells (fall back to <ItCell> text)…</template>
 * </ItTable>
 *
 * columns: { key, title, dataIndex?, hidden (starts hidden = HTD's "~"), type: text|num|date|bool|phone, code (keeps its
 *            natural width: tags, IPs, MACs, dates), width, sorter (default true), filter (default true), core,
 *            lockedReason, format(row) }.
 * Server: App\Support\ItAdmin\ItTable (colFilters, showInactive, sorts, _colValues).
 * Per list (localStorage itt:{storageId}): hidden columns, sorts, groups, autosize, page size.
 */
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch, nextTick, useSlots } from 'vue';
import { message } from 'ant-design-vue';
import { useRoute, useRouter } from 'vue-router';
import http from '../../../lib/http';
import { useTr } from '../../../lib/useTr';

const props = defineProps({
  endpoint: { type: String, required: true },
  storageId: { type: String, required: true },
  title: { type: String, default: '' },
  columns: { type: Array, required: true },
  rowKey: { type: String, default: 'id' },
  params: { type: Function, default: null },
  statusField: { type: String, default: 'status' },
  activeValues: { type: Array, default: () => ['Active', 'active', 1, true, '1'] },
  statusToggle: { type: Function, default: null },
  quickView: { type: Function, default: null },
  hasActions: { type: Boolean, default: true },
  actionsWidth: { type: Number, default: 84 },
  hasStatus: { type: Boolean, default: true },
  exportName: { type: String, default: '' },
  // Inline editing: POST <inlineUrl with :id> { field, value }; a column opts in with
  // editable: { field, type: 'text' | 'textarea' | 'select' | 'date', options: [{ value, label }] | () => Promise<options> }
  // and the row carries the current value in row[editable.raw], row._raw[field] or row[field].
  inlineUrl: { type: String, default: '' },
});
const emit = defineEmits(['loaded']);
const slots = useSlots();
const tr = useTr();

const store = JSON.parse(localStorage.getItem('itt:' + props.storageId) || '{}');
const defaultHidden = () => props.columns.filter(c => c.hidden).map(c => c.key);
const hidden = ref(store.hidden || defaultHidden());
const sorts = ref(store.sorts || []);
const groups = ref(store.groups || []);
// Fit to the width only while the columns can still be read (wide lists scroll sideways until the user fits them).
const autosize = ref(store.autosize ?? props.columns.filter(c => !c.hidden).length <= 12);
const limit = ref(store.limit || 50);
watch([hidden, sorts, groups, autosize, limit], () => localStorage.setItem('itt:' + props.storageId, JSON.stringify({
  hidden: hidden.value, sorts: sorts.value, groups: groups.value, autosize: autosize.value, limit: limit.value,
})), { deep: true });

const rows = ref([]);
const total = ref(0);
const loading = ref(false);
const page = ref(1);
const search = ref('');
const showSearch = ref(false);
const showFilters = ref(false);
const showInactive = ref(false);
const colFilters = reactive({});
const suggestions = reactive({});
const busyId = ref(null);

const shownColumns = computed(() => props.columns.filter(c => !hidden.value.includes(c.key)));
const firstDataKey = computed(() => shownColumns.value.find(c => !c.lead)?.key);
const hiddenCount = computed(() => hidden.value.length);
const filterColumns = computed(() => shownColumns.value.filter(c => c.filter !== false));
const activeFilterCount = computed(() => Object.entries(colFilters).filter(([k, v]) => v && String(v).trim() && !hidden.value.includes(k)).length);
const isFiltered = computed(() => activeFilterCount.value > 0 || !!search.value || showInactive.value);

function serverParams(extra = {}) {
  const cf = {};
  for (const [k, v] of Object.entries(colFilters)) if (v && String(v).trim() && !hidden.value.includes(k)) cf[`colFilters[${k}]`] = v;
  return {
    page: page.value, limit: limit.value, search: search.value || '', showInactive: showInactive.value ? 1 : 0,
    sorts: sorts.value.length ? JSON.stringify(sorts.value) : '', ...cf, ...(props.params ? props.params() : {}), ...extra,
    // ?linked=: those records ARE the list -- every location and every row on one page.
    ...(linked.value ? { linked: linked.value, location_id: '', page: extra.page || 1, limit: extra.limit || 100000 } : {}),
  };
}
async function reload() {
  loading.value = true;
  try {
    const p = await http.get(props.endpoint, serverParams());
    rows.value = p.rows || [];
    total.value = p.totalRows || 0;
    emit('loaded', p);
  } catch (e) {
    message.error(e?.data?.message || tr('Could not load the list.', 'No se pudo cargar la lista.'));
  } finally { loading.value = false; }
}
let tmr = null;
const debounced = () => { clearTimeout(tmr); tmr = setTimeout(() => { page.value = 1; reload(); }, 350); };
const onSearchChange = debounced;
const onFilterChange = debounced;
async function loadValues(key) {
  if (suggestions[key]) return;
  try {
    const p = await http.get(props.endpoint, serverParams({ _colValues: key, [`colFilters[${key}]`]: '' }));
    suggestions[key] = (p.values || []).map(v => ({ value: String(v) }));
  } catch (e) { suggestions[key] = []; }
}
function clearFilters() { Object.keys(colFilters).forEach(k => delete colFilters[k]); page.value = 1; reload(); }
function resetAll() { search.value = ''; showInactive.value = false; clearFilters(); }
function toggleSearch() { showSearch.value = !showSearch.value; if (!showSearch.value && search.value) { search.value = ''; reload(); } }

function toggleCol(key, show) { hidden.value = show ? hidden.value.filter(k => k !== key) : [...hidden.value, key]; }
function showAll() { hidden.value = props.columns.filter(c => c.lockedReason).map(c => c.key); }
function hideAll() { hidden.value = props.columns.filter(c => !c.core).map(c => c.key); }
function resetCols() { hidden.value = defaultHidden(); }
// A filter on a column that gets hidden stops applying (syncFilterVisibility).
watch(hidden, () => reload());

const groupOptions = computed(() => shownColumns.value.map(c => ({ value: c.key, label: c.title })));
const sortOptions = groupOptions;
const dirOptions = computed(() => [{ value: 'asc', label: 'A→Z' }, { value: 'desc', label: 'Z→A' }]);
const sortRows = computed(() => [...sorts.value, ['', 'asc']].slice(0, 3));
function setGroup(i, v) { const g = [...groups.value]; g[i] = v; groups.value = g.filter(Boolean); }
function setSort(i, key, dir) {
  const s = [...sorts.value]; if (key) s[i] = [key, dir || 'asc']; else s.splice(i, 1); sorts.value = s.filter(x => x && x[0]); reload();
}

function rawValue(row, col) { return col.format ? col.format(row) : row[col.dataIndex || col.key]; }
function cellText(row, col) {
  const v = rawValue(row, col);
  if (v === null || v === undefined || v === '') return '';
  if (col.type === 'bool') return v && v !== '0' ? tr('Yes', 'Sí') : tr('No', 'No');
  return String(v);
}
function isActive(row) { return props.activeValues.includes(row[props.statusField]); }
async function toggleStatus(row, on) {
  if (!props.statusToggle) return;
  busyId.value = row[props.rowKey];
  try { await props.statusToggle(row, on); await reload(); } catch (e) { message.error(e?.data?.message || tr('Could not change it.', 'No se pudo cambiar.')); }
  finally { busyId.value = null; }
}

const tableColumns = computed(() => {
  // HTD-IT's order (htd-table.js orderColumns): Actions · the data columns · Status (and a list's own status column, e.g.
  // Purchases' State) · Delete. Fit-to-width cuts long cells with … as HTD's fit mode; off = natural widths, scroll.
  const cols = [];
  // Fit to the width as HTD's fit mode: every column starts at its natural width (widest value on the page, ~7.2 px a
  // character, capped); when they don't fit, the room is shared in proportion (see below).
  const widths = {};
  if (autosize.value) {
    const data = shownColumns.value.filter(c => !c.width);
    const titleFloor = c => Math.round(Math.max(0, ...String(c.title || '').split(/[\s/·]+/).map(w => w.length)) * 7.4 + 34);
    const nat = c => Math.min(c.code ? 240 : 260, Math.round(Math.max(String(c.title || '').length * 0.8,
      ...rows.value.map(r => String(cellText(r, c) ?? '').length)) * 7.2 + 28));
    const room = Math.max(400, tableWidth.value - (props.hasActions ? props.actionsWidth : 0) - (props.hasStatus && (props.statusToggle || slots.status) ? (slots.status ? 120 : 64) : 0) - (slots.delete ? 64 : 0) - 24 - 2 * shownColumns.value.length);
    data.forEach(c => { widths[c.key] = nat(c); });
    const total = data.reduce((t, c) => t + widths[c.key], 0);
    if (total > room) {
      // Share the room in proportion to the natural widths: code columns (IPs) weigh 1.4, the main column 1.2; each column
      // keeps at least 56 px and never grows past its natural width. Two passes hand back what the small ones didn't use.
      const weight = c => (c.code || /phone|^support|tel$/i.test(c.key) ? 1.4 : c.core ? 1.2 : 1);
      let free = data.slice(), left = room;
      for (let pass = 0; pass < 3 && free.length; pass++) {
        const sum = free.reduce((t, c) => t + nat(c) * weight(c), 0);
        const k = left / (sum || 1);
        const next = [];
        // HTD-IT: a title is never cut -- it wraps to two lines, so a column keeps at least its longest title word (+ sorter)
        const floor = c => Math.max(c.type === 'date' ? Math.min(nat(c), 96) : 56, titleFloor(c));
        free.forEach(c => { widths[c.key] = Math.max(floor(c), Math.min(nat(c), Math.floor(nat(c) * weight(c) * k))); });
        left = room - data.reduce((t, c) => t + widths[c.key], 0);
        free.forEach(c => { if (widths[c.key] < nat(c)) next.push(c); });
        if (left <= 4) break;
        left += next.reduce((t, c) => t + widths[c.key], 0);
        free = next;
      }
      // the 56 px floors may overflow: take the excess from the widest columns
      let over = data.reduce((t, c) => t + widths[c.key], 0) - room;
      for (const c of data.slice().sort((x, y) => widths[y.key] - widths[x.key])) {
        if (over <= 0) break;
        const cut = Math.min(over, Math.max(0, widths[c.key] - Math.max(90, titleFloor(c))));
        widths[c.key] -= cut; over -= cut;
      }
    }
  }
  const codeWidth = c => c.width || widths[c.key];
  const push = (c, extra = {}) => {
    const sortIdx = sorts.value.findIndex(s => s[0] === c.key);
    cols.push({
      key: c.key, dataIndex: c.dataIndex || c.key, title: c.title, width: codeWidth(c), type: c.type, format: c.format, cellClass: c.cellClass, to: c.to, href: c.href,
      ellipsis: true, className: c.code ? 'itl-code' : '',
      sorter: c.sorter === false ? false : { multiple: 1 },
      sortOrder: sortIdx >= 0 ? (sorts.value[sortIdx][1] === 'desc' ? 'descend' : 'ascend') : null, ...extra,
    });
  };
  if (props.hasActions) cols.push({ key: '__actions', title: tr('Actions', 'Acciones'), width: props.actionsWidth, fixed: 'left' });
  for (const c of shownColumns.value.filter(x => !x.lead)) push(c);
  shownColumns.value.filter(c => c.lead).forEach(c => push(c));
  if (props.hasStatus && (props.statusToggle || slots.status)) cols.push({ key: '__status', title: tr('Status', 'Estado'), width: slots.status ? 120 : 64 });
  if (slots.delete) cols.push({ key: '__delete', title: tr('Delete', 'Eliminar'), width: 64, align: 'center' });
  return cols;
});
function onTableChange(pag, _f, sorter) {
  page.value = pag.current; limit.value = pag.pageSize;
  const list = (Array.isArray(sorter) ? sorter : [sorter]).filter(s => s && s.order);
  if (list.length || sorter) sorts.value = list.map(s => [s.columnKey, s.order === 'descend' ? 'desc' : 'asc']);
  reload();
}

// Group by 1–2 columns: group header rows over the loaded page.
const displayRows = computed(() => {
  if (!groups.value.length) return rows.value;
  const colOf = k => props.columns.find(c => c.key === k);
  const keyOf = r => groups.value.map(g => cellText(r, colOf(g)) || tr('(empty)', '(vacío)')).join(' · ');
  const map = new Map();
  for (const r of rows.value) { const k = keyOf(r); if (!map.has(k)) map.set(k, []); map.get(k).push(r); }
  const out = [];
  for (const [k, list] of [...map.entries()].sort((a, b) => a[0].localeCompare(b[0]))) {
    out.push({ __group: true, __key: 'g:' + k, __label: k, __count: list.length });
    out.push(...list);
  }
  return out;
});

// Export: every row with the current filters, the shown columns as they look.
async function fetchAll() {
  const p = await http.get(props.endpoint, serverParams({ page: 1, limit: 100000 }));
  return p.rows || [];
}
async function doExport(kind) {
  try {
    const all = await fetchAll();
    const cols = shownColumns.value;
    const head = cols.map(c => c.title);
    const body = all.map(r => cols.map(c => cellText(r, c)));
    const name = (props.exportName || props.title || 'list').replace(/[^\w\- ]+/g, '').trim() || 'list';
    if (kind === 'xlsx') {
      const XLSX = await import('xlsx');
      const ws = XLSX.utils.aoa_to_sheet([head, ...body]);
      ws['!cols'] = cols.map((c, i) => ({ wch: Math.min(50, Math.max(c.title.length, ...body.map(b => (b[i] || '').length)) + 2) }));
      ws['!autofilter'] = { ref: XLSX.utils.encode_range({ s: { r: 0, c: 0 }, e: { r: body.length, c: cols.length - 1 } }) };
      const wb = XLSX.utils.book_new(); XLSX.utils.book_append_sheet(wb, ws, name.slice(0, 31));
      XLSX.writeFile(wb, `${name}.xlsx`);
    } else {
      const { jsPDF } = await import('jspdf');
      const autoTable = (await import('jspdf-autotable')).default;
      const doc = new jsPDF({ orientation: cols.length > 6 ? 'landscape' : 'portrait', unit: 'pt', format: 'letter' });
      doc.setFontSize(12); doc.text(`${props.title} (${all.length})`, 30, 28);
      autoTable(doc, { head: [head], body, startY: 38, styles: { fontSize: 7, cellPadding: 2, overflow: 'ellipsize' },
        headStyles: { fillColor: [0, 120, 212] }, alternateRowStyles: { fillColor: [245, 248, 252] }, margin: { left: 20, right: 20 } });
      doc.save(`${name}.pdf`);
    }
  } catch (e) { message.error(tr('Could not export.', 'No se pudo exportar.')); }
}

// The toolbar never scrolls: icons only when it does not fit (fitToolbar).
const toolbarEl = ref(null);
const tableWidth = ref(1100);
const compact = ref(false);
let ro = null;
function fit() {
  const el = toolbarEl.value; if (!el) return;
  tableWidth.value = el.clientWidth || tableWidth.value;
  compact.value = false;
  nextTick(() => { if (el.scrollWidth > el.clientWidth + 2) compact.value = true; });
}
const onFrameSaved = () => reload();
const route = useRoute();
const router = useRouter();
const linked = ref(route.query.linked != null ? String(route.query.linked) : '');
function showAllRecords() {
  const q = { ...route.query }; delete q.linked; delete q.qv;
  linked.value = '';
  router.replace({ query: q });
  reload();
}
onMounted(async () => {
  await reload();
  // ?linked=<id>&qv=1 (HTD-IT, global search): the record's quick view opens straight away.
  if (linked.value && route.query.qv && rows.value.length === 1 && props.quickView) props.quickView(rows.value[0]);
  if (window.ResizeObserver && toolbarEl.value) { ro = new ResizeObserver(fit); ro.observe(toolbarEl.value); }
  window.addEventListener('it:frame-saved', onFrameSaved);
});
onBeforeUnmount(() => { ro && ro.disconnect(); window.removeEventListener('it:frame-saved', onFrameSaved); });

// ---------- inline editing (HTD-IT htd-table.js openEditor) ----------
const editorEl = ref(null);
const ed = reactive({ rowId: null, key: null, col: null, value: null, current: null, options: [], loadingOpts: false, saving: false, errorAt: null, error: '' });
const cellId = (row, col) => `${row[props.rowKey]}:${col.key}`;
const canEdit = col => !!(props.inlineUrl && col.editable);
const isEditing = (row, col) => ed.key === col.key && ed.rowId === row[props.rowKey] && !!col.editable;
async function openEdit(row, col) {
  if (ed.saving) return;
  const e = col.editable;
  const raw = e.raw ? row[e.raw] : row._raw && e.field in row._raw ? row._raw[e.field] : row[e.field];
  Object.assign(ed, { rowId: row[props.rowKey], key: col.key, col, current: raw ?? null, value: raw ?? (e.type === 'select' ? undefined : ''), options: [] });
  if (e.type === 'select') {
    if (typeof e.options === 'function') {
      ed.loadingOpts = true;
      try { ed.options = await e.options(row); } catch { ed.options = []; } finally { ed.loadingOpts = false; }
    } else ed.options = e.options || [];
  }
  await nextTick();
  editorEl.value?.focus?.();
}
function cancelEdit() { ed.rowId = null; ed.key = null; ed.col = null; }
function onEditorBlur() { setTimeout(() => { if (ed.key && !ed.saving) saveEdit(); }, 150); }
async function saveEdit() {
  if (!ed.key || ed.saving) return; // Enter then blur: one request only
  const norm = v => (v === undefined || v === null ? '' : String(v).trim());
  if (norm(ed.value) === norm(ed.current)) return cancelEdit();
  const id = ed.rowId, at = `${id}:${ed.key}`;
  ed.saving = true;
  try {
    const r = await http.post(props.inlineUrl.replace(':id', id), { field: ed.col.editable.field, value: ed.value ?? '' });
    message.success(r?.message || tr('Saved', 'Guardado'));
    cancelEdit();
    reload();
  } catch (e) {
    const errs = e?.data?.errors;
    const msg = (errs && Object.values(errs)[0]?.[0]) || e?.data?.message || e.message || tr('Not saved', 'No se guardó');
    message.error(msg);
    cancelEdit();
    // The cell that was refused stays red for a moment (its message on hover).
    ed.errorAt = at; ed.error = msg;
    setTimeout(() => { if (ed.errorAt === at) ed.errorAt = null; }, 8000);
  } finally { ed.saving = false; }
}

defineExpose({ reload, rows, total, colFilters });
</script>

<style scoped>
.itl-linked { margin-left: 10px; padding: 1px 8px; border-radius: 10px; background: #deecf9; color: #005a9e; font-size: 12px; font-weight: 400; }
.itl-linked a { color: #0078d4; cursor: pointer; text-decoration: underline; }
.itl-cellwrap { display: inline-flex; align-items: center; gap: 4px; max-width: 100%; }
.itl-cell-edit { border: 0; background: none; color: #605e5c; cursor: pointer; padding: 0 2px; font-size: 12px; line-height: 1; opacity: 0; }
:deep(tr:hover) .itl-cell-edit { opacity: .8; }
.itl-cell-edit:hover { color: #0078d4; opacity: 1; }
.itl-cell-error { outline: 1px solid #d13438; background: #fde7e9; border-radius: 2px; }
.itl-editor { display: inline-block; width: 100%; }
.itl-title { display: flex; align-items: baseline; gap: 6px; margin: 0 0 6px; white-space: nowrap; }
.itl-name { font-size: 18px; font-weight: 600; color: #0f172a; }
.itl-count { color: #64748b; }
.itl-toolbar { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; overflow: hidden; }
.itl-left, .itl-right { display: flex; align-items: center; gap: 4px; flex-wrap: nowrap; }
.itl-right { margin-left: auto; }
.itl :deep(.itl-btn), .itl :deep(.itl-ibtn) {
  display: inline-flex; align-items: center; gap: 6px; border: 1px solid #d0d7de; background: #fff; color: #1f2937;
  border-radius: 4px; padding: 3px 10px; font-size: 12.5px; cursor: pointer; white-space: nowrap; position: relative;
}
.itl-ibtn { padding: 3px 8px; }
.itl :deep(.itl-btn:hover), .itl :deep(.itl-ibtn:hover) { border-color: #0078d4; color: #0078d4; }
.itl :deep(.itl-btn.on), .itl :deep(.itl-ibtn.on) { border-color: #0078d4; color: #0078d4; background: #eff6fc; }
.itl :deep(.itl-btn--green) { border-color: #107c10; color: #107c10; }
.itl :deep(.itl-btn--orange) { border-color: #ca5010; color: #ca5010; }
.itl :deep(.itl-btn--primary) { border-color: #0078d4; background: #0078d4; color: #fff; }
.itl :deep(.itl-btn--primary:hover) { background: #106ebe; color: #fff; }
.itl :deep(.itl-btn--red) { border-color: #d13438; color: #d13438; }
.itl-badge { background: #0078d4; color: #fff; border-radius: 9px; font-size: 10px; padding: 0 5px; line-height: 15px; }
.is-compact .itl-txt { display: none; }
.itl-search { width: 200px; }
.itl-pop { background: #fff; padding: 8px; border-radius: 6px; box-shadow: 0 6px 16px rgba(0, 0, 0, .12); display: grid; gap: 6px; }
.itl-pop-row { display: flex; gap: 6px; align-items: center; }
.itl-cols { max-height: 60vh; overflow: auto; min-width: 240px; }
.itl-cols-btns { margin-bottom: 6px; }
.itl-col { display: flex; gap: 6px; align-items: center; padding: 2px 0; white-space: nowrap; }
.itl-muted { color: #94a3b8; }
.itl-filters { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 6px 10px; padding: 8px; margin-bottom: 6px;
  background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 6px; }
.itl-f label { display: block; font-size: 11px; color: #475569; margin-bottom: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.itl-f :deep(.ant-select) { width: 100%; }
.itl-f-end { display: flex; gap: 6px; align-items: flex-end; }

/* Rows are ONE line; code columns keep their natural width; the first data column is bold blue (quick view). */
.itl-table :deep(th), .itl-table :deep(.ant-table-column-title) { white-space: normal; overflow: visible; text-overflow: clip; line-height: 1.15; }
.itl-table :deep(th.ant-table-cell-ellipsis) { white-space: normal; overflow: visible; }
.itl-table :deep(td) { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.itl-table :deep(th) { background: var(--it-th-bg, #2b3a4a) !important; color: #fff !important; white-space: normal; word-break: keep-all; font-size: 12px; }
.itl-table :deep(.ant-table-column-sorter) { color: #cbd5e1; }
.itl-table :deep(td.itl-code) { font-family: ui-monospace, Consolas, monospace; font-size: 12px; }
.itl-table :deep(.ant-table-tbody > tr:nth-child(even) > td) { background: #f8fafc; }
/* compact rows (HTD-IT 2026-12-18): every standard table a little lower */
.itl-table :deep(.ant-table-thead > tr > th) { padding-top: 5px !important; padding-bottom: 5px !important; }
.itl-table :deep(.ant-table-tbody > tr > td) { padding-top: 2px !important; padding-bottom: 2px !important; height: 27px; line-height: 1.25; }
.itl--fit .itl-table :deep(table) { table-layout: fixed; }
.itl :deep(.itl-cell) { display: block; overflow: hidden; text-overflow: ellipsis; }
.itl :deep(a.itl-cell) { color: #0078d4; }
.itl :deep(a.itl-cell:hover) { text-decoration: underline; }
.itl :deep(.itl-first) { color: #0078d4; font-weight: 600; cursor: pointer; }
.itl-actions { display: inline-flex; gap: 2px; }
.itl-table :deep(tr.itl-grp > td) { background: #e8f1fb !important; border-top: 1px solid #b6d4f2; }
.itl-grp-label { color: #0f172a; }
</style>
