<?php

namespace Fleetbase\ExtendedServiceRates\Pricing;

/**
 * One entity of the order's payload, as Fleet-Ops stores it: its entity type (from meta.rates),
 * weight and dimensions with their units, and the profile's entity attributes. Its label, such as
 * a tracking number, names it in messages; without one it is named by its position.
 */
final class EntityInput
{
    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public readonly ?string $type = null,
        public readonly int|float|string|null $weight = null,
        public readonly ?string $weightUnit = null,
        public readonly int|float|string|null $length = null,
        public readonly int|float|string|null $width = null,
        public readonly int|float|string|null $height = null,
        public readonly ?string $dimensionsUnit = null,
        public readonly array $attributes = [],
        public readonly ?string $label = null,
    ) {
    }
}
