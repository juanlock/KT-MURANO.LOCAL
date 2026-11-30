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

/** Validated soles of a list of departures (TransportProfit rows: costs.fuel + fuel_src). */
export function fuelValidatedOf(trips) {
  return (trips || []).reduce((s, t) => s + (t.fuel_src === 'validated' ? Number(t.costs?.fuel || 0) : 0), 0);
}

/** The legend shown under a table with fuel. */
export const fuelLegend = () => tr('Fuel: blue = validated with Repsol; red = typed or calculated', 'Combustible: azul = validado con Repsol; rojo = digitado o calculado');
