# SIMAD Business Management — Architecture

## Scope

Separate internal application for managing SIMAD customers, foundations, institutions,
products/packages, installations, licenses, subscriptions, invoices/payments, support,
feature requests, releases, monitoring, promotions, referrals, reports and administrators.

It does **not** share a database with SIMAD Madrasah. All SIMAD installations communicate
through the authenticated REST API in `routes/api.php`.

## Runtime

- PHP >= 8.1 (verified on PHP 8.4.27)
- MySQL >= 8.0 / MariaDB >= 10.6
- Apache with `mod_rewrite` (or equivalent server rewrite)
- No PHP framework, no Composer requirement for core operation

Frontend uses Tailwind CSS (CDN in this build), SweetAlert2, Chart.js and Lucide icons.
SweetAlert2, Chart.js and Lucide are vendored under `public/assets/vendor/` so they load
without internet; the layouts keep a CDN fallback when a local file is missing.
Tailwind itself still loads from CDN, so use a network connection or vendor it as well for
a fully air-gapped deployment.

## Request flow

```
Browser
  -> .htaccess / public/.htaccess
  -> public/index.php
  -> config/bootstrap.php (env, autoload, session, helpers, DB, routes)
  -> App\Core\Router
  -> middleware (auth, permission)
  -> App\Controllers\...
  -> App\Services\... -> App\Models\...
  -> resources/views/... (layout + view)
```

API flow:

```
SIMAD installation
  -> POST /api/v1/license/activate|validate|heartbeat ...
  -> App\Core\ApiGuard (timestamp, nonce, HMAC, rate limit)
  -> App\Controllers\Api\...
  -> signed JSON response
```

## Layers

- **Core** — router, request/response, DB (PDO singleton), auth, permissions, CSRF,
  validation, view rendering, audit log, settings, rate limiting.
- **Controllers** — HTTP orchestration only. Permission checks are explicit in every action
  (not just hidden menu items).
- **Models** — table mapping and small query helpers; base model supports soft delete.
- **Services** — multi-table business rules: licensing, subscription renewal, invoicing,
  dashboard aggregation, notifications.
- **Middleware** — `auth` and `guest` guards. Permission authorization is enforced per
  controller action via `authorize()`.
- **Views** — reusable layout/components. No SQL in views.
- **API** — versioned controllers, HMAC-signed requests and signed responses.

## Security decisions

