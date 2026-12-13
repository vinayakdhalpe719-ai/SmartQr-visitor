# SmartVisit audit

The restored checkout contained untracked Phase 1–3 application files on an unborn `work` branch. The configured GitHub origin returned no HEAD or main ref. No existing app files or runtime data needed recovery from Git. The restored PHP server was stopped and no listener answered port 3000. The workspace PHP executable had PDO MySQL enabled. The existing MySQL container was stopped and was restarted in place. Its published host port is loopback only. The Cloud status returned an owner-only HTTP portal for port 3000.

The development router explicitly routes entry points and allows only runtime assets. Application secrets and DB data remain outside the checkout.

## Defensive review

| Area | Control and evidence |
| --- | --- |
| SQL and HTML | PDO binds user values, sort and mutation SQL are selected from fixed code, and templates escape dynamic output. Authentication and operations tests exercised invalid login input, reflected names, filtered history and CSV. |
| Authentication | Session identifiers rotate after sign-in. Idle timeout, cookie flags, credential errors, persistent address throttling and POST/CSRF logout were observed in the HTTP suite. |
| Authorization | Protected pages require a current active staff account. Administrator exports and mutations enforce role checks on the server. The test exercised forbidden guard requests and deactivation. |
| Personal data | Public pass URLs expose a random reference, and the private token lives in the fragment. QR payloads omit names. The public privacy notice explains purpose, optional fields and operator-managed retention. Email matching links history without proving identity. |
| Transactions | Registration, transitions and account changes use explicit transactions. Concurrent staff check-in requests produced one success and one conflict. Failed checks left the stored status unchanged. |
| Web boundary | Runtime router applies a content policy, camera permissions policy, no-referrer and nosniff. Protected responses are no-store. Internal files returned HTTP 404 in direct smoke tests. |
| Exports | Reports require administrator permissions. Formula-like cells are escaped before CSV serialization. Exports contain visitor data and should be stored according to institutional policy. |
| Deployment | MySQL is bound to loopback on this workspace. The README provides a restricted app account, while the disposable local Cloud container account has schema-level development privileges. Apache/TLS example and remote server-authenticated MySQL are supplied for deployment verification. |

Production responsibility includes HTTPS and trusted reverse proxy setup, per-site identity checking and retention, monitoring, and an authorized restore drill. No production infrastructure was provisioned.
