# InfinityFree deployment and verification

These steps are for the SmartVisit P11 academic demonstration at `smartvisit-p11.rf.gd`. The repository workspace cannot inspect your hosting account. This preparation assumes Apache supports per-directory rewriting and the control panel supplies PHP with PDO MySQL, a MySQL-compatible server, and phpMyAdmin. Verify those options on your account. Do not use real visitor contact details or institutional account credentials.

## 1. Preserve and inspect the live installation

1. Export the current database with phpMyAdmin and download the site's document root through the host's file manager or encrypted FTP when available. Keep both copies private. Do not put them in Git.
2. In the control panel, confirm the document root mapped to `smartvisit-p11.rf.gd`. It may be `htdocs` or a domain-specific `htdocs`. View hidden files. Inspect the root and nested `.htaccess`, unexpected PHP files, duplicate entry pages such as `index.html`, upload directories, and recent file changes. Preserve legitimate certificate challenges under `.well-known/acme-challenge`. Investigate unknown redirects or code with the host before removal.
3. Back up and remove any previously uploaded diagnostic files from the **public** directory, including health.php, phpinfo.php, database connection tests, and debug scripts. Remove public backups, ZIPs, SQL files, and config copies after preserving needed files privately. If an actual password was exposed, rotate it and update affected applications. Reset compromised dashboard, FTP, or demo staff credentials as applicable.

## 2. Prepare PHP and the database

1. Check the PHP version in the control panel. The project requires PHP 8.2+ and `pdo_mysql`. Use the **MySQL hostname, full database name, full username, and database password** shown for this hosting account. Do not assume `localhost`, an unprefixed database name, remote MySQL access, or access to a shell or root MySQL user.
2. Select the existing database in phpMyAdmin and verify its tables and columns using the Structure view. A working Phase 4 database already has `admins.is_active`, `admins.role`, `login_rate_limits`, and `visits.reference_code`, `approved_at`, and `qr_revoked_at`. For V2 Phase 2, check for both nullable visit columns and the registration-time index described in the [Phase 2 migration notes](../docs/v2/PHASE_2.md). Apply 005 only to a verified V1 schema selected in phpMyAdmin. Do not re-import seed data.
3. For a fresh database only, create it in your control panel, select it in phpMyAdmin, and import a copy of `database/schema.sql` with the two-line `CREATE DATABASE` statement and the `USE smartvisit;` line removed. Leave all table definitions and foreign keys intact. Import `003_authentication.sql` and then `004_operations.sql` in the selected database. The current baseline already includes the Phase 2 V2 columns and index, so skip 005 after confirming they exist on a fresh import. For a partially migrated installation, apply only missing statements after checking the Structure view. Fresh tables use `utf8mb4_unicode_ci` for MySQL/MariaDB portability. Existing tables keep their current collations. Verify existing tables support `utf8mb4` before making any controlled conversion.
4. Retain the current authorized demo staff accounts, or provision using the existing CLI on a trusted local installation and transfer only the generated password hash and required account fields through the protected phpMyAdmin interface. The `admins` row requires `display_name`, `email`, `password_hash`, `role`, and `is_active`. Use a separate fictional demo account and a unique demo password. Do not upload a temporary web installer.
5. Make a private copy of `deploy/infinityfree-local.php.example`, name it `local.php`, fill in the panel database settings, and use the canonical HTTPS address. Upload it directly as `config/local.php` only after confirming the root access rules deny that path. Keep it out of version control, submissions, messages, and public backups. PHP process environment values take precedence when available.

For the `smartvisit-v2` Phase 4A backend, apply [migration 006](../database/migrations/006_pass_codes.sql) to the selected existing database after the earlier migrations. Fresh installs using the V2 baseline already include the table. Follow the [Phase 4A preflight and rollback steps](../docs/v2/PHASE_4A.md). Leave `APP_PASS_CODE_KEY` blank for QR-only operation, or generate and store a private stable key in `config/local.php` to enable short-code issuance. The existing visitor pass still shows the QR and full credential.

## 3. Upload only the web runtime

Upload this exact set into the domain's document root, keeping directories intact:

- Root files `.htaccess`, `index.php`, `register.php`, `pass.php`, and `privacy.php`.
- The `admin/`, `assets/`, `includes/`, and `config/` runtime directories. Copy only `config/database.php` and `config/settings.php` from the repository, plus your separately managed `config/local.php`. If the host already configured `.htaccess` certificate or redirect rules, inspect them and merge only the required trusted rules.
- Keep `health.php`, `router.php`, `database/`, `deploy/`, `docs/`, `scripts/`, `submission/`, `tests/`, `.git/`, and `.env` files on your own machine. Do not upload the archive or diagnostic files.

Use the control panel's certificate setup and HTTPS redirect if supported. The PHP runtime with `APP_REQUIRE_HTTPS=1` rejects plain HTTP requests, even if a browser sends a spoofable forwarding header. Verify the provider passes HTTPS to PHP before relying on sessions. Install the certificate and confirm HTTPS first. Enable `AUTH_COOKIE_SECURE=1` for the HTTPS deployment. Do not add conditions that vary app behavior for Google or security scanners.

## 4. Verify after upload, then request review

- Confirm the provider certificate is valid and the final URL stays on the expected host. Test HTTP-to-HTTPS behavior. An HTTP rejection is safe if host-level redirection is unavailable.
- Use the hosting panel file listing and ordinary HTTP responses to verify `/config/local.php`, `/.env`, `/includes/auth.php`, `/database/schema.sql`, and former diagnostic paths are denied or absent. If an internal file or diagnostic can be opened, stop and fix the deployment rules. An incomplete TLS or file-access test is a reason to delay review.
- Use the test environment for end-to-end form, staff login, QR verification, logout, session cookie, and Unicode checks with fictional data. On the live site, keep Chrome's warning enabled. Use provider-side file inspection and approved HTTP diagnostics, and wait for the warning to clear before entering any login credentials in Chrome.
- Compare uploaded files against the audited repository. Check the hosting logs or ask the provider to help investigate any host-added behavior you cannot explain.
- When the changes and hosting checks are complete, request review through Search Console's **Security Issues** report. Use only statements you can personally verify. A report with no sample URLs does not identify a cause.

[InfinityFree support forum](https://forum.infinityfree.com/)
[Google Search Console Security Issues report](https://support.google.com/webmasters/answer/9044101)

## Production Batch D

Use the matching [Batch D deployment and acceptance procedure](../docs/production/BATCH_D_SECURITY_READINESS.md) for migration 009, HTTPS enrollment, recovery and rollback. Retain the existing private configuration and add the MFA values explicitly. Keep the recovery utility outside the hosted document root.
