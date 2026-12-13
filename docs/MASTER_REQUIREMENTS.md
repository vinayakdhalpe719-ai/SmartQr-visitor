SMARTVISIT — AUTONOMOUS PROJECT COMPLETION

ROLE:
Act as a senior full-stack engineer, software architect, database engineer, QA engineer, DevOps engineer, UI/UX designer and technical documentation specialist.

REPOSITORY:
tanmaychouhan767-svg/smart-qr-visitor-system

OBJECTIVE:
Complete the existing SmartVisit QR-Based Visitor Check-In System from Phase 3 through final academic submission.

MANDATORY TECHNOLOGY STACK:
- HTML5
- CSS3
- Vanilla JavaScript
- PHP 8+
- MySQL 8+
- PDO
- Apache or PHP development server

Do not introduce React, Next.js, Laravel, Node.js or Tailwind.
Maintained QR libraries are permitted.

==================================================
1. AUTONOMOUS EXECUTION PROTOCOL
==================================================

Do not stop after completing an individual phase.
Do not wait for further instructions to proceed.
Do not ask for approval of routine implementation decisions.

Execute the following loop:

WHILE achievable project requirements remain incomplete:
    Inspect existing implementation.
    Identify pending requirements.
    Implement the next milestone.
    Run automated and functional tests.
    Diagnose failures.
    Fix failures.
    Rerun tests.
    Check for regressions.
    Update documentation.
    Save a Git checkpoint where supported.
    Continue to the next milestone.

Maintain:
- docs/MASTER_REQUIREMENTS.md
- docs/PROJECT_STATUS.md
- docs/AUDIT.md
- docs/TEST_REPORT.md

Save this entire instruction in MASTER_REQUIREMENTS.md.

Maintain PROJECT_STATUS.md with:
- Completed requirements
- Pending requirements
- Test results
- Current milestone
- Known bugs
- External blockers
- Next action

If execution limits interrupt development, save a precise
continuation checkpoint before stopping.

Only request user intervention for genuine external blockers,
missing permissions, credentials, destructive operations or
financial costs.

Never fabricate test results or completed features.

==================================================
2. RECOVER AND AUDIT EXISTING PROJECT
==================================================

Inspect the repository, Git branches, Git status, AGENTS.md,
README.md, source code, database schema and migrations.

Verify whether Phase 1, Phase 2 and Phase 3 are present.

Previously reported completed functionality:
- Seven responsive frontend pages
- PHP 8.4
- MySQL 8.4
- PDO MySQL connectivity
- Database schema and fictional seed data
- Real staff authentication
- Administrator and security guard roles
- PHP session management
- CSRF protection
- Login rate limiting
- Authentication audit logs
- Protected administration routes

Previously reported incomplete functionality:
- Persistent visitor registration
- Actual check-in and checkout
- Unique QR issuance
- Real QR scanning
- Live dashboard statistics
- Live reports
- Complete staff management
- Browser accessibility
- Final academic documentation

Do not assume previous reports are accurate.
Inspect and verify actual implementation.

Run existing tests and fix discovered regressions.

If Phase 3 changes are missing, inspect available branches
and recover them where possible.

Do not overwrite existing work or delete existing data.

==================================================
3. PRIORITY: FIX BROWSER ACCESSIBILITY
==================================================

The user cannot open the application in their browser.

The previous PHP server was running inside the cloud workspace
using:

php -S 127.0.0.1:3000

Investigate whether loopback binding, unavailable port forwarding,
workspace restrictions or configuration errors are responsible.

Run appropriate diagnostics, including:

pwd
git status
php -v
php -m
mysql --version
ss -ltn
curl -I http://127.0.0.1:3000/

Inspect PHP and MySQL startup logs.

Verify:
- PHP installation
- PDO MySQL extension
- MySQL service
- Database credentials
- Database connectivity
- Application HTTP responses
- Port availability
- Session cookies
- Application base URL
- Workspace preview support

