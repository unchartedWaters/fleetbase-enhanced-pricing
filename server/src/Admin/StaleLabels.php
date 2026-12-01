<?php

namespace Fleetbase\ExtendedServiceRates\Admin;

use Fleetbase\ExtendedServiceRates\Models\Customer;
use Fleetbase\ExtendedServiceRates\Models\DatedChange;
use Fleetbase\ExtendedServiceRates\Models\RateList;
use Fleetbase\ExtendedServiceRates\Models\RateListRow;

/**
 * A readable name for each stale entry a new version would leave: the store lists only kinds and
 * uuids. A customer is its Fleet-Ops name; a dated change, its path and date; a row, its
 * customer, rate list label and key values.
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
        $rows           = RateListRow::listOf(RateListRow::ofCompany($this->company)->whereKey($uuids['row'] ?? []));
        $rateLists      = RateList::listOf(RateList::ofCompany($this->company)->whereKey(
            array_map(static fn (RateListRow $row): string => $row->rate_list_uuid, $rows),
        ));
        $customers = Customer::listOf(Customer::ofCompany($this->company)->whereKey(array_merge(
            $uuids['customer'] ?? [],
            array_map(static fn (RateList $rateList): string => $rateList->pricing_customer_uuid, $rateLists),
        )));
        $names     = $this->names->customers(
            array_map(static fn (Customer $customer) => $customer->customer_uuid, $customers),
        );
        $byUuid    = [];
        foreach ($customers as $customer) {
            $byUuid[$customer->uuid] = $names[$customer->customer_uuid] ?? '';
            $labels[$customer->uuid] = $byUuid[$customer->uuid];
        }
        $rateListLabels = [];
        foreach ($rateLists as $rateList) {
            $customerName                      = $byUuid[$rateList->pricing_customer_uuid] ?? '';
            $rateListLabels[$rateList->uuid]   = $customerName . ' · ' . $rateList->label;
        }
        foreach ($rows as $row) {
            $key                = implode(' ', array_map(
                static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
                $row->key_values ?? [],
            ));
            $labels[$row->uuid] = ($rateListLabels[$row->rate_list_uuid] ?? '') . ' · ' . $key;
        }

        return $labels;
    }
}
