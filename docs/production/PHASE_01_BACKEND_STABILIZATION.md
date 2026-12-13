# SmartVisit Production Phase 01

## Baseline and investigation

Production development starts from `1a3cd77af5f1e66d04cd0bbdb8f83fec4a0474c9` in `/workspace/smartvisit-phase4a` on `smartvisit-production`. The original recovered worktree is separate and was preserved. No hosted request, database query, configuration edit or deployment was performed.

The operator reported that public HTTPS pages load, a registration POST shows the generic unavailable message, and the configuration URL is denied. The six expected tables and reported migration 004/005 columns exist in the database inspected through phpMyAdmin. That lowers the likelihood of missing columns, provided PHP uses that same database. The hosted engine/version, runtime account grants, effective key and actual failure category remain unverified.

Public registration starts a session and validates CSRF before accessing the database. A registration GET serves the form without opening PDO. A POST opens PDO with native prepares, UTF-8 and UTC, checks for a same-session submission replay and validates the form. It derives a high-entropy QR credential from the per-session key and submission nonce and stores only its digest. It generates a unique random reference. With the manual feature enabled, it checks the key and crypto runtime and runs bounded expired-code cleanup. It then inserts the visitor, visit, optional encrypted code and audit event in one transaction. On commit, it redirects with the reference and the existing QR credential fragment. The pass shell validates its own protected POST and reads authorized status and code data separately after the redirect. A pass retrieval error is separate from the registration 503.

| Failure stage | Possible causes |
| --- | --- |
| Session or CSRF before registration | Session storage errors produce a separate service error. An invalid CSRF is returned as 403. An invalid field or submission ID yields 422. |
| Database connection or setup | Missing PDO MySQL, incorrect effective database configuration, an unreachable host, missing database or denied connection. A process environment value takes precedence over the private file, including a blank value. |
| Replay lookup, cleanup or transaction SQL | Runtime account lacks table-level read/write grants, PDO points to a different database, missing columns or indexes, rejected constraints, incompatible engine or SQL mode, or failed insert, lock or commit. |
| Short-code issue | A nonempty malformed key, absent AES-256-GCM runtime, cryptographic failure, or exhausted unique-code retries. QR-only mode is an explicit blank key. |
| Other runtime failure | Unexpected application or platform exception. The public message still stays generic. |

The README previously omitted `INSERT` and `DELETE` for `visit_pass_codes`. This is a confirmed documentation defect. A permission failure can cause the reported symptom, including a denial on an empty table. Missing audit permission can fail at the last write and roll back the preceding rows. Neither has been established as the live cause. The previous 503 also preserved submitted values in the form HTML and offered no support reference. Phase 01 clears values on backend failure, while preserving ordinary validation feedback.

## Diagnostics and configuration

The 503 includes a random 24-character support reference. The host log records only that reference and a fixed category. Categories are `database_connection`, `database_permission`, `schema_compatibility`, `encryption_configuration`, `manual_pass_issuance`, `database_transaction` and `unexpected_runtime`. Extended PDO codes classify common runtime permission and schema failures. A connection denied before PDO is available stays under `database_connection`. The log excludes exception messages, driver arguments, visitor data, credentials, sessions, pass codes and stack traces.

The README now lists table-specific grants. Runtime users need no schema administration privileges. Short-code cleanup needs `DELETE` even if there are no expired rows. Revoke, reject, cancel and checkout also delete an associated code. Verify key format and AES-256-GCM in the actual PHP serving context. An enabled invalid key fails closed. Switching to QR-only mode is an operator decision. It changes code lookup availability and must be coordinated with the reception process.

## Safe hosted verification after approval

1. Confirm the intended isolated preview document root and database mapping privately with the host. Compare the effective `DB_HOST`, `DB_PORT`, `DB_NAME`, and `DB_USER` to the panel records. Verify password presence privately without displaying or sharing it. Check process overrides and preserve the existing preview key.
2. In the authorized database interface, inspect only metadata. Use the actual application database. An admin phpMyAdmin session may authenticate as a different account. An operator with CLI access can identify the effective SQL account using `SELECT CURRENT_USER();` and inspect its grants privately. With hosted panel-only access, ask the provider to compare the application account permissions to the README table grants. Share only missing privilege names. Grant output may include sensitive account metadata.
3. Verify the server engine, selected database, columns, and table definitions without querying visitor rows. Run:

   ```sql
   SELECT VERSION(), DATABASE();
   SELECT TABLE_NAME, ENGINE
   FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME IN ('admins','visitors','visits','activity_logs','login_rate_limits','visit_pass_codes');
   SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE
   FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'visits';
   SHOW CREATE TABLE visit_pass_codes;
   ```

   Confirm InnoDB and compare the schema to the application baseline. Apply only a separately reviewed missing change, after approval and backup.
