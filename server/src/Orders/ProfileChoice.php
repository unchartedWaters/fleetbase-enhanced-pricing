<?php

namespace Fleetbase\ExtendedServiceRates\Orders;

use Fleetbase\ExtendedServiceRates\Models\Customer;
use Fleetbase\ExtendedServiceRates\Models\Profile;
use Fleetbase\ExtendedServiceRates\Models\Settings;

/**
 * Which profile prices a subject: its customer's own profile, else the company's default profile.
 * A customer row without a profile still applies its overrides and rate lists on top of the
 * default. Orders without a customer, or with a customer that isn't a contact, get the default
 * profile and no customer row.
 */
final class ProfileChoice
{
    /**
     * @param 'customer-profile'|'default-profile'|'none' $reason
     */
    private function __construct(
        public readonly ?Profile $profile,
        public readonly ?Customer $customer,
        public readonly string $reason,
    ) {
    }

    public static function for(string $company, PricingSubject $subject): self
    {
        $customer = $subject->customerIsContact && $subject->customerUuid !== null
            ? Customer::firstOf(Customer::ofCompany($company)->where('customer_uuid', $subject->customerUuid))
            : null;
        $own = $customer?->profile();
        if ($own !== null) {
            return new self($own, $customer, 'customer-profile');
        }
        $default = Settings::defaultProfile($company);

        return new self($default, $customer, $default === null ? 'none' : 'default-profile');
    }
}
