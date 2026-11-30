# Roadmap

- [x] Project structure, `/api/v1` routing, health endpoint
- [x] Tenancy foundation: `businesses`, user business fields, tenant context,
      scope, middleware
- [x] Laravel Sanctum; login (email or phone), logout, current user endpoints
- [x] Roles and permissions (database driven, Spatie teams on `business_id`):
      catalogue, five role templates, role management and role assignment
- [ ] User management by business admin (create, edit, disable users)
- [ ] Super admin: register and suspend businesses, create first admin
- [ ] Suppliers, fabric and finished-suit purchases
- [ ] Finished goods inventory with barcodes
- [ ] Manufacturing stages and batches
- [ ] Villages, customers, representatives; stock distribution
- [ ] Sales and recoveries (offline-friendly sync endpoints)
- [ ] Accounts, commission, settlement
- [ ] PDF reports and dashboards
- [ ] Audit log, notifications, hardening, deployment
