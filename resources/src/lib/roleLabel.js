/**
 * A role's name on screen (2026-12-07): roles.name is the key the code looks roles up by (Manager, Doctor...); roles.label
 * is how the company calls it, in Spanish (Turismo: Manager = "Administración"; the hospital: Doctor = "Médico"). Spanish
 * screens show the label when it is set, English ones the name -- the same rule as the Employees list.
 */
import { isSpanish } from './localName';

export const roleLabel = (name, label) => (isSpanish() && label) || name || '';
