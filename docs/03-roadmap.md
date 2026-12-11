# Roadmap

- [x] Project structure, `/api/v1` routing, health endpoint
- [x] Tenancy foundation: `businesses`, user business fields, tenant context,
      scope, middleware
- [x] Laravel Sanctum; login (email or phone), logout, current user endpoints
- [x] Roles and permissions (database driven, Spatie teams on `business_id`):
      catalogue, five role templates, role management and role assignment
- [x] User management by business admin: list, create, edit, disable and enable
      users, scoped to the business (`/api/v1/users`)
- [x] Super admin: register, update, suspend and activate businesses; create
      the first business admin together with the business (`/api/v1/admin/businesses`)
- [x] Super admin web dashboard (Blade, `/admin`): add and edit businesses,
      suspend and activate them, add, edit, disable and enable users, move a
      user to another business. The Flutter app has no super admin screens.
- [x] Flutter foundation: design tokens (light and dark), shared widgets,
      English and Urdu with RTL, sign-in, session restore, permission-driven home
- [x] Business options the super admin can switch per business
- [x] Suppliers, fabric and finished-suit purchases
- [x] Finished goods inventory with barcodes
- [x] Manufacturing stages and batches
- [x] Villages, customers, representatives; stock distribution
- [x] Sales, returns and recoveries; offline sync endpoints
- [x] Accounts, commission, settlement, expenses, profit and loss
- [x] Dashboard and report endpoints (printing is done by the app)
- [x] Audit log
- [ ] Notifications, hardening, deployment
- [x] Flutter screens for every module (generic list, form, detail, reports)
- [ ] Flutter offline database and sync queue (decisions and plan in `docs/04-offline-sync.md`)
- [x] First testing round: suits chosen by product and quantity (or barcodes
      when the business uses them), refund cannot be below what was paid,
      richer dashboard data
- [x] App: refresh button and pull to refresh on every page, quick-add (+)
      next to linked fields, ledger screen with PDF statement, bulk barcode
      label printing (PDF), detailed dashboard home
- [x] Second round: limits and safeguards (API rate limit, ordered date ranges,
      input caps in the app), date and quick filters on lists, bordered PDF for
      every report, optional sale receipts (`sale_receipts` option), animated
      sign-in screen, form and dashboard polish
- [ ] Fabric module: confirm needs with the client (rolls, colours, outside
      workers, low-stock warning) before building more
- [ ] Second testing round fixes (owner's list)
- [ ] Notifications (events to confirm: stock issued to a representative,
      payment or settlement recorded)