For supported cloud previews, configure the development server
to listen on 0.0.0.0:3000 using a safe public document root
or development router.

Use the platform-supported preview or forwarded port mechanism.

Never expose MySQL publicly.
Never invent a public URL.
Never create an unauthorized public tunnel.

Protect configuration files, database scripts, internal files,
test files and secrets from HTTP access.

Create repeatable scripts:

scripts/setup-dev.sh
scripts/start-dev.sh
scripts/stop-dev.sh
scripts/health-check.sh

Make setup safe to rerun.
Do not reset existing databases.

Provide exact working setup instructions for Windows and WSL.

Include commands for:
- Installing PHP and MySQL
- Cloning the repository
- Configuring environment variables
- Creating the database
- Applying migrations
- Creating administrator and security guard accounts
- Starting the application
- Opening the application in a browser

If cloud browser access is unsupported, provide a tested local
alternative and document the limitation.

Do not stop development solely because cloud preview is unavailable.

==================================================
4. REAL VISITOR REGISTRATION AND VISIT MANAGEMENT
==================================================

Replace simulated visitor registration with real PHP and MySQL.

Implement:
- Public visitor registration
- Staff-assisted registration
- Server-side validation
- Client-side validation
- Persistent visitor records
- Persistent visit records
- Unique visit reference numbers
- Repeat visitor handling
- Duplicate submission prevention
- Visit approval
- Visit rejection
- Visit cancellation
- Check-in
- Checkout
- Automatic timestamps
- Visit duration calculation
- Visitor history
- Activity logs

Enforce valid status transitions:

pending -> checked_in -> checked_out
pending -> rejected
pending -> cancelled

Submitting registration must not automatically indicate
physical presence.

Require authorized staff verification for check-in.

Prevent duplicate check-ins and checkouts.
Use database transactions for related updates.
Use non-destructive database migrations.

Remove browser-only storage as the authoritative data source.

Verify that data persists across application restarts.

==================================================
5. COMPLETE QR CODE SYSTEM
==================================================

Implement two QR code types.

ENTRANCE QR:
- Opens the visitor registration website.
- Uses a configurable application base URL.
- Can be printed by authorized staff.
- Works with normal smartphone cameras.

UNIQUE VISITOR QR:
- Cryptographically secure random verification token.
- Store token hashes where practical.
- Genuine scannable QR code.
- Unique association with a visit.
- Expiration and revocation.
- No personal visitor information encoded directly.
- Printable digital visitor pass.
- Safe manual verification fallback.

QR SCANNER:
- Actual browser camera integration.
- Camera permission handling.
- QR detection.
- Manual code entry.
- Invalid code handling.
- Expired pass handling.
- Revoked pass handling.
- Already checked-in handling.
- Already checked-out handling.
- Valid pass verification.

Require authenticated staff authorization and CSRF protection
for state-changing operations.

Scanning a QR code alone must not perform a privileged action.

Explain HTTPS requirements for browser camera access.

Test genuine QR generation and decoding.
Do not claim physical camera testing unless performed.

==================================================
6. LIVE DASHBOARD AND REPORTS
==================================================

Replace fictional statistics with actual database queries.

Implement:
- Today's total visitors
- Currently inside
- Pending visits
- Checked-out visitors
- Rejected and cancelled visits
- Recent visitor activity
- Average visit duration
- Daily and weekly trends
- Visitor distribution by purpose
- Visitor search
- Status filters
- Date filters
- Pagination
- Visitor details
- Check-in and checkout controls
- Confirmation dialogs
- Meaningful empty states
- Error handling

Implement administrator-only reports:
- Date range selection
- Status filtering
- Summary statistics
- CSV export
- CSV formula injection prevention

Complete staff management:
- Create accounts
- Activate accounts
- Deactivate accounts
- Manage roles
- Prevent deactivation of the last active administrator
- Administrative activity log interface

