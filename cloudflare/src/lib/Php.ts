/**
 * The handful of PHP semantics the ported code relies on, so call sites can
 * stay line-for-line comparable with the PHP trunk:
 *
 *   empty($x)          -> empty(x)
 *   $a ?: $b           -> elvis(a, b)
 *   round($x, $d)      -> round(x, d)          (half away from zero)
 *   echo $float        -> phpStr(x)            (precision 14, "11" not "11.0")
 *   date('Y-m-d')      -> today()
 *   date('Y-m-d H:i:s')-> now()
 *   strtotime($ymd)    -> strtotime(ymd)       (seconds, or null)
 *   date($fmt, $ts)    -> date(fmt, ts)
 *
 * Dates are evaluated in the registry's timezone, Asia/Kuala_Lumpur (UTC+8,
 * no daylight saving), exactly as config.php sets date_default_timezone_set().
 */

export const TZ_OFFSET_SECONDS = 8 * 3600;

/** PHP empty(): null, false, 0, 0.0, '', '0', [] and {} are all empty. */
export function empty(value: unknown): boolean {
  if (value === undefined || value === null || value === false) return true;
  if (value === 0 || value === '' || value === '0') return true;
  if (typeof value === 'number' && Number.isNaN(value)) return false;
  if (Array.isArray(value)) return value.length === 0;
  if (typeof value === 'object') return Object.keys(value as object).length === 0;
  return false;
}

/** PHP `$a ?: $b`. */
export function elvis<A, B>(a: A, b: B): A | B {
  return empty(a) ? b : a;
}

/** PHP round(): half away from zero, with float pre-rounding. */
export function round(value: number, decimals = 0): number {
  const f = 10 ** decimals;
  const scaled = Number((Math.abs(value) * f).toPrecision(15));
  return (Math.sign(value) * Math.round(scaled)) / f;
}

/** How PHP echoes a scalar: floats at precision 14, true as "1", null/false as "". */
export function phpStr(value: unknown): string {
  if (value === null || value === undefined || value === false) return '';
  if (value === true) return '1';
  if (typeof value === 'number') {
    if (Number.isInteger(value)) return String(value);
    if (!Number.isFinite(value)) return value > 0 ? 'INF' : (value < 0 ? '-INF' : 'NAN');
    return String(Number(value.toPrecision(14)));
  }
  return String(value);
}

/** Current Unix time in seconds — time(). */
export function time(): number {
  return Math.floor(Date.now() / 1000);
}

/** A Date whose UTC fields read as Kuala Lumpur wall-clock time for $ts. */
function wall(ts: number): Date {
  return new Date((ts + TZ_OFFSET_SECONDS) * 1000);
}

const pad = (n: number, w = 2) => String(n).padStart(w, '0');
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/**
 * PHP date() for the format characters this app uses:
 * Y y m n d j M H i s and literal characters.
 */
export function date(format: string, ts: number = time()): string {
  const d = wall(ts);
  let out = '';
  for (const ch of format) {
    switch (ch) {
      case 'Y': out += d.getUTCFullYear(); break;
      case 'y': out += pad(d.getUTCFullYear() % 100); break;
      case 'm': out += pad(d.getUTCMonth() + 1); break;
      case 'n': out += d.getUTCMonth() + 1; break;
      case 'd': out += pad(d.getUTCDate()); break;
      case 'j': out += d.getUTCDate(); break;
      case 'M': out += MONTHS[d.getUTCMonth()]; break;
      case 'H': out += pad(d.getUTCHours()); break;
      case 'i': out += pad(d.getUTCMinutes()); break;
      case 's': out += pad(d.getUTCSeconds()); break;
      default:  out += ch;
    }
  }
  return out;
}

export const today = (): string => date('Y-m-d');
export const now   = (): string => date('Y-m-d H:i:s');

/**
 * strtotime() for absolute 'Y-m-d' / 'Y-m-d H:i:s' strings in local time.
 * Out-of-range days roll over exactly as PHP's do (2025-02-30 -> 2025-03-02).
 * Returns null where PHP returns false.
 */
export function strtotime(value: string | null | undefined): number | null {
  if (!value) return null;
  const m = /^\s*(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?\s*$/.exec(value);
  if (!m) return null;
  const [, y, mo, d, h = '0', mi = '0', s = '0'] = m;
  if (Number(mo) > 12 || Number(d) > 31) return null;
  const utc = Date.UTC(Number(y), Number(mo) - 1, Number(d), Number(h), Number(mi), Number(s)) / 1000;
  return utc - TZ_OFFSET_SECONDS;
}

/** strtotime("$date +N days") / strtotime("+N days") as a timestamp. */
export function addDays(ts: number, days: number): number {
  return ts + days * 86400;
}

/**
 * strtotime("… +N months") / ("-N months"): PHP keeps the day-of-month and lets
 * it overflow into the next month (Jan 31 +1 month = Mar 3), as Date.UTC does.
 */
export function addMonths(ts: number, months: number): number {
  const d = wall(ts);
  const shifted = Date.UTC(
    d.getUTCFullYear(), d.getUTCMonth() + months, d.getUTCDate(),
    d.getUTCHours(), d.getUTCMinutes(), d.getUTCSeconds()
  ) / 1000;
  return shifted - TZ_OFFSET_SECONDS;
}

/** ucfirst() */
export const ucfirst = (s: string): string => s.charAt(0).toUpperCase() + s.slice(1);

/** number_format($n, $decimals) with PHP's default separators. */
export function numberFormat(value: number, decimals = 0): string {
  const fixed = round(value, decimals).toFixed(decimals);
  const [int, frac] = fixed.split('.');
  const grouped = int!.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  return frac ? `${grouped}.${frac}` : grouped;
}

/** (int) cast of a mixed value. */
export function intval(value: unknown): number {
  if (typeof value === 'number') return Math.trunc(value);
  if (typeof value === 'boolean') return value ? 1 : 0;
  const n = parseInt(String(value ?? ''), 10);
  return Number.isNaN(n) ? 0 : n;
}

/** (float) cast of a mixed value. */
export function floatval(value: unknown): number {
  if (typeof value === 'number') return value;
  const n = parseFloat(String(value ?? ''));
  return Number.isNaN(n) ? 0 : n;
}
