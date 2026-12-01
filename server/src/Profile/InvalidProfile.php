<?php

namespace Fleetbase\ExtendedServiceRates\Profile;

/**
 * A profile that failed its checks, with every problem found.
 */
final class InvalidProfile extends \InvalidArgumentException
{
    /**
     * @param list<Problem> $problems
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('extended-service-rates.profile.invalid');
    }
}
