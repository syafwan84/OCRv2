/**
 * Per-request state that the PHP app keeps in superglobals ($_GET, $_POST,
 * $_SESSION, $_SERVER) and in class statics. A Worker isolate serves many
 * requests concurrently, so module-level variables would leak between users;
 * AsyncLocalStorage gives every request its own copy instead, which lets the
 * ported classes keep their PHP shape (Auth.user(), Flash.take(), …).
 */

import { AsyncLocalStorage } from 'node:async_hooks';

export type PhpValue = string | PhpArray;
export interface PhpArray { [key: string]: PhpValue }

export interface Session {
  [key: string]: unknown;
}

export interface RequestContext {
  env: Env;
  request: Request;
  url: URL;
  method: string;
  /** $_GET */
  get: PhpArray;
  /** $_POST */
  post: PhpArray;
  /** $_SESSION */
  session: Session;
  /** Session id from the cookie, or null before one is issued. */
  sessionId: string | null;
  /** Set when session_destroy() was called this request. */
  sessionDestroyed: boolean;
  /** Set when session_regenerate_id() was called this request. */
  sessionRegenerated: boolean;
  /** $_SERVER['REMOTE_ADDR'] */
  remoteAddr: string | null;
  /** Extra headers (Set-Cookie etc.) added to whatever response is produced. */
  headers: Headers;
  /** Request-scoped caches that the PHP code keeps in class statics. */
  cache: Map<string, unknown>;
}

const storage = new AsyncLocalStorage<RequestContext>();

export function runWithContext<T>(ctx: RequestContext, fn: () => Promise<T>): Promise<T> {
  return storage.run(ctx, fn);
}

export function ctx(): RequestContext {
  const c = storage.getStore();
  if (!c) {
    throw new Error('No request context — called outside a request.');
  }
  return c;
}

export const env    = (): Env => ctx().env;
export const $_GET  = (): PhpArray => ctx().get;
export const $_POST = (): PhpArray => ctx().post;
export const $_SESSION = (): Session => ctx().session;

/**
 * Parse urlencoded/multipart form fields into PHP's nested shape, so
 * `rehab[Speech][baseline]` and `risk_factors[]` arrive exactly as $_POST would.
 */
export function parsePhpForm(entries: Iterable<[string, string]>): PhpArray {
  const out: PhpArray = {};

  for (const [rawKey, value] of entries) {
    const m = /^([^[\]]+)((?:\[[^\]]*\])*)$/.exec(rawKey);
    if (!m) {
      out[rawKey] = value;
      continue;
    }

    const path = [m[1]!, ...[...m[2]!.matchAll(/\[([^\]]*)\]/g)].map((x) => x[1]!)];
    let node: PhpArray = out;

    for (let i = 0; i < path.length; i++) {
      let key = path[i]!;
      const last = i === path.length - 1;

      if (key === '') {
        // PHP's "append": next integer key.
        key = String(Object.keys(node).filter((k) => /^\d+$/.test(k)).length);
      }

      if (last) {
        node[key] = value;
      } else {
        const next = node[key];
        if (typeof next !== 'object') {
          node[key] = {};
        }
        node = node[key] as PhpArray;
      }
    }
  }

  return out;
}
