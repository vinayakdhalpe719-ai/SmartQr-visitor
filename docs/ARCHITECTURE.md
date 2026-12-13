# Architecture

## Request flow

The development server's explicit router permits application routes and public CSS, images and JavaScript. Apache has a matching route allowlist template. PHP renders HTML using reusable includes. Browser JavaScript draws QR images, controls a camera, toggles navigation, and handles print and confirmation controls. MySQL is the authoritative store.

## Staff authentication

1. GET sign-in starts a cookie-only PHP session and sends a random CSRF token in the form.
2. POST verifies CSRF and atomically counts the client address in MySQL. After the configured limit it returns HTTP 429. A prepared query finds an active staff account, and PHP verifies the password hash.
3. Success rotates the session ID. The session stores an account ID, last-activity timestamp, and its own CSRF value. Staff requests reload role and activation state from MySQL.
4. Operational pages require staff access. Reports, account management and activity history require an administrator. Logout validates a POST token and destroys the session and cookie.

## Visits and QR

Registration validates the form and starts a database transaction. A provided email can link repeat visits. Email linkage is an unverified contact match. Staff must confirm identity at reception. A random submission nonce and session key determine a private token. A unique hash lets a retry of the same form resolve to its original pass. The token is only returned in the pass URL fragment and submitted by staff in the scanner POST. The QR contains no identity fields.

Approval is a timestamp on a pending visit. A transaction locks a visit row before checking that an action is legal. Check-in requires the approved pending state and an unexpired, unrevoked pass. Checkout records departure and enables elapsed-minute calculations. Rejection and cancellation revoke the pass. An explicit revocation can invalidate a pending pass without changing visit status. Every committed change and its audit event share a transaction.

Entrance QR opens the configured registration URL. The browser scanner uses a camera feed and jsQR, or manual entry. A decoded QR fills the field. Verification and the action confirmation are distinct operations.

## Database and deployment

`admins` stores staff hashes, role and activation. `visitors` stores minimal contact details. `visits` links to a visitor and stores date, host, status, reference, QR digest and timestamps. `activity_logs` holds actor/action/visit metadata. `login_rate_limits` stores the address digest and rate window. Statistics are computed from visits using UTC. The app handles TLS-capable PDO configuration and encrypted web transport through the deployment server.

See the academic report for data definitions and diagrams and the README for runtime settings.
