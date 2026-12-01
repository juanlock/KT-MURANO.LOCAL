/**
 * An agenda section (tasks.meeting_points kind 'section', 2026-11-30): its figures table and its files.
 * Shared by the Preguntas tab (ProjectQuestions.vue) and the task panel (TaskDrawer.vue).
 */
import http from '../../lib/http';

// Columns: Concepto | Mayte | Murano | Diferencia | Por qué. The difference column is coloured (minus red, plus green);
// the explanation column ("Por qué") is text: left-aligned and wrapped.
const isDiffCol = (name) => /^(diferencia|difference|dif\.?)$/i.test(String(name || '').trim());
const isTextCol = (name) => /^(por qu[eé]|why|motivo|explicaci[oó]n)$/i.test(String(name || '').trim());

export function cellClass(table, ci, value) {
  const cols = table?.cols || [];
  const name = cols[ci];
  const diffAt = cols.findIndex(isDiffCol);
  const isDiff = diffAt >= 0 ? ci === diffAt : ci === cols.length - 1;
  const text = isTextCol(name);
  const v = String(value ?? '');
  return {
    r: ci > 0 && !text,
    why: text,
    neg: value !== undefined && isDiff && /^[-−]/.test(v),
    pos: value !== undefined && isDiff && /^\+/.test(v),
  };
}

export function downloadFile(f) {
  return http.download(`project_files/${f.id}?download=1`, f.name || f.label || 'archivo');
}
