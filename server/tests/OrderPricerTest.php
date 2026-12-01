<?php

use Fleetbase\ExtendedServiceRates\Models\Customer;
use Fleetbase\ExtendedServiceRates\Models\Settings;
use Fleetbase\ExtendedServiceRates\Orders\OrderPricer;
use Fleetbase\ExtendedServiceRates\Tests\Support\Database;
use Fleetbase\ExtendedServiceRates\Tests\Support\Orders;
use Fleetbase\ExtendedServiceRates\Tests\Support\Stores;
use Fleetbase\ExtendedServiceRates\Tests\Support\Subjects;

// Pricing a subject with the profile chosen for it. No session exists in these tests, so the
// company can only come from the subject.

beforeEach(function () {
    Database::fresh();
    Database::seed();
});

function pricer(): OrderPricer
{
    return new OrderPricer(static fn () => new DateTimeImmutable(Stores::NOW));
}

function engineTotal(array $options = []): int
{
    return Orders::price($options + ['service_rate' => 'distance', 'distance_meters' => 5000, 'row' => null])->total();
}

test('it skips when there are no settings or pricing is off', function () {
    expect(pricer()->price(Subjects::subject()))->toBe(['status' => 'skipped', 'reason' => 'disabled']);

    Subjects::settings('a', Stores::profile('a')->uuid, false);

    expect(pricer()->price(Subjects::subject()))->toBe(['status' => 'skipped', 'reason' => 'disabled']);
});

test('it skips when there is no default profile', function () {
    Subjects::settings('a', null);

    expect(pricer()->price(Subjects::subject()))->toBe(['status' => 'skipped', 'reason' => 'no-profile']);
});

test('it skips an order already purchased', function () {
    Subjects::settings('a', Stores::profile('a')->uuid);

    expect(pricer()->price(Subjects::subject('a', ['alreadyPurchased' => true])))
        ->toBe(['status' => 'skipped', 'reason' => 'already-purchased']);
});

test('an order with no customer is priced from the default profile, as the engine prices it', function () {
    Subjects::settings('a', Stores::profile('a')->uuid);

    $result = pricer()->price(Subjects::subject());

    expect($result['status'])->toBe('priced')
        ->and($result['quote']['total'])->toBeInt()->toBe(engineTotal())
        ->and($result['profile'])->toBe('main')
        ->and($result['version'])->toBe(1)
        ->and($result['source'])->toBe(['distance' => 'order', 'pickup' => 'scheduled_at']);
});

test('the pickup falls back to the creation time', function () {
    Subjects::settings('a', Stores::profile('a')->uuid);

    $result = pricer()->price(Subjects::subject('a', ['scheduledAt' => null]));

    expect($result['source'])->toBe(['distance' => 'order', 'pickup' => 'created_at']);
});

test('a non-contact customer gets the default profile and none of its overrides', function () {
    $profile = Stores::profile('a');
    Subjects::settings('a', $profile->uuid);
    Stores::customer('a', $profile, ['service_rates.distance.per_meter.rate' => 300]);
    $plain = engineTotal();

    $vendor  = pricer()->price(Subjects::subject('a', ['customerUuid' => Database::customer('a')]));
    $contact = pricer()->price(Subjects::subject('a', ['customerUuid' => Database::customer('a'), 'customerIsContact' => true]));

    expect($vendor['quote']['total'])->toBe($plain)
        ->and($contact['quote']['total'])->toBeGreaterThan($plain);
});

test('a contact whose row has no profile gets the default profile with its overrides', function () {
    $profile = Stores::profile('a');
    Subjects::settings('a', $profile->uuid);
    Customer::createWith([
        'company_uuid'  => Database::company('a'),
        'customer_uuid' => Database::customer('a'),
        'profile_uuid'  => null,
        'overrides'     => ['service_rates.distance.per_meter.rate' => 300],
    ]);
    $withOverride = Orders::price([
        'service_rate' => 'distance', 'distance_meters' => 5000, 'row' => null, 'pickup' => '2027-03-03 10:00',
        'entities'     => [Orders::entity(5)], 'overrides' => ['service_rates.distance.per_meter.rate' => 300],
    ])->total();

    $result = pricer()->price(Subjects::subject('a', ['customerUuid' => Database::customer('a'), 'customerIsContact' => true]));

    expect($result['quote']['total'])->toBe($withOverride)->not->toBe(engineTotal());
});

test('a contact with its own profile is priced from it', function () {
    $default = Stores::profile('a');
    $own     = Stores::profile('a', null, 'own');
    Subjects::settings('a', $default->uuid);
    Stores::customer('a', $own);

    $result = pricer()->price(Subjects::subject('a', ['customerUuid' => Database::customer('a'), 'customerIsContact' => true]));

    expect($result['profile'])->toBe('own');
});

test('a row of the customer is used, and another customer\'s row is refused', function () {
    $profile = Stores::profile('a');
    Subjects::settings('a', $profile->uuid);
    $customer = Stores::customer('a', $profile);
    $rows     = Stores::for('a')->saveRows(Stores::rateList('a', $customer), 'rows', [['values' => Orders::ROW_1]]);
    $subject  = ['customerUuid' => Database::customer('a'), 'customerIsContact' => true];
    $inputs   = ['service_rate' => 'tiered', 'row' => $rows[0]->uuid];

    $priced = pricer()->price(Subjects::subject('a', $subject + ['inputs' => $inputs]));
    $other  = pricer()->price(Subjects::subject('a', ['inputs' => $inputs]));

    expect($priced['status'])->toBe('priced')
        ->and($other['status'])->toBe('failed')
        ->and($other['key'])->toBe('extended-service-rates.admin.row-not-usable');
});

test('a missing service rate fails when the profile has more than one', function () {
    Subjects::settings('a', Stores::profile('a')->uuid);

    expect(pricer()->price(Subjects::subject('a', ['inputs' => []])))->toBe([
        'status' => 'failed',
        'key'    => 'extended-service-rates.orders.service-rate-not-chosen',
        'params' => [],
    ]);
});

test('a pricing problem comes back as a failure, not an exception', function () {
    Subjects::settings('a', Stores::profile('a')->uuid);

    $result = pricer()->price(Subjects::subject('a', ['distanceMeters' => null]));

    expect($result['status'])->toBe('failed')
        ->and($result['key'])->toBe('extended-service-rates.pricing.distance-required');
});

test('another company\'s settings and profile are never used', function () {
    Subjects::settings('b', Stores::profile('b')->uuid);

    expect(pricer()->price(Subjects::subject('a')))->toBe(['status' => 'skipped', 'reason' => 'disabled']);

    Subjects::settings('a', null);

    expect(pricer()->price(Subjects::subject('a')))->toBe(['status' => 'skipped', 'reason' => 'no-profile'])
        ->and(Settings::query()->count())->toBe(2);
});
