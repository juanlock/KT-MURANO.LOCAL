// The client's areas a question or a meeting belongs to (user, 2026-11-30: "ordenarlo por operaciones, administración";
// "en reuniones necesitamos saber con qué área estamos trabajando más"). An area comes from the project role of the person
// asked or met (Members tab: "Operaciones (cliente)", "Administracion Turismo", "Director Turismo"...).
export const AREA_ORDER = ['Operaciones', 'Administración', 'Dirección'];

/** The area of a project role. */
export function areaOfRole(role) {
  const r = String(role || '').toLowerCase();
  if (!r) return null;
  if (/operac|flota|log[ií]st/.test(r)) return 'Operaciones';
  if (/admin|contab|finanz|rrhh/.test(r)) return 'Administración';
  if (/direct|gerent|gerenc|due[ñn]o|propiet/.test(r)) return 'Dirección';
  if (/jefe de proyecto|desarroll|equipo|kcoltech|soporte/.test(r)) return 'KcolTech';
  return role;
}

/**
 * The area of a task (a meeting): the client's members among its people ("assignees", names joined by ", "), else the
 * first member whose first name is in the title ("Reunión con Mayte"), else "General".
 * @param {{title?: string, assignees?: string}} task
 * @param {Array<{name: string, role?: string, side?: string}>} members
 */
export function areaOfTask(task, members) {
  const people = String(task?.assignees || '').toLowerCase();
  const title = String(task?.title || '').toLowerCase();
  const client = (members || []).filter(m => m.side !== 'own' && areaOfRole(m.role) !== 'KcolTech');
  const byPeople = client.find(m => m.name && people.includes(String(m.name).toLowerCase()));
  if (byPeople) return areaOfRole(byPeople.role) || 'General';
  const byTitle = client.find(m => {
    const first = String(m.name || '').split(' ')[0].toLowerCase();
    return first.length > 2 && new RegExp(`\\b${first}\\b`).test(title);
  });
  if (byTitle) return areaOfRole(byTitle.role) || 'General';
  if (/jelaf|aurasoft/.test(title)) return 'Jelaf / AuraSoft';
  return 'General';
}

/** Areas in the reading order: Operaciones, Administración, Dirección, then the rest alphabetically, "General" last. */
export function areaSort(a, b) {
  const ia = AREA_ORDER.indexOf(a);
  const ib = AREA_ORDER.indexOf(b);
  if (ia !== -1 || ib !== -1) return (ia === -1 ? 99 : ia) - (ib === -1 ? 99 : ib);
  if (a === 'General') return 1;
  if (b === 'General') return -1;
  return String(a).localeCompare(String(b));
}

/** A CSS class per area (colour of its header). */
export const areaClass = a => ({ Operaciones: 'ops', 'Administración': 'adm', 'Dirección': 'dir', KcolTech: 'kt' }[a] || 'oth');
