# SmartVisit 2.0 Phase 4A

## Workspace and scope

The original cloud workspace reconnected and still held the broader, uncommitted Phase 4 implementation and screenshot directory. That checkout was preserved. An isolated worktree started from `c1c150c` on the development line, after confirming the Phase 3 scanner and the GitHub refs for `smartvisit-v2` and stable `main` at `d15333f`. Only the recovered backend files were reused. No pass template, stylesheet, scanner JavaScript, recognition feature or public endpoint was added in Phase 4A.

The first checkpoint was [`21d74e5`](https://github.com/tanmaychouhan767-svg/smart-qr-visitor-system/commit/21d74e5), pushed to `smartvisit-v2` before the integration tests. The [history of this document](https://github.com/tanmaychouhan767-svg/smart-qr-visitor-system/commits/smartvisit-v2/docs/v2/PHASE_4A.md) identifies the final Phase 4A commit.

## Issuance, verification and expiry

- A new registration with the feature configured reserves a uniformly random eight-digit string using PHP `random_int()` and zero padding in the same transaction as the visit. A unique binary digest prevents two concurrent active reservations of the same code. A unique visit ID permits one reservation per visit, including when a registration is replayed. Issuance retries up to eight draws if another visit already holds a digest.
- The last valid instant is bounded by the earlier of 15 minutes from issuance and the existing QR expiry. Expired codes immediately stop matching. Registrations remove up to 100 expired reservations outside the visit transaction. Rejection, cancellation, credential revocation and checkout remove the reservation inside the state-change transaction.
- The original authenticated scanner POST accepts either the existing QR credential or an eight-digit string. Staff authorization, CSRF, the session-bound confirmation ticket and visit row locks remain authoritative. The short-code confirmation cannot outlive the short code. The operation rechecks the expiry after acquiring the visit lock. Approval and check-in remain separate. The short code is never echoed in the staff response.
- The existing pass and QR still work for older visits and after the short-code lifetime ends. Phase 4A adds no public code display or replacement endpoint. An internal server helper can retrieve an active code only with the original high-entropy QR credential. The helper does not issue replacements. Use the original QR or its full credential once a short code expires.

## Security and abuse controls

The lookup index stores HMAC-SHA-256 under a key derived from the private application key. Someone with the database alone lacks the key required to test guesses offline. The server seals the eight digits with AES-256-GCM under a separately derived key, a random 12-byte nonce and the visit ID as authenticated data. No raw short code is stored in the database, URL, application log, analytics or browser storage. Control access to the application key as well as the database. A compromise of both can reveal active codes.

Eight digits provide 100 million combinations. The existing MySQL rate-limit table holds namespaced, persistent buckets for 10 attempts per active staff account and 24 per installation in a 60-second window. The account limit follows the account across sessions. The installation limit covers distributed attempts using multiple staff accounts. Unknown, expired and revoked codes receive the same 404 message. A throttled request receives a generic 429 before lookup. A busy or abused station can fall back to QR, which uses the separate high-entropy credential path. For example, with 100 active codes and 384 allowed guesses across possible window boundaries in 15 minutes, a uniform six-digit code permits an upper-bound hit probability of 3.84%. Eight digits reduce that bound to 0.0384% under the same assumptions.

## Database and InfinityFree rollout

Migration [006](../../database/migrations/006_pass_codes.sql) and the clean schema add `visit_pass_codes` with a 32-byte digest primary key, unique unsigned visit ID, cascading visit foreign key, authenticated ciphertext and indexed UTC expiry. The migration creates a table and leaves historical rows and QR hashes intact.

1. Privately back up the selected database and runtime. Check earlier migrations, verify `visits.id` is an unsigned BIGINT, and verify PHP PDO MySQL and OpenSSL AES-256-GCM support.
2. Apply `php scripts/migrate.php` with a schema account. On InfinityFree, select the existing database in phpMyAdmin and import the pending migrations in order. A fresh V2 baseline already has the 006 table. Check `SHOW CREATE TABLE visit_pass_codes` for both unique keys, the visit foreign key and expiry index. Locally, run `php scripts/check-db.php`. The least-privilege runtime account needs SELECT, INSERT and DELETE on the new table.
3. To enable issuance, generate 64 hex characters with `openssl rand -hex 32` and save the value privately in `APP_PASS_CODE_KEY` or `config/local.php`. Leave it blank for QR-only operation. Keep the value stable across deployments and separate from database credentials. When practical, leave issuance disabled for 15 minutes before replacing the key so reservations from the previous key expire. Old manual codes become unusable after a key change and old QR passes continue.
4. To roll back the runtime, restore the previous PHP files and keep the additive table and existing data. To disable manual lookup while keeping the current runtime, unset the key. Review tickets already issued expire in at most two minutes. Nothing in this phase requires a scheduled job or a production container. Actual hosting behavior was outside this phase's tests.

## Verification and changes

PHP lint covered 36 files. The timezone tests, authentication integration suite and operations integration suite ran against disposable MySQL 8.4.13. The operations coverage includes leading zeroes, forced digest collision, concurrent issuance, expiry, revocation, generic responses, authenticated staff POST and CSRF, a separate approval confirmation, account and installation limits, and historical QR verification. The existing browser suite passed 70 layout and route checks, two QR image round trips and simulated camera and network cases. A standalone screen reader and physical camera were outside the tests.

Run `PHP_BIN=/path/to/php bash tests/pass_code_migration.sh` for the isolated fresh and populated schema tests. The test harness starts a temporary loopback MySQL container, generates fixture credentials, checks both keys, the expiry index and foreign key, and compares historical data across two migration runs. Both V1 `d15333f` and V2 `c1c150c` passed with staff, visitor, history, timestamp and QR columns preserved. The initial test edits had Python indentation and SQL-string quoting errors. Both were corrected before the successful runs.

| Area | Changed files |
| --- | --- |
| Backend | `includes/pass-codes.php`, `includes/operations.php`, `includes/scanner.php` |
| Database | `database/migrations/006_pass_codes.sql`, `database/schema.sql`, `scripts/migrate.php`, `scripts/check-db.php` |
| Configuration and setup | `.env.example`, `deploy/infinityfree-local.php.example`, `deploy/INFINITYFREE.md` |
| Tests and coverage | `tests/auth_integration.py`, `tests/operations_integration.py`, `tests/pass_code_migration.sh`, `docs/v2/PHASE_4A.md` |

Phase 4A leaves visitor-facing code presentation, pass status and visual changes outside the committed scope. GitHub `main` and the live InfinityFree application and database were untouched.
