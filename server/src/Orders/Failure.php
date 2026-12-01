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
        } catch (\Throwable $logging) {
            // The log channel itself is down: PHP's own error log is the last place left to say so.
            error_log(sprintf('Extended Service Rates could not price order %s: %s (and logging failed: %s)', $orderUuid, $failure->getMessage(), $logging->getMessage()));
        }
    }
}
