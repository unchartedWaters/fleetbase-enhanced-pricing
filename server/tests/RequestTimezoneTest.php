<?php

use Fleetbase\ExtendedServiceRates\Rating\RatingFailed;
use Fleetbase\ExtendedServiceRates\Tests\Support\Orders;

// The pickup's timezone is an IANA identifier, as the profile's scheduling timezone is.

test('a timezone that is not an IANA identifier stops rating', function (string $timezone) {
    expect(fn () => Orders::price(['request_timezone' => $timezone]))
        ->toThrow(RatingFailed::class, 'extended-service-rates.rating.timezone-invalid');
})->with([
    'an abbreviation' => ['EST'],
    'an offset'       => ['+05:00'],
    'unknown'         => ['Mars/Base'],
    'a NUL byte'      => ["UTC\0"],
    'empty'           => [''],
]);

test('an IANA timezone prices the order', function () {
    expect(Orders::price(['request_timezone' => 'America/Toronto'])->total())->toBeGreaterThan(0);
});