Enforce permissions on the backend.

==================================================
7. UI AND UX REFINEMENT
==================================================

Preserve existing working layouts.

Design direction:
- Professional SaaS-style interface
- Navy blue, white and emerald palette
- Clean typography
- Consistent spacing
- Responsive navigation
- Accessible contrast
- Professional cards, tables and forms
- Clear status indicators
- Minimal unnecessary animations

Optimize:
- Landing page
- Registration page
- Visitor pass
- Staff login
- Dashboard
- Visitor management
- QR scanner
- Reports
- Staff management

Ensure keyboard navigation, visible focus states,
accessible labels and understandable validation messages.

Remove misleading demo functionality from completed features.

==================================================
8. SECURITY AND PRIVACY
==================================================

Perform a defensive security review covering:
- SQL injection prevention
- XSS prevention
- CSRF protection
- Authentication
- Authorization
- Session fixation prevention
- Session expiration
- Login rate limiting
- Safe error handling
- Server-side validation
- QR token unpredictability
- QR expiration
- Unauthorized visitor data access prevention
- Safe CSV export
- Duplicate request handling
- Concurrent visit state transitions
- Environment-based secrets
- Database least privilege
- Cache controls
- HTTP security headers
- Production configuration

Never store plaintext passwords.
Never commit credentials.
Never log passwords, session tokens or QR secrets.

Collect only necessary visitor information.
Provide a privacy notice and document data retention.

Use fictional data for development, tests and screenshots.

Ensure internal files are inaccessible through HTTP.

==================================================
9. COMPREHENSIVE TESTING
==================================================

Create repeatable automated tests.

Test:
- Registration
- Registration validation
- Database persistence
- Staff login
- Invalid login
- Role permissions
- Visit approval
- Visit rejection
- QR generation
- QR decoding
- QR verification
- Check-in
- Checkout
- Duplicate action prevention
- Dashboard statistics
- Search
- Filters
- Pagination
- Reports
- CSV export
- Staff management
- Logout

Test complete end-to-end workflow:

Visitor registers.
Database stores visit.
Visitor receives unique QR pass.
Security guard signs in.
Security guard verifies pass.
Security guard checks visitor in.
Dashboard updates.
Security guard checks visitor out.
Visit duration and reports update.

Test responsive layouts at:
320px
390px
768px
1024px
1440px

Test reliability:
- Database temporarily unavailable
- Invalid input
- Expired sessions
- Expired QR passes
- Concurrent check-in requests
- Repeated submissions
- Empty database
- Application restart

Use isolated test data or a separate test database.

Run PHP lint, JavaScript syntax checks and browser tests.

Fix reproducible failures and rerun tests.

Generate docs/TEST_REPORT.md with actual commands,
passed tests, failed tests, skipped tests and limitations.

==================================================
10. DEPLOYMENT READINESS
==================================================

Prepare:
- Local development setup
- Windows setup
- WSL Ubuntu setup
- Apache configuration
- MySQL configuration
- Environment variable examples
- Database migration instructions
- Administrator creation instructions
- Backup and restore instructions
- Production HTTPS configuration
- Health checks
- GitHub Actions CI

Optionally provide Docker Compose if it can be tested reliably.

Document an optional Azure deployment architecture:
- PHP application server
- Apache
- Private MySQL connectivity
- HTTPS
- Network security
- Environment variables

Do not purchase resources or create billable infrastructure.

Explain that GitHub Pages cannot run PHP and MySQL.

If public deployment is unavailable, document the remaining
manual hosting steps.

==================================================
11. ACADEMIC PROJECT DOCUMENTATION
==================================================

Create a complete IWT academic project report.

