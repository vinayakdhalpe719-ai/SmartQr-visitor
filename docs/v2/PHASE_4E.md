# SmartVisit 2.0 Phase 4E

## Baseline and audit

The active checkout was clean at Phase 4D `4c1f1a08ee0d0d3b18882374720f33ebc21b9f5c`, matching GitHub `smartvisit-v2`. Remote `main` matched `d15333fc51506b9e3f3b9fe27127ea43a3aeb74c`. The original recovered checkout was inspected and preserved. The workspace had 60 GiB free. PHP 8.4 with PDO MySQL and OpenSSL, the MySQL 8.4 container, Chromium and PDF tools were available.

Git resolves the full Phase 4C commit to `839d8ed99f6a38a59c3ede913a71842200c92a8a`. The Phase 4D report contained a malformed 41-character value and now records the exact 40-character Git hash. Phase 4D screenshots remain the visual reference.

## Verification matrix

| Capability | Evidence planned for this milestone |
| --- | --- |
| Public journey | Homepage, minimal registration, digital pass, both credential variants, guard attendance and administrator reports in an integrated journey |
| Registration | Existing operations and browser suites for optional fields, Other reason, same-name visitors, special characters, UTC/IST and no-JavaScript fallback |
| Pass | Protected status, cross-visitor isolation, clipboard, expiry, polling, QR fallback, print and A4 QR raster decode |
| Staff operations | Role enforcement, camera permission and unavailable-device simulations, explicit attendance, concurrent mutations, expiry, replay, reconciliation and rollback |
| Administration | Dashboard, visit history and details, staff, search, filters, reports, CSV, activity, entrance QR and walk-in |
| Database | Fresh and populated V1/V2 upgrades, migration reruns, historic data comparison, foreign keys and IST boundaries |
| Layout and accessibility | Fourteen routes at six widths, keyboard navigation, focus, reduced motion and printable ticket |
| Deployment | Explicit archive allowlist and packaged Apache/PDO/MySQL smoke test |

## Verified results

- PHP lint passed for 36 PHP files. JavaScript syntax, timezone, authentication and operations suites passed. The authentication suite checked session rotation, idle timeout, CSRF, logout, role enforcement, persistent login limits, cookie configuration and sanitized failures.
- Chromium passed 84 route/viewport checks, covering 14 routes at 320, 360, 390, 768, 1024 and 1440 px. It exercised keyboard focus, reduced motion, no-JavaScript registration and verification, simulated camera handling, lost-response reconciliation, pass copy and expiry, and a single print invocation. The A4 PDF omitted the short code and its rasterized QR decoded. Phase 4D [visual evidence](PHASE_4D.md#before-and-after) remains applicable because Phase 4E did not change runtime visuals.
- The integrated browser and HTTP journey created a minimal visit through the public homepage. Both credentials opened the guard review. Approval, entry and exit were separate. The open ticket polled to checked-in and checked-out states. Dashboard occupancy moved from one to zero, and history, unfiltered reports, CSV, database timestamps and the four ordered audit events agreed. Separate registration, rejection, filters and administrative route coverage passed in the operations suite.
- Disposable MySQL 8.4.13 passed fresh installation and populated V1 and V2 upgrades, and migration reruns preserved historical staff, visitor, attendance and QR data. The migration suite also checked that MySQL rejects an orphan pass-code row with foreign-key error 1452.
- The deployment ZIP contains 50 runtime and license files. Two builds were byte-for-byte identical. Its SHA-256 is `075a5e469593d9c4ca5c4dff511bef267fddccac889b11dd26673cc9bc2d2515`. See the [isolated preview guide](PREVIEW_DEPLOYMENT_GUIDE.md).

## Defensive review

| Severity | Result |
| --- | --- |
| Critical or high | No confirmed defect in the reviewed scope. Staff routes enforce roles on the server, use CSRF and session-bound action tickets, and rely on prepared PDO queries and transaction locks. Tests covered concurrent attendance, replay and rollbacks. |
| Medium | No confirmed defect in the reviewed scope. Status uses the original high-entropy proof in a same-origin POST, with no-store and no-referrer. It does not expose contact information. Short-code attempts are limited per account and installation. CSV tests covered formula neutralization. |
| Low | Corrected the malformed Phase 4C documentation hash. Clarified an architecture difference: the early design proposed a separate status proof. The current implementation uses the original QR proof as the bearer for the limited read-only status view. Manual replacement remains deferred. |
| Hosting and physical acceptance | HTTPS, actual shared-host settings, physical cameras, printed paper and standalone screen readers need the manual acceptance checks before relying on the preview with users. |

Reviewed sources include the existing Apache allowlist, private configuration precedence, CSP, cookie settings, authorization, output escaping, code encryption and credential expiry. No security control was changed. Package testing initially treated a binary font as UTF-8. The smoke test now reads asset bytes and keeps the application's CSP and hosting restrictions in place.

## Local timings

Single samples with PHP 8.4, Chromium and disposable MySQL 8.4.13 on loopback. The test had 151 fictional visits, including 150 background records. Browser navigation measures include browser work. The HTTP samples cover a single request plus its full response body.

| Operation | ms |
| --- | ---: |
| Homepage browser navigation | 181.0 |
| Registration click to pass navigation | 166.0 |
| Pass status POST | 13.1 |
| QR verification POST | 19.5 |
| Manual verification POST | 48.5 |
| Check-in POST | 13.8 |
| Checkout POST | 32.9 |
| Dashboard GET | 22.7 |
| Unfiltered report GET | 9.9 |
| Unfiltered CSV GET | 17.8 |

These are local automated measurements. Human task time and hosted performance were outside measurement. Visible pass polling uses a single same-origin read about every 15 seconds, pauses in hidden tabs and stops after terminal states. CSV streams rows. The reviewed lookup paths use indexed credential digests and visit references. No optimization was justified by these samples.

## Checkpoints

| Checkpoint | Commit |
| --- | --- |
| A · Baseline and verification matrix | `dc7b311` |
| B · Integrated lifecycle tests | `8e9ee67` |
| C · Baseline correction and foreign-key check | `35c619a` |
| D · Preview packaging and guide | `2cde672` |
| E · Final results | [Report commit history](https://github.com/tanmaychouhan767-svg/smart-qr-visitor-system/commits/smartvisit-v2/docs/v2/PHASE_4E.md) |

## Release readiness

**READY FOR ISOLATED PREVIEW.** The exact archive passed smoke testing behind disposable Apache and MySQL, including private `config/local.php`, route denials, local assets, registration, protected ticket status, staff login and short-code verification. No runtime source or schema changes were needed in this phase. The original recovered checkout remained in place. GitHub `main`, the live InfinityFree site and the production database were left untouched. The guide describes the separate-hosting setup and manual acceptance still required after provision.
