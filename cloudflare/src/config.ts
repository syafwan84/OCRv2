/**
 * Port of config/config.php for the Cloudflare preview. The database is the
 * D1 binding in wrangler.jsonc; the timezone is fixed in lib/Php.ts.
 */

export const config = {
  app: {
    name: 'SASMEC @ IIUM Oral Cancer Registry',
    timezone: 'Asia/Kuala_Lumpur',
  },

  session: {
    name: 'sasmec_registry',
    // Sessions idle out after this many seconds.
    lifetime: 3600 * 8,
    // Always served over HTTPS (localhost counts as secure in browsers).
    secure_cookie: true,
  },

  security: {
    // Failed logins allowed per username before a temporary lockout.
    max_login_attempts: 5,
    lockout_seconds: 900,
  },
};
