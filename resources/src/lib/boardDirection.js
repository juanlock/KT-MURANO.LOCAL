/**
 * Which direction the boards show (user, 2026-12-01: "dale la opción de ver solo Lima a Chiclayo, Chiclayo a Lima o both
 * (defecto), como un botón en todos los tableros, porque al pasarlo a PDF es difícil de leer"): one value for every board,
 * set from the Dashboard's tab bar; 'all' (default on each visit), 'lima' (Lima -> Chiclayo) or 'chiclayo' (Chiclayo -> Lima).
 * Boards with the two directions (Ventas, Programación, Mando) show only the picked one, at full width.
 */
import { ref } from 'vue';

export const boardDir = ref('all');
export const showSide = side => boardDir.value === 'all' || boardDir.value === side;
// The boards that have the two directions (the button shows only on them).
// Producción added 2026-12-04 (its Lima -> Chiclayo / Chiclayo -> Lima split had no button).
// Rentabilidad added 2026-12-04 (sections by direction, like Producción).
export const DIR_BOARDS = ['transport_daysales', 'transport_programming', 'transport_outlook', 'transport_production', 'transport_profit'];
