# SmartVisit 2.0 product requirements

SmartVisit is a shared-hosted PHP/MySQL academic demonstration for registering and processing visitors. V2 should shorten routine interactions while preserving staff confirmation and minimizing data collection. This foundation defines future work. The legacy audit records behavior verified in source.

| Capability | Requirement and outcome |
| --- | --- |
| Registration | Require full name, host/department and purpose. Ask for organization or fictional contact only when a documented workflow needs it. Selecting Other reveals a required custom reason with matching client and server validation. Use server time for arrival, check-in and checkout. |
| Returning visitor | Offer an explicit remember choice. A revocable browser or visitor credential can prefill appropriate details. Let visitors review, correct and forget them. Public requests must never look up profiles by name, email or phone. |
| Express entry | Administrators issue, rotate, expire and revoke reusable visitor credentials. A guard confirms entry and creates or resumes the appropriate visit. Credential possession is evidence of authorization to present a profile. Staff confirm personal identity according to site procedure. |
| Guard workspace | Put scanner, accessible manual lookup, status and next action together. Support continuous scanning, optional sound/vibration, entry/exit, and atomic Approve and Check In under an explicit policy. Preserve a separate approval path. |
| Pass | Keep a high-entropy QR, add a short staff-only lookup code, improve instructions and printing, and expose limited live status after validating a separate high-entropy capability. |
| Additional workflows | Invitations with expiry and replay controls, group registrations with distinct member records, shared reception kiosk with privacy reset, staff-assisted walk-ins, Hindi/English, configurable overstay cues and operational analytics. |
| Availability | Provide a documented offline reception procedure using minimal temporary records, later reconciliation and explicit attendance timestamps. The system cannot validate credentials while disconnected. |

Visitors register and hold passes. Guards verify and process visits, record walk-ins and view occupancy. Administrators handle analytics, staff, credentials, invitations, history, reports, activity logs and policy. Hosts are routing/display information. The initial model has no host account role.

All demo text and fixtures remain fictional. Retain HTTPS, server-side role enforcement, CSRF, expiry, revocation and audit history. Scope excludes biometrics, Aadhaar, location monitoring and AI APIs. Target elapsed times are 30–45 s for first registration, 5–10 s for returning registration and 3–5 s for routine guard processing. See [testing methodology](TESTING_AND_ACCEPTANCE.md).
