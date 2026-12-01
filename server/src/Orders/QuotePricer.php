<?php

namespace Fleetbase\ExtendedServiceRates\Orders;

/**
 * Prices a subject from the company's default profile or its customer's profile.
 *
 * Returns one of:
 *  - ['status' => 'priced', 'quote' => <PricingEngine quote array>, 'profile' => <key>, 'version' => <int>, 'source' => <array>]
 *  - ['status' => 'failed', 'key' => <translation key under extended-service-rates.*>, 'params' => <array>]
 *  - ['status' => 'skipped', 'reason' => <'disabled'|'no-profile'|'already-purchased'|'unsupported-customer'>]
 * It never throws for a pricing problem and never saves anything.
 */
interface QuotePricer
{
    /** @return array<string, mixed> */
    public function price(PricingSubject $subject): array;
}
