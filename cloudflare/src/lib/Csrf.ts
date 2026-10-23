/**
 * Port of src/Csrf.php — per-session CSRF token. Every state-changing POST
 * must carry it.
 */

import { $_POST, $_SESSION } from '../context';
import { abort } from '../http';
import { Raw, html } from './Html';

export const Csrf = {
  token(): string {
    const session = $_SESSION();
    if (!session.csrf_token) {
      session.csrf_token = [...crypto.getRandomValues(new Uint8Array(32))]
        .map((b) => b.toString(16).padStart(2, '0'))
        .join('');
    }
    return session.csrf_token as string;
  },

  field(): Raw {
    return html`<input type="hidden" name="csrf_token" value="${Csrf.token()}">`;
  },

  verify(): void {
    const submitted = $_POST().csrf_token ?? '';
    const expected = Csrf.token();
    if (typeof submitted !== 'string' || !timingSafeEqual(expected, submitted)) {
      abort(419, '419 — Session expired or invalid request token. Go back and try again.');
    }
  },
};

/** hash_equals() */
function timingSafeEqual(a: string, b: string): boolean {
  if (a.length !== b.length) return false;
  let diff = 0;
  for (let i = 0; i < a.length; i++) {
    diff |= a.charCodeAt(i) ^ b.charCodeAt(i);
  }
  return diff === 0;
}
