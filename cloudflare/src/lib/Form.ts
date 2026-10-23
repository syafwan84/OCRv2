/**
 * Port of src/Form.php — form control builders. Views call these instead of
 * hand-writing inputs, so escaping and the "selected/checked" logic live in
 * exactly one place. Every builder returns Raw HTML.
 */

import { Raw, escape, raw } from './Html';
import { empty, phpStr } from './Php';
import { Support } from './Support';

type Attrs = Record<string, unknown>;
/** A PHP list (['a', 'b']), [value, label] pairs, or a value => label map. */
type Options = ReadonlyArray<string | readonly [string, string]> | Record<string, string>;

const e = (v: unknown) => escape(v ?? '');

function attrs(list: Attrs): string {
  let out = '';
  for (const [key, value] of Object.entries(list)) {
    if (key === 'data-placeholder') {
      continue;
    }
    if (typeof value === 'boolean') {
      out += value ? ' ' + e(key) : '';
      continue;
    }
    out += ` ${e(key)}="${e(value)}"`;
  }
  return out;
}

function wrap(label: string, control: string, name: string): Raw {
  return raw(`<div class="field"><label for="${e(name)}">${e(label)}</label>${control}</div>`);
}

function input(type: string, name: string, value: unknown, list: Attrs): string {
  return `<input type="${e(type)}" id="${e(name)}" name="${e(name)}" value="${e(value)}" class="input"${attrs(list)}>`;
}

export const Form = {
  text(name: string, label: string, value: unknown = '', list: Attrs = {}): Raw {
    return wrap(label, input('text', name, value, list), name);
  },

  date(name: string, label: string, value: unknown = '', list: Attrs = {}): Raw {
    return wrap(label, input('date', name, value, list), name);
  },

  number(name: string, label: string, value: unknown = '', list: Attrs = {}): Raw {
    return wrap(label, input('number', name, value, list), name);
  },

  password(name: string, label: string, list: Attrs = {}): Raw {
    return wrap(label, input('password', name, '', list), name);
  },

  textarea(name: string, label: string, value: unknown = '', list: Attrs = {}): Raw {
    const control = `<textarea id="${e(name)}" name="${e(name)}" class="input" rows="3"${attrs(list)}>${e(value)}</textarea>`;
    return wrap(label, control, name);
  },

  select(name: string, label: string, options: Options, selected: unknown = '', list: Attrs = {}): Raw {
    let out = `<select id="${e(name)}" name="${e(name)}" class="input"${attrs(list)}>`;

    const placeholder = list['data-placeholder'] ?? '— Select —';
    if (empty(list.required)) {
      out += `<option value="">${e(placeholder)}</option>`;
    }

    // Arrays of [value, label] pairs keep their order even with numeric values
    // (a JS object would re-sort integer-like keys, unlike a PHP array).
    const pairs: Array<[string, string]> = Array.isArray(options)
      ? (options as ReadonlyArray<string | readonly [string, string]>).map(
          (o) => (typeof o === 'string' ? [o, o] : [o[0], o[1]])
        )
      : Object.entries(options as Record<string, string>);

    for (const [value, text] of pairs) {
      out += `<option value="${e(value)}"${phpStr(value) === phpStr(selected ?? '') ? ' selected' : ''}>${e(text)}</option>`;
    }

    return wrap(label, out + '</select>', name);
  },

  /** Multi-select rendered as toggle chips backed by real checkboxes. */
  chips(name: string, options: readonly string[], checked: readonly string[], disabled = false): Raw {
    let out = '<div class="chips">';

    for (const option of options) {
      const isChecked = checked.includes(option);
      out += `<label class="chip${isChecked ? ' selected' : ''}"><input type="checkbox" name="${e(name)}[]" value="${e(option)}"${isChecked ? ' checked' : ''}${disabled ? ' disabled' : ''}> ${e(option)}</label>`;
    }

    return raw(out + '</div>');
  },

  /** A read-only field/value pair, matching the chips/field visual style. */
  readonly(label: string, value: unknown): Raw {
    return raw(`<div class="field"><label>${e(label)}</label><div class="value">${Support.show(value).value}</div></div>`);
  },
};
