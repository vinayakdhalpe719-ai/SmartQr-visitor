# Batch D · Security hardening and release verification

Baseline `122792e74066f66b1ecf02b2be8101a6afe56c5b` on `smartvisit-production`. Release status requires isolated InfinityFree acceptance. The project uses PHP, PDO, MySQL/MariaDB and Apache. MFA needs PHP OpenSSL, working server time and HTTPS, with loopback HTTP for local development only.

## Staff authentication

- A correct password initiates a five-minute challenge for enrolled staff. The password-stage session contains no authenticated account. The session ID rotates after password verification and again after MFA. The staff route guard checks the active account and session version on every protected request. Staff sessions expire after the configured idle interval and at 12 hours maximum.
- Enrollment accepts a time-based six-digit authenticator code (RFC 6238 SHA-1, 30 seconds, one step of clock tolerance). Enter the setup key manually in an authenticator. Staff can opt in at sign-in during staged rollout. When `AUTH_MFA_REQUIRED=1`, every staff account must enroll or verify before reaching the workspace. A successful enrollment revokes older sessions. A code step already accepted by the account cannot be reused.
- The authenticator key is sealed with AES-256-GCM and account-bound associated data. Enrollment gives eight independently generated, single-use 80-bit recovery codes. The database stores keyed digests only. Save displayed codes privately. The response uses no-store and the codes are never saved in browser storage, served again, or written to audit events.
- MFA attempts use durable account and server-peer budgets (defaults 8 and 30 per existing 900-second auth window). A separate existing peer budget protects password sign-in. The transaction locks the account and factor before consuming a recovery code or recording a TOTP step. Activity events cover enrollment, recovery use, rejection, throttling and operator reset.
- TOTP and recovery codes can be phished. Start mandatory rollout with known, verified staff and trusted passwords. Initial setup proves possession of the newly registered device after password verification, so coordinate initial enrollment with staff and rotate suspected credentials first. Retain at least two verified administrators and store an offline backup of the MFA encryption key. MFA never bypasses the attendance approval policy.

## Security audit and boundaries

| Surface | Finding, fix, or verified control |
| --- | --- |
| Authentication and session | Password-only access was the Batch C default. Enrolled staff now always require MFA. Mandatory mode also gates unregistered staff. Pending sessions receive no operational permissions. Password changes, administrator access changes, enrollment and operator reset use session-version invalidation. Cookies remain host scoped, HttpOnly and SameSite=Lax, with Secure on production HTTPS. |
| Public and kiosk | Public pages can register or redeem the appropriate visitor invitation, view pass status with bearer proof and forget a remembered device. They cannot access staff data or perform attendance. Previously, loading the kiosk could clear another tab's staff session. Starting a kiosk with existing staff access now requires an explicit CSRF-protected POST. Continue to use a dedicated browser profile and inspect kiosk timeout and navigation on the actual device. |
| Staff roles | Guards can verify credentials, confirm attendance, register walk-ins and groups, review departure status and edit their own password. Administrator routes and mutations govern staff accounts, reporting and CSV, organization, scheduled invitations, recurring credentials and retention. Server-side permission checks run before protected output. Password-change and recovery paths preserve role boundaries. |
| Sensitive errors, XSS and SQL | Unexpected PHP failures use a generic service response and a class-only log entry. Existing expected faults retain sanitized messages or support references. HTML uses context-appropriate escaping and scanner text uses safe DOM operations. Native PDO prepared statements handle data values. Existing CSV formula safeguards remain. Keep PHP display-errors disabled in the hosting panel, including during startup. |
| CSRF and direct routes | State-changing browser forms use CSRF tokens. MFA and kiosk activation also check tokens server-side. Apache and the development router restrict public paths. The runtime contains no migration tool, test code, private config, or MFA recovery CLI. Verify the deny rules on the real host before uploading private configuration. |
| QR, recurring credentials and expiry | Proofs are checked against hashed server records. Verification alone never mutates attendance. Staff action tickets are session-bound and single-use. The visit is rechecked under a database lock. Concurrent and stale requests cannot duplicate attendance. A shared QR may still be presented while valid, so reception must confirm identity and eligibility. |
| Privacy and retention | Remembered devices are revocable and disabled at the shared kiosk. Invitation and pass pages use no-store and no-referrer. Public possession of a bearer proof grants the limited associated visitor view. Retention acts only on eligible terminal visitors on administrator request. It does not delete backups, master recurring records, group names or audit events. Expired or revoked proofs do not authorize attendance. Define separate purge and backup schedules for those remaining records. |

