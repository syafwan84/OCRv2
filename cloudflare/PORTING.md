# Porting guide: PHP trunk → Cloudflare preview

The PHP app at the repo root is the **trunk**, the product that will run on the
hospital's PHP server. `cloudflare/` is a line-for-line TypeScript port of it, so
physicians can review it on Cloudflare (Workers + D1) without a server.

**Every file mirrors a PHP file at the same relative path:**

| PHP trunk | Cloudflare port |
|---|---|
| `public/index.php` | `src/index.ts` |
| `config/config.php` | `src/config.ts` |
| `src/<Class>.php` | `src/lib/<Class>.ts` |
| `views/<path>.php` | `src/views/<path>.ts` (registered in `src/views/registry.ts`) |
| `database/schema.sqlite.sql` | `migrations/0001_schema.sql` (+ a `sessions` table) |
| `public/assets/*` | copied at build time by `npm run assets`, never edited here |

When the trunk changes, port the same diff into the mirrored file: same names,
same order, same comments.

## Running and deploying

Live at https://octracker.tokwanz.com (Worker `octracker`, D1 database `octracker`).

```bash
npm install
npm run dev                                   # local Worker on :8787 with a local D1
npx wrangler d1 migrations apply octracker --local
npm run db:seed-sql                           # seed/seed.sql from ../database/registry.sqlite
npx wrangler d1 execute octracker --local --file seed/seed.sql
npm run deploy                                # copies assets, then wrangler deploy
```

Use `--remote` instead of `--local` to apply migrations or reseed the live
database. Reseeding replaces all live data and issues a new admin password
(written to `seed/credentials.txt`, git-ignored).

## Conventions

### Superglobals → `src/context.ts`
`$_GET`, `$_POST` and `$_SESSION` become `$_GET()`, `$_POST()` and `$_SESSION()`,
which return the current request's objects. Form fields arrive in PHP's nested
shape (`rehab[Speech][baseline]` → `$_POST().rehab.Speech.baseline`).

### `exit` → `src/http.ts`
`header('Location: …'); exit;` → `redirect(url)`.
`http_response_code(403); exit('…')` → `abort(403, '…')`.
Both throw, so code after them doesn't run, as in PHP.

### Everything that touches the database is `async`
`Database::all/one/value/run/insert/update`, `PatientRepository::*` (except
`timeline()` and `timelineSummary()`), `Metrics::*` (except `stageGroup()`,
`riskProfile()`, `completenessFor()`, `treatmentStart()`) and `View::*` all return
Promises. Await them.

### Templates → `src/lib/Html.ts`
A PHP template becomes:

```ts
import type { ViewData } from '../lib/View';
import { html, type Raw } from '../lib/Html';

export default async function view(d: ViewData): Promise<Raw> {
  const { patient, filters } = d;          // PHP's extract($data)
  // …the PHP block at the top of the template, as plain TS…
  return html`
    <h2>${patient.name}</h2>               <!-- <?= Support::e($patient['name']) ?> -->
    ${Form.text('mrn', 'MRN', patient.mrn)} <!-- <?= Form::text(...) ?> -->
    ${await View.partial('partials/x', {})} <!-- <?php View::partial(...) ?> -->
    ${rows.map((r) => html`<li>${r.mrn}</li>`)} <!-- foreach -->
    ${cond ? html`<b>yes</b>` : ''}          <!-- if -->
  `;
}
```

- `${value}` **escapes** (`Support::e`). `null`, `undefined` and `false` print nothing.
  Numbers print the way PHP echoes them (`phpStr`: `11.0` → `11`).
- `Support.e/show/date`, `Form.*`, `Csrf.field()`, `View.partial()` and nested
  `html``…``` return `Raw`, which is inserted as-is (never double-escaped).
- `<?= $content ?>` (trusted markup in a string) → `${raw(content)}`.
- Lists: `${items.map((x) => html`…`)}`. Arrays are joined with no separator.

### PHP semantics → `src/lib/Php.ts`
| PHP | TS |
|---|---|
| `empty($x)` / `!empty($x)` | `empty(x)` / `!empty(x)` (treats `'0'`, `0`, `[]`, `{}` as empty) |
| `$a ?: $b` | `elvis(a, b)` |
| `$a ?? $b` | `a ?? b` |
| `round($x, 1)` | `round(x, 1)` (half away from zero) |
| `number_format($x, 1)` | `numberFormat(x, 1)` |
| `date('Y-m-d')` / `date('Y-m-d H:i:s')` | `today()` / `now()` |
| `date($fmt, $ts)` | `date(fmt, ts)` |
| `strtotime('2025-01-31')` | `strtotime('2025-01-31')` → seconds or `null` |
| `strtotime('+N days')` / `"… +N months"` | `addDays(ts, n)` / `addMonths(ts, n)` |
| `time()` | `time()` |
| `ucfirst`, `(int)`, `(float)` | `ucfirst`, `intval`, `floatval` |
| `count($a)` | `a.length` / `Object.keys(a).length` |
| `array_sum`, `max`, `array_slice` … | plain JS equivalents |

Dates use Asia/Kuala_Lumpur (UTC+8), like `config.php`.

Associative PHP arrays become plain objects; key order is kept for
non-numeric keys. A phase record that doesn't exist is `{}` (PHP `[]`).
`Metrics.siteDistribution()` returns an object sorted by count.

`Form.select()` accepts a list (`['a','b']`), an object (`{value: label}`), or an
array of `[value, label]` pairs. Use pairs when values are numeric, since JS
re-sorts integer-like object keys.

## Deliberate differences from the trunk

- **Passwords:** PBKDF2-SHA256 (WebCrypto) instead of bcrypt, which is too slow
  for a Worker request. The preview database has its own users and hashes.
- **Sessions:** stored in the D1 `sessions` table, not in PHP session files.
- **Transactions:** D1 has no interactive transactions, so `Database.transaction()`
  runs its steps in order without rollback. Each multi-step write is safe to retry.
- **Static files:** served by Workers Static Assets from a copy of `public/assets`.
