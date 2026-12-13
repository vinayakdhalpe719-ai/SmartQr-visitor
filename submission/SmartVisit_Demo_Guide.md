# SmartVisit demonstration

1. Run `scripts/health-check.sh` and open the application. Use fictional visitor details only.
2. Sign in as a security guard in one browser profile. In another profile open the landing page and register a visitor for today's UTC date. Point out that the visit is pending.
3. Print or save the visitor pass. Show the reference and explain that the QR contains only a private token.
4. As the guard, find the visit in visitor history and approve it. Open the scanner and present the QR on a separate device over HTTPS, or paste the private code manually. Verify the pass. Confirm check-in, then verify the dashboard shows the visitor inside.
5. Confirm checkout. Open visit details to see the duration. When check-in and checkout are within one minute, a recorded 0-minute duration is expected.
6. Try opening the reports page as the guard and observe access denial. Sign in as an administrator, filter today's visits and export CSV. Open staff accounts and the activity log.
7. Open Entrance QR. Explain why a smartphone needs to be able to reach the configured address. A private Codex preview only works for its authorized audience.
8. Sign out and confirm a protected page returns to sign-in.

For a classroom without camera permission, use manual entry. Do not project an actual password or publish a usable pass.
