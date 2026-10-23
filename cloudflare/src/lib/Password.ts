/**
 * Stand-in for PHP's password_hash() / password_verify().
 *
 * PHP uses bcrypt, which is too CPU-heavy to run inside a Worker request, so
 * the preview stores PBKDF2-SHA256 hashes from WebCrypto instead:
 *
 *   pbkdf2_sha256$<iterations>$<salt b64>$<hash b64>
 *
 * The two formats are not interchangeable: the preview's D1 database is seeded
 * with its own hashes (scripts/build-seed.mjs) and never shares users with a
 * PHP deployment.
 */

// Workers caps PBKDF2 at 100,000 iterations.
export const PBKDF2_ITERATIONS = 100_000;

const enc = new TextEncoder();

const toB64 = (bytes: Uint8Array): string => btoa(String.fromCharCode(...bytes));
const fromB64 = (s: string): Uint8Array => Uint8Array.from(atob(s), (c) => c.charCodeAt(0));

async function derive(password: string, salt: Uint8Array, iterations: number): Promise<Uint8Array> {
  const key = await crypto.subtle.importKey('raw', enc.encode(password), 'PBKDF2', false, ['deriveBits']);
  const bits = await crypto.subtle.deriveBits(
    { name: 'PBKDF2', hash: 'SHA-256', salt, iterations },
    key,
    256
  );
  return new Uint8Array(bits);
}

export async function passwordHash(password: string): Promise<string> {
  const salt = crypto.getRandomValues(new Uint8Array(16));
  const hash = await derive(password, salt, PBKDF2_ITERATIONS);
  return `pbkdf2_sha256$${PBKDF2_ITERATIONS}$${toB64(salt)}$${toB64(hash)}`;
}

/** A well-formed hash that matches nothing, so unknown users cost the same time. */
export const DUMMY_HASH = `pbkdf2_sha256$${PBKDF2_ITERATIONS}$AAAAAAAAAAAAAAAAAAAAAA==$AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=`;

export async function passwordVerify(password: string, stored: string): Promise<boolean> {
  const parts = stored.split('$');
  if (parts.length !== 4 || parts[0] !== 'pbkdf2_sha256') {
    return false;
  }

  const iterations = Number(parts[1]);
  if (!Number.isInteger(iterations) || iterations < 1 || iterations > 100_000) {
    return false;
  }

  const expected = fromB64(parts[3]!);
  const actual = await derive(password, fromB64(parts[2]!), iterations);
  if (actual.length !== expected.length) {
    return false;
  }

  // Constant-time comparison, like hash_equals().
  let diff = 0;
  for (let i = 0; i < actual.length; i++) {
    diff |= actual[i]! ^ expected[i]!;
  }
  return diff === 0;
}

export function passwordNeedsRehash(stored: string): boolean {
  const parts = stored.split('$');
  return parts[0] !== 'pbkdf2_sha256' || Number(parts[1]) !== PBKDF2_ITERATIONS;
}
