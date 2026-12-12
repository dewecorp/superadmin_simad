# SIMAD Business Management — ERD / Data Model

```text
roles 1---* role_permissions *---1 permissions
roles 1---* admin_role_assignments *---1 admins

customers (billing/account owner: institution OR foundation)
  |-- 1:1 foundations
  |-- 1:* institutions
  |-- 1:* installations
  |-- 1:* subscriptions
  |-- 1:* invoices
  |-- 1:* tickets
  |-- 1:* feature_requests
  |-- 1:* referrals

foundations 1---* institutions                (institutions.foundation_id)
foundations 1---* foundation_institution_histories

products 1---* packages 1---* package_features
features 1---* package_features                    (package_features.feature_id)
installations 1---* feature_sync_logs
package_config_versions                            (global entitlement snapshots)

installations 1---* licenses
licenses 1---* license_validations
licenses 1---* subscription_histories
installations 1---* installation_heartbeats
installations 1---* update_deployments

packages 1---* subscriptions
customers 1---* subscriptions 1---* subscription_histories

subscriptions 1---* invoices
invoices 1---* invoice_items
invoices 1---* payments
payments 1---* payment_proofs

customers 1---* tickets 1---* ticket_messages 1---* ticket_attachments
customers 1---* feature_requests 1---* feature_request_histories

software_releases 1---* release_files
software_releases 1---* update_deployments

promotions 1---* promotion_usages
customers 1---* referrals

admins 1---* audit_logs
customers 1---* notifications
```

## Key constraints

- `customers.customer_number` UNIQUE, `customers.email` indexed.
- `institutions.npsn` UNIQUE when present (nullable unique); one `foundation_id` only —
  a madrasah cannot belong to two active foundations at once. Moves are recorded in
  `foundation_institution_histories`.
- `installations.installation_id` UNIQUE, `licenses.license_number` UNIQUE.
- `licenses.installation_id` + package snapshot keeps historical pricing.
- `subscriptions` period overlap is validated in the service layer.
- `invoices.invoice_number` UNIQUE; invoice line totals are snapshotted.
- `tickets.ticket_number` UNIQUE; `feature_requests.request_number` UNIQUE.
- `promotions.code` UNIQUE; one usage per promotion/customer/invoice.
- `api_nonces` UNIQUE(nonce) with timestamp for replay prevention.
- `features.code` UNIQUE and permanent; rename updates labels only. Features are never
  hard-deleted by manifest sync. `status`: `unassigned`, `active`, `inactive`.
- `package_features` UNIQUE(package_id, feature_id); legacy text column remains nullable.
- `package_config_versions.version` UNIQUE, `checksum` SHA-256 of the canonical snapshot.
  Snapshots are append-only; history is not overwritten.
- `feature_sync_logs` keeps installation, license, manifest version, payload hash and counts.
- `installations.feature_config_version` / `feature_sync_requested_at` track the last pulled
  config and a pending manifest sync request.
- `licenses.license_type` and `update_entitlement` are indexed; perpetual/internal licenses
  use `9999-12-31` and are not date-expired. `license_tokens` stores issued token hashes.
- `update_entitlement_histories` is append-only: old/new entitlement, source, notes, admin.
- `perpetual_upgrade_purchases` links license, package, versions, amount, invoice, payment,
  and status; entitlement changes only after verified payment.
- `installation_update_policy_histories` is append-only per installation policy change.
- `simad_update_clients` records client-side download/install/failure/rollback events with
  signature/checksum verification, backup paths, health status, and message.
- `release_target_packages` (release_id, package_id) constrains which packages may install
  a release; empty means all packages. `software_releases.signature` and
  `release_files.signature` store Ed25519 signatures over the SHA-256 checksum.
- `update_deployments` keeps from/target version, signature verification, backup paths,
  health status, rollback timestamp, and policy snapshot.
- `simad_update_history` (SIMAD side) records local update actions, verification, backups,
  health, and messages. Customer data tables are never truncated by the updater.
- Soft delete columns: customers, institutions, foundations, licenses, subscriptions,
  invoices, tickets, feature_requests, promotions, admins.

## Status vocabularies

- License: `pending`, `active`, `renewal_due`, `grace`, `expired`, `suspended`, `cancelled`.
- License model: `subscription`, `perpetual`, `internal`, `trial`.
- Update entitlement: `none`, `included`, `paid_upgrade`.
- Update policy: `LATEST_ALLOWED`, `APPROVAL_REQUIRED`, `PINNED_VERSION`.
- Update client event: `verified`, `downloading`, `installed`, `failed`, `rolled_back`.
- Perpetual upgrade: `invoiced`, `applied`, `cancelled`.
- Subscription: `draft`, `active`, `renewal_due`, `grace`, `expired`, `stopped`.
- Invoice: `unpaid`, `waiting_verification`, `paid`, `rejected`, `expired`, `cancelled`.
- Payment: `waiting_verification`, `verified`, `rejected`.
- Ticket: `new`, `in_progress`, `waiting_customer`, `waiting_development`, `done`, `closed`.
- Feature request: `submitted`, `evaluating`, `approved`, `roadmap`, `development`, `testing`, `done`, `rejected`.
- Release: `draft`, `published`, `archived`.

Numeric status names are kept in application constants/services to keep queries readable.

## Money and dates

- Money stored as `DECIMAL(15,2)` in IDR.
- Dates `DATE` for business periods, `DATETIME` for events.
- All timestamps use `Asia/Jakarta` by default (configurable in `.env`).
