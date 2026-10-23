/**
 * Port of src/Support.php — escaping, formatting and small statistical helpers.
 *
 * e(), show() and date() return Raw (already-escaped HTML), so they can be
 * dropped straight into an html`` template without being escaped twice.
 */

import { Raw, escape, raw } from './Html';
import { date as phpDate, empty, round, strtotime } from './Php';

export const Support = {
  /** Escape for HTML text/attribute context. */
  e(value: unknown): Raw {
    return raw(escape(value ?? ''));
  },

  /** Build an internal URL: url('patients', {action: 'edit', id: 3}). */
  url(page: string, params: Record<string, unknown> = {}): string {
    const query = new URLSearchParams();
    query.append('page', page);
    for (const [key, value] of Object.entries(params)) {
      if (key === 'page' || value === null || value === undefined) continue;
      query.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
    }
    return 'index.php?' + query.toString();
  },

  /** Render a value, or an em dash when it is empty. */
  show(value: unknown, emptyText = '—'): Raw {
    const v = typeof value === 'string' ? value.trim() : value;
    return (v === null || v === undefined || v === '') ? raw(escape(emptyText)) : raw(escape(v));
  },

  date(value: string | null | undefined, emptyText = '—'): Raw {
    if (!value) {
      return raw(escape(emptyText));
    }
    const ts = strtotime(value);
    return ts === null ? raw(escape(value)) : raw(phpDate('d M Y', ts));
  },

  /**
   * Whole days from `from` to `to`. Null when either date is missing or
   * unparseable, so callers can distinguish "not applicable" from "zero days".
   */
  daysBetween(from: string | null | undefined, to: string | null | undefined): number | null {
    if (!from || !to) {
      return null;
    }
    const a = strtotime(from);
    const b = strtotime(to);
    if (a === null || b === null) {
      return null;
    }
    return Math.floor((b - a) / 86400);
  },

  median(values: Array<number | null | undefined>): number | null {
    const list = values.filter((v): v is number => v !== null && v !== undefined).sort((a, b) => a - b);
    if (list.length === 0) {
      return null;
    }
    const mid = Math.floor(list.length / 2);
    return list.length % 2 === 1 ? list[mid]! : (list[mid - 1]! + list[mid]!) / 2;
  },

  /** Percentage of part out of total, guarding against division by zero. */
  percent(part: number, total: number, decimals = 0): number | null {
    if (total <= 0) {
      return null;
    }
    return round((part / total) * 100, decimals);
  },

  /** Clamp a bar width to a sane 0–100 range. */
  barWidth(percent: number | null | undefined): number {
    return Math.max(0, Math.min(100, Number(percent ?? 0)));
  },

  /**
   * Compare a measured interval against its target and return a badge class.
   * Lower is better for all care-pathway intervals.
   */
  intervalBadge(actual: number | null | undefined, target: number): string {
    if (actual === null || actual === undefined) {
      return 'badge';
    }
    if (actual <= target) {
      return 'badge green';
    }
    if (actual <= target * 1.2) {
      return 'badge orange';
    }
    return 'badge red';
  },

  /** Body-mass index from weight (kg) and height (cm), or null if either is missing. */
  bmi(weightKg: unknown, heightCm: unknown): number | null {
    const w = Support.floatOrNull(weightKg);
    const h = Support.floatOrNull(heightCm);
    if (w === null || h === null || h <= 0) {
      return null;
    }
    return round(w / ((h / 100) ** 2), 1);
  },

  /** Badge colour class for a patient's care status. */
  statusColour(status: string | null | undefined): string {
    switch (status) {
      case 'Surveillance':     return 'green';
      case 'MDT pending':      return 'orange';
      case 'Awaiting biopsy':  return 'yellow';
      case 'Surgery planned':
      case 'Treatment due':    return 'teal';
      case 'Adjuvant therapy': return 'blue';
      case 'Recurrence':
      case 'Deceased':         return 'red';
      case 'Palliative':       return 'purple';
      default:                 return '';
    }
  },

  /** Split a comma-separated database column into a trimmed list. */
  fromCsv(value: string | null | undefined): string[] {
    if (!value) {
      return [];
    }
    return value.split(',').map((s) => s.trim()).filter((s) => s.length > 0);
  },

  toCsv(values: unknown[]): string {
    return values.map((v) => String(v ?? '').trim()).filter((s) => s.length > 0).join(', ');
  },

  /** Normalise an empty form field to null so dates and numbers stay clean. */
  nullIfBlank(value: unknown): any {
    if (typeof value === 'string') {
      value = value.trim();
    }
    return (value === '' || value === null || value === undefined) ? null : value;
  },

  intOrNull(value: unknown): number | null {
    const v = Support.nullIfBlank(value);
    if (v === null) return null;
    if (typeof v === 'object') return 1; // (int) of a non-empty PHP array
    const n = parseInt(String(v), 10);
    return Number.isNaN(n) ? 0 : n;
  },

  floatOrNull(value: unknown): number | null {
    const v = Support.nullIfBlank(value);
    if (v === null) return null;
    if (typeof v === 'object') return 1;
    const n = parseFloat(String(v));
    return Number.isNaN(n) ? 0 : n;
  },

  /** Accept only a valid YYYY-MM-DD date; anything else becomes null. */
  dateOrNull(value: unknown): string | null {
    const v = Support.nullIfBlank(value);
    if (v === null || typeof v !== 'string') {
      return null;
    }
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v);
    if (!m) {
      return null;
    }
    const [y, mo, d] = [Number(m[1]), Number(m[2]), Number(m[3])];
    const check = new Date(Date.UTC(y, mo - 1, d));
    return check.getUTCFullYear() === y && check.getUTCMonth() === mo - 1 && check.getUTCDate() === d
      ? v
      : null;
  },

  /** PHP empty(), re-exported for views. */
  empty,
};