## Migration and deployment

1. Use an isolated InfinityFree preview with fictional fixtures and `APP_REAL_VISITOR_INTAKE=0`. Back up the database and current runtime, including the privately stored `config/local.php`. Record the backup date and restore scope. Verify TLS and automatic redirects for the canonical domain.
2. Ensure migrations 003–008 are present. Run `php scripts/migrate.php` with the migration account and then `php scripts/check-db.php`. With phpMyAdmin, select the existing database and import only `database/migrations/009_staff_mfa.sql`. It contains two idempotent InnoDB creates and changes no existing visit or account columns. Verify `SHOW CREATE TABLE staff_mfa;` and `SHOW CREATE TABLE staff_mfa_recovery;`. The README lists the two new runtime grants. Recovery operator privileges also include updating the account password and session version and inserting an audit event.
3. Generate a key in a private environment with `openssl rand -hex 32`. In the existing private `config/local.php` array add `'AUTH_MFA_KEY' => '<your private 64-hex-character key>'` and `'AUTH_MFA_REQUIRED' => '0'` for a short staged enrollment. Keep `'APP_REQUIRE_HTTPS' => '1'` and `'AUTH_COOKIE_SECURE' => '1'`. Preserve database credentials, the site URL, and the separate `APP_PASS_CODE_KEY`. Never put real values into the example, runtime archive, or source control.
4. Build the allowlisted ZIP with `python3 scripts/package-preview.py SmartVisit_Production_Runtime.zip`. Upload its contents, including the root `.htaccess`. Keep the private config and any provider-required certificate rules. Keep backup files, scripts and migration SQL outside the document root.
5. Test enrollment, recovery and administrator access on the preview. Then set `AUTH_MFA_REQUIRED=1` and recheck both roles and pre-rollout session revocation. When mandatory mode starts, existing password-only sessions require a fresh sign-in. Keep the encryption key stable. Key loss requires controlled recovery of affected accounts.

## Administrator or staff recovery

First use one unused recovery code together with the account password. If the authenticator is unavailable for future use, verify the staff member's identity out of band and have the authorized deployment operator reset that account. Record approval and reason outside the application without any password, seed or recovery code. For a lost administrator, use the same process through a separately authorized hosting operator. A guard cannot initiate account recovery in the app.

From a trusted CLI connected only to the intended database, run:

```bash
read -rsp 'New one-time staff password: ' staff_password
printf '\n'
printf '%s\n' "$staff_password" | php scripts/reset-staff-mfa.php staff@example.test
unset staff_password
```

This rotates the password, clears the factor and codes, increments the session version and logs the reset in one transaction. The account is forced to enroll even in staged mode. Convey the temporary password privately and ask the recipient to enroll and change it immediately.

With panel-only hosting, an authorized operator can perform the same transaction in phpMyAdmin. Generate the password hash privately on a trusted machine with the same hidden prompt and the command below. Never paste the plaintext password into SQL. Check the active staff ID against the panel before the single transaction:

```bash
printf '%s\n' "$staff_password" | php -r 'echo password_hash(rtrim(fgets(STDIN), "\r\n"), PASSWORD_DEFAULT), PHP_EOL;'
```

