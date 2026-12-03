<?php

namespace Fleetbase\ExtendedServiceRates\Orders;

/** Reads a finished Fleet-Ops order into a RatingSubject. Null when the order is gone. */
interface OrderSource
{
    public function subject(string $company, string $orderUuid): ?RatingSubject;
}
