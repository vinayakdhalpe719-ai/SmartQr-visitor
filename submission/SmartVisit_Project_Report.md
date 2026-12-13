# SmartVisit

## QR-Based Visitor Check-In System

**IWT Academic Project Report**

Institution: [Institution name]

Department: [Department and program]

Submitted by: [Student name and roll number]

Supervisor: [Supervisor name]

Academic session: [Academic session]

## Certificate template

This is to certify that [student name], [roll number], submitted the project “SmartVisit — QR-Based Visitor Check-In System” for [course/program] during [academic session]. This template requires institutional verification.

Supervisor: ____________________

Examiner: ____________________

Date: ____________________

## Declaration template

I, [student name], declare that this submission accurately describes the project and the sources used. The student should review and sign this declaration according to institutional requirements.

Student signature: ____________________

Date: ____________________

## Acknowledgement

[Student to acknowledge the people, department and institution that supported the work.]

## Abstract

SmartVisit is a browser-based visitor registration and reception workflow implemented in PHP and MySQL. Visitors submit essential visit details and receive a private QR pass. Staff authenticate, approve pending visits, verify passes and explicitly confirm check-in and checkout. The system records changes, computes visit statistics and exports filtered reports. Testing used isolated MySQL databases, fictional data and Chromium-generated screenshots. Genuine QR images were decoded in Chromium. A physical camera and production deployment require separate acceptance.

## Table of contents

1. Introduction, problem and objectives
2. Existing system, proposed system and scope
3. Functional, non-functional, hardware and software requirements
4. Stack, architecture, use cases, data flow and entity relationships
5. Database schema, dictionary and modules
6. Implementation and application screenshots
7. Test methodology, observed results and security
8. Advantages, limitations, future work and conclusion
9. References and installation

## 1. Introduction

Reception teams need an orderly record of who is expected, who is inside and who has left. SmartVisit separates a planned visit from actual presence by requiring a staff-confirmed event for each arrival and departure.

## 2. Problem statement

A paper visitor register exposes past entries to other visitors, is difficult to search and makes it difficult to confirm whether someone is still inside. Registering online also cannot establish that a visitor has arrived.

## 3. Objectives

- Store visits and history in a relational database.
- Issue private, scannable passes and allow an authorized staff member to verify them.
- Enforce status rules, record activity and provide role-appropriate reports.
- Support keyboard navigation and layouts from phones through desktop screens.
- Preserve a repeatable setup and verification process.

## 4. Existing system

The reference workflow for this project is a manual reception log. Staff read and write entries, search records manually, and calculate totals from those records. Earlier SmartVisit milestones supplied responsive pages, then MySQL and real staff sign-in.

## 5. Proposed system

SmartVisit stores visits immediately as pending. Reception verifies an approved pass and records presence with a separate confirmation. Administrator access is required for staff accounts, exports and audit history.

## 6. Scope

This submission covers a single reception site, browser access, printed QR codes and UTC dates. Production identity verification, hosting, institutional policy and access to private records are operational responsibilities.

## 7. Functional requirements

Public and staff-assisted registration, QR issuance, entrance QR printing, staff login, permissions, approval, rejection, cancellation, revocation, check-in and checkout, activity records, live dashboard, searchable history, filtered reports, CSV export and staff account management.

## 8. Non-functional requirements

Keep visitor data private, maintain state consistency under concurrent operations, provide predictable errors, use accessible forms and visible keyboard focus, and support a development setup without a frontend build step.

## 9. Hardware requirements

A development computer capable of running PHP and MySQL, a browser-equipped reception terminal and an optional camera. A printer is optional for entrance signs and visitor passes. The project establishes no measured minimum CPU, RAM or throughput.

## 10. Software requirements

PHP 8.2 or later with PDO MySQL, MySQL 8.4 LTS, an HTML5 browser, and Apache or the PHP development server with the supplied router. Python 3 supports test automation. Browser testing also uses Python Playwright and Chromium.

## 11. Technology stack

HTML5 defines semantic pages. CSS provides responsive layout and visual components. Vanilla JavaScript handles browser-side interactions. PHP validates and renders forms, handles sessions, and runs PDO queries. MySQL applies relational constraints and transactions. qrcode-generator and jsQR handle browser QR generation and decoding.

## 12. System architecture

The browser sends requests to an allowlisted web boundary. PHP applies authorization and validates input before reaching MySQL. The database connection remains private. Visitor QR images are generated locally in the browser.

![System architecture](diagrams/architecture.png)

## 13. Use case diagram

Visitors register and show passes. Security guards carry out reception operations. Administrators can also manage accounts, inspect activity and export reports.

![Use cases](diagrams/use_cases.png)

## 14. Data flow diagrams

The architecture diagram describes the overall request boundary. The level-one diagram shows registration, verification, auditing and reporting data flows.

