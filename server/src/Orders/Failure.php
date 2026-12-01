<?php

namespace Fleetbase\ExtendedServiceRates\Orders;

use Illuminate\Support\Facades\Log;

/** Order pricing never blocks an order, so a failure is logged and never rethrown, even if logging fails. */
final class Failure
{
    public static function log(\Throwable $failure, string $orderUuid): void
    {
        try {
            Log::error('Extended Service Rates could not price an order.', ['order' => $orderUuid, 'exception' => $failure]);
        } catch (\Throwable) {
            // shortcut: no log channel available (bare container), nothing else to do
        }
    }
}