```sql
START TRANSACTION;
SET @staff_id = NULL;
SELECT id INTO @staff_id FROM admins WHERE id = 0 AND is_active = 1 FOR UPDATE;
INSERT INTO staff_mfa (admin_id)
SELECT @staff_id FROM DUAL WHERE @staff_id IS NOT NULL
ON DUPLICATE KEY UPDATE sealed_secret = NULL, last_step = NULL;
DELETE FROM staff_mfa_recovery WHERE admin_id = @staff_id;
UPDATE admins SET password_hash = '<verified-generated-PHP-password-hash>',
    session_version = session_version + 1 WHERE id = @staff_id;
INSERT INTO activity_logs (admin_id, action)
SELECT @staff_id, 'auth_mfa_operator_reset' FROM DUAL WHERE @staff_id IS NOT NULL;
COMMIT;
```

Replace ID 0 and the hash placeholder before running. Keep the hash private. Confirm the session version changed and the relevant MFA row has a null secret. If the panel does not guarantee one transactional SQL batch or reports an error, stop and use the CLI recovery procedure through an authorized operator.

## Rollback

Put staff access into maintenance first. Restore the trusted Batch C files if required and preserve the additive schema and newest records. Batch C cannot enforce MFA. Keep staff routes closed while Batch C is active if MFA is required. Restore Batch D and its matching key before returning staff access. Do not restore an older database over new attendance without separate approval and reconciliation.

## Hosted acceptance checklist

- Confirm canonical HTTPS, Secure/HttpOnly session cookies, and denial of private config, includes, migrations and recovery scripts.
- Verify both roles can enroll and then sign in with a new authenticator step. Check password-only access, expired challenge, invalid codes, reused valid codes, fallback and operator reset. Confirm earlier sessions are invalid after reset.
- On a dedicated shared device, verify kiosk activation confirmation, fictional registration, clearing after inactivity and absence of prior identity. Check mobile and desktop keyboard navigation and no-store behavior.
- Test both QR and manual walk-in, scheduled pass, group member attendance, recurring identity review, explicit approval and concurrent arrival/departure. Check reports, CSV, audit and configured retention using fictional records.
- Test the provider's PHP error handling, HTTPS renewal and database backup restore in isolation. Test an actual authenticator and camera. If any requirement fails, keep release status pending.

## Verification


| Check | MySQL 8.4.13 | MariaDB 11.8.10 |
| --- | --- | --- |
| Authentication and authorization regressions | Passed | Passed |
| MFA vector, enrollment, session gate and rotation, CSRF, OTP replay, one-use recovery, both budgets, role boundaries and audited operator reset | Passed | Passed |
| Concurrent arrival and departure, state transitions, audit rollback, QR and manual codes, privacy, retention and reporting | Passed | Passed |
| Fresh schema, populated V1/Phase 3/Batch A/Batch B/Batch C upgrades and reruns | Passed | Passed |
| Registration permission/schema failure handling and no partial writes | Passed | Passed |
| Integrated registration through checkout, occupancy and reporting | Passed | Passed |
| Packaged Apache routes, new sign-in asset, private paths, registration, pass, login and scanner | Passed | Passed |

PHP lint passed for all 51 tracked PHP files. JavaScript syntax passed for the sign-in script. Existing Chromium regression checks passed on both engines, including 84 layout checks, QR round trips, simulated camera denial, and PDF print checks. The new MFA flow passed keyboard and overflow checks at 320, 390, 768 and 1440 px. [Mobile MFA](screenshots/batch-d/mfa-390.png) · [Desktop MFA](screenshots/batch-d/mfa-1440.png). Screenshots show an empty verification challenge with no secrets. Physical device and hosted acceptance are pending.

**Verified runtime** `SmartVisit_Production_Runtime.zip` has 67 files and 233,234 bytes. SHA-256 is `96a773cad05587366a3c381b8ed652d5c6e238fe4006a0517a32a988761c19c4`. Archive integrity and direct access restrictions were checked. The root `.htaccess` is included. Hosting configuration and migrations are delivered separately.
