# Phase 3 security workspace

Guards land on the Security workspace after sign-in. Administrators retain the dashboard as their landing page and can open the workspace from navigation. Previously, camera mode stopped at the first decoded QR and filled the manual entry field. Verification submitted the page, and approval took place on the separate visit details screen. The workspace now verifies on the same page from either input, shows the relevant visit details, and offers one explicit action at a time. It keeps the camera stream while a review is open. Select **Next visitor** to clear the review and resume scanning.

## Permission and approval policy

| Viewer | Verify and view a valid pass | Separate approval and check-in | Checkout | Staff, reports and administrative logs |
| --- | --- | --- | --- | --- |
| Anonymous | Redirect to sign-in | Redirect to sign-in | Redirect to sign-in | Redirect to sign-in |
| Active security guard | Yes | Yes, following existing operations permissions | Yes | Denied |
| Active administrator | Yes | Yes | Yes | Existing administrator permissions |
| Inactive staff | Session denied | Session denied | Session denied | Session denied |

Combined approval and check-in is unavailable to both roles in Phase 3. Approval and attendance each require a separate button press. Rejected, cancelled, expired, revoked and unrecognized cases provide status text without issuing a mutation ticket. Completed visits have no further mutation. Visit details retains its authorized manual management actions.

## Tickets, transactions and recovery

The existing authenticated scanner route accepts same-origin POST forms protected by the session CSRF token. Verification hashes the supplied QR code and retains only its digest in a session review context. The review lasts five minutes. Each eligible action receives a fresh random confirmation valid for up to 120 seconds and bound to the context, account, action and session. A valid confirmation is consumed before calling the existing row-locked visit transaction. For scanner-driven approval and attendance, the transaction checks current state and credential validity. A failed audit insert rolls back the state change. Approval and check-in remain separate transactions and events.

A stale confirmation returns updated visit state when its review is still valid. If a request might have committed despite a lost response, action buttons stay disabled and **Check current state** requests the authoritative visit with the context handle. That request rotates the confirmation without making an attendance change. An unavailable context requires pass verification again. No automatic mutation retry or offline queue is used.

The client replaces server-rendered, escaped status and metric regions and leaves the camera and manual input in place. Pass codes and tickets are submitted only in POST bodies by this workspace. No code is echoed, saved to browser storage, or sent to analytics. Browser camera frames are decoded locally and canvas pixels are cleared after sampling. Frame checks pause during a review or unresolved request. A held QR is suppressed until the camera samples three frames without a recognized pass. The stream is stopped on page exit, backgrounding, operator stop and detected track loss. Devices are listed when the browser exposes them after permission. A permission failure or missing device leaves manual entry available, including without JavaScript.

## Counters and hosting

- **Currently inside** counts visits whose current state is checked-in across all dates.
- **Entries today** counts visit rows whose check-in instant falls in the current Kolkata calendar day. PHP converts consecutive local midnights to a half-open UTC interval.
- **Awaiting entry** counts approved, pending visits with an active, unexpired pass across all dates. Recent activity contains the latest five operational audit events as action and IST timestamp, without visitor identities. Counters and activity refresh on workspace requests. Other stations' changes are reflected on the next request.

There is no Phase 3 database migration. Phase 2 migration 005 is still required. The existing scanner PHP route and public CSS/JS allowlists cover the workspace and its local assets. Upload the matching PHP/CSS/JS set together. Rollback is a restore of the previous runtime files. No offline mutation or production background service is required.

## Verification and timings

Local disposable MySQL 8.4.13 with PHP 8.4 passed 35 PHP lint checks, both MySQL suites, timezone and local-midnight tests, and the Phase 2 registration and reporting regression. Scanner cases covered approval/check-in separation, unauthorized action and CSRF rejection, session binding with a second staff session, forced ticket expiry, replay, concurrent entry and exit, rollback when the audit actor foreign key fails, pass revocation and expiry, reconciliation, counters and HTML escaping.

Chromium passed 70 route and viewport checks, both genuine QR decode round trips, keyboard confirmation flow and no-JavaScript registration and scanner verification. The device switch, denial, missing-device fallback, held-code suppression and continuous stream used a simulated local canvas feed. A browser test dropped the response after a committed check-in and verified that the UI required reconciliation. The live region, focus management, and accessible camera label were exercised with browser locators. A standalone screen reader and physical camera were outside the test run. The shared-host Apache test served the intended CSS, JavaScript and local font assets, denied internal paths and redirected unauthenticated scanner requests. Live InfinityFree was outside this test run.

During testing, the viewfinder overflowed at 320 px, and the fetch code initially read a form property shadowed by a named action button. Both were fixed and retested. The fixtures were corrected to use an isolated date for boundary counts, a foreign-key audit failure for rollback, and scoped browser assertions for the check-in state and camera picker.

With the camera already running, one presentation and one explicit confirmation handle a routine approved entry or exit. Manual processing adds a verification submit after entering the code. When approval is pending, approval and entry take two explicit confirmations after verification. **Next visitor** clears the result for the next person while the camera stays active. Previously, an unapproved camera flow included navigation to visit details and reverification after approval.

One local automated Chromium run measured verification at 0.04 s at 390 px and 0.05 s at 1440 px. Check-in took 0.17 s at 390 px with a deliberately dropped response and reconciliation, and 0.06 s at 1440 px with an ordinary response. These measure synthetic browser interactions on loopback, not human task times or shared-host latency. The 3–5 s guard design target remains unmeasured with operators.

## Screenshots

| State | Desktop | Mobile |
| --- | --- | --- |
| Ready | [1440 px](screenshots/phase3/station-ready-1440.png) | [390 px](screenshots/phase3/station-ready-390.png) |
| Verified | [1440 px](screenshots/phase3/station-verified-1440.png) | [390 px](screenshots/phase3/station-verified-390.png) |
| Approval required | [1440 px](screenshots/phase3/station-approval-required-1440.png) | [390 px](screenshots/phase3/station-approval-required-390.png) |
| Checked in | [1440 px](screenshots/phase3/station-check-in-1440.png) | [390 px after reconciliation](screenshots/phase3/station-check-in-390.png) |
| Checkout | [1440 px](screenshots/phase3/station-checkout-1440.png) | [390 px](screenshots/phase3/station-checkout-390.png) |
| Invalid credential | [1440 px](screenshots/phase3/station-invalid-1440.png) | [390 px](screenshots/phase3/station-invalid-390.png) |
| Camera denied | [1440 px](screenshots/phase3/station-denied-1440.png) | [390 px](screenshots/phase3/station-denied-390.png) |

Next phase can extend the existing workspace verification boundary to short staff lookup codes, with expiry, rate limiting and unchanged explicit attendance confirmation.
