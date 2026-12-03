<?php

namespace App\Support\Access;

/**
 * The one list of permissions in the system.
 *
 * Permissions are global and defined here in code (they describe what the
 * application can do). Which role gets which permission is data, per business.
 * After adding one, run: php artisan db:seed --class=PermissionSeeder
 *
 * Naming: "<module>.<action>". Modules with data that belongs to a single
 * representative have a *_own and a *_all variant.
 */
final class Permissions
{
    public const USERS_VIEW = 'users.view';

    public const USERS_MANAGE = 'users.manage';

    public const ROLES_VIEW = 'roles.view';

    public const ROLES_MANAGE = 'roles.manage';

    public const SETTINGS_VIEW = 'settings.view';

    public const SETTINGS_MANAGE = 'settings.manage';

    public const SUPPLIERS_VIEW = 'suppliers.view';

    public const SUPPLIERS_MANAGE = 'suppliers.manage';

    public const PURCHASES_VIEW = 'purchases.view';

    public const PURCHASES_CREATE = 'purchases.create';

    public const PURCHASES_PAY = 'purchases.pay';

    public const INVENTORY_VIEW = 'inventory.view';

    public const INVENTORY_MANAGE = 'inventory.manage';

    public const INVENTORY_WRITEOFF = 'inventory.writeoff';

    public const PRODUCTION_VIEW = 'production.view';

    public const PRODUCTION_MANAGE = 'production.manage';

    public const PRODUCTION_CONFIGURE = 'production.configure';

    public const DISTRIBUTION_VIEW = 'distribution.view';

    public const DISTRIBUTION_ISSUE = 'distribution.issue';

    public const VILLAGES_VIEW = 'villages.view';

    public const VILLAGES_MANAGE = 'villages.manage';

    public const REPRESENTATIVES_VIEW = 'representatives.view';

    public const REPRESENTATIVES_MANAGE = 'representatives.manage';

    public const CUSTOMERS_VIEW = 'customers.view';

    public const CUSTOMERS_MANAGE = 'customers.manage';

    public const SALES_VIEW_OWN = 'sales.view_own';

    public const SALES_VIEW_ALL = 'sales.view_all';

    public const SALES_CREATE = 'sales.create';

    public const SALES_RETURN = 'sales.return';

    public const SALES_DISCOUNT = 'sales.discount';

    public const RECOVERIES_VIEW_OWN = 'recoveries.view_own';

    public const RECOVERIES_VIEW_ALL = 'recoveries.view_all';

    public const RECOVERIES_CREATE = 'recoveries.create';

    public const ACCOUNTS_VIEW_OWN = 'accounts.view_own';

    public const ACCOUNTS_VIEW = 'accounts.view';

    public const ACCOUNTS_MANAGE = 'accounts.manage';

    public const COMMISSION_VIEW = 'commission.view';

    public const COMMISSION_MANAGE = 'commission.manage';

    public const EXPENSES_VIEW = 'expenses.view';

    public const EXPENSES_MANAGE = 'expenses.manage';

    public const REPORTS_VIEW = 'reports.view';

    public const AUDIT_VIEW = 'audit.view';

    /**
     * Permissions grouped by module, in the order the app shows them.
     *
     * @return array<string, list<string>>
     */
    public static function groups(): array
    {
        return [
            'users' => [self::USERS_VIEW, self::USERS_MANAGE],
            'roles' => [self::ROLES_VIEW, self::ROLES_MANAGE],
            'settings' => [self::SETTINGS_VIEW, self::SETTINGS_MANAGE],
            'suppliers' => [self::SUPPLIERS_VIEW, self::SUPPLIERS_MANAGE],
            'purchases' => [self::PURCHASES_VIEW, self::PURCHASES_CREATE, self::PURCHASES_PAY],
            'inventory' => [self::INVENTORY_VIEW, self::INVENTORY_MANAGE, self::INVENTORY_WRITEOFF],
            'production' => [self::PRODUCTION_VIEW, self::PRODUCTION_MANAGE, self::PRODUCTION_CONFIGURE],
            'distribution' => [self::DISTRIBUTION_VIEW, self::DISTRIBUTION_ISSUE],
            'villages' => [self::VILLAGES_VIEW, self::VILLAGES_MANAGE],
            'representatives' => [self::REPRESENTATIVES_VIEW, self::REPRESENTATIVES_MANAGE],
            'customers' => [self::CUSTOMERS_VIEW, self::CUSTOMERS_MANAGE],
            'sales' => [self::SALES_VIEW_OWN, self::SALES_VIEW_ALL, self::SALES_CREATE, self::SALES_RETURN, self::SALES_DISCOUNT],
            'recoveries' => [self::RECOVERIES_VIEW_OWN, self::RECOVERIES_VIEW_ALL, self::RECOVERIES_CREATE],
            'accounts' => [self::ACCOUNTS_VIEW_OWN, self::ACCOUNTS_VIEW, self::ACCOUNTS_MANAGE],
            'commission' => [self::COMMISSION_VIEW, self::COMMISSION_MANAGE],
            'expenses' => [self::EXPENSES_VIEW, self::EXPENSES_MANAGE],
            'reports' => [self::REPORTS_VIEW],
            'audit' => [self::AUDIT_VIEW],
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_merge(...array_values(self::groups()));
    }
}
