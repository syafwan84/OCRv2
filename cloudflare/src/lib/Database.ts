/**
 * Port of src/Database.php onto Cloudflare D1 (SQLite).
 *
 * Same surface as the PDO wrapper — all / one / value / run / insert / update /
 * upsertPhase / transaction — but every call is async. Queries are passed
 * through unchanged; PDO-style named parameters (:name) are rewritten to D1's
 * positional `?` because D1 only binds by position.
 */

import { env } from '../context';

export type Row = Record<string, any>;
export type Params = unknown[] | Record<string, unknown>;

function db(): D1Database {
  return env().DB;
}

/** Rewrite `:name` placeholders to `?`, outside quoted strings. */
function bind(sql: string, params: Params = []): [string, unknown[]] {
  if (Array.isArray(params)) {
    return [sql, params.map(normalise)];
  }

  const args: unknown[] = [];
  let out = '';
  let quote: string | null = null;

  for (let i = 0; i < sql.length; i++) {
    const ch = sql[i]!;

    if (quote) {
      out += ch;
      if (ch === quote) quote = null;
      continue;
    }
    if (ch === "'" || ch === '"') {
      quote = ch;
      out += ch;
      continue;
    }

    if (ch === ':' && /[A-Za-z_]/.test(sql[i + 1] ?? '')) {
      let j = i + 1;
      while (j < sql.length && /\w/.test(sql[j]!)) j++;
      const name = sql.slice(i + 1, j);
      if (!(name in params)) {
        throw new Error(`Missing SQL parameter :${name}`);
      }
      args.push(normalise(params[name]));
      out += '?';
      i = j - 1;
      continue;
    }

    out += ch;
  }

  return [out, args];
}

/** D1 rejects undefined and booleans; PDO would send NULL and 0/1. */
function normalise(value: unknown): unknown {
  if (value === undefined) return null;
  if (typeof value === 'boolean') return value ? 1 : 0;
  return value;
}

function prepare(sql: string, params?: Params): D1PreparedStatement {
  const [text, args] = bind(sql, params);
  return db().prepare(text).bind(...args);
}

export const Database = {
  async all(sql: string, params: Params = []): Promise<Row[]> {
    const { results } = await prepare(sql, params).all<Row>();
    return results ?? [];
  },

  async one(sql: string, params: Params = []): Promise<Row | null> {
    return (await prepare(sql, params).first<Row>()) ?? null;
  },

  async value(sql: string, params: Params = []): Promise<any> {
    const row = await prepare(sql, params).first<Row>();
    if (!row) return null;
    const first = Object.values(row)[0];
    return first === undefined ? null : first;
  },

  /** Returns the number of affected rows, like PDOStatement::rowCount(). */
  async run(sql: string, params: Params = []): Promise<number> {
    const result = await prepare(sql, params).run();
    return result.meta.changes ?? 0;
  },

  /** Insert column => value pairs and return the new id. */
  async insert(table: string, data: Row): Promise<number> {
    const columns = Object.keys(data);
    const sql = `INSERT INTO ${table} (${columns.join(', ')}) VALUES (${columns.map(() => '?').join(', ')})`;
    const result = await prepare(sql, columns.map((c) => data[c])).run();
    return Number(result.meta.last_row_id);
  },

  /** Update a row by key column and return the number of affected rows. */
  async update(table: string, data: Row, keyColumn: string, keyValue: unknown): Promise<number> {
    const columns = Object.keys(data);
    const sql = `UPDATE ${table} SET ${columns.map((c) => `${c} = ?`).join(', ')} WHERE ${keyColumn} = ?`;
    return Database.run(sql, [...columns.map((c) => data[c]), keyValue]);
  },

  /** Insert a one-to-one phase row, or update the patient's existing one. */
  async upsertPhase(table: string, patientId: number, data: Row): Promise<void> {
    const exists = await Database.value(`SELECT id FROM ${table} WHERE patient_id = ?`, [patientId]);
    if (exists === null) {
      await Database.insert(table, { ...data, patient_id: patientId });
    } else {
      await Database.update(table, data, 'patient_id', patientId);
    }
  },

  /**
   * D1 has no interactive BEGIN/COMMIT, so the work simply runs in order.
   * Every multi-statement write in this app is idempotent on retry (upserts,
   * delete-then-insert of risk factors), which is acceptable for the preview.
   */
  async transaction<T>(work: () => Promise<T>): Promise<T> {
    return work();
  },
};
