<?php

namespace Fleetbase\ExtendedServiceRates\Store;

use Fleetbase\ExtendedServiceRates\Models\Customer;
use Fleetbase\ExtendedServiceRates\Models\DatedChange;
use Fleetbase\ExtendedServiceRates\Models\Profile;
use Fleetbase\ExtendedServiceRates\Profile\ChangeValidator;
use Fleetbase\ExtendedServiceRates\Profile\Problem;

/**
 * Refuses a dated change or a customer's overrides that leave the resolved profile invalid at a
 * date a change takes effect, though each is valid alone. A date that failed before the write is
 * not held against it, so a stale entry already stored never blocks new ones.
 */
final class TimelineCheck
{
    public function __construct(private readonly StoreContext $context)
    {
    }

    /**
     * The profile's live changes, oldest date first, as the validators take them.
     *
     * @return list<array{path: string, value: mixed, effective_from: string}>
     */
    public function live(Profile $profile, ?string $without = null): array
    {
        $live = DatedChange::ofCompany($this->context->company)
            ->where('profile_uuid', $profile->uuid)
            ->where('live', 1);
        $live->getQuery()->orderBy('effective_from');
        $list = [];
        foreach (DatedChange::listOf($live) as $change) {
            if ($change->uuid !== $without) {
                $list[] = [
                    'path'           => $change->path,
                    'value'          => $change->value,
                    'effective_from' => $change->effective_from,
                ];
            }
        }

        return $list;
    }

    /**
     * A change about to be added to the live changes: the profile's own values, then each
     * customer's overrides, are resolved at every date.
     *
     * @param array<string, mixed>                                            $normalized
     * @param list<array{path: string, value: mixed, effective_from: string}> $without    the live changes
     * @param array{path: string, value: mixed, effective_from: string}       $added
     *
     * @throws StoreRefused
     */
    public function checkChange(Profile $profile, array $normalized, array $without, array $added): void
    {
        $with   = [...$without, $added];
        $failed = $this->newFailure($normalized, $without, $with, []);
        if ($failed !== null) {
            throw new StoreRefused([new Problem('effective_from', $failed->key, $failed->params)]);
        }
        $customers = Customer::listOf(Customer::ofCompany($this->context->company)->where('profile_uuid', $profile->uuid));
        $seen      = [];
        foreach ($customers as $customer) {
            $overrides = $customer->overrides ?? [];
            $key       = Canonical::json($overrides);
            if ($overrides === [] || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $failed     = $this->newFailure($normalized, $without, $with, $overrides);
            if ($failed !== null) {
                throw StoreRefused::refuse('change-breaks-customer', ['customer' => $customer->customer_uuid] + $failed->params, 'effective_from');
            }
        }
    }

    /**
     * A customer's new overrides against the live changes.
     *
     * @param array<string, mixed> $normalized
     * @param array<mixed>         $stored     the overrides before
     * @param array<mixed>         $overrides  the overrides being saved
     *
     * @throws StoreRefused
     */
    public function checkOverrides(
        Profile $profile,
        array $normalized,
        string $customer,
        array $stored,
        array $overrides,
    ): void {
        $live   = $this->live($profile);
        $failed = $this->newFailure($normalized, $live, $live, $overrides, $stored);
        if ($failed !== null) {
            throw StoreRefused::refuse('override-breaks-change', ['customer' => $customer] + $failed->params, 'overrides');
        }
    }

    /**
     * The first date the profile fails after a write that it did not fail before, if any.
     *
     * @param array<string, mixed>                                            $normalized
     * @param list<array{path: string, value: mixed, effective_from: string}> $before
     * @param list<array{path: string, value: mixed, effective_from: string}> $after
     * @param array<mixed>                                                    $overrides
     * @param array<mixed>|null                                               $was        the overrides before, if different
     */
    private function newFailure(
        array $normalized,
        array $before,
        array $after,
        array $overrides,
        ?array $was = null,
    ): ?Problem {
        $validator = new ChangeValidator();
        $failed    = $validator->timeline($normalized, $after, $overrides);
        if ($failed === []) {
            return null;
        }
        $earlier = $validator->timeline($normalized, $before, $was ?? $overrides);
        foreach ($failed as $date => $problem) {
            if (isset($earlier[$date]) === false) {
                return $problem;
            }
        }

        return null;
    }
}
