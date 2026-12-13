# SmartVisit Production Batch A

## Starting point and hosted evidence

Batch A builds on verified production commit `4673a23242a52af8cb26122af8a533540304190f`. According to the preview operator, correcting the database hostname resolved registration, and restoring the original Apache access rules removed a subsequent 403 after the hosting panel inserted PHP directives. The operator reported MariaDB 11.8.10 and confirmed the homepage, registration form, private configuration denial, registration, QR and manual code issuance, IST timestamps and pending approval. Hosted staff authentication and the complete approval, entry and checkout workflow still require acceptance. No private configuration values are recorded here.

## Product decisions

Public and staff views use SmartVisit product terminology. Historical academic docs and fictional fixtures remain. Registration still requires name, host or department and purpose, plus a reason for Other. Organization and email remain optional. No confirmation email or external service was introduced.

An explicit `APP_REAL_VISITOR_INTAKE=1` enables syntactically valid ordinary email addresses. The default, unset, or any other value uses test mode. Test mode displays a sample-data instruction and gates email domains server-side. Names and free text cannot be verified as fictional, so restrict access to isolated previews and use sample information. The operator should enable intake only after reviewing privacy, retention, access controls and acceptance on the intended site. Leave isolated preview configuration unset or set it to `0`.

The ticket presents a QR when eligible, with an expandable manual fallback and a separate disclosure for the issue time and reference. The QR remains usable for staff checkout while the visit is checked in. Completed, declined, revoked, expired and failed-status screens offer no usable credential. Printing lists a status snapshot, omits the manual code and retains the original QR only for eligible passes. The status response adds a machine-readable state and preserves its existing status text.

No database migration is required. Preserve `config/local.php`, the pass-code key, HTTPS settings and the reviewed root `.htaccess`. Use the allowlisted packager for any later approved deployment. Restore the previous runtime files if rollback is required. No hosted files or data were changed during Batch A.

## Verification and release status

- PHP lint passed for 36 files. JavaScript syntax passed. Timezone, authentication and operations regression suites passed on disposable MySQL 8.4.13 and MariaDB 11.8.10.
- Chromium passed 84 layout checks on each engine and verified role boundaries, scanner workflows, copy, countdown, fallback, ticket authorization and terminal states. The PDF omitted the temporary code, and its rasterized QR decoded. Browser tests verified that the code starts collapsed and opens by keyboard.
- MariaDB fault and intake tests passed for disabled and enabled intake, ordinary Gmail and organization-formatted sample addresses, omitted email, invalid email, rollback, and protected pass retrieval. The initial 11.8 harness expected the legacy `mysql` executable. The fault harness now chooses `mariadb` or `mysql` according to the image.
- The separate MySQL cross-role journey passed live polling, guard verification and attendance, occupancy, CSV and audit. Populated MySQL migration reruns and the packaged Apache/MySQL smoke test also passed.
- The release candidate is available for review. Hosted staff login, the full attendance lifecycle and physical camera or print tests remain outstanding. Test fixtures contain sample information, and screenshots mask both credentials.

[Mobile ticket](screenshots/batch-a/pass-390.png) · [Desktop ticket](screenshots/batch-a/pass-1440.png) · [Manual fallback](screenshots/batch-a/pass-manual-390.png) · [Print](screenshots/batch-a/pass-print.png)

Checkpoints: `0593b36` for product terminology and intake, `06f7b4c` for the visitor pass, and the [final Batch A report commit](https://github.com/tanmaychouhan767-svg/smart-qr-visitor-system/commits/smartvisit-production/docs/production/BATCH_A_PRODUCT_EXPERIENCE.md).
