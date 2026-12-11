# SuitFlow API: working rules

Laravel backend for SuitFlow, a multi-tenant app where suit businesses buy or
manufacture suits, keep them in a warehouse, issue stock to village
representatives, and settle accounts with them. The Flutter client lives in the
`suitflow-app` repository. Work only in the two SuitFlow repos.

Read `README.md` and `docs/` (requirements, architecture, roadmap) before
changing anything. Keep `docs/` updated as decisions are made, including the
roadmap tick-boxes.

## Stack

- PHP 8.3, Laravel 13, MySQL (Laragon locally, database `suitflow`), Laravel
  Sanctum tokens.
- Tests run on SQLite in memory (`phpunit.xml`).
- Laravel 13 attribute style on models: `#[Fillable([...])]`, `#[Hidden([...])]`.
  Keep that style.

## Multi-tenancy (single database, `business_id` on every tenant table)

- `Business` / `businesses` is the tenant table and is not scoped.
- Tenant models use the `BelongsToBusiness` trait: it adds the `BusinessScope`
  global scope, sets `business_id` on create, and refuses writes into another
  business.
- The current business lives in `App\Support\Tenancy\TenantContext` (scoped
  singleton), set by the `tenant` middleware (`SetCurrentBusiness`) from the
  authenticated user.
- It fails closed: no tenant means no rows, and creating tenant rows without a
  business throws `TenantViolationException`.
- Bypass only explicitly: `TenantContext::withoutTenancy()` for platform tools,
  `TenantContext::runAs($business, fn)` for jobs and seeders. Queued jobs must
  carry `business_id`.
- `User` is deliberately NOT tenant-scoped (it is loaded during authentication).
  Use `User::forBusiness($business)`. `business_id` and `is_super_admin` are not
  mass-assignable.
- Super admin: `users.business_id` is null and `users.is_super_admin` is true.
  Super admin routes use `auth:sanctum` without the `tenant` middleware.
- Add composite indexes starting with `business_id` on every tenant table.

## API conventions

- Versioned under `/api/v1` (`routes/api.php` includes `routes/api/v1.php`).
- Thin controllers; logic in `app/Services`; validation in FormRequests
  (`app/Http/Requests/Api/V1`); output through API Resources
  (`app/Http/Resources/Api/V1`); policies in `app/Policies`.
- Standard Laravel JSON errors (422 validation, 401, 403). Lists are paginated.
- Money is integer minor units or fixed decimals, never floats.
- Stages, commission rules, roles and settings are data, not code. Roles and
  permissions live in the database, per business, changeable without a release.

## Authentication (done)

- Sign in with an email OR a phone number (field `login`). Emails are stored
  lowercase, phone numbers normalised (`App\Support\PhoneNumber`); both unique;
  either may be empty, never both.
- `POST /api/v1/auth/login` (`login`, `password`, optional `device_name`;
  throttled 5 per minute per login and IP) returns `token`, `token_type`,
  `user`. `POST /api/v1/auth/logout` revokes the current token.
  `GET /api/v1/auth/me` returns `{data: user}`. Wrong credentials 422; disabled
  user or suspended business 403.
- Sign-in lookup (`AuthService::findUser`): anything with an `@` is an email
  (dotless ones like `ali@shop` included), otherwise a phone; a Pakistani number
  matches in any of `0300…`, `92300…` and `+92300…`.
- The first super admin comes from `php artisan db:seed --class=SuperAdminSeeder`,
  reading `SUPER_ADMIN_NAME`, `SUPER_ADMIN_EMAIL`, `SUPER_ADMIN_PASSWORD` from
  `.env` via `config/suitflow.php`. Never commit real values.

## Roles and permissions (done)

- Spatie `laravel-permission` v8 with teams on and `business_id` as the team
  key (`config/permission.php`; never change it). The team is set in one place,
  `TenantContext::set()`, which the `tenant` middleware and `runAs()` both use.
- Permissions are global and live in code (`App\Support\Access\Permissions`),
  seeded by `PermissionSeeder`. Roles are per business, created from
  `App\Support\Access\RoleTemplates` via `AccessProvisioner::provisionRoles()`
  when a business is created (the business admin gets the `business_admin`
  role). The `business_admin` role always keeps every permission.
