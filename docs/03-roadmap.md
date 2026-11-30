# Roadmap

- [x] Project structure, `/api/v1` routing, health endpoint
- [x] Tenancy foundation: `businesses`, user business fields, tenant context,
      scope, middleware
- [ ] Install Laravel Sanctum; login, logout, current user endpoints
- [ ] Roles and permissions (database driven), user management by business admin
- [ ] Super admin: register and suspend businesses, create first admin
- [ ] Suppliers, fabric and finished-suit purchases
- [ ] Finished goods inventory with barcodes
- [ ] Manufacturing stages and batches
- [ ] Villages, customers, representatives; stock distribution
- [ ] Sales and recoveries (offline-friendly sync endpoints)
- [ ] Accounts, commission, settlement
- [ ] PDF reports and dashboards
- [ ] Audit log, notifications, hardening, deployment

## Next manual step

```bash
composer require laravel/sanctum
php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"
php artisan migrate
```
