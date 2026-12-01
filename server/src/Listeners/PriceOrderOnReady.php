<?php

namespace Fleetbase\ExtendedServiceRates\Listeners;

use Fleetbase\ExtendedServiceRates\Models\OrderPricing;
use Fleetbase\ExtendedServiceRates\Orders\DistanceRefresh;
use Fleetbase\ExtendedServiceRates\Orders\Failure;
use Fleetbase\ExtendedServiceRates\Orders\PriceOrder;
use Illuminate\Container\Container;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Prices an order when Fleet-Ops says it is ready (Fleetbase\FleetOps\Events\OrderReady, whose
 * modelUuid is the order's uuid). Queued, so there is no session: the company comes from the order.
 */
class PriceOrderOnReady implements ShouldQueue
{
    public function handle(object $event): void
    {
        $uuid = is_string($event->modelUuid ?? null) ? $event->modelUuid : '';
        try {
            $company = (new OrderPricing())->getConnection()->table('orders')->where('uuid', $uuid)->value('company_uuid');
            if (!is_string($company) || $company === '') {
                return;
            }
            (new DistanceRefresh())->refresh($company, $uuid);
            $price = Container::getInstance()->make(PriceOrder::class);
            if ($price instanceof PriceOrder) {
                $price->handle($company, $uuid);
            }
        } catch (\Throwable $failure) {
            Failure::log($failure, $uuid);
        }
    }
}
