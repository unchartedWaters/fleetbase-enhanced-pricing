<?php

namespace Fleetbase\ExtendedServiceRates\Quotes;

use Fleetbase\ExtendedServiceRates\Orders\PricingSubject;
use Illuminate\Http\Request;

/**
 * Reads the order form's quote request (Fleet-Ops service-quotes/preliminary, or the public API
 * quote query) into a PricingSubject. The company is the authenticated one (the session Fleetbase
 * fills from the API credential or the console login), never a request field.
 */
final class RequestReader
{
    /** Null when the request cannot be priced here: no company, or a payload only Fleet-Ops can read. */
    public function read(Request $request): ?PricingSubject
    {
        $company = $this->company($request);
        $payload = $request->input('payload');
        if ($company === null || (is_scalar($payload) && $payload !== '')) {
            return null;
        }

        $customer     = $request->input('customer');
        $customerUuid = $request->input('customer_uuid') ?? (is_array($customer) ? ($customer['uuid'] ?? null) : $customer);
        $customerType = $request->input('customer_type') ?? (is_array($customer) ? ($customer['type'] ?? null) : null);
        $customerUuid = is_string($customerUuid) && $customerUuid !== '' ? $customerUuid : null;
        $isContact    = is_string($customerType) ? stripos($customerType, 'contact') !== false : str_starts_with((string) $customerUuid, 'contact_');

        $entities    = $request->input('payload.entities', $request->input('entities'));
        $distance    = $request->input('distance');
        $scheduledAt = $request->input('scheduled_at');
        $inputs      = $request->input('meta.extended_service_rates', $request->input('order.meta.extended_service_rates'));

        return new PricingSubject(
            company: $company,
            orderUuid: null,
            customerUuid: $customerUuid,
            customerIsContact: $isContact,
            scheduledAt: is_string($scheduledAt) && $scheduledAt !== '' ? $scheduledAt : null,
            createdAt: null,
            distanceMeters: is_numeric($distance) ? (int) round((float) $distance) : null,
            entities: is_array($entities) ? array_values(array_filter($entities, 'is_array')) : [],
            inputs: is_array($inputs) ? $inputs : [],
        );
    }

    private function company(Request $request): ?string
    {
        $company = $request->hasSession() ? $request->session()->get('company') : null;
        $company ??= $request->user()?->company_uuid; // @phpstan-ignore-line the auth user model is Fleetbase's

        return is_string($company) && $company !== '' ? $company : null;
    }
}
