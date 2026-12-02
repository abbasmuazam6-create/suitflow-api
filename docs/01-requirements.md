# Requirements

## Summary

SuitFlow is one app used by many separate businesses. Each business buys or
manufactures suits, keeps them in a warehouse, issues stock to representatives
(one per village), and settles accounts with each representative.

## Business flow

### 1. Getting stock in (two sources)

- **Trading:** purchase finished suits.
- **Manufacturing:** purchase raw fabric, then cutting and issuance, embroidery
  work, and finishing with a quality check.

Both end in **finished goods inventory**, where every suit has a barcode, a cost
price, and a selling price.

### 2. Distribution and sales

- The **main warehouse** handles purchases and stock management.
- Stock is issued to **representatives**, one per village (Village 1, 2, 3 ...).
- Each representative makes **customer sales** in their village.

### 3. Accounts and settlement

Per representative and overall:

- sales, commission, payments and recoveries
- remaining stock and outstanding balance
- profit

## Multi-business (multi-tenant)

- A super admin registers a new business from the web dashboard (`/admin`).
- The new business starts with fresh, empty data.
- Businesses never see each other's data.
- Manufacturing can be switched off for businesses that only trade.

## Users and roles

All business roles use the same mobile app, each with its own screens and
actions. The super admin uses the web dashboard instead.

| Role | Scope |
|---|---|
| Super admin | Platform level, on the web dashboard: adds and suspends businesses, adds, edits, disables and moves users |
| Business admin | Everything inside the business; adds users; sees all members' data |
| Purchase / warehouse staff | Purchases, suppliers, stock, issuing stock |
| Production staff | Cutting, embroidery, finishing and quality check |
| Representative | Own stock, sales, recoveries, commission and balance |
| Accountant (optional) | Payments, settlements, expenses, profit reports |

Roles and permissions are stored in the database so they can be changed
without a code release.

## Modules

1. Suppliers and purchases (fabric, finished suits)
2. Manufacturing (configurable stages, batches, quality check)
3. Finished goods inventory (barcode, cost, selling price)
4. Distribution to representatives (issue and return)
5. Villages, customers, representative assignment
6. Sales (cash and credit), receipts
7. Recovery and payments
8. Accounts and settlement, commission rules
9. Profit
10. Users, roles, business settings
11. Dashboards per role
12. Audit log

## PDF reports

Stock, purchase and supplier ledger, production batch, representative
settlement statement, village-wise sales, customer ledger and outstanding,
commission, profit and loss, daily summary.

## Non-functional

- Fast, modern UI; light and dark themes.
- Representatives can work offline and sync later.
- Flexible: stages, commission rules, roles, and settings are data, not code.
- Barcode scanning and label printing.
- Possible Urdu and English (RTL) support.
