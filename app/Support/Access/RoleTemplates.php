<?php

namespace App\Support\Access;

/**
 * Starting roles copied into every new business. After that they belong to the
 * business: its admin can rename them, change their permissions, add roles of
 * its own. The business admin role is the exception, it always keeps every
 * permission so a business can never lock itself out.
 */
final class RoleTemplates
{
    public const BUSINESS_ADMIN = 'business_admin';

    public const WAREHOUSE = 'warehouse';

    public const PRODUCTION = 'production';

    public const REPRESENTATIVE = 'representative';

    public const ACCOUNTANT = 'accountant';

    /**
     * @return array<string, array{name: string, permissions: list<string>}>
     */
    public static function all(): array
    {
        return [
            self::BUSINESS_ADMIN => [
                'name' => 'Business Admin',
                'permissions' => Permissions::all(),
            ],
            self::WAREHOUSE => [
                'name' => 'Warehouse',
                'permissions' => [
                    Permissions::SUPPLIERS_VIEW,
                    Permissions::SUPPLIERS_MANAGE,
                    Permissions::PURCHASES_VIEW,
                    Permissions::PURCHASES_CREATE,
                    Permissions::INVENTORY_VIEW,
                    Permissions::INVENTORY_MANAGE,
                    Permissions::INVENTORY_WRITEOFF,
                    Permissions::DISTRIBUTION_VIEW,
                    Permissions::DISTRIBUTION_ISSUE,
                    Permissions::VILLAGES_VIEW,
                    Permissions::REPRESENTATIVES_VIEW,
                    Permissions::REPORTS_VIEW,
                ],
            ],
            self::PRODUCTION => [
                'name' => 'Production',
                'permissions' => [
                    Permissions::PRODUCTION_VIEW,
                    Permissions::PRODUCTION_MANAGE,
                    Permissions::INVENTORY_VIEW,
                ],
            ],
            self::REPRESENTATIVE => [
                'name' => 'Representative',
                'permissions' => [
                    Permissions::INVENTORY_VIEW,
                    Permissions::VILLAGES_VIEW,
                    Permissions::CUSTOMERS_VIEW,
                    Permissions::CUSTOMERS_MANAGE,
                    Permissions::SALES_VIEW_OWN,
                    Permissions::SALES_CREATE,
                    Permissions::SALES_RETURN,
                    Permissions::SALES_DISCOUNT,
                    Permissions::RECOVERIES_VIEW_OWN,
                    Permissions::RECOVERIES_CREATE,
                    Permissions::ACCOUNTS_VIEW_OWN,
                ],
            ],
            self::ACCOUNTANT => [
                'name' => 'Accountant',
                'permissions' => [
                    Permissions::ACCOUNTS_VIEW,
                    Permissions::ACCOUNTS_MANAGE,
                    Permissions::CUSTOMERS_VIEW,
                    Permissions::REPRESENTATIVES_VIEW,
                    Permissions::COMMISSION_VIEW,
                    Permissions::COMMISSION_MANAGE,
                    Permissions::SALES_VIEW_ALL,
                    Permissions::RECOVERIES_VIEW_ALL,
                    Permissions::SUPPLIERS_VIEW,
                    Permissions::PURCHASES_VIEW,
                    Permissions::PURCHASES_PAY,
                    Permissions::EXPENSES_VIEW,
                    Permissions::EXPENSES_MANAGE,
                    Permissions::REPORTS_VIEW,
                ],
            ],
        ];
    }
}
