<?php

namespace Fleetbase\ExtendedServiceRates\Http\Controllers\Internal\v1;

use Fleetbase\ExtendedServiceRates\Admin\OrderPricings;
use Fleetbase\ExtendedServiceRates\Support\Authorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * How an order was priced, and a retry. Reading is open to the same permissions as an order's
 * manual charges; a retry needs "manage pricing-profile" (or the extension's wildcard).
 */
class OrderPricingController extends ConsoleController
{
    public function show(Request $request, string $order): JsonResponse
    {
        $refused = Authorizer::refusal($request, Authorizer::CHARGES, Authorizer::PROFILES, Authorizer::RATE_LISTS);
        if ($refused !== null) {
            return $refused;
        }

        return $this->respond(fn () => $this->pricings()->show($order));
    }

    public function retry(Request $request, string $order): JsonResponse
    {
        $refused = Authorizer::refusal($request, Authorizer::PROFILES);
        if ($refused !== null) {
            return $refused;
        }

        return $this->respond(fn () => $this->pricings()->retry($order));
    }

    private function pricings(): OrderPricings
    {
        return new OrderPricings($this->company());
    }
}
