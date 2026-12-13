# Complete SmartVisit reception workflow and academic submission

## Implementation

- Keep the existing responsive PHP UI and secure staff sessions.
- Add live visitor registration and history, transactional state transitions, two QR formats and staff camera/manual verification.
- Add live dashboard summaries, protected reports and CSV, administrator account management, and activity history.
- Add a restricted development router, setup/health scripts, HTTPS Apache template, test automation, and academic submission artifacts.

## Database

Apply the Phase 2 baseline only to a fresh database. Run the non-destructive migration runner to apply or verify migrations 003 and 004. Migration 004 adds visit reference and QR approval/revocation fields plus staff activation.

## Verification

MySQL authentication and operations suites passed, including concurrent check-in, checkout, replay, restart persistence, permissions, and CSV escaping. Chromium passed 70 route and viewport checks and decoded both QR formats. PHP, shell and JavaScript syntax checks passed.

## Setup and limitations

See README.md and deploy/README.md for Windows, WSL, Codex Cloud, and Apache setup. Physical camera hardware and production HTTPS hosting need acceptance on the target deployment. The owner-only Cloud portal is configured and the application responds on its backing port. The executor could not verify owner-side access. The Git origin advertises no base ref, so this draft awaits an upstream base before publication.