- The super admin is the `is_super_admin` flag with a `Gate::before` bypass, not
  a role.
- Spatie's `Role` is not tenant-scoped on purpose (its permission cache is
  global). Load and assign roles only through `RoleService`, which filters on
  `business_id`. Never trust a role id from a request with `Role::find()` or
  `$user->assignRole()`.
- Check access in policies with `$user->can('module.action')`, never by role name.

## Super admin API (done)

- `/api/v1/admin/businesses` (list, create, show, update, suspend, activate)
  sits behind `['auth:sanctum', 'super_admin']`, with no `tenant` middleware.
  `EnsureSuperAdmin` is the only gate; business users always get 403.
- Business logic is in `App\Services\BusinessService`. Creating a business also
  creates its template roles and first admin (with the `business_admin` role) in
  one transaction. Status changes only through suspend and activate; the slug
  never changes.
- Manufacturing on/off is `settings.manufacturing_enabled` (default on), read
  with `Business::manufacturingEnabled()`.

## Platform dashboard (done)

- The super admin uses a Blade web dashboard at `/admin` (routes `platform.*` in
  `routes/web.php`, controllers in `app/Http/Controllers/Platform`), not the
  mobile app. Session auth on the `web` guard, `['auth', 'super_admin']`, CSRF,
  login throttled by `platform-login`. No Vite or npm: one hand-written
  `public/css/platform.css`.
- It adds and edits businesses, suspends and activates them, and adds, edits,
  disables, enables and moves users. Logic is in `BusinessService` and
  `App\Services\PlatformUserService`; forms reuse the API validation.
- Super admins are never editable as business users. Keep the admin protection
  rules (last active admin, token revocation) when changing these pages.

## User management (done)

- `/api/v1/users` (list, create, show, update, disable, enable) plus
  `PUT /users/{id}/roles`, behind `['auth:sanctum', 'tenant']`. Logic in
  `App\Services\UserService`; reads go through `User::forBusiness()`, so a user
  of another business is a 404.
- Normalise email and phone with `App\Support\LoginIdentifiers` and build LIKE
  searches with `App\Support\LikePattern`.
- Only a Business Admin may edit, disable or re-role a Business Admin or grant
  that role; a business always keeps one active admin. This lives in
  `UserPolicy` and `RoleService::assign()`; keep it when adding user features.
- Disabling a user, or someone else setting their password, revokes their tokens.

## Business options and modules (done)

- Per-business options (`App\Support\Features`, 18 keys, default on) are switched
  by the super admin and exposed in `/auth/me` as `business.features`. Guard
  routes with `feature:<key>` or `TenantContext::requireFeature()`. See
  `docs/02-architecture.md` for the module list.
- Business routes live in `routes/api/modules.php`. Simple CRUD entities were
  generated (Service extends `Services\Concerns\CrudService`, Store/Update/List
  requests, Resource, Controller). Controllers take `int $id`, never route-model
  binding. Form requests authorize with `$user->can(Permissions::X)`; controllers
  use `ChecksPermissions::allow()`.
- Request rules that reference rows use `TenantRules` (`existsInBusiness`,
  `uniqueInBusiness`) so another business's ids are refused.
- A user linked to a representative record (and without the matching "all"
  permission) is limited to their own records through `AccessScope`.
- Uploads from the phone carry `client_uuid`; repeating one returns the saved
  record.
- `AuditObserver` (registered in `AppServiceProvider`) writes audit rows; add a
  new business model to its list.

## Stock selection, returns and dashboard (done)

- Sales and distributions pick suits with `StockService::lockSelection`: `ids`,
  `barcodes` or `lines[{product_id, quantity}]` (oldest stock first). Barcodes
  are optional; `GET stock-items/labels?ids=1,2,3` needs `barcode_labels`.
- A sale without `customer_id` is a walk-in sale: cash only (a credit sale
  without a customer is a 422 on `payment_type`). A recovery is refused when the
  customer owes nothing or the amount is more than they owe;
  `GET /customers?owing=1` lists only customers who owe.