![Data flow](diagrams/data_flow.png)

## 15. ER diagram

A visitor can have many visits. Activity events can reference a staff account and a visit. Login rate limits are independent counters.

![Entity relationships](diagrams/database.png)

## 16. Database schema

The baseline builds the `admins`, `visitors`, `visits`, and `activity_logs` tables. Migrations 003 and 004 add roles, activation, login rate limits, visit references, approvals and QR revocation. Existing rows are preserved. New visits receive a unique reference. Legacy rows may have no reference or pass.

## 17. Data dictionary

| Entity | Principal fields | Purpose |
|---|---|---|
| admins | id, display_name, email, password_hash, role, is_active | Staff identity and access |
| visitors | id, full_name, organization, email | Minimal identity and optional contact |
| visits | id, visitor_id, host_name, purpose, visit_date, status | Visit schedule and lifecycle |
| visits | reference_code, approved_at, checked_in_at, checked_out_at | Unique reference, approval and presence |
| visits | qr_token_hash, qr_expires_at, qr_revoked_at | Verification, expiry and revocation |
| activity_logs | id, admin_id, visit_id, action, created_at | Authentication and operational history |
| login_rate_limits | client_key, attempts, expires_at | Persistent rate window per address digest |

## 18. Application modules

Public pages include the landing page, registration, visitor pass and privacy notice. Staff modules cover login, dashboard, visitor history, details and scanner. Administrator modules cover accounts, exports and auditing. CLI scripts handle database checks, migration, account creation and development server management.

## 19. Implementation details

Prepared PDO statements receive all operator data. The registration transaction writes visitor, visit and audit records together. A keyed token derived from the random submission and session secret is returned to the browser. The database stores its digest. The browser fragment avoids sending the token in a pass-page URL request. A database row lock serializes competing check-ins. The transaction also records each committed state change.

![Visit state workflow](diagrams/workflow.png)

## 20. Application screenshots

These images were captured in Chromium against the running application with fictional test data.

![Landing page](screenshots/landing-1440.png)

![Registration on a 390-pixel phone viewport](screenshots/register-390.png)

![Live dashboard with fictional test data](screenshots/dashboard-1440.png)

![Staff QR scanner on a phone viewport](screenshots/scanner-390.png)

## 21. Testing methodology

The HTTP suites created temporary fictional accounts and visits in an isolated MySQL database. They exercised complete request sequences, including capabilities denied to a guard. The concurrency check used two PHP servers against the same database. Chromium also checked overflow and page headings at five widths and decoded generated QR images from canvas pixels.

## 22. Actual test results

The MySQL authentication and operations suites passed. Checks covered duplicate registration, application restart, QR expiry and revocation, racing check-in, checkout duration, live dashboard, history filters, pagination, role changes, and escaped CSV output. Chromium passed 70 route and layout checks and decoded both QR formats. Simulated permission refusal reached the manual-entry path. See the accompanying test report for commands and external checks.

## 23. Security and privacy

The design uses prepared statements, output escaping, CSRF tokens, role guards, session rotation and inactivity timeout, private password hashes, QR digests, and a persistent login-rate window. Protected responses avoid caching. The database is private. The privacy notice explains what is collected and identifies the facility as the responsible party for retention and access requests.

## 24. Advantages

A visit has a clear status and history. Reception can distinguish approval from presence. Staff can search visits, see who is inside and export reports with figures calculated from stored records.

## 25. Limitations

The deployment is single-site and uses UTC. Repeat-visitor email matching does not verify identity. The organization controls retention and backup policy. The remote owner preview requires Codex access. Physical camera acceptance, production Apache configuration and hosted deployment were outside the executed test run.

## 26. Future enhancements

Potential extensions include organization-specific retention automation, multi-site access policies, approved visitor notifications, per-site time zones and configurable audit retention.

## 27. Conclusion

SmartVisit provides an end-to-end PHP/MySQL reception workflow. Persisted visits, two QR formats, explicit staff actions and administrator-only controls were exercised against MySQL and Chromium. Institution-specific policies and hardware acceptance remain deployment tasks.

## 28. References

- PHP manual — https://www.php.net/manual/en/
- MySQL 8.4 Reference Manual — https://dev.mysql.com/doc/refman/8.4/en/
- MDN MediaDevices.getUserMedia — https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia
- qrcode-generator — https://github.com/kazuhikoarase/qrcode-generator
- jsQR — https://github.com/cozmo/jsQR
- OWASP Cheat Sheet Series — https://cheatsheetseries.owasp.org/

## 29. Installation instructions

Install PHP and PDO MySQL, start MySQL, import the baseline to a fresh database, run migrations, and export connection settings. Create staff accounts using the CLI and a masked password prompt. Run the application using the supplied router. Installation_Guide.md and the repository README contain platform-specific commands.
