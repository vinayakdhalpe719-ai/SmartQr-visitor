# SmartVisit Production Batch B

Batch B starts from `61f1b7f8557a90c006215619921e1a0c332b0b23` on `smartvisit-production`. It adds one organization's settings, a visitor-facing directory, staff invitations and staff account controls. The hosted preview and its database were outside this work.

## Staff operations

| Action | Administrator | Security guard | Public visitor |
| --- | --- | --- | --- |
| Staff list, invite, revoke, assign roles, deactivate, issue reset, manage organization and directory | Yes | No | No |
| Own password settings, attendance workspace and visitor operations | Yes | Yes | No |
| Reports, CSV and administrative activity | Yes | No | No |
| Public registration and bearer-protected visitor pass | Yes | Yes | Yes |
| Invitation redemption | Valid invitation and CSRF only | Valid invitation and CSRF only | Valid invitation and CSRF only |

1. Open **Staff accounts**, enter a display name, email and role, and create the invitation. Copy the one-time link from the response and deliver it privately. SmartVisit does not send email and manual sharing does not verify mailbox ownership.
2. Open the HTTPS link and choose a password. Without JavaScript, paste the part after `#` into the invitation-code field. The invited person cannot select their email or role.
3. Sign in using the address assigned by the administrator. Issuing another link for that address replaces a pending onboarding link. Reset links are issued from active accounts and likewise replace a pending reset.
4. In **Account settings**, changing a password requires the current password and signs the account out on every device. A reset changes the password and revokes existing sessions. Role changes, deactivation and **Revoke sessions** invalidate the previous session generation. Administrators cannot demote or deactivate themselves, or issue themselves a reset link. An active administrator's role or active status can be changed only by another currently authorized administrator.

Links use independent 256-bit random credentials, stored by SHA-256 digest. The raw value appears only on the issuance response and in the URL fragment handed to the recipient. The client clears the fragment and sends the token only in the form POST. No token or password is echoed in redemption results or written to audits or browser storage. CSRF and a separate database-backed peer-address attempt bucket protect the redemption route. The transaction locks the staff roster and invitation, checks status and expiry, then records use and the credential update together. Tokens expire in 24 hours. Replays and expired, revoked or unknown links receive the same unavailable message. No public signup route creates accounts without a valid invite. The existing password hashes, sessions' secure cookie settings, logout and login limits remain in use.

## Organization and directory

**Organization settings** stores one record with public name, facility, reception contact, instructions and a privacy contact. Use public contact information in those fields. PNG and JPEG logos are checked for type, data size and dimensions and rendered as images from validated data URIs. Organization identity appears on registration, the visitor pass, the staff shell and the printable entrance and visitor passes. SmartVisit remains the product name.

Staff approval remains the default. Selecting automatic approval timestamps newly registered visits and records a system approval audit event. Verification and explicit staff check-in still apply. Changing the setting does not rewrite earlier visits.

**Departments** manages departments and hosts, with independent availability. The registration select exposes only names of available entries. Inactive departments also hide their hosts. Registration validates the selected entry on the server and copies its display text onto the visit. Renaming or disabling a directory entry cannot retroactively change that description. The original text entry remains available before the directory is configured. If the directory exists but every entry is disabled, staff must make an intended entry available.

## Migration, deployment and rollback

1. Back up the target database and runtime privately. Confirm the correct isolated preview database and inspect migrations 003–006 before applying 007. Keep `APP_REAL_VISITOR_INTAKE=0` on the isolated preview.
2. For a managed upgrade, run `php scripts/migrate.php` with the schema account. Migration `007_staff_organization.sql` adds the admin session generation and four tables. It preserves historic accounts, visits and audits. The runner checks each statement separately so it can resume and rerun safely.
3. On panel-only hosting, inspect `admins.session_version` first. Run the first `ALTER` only if that column is missing, then run the four `CREATE TABLE IF NOT EXISTS` statements. For a fresh database, use the current baseline and apply pending migrations 003 and 004, as described in the [preview guide](../v2/PREVIEW_DEPLOYMENT_GUIDE.md). The current baseline includes 005–007 structures.
4. Check the runtime grants against [README](../../README.md). The new tables need table-level read, insert and update. Keep the administrator, staff and schema identities separate where the host permits it. Verify the HTTPS `APP_BASE_URL` before sharing an invitation. Existing sessions need a new sign-in after upgrading.
5. Generate the allowlisted archive using `python3 scripts/package-preview.py /tmp/SmartVisit_Batch_B.zip`. Upload the entire matching runtime and access rules only after explicit approval. Retain the private config and pass-code key. Do not upload migration SQL, tests or docs into the document root.
6. If rollback is required, preserve the additive schema and revoke outstanding preview invitations before rolling back. Block staff access and invalidate stored PHP sessions across devices before serving the old runtime, since it does not honor the new session generation. Restore the matching Batch A files and access rules. Resume access only after reviewing that Batch A has the older direct administrator creation workflow.

## External services and limitations

Email delivery needs a separately approved transactional provider, verified sending domain, private credentials and delivery monitoring. OAuth requires provider credentials, an exact HTTPS callback, validated OIDC identity and explicit linkage to an authorized staff account. Administrator MFA remains an outstanding production requirement. These capabilities were deferred rather than exposing nonfunctional controls. Hosted and physical-device acceptance remain separate from the disposable tests.

## Verification

PHP lint passed for 42 files and JavaScript syntax passed. MySQL 8.4.13 and MariaDB 11.8.10 passed authentication, timezone, operations, 84 existing Chromium layouts and 28 new layout checks each. The added tests covered assignment and guard boundaries, CSRF, rate limits, invitation replacement, expiry, explicit revocation, concurrent redemption and replay, password change and reset, session revocation, logo validation, registration snapshots and the approval policy. The original attendance, QR, PDF, reports and audit regressions passed. The first run identified an optional PHP extension dependency in numeric ID validation. Replacing it with bounded ASCII validation resolved the failure on the minimal runtime.

Both engines passed fresh and populated migrations from V1, Phase 3 V2 and Batch A, including reruns. The 57-file archive passed disposable Apache/MySQL smoke testing with private configuration and allowlisted staff routes. Screenshots show fictional fixtures and contain no usable tokens. Physical device, printer, screen reader and hosted acceptance were outside these tests.

[Staff accounts](screenshots/batch-b/staff-1440.png) · [Departments](screenshots/batch-b/departments-1440.png) · [Mobile organization settings](screenshots/batch-b/organization-390.png) · [Mobile registration](screenshots/batch-b/registration-390.png) · [Visitor pass](screenshots/batch-b/pass-390.png)

Checkpoints: `552aa54` schema and session versions, `3dffe68` staff invitations and account controls, `7806c24` organization and directory, `b837116` cross-role checks and grants, `da33d1e` portable ID validation and runtime checks. The [report commit history](https://github.com/tanmaychouhan767-svg/smart-qr-visitor-system/commits/smartvisit-production/docs/production/BATCH_B_STAFF_ORGANIZATION.md) identifies the final verified commit.
