<?php

namespace App\Support;

/**
 * Options a business can have switched on or off. The super admin controls
 * them per business (web dashboard or API); the app reads them from
 * `/auth/me` and hides what is off, and the API refuses what is off.
 *
 * Every option is ON unless the super admin turns it off. Add a new option by
 * adding one entry here; nothing else needs a migration.
 */
final class Features
{
    public const MANUFACTURING = 'manufacturing';

    public const QUALITY_CHECK = 'quality_check';

    public const SUPPLIER_CREDIT = 'supplier_credit';

    public const SUPPLIER_RETURNS = 'supplier_returns';

    public const BARCODE_LABELS = 'barcode_labels';

    public const STOCK_WRITE_OFFS = 'stock_write_offs';

    public const CREDIT_SALES = 'credit_sales';

    public const DISCOUNTS = 'discounts';

    public const SALE_RETURNS = 'sale_returns';

    public const SALE_RECEIPTS = 'sale_receipts';

    public const CREDIT_LIMITS = 'credit_limits';

    public const OFFLINE_SYNC = 'offline_sync';

    public const COMMISSION = 'commission';

    public const EXPENSES = 'expenses';

    public const SETTLEMENTS = 'settlements';

    public const PROFIT_REPORTS = 'profit_reports';

    public const REPORTS = 'reports';

    public const AUDIT_LOG = 'audit_log';

    /**
     * @return array<string, array{label: string, description: string, group: string}>
     */
    public static function catalogue(): array
    {
        return [
            self::MANUFACTURING => [
                'group' => 'Stock',
                'label' => 'Manufacturing',
                'description' => 'Fabric, cutting, embroidery, finishing and production batches. Off for businesses that only trade.',
            ],
            self::QUALITY_CHECK => [
                'group' => 'Stock',
                'label' => 'Quality check',
                'description' => 'Count passed and rejected pieces at the stages marked as quality check.',
            ],
            self::BARCODE_LABELS => [
                'group' => 'Stock',
                'label' => 'Barcode labels',
                'description' => 'Print or share barcode labels for suits.',
            ],
            self::STOCK_WRITE_OFFS => [
                'group' => 'Stock',
                'label' => 'Stock write-offs',
                'description' => 'Remove damaged or lost suits from stock with a reason.',
            ],
            self::SUPPLIER_CREDIT => [
                'group' => 'Purchasing',
                'label' => 'Pay suppliers later',
                'description' => 'Allow purchases that are only partly paid, and record supplier payments afterwards.',
            ],
            self::SUPPLIER_RETURNS => [
                'group' => 'Purchasing',
                'label' => 'Supplier returns',
                'description' => 'Send goods back to a supplier.',
            ],
            self::CREDIT_SALES => [
                'group' => 'Sales',
                'label' => 'Credit sales',
                'description' => 'Allow customers to buy now and pay later.',
            ],
            self::CREDIT_LIMITS => [
                'group' => 'Sales',
                'label' => 'Customer credit limits',
                'description' => 'Stop a credit sale that would take a customer over their limit.',
            ],
            self::DISCOUNTS => [
                'group' => 'Sales',
                'label' => 'Discounts',
                'description' => 'Allow a discount on a sale.',
            ],
            self::SALE_RETURNS => [
                'group' => 'Sales',
                'label' => 'Sale returns',
                'description' => 'Take back a suit from a customer and refund or credit them.',
            ],
            self::SALE_RECEIPTS => [
                'group' => 'Sales',
                'label' => 'Sale receipts',
                'description' => 'Print or share a receipt for a sale.',
            ],
            self::OFFLINE_SYNC => [
                'group' => 'Sales',
                'label' => 'Offline work and sync',
                'description' => 'Representatives can record sales and recoveries without signal and sync later.',
            ],
            self::COMMISSION => [
                'group' => 'Accounts',
                'label' => 'Commission',
                'description' => 'Commission rules for representatives and commission in their accounts.',
            ],
            self::SETTLEMENTS => [
                'group' => 'Accounts',
                'label' => 'Settlements',
                'description' => 'Settle accounts with a representative for a period.',
            ],
            self::EXPENSES => [
                'group' => 'Accounts',
                'label' => 'Expenses',
                'description' => 'Record business and representative expenses.',
            ],
            self::PROFIT_REPORTS => [
                'group' => 'Accounts',
                'label' => 'Profit and loss',
                'description' => 'Profit figures and the profit and loss report.',
            ],
            self::REPORTS => [
                'group' => 'Other',
                'label' => 'Reports',
                'description' => 'Printable reports for stock, ledgers, sales and settlements.',
            ],
            self::AUDIT_LOG => [
                'group' => 'Other',
                'label' => 'Audit log',
                'description' => 'Keep a history of who changed what.',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::catalogue());
    }

    /**
     * The catalogue grouped for display: group name => [key => entry].
     *
     * @return array<string, array<string, array{label: string, description: string, group: string}>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::catalogue() as $key => $entry) {
            $groups[$entry['group']][$key] = $entry;
        }

        return $groups;
    }
}
