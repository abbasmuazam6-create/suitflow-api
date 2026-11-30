# Architecture and conventions

## Repositories

- `suitflow-api`: this Laravel API.
- `suitflow-app`: the Flutter mobile app.

The API is the source of truth for field names and behavior. The app follows it.

## Multi-tenancy

**Single database, `business_id` on every business-owned table.**

- `businesses` is the tenant table (not scoped itself).
- Business-owned models use the `BelongsToBusiness` trait. It adds a global
  scope (`BusinessScope`) so every query is filtered to the current business, and
  sets `business_id` automatically on create.
- The current business is held in `TenantContext` (scoped singleton) and set by
  the `tenant` middleware from the authenticated user.
- **Fails closed:** with no tenant set, scoped queries return nothing and
  creating tenant rows throws `TenantViolationException`.
- Writing a row into a different business than the current one is refused.
- Bypass is explicit and narrow: `TenantContext::withoutTenancy()` for super
  admin or platform tools; `TenantContext::runAs()` for jobs and seeders.

Rules to remember:

- `User` is intentionally **not** scoped (it is loaded during authentication).
  Use `User::forBusiness($business)` for business user lists.
- Queued jobs must carry the business id and call `runAs()`.
- Add `business_id` indexes (usually composite with the common filter column) to
  every tenant table.
- Super admin users have `business_id = null` and `is_super_admin = true`. Their
  routes use a separate group without the `tenant` middleware.
- Users sign in with an email address or a phone number. Both are unique across the
  whole platform; either may be empty, never both. Emails are stored lowercase and
  phone numbers with spaces, dashes and brackets removed (`App\Support\PhoneNumber`).

## API conventions

- Versioned under `/api/v1`; each version has its own route file.
- Thin controllers; business logic in `app/Services`.
- Validation in FormRequests; output through API Resources.
- Standard Laravel JSON for validation errors (422) and auth errors (401/403).
- Authentication: Laravel Sanctum personal access tokens for the mobile app.
- Lists are paginated; the app also supports incremental sync for offline use.
- Money: store as integer minor units or fixed-precision decimals, never floats.

## Authentication

- `POST /api/v1/auth/login` with `login` (email or phone), `password`, optional
  `device_name`. Returns `token`, `token_type` and `user`. Limited to 5 attempts
  per minute per login name and address.
- `POST /api/v1/auth/logout` revokes the current token.
- `GET /api/v1/auth/me` returns the signed-in user as `{ "data": { ... } }`.
- Disabled accounts and users of suspended businesses get 403; wrong credentials 422.
- The first super admin is created with
  `php artisan db:seed --class=SuperAdminSeeder` (values come from `.env`).

## Roles and permissions

**Decision:** Spatie `laravel-permission` (v8, Laravel 13 compatible) with teams
on, and **`business_id` as the team key**. Chosen over a custom implementation
because it is the standard, well-tested option and supports per-business roles
out of the box.

Rules:

1. **Teams are on from the first migration.** `config/permission.php` sets
   `teams => true` and `team_foreign_key => 'business_id'` before the package
   tables were created. Do not change these; turning teams on later is painful.
2. **The team is the business, set in one place.** `TenantContext::set()` also
   calls `PermissionRegistrar::setPermissionsTeamId()`. The `tenant` middleware
   and `TenantContext::runAs()` both go through `set()`, so the tenant and the
   permission team cannot disagree in requests, jobs, seeders or tests. A new
   `TenantContext` resets the team to null, so a queue worker never carries the
   previous job's business into the next one.
3. **Permissions are global and defined in code.** One list in
   `App\Support\Access\Permissions` (named `module.action`, e.g.
   `inventory.manage`), seeded by `PermissionSeeder`. After adding one, run
   `php artisan db:seed --class=PermissionSeeder`.
4. **Roles are per business, created from templates.**
   `App\Support\Access\RoleTemplates` defines business admin, warehouse,
   production, representative and accountant. `AccessProvisioner::provisionRoles()`
   copies them into a business when it is created; running it again never
   duplicates roles or overwrites a business's changes. A stable `key` column on
   `roles` marks template roles (the name can be renamed freely; custom roles
   have no key).
5. **A business admin manages its own roles.** It can create roles and change
   which permissions each role has (`/api/v1/roles`, `/api/v1/permissions`,
   `PUT /api/v1/users/{user}/roles`). The `business_admin` role is protected: it
   always keeps every permission and cannot be deleted, so a business cannot
   lock itself out. A role still assigned to users cannot be deleted.
6. **The super admin is not a role.** It stays the `users.is_super_admin` flag
   (no business, so no team). `Gate::before` in `AppServiceProvider` lets it pass
   every check.
7. **Cross-business safety.** Spatie's `Role` model is deliberately NOT
   tenant-scoped: its permission cache stores every permission with its roles,
   and a global scope would poison that cache across businesses. Instead every
   role lookup goes through `RoleService`, which filters on `business_id`
   explicitly (a role of another business is a 404, and a role of another
   business in an assignment is a 422). Never use `Role::find()` or
   `$user->assignRole()` with an id that came from a request.

What the app receives: `/auth/login` and `/auth/me` return the user's `roles`
(names) and `permissions` (names) inside their business. Screens are built from
those, so changing a role never needs an app release.

## Code style and tests

- Format with Laravel Pint before committing.
- Feature tests for every endpoint; tenancy tests for every tenant model
  (business A cannot read or write business B).
- Role tests cover: business A's admin cannot see, edit or assign roles of
  business B; a user cannot be given a role of another business; permission
  checks respect the team.

## Open decisions

- Commission model details (per representative, per product, percentage or fixed).
- Offline sync conflict rules (who wins when a record changes on two devices).
- Credit sales, returns and stock write-offs.

## Decided

- Roles and permissions: Spatie `laravel-permission` with teams (see above).
- Urdu and English from day one (RTL-ready app; the API returns data, not
  display text, so text and numbers format on the device).
