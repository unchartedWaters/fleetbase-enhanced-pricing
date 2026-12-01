<?php

namespace Fleetbase\ExtendedServiceRates\Orders;

use Illuminate\Database\Eloquent\Model;

/**
 * Makes Fleet-Ops work out the order's driving distance before it is priced. OrderReady is
 * dispatched with only a preliminary distance; Fleet-Ops' own listeners set the accurate one in
 * other queued jobs that may run after this one. Calling the same Order::setDistanceAndTime here
 * makes the priced distance the same whichever job runs first. Never throws: pricing then uses
 * whatever distance the order has.
 */
final class DistanceRefresh
{
    public function __construct(private readonly string $orderClass = 'Fleetbase\\FleetOps\\Models\\Order')
    {
    }

    public function refresh(string $company, string $orderUuid): void
    {
        if (!is_subclass_of($this->orderClass, Model::class)) {
            return;
        }
        try {
            $order = $this->orderClass::query()->withoutGlobalScopes()->where('uuid', $orderUuid)->where('company_uuid', $company)->first();
            if ($order instanceof Model && method_exists($order, 'setDistanceAndTime')) {
                $order->setDistanceAndTime();
            }
        } catch (\Throwable $failure) {
            Failure::log($failure, $orderUuid);
        }
    }
}
