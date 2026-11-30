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
- Emails are unique across the whole platform.

## API conventions

- Versioned under `/api/v1`; each version has its own route file.
- Thin controllers; business logic in `app/Services`.
- Validation in FormRequests; output through API Resources.
- Standard Laravel JSON for validation errors (422) and auth errors (401/403).
- Authentication: Laravel Sanctum personal access tokens for the mobile app.
- Lists are paginated; the app also supports incremental sync for offline use.
- Money: store as integer minor units or fixed-precision decimals, never floats.

## Code style and tests

- Format with Laravel Pint before committing.
- Feature tests for every endpoint; tenancy tests for every tenant model
  (business A cannot read or write business B).

## Open decisions

- Roles and permissions: Spatie `laravel-permission` with teams, or a small
  custom implementation. Decide when starting the roles step.
- Commission model details (per representative, per product, percentage or fixed).
- Offline sync conflict rules (who wins when a record changes on two devices).
- Urdu/RTL from day one or later.
