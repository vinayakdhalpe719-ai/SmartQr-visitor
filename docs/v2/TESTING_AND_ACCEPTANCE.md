# Testing and acceptance

## Foundation baseline

Baseline `d15333fc51506b9e3f3b9fe27127ea43a3aeb74c` on PHP 8.4.27, MySQL 8.4.13 and Chromium 156. MySQL ran as a disposable local container with fictional test records. The V1 baseline SQL and existing migrations were applied only to that test fixture. Migrations were run twice for replay and followed by `scripts/check-db.php`, which passed.

| Existing execution | Observed result |
| --- | --- |
| PHP lint | 32 files passed. |
| `python3 -u tests/auth_integration.py` | Passed protected routes, both roles and role changes, login/CSRF, session rotation/expiry/logout, input handling, rate limiting across restart, secure cookie setting, sanitized outage and audit events. |
| `SMARTVISIT_BROWSER=1 python3 -u tests/operations_integration.py` | Passed registration and replay protection, concurrent check-in, checkout/duration, dashboard, QR expiry and revocation, visitor filters/search/history, reports and CSV, staff management and audit. Passed 70 Chromium layout checks, both QR decode round trips and camera-denial fallback. |

The existing suites ran locally with the browser option enabled. Physical-camera testing, InfinityFree behavior and live deployment tests were outside the executed baseline. The V2 timing objectives have not been measured. For reproducibility, see `README.md` and `.github/workflows/ci.yml`. Use a disposable database named `smartvisit_test` or with its accepted test suffix, and supply credentials through local environment settings.

## Proposed acceptance criteria

| Area | Test and release gate |
| --- | --- |
| Registration / time | Required fields are limited to name, host/department and purpose for immediate visits. Other requires matching client and server validation. Untrusted attendance fields cannot alter server UTC instants. Verify both sides of Kolkata midnight, UTC duration, and Unicode/Hindi. |
| Recognition / express | No profile data from identifier-only lookup. Forget, expiry, rotation and revocation stop reuse. Two concurrent admissions for one confirmed visitor produce at most one active visit. Guard confirmation is always visible. |
| Scanner / pass | Unknown, expired, revoked and completed states give clear feedback. Manual path works after permission denial. Attendance requires an eligible single-use, session-bound confirmation. Invalid and replayed actions cannot mutate data. A short code or reference alone cannot read public pass details. |
| Administration / deployment | Guards cannot manage staff, credentials, invitations or settings. Migration preserves historical rows and admin login. Old supported QR passes still work. Test routes and runtime archive against local Apache and repeat the smoke tests on staged hosting. |
| Accessibility and resilience | Validate keyboard-only registration and scanner workflow, focus states, language switching, screen-reader status, reduced motion and five baseline viewport widths. Demonstrate kiosk reset, print scanability and offline reconciliation without retaining unrelated personal information. |

## Timing methodology

Use fictional visits and a role-appropriate device. Recruit at least five representative participants per workflow, with three recorded trials each after one practice run. Use a mid-range phone and a staff workstation. Record manual and camera flows separately, with a normal network and a repeatable slower connection. Record cold and warm loads separately. Use browser performance marks or an observer stopwatch without retaining visitor content. Record retries, click count, failures and network conditions.

- First visit starts when the interactive registration page opens and ends when the pass is usable. Target 30–45 seconds.
- Returning visit starts when the recognized form opens and ends when the new pass is usable. Target 5–10 seconds, measured only for valid opted-in credentials.
- Guard verification starts when a clear QR is presented or manual entry begins and ends when the server confirms the attendance transition. Target 3–5 seconds for routine eligible cases. Measure exceptional cases separately.

Report median, 90th percentile, success rate and trial counts for each cohort. Use the upper ends as median targets and publish both successful and failed trials. Examine guard confirmation and accessibility failures even when timing targets are met.