4. Verify PHP 8.2 or newer, PDO MySQL, OpenSSL with AES-256-GCM, and private logging in the host's serving PHP context. If the host has authorized private CLI access, from the deployed root run the following without printing settings or secrets:

   ```sh
   php -r 'require "config/database.php"; require "includes/pass-codes.php";
   try { if (passCodesEnabled()) { validatePassCodeConfiguration(); echo "Manual mode configured\n"; }
   else { echo "QR-only mode\n"; } connectDatabase(); echo "PDO connection OK\n"; }
   catch (Throwable) { fwrite(STDERR, "Private preflight failed\n"); exit(1); }'
   ```

   CLI success applies to that CLI context. Ask the host to confirm the web SAPI if its configuration differs. No public diagnostic endpoint is required.
5. After authorization to install the revised runtime and test, submit a single fictional visit. If it fails, record the support reference and timestamp. Inspect the private host error log for the matching category. Share only the category and reference. Keep display errors disabled. If the host does not expose private logs, obtain provider assistance before considering any temporary diagnostic. Any special diagnostic must be separately approved, authenticated, time-limited and removed after use.
6. If registration succeeds, verify the redirect, protected pass status and expected QR/manual mode. Verify staff sign-in and the attendance workflow with a dedicated fictional fixture on the isolated preview.

## Release and rollback

Build a runtime ZIP with `python3 scripts/package-preview.py /tmp/SmartVisit_Production_Phase01.zip`. Preserve the existing private configuration and access controls. Follow the [isolated preview guide](../v2/PREVIEW_DEPLOYMENT_GUIDE.md) for upload and private configuration verification. Back up the previous files before upload. This phase requires no schema migration. If rollback is needed, restore the Phase 4E runtime files at `1a3cd77` and retain the existing database, account grants and private key. No release has been deployed.

## Compatibility and verification

MySQL 8.4.13 and MariaDB 10.11.20 both accepted the current schema and migration runner on fresh disposable databases. The tested write path uses InnoDB, native PDO prepares, offset-based UTC, standard timestamp expressions, and the existing indexed binary digests. Registration, cleanup, rate buckets, row locks and explicit attendance transitions ran on both engines. No SQL rewrite or new migration was required. This says nothing about the unconfirmed configuration or version on the hosted preview.

| Check | Actual outcome |
| --- | --- |
| PHP lint and JavaScript syntax | 36 PHP files linted. JavaScript syntax passed. |
| MySQL and MariaDB functional suites | Authentication, timezone and operations passed on both engines. Chromium passed 84 layouts and scanner and pass regressions on each, including report/CSV, audit, QR raster decode, and protected status. |
| Registration fault suite | Both engines passed connection refusal, invalid key, absent column and denied audit insert. Each emitted only the expected fixed diagnostic with the matching public incident ID. Faults left zero partial rows, including when an audit denial followed visitor, visit and short-code insertion. Both QR-only and enabled modes passed registration, replay and ticket retrieval. |
| Populated migrations | The existing MySQL migration suite passed fresh and populated V1/V2 upgrades and reruns, with history preserved. Populated upgrade tests were on MySQL. |
| Runtime archive | 50 files. Archive integrity and disposable Apache/MySQL smoke passed using private configuration, protected routes, registration, pass lookup and staff scanner. |
| Hosted registration | Unverified. No hosted tests, database access or deployment occurred. |

Test commands for the fault suite:

```sh
PHP_BIN=/path/to/php bash tests/registration_faults.sh mysql:8.4
PHP_BIN=/path/to/php bash tests/registration_faults.sh mariadb:10.11
```

**Ready for an approved isolated-host verification.** The registration backend is locally verified. The live incident remains open until an authorized hosted registration succeeds.

Checkpoints: `a60f991` (backend diagnostics and preflight), `e307543` (fault tests and least-privilege documentation), and the [final report commit](https://github.com/tanmaychouhan767-svg/smart-qr-visitor-system/commits/smartvisit-production/docs/production/PHASE_01_BACKEND_STABILIZATION.md).
