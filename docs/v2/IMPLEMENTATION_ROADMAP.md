# Implementation roadmap

| Phase | Scope | Dependency and exit condition |
| --- | --- | --- |
| 1. Foundation | Audit, baseline tests, Git branch/tag and architecture documents | Review the plan and confirm deployment assumptions before implementation. |
| 2. Registration and time | Minimal bilingual-ready form, Other reason validation, venue-local display, server UTC attendance and migration 005 if needed | Existing form entry points, approvals and V1 history remain compatible. Measure first-time task and verify local-midnight reports. |
| 3. Security workspace | Scanner/manual workspace, action tickets, single-screen approvals and policy-gated atomic entry, occupancy and accessible feedback | Existing role checks and row-lock state machine. Verify separate and combined paths and concurrency. |
| 4. Pass and recognition | Short staff code, protected pass status, printing, recognition/forget and express credential lifecycle | Use verified workspace transitions; stage migrations 006–007 and validate active-slot constraints before express rollout. |
| 5. Additional operations | Invitations and groups, walk-ins/kiosk, complete Hindi/English strings, overstay, analytics, documented offline reconciliation | Requires visit lifecycle, admin capabilities and reviewed data retention. Rehearse and test on a shared-host-like environment. |

Deploy by curated PHP runtime ZIP, including hidden access rules and only intended public assets. Test the exact package with host-compatible PHP and SQL, verify private paths and HTTPS, and stage optional features disabled by default. Keep version-specific rollback packages and backups. See [migration rollout](DATABASE_MIGRATION_PLAN.md) and the existing [InfinityFree guide](../../deploy/INFINITYFREE.md).

Next task is Phase 2, starting with a shared server-side way to format UTC timestamps in Asia/Kolkata and tests for local-midnight boundaries. Then update registration validation and minimal fields while keeping both public and staff paths consistent.
