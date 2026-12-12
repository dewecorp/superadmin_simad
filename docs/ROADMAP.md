# SIMAD Business Management — Implementation Roadmap

## Phase 1 — Foundation (implemented)
- Modular project structure, env config, PDO database, migration runner.
- Admin authentication, first-run owner setup, login throttling, session hardening.
- Roles, permissions, role assignments, audit log.
- Super Admin layout, responsive sidebar/topbar, SweetAlert2 flash, dashboard shell.
- Initial dashboard metrics + charts driven by real database aggregates.

## Phase 2 — Customers, foundations, products (implemented)
- Customer CRUD, deactivate/activate, export CSV, activity history, contacts view.
- Foundations with member institutions and recorded institution moves.
- Institutions (madrasah) CRUD, one-foundation constraint.
- Products and packages with editable price/features; no hard-coded pricing.

## Phase 3 — Business (implemented)
- License generation, activation token, validation, suspend, cancel, domain transfer.
- Subscription creation, renewal, package change, stop, history.
- Invoices, line items, payments, manual proof upload/verification.
- Promotions and promotion usage tracking.
- Payment verification is the only path that can extend/activate a license.

## Phase 4 — Operations (implemented)
- Ticket queue, conversations, attachments, assignment, status history, satisfaction rating.
- Feature/custom request pipeline with history and developer notes.
- Notification feed, unread counter, open/redirect, and read-all.

## Phase 5 — Technology (implemented)
- Signed License Server API: activate, validate, heartbeat, packages, latest release, download.
- Installation monitoring with heartbeat freshness/storage warnings.
- Release uploads with SHA-256 integrity, signed distribution, deployment tracking.

## Phase 6 — Reporting (implemented)
- Revenue, growth, package mix, hosting mix, churn/renewal, tickets/custom, version distribution.
- Period filters, CSV (Excel-compatible) export, print-to-PDF report view.

## Phase 7 — Administration and hardening (implemented)
- Administrator CRUD, role assignment, account status, self profile and password change.
- Settings groups, audit log viewer, PDO SQL backup under private storage, authorized download.
- Server-side permission enforcement for every mutating action.
- HMAC API smoke test: activation, validation, heartbeat, package list, latest release,
  nonce replay rejection, signed responses, and cleanup of test records.
- PHP lint, route-to-controller validation, and page render smoke tests for all modules.

## Phase 8 — Feature registry & dynamic packages (implemented)
- Superadmin feature catalog from signed SIMAD manifests; permanent `feature_code`,
  auto `unassigned` status, Owner enable/disable, no deletion on rename.
- Package feature selection by checkboxes from the catalog; Starter, Professional, Yayasan,
  Internal, and Trial package skeletons (prices still require Owner configuration).
- Internal package receives all Owner-approved features without subscription billing.
- Versioned, checksummed package configuration history with signed API delivery.
- Hosting sync settings: automatic manifest requests, minimum request interval, offline
  cache tolerance, per-installation status, and manual sync from Superadmin.
- SIMAD feature module: local registry, signed pull client, verified local cache, server-side
  gate for direct URL/API access, upgrade notice page, manual + cron sync.
- Tests: registry ingestion/rename, status authorization, config checksum/versioning,
  signed API sync + replay rejection, UI catalog/package checkbox flow, SIMAD gate
  (allowed/denied/internal/tampered cache/offline expiry/path mapping).

## Phase 9 — Commercial license models & signed online updates (implemented)
- License models: `subscription`, `perpetual`, `internal`, `trial`; perpetual/internal
  never expire by date and are revoked only by explicit status.
- Update entitlement (`none`/`included`/`paid_upgrade`) is separate from license model;
  every change is recorded. Paid perpetual upgrades create an invoice and apply only
  after verified payment.
- Ed25519 perpetual license tokens, locally verifiable by SIMAD without continuous
  internet. Keys: private under `storage/keys`, public in `config/signing_public_keys.php`.
- Per-installation update policy (`LATEST_ALLOWED`, `APPROVAL_REQUIRED`,
  `PINNED_VERSION`), update channel, pinned version, and append-only policy history.
- Signed releases: SHA-256 checksum, Ed25519 signature, DB schema version, minimum
  PHP/version, dependencies, target packages, retained archives.
- API: `GET /api/v1/update/policy`, `GET /api/v1/license/token`; `latest` and
  `download` enforce entitlement, policy, compatibility, target package, and signature.
- SIMAD Update Center: signed pull client with backup, maintenance mode, migrations,
  health check, rollback, local history, admin UI, and CLI.
- Tests: 17 license/update scenarios, offline signature verification, and all previous
  registry/API/UI/gate suites.

## Deferred / requires external configuration
- Real payment gateway integration (architecture ready: payment provider fields).
- Email/WhatsApp delivery providers (settings and outbox ready in `notifications`).
- Automated off-site encrypted backup worker.
