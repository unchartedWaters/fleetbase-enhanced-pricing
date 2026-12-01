<?php

namespace Fleetbase\ExtendedServiceRates\Tests\Support;

use Fleetbase\ExtendedServiceRates\Models\Settings;
use Fleetbase\ExtendedServiceRates\Orders\PricingSubject;

/**
 * Pricing subjects and settings for the order pricer's tests.
 */
final class Subjects
{
    public static function settings(string $company, ?string $profileUuid, bool $enabled = true): Settings
    {
        return Settings::createWith([
            'company_uuid'          => Database::company($company),
            'default_profile_uuid'  => $profileUuid,
            'order_pricing_enabled' => $enabled,
        ]);
    }

    /**
     * A subject priced by the example profile's distance rate unless $changes say otherwise.
     *
     * @param array<string, mixed> $changes PricingSubject constructor arguments
     */
    public static function subject(string $company = 'a', array $changes = []): PricingSubject
    {
        return new PricingSubject(...array_merge([
            'company'           => Database::company($company),
            'orderUuid'         => null,
            'customerUuid'      => null,
            'customerIsContact' => false,
            'scheduledAt'       => '2027-03-03 10:00:00',
            'createdAt'         => '2027-03-01 09:00:00',
            'distanceMeters'    => 5000,
            'entities'          => [['weight' => 5, 'weight_unit' => 'kg']],
            'inputs'            => ['service_rate' => 'distance'],
        ], $changes));
    }
}
