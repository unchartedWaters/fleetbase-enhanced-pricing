<?php

declare(strict_types=1);

namespace Fleetbase\ExtendedServiceRates\Invoices;

/**
 * Called once from the service provider's boot. Ledger is optional: without its model, nothing
 * is observed.
 */
final class Registration
{
    public const ITEM_MODEL = 'Fleetbase\\Ledger\\Models\\InvoiceItem';

    public static function register(): void
    {
        $model = self::ITEM_MODEL;
        if (class_exists($model)) {
            $model::observe(new InvoiceItemObserver(new ItemEnricher()));
        }
    }
}
