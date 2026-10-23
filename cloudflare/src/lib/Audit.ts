/**
 * Port of src/Audit.php — append-only trail of who changed what. Nothing in the
 * app ever updates or deletes these rows.
 */

import { ctx } from '../context';
import { Auth } from './Auth';
import { Database, type Row } from './Database';
import { now } from './Php';

export const Audit = {
  async record(action: string, entity: string, entityId: number | null = null, details: string | null = null): Promise<void> {
    const user = Auth.user();

    await Database.insert('audit_log', {
      user_id:    user?.id ?? null,
      username:   user?.username ?? null,
      action,
      entity,
      entity_id:  entityId,
      details,
      ip_address: ctx().remoteAddr,
      created_at: now(),
    });
  },

  async recent(limit = 50): Promise<Row[]> {
    limit = Math.max(1, Math.min(500, limit));
    return Database.all(`SELECT * FROM audit_log ORDER BY id DESC LIMIT ${limit}`);
  },
};
