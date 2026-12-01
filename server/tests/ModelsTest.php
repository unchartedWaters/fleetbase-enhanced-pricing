<?php

use Fleetbase\ExtendedServiceRates\Models\CrossCompanyReference;
use Fleetbase\ExtendedServiceRates\Models\DatedChange;
use Fleetbase\ExtendedServiceRates\Models\ImmutableRecord;
use Fleetbase\ExtendedServiceRates\Models\ManualCharge;
use Fleetbase\ExtendedServiceRates\Models\ProfileVersion;
use Fleetbase\ExtendedServiceRates\Tests\Support\Database;
use Fleetbase\ExtendedServiceRates\Tests\Support\Profiles;
use Fleetbase\ExtendedServiceRates\Tests\Support\Stores;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\QueryException;

// The models on their own: what the database and the model hooks refuse even when the store is
// bypassed.

beforeEach(function () {
    Database::fresh();
    Database::seed();
});

test('a company reads only its own records, for every model', function () {
    $a = Stores::everything('a');
    Stores::everything('b');

    foreach ($a as $record) {
        $class = $record::class;
        $uuids = $class::ofCompany(Database::company('a'))->pluck('uuid')->all();

        expect($uuids)->toBe([$record->uuid], "$class reads another company's rows")
            ->and($class::query()->count())->toBe(2);
    }
});

test('a saved version never changes and is never deleted', function () {
    $version = Stores::profile()->currentVersion();

    $version->meta = ['note' => 'changed'];
    expect(fn () => $version->save())->toThrow(ImmutableRecord::class)
        ->and(fn () => $version->delete())->toThrow(ImmutableRecord::class)
        ->and(ProfileVersion::query()->first()?->meta)->toBeNull();
});

test('a manual charge can only be removed, and only once', function () {
    $charge = Stores::everything('a')['charge'];

    $charge->amount = 1;
    expect(fn () => $charge->save())->toThrow(ImmutableRecord::class);

    $charge->refresh();
    $charge->removed_at = '2026-11-02 12:00:00';
    $charge->save();
    $charge->removed_at = '2026-11-03 12:00:00';

    expect(fn () => $charge->save())->toThrow(ImmutableRecord::class)
        ->and(fn () => $charge->delete())->toThrow(ImmutableRecord::class);
});

test('a dated change can only be cancelled', function () {
    $change = Stores::everything('a')['change'];

    $change->value = 1400;
    expect(fn () => $change->save())->toThrow(ImmutableRecord::class);

    $change->refresh();
    $change->live         = null;
    $change->cancelled_at = '2026-11-02 12:00:00';
    $change->save();
    $change->live = 1;

    expect(fn () => $change->save())->toThrow(ImmutableRecord::class)
        ->and(fn () => $change->delete())->toThrow(ImmutableRecord::class);
});

test('a record cannot point at another company\'s parent', function (string $class, string $column, string $parent) {
    $a = Stores::everything('a');
    $b = Stores::everything('b');

    $record            = $a[$class];
    $record->{$column} = $b[$parent]->uuid;

    expect(fn () => $record->save())->toThrow(CrossCompanyReference::class);
})->with([
    'customer to profile'       => ['customer', 'profile_uuid', 'profile'],
    'rate list to customer'     => ['rateList', 'pricing_customer_uuid', 'customer'],
    'row to rate list'          => ['row', 'rate_list_uuid', 'rateList'],
    'change to profile'         => ['change', 'profile_uuid', 'profile'],
]);

test('a new record cannot point at another company\'s parent', function () {
    $b = Stores::everything('b');

    expect(fn () => ProfileVersion::query()->create([
        'company_uuid' => Database::company('a'),
        'profile_uuid' => $b['profile']->uuid,
        'version'      => 9,
        'definition'   => Profiles::example(),
    ]))->toThrow(CrossCompanyReference::class)
        ->and(fn () => ManualCharge::query()->create([
            'company_uuid'         => Database::company('a'),
            'order_uuid'           => Database::order('a'),
            'profile_version_uuid' => $b['version']->uuid,
            'charge_key'           => 'hourly',
            'product'              => 'HOURLY',
            'amount'               => 100,
            'line_name'            => 'Hourly charge',
            'added_at'             => '2026-11-02 12:00:00',
        ]))->toThrow(CrossCompanyReference::class);
});

test('no record moves to another company, and a row keeps its key', function () {
    $a = Stores::everything('a');

    foreach ($a as $record) {
        $record->company_uuid = Database::company('b');
        expect(fn () => $record->save())->toThrow(ImmutableRecord::class, '', $record::class);
        $record->refresh();
    }
    $a['row']->row_key = str_repeat('0', 64);
    expect(fn () => $a['row']->save())->toThrow(ImmutableRecord::class);
});

