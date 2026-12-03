<?php

namespace Fleetbase\ExtendedServiceRates\Rating;

/**
 * Rating stopped. The message is a translation key under extended-service-rates.rating, and the
 * parameters name what was wrong, so the order can show why it has no price.
 */
final class RatingFailed extends \RuntimeException
{
    /**
     * @param array<string, scalar|null> $params
     */
    public function __construct(public readonly string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }

    /**
     * @param array<string, scalar|null> $params
     */
    public static function because(string $name, array $params = []): self
    {
        return new self('extended-service-rates.rating.' . $name, $params);
    }
}
