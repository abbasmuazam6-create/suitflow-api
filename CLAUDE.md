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
- The first super admin comes from `php artisan db:seed --class=SuperAdminSeeder`,
  reading `SUPER_ADMIN_NAME`, `SUPER_ADMIN_EMAIL`, `SUPER_ADMIN_PASSWORD` from
  `.env` via `config/suitflow.php`. Never commit real values.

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

Follow `docs/03-roadmap.md`. Before building, raise these open decisions with
the owner: roles package (Spatie `laravel-permission` with teams vs a small
custom implementation), commission model, offline sync conflict rules, Urdu/RTL
from the start or later, and credit sales / returns / stock write-offs.
