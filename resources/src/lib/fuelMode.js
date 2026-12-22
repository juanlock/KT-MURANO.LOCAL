// "Real / Por km" selector of the profit boards (2026-12-21, the user: a client may want Repsol's real figure, not the amber).
// km = each departure's fuel calculated per km (amber); real = each Repsol load whole on the bus's next departure (blue).
// Kept in the browser and shared by every board that shows it.
import { ref } from 'vue';

const KEY = 'murano_fuel_mode';
export const fuelMode = ref(localStorage.getItem(KEY) === 'real' ? 'real' : 'km');
export function setFuelMode(m) {
  fuelMode.value = m === 'real' ? 'real' : 'km';
  localStorage.setItem(KEY, fuelMode.value);
}
/** Extra query params of a board request. */
export const fuelParam = () => (fuelMode.value === 'real' ? { fuel_mode: 'real' } : {});
