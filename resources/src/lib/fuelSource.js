// Where a fuel figure comes from (the user's rule, 2026-11-30): BLUE = validated with Repsol's fleet card loads
// (Integración -> Combustible Repsol); RED = typed by hand or calculated, not validated. Every board or table that shows
// fuel as an expense colours it with these helpers (global classes .fuel-ok / .fuel-calc in assets/theme.css).
import { useUiStore } from '../stores/ui';

const es = () => useUiStore().locale === 'es';
const tr = (en, sp) => (es() ? sp : en);
const fmt = v => 'S/ ' + Number(v || 0).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Class of one departure's fuel: src = validated | typed | estimated | null. */
export function fuelCls(src) {
  if (!src) return '';
  return src === 'validated' ? 'fuel-ok' : 'fuel-calc';
}

/** Class of a sum: blue only when all of it is validated. */
export function fuelSumCls(validated, total) {
  const t = Number(total || 0);
  if (!t) return '';
  return Number(validated || 0) >= t - 0.5 ? 'fuel-ok' : 'fuel-calc';
}

/** Popup text of one departure's fuel. */
export function fuelTip(src, typed) {
  if (src === 'validated') {
    return tr('Validated: Repsol fleet card loads of this bus', 'Validado: cargas de la tarjeta de flota Repsol de este bus')
      + (typed != null ? tr(` (typed by hand: ${fmt(typed)})`, ` (digitado a mano: ${fmt(typed)})`) : '');
  }
  if (src === 'typed') return tr('Typed by hand, not validated with Repsol', 'Digitado a mano, no validado con Repsol');
  if (src === 'estimated') return tr('Calculated (the bus\'s cost per km x the route\'s km), not validated', 'Calculado (costo por km del bus x km de la ruta), no validado');
  return '';
}

/** Popup text of a sum. */
export function fuelSumTip(validated, total) {
  const t = Number(total || 0);
  if (!t) return '';
  const v = Number(validated || 0);
  if (v >= t - 0.5) return tr('All validated with Repsol\'s loads', 'Todo validado con las cargas de Repsol');
  return tr(`Validated with Repsol: ${fmt(v)} of ${fmt(t)}; the rest typed or calculated`, `Validado con Repsol: ${fmt(v)} de ${fmt(t)}; el resto digitado o calculado`);
}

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
export const fuelLegend = () => tr('Fuel: blue = validated with Repsol; red = typed or calculated', 'Combustible: azul = validado con Repsol; rojo = digitado o calculado');
