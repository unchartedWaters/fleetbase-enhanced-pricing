<?php

namespace Fleetbase\ExtendedServiceRates\Orders;

use Fleetbase\ExtendedServiceRates\Listeners\PriceOrderOnReady;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;

/** Called by the provider. The integrator must also bind OrderSource, QuotePricer and QuoteSink. */
final class Registration
{
    public const EVENT = 'Fleetbase\\FleetOps\\Events\\OrderReady';

    public static function register(Dispatcher|Application $on, string $event = self::EVENT): void
    {
        if (!class_exists($event)) {
            return;
        }
        $events = $on instanceof Application ? $on->make('events') : $on;
        if ($events instanceof Dispatcher) {
            $events->listen($event, PriceOrderOnReady::class);
        }
    }
}
