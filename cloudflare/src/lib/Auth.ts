/**
 * Port of src/Auth.php — session-backed authentication with three roles.
 *
 *   admin     — everything, including user management
 *   clinician — create and edit clinical records
 *   viewer    — read-only access to dashboards and lists
 */

import { $_SESSION } from '../context';
import { config } from '../config';
import { abort, redirect } from '../http';
import { Audit } from './Audit';
import { Database } from './Database';
import { DUMMY_HASH, passwordHash, passwordNeedsRehash, passwordVerify } from './Password';
import { date, time, strtotime } from './Php';
import { sessionDestroy, sessionRegenerateId } from './Session';
import { Support } from './Support';

export interface SessionUser {
  id: number;
  username: string;
  full_name: string;
  role: string;
}

export const Auth = {
  ROLES: ['admin', 'clinician', 'viewer'],

  /** Called once per request after session_start(): applies the idle timeout. */
  boot(): void {
    const session = $_SESSION();
    const lifetime = config.session.lifetime;
    if (typeof session.last_active === 'number' && time() - session.last_active > lifetime) {
      Auth.logout();
      return;
    }
    session.last_active = time();
  },

  /**
   * Verify credentials and start an authenticated session.
   * Returns null on success, or a human-readable error message.
   */
  async attempt(username: string, password: string): Promise<string | null> {
    const user = await Database.one('SELECT * FROM users WHERE username = ?', [username]);

    // Always run a hash comparison so a missing user takes the same time as a wrong password.
    const hash: string = user?.password_hash ?? DUMMY_HASH;

    if (user && user.locked_until !== null && (strtotime(user.locked_until) ?? 0) > time()) {
      const minutes = Math.ceil(((strtotime(user.locked_until) ?? 0) - time()) / 60);
      return `Account temporarily locked. Try again in ${minutes} minute(s).`;
    }

    if (!(await passwordVerify(password, hash)) || !user) {
      if (user) {
        await Auth.registerFailure(user);
      }
      return 'Invalid username or password.';
    }

    if (passwordNeedsRehash(hash)) {
      await Database.update('users', { password_hash: await passwordHash(password) }, 'id', user.id);
    }

    await Database.update('users', { failed_logins: 0, locked_until: null }, 'id', user.id);

    sessionRegenerateId();
    const session = $_SESSION();
    session.user = {
      id: Number(user.id),
      username: user.username,
      full_name: user.full_name,
      role: user.role,
    } satisfies SessionUser;
    session.last_active = time();

    await Audit.record('login', 'user', Number(user.id));

    return null;
  },

  async registerFailure(user: Record<string, any>): Promise<void> {
    const attempts = Number(user.failed_logins) + 1;
    const max = config.security.max_login_attempts;

    const data: Record<string, unknown> = { failed_logins: attempts };
    if (attempts >= max) {
      data.locked_until = date('Y-m-d H:i:s', time() + config.security.lockout_seconds);
      data.failed_logins = 0;
    }

    await Database.update('users', data, 'id', user.id);
  },

  logout(): void {
    sessionDestroy();
  },

  user(): SessionUser | null {
    return ($_SESSION().user as SessionUser | undefined) ?? null;
  },

  check(): boolean {
    return $_SESSION().user !== undefined;
  },

  role(): string {
    return Auth.user()?.role ?? 'guest';
  },

  /** Clinicians and admins may write; viewers may not. */
  canEdit(): boolean {
    return ['admin', 'clinician'].includes(Auth.role());
  },

  isAdmin(): boolean {
    return Auth.role() === 'admin';
  },

  /** Redirect to login unless authenticated. */
  requireLogin(): void {
    if (!Auth.check()) {
      redirect(Support.url('login'));
    }
  },

  /** Abort with 403 unless the user may write. */
  requireEdit(): void {
    Auth.requireLogin();
    if (!Auth.canEdit()) {
      abort(403, '403 — Your account has read-only access.');
    }
  },

  requireAdmin(): void {
    Auth.requireLogin();
    if (!Auth.isAdmin()) {
      abort(403, '403 — Administrator access required.');
    }
  },
};
