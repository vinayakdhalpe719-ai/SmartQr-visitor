# SmartVisit Viva Questions

1. **What is SmartVisit?** A PHP/MySQL visitor registration and reception system using QR passes.
2. **What problem does it address?** It replaces searchable and presence-related parts of a manual reception register.
3. **What marks the start of a visit?** A staff-confirmed check-in after approval and pass verification.
4. **What is the initial visit status?** Pending.
5. **What roles are supported?** Administrator and security guard.
6. **Who can access visitor registration?** Public visitors and authorized staff using the staff-assisted route.
7. **Who can export reports?** An administrator.
8. **Who can manage staff accounts?** An active administrator.
9. **Where is the authoritative state?** MySQL.
10. **Why are visits separated from visitors?** One visitor can have multiple scheduled visits.
11. **How are repeat visitors handled?** A supplied matching email can reuse the visitor record.
12. **Does email linkage prove identity?** No. Staff verify the visitor at reception.
13. **Which visitor fields are optional?** Email and organization.
14. **What does the entrance QR contain?** The configured public registration URL.
15. **What does a visitor QR contain?** A private verification token with no identity fields.
16. **How is the token generated?** A cryptographic HMAC uses a random form nonce and a secret generated for the session.
17. **What is stored in MySQL for QR verification?** A SHA-256 token digest and lifecycle timestamps.
18. **When does an issued pass expire?** At the end of its scheduled visit date in UTC.
19. **What is revocation?** Staff invalidate a pass before its natural expiry.
20. **What happens when a visit is cancelled?** Its pending status becomes cancelled and its pass is revoked.
21. **Can scanning alone perform check-in?** No. It only fills the verification field.
22. **What is the manual fallback?** Enter the private code on the authenticated scanner screen.
23. **Why does browser camera access require HTTPS?** Browsers restrict media access to secure contexts, with loopback exceptions.
24. **Which libraries handle QR?** qrcode-generator generates images and jsQR decodes pixel data.
25. **Why use PHP sessions?** They keep staff authentication state on the server between requests.
26. **Why regenerate the session ID?** It reduces the risk of a fixed pre-login session identifier persisting after sign-in.
27. **What information is in the session?** Account ID, last activity and CSRF state.
28. **What does HttpOnly do?** It prevents script access to the session cookie.
29. **What does Secure do?** It limits transmission of the cookie to HTTPS.
30. **How does logout work?** A valid POST invalidates the session and expires its cookie.
31. **What does CSRF protection check?** The submitted token matches the token assigned to that browser session.
32. **How are passwords stored?** As PHP-generated password hashes.
33. **How is a password checked?** PHP verifies it against the stored hash with password_verify.
34. **What prevents rapid login attempts?** A persistent, configurable MySQL rate window keyed by an address digest.
35. **Why use a generic invalid login message?** It avoids revealing whether an account exists.
36. **What is PDO?** PHP Data Objects, the interface for database connections and prepared statements.
37. **How are SQL parameters handled?** User values are bound to prepared statements.
38. **How is reflected HTML handled?** PHP escapes dynamic values when rendering them.
39. **Why do some operations use transactions?** Related writes should commit together or roll back together.
40. **How are concurrent check-ins resolved?** A row lock makes each request recheck the current visit status before writing.
41. **How does form replay prevention work?** The same submission and session produce the same unique stored digest and pass.
42. **How is visit duration computed?** MySQL calculates elapsed minutes between the stored timestamps.
43. **What makes the dashboard live?** It reads current visit and activity rows when requested.
44. **Why is pagination useful?** It keeps history views bounded and easier to navigate.
45. **How are CSV cells protected?** Formula-like values are prefixed with an apostrophe before CSV encoding.
46. **How does the app prevent loss of administrator access?** A transaction locks staff rows and checks that at least one administrator remains active.
47. **What does an activity event include?** An action, timestamp and staff or visit identifiers where applicable.
48. **Why is MySQL kept private?** Only the application and authorized operators need direct access.
49. **What does the dev router do?** It permits explicit application routes and runtime assets and denies internal files.
50. **How were the QR images tested?** Chromium rendered them and jsQR decoded their pixel data.
51. **Was a physical camera used in tests?** No. Image decoding and the browser permission-denied path were exercised.
52. **Why use isolated test databases?** Test fixtures and cleanup cannot affect operational records.
53. **What makes the Cloud preview private?** Access follows the Codex owner's authenticated preview portal.
54. **Why is GitHub Pages unsuitable for this app?** It serves static assets and does not run the PHP/MySQL backend.
55. **What is a realistic future improvement?** Add institution-specific retention automation and physical device acceptance tests.
