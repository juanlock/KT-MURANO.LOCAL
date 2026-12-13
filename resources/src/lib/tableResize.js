// Every table's columns can be resized by hand (user's convention, 2026-12-13: "en todas las tablas ... se pueda cambiar
// el ancho, ya sea usando el mouse o un número -- no podemos tener este tipo de problemas en producción").
// Installed once in main.js, it works on ANY Ant table (DataTable, ItTable, a bare <a-table>), so no screen is left out:
//  - a thin handle on the right edge of each header cell: drag it to change the column's width;
//  - double-click the handle: type the width in px (empty = back to automatic);
//  - the width is saved on the user's account per screen + table + column (lib/userPrefs), and re-applied on every render.
// Tables that already have Ant's own resizable columns (useColumnWidths) keep theirs and are skipped.
import { getUserPref, setUserPref } from './userPrefs';

const PREF = 'tbl_widths';
const MIN = 40;
let store = null;
const prefs = () => (store ??= { ...(getUserPref(PREF) || {}) });
let saveTimer = null;
const save = () => { clearTimeout(saveTimer); saveTimer = setTimeout(() => setUserPref(PREF, prefs()), 400); };

const tables = () => [...document.querySelectorAll('.ant-table')];
const leafThs = t => [...t.querySelectorAll('.ant-table-thead th')].filter(th => (th.colSpan || 1) === 1 && !th.classList.contains('ant-table-selection-column'));
const label = th => (th.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 40);
const tableKey = t => location.pathname + '#' + tables().indexOf(t);

// The column index of a leaf header cell: the cell of the first body row whose right edge matches the header's.
function colIndex(t, th) {
  const right = th.getBoundingClientRect().right;
  const row = t.querySelector('.ant-table-measure-row') || t.querySelector('.ant-table-tbody tr:not(.ant-table-placeholder)');
  if (row) {
    const cells = [...row.children];
    const i = cells.findIndex(c => Math.abs(c.getBoundingClientRect().right - right) < 3);
    if (i >= 0) return i;
  }
  // No rows: the header itself (one header row) gives the index.
  return [...th.parentElement.children].indexOf(th);
}

function setWidth(t, idx, w) {
  t.querySelectorAll('colgroup').forEach(cg => {
    const col = cg.children[idx];
    if (!col) return;
    if (w) { col.style.width = w + 'px'; col.style.minWidth = w + 'px'; }
    else { col.style.removeProperty('width'); col.style.removeProperty('min-width'); }
  });
  // A table narrower than its columns would squeeze them back: let it grow (the wrapper scrolls).
  t.querySelectorAll('table').forEach(tb => { if (w) tb.style.minWidth = 'max-content'; });
}

function apply(t) {
  const saved = prefs()[tableKey(t)];
  leafThs(t).forEach(th => {
    if (th.querySelector('.ant-table-resize-handle')) return;
    if (!th.querySelector(':scope > .kt-colrs')) addHandle(t, th);
    const w = saved?.[label(th)];
    if (w) setWidth(t, colIndex(t, th), w);
  });
}

function store1(t, th, w) {
  const k = tableKey(t);
  const all = prefs();
  const s = { ...(all[k] || {}) };
  if (w) s[label(th)] = w; else delete s[label(th)];
  all[k] = s;
  save();
}

function addHandle(t, th) {
  if (getComputedStyle(th).position === 'static') th.style.position = 'relative';
  const h = document.createElement('span');
  h.className = 'kt-colrs';
  h.title = document.documentElement.lang?.startsWith('es')
    ? 'Arrastra para cambiar el ancho · doble clic para escribirlo'
    : 'Drag to change the width · double-click to type it';
  h.addEventListener('click', e => e.stopPropagation()); // never sort the column
  h.addEventListener('mousedown', e => {
    e.preventDefault(); e.stopPropagation();
    const idx = colIndex(t, th);
    const x0 = e.clientX, w0 = th.getBoundingClientRect().width;
    let w = w0;
    const move = ev => { w = Math.max(MIN, Math.round(w0 + ev.clientX - x0)); setWidth(t, idx, w); };
    const up = () => {
      document.removeEventListener('mousemove', move); document.removeEventListener('mouseup', up);
      document.body.classList.remove('kt-colrs-drag');
      if (w !== w0) store1(t, th, w);
    };
    document.body.classList.add('kt-colrs-drag');
    document.addEventListener('mousemove', move); document.addEventListener('mouseup', up);
  });
  h.addEventListener('dblclick', e => {
    e.preventDefault(); e.stopPropagation();
    const es = document.documentElement.lang?.startsWith('es');
    const cur = Math.round(th.getBoundingClientRect().width);
    const v = window.prompt(es ? `Ancho de "${label(th) || 'columna'}" en px (vacío = automático):` : `Width of "${label(th) || 'column'}" in px (empty = automatic):`, cur);
    if (v === null) return;
    const w = v.trim() === '' ? null : Math.max(MIN, parseInt(v, 10) || cur);
    setWidth(t, colIndex(t, th), w);
    store1(t, th, w);
  });
  th.appendChild(h);
}

let queued = false;
function scan() {
  if (queued) return;
  queued = true;
  requestAnimationFrame(() => { queued = false; tables().forEach(apply); });
}

export function installTableResize() {
  if (typeof window === 'undefined' || installTableResize.done) return;
  installTableResize.done = true;
  const style = document.createElement('style');
  style.textContent = `
.kt-colrs { position: absolute; top: 0; right: -3px; width: 7px; height: 100%; cursor: col-resize; z-index: 3; }
.kt-colrs:hover, .kt-colrs-drag .kt-colrs:active { background: rgba(0,120,212,.35); }
.kt-colrs-drag, .kt-colrs-drag * { cursor: col-resize !important; user-select: none !important; }
@media (hover: none) { .kt-colrs { display: none; } }`;
  document.head.appendChild(style);
  new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
  scan();
}
