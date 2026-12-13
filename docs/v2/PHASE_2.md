# Phase 2 registration and time

The visitor and staff entry points share one form and validation path. A walk-in provides a full name, person or department, and purpose. The form uses server time and defaults the recorded visit date to the Kolkata calendar date at registration. Organization and fictional email are opt-in. New visitors get separate visitor rows even when their names or submitted contacts match. Optional fictional email is stored on that visit. Historical profile emails and links are preserved. No phone field is collected.

The category list is Meeting, Delivery, Official work, Interview, Personal visit and Other. Historical Site visit and Other records keep their original categories and dates. Other accepts 1–160 Unicode code points after trimming and requires at least one letter or number. Control characters are rejected. Without JavaScript, the reason remains visible with conditional instructions and the server enforces the same rules. JavaScript reveals the field when relevant and disables it otherwise. The server ignores stale reasons outside Other. Authorized scanner results and visit details escape the reason, and reports also protect CSV cells from formula evaluation.

## Time semantics

- MySQL sessions stay at `+00:00`. PHP interprets stored timestamp strings as UTC and formats them in Asia/Kolkata. No stored offsets or timestamp rewrites are introduced. Registration derives the new walk-in date, timestamp and pass expiry from server time. A new pass expires at the next Kolkata midnight. Existing QR expiry instants are preserved.
- Check-in, checkout and approval remain server-side, using existing transaction and state checks. Durations use differences between UTC instants and are shown as whole minutes.
- History and report date filters use the registration instant, with inclusive IST dates converted to half-open UTC bounds in PHP. Dashboard registration counts use the same bounds. Current occupancy is across dates. Today's checkouts and their average duration are grouped by the checkout instant. Report averages belong to the filtered registration cohort. The original recorded visit date remains visible in visit details and CSV as a calendar date.
- The pass page displays its existing reference and QR without looking up private timestamps. Scheduled dates remain representable by the existing DATE field for a future authorized scheduling workflow. Current walk-in handlers ignore submitted date and time fields.

## Migration 005

The clean-install schema includes nullable `visits.custom_reason VARCHAR(160)`, nullable `visits.contact_email VARCHAR(254)`, and `idx_visits_created_at`. A V1 database needs `database/migrations/005_smart_registration.sql`. The single ALTER preserves old rows, timestamp values and passwords. It adds neither fabricated email values nor a new mandatory field. The existing unique visitor email constraint remains for legacy profiles.

1. Back up the database and confirm migrations 003–004 are present. Inspect `SHOW COLUMNS FROM visits` and `SHOW INDEX FROM visits`. On a complete clean install both columns and the index are already present. If a schema has some but not all of these objects, reconcile the specific missing definitions before using the normal runner.
2. Run `php scripts/migrate.php` against the selected database in a shell, or import 005 once in the selected V1 database through phpMyAdmin. Apply database changes before changing runtime files. Never re-import the fictional seed into an existing deployment.
3. Verify both nullable columns, the created-at index, historical row counts and administrator login. Smoke-test fictional registration and local-midnight report filtering.
4. Roll back by restoring the prior runtime files. Leave the additive columns and index in place to preserve reason and contact data. Review new registrations and their local visit dates before using V1 calendar-date reports for a mixed dataset. A database restore requires separate authorization and reconciliation of writes since backup.

Production packaging requires the registration stylesheet and script, the three local WOFF2 files and their licenses, and the updated root `.htaccess`. The ZIP currently tracked under `deploy/` is the historical V1 package. Follow the InfinityFree checklist for a V2 runtime upload. No named MySQL timezone data, new service, or Node dependency is needed.

## Verification

PHP 8.4 lint passed for 34 files and the shared time test passed with three PHP default timezone settings. The fresh MySQL 8.4 authentication and operations suites passed. IST midnight fixtures and duration checks ran through the live application. A first midnight fixture check failed because the expected record was outside the report preview's 20 rows. Filtering the fixture cohort isolated the correct boundary and the rerun passed in history, reports and CSV.

A separate disposable database used the V1 baseline from commit `d15333f`, migrations 003–004, five fictional visits and a fictional administrator. Migration 005 and its retry preserved the snapshots of the existing visit fields, timestamps, visitor rows and administrator record. The new columns were NULL on all five legacy visits. Local Apache served the three allowlisted fonts and denied internal paths. InfinityFree and physical camera operation were not tested in this phase.

Chromium passed 70 route/viewport checks, both QR decoding round trips, camera-denial fallback, keyboard selection, conditional validation and no-JavaScript registration. The workflow used synthetic inputs. Human registration timings remain unmeasured.

[Desktop](screenshots/register-1440.png) · [Mobile](screenshots/register-390.png) · [Other on desktop](screenshots/register-other-1440.png) · [Other on mobile](screenshots/register-other-390.png)
