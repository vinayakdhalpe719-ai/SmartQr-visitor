# Database migration plan

No migration is executed against the existing installation in this phase. Version numbers below are a proposed order. Each later migration needs a reviewed SQL file and equivalent CLI and phpMyAdmin instructions.

| Proposed migration | Additive data model and purpose |
| --- | --- |
| 005 | Nullable `visits.custom_reason`, optional `visits.department_id`, and department lookup if needed. Existing historical Other rows remain valid with no custom reason. New Other requests require it in application validation. Separate local schedule date semantics from historical dates before any conversion. |
| 006 | `visitor_recognition_credentials` and `express_credentials`: profile FK, unique BINARY(32) digest, expiry, created/revoked timestamps and applicable actor or consent timestamps. Keep profiles in `visitors`. `active_visitor_visits` keyed by verified visitor ID with a unique visit FK serializes admission. |
| 007 | `visit_manual_codes` and `visit_status_credentials`: visit FK, unique digest and expiry/revocation. Use a dedicated indexed expiry column and database-backed scanner attempt buckets scoped by account and address. Allow existing V1 passes to continue through their current QR lookup. |
| 008 | `invitations` with digest, expiry, permitted uses and scheduling metadata, plus `visit_groups` and nullable visit group FK. Add settings for combined approval, overstay and other validated configuration. Extend audit actions without storing secrets. |

Use existing unsigned key types and matching FK widths, binary digest indexes and portable utf8mb4 text collations. Preserve staff hashes, foreign keys and historical references. Do not infer a profile merge from name or unverified contact. Use UTC for event timestamps. Review existing TIMESTAMP ranges on both MySQL and the host server. Define bounded retention for expired credentials, attempts and administrative events using maintenance actions or bounded request-time cleanup. No background worker is required.

Serialize express operations on the verified visitor row and unique active slot. Track existing checked-in history separately until reconciled. Reserve or reuse one active visit in the admission transaction, release the slot with checkout/cancellation, and reconcile any preexisting duplicate rows manually without deletion. Group and invitation use counts are checked and changed under the same transaction as associated registrations. Lock records in a documented order.

## Rollout and rollback

1. Confirm host server version, supported DDL, file quota, PHP timezone/HTTPS/PDO and backup/restore options. Export database and back up the current runtime securely. Rehearse on a disposable database including historical V1 rows, incomplete migration cases and non-ASCII data.
2. Apply additive migrations in order using the selected database. Check information schema before retrying, since DDL can commit independently of application transactions. Validate FK constraints, indexes, counts and existing staff authentication after each step.
3. Upload a curated runtime package with hidden access rules and keep private configuration separate. Gate new behavior until smoke tests and operator policy verification pass.
4. On regression, disable affected features and restore the previous PHP package, keeping compatible additive tables/columns. Reconcile any live V2 occupancy and preserve audit/event rows before reverting code. Use a database restore only with explicit authorization and a reconciliation plan for writes since the backup.
