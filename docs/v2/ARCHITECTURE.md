# Proposed architecture

Keep the PHP page model, PDO and MySQL. Separate registration, credential lookup, visit transitions, reporting and settings into focused PHP modules behind existing routes and guards. Add small same-origin JSON endpoints only for scanner/status interactions where navigation creates friction. HTML forms remain available for manual actions. All mutations use POST and CSRF where session based. Escape HTML and preserve HTTPS, no-store for private responses, CSP, prepared queries, role and activation checks, logging and rate limits.

| Navigation | Pages and permissions |
| --- | --- |
| Public | Home → Register / Invitation → Pass → Status. Privacy and Forget recognition remain reachable. Kiosk uses a distinct shared-device session and never remembers visitors. |
| Guard | Sign-in → Security Workspace, with scanner/manual lookup in the same view. Walk-in, visit details and current occupancy remain one action away. |
| Administrator | Overview → Visits and reports, credentials, invitations/groups, staff, activity and settings. Administrators may also use the operational workspace. |

## Credential boundaries

- Visitor QR remains a high-entropy, expiring value stored by digest. Browser-fragment transport avoids putting raw values in ordinary request URLs. Status uses a separate high-entropy capability, exchanged via POST for a short-lived status session. Show only that visit's state, timestamps and generic instructions. A reference or manual lookup code never grants public access.
- Recognition is opt-in. After a guarded proof-of-possession flow, issue a high-entropy Secure, HttpOnly, SameSite cookie. Store its digest, profile binding, expiry and revocation. Confirm profile edits through the appropriate authenticated scope. Forget revokes the credential and clears the cookie. Profiles cannot be recovered through a public lookup by name or contact.
- Express credentials use a distinct token scope and digest. Staff see the necessary profile details and must confirm identity before creating or resuming an active visit. Recheck revocation and active-visit constraints inside the same transaction. Administrative rotate/revoke operations audit actor and target.
- Short codes use eight case-insensitive, unambiguous random characters as a starting design. Index a purpose-separated keyed digest, enforce uniqueness for active codes, retry collisions and expire codes alongside the pass or earlier. Restrict verification to authorized staff POST and throttle attempts per account plus connection. Return generic lookup failures for unknown codes. Keep raw credentials out of logs, exports and persistent browser storage.

## Attendance and time

Verification returns only a short-lived action ticket bound to the staff session, visit or credential, action, and expiry. A confirmed mutation consumes the ticket and rechecks current policy, staff permissions and visit/credential state under a database lock. Duplicate confirmation yields the previously recorded outcome or a conflict, never a second transition. Combined approval and check-in both commit with one authoritative UTC timestamp and correlated audit events. Separate approval remains the default until policy explicitly enables combination.

Keep stored UTC instants. Format event timestamps with PHP's `DateTimeImmutable` and `Asia/Kolkata`. Treat scheduled dates as venue-local calendar dates. Calculate reporting windows from consecutive local midnights converted to UTC and use half-open bounds. Keep duration arithmetic in UTC. Evaluate expiry against an absolute server instant.

The camera uses a visible HTTPS-only browser stream; pause while an action is pending and stop on logout, exit or permission loss. Non-JS/manual access uses the same verification and transition services.
