<?php

namespace Fleetbase\ExtendedServiceRates\Http\Controllers\Internal\v1;

use Fleetbase\ExtendedServiceRates\Admin\OrderFormOptions;
use Fleetbase\ExtendedServiceRates\Admin\Settings;
use Fleetbase\ExtendedServiceRates\Support\Authorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The company's pricing settings, and the options the console's order form offers.
 */
class SettingsController extends ConsoleController
{
    public function show(Request $request): JsonResponse
    {
        $refused = Authorizer::refusal($request, Authorizer::PROFILES);
        if ($refused !== null) {
            return $refused;
        }

        return $this->respond(fn () => (new Settings($this->company()))->show());
    }

    public function update(Request $request): JsonResponse
    {
        $refused = Authorizer::refusal($request, Authorizer::PROFILES);
        if ($refused !== null) {
            return $refused;
        }

        return $this->respond(fn () => (new Settings($this->company()))->save(array_intersect_key($request->all(), ['default_profile' => 0, 'order_pricing_enabled' => 0])));
    }

    public function orderFormOptions(Request $request): JsonResponse
    {
        $refused = Authorizer::refusal($request, Authorizer::SEE);
        if ($refused !== null) {
            return $refused;
        }
        $customer = $request->query('customer');

        return $this->respond(fn () => (new OrderFormOptions($this->company()))->for(is_string($customer) ? $customer : null));
    }
}
