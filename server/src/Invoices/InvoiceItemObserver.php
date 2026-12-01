<?php

declare(strict_types=1);

namespace Fleetbase\ExtendedServiceRates\Invoices;

/**
 * Observes Ledger's InvoiceItem. InvoiceCreated fires before the lines exist, so the lines
 * themselves are the hook.
 */
final class InvoiceItemObserver
{
    public function __construct(private readonly ItemEnricher $enricher)
    {
    }

    public function created(object $item): void
    {
        $attributes = method_exists($item, 'getAttributes') ? $item->getAttributes() : [];
        $item       = [];
        foreach (is_array($attributes) ? $attributes : [] as $key => $value) {
            $item[(string) $key] = $value;
        }
        $this->enricher->enrich($item);
    }
}