- PDO prepared statements everywhere; identifiers only from whitelisted table/column maps.
- `password_hash` / `password_verify` (Argon2id when available, bcrypt fallback).
- CSRF token on every web POST/PUT/DELETE; verified in `App\Core\Csrf`.
- Session ID regenerated at login; cookies `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS.
- Login rate limiting by IP + username (`login_attempts`).
- API: per-request timestamp window, unique nonce, HMAC-SHA256 request signature,
  encrypted installation API secret (AES-256-GCM with `APP_KEY`), rate limit, signed responses.
- Uploads go to `storage/private/` and are served only through authorized controllers.
- Audit log captures actor, action, entity, IP and JSON metadata for sensitive changes.
- Production error details are written to `storage/logs/` and never rendered.
- `.env`, `config/`, `storage/`, `database/`, `docs/` blocked from web access.

## Multi-tenancy / installation boundary

`installations` is the technical identity of one SIMAD deployment. A license always points
to one installation and one customer. A customer may have multiple installations
(e.g. migration, staging), but only one active production license per package scope is
enforced in the service layer.

## Roles and permissions

Permissions are stored in `permissions` and assigned to `roles`; admins receive roles via
`admin_role_assignments`. A Super Admin role bypasses individual checks through
`App\Core\Auth::isSuperAdmin()`, while ordinary roles require explicit permissions.
Menu rendering uses the same permission checks as the controllers.

## Feature registry and package entitlements

Superadmin is the source of truth for sellable features and package composition.

- `features` stores the permanent, unique `code` received from SIMAD manifests. Labels
  (`name`, `description`) may change; the code and row identity are never deleted on rename.
- Newly discovered features enter the catalog as `unassigned` (“belum ditetapkan”). Only
  the Owner can change status to `active`/`inactive`; only `active` features can be checked
  on a package.
- `package_features.feature_id` links packages to catalog features. Legacy free-text
  `package_features.feature` values are preserved for display/migration and are never
  treated as entitlements.
- `package_config_versions` stores a checksum + full snapshot every time the canonical
  package/feature configuration changes. SIMAD receives the latest version and verifies
  the signed response.
- Internal packages receive every Owner-approved (`active`) feature without subscription
  billing. Trial packages use the Owner-selected feature subset.
- SIMAD pulls `/api/v1/package/config` and pushes its manifest to `/api/v1/features/sync`.
  Both directions use the existing HMAC-SHA256 installation identity.
- **Pengaturan → Sinkronisasi SIMAD** (`/settings/sync`) controls automatic manifest
  requests, the per-installation minimum request interval, and the fallback offline cache
  tolerance. It also lists hosted installations with their pulled config version, last
  manifest, pending request, and a per-installation sync action. The page is read-only for
  roles without `settings.manage`; the sync action requires `catalog.sync`.

SIMAD-side module lives in `D:\laragon\www\simad\features`:

- `registry.php` keeps `tb_feature_registry` (stable codes) and builds the manifest.
- `client.php` signs requests, verifies `X-Signature-Response`, writes an atomic cache.
- `gate.php` verifies the cached signature and authorizes mapped pages/APIs server-side.
- `upgrade.php` shows the package-upgrade notice without requiring the blocked module.
- `admin/feature_registry.php` shows status and a manual sync action.
- `scripts/sync_features.php` is the cron entry point.
- Hooks are minimal: one block at the end of `config/database.php` and one line at the end
  of `config/functions.php`. Unmapped legacy pages keep working; mapped modules are blocked
  by direct URL/API when not entitled.
- Without installation credentials SIMAD runs in legacy mode. Once credentials are set,
  the gate fails closed if the signed cache is missing, tampered, or older than the offline
  tolerance (default 30 days). No data is deleted when a feature is unavailable.

## Commercial license models and online updates

- `licenses.license_type` is the commercial model: `subscription`, `perpetual`,
  `internal`, or `trial`. The existing `licenses.type` column stays hosting-only
  (`cloud` / `self_hosted`). Perpetual and internal licenses use
  `ends_at = 9999-12-31` and expire only through an explicit status change.
- `licenses.update_entitlement` is independent from the license model:
  `none`, `included`, or `paid_upgrade`. Every change writes
  `update_entitlement_histories` with source, admin, and notes.
- Perpetual/internal licenses receive an Ed25519-signed token containing the license,
  installation, package, limits, and feature codes. `storage/keys` holds private keys
  (gitignored); `config/signing_public_keys.php` is copied to every SIMAD installation
  for offline verification. Paid perpetual upgrades create an invoice first and only
  change entitlement after finance verifies payment.
- `installations.update_policy` is separate from entitlement:
  `LATEST_ALLOWED`, `APPROVAL_REQUIRED` (default), or `PINNED_VERSION` with
  `pinned_version`. Changes are recorded in `installation_update_policy_histories`.
- `software_releases` carries `db_schema_version`, `min_php_version`, `dependencies`,
  `target_package_codes`, and Ed25519 `signature` metadata; `release_files` carries the
  same signature for the ZIP. Publishing requires a SHA-256 checksum and, when enabled,
  a valid signature. Old archives stay in private storage for rollback.
- `UpdateService` resolves the allowed release, checks entitlement, channel,
  compatibility, target packages, pinned version, and signature requirement. Both
  `latest` and `download` enforce the same rules; every download/install/failure is
  recorded in `simad_update_clients`.
- `scripts/sync_release.php` is the cron entry point for automatic release sync:
  `ClientReleaseService::syncLatest()` checks the official commit, imports/signs a new
  release, and opens deployments for every active installation. See `docs/release-sync.md`.
- SIMAD `features/update_client.php` verifies entitlement/policy, SHA-256, and Ed25519,
  backs up files and database, enables maintenance mode, runs staged migrations, copies
  only application files (never `config`, `uploads`, sessions, or customer data), runs a
  health check, and rolls back files and database on failure. History is stored in
  `simad_update_history`; `admin/update_center.php` and `scripts/update.php` expose it.

## Known integration risks

1. **SIMAD is procedural.** The feature client is isolated under `features/` with only two
   small hook points. Any future page must be mapped to a feature code in
   `config/feature_manifest.php` to be enforced; unmapped new pages are allowed until mapped.
2. **Self-Hosted monitoring** depends on outbound HTTPS from customer servers and explicit
   customer consent. Only metadata (version, heartbeat, storage) is accepted; no school data.
3. **Offline tolerance** means a revoked license cannot take effect instantly. Grace and
   validation intervals are configurable in Settings. SIMAD keeps the last signed cache
   until `SIMAD_FEATURE_CACHE_MAX_AGE_DAYS` (default 30).
4. **Update distribution** must stay pull-based. Installations download signed packages;
   the server never pushes files or executes remote code.
5. **Manifest trust boundary.** Only an activated installation with a valid API secret can
   submit features. Manifests can add/update catalog labels but cannot enable a package
   feature or change an existing code. Unknown payload entries are ignored.
6. **MySQL 8 vs MariaDB** — schema avoids MySQL-only JSON functions in hot paths; JSON
   columns are used only for metadata where MariaDB 10.6 compatible.
