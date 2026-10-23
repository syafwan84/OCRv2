/**
 * PHP's native file sessions, rebuilt on a D1 `sessions` table: the request
 * loads $_SESSION from the cookie's id at the start and writes it back at the
 * end, the same lifecycle as session_start() / session_write_close().
 */

import { ctx, type RequestContext } from '../context';
import { config } from '../config';

const ID_PATTERN = /^[a-f0-9]{64}$/;

function newId(): string {
  return [...crypto.getRandomValues(new Uint8Array(32))]
    .map((b) => b.toString(16).padStart(2, '0'))
    .join('');
}

function readCookie(request: Request, name: string): string | null {
  const header = request.headers.get('Cookie') ?? '';
  for (const part of header.split(';')) {
    const [k, ...v] = part.trim().split('=');
    if (k === name) {
      return decodeURIComponent(v.join('='));
    }
  }
  return null;
}

function cookie(value: string, maxAge?: number): string {
  const parts = [
    `${config.session.name}=${value}`,
    'Path=/',
    'HttpOnly',
    'SameSite=Lax',
  ];
  if (config.session.secure_cookie) parts.push('Secure');
  if (maxAge !== undefined) parts.push(`Max-Age=${maxAge}`);
  return parts.join('; ');
}

/** session_start() */
export async function sessionStart(c: RequestContext): Promise<void> {
  const id = readCookie(c.request, config.session.name);
  if (id && ID_PATTERN.test(id)) {
    const row = await c.env.DB
      .prepare('SELECT data FROM sessions WHERE id = ? AND expires_at > ?')
      .bind(id, Math.floor(Date.now() / 1000))
      .first<{ data: string }>();
    if (row) {
      c.sessionId = id;
      c.session = JSON.parse(row.data);
      return;
    }
  }
  c.sessionId = null;
  c.session = {};
}

/** session_regenerate_id(true) */
export function sessionRegenerateId(): void {
  ctx().sessionRegenerated = true;
}

/** session_destroy() — also expires the cookie, as Auth::logout() does. */
export function sessionDestroy(): void {
  const c = ctx();
  c.sessionDestroyed = true;
  c.session = {};
}

/** session_write_close(): persist and set the cookie on the outgoing response. */
export async function sessionWriteClose(c: RequestContext): Promise<void> {
  const nowSec = Math.floor(Date.now() / 1000);

  if (c.sessionDestroyed) {
    if (c.sessionId) {
      await c.env.DB.prepare('DELETE FROM sessions WHERE id = ?').bind(c.sessionId).run();
    }
    c.sessionId = null;
    // Something was stored after the destroy (e.g. the login form's CSRF token
    // after an idle timeout): carry on with a brand-new session instead.
    if (Object.keys(c.session).length === 0) {
      c.headers.append('Set-Cookie', cookie('', 0));
      return;
    }
  }

  let id = c.sessionId;
  if (c.sessionRegenerated || id === null) {
    if (id !== null) {
      await c.env.DB.prepare('DELETE FROM sessions WHERE id = ?').bind(id).run();
    }
    id = newId();
    c.headers.append('Set-Cookie', cookie(id));
    // Opportunistic clean-up of idle sessions whenever a new one is issued.
    await c.env.DB.prepare('DELETE FROM sessions WHERE expires_at <= ?').bind(nowSec).run();
  }

  await c.env.DB
    .prepare(
      `INSERT INTO sessions (id, data, expires_at) VALUES (?, ?, ?)
       ON CONFLICT(id) DO UPDATE SET data = excluded.data, expires_at = excluded.expires_at`
    )
    .bind(id, JSON.stringify(c.session), nowSec + config.session.lifetime)
    .run();
}