- Delete (`DELETE path/{id}`, 204) exists for suppliers, fabrics, products,
  villages, representatives, customers, commission rules, expenses, production
  stages, recoveries and settlements, with the same permission as editing
  (recoveries and settlements: `accounts.manage`). A record other tables point at
  is a 422 on `id` (`CrudService::dependents()`); disable it instead. Recoveries
  and settlements can also be edited (amount, date, note; not the customer or
  representative). Sales, purchases, distributions and batches move stock, so
  they go through `App\Services\ReversalService` (see below).
- A return refund cannot be below what the customer already paid for those
  suits; the default refund is that minimum (`SaleService::recordReturn`).
- Dashboard `production` also carries `finished_total` and `finished_month` (good suits of completed batches).
- `GET /dashboard` returns only the blocks the user may see (sales today, month,
  7-day trend, payment split, top products, recent, stock and values,
  receivables and top debtors, recoveries, expenses, purchases, representatives,
  production, customers). Keep it permission-scoped.

## Undoing and editing stock-moving records (done)

- `GET {sales|purchases|distributions|production/batches}/{id}/impact` returns
  `{data: {can_delete, blockers[], effects[]}}` without changing anything.
  `DELETE` on the same path reverses the record and returns `{effects[]}`;
  it is a 422 on `id` (the blockers) when later work depends on it (a suit from
  a purchase or batch already issued or sold, fabric already used, an issued
  suit already sold, a distribution return whose suits left again).
- Deleting a sale puts unreturned suits back with the warehouse or
  representative and removes its returns; a purchase or batch removes its suits
  and moves fabric stock (batch gives fabric back, purchase takes it out) and
  removes the supplier payments linked to the purchase.
- `PUT` edits only what moves nothing: sale (date, note, customer, and `paid`
  on credit sales; response carries `effects`), purchase (reference, date,
  notes), distribution (date, note), batch (start date, notes). To change
  suits or quantities, delete and record again.
- Permissions: sales `sales.return`, purchases `purchases.create`,
  distributions `distribution.issue`, batches `production.manage`.

## Business profile and logo (done)

- `businesses` has `name`, `phone`, `email`, `address`, `city`, `tax_number`,
  `footer_note`, `logo_path`, `logo_updated_at`. `Business::profile()` is the
  one array the app and PDFs print; `/auth/me` carries it as `business` (with
  `has_logo` and `logo_version`, which changes with the logo).
- `GET /business` (any business user), `PUT /business` (`settings.manage`),
  `GET|POST|DELETE /business/logo` (POST and DELETE need `settings.manage`).
  The logo is a PNG or JPEG up to 1 MB on the private `local` disk, served only
  through the API (`BusinessProfileService`); SVG is refused.

## Safeguards

- Every list that takes `from` and `to` requires `to` on or after `from`.
- `throttleApi()` with the `api` limiter: 240 requests a minute per signed-in
  person (or address). Login keeps its own stricter limit.
- Request rules cap strings, amounts (9,000,000,000,000) and list sizes; keep
  adding a `max` to every new field.

## Tests and style

- A feature test for every endpoint, and a tenancy test for every tenant model
  (business A cannot read or write business B).
- Format with Laravel Pint (`./vendor/bin/pint`). CI runs `pint --test`, so an
  unformatted file fails the build.
- Run tests with `php artisan test`.

## Git workflow

- Commit directly to `main` in small commits with conventional messages
  (`feat:`, `fix:`, `docs:`, `chore:`). Run `git pull --rebase` before each push.
- After each push, read the GitHub Actions run and fix any red job before
  starting new work.
- Never commit `.env`, keys, passwords or tokens.

## Build order

Follow `docs/03-roadmap.md`. Decided: Spatie roles with teams, Urdu and English
from day one. Still to raise with the owner before the module that needs them:
commission model, offline sync conflict rules, and credit sales / returns /
stock write-offs.

## Offline queue support (done)

- `/auth/me` and login return `representative_id` for the signed-in user when
  they are linked to a representative record (null otherwise); the app turns its
  offline queue on for those users. See `docs/04-offline-sync.md`.
