# SmartVisit V2 isolated preview

## Prepare the runtime

Use the tested V2 commit on `smartvisit-v2`. Build the archive on a trusted development computer with Git and Python 3.

```sh
python3 scripts/package-preview.py /tmp/SmartVisit_V2_Preview.zip
unzip -t /tmp/SmartVisit_V2_Preview.zip
unzip -Z1 /tmp/SmartVisit_V2_Preview.zip
```

The archive contains the root `.htaccess`, four public PHP pages, staff pages, PHP runtime includes, the two configuration loaders in the protected config directory, locally hosted CSS/JS/fonts and required licenses. It excludes deployment docs, developer tooling, tests, database scripts, private configuration and screenshots. Keep the SQL and this guide on your computer. Upload the extracted runtime, including hidden `.htaccess`, rather than the ZIP.

## Provision separate hosting and storage

1. Use a distinct V2 preview hostname or site with its own document root, and provision a distinct database and database credentials. Check the panel mappings before uploading. Preserve the V1 site root, database, staff records and private configuration.
2. Check PHP 8.2 or newer with PDO MySQL, OpenSSL with AES-256-GCM, HTTPS and Apache rewrite rules enabled. MySQL 8.4 was tested. Check your provider's actual MySQL-compatible engine before use. Install the preview certificate and confirm HTTPS before testing a camera.
3. In phpMyAdmin select the new database. Import a local copy of `database/schema.sql` after removing the `CREATE DATABASE` statement and `USE smartvisit;`. Import pending `003_authentication.sql` and `004_operations.sql` if their structures are absent. The current baseline includes migration 005's columns and 006's table. For a disposable upgrade rehearsal, apply pending scripts in order and inspect the schema before any rerun. Keep the original SQL files out of the document root.
4. Back up any existing preview files and database privately before a later update. Inspect the existing `.htaccess` and preserve legitimate certificate provisions when installing the runtime rules.

## Private configuration

Use the panel's MySQL hostname, port, prefixed database name, user and password. In a private editor create `config/local.php` with the keys below. Fill the values locally and upload the file directly into the preview's `config/` directory. Copy no V1 values. The preview runtime should return HTTP 403 for the configuration URL.

```php
<?php
declare(strict_types=1);

return [
    'DB_HOST' => 'PREVIEW_DATABASE_HOST',
    'DB_PORT' => '3306',
    'DB_NAME' => 'PREVIEW_DATABASE_NAME',
    'DB_USER' => 'PREVIEW_DATABASE_USER',
    'DB_PASSWORD' => 'REPLACE_PRIVATELY',
    'APP_BASE_URL' => 'https://YOUR_PREVIEW_HOSTNAME',
    'APP_REQUIRE_HTTPS' => '1',
    'AUTH_COOKIE_SECURE' => '1',
    'APP_PASS_CODE_KEY' => 'REPLACE_WITH_PREVIEW_KEY',
];
```

Generate a stable preview-only key with `openssl rand -hex 32`. Leave the setting empty for QR-only use. Keep production and preview keys, passwords and database accounts separate. Preserve the preview key across redeploys to retain active manual-code lookup. PHP process variables take precedence if the host provides them.

Create a fictional preview administrator and guard with `php scripts/create-admin.php` on a trusted local database. When shared hosting has no CLI, transfer only the resulting role and account fields together with their password hashes into that preview database via protected phpMyAdmin. Use distinct strong passwords and keep the hashes private. See the [repository setup](../../README.md) for CLI examples.

## Acceptance and rollback

- Check HTTPS and verify internal paths such as `/config/local.php`, `/includes/auth.php`, `/.env`, `/database/schema.sql` and `/health.php` are denied. Confirm local fonts and scanner assets load on the preview hostname.
- On an actual phone test public registration with fictional data, guard sign-in, rear-camera permission and denial, manual fallback, explicit approval, check-in and checkout. Check the dashboard and visitor pass on a second device. Confirm administrator-only links and direct routes are denied to guards.
- Print an A4 pass or save a PDF from a real browser. Confirm the saved status warning, absence of the short manual code and QR scan from a physical page. Use a screen reader and keyboard to check menu focus, form errors and scanner announcements.
- For rollback, restore the previous V2 runtime and private preview configuration from backup. Preserve the additive database changes where possible. Restore a preview database backup only with authorization and after accounting for writes since that backup. V1 remains outside the preview rollback.

This guide and the local package checks prepare an isolated preview. No hosted account, preview or production service was created during Phase 4E.
