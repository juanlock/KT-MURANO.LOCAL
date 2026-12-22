// Where a fuel figure comes from (the user's rule, 2026-11-30): BLUE = validated with Repsol's fleet card loads
// (Integración -> Combustible Repsol); RED = typed by hand or calculated, not validated. Every board or table that shows
// fuel as an expense colours it with these helpers (global classes .fuel-ok / .fuel-calc in assets/theme.css).
import { useUiStore } from '../stores/ui';
import { fuelMode } from './fuelMode';

const es = () => useUiStore().locale === 'es';
const tr = (en, sp) => (es() ? sp : en);
const fmt = v => 'S/ ' + Number(v || 0).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

// Three sources (2026-12-21, the user: a figure Murano calculates must say so -- "su reporte importado dice 100 y tu tablero
// dice 103"): validated = Repsol's real load (BLUE); per_km = CALCULATED from the bus's Repsol loads ÷ its km × the route's km
// (AMBER, never called validated); typed / estimated = by hand or with no Repsol data (RED).
const PER_KM_HOW = () => tr('the bus\'s Repsol loads of the year ÷ the km it drove × this route\'s km. It is not the load of that day (that one is on Production)',
  'lo que el bus cargó en Repsol en el año ÷ los km que recorrió × los km de esta ruta. No es la carga de ese día (esa está en Producción)');

/** Class of one departure's fuel: src = validated | per_km | typed | estimated | null. */
export function fuelCls(src) {
  if (!src) return '';
  return src === 'validated' ? 'fuel-ok' : src === 'per_km' ? 'fuel-km' : 'fuel-calc';
}

/** Class of a sum: blue when all of it is Repsol's real loads, amber when the rest is per-km, else red. */
export function fuelSumCls(validated, total, perKm = 0) {
  const t = Number(total || 0);
  if (!t) return '';
  const v = Number(validated || 0);
  if (v >= t - 0.5) return 'fuel-ok';
  return v + Number(perKm || 0) >= t - 0.5 ? 'fuel-km' : 'fuel-calc';
}

/** Popup text of one departure's fuel. */
export function fuelTip(src, typed) {
  if (src === 'validated') {
    return tr('Repsol\'s real load (it counts whole on the departure after it)', 'Carga real de Repsol (cuenta completa en la salida que le sigue)')
      + (typed != null ? tr(` (typed by hand: ${fmt(typed)})`, ` (digitado a mano: ${fmt(typed)})`) : '');
  }
  if (src === 'per_km') return tr('Calculated per km: ', 'Calculado por km: ') + PER_KM_HOW() + '.';
  if (src === 'typed') return tr('Typed by hand, not validated with Repsol', 'Digitado a mano, no validado con Repsol');
  if (src === 'estimated') return tr('Estimated: no Repsol load and nothing typed (a cost per km x the route\'s km)', 'Estimado: sin carga Repsol ni combustible digitado (costo por km x km de la ruta)');
  return '';
}

/** Popup text of a sum: how much is Repsol's real load, calculated per km, and typed or estimated. */
export function fuelSumTip(validated, total, perKm = 0) {
  const t = Number(total || 0);
  if (!t) return '';
  const v = Number(validated || 0);
  const k = Math.min(Number(perKm || 0), Math.max(0, t - v));
  if (v >= t - 0.5) return tr('All from Repsol\'s real loads', 'Todo de las cargas reales de Repsol');
  const parts = [];
  if (v > 0.5) parts.push(tr(`Repsol real loads ${fmt(v)}`, `cargas reales de Repsol ${fmt(v)}`));
  if (k > 0.5) parts.push(tr(`calculated per km ${fmt(k)}`, `calculado por km ${fmt(k)}`));
  if (t - v - k > 0.5) parts.push(tr(`typed or estimated ${fmt(t - v - k)}`, `digitado o estimado ${fmt(t - v - k)}`));
  return parts.join(' · ') + (k > 0.5 ? '. ' + tr('Per km = ', 'Por km = ') + PER_KM_HOW() + '.' : '');
}

/** Sum class / popup of a board whose fuel is all per-km or typed (Profit, Expenses, Fuel, Owner, Mando). */
// With the "Real" selector (fuelMode) that figure is Repsol's real loads instead.
export const fuelKmSumCls = (perKm, total) => (fuelMode.value === 'real' ? fuelSumCls(perKm, total) : fuelSumCls(0, total, perKm));
export const fuelKmSumTip = (perKm, total) => (fuelMode.value === 'real' ? fuelSumTip(perKm, total) : fuelSumTip(0, total, perKm));

/**
 * Popup of a round trip's fuel on the accounting reports (2026-12-21, the user: "si te dan un valor obtenido por un reporte ese
 * es el que prima"): the Repsol loads that make the figure, then the per-km calculation only as a reference with its difference.
 */
export function fuelLoadsTip(r, roundTrip = true) {
  const d = s => { const x = new Date(String(s).replace(' ', 'T')); return `${String(x.getDate()).padStart(2, '0')}/${String(x.getMonth() + 1).padStart(2, '0')} ${String(x.getHours()).padStart(2, '0')}:${String(x.getMinutes()).padStart(2, '0')}`; };
  const lines = (r?.fuel_loads || []).map(l => `${d(l.at)} ${[l.city, l.station].filter(Boolean).join(' · ')}: ${Number(l.gal).toFixed(3)} gal × ${fmt(l.price)} = ${fmt(l.amount)}`);
  if (!lines.length) lines.push(roundTrip ? tr('No Repsol load in this round trip', 'Sin carga Repsol en esta vuelta') : tr('No Repsol load in these departures', 'Sin carga Repsol en estas salidas'));
  lines.unshift(roundTrip ? tr('Repsol loads of this round trip:', 'Cargas Repsol de esta vuelta:') : tr('Repsol loads:', 'Cargas Repsol:'));
  if (!roundTrip) lines.push('', tr('Each load counts whole on the departure after it (it covers the round trip; the return usually shows 0). Click the bus to see its round trips and the per-km reference.', 'Cada carga cuenta completa en la salida que le sigue (cubre la ida y vuelta; el retorno suele salir en 0). Clic en el bus para ver sus vueltas y la referencia por km.'));
  if (r?.fuel_calc != null) {
    const diff = Number(r.fuel || 0) - Number(r.fuel_calc);
    lines.push('', tr(`Per-km reference: ${fmt(r.fuel_calc)}`, `Referencia por km: ${fmt(r.fuel_calc)}`)
      + (Math.abs(diff) >= 0.01 ? ` (Repsol ${diff > 0 ? '+' : '−'} ${fmt(Math.abs(diff))})` : ''));
  }
  return lines.join('\n');
}

/** Validated soles of a list of departures (TransportProfit rows: costs.fuel + fuel_src). */
export function fuelValidatedOf(trips) {
  return (trips || []).reduce((s, t) => s + (t.fuel_src === 'validated' ? Number(t.costs?.fuel || 0) : 0), 0);
}

/** The legend shown under a table with fuel. */
export const fuelLegend = () => tr('Fuel: blue = Repsol\'s real load; amber = calculated per km from Repsol\'s loads; red = typed or estimated',
  'Combustible: azul = carga real de Repsol; ámbar = calculado por km con las cargas Repsol; rojo = digitado o estimado');
