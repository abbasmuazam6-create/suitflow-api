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

## Platform administration (super admin)

Routes live under `/api/v1/admin/businesses` behind `['auth:sanctum',
'super_admin']` and run without a tenant. The `super_admin` middleware
(`EnsureSuperAdmin`) lets only an active user with `is_super_admin` through, so
every business user gets 403, including a business admin holding every
permission.

| Method | Path | What it does |
|---|---|---|
| GET | `/admin/businesses` | Paginated list; filters `status`, `q` (name or slug), `per_page` |
| POST | `/admin/businesses` | Register a business and its first admin |
| GET | `/admin/businesses/{id}` | One business with its user count |
| PUT/PATCH | `/admin/businesses/{id}` | Change name, phone, address, manufacturing switch |
| POST | `/admin/businesses/{id}/suspend` | Block the business; data is kept |
| POST | `/admin/businesses/{id}/activate` | Lift the block |

Rules:

1. **Creation is one transaction.** `BusinessService::create()` creates the
   business, its five template roles (`AccessProvisioner::provisionRoles()`) and
   its first admin user holding the `business_admin` role. If any step fails,
   nothing is left behind. The new business starts with fresh, empty data.
2. **The first admin signs in with an email or a phone number** (at least one),
   normalised and checked for uniqueness in the same form the `User` model
   stores.
3. **Status has its own operations.** Updating a business cannot change its
   status, and the slug (generated from the name, unique, never changed) cannot
   be edited. Suspending is idempotent. A suspended business blocks new sign-ins,
   and tokens its users already hold are refused by the `tenant` middleware.
4. **Manufacturing can be switched off** per business: it is the
   `manufacturing_enabled` key in the business `settings` JSON (on by default),
   read through `Business::manufacturingEnabled()`. Other keys in `settings` are
   preserved when it changes.

## Platform dashboard (super admin, web)

The super admin works in a server-rendered Blade dashboard at `/admin`, not in
the mobile app. The Flutter app has no super admin screens; it is for business
roles only. The JSON endpoints above stay for tooling and tests.

- **Auth:** session login (`web` guard) at `/admin/login`, CSRF on every form,
  `throttle:platform-login` (5 per minute per login and IP). Only a super admin
  can sign in here; an unknown account, a wrong password and a business user all
  get the same message. A disabled super admin is told so.
- **Gate:** every page sits behind `['auth', 'super_admin']`; guests go to the
  login page, business users get 403. No `tenant` middleware.
- **No build step:** plain Blade and one stylesheet (`public/css/platform.css`,
  light and dark, system fonts). Vite and npm are not needed, so CI has no asset
  build.
- **Same rules as the API:** business forms reuse the API form requests and
  `BusinessService`; user forms go through `PlatformUserService`, which wraps
  `UserService` and `RoleService` in `TenantContext::runAs()` for the chosen
  business.

| Page | What the super admin does |
|---|---|
| `/admin` | Figures, businesses with no active admin, newest businesses |
| `/admin/businesses` | List, search, filter by status; add; edit; suspend; activate |
| `/admin/users` | List users of every business; filter by business, status, search; add; edit; disable; enable |
| `/admin/users/{id}/edit` | Change name, email, phone, password (blank keeps it), roles; move to another business |

Rules:

1. Super admins are never listed or editable as business users (404).
2. The super admin may grant or remove the Business Admin role; the
   last-active-admin rule still holds for every business.
3. **Moving a user** removes their roles in the old business, revokes their
   tokens and assigns the chosen roles of the new business. It is refused if the
   target is the same business, if the user is the only active Business Admin of
   the old one, or if a chosen role belongs to another business.
4. Changing a password, or disabling a user, revokes their tokens.

## User management (business admin)

Routes are behind `['auth:sanctum', 'tenant']`, so everything happens inside the
caller's business. `users.view` is needed to read, `users.manage` to change.

| Method | Path | What it does |
|---|---|---|
| GET | `/users` | Paginated list; filters `q` (name, email, phone), `is_active`, `role`, `per_page` |
| POST | `/users` | Create a user, optionally with `roles` (ids) |
| GET | `/users/{id}` | One user with their roles |
| PUT/PATCH | `/users/{id}` | Change name, email, phone, password |
| POST | `/users/{id}/disable` | Block the user and revoke all their tokens |
| POST | `/users/{id}/enable` | Lift the block |
| PUT | `/users/{id}/roles` | Replace the user's roles |

Rules:

1. **Scoped to the business.** `User` is not tenant-scoped, so `UserService`
   reads through `User::forBusiness()`. A user of another business is a 404.
   `business_id` and `is_super_admin` are never accepted from a request.
2. **Email or phone, never neither.** Both are normalised the same way as at
   sign-in (`App\Support\LoginIdentifiers`) and unique across the platform. An
   update that would leave a user with neither is rejected.
3. **Activation has its own operations.** An update never changes `is_active`,
   roles or business. Disabling revokes every token the user holds; a new
   password set by someone else does the same. You cannot disable yourself.