test('a customer save that changes only meta never rechecks its overrides', function () {
    $store    = Stores::for();
    $profile  = Stores::profile();
    $customer = Stores::customer('a', $profile, ['fees.extra_handling.amount' => 2000]);
    $removed  = Profiles::set(Profiles::example(), 'fees', [Profiles::example()['fees'][1]]);
    $store->addVersion($profile, $removed, acceptStale: true);

    $customer->refresh();
    $customer->meta = ['branch' => 'north'];
    $customer->save();

    expect($customer->refresh()->meta)->toBe(['branch' => 'north'])
        ->and($customer->problems)->not->toBeNull();
});

test('unique keys hold in the database', function (string $table, array $duplicate) {
    $a   = Stores::everything('a');
    $row = array_map(static fn ($value) => is_array($value) ? $a[$value[0]]->{$value[1]} : $value, $duplicate);

    expect(fn () => Capsule::table($table)->insert($row))->toThrow(QueryException::class, 'UNIQUE constraint failed');
})->with([
    'profile key per company' => ['extended_service_rates_profiles', [
        'uuid'            => 'p2',
        'company_uuid'    => ['profile', 'company_uuid'],
        'key'             => 'main',
        'name'            => 'Again',
        'currency'        => 'USD',
        'distance_unit'   => 'km',
        'current_version' => 1,
    ]],
    'version per profile' => ['extended_service_rates_profile_versions', [
        'uuid'         => 'v2',
        'company_uuid' => ['profile', 'company_uuid'],
        'profile_uuid' => ['profile', 'uuid'],
        'version'      => 1,
        'definition'   => '{}',
    ]],
    'customer per company' => ['extended_service_rates_customers', [
        'uuid'          => 'c2',
        'company_uuid'  => ['customer', 'company_uuid'],
        'customer_uuid' => ['customer', 'customer_uuid'],
        'profile_uuid'  => ['profile', 'uuid'],
    ]],
    'rate list label per customer' => ['extended_service_rates_rate_lists', [
        'uuid'                  => 'k2',
        'company_uuid'          => ['rateList', 'company_uuid'],
        'pricing_customer_uuid' => ['customer', 'uuid'],
        'label'                 => 'Main branch',
    ]],
    'row key per rate list and table' => ['extended_service_rates_rate_list_rows', [
        'uuid'            => 'r2',
        'company_uuid'    => ['row', 'company_uuid'],
        'rate_list_uuid'  => ['rateList', 'uuid'],
        'table_key'       => 'rows',
        'row_key'         => ['row', 'row_key'],
    ]],
    'live change per path and date' => ['extended_service_rates_dated_changes', [
        'uuid'           => 'd2',
        'company_uuid'   => ['change', 'company_uuid'],
        'profile_uuid'   => ['profile', 'uuid'],
        'path'           => 'subtotal_fees.percent.percentage',
        'value'          => '1400',
        'effective_from' => '2026-12-01',
        'added_at'       => '2026-11-02 12:00:00',
        'live'           => 1,
    ]],
]);

test('cancelled changes never block their date', function () {
    $a    = Stores::everything('a');
    $base = [
        'company_uuid'   => $a['change']->company_uuid,
        'profile_uuid'   => $a['profile']->uuid,
        'path'           => 'subtotal_fees.percent.percentage',
        'value'          => '1400',
        'effective_from' => '2026-12-01',
        'added_at'       => '2026-11-02 12:00:00',
        'live'           => null,
    ];
    Capsule::table('extended_service_rates_dated_changes')->insert([$base + ['uuid' => 'd2'], $base + ['uuid' => 'd3']]);

    expect(DatedChange::query()->count())->toBe(3);
});

test('deleting a company row removes every pricing row of that company only', function () {
    $a = Stores::everything('a');
    Stores::everything('b');

    Capsule::table('companies')->where('uuid', Database::company('a'))->delete();

    foreach ($a as $record) {
        expect($record::ofCompany(Database::company('a'))->count())->toBe(0)
            ->and($record::ofCompany(Database::company('b'))->count())->toBe(1);
    }
});

test('a profile with versions, charges or dated changes cannot be hard deleted', function () {
    $a = Stores::everything('a');

    expect(fn () => Capsule::table('extended_service_rates_profiles')->where('uuid', $a['profile']->uuid)->delete())
        ->toThrow(QueryException::class)
        ->and(fn () => Capsule::table('extended_service_rates_profile_versions')->where('uuid', $a['version']->uuid)->delete())
        ->toThrow(QueryException::class)
        ->and(ProfileVersion::query()->count())->toBe(1)
        ->and(ManualCharge::query()->count())->toBe(1)
        ->and(DatedChange::query()->count())->toBe(1);
});

test('a live change is only cancelled whole: not live, with when it was cancelled', function (array $fields) {
    $change = Stores::everything('a')['change'];

    expect(fn () => $change->update($fields))->toThrow(ImmutableRecord::class)
        ->and($change->refresh()->live)->toBe(1)
        ->and($change->cancelled_at)->toBeNull();
})->with([
    'who only'           => [['cancelled_by_uuid' => 'user-9']],
    'when only'          => [['cancelled_at' => '2026-11-02 12:00:00']],
    'live set to 0'      => [['live' => 0]],
    'not live, no when'  => [['live' => null]],
]);
