/**
 * One fixed colour per KPI metric (user's convention, 2026-12-04): the same card — e.g. "Ventas", "Ingresos", "Ganancia" —
 * looks identical (colour, background, text size) on EVERY board. The KPI cards keep the soft tint (that is the standard for
 * cards); only the HUE is fixed here, by the card's label, not by its position. Colours come from the Turismo palette
 * (resources/src/assets/theme.css, the same list). A label not in the map gets a stable colour from its own text, so it is
 * at least consistent for that label across boards.
 */
const C = {
  primary: '#4B49AC', softblue: '#98BDFF', green: '#00CC00', danger: '#F3797E',
  neutral: '#0DCAF0', info: '#17A2B8', cyan: '#4BCBEB', purple: '#A05AFF', teal: '#1BCFB4', violet: '#9E58FF',
};

// Normalised metric key -> colour. Both Spanish and English, and the common variants seen on the boards.
const MAP = {
  // Profit / result: the headline, primary colour.
  ganancia: C.primary, profit: C.primary, utilidad: C.primary, resultado: C.primary, rentabilidad: C.primary,
  // Income / sales: green (positive).
  ingresos: C.green, ingreso: C.green, income: C.green, ventas: C.green, sales: C.green,
  // Costs / expenses: red (negative).
  egresos: C.danger, gastos: C.danger, costos: C.danger, costo: C.danger, costs: C.danger, expenses: C.danger,
  'faltan datos': C.danger, 'data missing': C.danger, reclamos: C.danger, complaints: C.danger,
  // Fuel / tolls: violet.
  combustible: C.violet, fuel: C.violet, peaje: C.violet, peajes: C.violet, tolls: C.violet,
  // Trips / departures: info.
  viajes: C.info, trips: C.info, salidas: C.info, departures: C.info,
  // Occupancy: teal.
  ocupacion: C.teal, occupancy: C.teal,
  // Passengers / tickets: cyan.
  pasajeros: C.cyan, passengers: C.cyan, pasajes: C.cyan, tickets: C.cyan, boletos: C.cyan,
  // Parcels / due dates / alerts: purple.
  encomiendas: C.purple, parcels: C.purple, vencimientos: C.purple, alerts: C.purple, alertas: C.purple,
};

const FALLBACK = [C.primary, C.green, C.info, C.cyan, C.teal, C.purple, C.violet, C.softblue];

function norm(s) {
  return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/\s+/g, ' ').trim();
}

/** The fixed colour (hex) for a card whose label/metric is `label`. */
export function metricColor(label) {
  const k = norm(label);
  if (MAP[k]) return MAP[k];
  // A label like "Ingresos de hoy" / "Costos de flota del período": match by its leading words.
  for (const key of Object.keys(MAP)) {
    if (k === key || k.startsWith(key + ' ')) return MAP[key];
  }
  // Deterministic fallback so an unmapped label is still the same colour on every board.
  let h = 0;
  for (let i = 0; i < k.length; i++) h = (h * 31 + k.charCodeAt(i)) >>> 0;
  return FALLBACK[h % FALLBACK.length];
}

export const METRIC_PALETTE = C;
