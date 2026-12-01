<?php

namespace Fleetbase\ExtendedServiceRates\Http\Controllers\Internal\v1;

use Fleetbase\ExtendedServiceRates\Admin\Preview;
use Fleetbase\ExtendedServiceRates\Support\Authorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The admin page's quote preview. Nothing is saved. It prices with a customer's overrides and rate list
 * rows, so it needs the rights to read them: "see extension" (which manual charges also give) is
 * not enough.
 */
class PreviewController extends ConsoleController
{
    public function preview(Request $request): JsonResponse
    {
        $refused = Authorizer::refusal($request, Authorizer::PROFILES, Authorizer::RATE_LISTS);
        if ($refused !== null) {
            return $refused;
        }

        return $this->respond(function () use ($request): array {
            /** @var array<string, mixed> $input */
            $input = $request->only([
                'customer', 'profile', 'service_rate', 'pickup_at', 'timezone', 'distance_meters', 'row',
                'attributes', 'entities', 'manual_charges',
            ]);

            return (new Preview($this->company()))->price($input);
        });
    }
}