Include:
1. Cover page
2. Certificate template
3. Declaration template
4. Acknowledgement
5. Abstract
6. Table of contents
7. Introduction
8. Problem statement
9. Objectives
10. Existing system
11. Proposed system
12. Scope
13. Functional requirements
14. Non-functional requirements
15. Hardware requirements
16. Software requirements
17. Technology stack
18. System architecture
19. Use case diagram
20. Data flow diagrams
21. ER diagram
22. Database schema
23. Data dictionary
24. Application modules
25. Implementation details
26. Actual application screenshots
27. Testing methodology
28. Actual test results
29. Security and privacy
30. Advantages
31. Limitations
32. Future enhancements
33. Conclusion
34. References
35. Installation instructions

Use actual implementation details.
Do not invent institutional information or signatures.
Use placeholders for missing academic details.

Generate genuine screenshots from the running application.

Create:
- Project report
- Project presentation
- At least 50 viva questions with concise answers
- Project demonstration script
- Installation guide
- Architecture diagrams
- Database diagrams
- Workflow diagrams

Generate PDF, DOCX and PPTX files where supported.

If export tools are unavailable, provide complete editable
source documents and exact export instructions.

==================================================
12. FINAL SUBMISSION PACKAGE
==================================================

Organize deliverables:

submission/
    SmartVisit_Project_Report.pdf
    SmartVisit_Project_Report.docx
    SmartVisit_Presentation.pptx
    SmartVisit_Viva_Questions.pdf
    SmartVisit_Demo_Guide.md
    Installation_Guide.md
    Test_Report.md
    diagrams/
    screenshots/

Include complete application source code, database schema,
migrations, fictional seed data, scripts, tests and README.

Create a clean final ZIP archive where supported.

Exclude:
- Actual credentials
- Private environment files
- Real visitor data
- Session files
- Database data directories
- Temporary files
- Unnecessary caches
- Git metadata

Do not claim unavailable files were generated.

==================================================
13. FINAL ACCEPTANCE CRITERIA
==================================================

The project is complete only when:

[ ] Application starts using documented commands.
[ ] Database connectivity works.
[ ] Database migrations work.
[ ] Administrator login works.
[ ] Security guard login works.
[ ] Registration stores persistent records.
[ ] Unique scannable QR passes work.
[ ] Staff QR verification works.
[ ] Check-in persists.
[ ] Checkout persists.
[ ] Dashboard uses live data.
[ ] Visitor search and filters work.
[ ] Reports and CSV exports work.
[ ] Staff management works.
[ ] Role permissions are enforced.
[ ] Responsive interfaces work.
[ ] Security tests pass.
[ ] End-to-end visitor workflow passes.
[ ] Documentation matches implementation.
[ ] Screenshots are genuine.
[ ] Submission documents are prepared.
[ ] Secrets are excluded from Git.
[ ] Browser access or tested local alternative works.
[ ] Remaining external blockers are documented.

If any achievable criterion fails:
Return to implementation.
Fix the failure.
Rerun tests.
Continue the development loop.

==================================================
14. GIT MANAGEMENT
==================================================

Preserve existing work.
Do not force-push.
Do not rewrite repository history.
Do not delete unrelated files.
Use descriptive milestone commits where supported.
Do not commit secrets.

Prepare a final pull request containing:
- Implementation summary
- Database changes
- Test results
- Setup instructions
- Known limitations

Do not merge protected branches without authorization.

==================================================
15. FINAL RESPONSE
==================================================

After completing all achievable requirements, provide:

- Overall completion status
- Implemented features
- Architecture overview
- Database schema
- Application routes
- Actual test results
- Security review
- Working browser access instructions
- Exact local setup commands
- Deployment instructions
- Git branch and commit information
- Submission document paths
- Final ZIP path
- Remaining limitations
- Required manual actions

Do not invent URLs, deployments, tests or generated files.

START NOW.

First recover and audit the repository.
Then diagnose browser accessibility.
Then execute every remaining development milestone.

Continue automatically without waiting for another instruction.

Stop only when the complete project and final submission
package are ready, or genuine external blockers or execution
limits prevent further progress.