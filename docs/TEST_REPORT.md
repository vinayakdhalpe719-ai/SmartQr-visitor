# SmartVisit test report

**Environment:** Debian 13 Cloud workspace, PHP 8.4.27 with PDO MySQL, MySQL 8.4.13, Python 3, and headless Chromium. Tests used a fresh isolated `smartvisit_test_<suffix>` database and generated staff passwords. No live visitor data was used in tests or screenshots.

| Command or check | Result | Evidence |
| --- | --- | --- |
| `php scripts/migrate.php` twice | Passed | Both authentication and operations migrations applied to a fresh baseline, then skipped their existing changes on the second run. |
| `bash scripts/setup-dev.sh --migrate` and `bash scripts/health-check.sh` | Passed | Existing database migrated in place, and the HTTP health endpoint returned `ok`. |
| `python3 tests/auth_integration.py` | Passed | Both roles, invalid inputs and credentials, no-store, SQL injection input handling, escaped XSS fixture, rotation, idle expiration, secure cookie flag, logout, CSRF, generic database outage response, rate limiting across restart, and audit events. |
| `SMARTVISIT_BROWSER=1 python3 tests/operations_integration.py` | Passed | Empty state; registration, replay, restart persistence, both registration entry points, approval, two concurrent check-ins, checkout and duration, revocation, rejection, cancellation, expiry, history search and page two, CSV protection, live dashboard and reports, and staff management. |
| Same command with screenshot output | Passed | 70 layout checks at 320, 390, 768, 1024, and 1440 px, genuine entrance and visitor QR extraction with jsQR from browser-rendered images, mocked permission refusal with manual fallback, and real UI screenshots. |
| Direct HTTP requests to internal routes | Passed | Router returned 404 for environment, schema, tests, router source, and Git paths. |
| Physical phone camera | Skipped | The browser denial branch and image decoding were tested in Chromium. No physical camera was attached. |
| Published owner preview and Apache HTTPS hosting | External verification | Codex reported an owner-only portal and the Cloud listener passed internal HTTP tests. The executor proxy returned 403 for the portal domain. No production host was provisioned. |
| GitHub Actions | Configured | Workflow is present. Its schema and HTTP test commands ran locally. Remote Actions execution depends on repository publication. |

Current test setup commands and database isolation requirements are in the README.

## Final regression and packaging checks

- PHP lint passed for 30 application, helper, route and script files. JavaScript syntax checks passed for application and vendored scripts. Bash syntax checks passed for all shell scripts.
- The start, health and stop scripts worked on a second loopback port. The chosen port no longer answered after stopping. The main Cloud listener returned HTTP 200 and healthy database status.
- Both HTTP suites and the 70-check Chromium run passed again after implementation changes. Temporary fixture cleanup left no test accounts, visits, audit events or rate-limit rows.
- Report and viva PDFs were opened with PDF tools. The report contains 12 pages and viva contains 55 questions. DOCX and PPTX container checks passed. Genuine screenshots and rendered diagrams are included.
