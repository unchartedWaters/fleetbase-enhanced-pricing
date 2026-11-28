<?php

namespace Fleetbase\EnhancedPricing\Admin;

use Fleetbase\EnhancedPricing\Models\Customer;
use Fleetbase\EnhancedPricing\Models\DatedChange;
use Fleetbase\EnhancedPricing\Models\PriceList;
use Fleetbase\EnhancedPricing\Models\PriceListRow;

/**
 * A readable name for each stale entry a new version would leave: the store lists only kinds and
 * uuids. A customer is its Fleet-Ops name; a dated change, its path and date; a row, its
 * customer, price list label and key values.
 */
final class StaleLabels
{
    public function __construct(private readonly string $company, private readonly Names $names)
    {
    }

    /**
     * @param list<array{kind: string, uuid: string, ...}> $stale
     *
     * @return array<string, string> by uuid
     */
    public function for(array $stale): array
    {
        $uuids = [];
        foreach ($stale as $entry) {
            $uuids[$entry['kind']][] = $entry['uuid'];
        }
        $labels  = [];
        $changes = DatedChange::listOf(DatedChange::ofCompany($this->company)->whereKey($uuids['dated_change'] ?? []));
        foreach ($changes as $change) {
            $labels[$change->uuid] = $change->path . ' · ' . $change->effective_from;
        }
        $rows           = PriceListRow::listOf(PriceListRow::ofCompany($this->company)->whereKey($uuids['row'] ?? []));
        $priceLists     = PriceList::listOf(PriceList::ofCompany($this->company)->whereKey(
            array_map(static fn (PriceListRow $row): string => $row->price_list_uuid, $rows),
        ));
        $customers = Customer::listOf(Customer::ofCompany($this->company)->whereKey(array_merge(
            $uuids['customer'] ?? [],
            array_map(static fn (PriceList $priceList): string => $priceList->pricing_customer_uuid, $priceLists),
        )));
        $names     = $this->names->customers(
            array_map(static fn (Customer $customer) => $customer->customer_uuid, $customers),
        );
        $byUuid    = [];
        foreach ($customers as $customer) {
            $byUuid[$customer->uuid] = $names[$customer->customer_uuid] ?? '';
            $labels[$customer->uuid] = $byUuid[$customer->uuid];
        }
        $priceListLabels = [];
        foreach ($priceLists as $priceList) {
            $customerName                      = $byUuid[$priceList->pricing_customer_uuid] ?? '';
            $priceListLabels[$priceList->uuid] = $customerName . ' · ' . $priceList->label;
        }
        foreach ($rows as $row) {
            $key                = implode(' ', array_map(
                static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
                $row->key_values ?? [],
            ));
            $labels[$row->uuid] = ($priceListLabels[$row->price_list_uuid] ?? '') . ' · ' . $key;
        }

        return $labels;
    }
}
