<?php

namespace Fleetbase\ExtendedServiceRates\Orders;

/**
 * What a price is worked out from: a finished order, or the order a user is still filling in
 * (then $orderUuid is null). Built by an OrderSource or by the quote request reader, never by the
 * pricer, so the pricer needs no Fleet-Ops class.
 */
final class PricingSubject
{
    /**
     * @param list<array<string, mixed>> $entities  type, weight, weight_unit, length, width, height,
     *                                              dimensions_unit, attributes (as Fleet-Ops stores them)
     * @param array<string, mixed>       $inputs    order.meta.extended_service_rates: service_rate, row, attributes
     */
    public function __construct(
        public readonly string $company,
        public readonly ?string $orderUuid,
        public readonly ?string $customerUuid,
        public readonly bool $customerIsContact,
        public readonly ?string $scheduledAt,
        public readonly ?string $createdAt,
        public readonly ?int $distanceMeters,
        public readonly array $entities,
        public readonly array $inputs,
        public readonly bool $alreadyPurchased = false,
    ) {
    }
}
