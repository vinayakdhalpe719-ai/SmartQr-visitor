---
title: "SmartVisit"
subtitle: "QR-based visitor check-in"
author: "[Student name] · [Institution]"
---

## Reception problem

- Paper logs are hard to search and can expose past entries.
- A booking alone cannot record physical presence.
- Reception needs to know who is inside now.

## Proposed workflow

- Register a visit and receive a private pass.
- Reception approves and verifies the pass.
- Staff separately confirm arrival and departure.
- Reports use persisted data.

## Architecture

![](diagrams/architecture.png){width=82%}

## Data model

![](diagrams/database.png){width=77%}

## Visit workflow

![](diagrams/workflow.png){width=85%}

## Security

- Scoped staff roles and live permission checks
- PHP sessions with rotation, expiry, and CSRF
- Password hashes and expiring QR digests
- Prepared queries, escaping, audit logs, row locking

## Live dashboard

![](screenshots/dashboard-1440.png){height=66%}

## Scanner

- Camera detection fills the pass code field.
- Staff verify the code and confirm check-in.
- Manual entry works when camera access is unavailable.

## Verification

- MySQL HTTP suites passed for both roles.
- Concurrent check-in committed only once.
- Chromium passed 70 layout checks and decoded both QR formats.
- Physical camera and production hosting remain deployment checks.

## Demonstration

1. Register a fictional visitor.
2. Approve and verify the pass.
3. Check in and then check out.
4. Show updated live totals and export a filtered report.

## Conclusion

A complete reception workflow backed by PHP and MySQL, with secure staff access and browser-based QR functionality.
