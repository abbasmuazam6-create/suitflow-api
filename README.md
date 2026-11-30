# SuitFlow API

Laravel backend for **SuitFlow**, a multi-business app for suit businesses that
buy or manufacture suits and sell them through village representatives.

The mobile app lives in the `suitflow-app` repository (Flutter).

## Stack

- PHP 8.3+, Laravel 13
- MySQL (Laragon for local development)
- Laravel Sanctum for token authentication (to be installed, see roadmap)

## Local setup

```bash
composer install
cp .env.example .env        # on Windows: copy .env.example .env
php artisan key:generate
```

Create an empty MySQL database named `suitflow` in Laragon, check the `DB_*`
values in `.env` (Laragon defaults: user `root`, empty password), then:

```bash
php artisan migrate
php artisan serve
```

Check it works: open `http://localhost:8000/api/v1/health`.

## Everyday commands

```bash
composer test                 # run the test suite
./vendor/bin/pint             # format code (Laravel Pint)
php artisan route:list --path=api
```

## Project layout

```
app/
  Enums/                  # backed enums (statuses, types)
  Http/Controllers/Api/V1 # thin controllers
  Http/Middleware/        # SetCurrentBusiness (tenant resolution)
  Http/Requests/Api/V1    # validation (FormRequests)
  Http/Resources/Api/V1   # JSON output (API Resources)
  Models/Concerns/        # BelongsToBusiness (tenant scoping)
  Policies/               # authorization
  Services/               # business logic
  Support/Tenancy/        # tenant context, scope, exceptions
routes/api.php            # version prefixes
routes/api/v1.php         # v1 endpoints
docs/                     # requirements, architecture, roadmap
```

## Documentation

- [Requirements](docs/01-requirements.md)
- [Architecture and conventions](docs/02-architecture.md)
- [Roadmap](docs/03-roadmap.md)
