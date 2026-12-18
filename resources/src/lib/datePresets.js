/**
 * The quick date-range presets shared by Sales, Purchases, POS Sales, the
 * Payments report and the Dashboard (the button row + "Start date / to"
 * keycard). One list so every page offers the same buttons in the same order.
 * Weeks run Monday-Sunday, like the booking calendar.
 */
import dayjs from 'dayjs';
import { computed, ref } from 'vue';

/**
 * "Día" (user's rule, 2026-11-24): one day picked on a calendar, between the Start/End dates and "All", with ‹ › to go
 * to the day before / after (DayPresetControl.vue). The picked day lives here, so presetRange('day') -- used by every
 * page's own applyPreset() -- returns it without the pages knowing about it.
 */
export const pickedDay = ref(dayjs().format('YYYY-MM-DD'));

/**
 * The standard date filter (user, 2026-12-18): HOY in the middle; to its left the past going away from today (Ayer, Semana
 * pasada = the 7 days up to today, Mes pasado, Año pasado), to its right what is coming (Mañana, Sig. semana = today + 7
 * days, Resto del mes = today to the month's end); apart on the far left Todo (may take a while), Este año and Este mes
 * (both up to today); "Rango" (any dates) at the end. `group`: wide | past | today | future -- this order is the screen's.
 */
export const DATE_PRESETS = [
  { value: 'day', labelKey: 'Day' },
  { value: 'all', labelKey: 'All', group: 'wide' },
  { value: 'year', labelKey: 'This_Year', group: 'wide' },
  { value: 'month', labelKey: 'This_Month', group: 'wide' },
  { value: 'last_year', labelKey: 'Last_Year', group: 'past' },
  { value: 'last_month', labelKey: 'Last_Month', group: 'past' },
  { value: 'last7', labelKey: 'DP_PastWeek', group: 'past' },
  { value: 'yesterday', labelKey: 'DP_Yesterday', group: 'past' },
  { value: 'today', labelKey: 'Today', group: 'today' },
  { value: 'tomorrow', labelKey: 'DP_Tomorrow', group: 'future' },
  { value: 'next7', labelKey: 'DP_NextWeek', group: 'future' },
  { value: 'rest_month', labelKey: 'DP_RestMonth', group: 'future' },
];

const mondayOf = d => d.subtract((d.day() + 6) % 7, 'day').startOf('day');

/** [from, to] as dayjs values for a preset ([null, null] for "all" / unknown). */
export function presetRange(preset, now = dayjs()) {
  switch (preset) {
    case 'day': {
      const d = dayjs(pickedDay.value || now);
      return [d.startOf('day'), d.endOf('day')];
    }
    // Este año / Este mes = from the 1st up to today (user, 2026-12-18).
    case 'year':
      return [now.startOf('year'), now.endOf('day')];
    case 'month':
      return [now.startOf('month'), now.endOf('day')];
    case 'yesterday': {
      const d = now.subtract(1, 'day');
      return [d.startOf('day'), d.endOf('day')];
    }
    case 'tomorrow': {
      const d = now.add(1, 'day');
      return [d.startOf('day'), d.endOf('day')];
    }
    // Today to the month's last day (user, 2026-12-18: "si estamos 18, del 18 a fin de mes").
    case 'rest_month':
      return [now.startOf('day'), now.endOf('month')];
    case 'week': {
      const m = mondayOf(now);
      return [m, m.add(6, 'day').endOf('day')];
    }
    case 'today':
      return [now.startOf('day'), now.endOf('day')];
    // 7 days back / ahead, both counting today (user, 2026-12-04).
    case 'last7':
      return [now.subtract(6, 'day').startOf('day'), now.endOf('day')];
    case 'next7':
      return [now.startOf('day'), now.add(6, 'day').endOf('day')];
    case 'last_week': {
      const m = mondayOf(now).subtract(7, 'day');
      return [m, m.add(6, 'day').endOf('day')];
    }
    case 'last_month': {
      const m = now.subtract(1, 'month');
      return [m.startOf('month'), m.endOf('month')];
    }
    case 'last_year': {
      const y = now.subtract(1, 'year');
      return [y.startOf('year'), y.endOf('year')];
    }
    default:
      return [null, null];
  }
}

/** Same as presetRange, as 'YYYY-MM-DD' strings ('' for open ends). */
export function presetDates(preset) {
  const [a, b] = presetRange(preset);
  return { from: a ? a.format('YYYY-MM-DD') : '', to: b ? b.format('YYYY-MM-DD') : '' };
}

/**
 * v-model for PresetRangeFilter on a page that keeps its dates as two
 * 'YYYY-MM-DD' strings (from / to, '' = open): read(): [from, to],
 * write(from, to). Null range <-> both ''.
 *   const range = rangeModel(() => [f.value.from, f.value.to], (a, b) => { f.value.from = a; f.value.to = b; });
 */
export function rangeModel(read, write) {
  return computed({
    get: () => {
      const [a, b] = read();
      return a || b ? [a || b, b || a] : null;
    },
    set: r => write(r ? r[0] : '', r ? r[1] : ''),
  });
}

/**
 * The preset a 'YYYY-MM-DD' range is ('all' when both ends are empty), or
 * null for a hand-edited custom range -- so a page whose Start/End dates were
 * edited shows no preset button active, and one typed back to e.g. this
 * month's dates lights "This Month" again.
 */
export function presetOf(from, to) {
  if (!from && !to) return 'all';
  // "Hoy" first: on the 1st "Este mes" is also today, on the last day "Resto del mes" too.
  const today = presetDates('today');
  if (today.from === from && today.to === to) return 'today';
  const hit = DATE_PRESETS.find(p => {
    if (p.value === 'all' || p.value === 'day') return false;
    const d = presetDates(p.value);
    return d.from === from && d.to === to;
  });
  if (hit) return hit.value;
  // Any other single day = "Día" on that day (today stays "Hoy").
  if (from && from === to) {
    pickedDay.value = from;
    return 'day';
  }
  return null;
}

/** ‹ / › on "Día": the picked day moved by n days, as 'YYYY-MM-DD'. */
export function shiftPickedDay(n) {
  pickedDay.value = dayjs(pickedDay.value || undefined).add(n, 'day').format('YYYY-MM-DD');
  return pickedDay.value;
}
