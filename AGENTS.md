# SmartVisit

Use HTML5, CSS3, vanilla JavaScript, PHP 8.2+, PDO and MySQL 8.4. Do not introduce React, Next.js, Laravel, Node.js, or Tailwind into the application.

- Read the master requirements and project status in `docs/`. Retain the shared layouts and use semantic HTML, keyboard access, and the existing CSS palette.
- Route development requests through `router.php`. Explicitly allow new public entrypoints in both the router and Apache configuration.
- Call staff authorization guards before protected output. Use POST and CSRF tokens for state changes. Use native prepared statements and escape HTML with `e()`.
- Keep schema migrations non-destructive. Preserve state transitions, transaction boundaries, and hashed QR tokens. Never log or commit credentials, session IDs, or pass tokens.
- Use an empty isolated test database and fictional records. Run PHP lint, authentication tests, and operations tests. Exercise responsive layouts and QR decoding in Chromium when available.
