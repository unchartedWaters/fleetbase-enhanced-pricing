<?php

use Fleetbase\ExtendedServiceRates\Orders\DistanceRefresh;
use Fleetbase\ExtendedServiceRates\Tests\Support\Database;
use Fleetbase\ExtendedServiceRates\Tests\Support\FleetOpsDoubles;

// OrderReady carries only a preliminary distance; the accurate one is asked for before pricing.

beforeEach(function () {
    Database::fresh();
    Database::seed();
    FleetOpsDoubles::tables();
    FleetOpsDoubles::order('a', ['distance' => 1]);
    FleetOpsDoubles::order('b', ['distance' => 2]);
});

test('it asks the order of that company for its distance', function () {
    (new DistanceRefresh(FleetOpsDoubles::ORDER))->refresh(Database::company('a'), Database::order('a'));

    expect(Fleetbase\ExtendedServiceRates\Tests\Support\DoubleOrder::$distanceRefreshed)->toBe([Database::order('a')]);
});

test('another company\'s order is left alone', function () {
    (new DistanceRefresh(FleetOpsDoubles::ORDER))->refresh(Database::company('a'), Database::order('b'));

    expect(Fleetbase\ExtendedServiceRates\Tests\Support\DoubleOrder::$distanceRefreshed)->toBe([]);
});

test('a missing Fleet-Ops class and a failing refresh never throw', function () {
    (new DistanceRefresh('No\\Such\\Order'))->refresh(Database::company('a'), Database::order('a'));
    Fleetbase\ExtendedServiceRates\Tests\Support\DoubleOrder::$failDistance = true;
    (new DistanceRefresh(FleetOpsDoubles::ORDER))->refresh(Database::company('a'), Database::order('a'));

    expect(true)->toBeTrue();
});
