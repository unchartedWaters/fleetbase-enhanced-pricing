<?php

namespace Fleetbase\EnhancedPricing\Http\Controllers\Internal\v1;

use Fleetbase\EnhancedPricing\Admin\Charges;
use Fleetbase\EnhancedPricing\Support\Authorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An order's manual charges: listed, added and removed. Each needs "manage manual-charge" (or
 * the extension's wildcard); "see extension" and the profile and rate list permissions don't
 * reach an order's charges, with their amounts, notes and who added them.
 */
class ManualChargeController extends ConsoleController
{
    public function index(Request $request, string $order): JsonResponse
    {
        $refused = Authorizer::refusal($request, Authorizer::CHARGES);
        if ($refused !== null) {
            return $refused;
        }

        return $this->respond(fn () => $this->charges()->list($order));
    }

    public function store(Request $request, string $order): JsonResponse
    {
        $refused = Authorizer::refusal($request, Authorizer::CHARGES);
        if ($refused !== null) {
            return $refused;
        }

        return $this->respond(function () use ($request, $order): array {
            /** @var array<string, mixed> $input */
            $input = $request->only(['charge_key', 'quantity', 'amount', 'line_name', 'note']);

            return $this->charges()->add($order, $input, $this->user());
        }, 201);
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $refused = Authorizer::refusal($request, Authorizer::CHARGES);
        if ($refused !== null) {
            return $refused;
        }

        return $this->respond(fn () => $this->charges()->remove($uuid, $this->user()));
    }

    private function charges(): Charges
    {
        return new Charges($this->company());
    }
}
