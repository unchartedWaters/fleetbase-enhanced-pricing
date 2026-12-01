<?php

namespace Fleetbase\ExtendedServiceRates\Orders;

/** The order was bought (by Fleet-Ops, a user or a concurrent run) before this run could buy its quote. */
final class AlreadyPurchased extends \RuntimeException
{
}
