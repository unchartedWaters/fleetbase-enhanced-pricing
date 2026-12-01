<?php

use Fleetbase\ExtendedServiceRates\Providers\ExtendedServiceRatesServiceProvider;
use Fleetbase\Providers\CoreServiceProvider;

// Laravel loads the provider named in composer.json; a missing class stops the whole host app.
test('composer.json names the extension provider', function () {
    $composer = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true);

    expect($composer['extra']['laravel']['providers'])->toBe([ExtendedServiceRatesServiceProvider::class])
        ->and(is_subclass_of(ExtendedServiceRatesServiceProvider::class, CoreServiceProvider::class))->toBeTrue();
});

test('the extension does not inherit the core observer list', function () {
    $defaults = (new ReflectionClass(ExtendedServiceRatesServiceProvider::class))->getDefaultProperties();

    expect($defaults['observers'])->toBe([]);
});

// Fleetbase v0.8 ships core-api 2.x (Laravel 12); the 1.x line is no longer supported.
test('composer.json accepts only the core-api 2.x line', function (string $version, bool $accepted) {
    $composer = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true);

    expect(Composer\Semver\Semver::satisfies($version, $composer['require']['fleetbase/core-api']))->toBe($accepted);
})->with([['1.6.0', false], ['1.6.74', false], ['2.0.0', true], ['2.0.2', true], ['2.5.0', true], ['3.0.0', false]]);

test('the provider binds the order-pricing contracts to the Fleet-Ops adapters', function () {
    $app = new Illuminate\Container\Container();
    Fleetbase\ExtendedServiceRates\Providers\Wiring::bind($app);

    expect($app->make(Fleetbase\ExtendedServiceRates\Orders\OrderSource::class))->toBeInstanceOf(Fleetbase\ExtendedServiceRates\Orders\FleetOpsOrderSource::class)
        ->and($app->make(Fleetbase\ExtendedServiceRates\Orders\QuotePricer::class))->toBeInstanceOf(Fleetbase\ExtendedServiceRates\Orders\OrderPricer::class)
        ->and($app->make(Fleetbase\ExtendedServiceRates\Orders\QuoteSink::class))->toBeInstanceOf(Fleetbase\ExtendedServiceRates\Orders\FleetOpsQuoteSink::class);
});

test('booting the wiring without Fleet-Ops or Ledger installed registers nothing and does not fail', function () {
    $events = new Illuminate\Events\Dispatcher(new Illuminate\Container\Container());
    Fleetbase\ExtendedServiceRates\Providers\Wiring::boot($events);

    expect($events->hasListeners('Fleetbase\FleetOps\Events\OrderReady'))->toBeFalse();
});