4. **Managing admins takes an admin.** Holding `users.manage` is not enough to
   edit, disable or re-role a Business Admin (403), nor to grant the Business
   Admin role to anyone, including yourself (422). Otherwise the permission
   could be used to take over a business.
5. **A business keeps an admin.** The last active Business Admin cannot give up
   the role; a disabled admin does not count as a remaining admin.
6. **Atomic creation.** Creating a user with roles is one transaction: if the
   roles are refused, the user is not created.

## Business options (switched by the super admin)

The product is "all options, no limitations": every capability exists, and the
ones some businesses will not want can be switched off per business by the super
admin (web dashboard create and edit pages, or the `features` map of
`/api/v1/admin/businesses`). The catalogue is `App\Support\Features`; values
live in `businesses.settings.features.<key>` (manufacturing stays under the older
`manufacturing_enabled`), default on.

Keys: manufacturing, quality_check, barcode_labels, stock_write_offs,
supplier_credit, supplier_returns, credit_sales, credit_limits, discounts,
sale_returns, offline_sync, commission, settlements, expenses, profit_reports,
reports, audit_log.

- Routes are guarded with the `feature:<key>` middleware (403 "This option is not
  enabled for your business."). Services call `TenantContext::requireFeature()`
  for options that live inside an endpoint (credit sales, discounts, quality
  check rejects).
- `/auth/me` returns `business.features` so the app hides what is off.
- Roles and permissions decide *who*; options decide *whether the business has
  the capability at all*.

## Business modules

All under `/api/v1`, behind `auth:sanctum` + `tenant` (routes in
`routes/api/modules.php`). Quantities are integer thousandths
(`App\Support\Quantity`); money is integer minor units.

- **Suppliers, fabric, products, purchases** (fabric or finished suits),
  supplier payments, supplier returns, supplier ledger. Finished suits get
  barcodes `SF000001` from per-business counters.
- **Inventory**: stock items with status (in_warehouse, with_representative,
  sold, written_off, returned_to_supplier), movements, labels, write-offs,
  fabric stock with weighted average cost. Cost prices are hidden from people
  without inventory/purchasing/accounts access.
- **Manufacturing** (`manufacturing`): production stages are data per business
  (defaults Cutting, Embroidery, Finishing, Quality check), batches, fabric
  issue, stage entries (in = out + rejected; rejects need `quality_check`),
  completion creates barcoded stock with an equal share of fabric and labour cost.
- **Villages, representatives, customers**: a representative may be linked to an
  app login and covers villages; customers belong to a village and
  representative.
- **Distribution**: issue stock to a representative and take it back by ids or
  scanned barcodes.
- **Representative scoping**: `AccessScope` limits a user who is linked to a
  representative (and lacks the matching "all" permission) to their own
  customers, stock, sales, recoveries, settlements and account. Users not linked
  to a representative are limited by permissions only.
- **Sales** (cash or credit; discounts need `discounts` and `sales.discount`;
  credit needs `credit_sales`; limits need `credit_limits`), **returns**
  (`sale_returns`; restock the suit, credit minus any cash refund) and
  **recoveries**. Customer balance = opening + unpaid part of sales -
  recoveries - net returns; `GET /customers/{id}/ledger`.
- **Offline sync** (`offline_sync`): `GET /sync/pull?since=` and
  `POST /sync/push`. Sales, recoveries and returns carry a `client_uuid`; a
  repeated upload returns the saved record (200 instead of 201, `duplicate`
  in push). The server decides stock conflicts: a sale of a suit that is no
  longer available is refused for that entry only and reported back.
- **Commission** (`commission`): rules are data (percent in hundredths of a
  percent or fixed per suit; earned on sale or on collection); a representative
  points to one rule. Computed on demand for any period.
- **Representative account and settlements** (`settlements`): balance (positive =
  the representative owes the business) = opening + cash collected - cash handed
  over - commission paid.
- **Expenses** (`expenses`), **profit and loss** (`profit_reports`; sections for
  options that are off are null), **dashboard**, **reports** (`reports`: sales,
  stock, receivables, representatives; JSON, the app prints) and **audit log**
  (`audit_log`; `AuditObserver` records creates and changes of business records).

## Code style and tests

- Format with Laravel Pint before committing.
- Feature tests for every endpoint; tenancy tests for every tenant model
  (business A cannot read or write business B).
- Role tests cover: business A's admin cannot see, edit or assign roles of
  business B; a user cannot be given a role of another business; permission
  checks respect the team.

## Open decisions

- Notifications and push messages.
- Hosted deployment and backups.
- Whether commission rules should be snapshotted per sale (today they are
  computed from the representative's current rule).

## Decided

- Commission, offline sync, credit sales, returns and write-offs are built with
  sensible defaults and every optional capability is a per-business option.
- Offline: sales, recoveries and returns are append-only with a `client_uuid`;
  the server decides stock conflicts per entry.

- Roles and permissions: Spatie `laravel-permission` with teams (see above).
- Urdu and English from day one (RTL-ready app; the API returns data, not
  display text, so text and numbers format on the device).
