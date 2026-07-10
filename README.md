# SASMEC @ IIUM — Oral Cancer Registry

A working PHP application built from the static dashboard mockup. Every figure on
every dashboard is computed from the database — nothing is hard-coded.

- **Auth** with three roles: `admin`, `clinician`, `viewer`
- **Full CRUD** for patients plus all ten care-continuum phases
- **Live KPIs**: care-pathway interval medians, margin positivity, recurrence rate,
  overall survival, registry completeness, follow-up adherence
- **CSV export** of the research dataset, with derived interval columns
- **Audit trail** of every login, create, update, delete and export
- Runs on **MySQL/MariaDB or SQLite**, selected by one config value

## Requirements

PHP 8.1 or newer with `pdo_sqlite` and/or `pdo_mysql`. No Composer, no build step,
no external dependencies.

## Quick start (SQLite — zero setup)

```bash
php bin/migrate.php          # creates database/registry.sqlite + an admin account
php bin/seed.php             # optional: 40 demo patients across 2023–2026
php -S localhost:8000 -t public
```

`migrate.php` prints the generated admin password once. Change it after first login.

## MySQL / MariaDB

```sql
CREATE DATABASE sasmec_registry CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Then copy `config/config.local.example.php` to `config/config.local.php`, set
`driver` to `mysql` and fill in the credentials. Or use environment variables:

```bash
export REGISTRY_DB_DRIVER=mysql
export REGISTRY_DB_NAME=sasmec_registry
export REGISTRY_DB_USER=registry_user
export REGISTRY_DB_PASS=...
php bin/migrate.php
```

`bin/migrate.php` is safe to re-run: it only creates what is missing. Pass
`--fresh` to drop every table first (destructive).

> **Note:** the application was developed and tested end-to-end against SQLite.
> The MySQL schema and driver path are written but have not been exercised against
> a live MySQL server — verify `bin/migrate.php` output on your server before use.

## Deployment

Point the web server's document root at **`public/`**. Nothing else should be
web-reachable; `.htaccess` files deny direct access to `config/`, `src/`,
`database/`, `bin/` and `tools/` as a fallback if the root is misconfigured.

Set `'secure_cookie' => true` in your local config once the site is on HTTPS.

Routing is entirely query-string based (`index.php?page=…`), so no rewrite rules
are needed on Apache, Nginx or the PHP built-in server.

## Demo accounts

`bin/seed.php` creates two demo accounts alongside the admin:

| Username | Password | Role | Can do |
| --- | --- | --- | --- |
| `admin` | printed by `migrate.php` | admin | everything, incl. user management and patient deletion |
| `clinician` | `clinician123` | clinician | create and edit clinical records |
| `viewer` | `viewer123` | viewer | read-only |

Delete these before any real use. The login page only shows the demo hint while
the `clinician` and `viewer` accounts exist.

## Layout

```
config/     configuration (config.local.php overrides, git-ignored)
database/   schema.mysql.sql, schema.sqlite.sql, and the SQLite file
bin/        migrate.php, seed.php
src/        Database, Auth, Csrf, Metrics, PatientRepository, Actions, …
views/      layout, partials, one view per registry phase
public/     document root: index.php front controller + assets
tools/      a standalone PHP binary used during development (git-ignored)
```

`src/Metrics.php` holds every dashboard calculation. Date arithmetic is done in
PHP rather than SQL so the identical code runs on both drivers.

## Data model

`patients` is the parent. Seven one-to-one phase tables hang off it (`detection`,
`diagnosis`, `staging`, `treatment_plan`, `surgery`, `adjuvant`, `outcomes`), plus
four one-to-many tables (`patient_risk_factors`, `rehab_assessments`, `followups`,
`recurrences`). Deleting a patient cascades to all of them.

## Security

Prepared statements everywhere; bcrypt password hashing; CSRF token on every
state-changing POST; session fixation prevented by regenerating the id on login;
account lockout after 5 failed attempts (15 minutes); output escaped via
`Support::e()`; writes gated by role on the server, not just hidden in the UI.

Patient identifiers are stored in plain text. For production use with real patient
data, review this against your institution's data-protection requirements —
encryption at rest and TLS in transit are both out of scope here.
