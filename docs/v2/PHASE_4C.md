# SmartVisit 2.0 Phase 4C

## Workspace

Phase 4C uses the local branch `smartvisit-phase4c` in `/workspace/smartvisit-phase4a`, starting from the verified GitHub `smartvisit-v2` baseline `a9d33cf3f6d05bb9c3b12a591011ecafbbee2320`. The original recovered checkout was inspected for its ticket layout, local QR renderer and redacted design reference. The ticket structure and visual direction were reused selectively. The Phase 4A code rules and Phase 4B scanner remain in place.

The early checkpoint was [`8025e9a`](https://github.com/tanmaychouhan767-svg/smart-qr-visitor-system/commit/8025e9a), pushed to `smartvisit-v2` before full regression testing. The [history of this report](https://github.com/tanmaychouhan767-svg/smart-qr-visitor-system/commits/smartvisit-v2/docs/v2/PHASE_4C.md) identifies the final Phase 4C commit.

## Visitor ticket

The ticket uses ivory, ink, burnt orange and the existing local fonts. It shows the visitor, host, reason, registration time and credential expiry in IST. Visit status and credential usability appear together as separate facts. A pending visit can become approved, checked in, checked out or rejected through the existing staff workflows. Expired or revoked QR proof yields only minimal terminal state, with no visitor identity or code.

An authorized active ticket shows the original locally rendered QR and available eight-digit code. Copy uses the browser clipboard after an explicit click. The countdown is based on the server's expiry and server time and uses a monotonic browser clock between responses. It conservatively includes request time. Missing, disabled or expired manual code leaves the original QR and full credential fallback available while the pass is eligible.

Print uses the browser's print/PDF controls. It omits the temporary manual code and identifies the status as a snapshot. The QR remains present only if the last confirmed state permits verification. Reception verifies current authorization on the server. Without JavaScript the public shell displays instructions for using the private link at reception.

## Security and lifecycle

The existing private high-entropy QR proof is reused as a bearer credential for this read-only status request. The link uses its existing browser fragment, which is absent from HTTP request URLs. The browser sends the credential only to the same-origin ticket POST. Reference, name, short code and internal visit ID grant no status access. The lookup selects the visit by QR digest and does not use a reference query parameter. Responses are private and no-store, with no referrer, analytics or third-party requests.

The open page refreshes approximately every 15 seconds while visible and stops automatic updates after terminal states. A failed request replaces confirmed status with an explicit unavailable message and hides ticket details. Successful refresh and polling reuse the stored code and expiry. The existing staff verification, role, CSRF, rate limits, attendance transactions and QR restrictions remain authoritative.

Code replacement was deferred. A replacement flow needs a dedicated authorized mutation with CSRF and rate limits, row-locked eligibility checks, atomic invalidation and a separate audit policy. This phase adds no new database migration, configuration option or dependency. Apply existing migration 006 and use the Phase 4A key configuration when short codes are desired. To roll back, restore the matching Phase 4B files listed below. Leave the existing database and configuration intact.

## Changed files

- `pass.php`, `includes/pass-codes.php`, `assets/js/pass.js`, `assets/js/qr.js`, `assets/css/ticket.css`
- `tests/operations_integration.py`, `tests/pass_browser.py`
- `docs/v2/PHASE_4C.md` and `docs/v2/screenshots/phase4c/`

The original recovered checkout and stable GitHub `main` were preserved. The live InfinityFree website and production database were outside the implementation and tests.

## Verification

PHP 8.4 lint passed for 36 files. JavaScript syntax, timezone and authentication checks passed. The operations suite passed against disposable MySQL 8.4.13, including scanner continuity, short-code limits, attendance, ticket authorization, cross-visitor isolation and status transitions. Chromium passed 70 existing layout checks plus the ticket checks from 320 to 1440 pixels. The ticket tests covered keyboard and clipboard use, server-based countdown, refresh, disabled codes, network errors and JavaScript-disabled instructions.

The final print test counted one invocation from one click. The A4 PDF omitted the temporary code and retained the status snapshot advisory. Rasterizing it at 150 dpi and decoding the QR recovered the expected fictional credential. An initial test used a checked-out fixture for QR verification. The later print counter accidentally invoked its own stub during setup, and the screenshot helper attempted inline styling blocked by the site policy. The tests now use an active fixture, a counter setup that returns no function and browser screenshot masking. JavaScript-disabled guidance is visible directly in the shell.

Redacted captures use fictional data. No live hosting or physical printer or scanner was tested.

[Desktop](screenshots/phase4c/pass-1440.png) · [Mobile](screenshots/phase4c/pass-390.png) · [Print](screenshots/phase4c/pass-print.png)
