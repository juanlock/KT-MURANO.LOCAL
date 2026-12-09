// Table columns the user can drag to resize, with the width saved on their account per table (user's rule, 2026-12-09:
// "da la opción en tablas que uno pueda arrastrar y fijar el ancho").
// Conventions it enforces:
//  - NO horizontal scrollbar: when the columns add up to more than the table's width, the non-protected columns shrink
//    together (down to their minWidth) so the table always fits.
//  - The important columns (`protect`, by default the first two) are never cut: they take at least the width their
//    content needs (`fit` measures it) and never shrink to make room.
//  - Spare width first goes to the columns whose content would be cut (`want`: the width their longest value needs),
//    and only then to the `grow` column -- so Type / Function are not cut while another column has empty space.
//  - A few px of margin are kept: borders make the real table 1-2 px wider than the sum of its columns, and the global
//    .ant-table-content { overflow-x: auto } (theme.css) turned that into a horizontal bar (user, 2026-12-09).
// Use: const { cols, onResize, wrapRef, reset } = useColumnWidths('logins', columns, { fit: { name: () => 220 } });
//      <div ref="wrapRef"><a-table :columns="cols" @resizeColumn="onResize" .../></div>
import { ref, computed, watch, onBeforeUnmount, unref } from 'vue';
import { getUserPref, setUserPref } from '../lib/userPrefs';

const keyOf = c => c.key ?? c.dataIndex;

let canvas;
// Width in px of a text in a CSS font (e.g. '600 14px sans-serif'), for the `fit` functions.
export function textWidth(text, font = '14px -apple-system, "Segoe UI", Roboto, Arial, sans-serif') {
  canvas = canvas || document.createElement('canvas');
  const ctx = canvas.getContext('2d');
  ctx.font = font;
  return Math.ceil(ctx.measureText(String(text ?? '')).width);
}

export function useColumnWidths(tableKey, columns, opts = {}) {
  const prefKey = `col_widths_${tableKey}`;
  const saved = ref({ ...(getUserPref(prefKey) || {}) });
  // Columns the user hid (column picker), saved per table too. The protected ones can not be hidden.
  const hidden = ref([...(getUserPref(prefKey + "_hidden") || [])]);
  const wrapRef = ref(null);
  const avail = ref(0);
  let ro;

  // The wrapper may appear later (a drawer renders its content when it opens): watch it instead of onMounted.
  watch(wrapRef, w => {
    ro?.disconnect();
    const el = w?.$el || w;
    if (!el || typeof ResizeObserver === 'undefined') return;
    ro = new ResizeObserver(([e]) => { avail.value = Math.max(0, Math.floor(e.contentRect.width) - 6); });
    ro.observe(el);
  }, { flush: 'post' });
  onBeforeUnmount(() => ro?.disconnect());

  const cols = computed(() => {
    const list = unref(columns) || [];
    const protect = opts.protect || list.slice(0, 2).map(keyOf);
    const out = list.filter(c => !hidden.value.includes(keyOf(c)) || protect.includes(keyOf(c))).map(c => {
      const k = keyOf(c);
      if (typeof c.width !== 'number') return { ...c };
      const fit = opts.fit?.[k]?.() || 0;
      const isProt = protect.includes(k);
      const min = Math.max(c.minWidth || 40, isProt ? fit : 0);
      const w = Math.max(saved.value[k] || (isProt ? Math.max(c.width, fit) : c.width), min);
      return { ...c, width: w, minWidth: min, resizable: c.resizable !== false, _prot: isProt };
    });
    // Fit the table: shrink the non-protected columns together when the total is wider than the space.
    const total = out.reduce((s, c) => s + (typeof c.width === 'number' ? c.width : 0), 0);
    if (avail.value && total > avail.value) {
      const flex = out.filter(c => !c._prot && typeof c.width === 'number');
      let extra = total - avail.value;
      for (let pass = 0; pass < 3 && extra > 0; pass++) {
        const room = flex.reduce((s, c) => s + Math.max(0, c.width - c.minWidth), 0);
        if (!room) break;
        const cut = Math.min(1, extra / room);
        flex.forEach(c => {
          const d = Math.floor((c.width - c.minWidth) * cut);
          c.width -= d; extra -= d;
        });
      }
    }
    // Narrower than the space: first the columns that would be cut get up to the width their content wants (not the
    // ones the user dragged), then what is left goes to ONE column (`grow`), so a dragged width stays as set.
    else if (avail.value && total < avail.value) {
      let spare = avail.value - total;
      const short = out.filter(c => typeof c.width === 'number' && !saved.value[keyOf(c)] && opts.want?.[keyOf(c)])
        .map(c => ({ c, need: Math.max(0, Math.ceil(opts.want[keyOf(c)]()) - c.width) })).filter(x => x.need > 0);
      const needAll = short.reduce((t, x) => t + x.need, 0);
      if (needAll) {
        const k = Math.min(1, spare / needAll);
        short.forEach(x => { const d = Math.floor(x.need * k); x.c.width += d; spare -= d; });
      }
      const g = opts.grow && out.find(c => keyOf(c) === opts.grow);
      if (g && spare > 0) g.width += spare;
    }
    return out.map(({ _prot, ...c }) => c);
  });

  function onResize(w, col) {
    const k = keyOf(col);
    saved.value = { ...saved.value, [k]: Math.round(w) };
    setUserPref(prefKey, saved.value);
  }
  function reset() { saved.value = {}; hidden.value = []; setUserPref(prefKey, null); setUserPref(prefKey + "_hidden", null); }
  // For the column picker: every titled column, whether it can be hidden and whether it shows now.
  const picker = computed(() => {
    const list = unref(columns) || [];
    const protect = opts.protect || list.slice(0, 2).map(keyOf);
    return list.filter(c => c.title).map(c => ({ key: keyOf(c), title: c.title, locked: protect.includes(keyOf(c)), shown: !hidden.value.includes(keyOf(c)) }));
  });
  function toggle(k) {
    hidden.value = hidden.value.includes(k) ? hidden.value.filter(x => x !== k) : [...hidden.value, k];
    setUserPref(prefKey + "_hidden", hidden.value.length ? hidden.value : null);
  }

  return { cols, onResize, wrapRef, reset, picker, toggle };
}
