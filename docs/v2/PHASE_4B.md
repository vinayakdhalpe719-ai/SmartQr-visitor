# SmartVisit 2.0 Phase 4B

## Workspace and scope

Phase 4B starts from `8352708407bf2e6a1fc60365b84e5e237eb144e0` in `/workspace/smartvisit-phase4a`. The local branch `smartvisit-phase4b` fast-forwards the GitHub branch `smartvisit-v2`. The recovered checkout was read to compare scanner changes. The camera palette and the wording about the original QR informed this update. The existing Phase 4A scanner backend and the recovered checkout stayed intact.

The core scanner changes were pushed as checkpoint [`71e3f2b`](https://github.com/tanmaychouhan767-svg/smart-qr-visitor-system/commit/71e3f2b) before browser testing. The [commit history for this document](https://github.com/tanmaychouhan767-svg/smart-qr-visitor-system/commits/smartvisit-v2/docs/v2/PHASE_4B.md) identifies the final commit.

## Staff workflow

1. Scan the original QR, or verify manually with the eight-digit code or the full QR credential. A single text field preserves leading zeroes. On supported devices it requests a numeric keypad while short codes are enabled. **Full credential keyboard** switches the same field to text mode. Pasting a full credential also switches the keyboard. Without JavaScript, the field supports both formats through the existing form POST.
2. Review the visitor and confirm each operation separately. A valid lookup opens review. Current state determines whether staff may confirm approval, check-in or checkout. Staff can reject a pending visit through the existing visit details link.
3. Select **Next visitor** to clear the review and return focus to the field. Camera continuity and duplicate frame suppression remain available.

The graphite and cobalt treatment is scoped to the security workspace. It retains the locally hosted fonts, adjacent capture and review panes on desktop, a stacked mobile layout, 44 px controls, visible keyboard focus and reduced-motion styling. The main workspace text pair measures 15.88:1, and cobalt against graphite measures 6.53:1.

Invalid, expired and revoked short codes show the same generic error and suggest using the original QR or the full credential. Rate-limited requests give the same QR fallback. A network failure during an attendance action requires **Check current state** before another action. If the feature key is blank, the workspace offers camera and full-credential verification with the regular text keyboard. The short code is cleared from the field on submit and is absent from response HTML and persistent browser storage.

## Security and deployment

The same staff route and role checks, CSRF token, account and installation rate limits, locked visit transactions, session-bound tickets, credential expiry, occupancy counts and activity service remain in place. This phase requires no schema, route, asset allowlist or configuration changes. Rollback consists of restoring the Phase 4A copies of the scanner PHP, CSS and JavaScript.

Phase 4B leaves visitor-side code delivery, pass presentation and regeneration outside its scope. The physical mobile keypad depends on the device and browser. Camera behavior was simulated in Chromium and QR images were decoded separately. A physical camera, standalone screen reader and live hosting were outside testing.

## Verification and screenshots

Local testing used a disposable MySQL 8.4.13 database and fictional registrations. PHP lint covered 36 files. JavaScript syntax, timezone tests, authentication and operations integration suites passed. The browser regression covered 70 existing page and width combinations, two real QR image decodes and simulated camera denial, missing devices, and continuity. It deliberately lost the response after a committed check-in and verified that reconciliation displayed the new state.

New Chromium checks covered short-code entry, leading zeroes, numeric mode and keyboard switching, full-credential paste, disabled configuration, equivalent invalid/expired/revoked responses, rate limits, duplicate submissions, stale review and rejection, ticket expiry, separate approval and check-in, checkout, keyboard focus and 44 px touch targets. The scanner’s ready and review states were checked at 320, 360, 390, 768 and 1440 px. Screenshot inspection caught the shared muted color overriding scanner helper text. The scanner now sets a scoped light secondary text color, and Chromium checks the computed contrast of the manual instructions.

The images show an empty credential field and fictional visitor information.

| Scanner state | Desktop | Mobile |
| --- | --- | --- |
| Ready | [1440 px](screenshots/phase4b/scanner-ready-1440.png) | [390 px](screenshots/phase4b/scanner-ready-390.png) |
| Approval required | [1440 px](screenshots/phase4b/scanner-review-1440.png) | [390 px](screenshots/phase4b/scanner-review-390.png) |

## Changed files

| Area | Files |
| --- | --- |
| Scanner | `admin/scanner.php`, `assets/css/scanner.css`, `assets/js/scanner.js` |
| Regression tests | `tests/operations_integration.py`, `tests/scanner_browser.py` |
| Documentation and screenshots | `docs/v2/PHASE_4B.md`, `docs/v2/screenshots/phase4b/` |

The local and remote development commits were verified after pushing. GitHub `main` remained at `d15333fc51506b9e3f3b9fe27127ea43a3aeb74c`. The live InfinityFree site and production database were untouched.
