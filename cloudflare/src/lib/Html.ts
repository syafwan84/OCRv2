/**
 * Template helper standing in for PHP's `<?= ?>` tags.
 *
 *   html`<p>${value}</p>`   escapes `value` like <?= Support::e($value) ?>
 *   raw(markup)             passes trusted markup through, like <?= $content ?>
 *
 * Anything that already returns HTML (Form.*, Csrf.field(), View.partial(),
 * nested html``) is a Raw and is never escaped twice. Arrays are joined, and
 * null / undefined / false render as nothing, like an empty echo.
 */

import { phpStr } from './Php';

export class Raw {
  constructor(public readonly value: string) {}
  toString(): string {
    return this.value;
  }
}

export const raw = (markup: string): Raw => new Raw(markup);

export function escape(value: unknown): string {
  return phpStr(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function render(value: unknown): string {
  if (value instanceof Raw) return value.value;
  if (Array.isArray(value)) return value.map(render).join('');
  return escape(value);
}

export function html(strings: TemplateStringsArray, ...values: unknown[]): Raw {
  let out = strings[0]!;
  for (let i = 0; i < values.length; i++) {
    out += render(values[i]) + strings[i + 1]!;
  }
  return new Raw(out);
}
