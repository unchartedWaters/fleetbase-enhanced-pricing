<?php

namespace Fleetbase\ExtendedServiceRates\Orders;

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
        if (!class_exists($this->orderClass)) {
            return;
        }
        try {
            $order = $this->orderClass::query()->withoutGlobalScopes()->where('uuid', $orderUuid)->where('company_uuid', $company)->first();
            if (is_object($order) && method_exists($order, 'setDistanceAndTime')) {
                $order->setDistanceAndTime();
            }
        } catch (\Throwable $failure) {
            Failure::log($failure, $orderUuid);
        }
    }
}
