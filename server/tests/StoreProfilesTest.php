<?php

use Fleetbase\ExtendedServiceRates\Models\Customer;
use Fleetbase\ExtendedServiceRates\Models\ImmutableRecord;
use Fleetbase\ExtendedServiceRates\Models\Profile;
use Fleetbase\ExtendedServiceRates\Models\ProfileVersion;
use Fleetbase\ExtendedServiceRates\Store\StoreRefused;
use Fleetbase\ExtendedServiceRates\Tests\Support\Database;
use Fleetbase\ExtendedServiceRates\Tests\Support\Profiles;
use Fleetbase\ExtendedServiceRates\Tests\Support\Stores;

// Profiles and their versions: numbering, the fixed units, and the check of every stored
// override, dated change and rate list row when a new version is saved.

beforeEach(function () {
    Database::fresh();
    Database::seed();
});

test('a new profile starts at version 1, with its currency and distance unit', function () {
    $profile = Stores::profile();

    expect($profile->current_version)->toBe(1)
        ->and($profile->currency)->toBe('USD')
        ->and($profile->distance_unit)->toBe('km')
        ->and($profile->currentVersion()?->definition)->toBe(Profiles::example());
});

test('an invalid profile is refused and nothing is saved', function () {
    $keys = Stores::refusal(fn () => Stores::profile('a', Profiles::set(Profiles::example(), 'currency', 'usd')));

    expect($keys)->not->toBe([])
        ->and(Profile::query()->count())->toBe(0);
});

test('a profile key is lowercase letters, digits, _ and -, up to 64, and the name 1 to 255 characters', function (
    string $key,
    string $name,
    array $refused,
) {
    expect(Stores::refusal(fn () => Stores::for()->createProfile($key, $name, Profiles::example())))->toBe($refused);
})->with([
    'a plain key'          => ['std-1_a', 'Standard', []],
    'the longest key'      => [str_repeat('a', 64), 'Standard', []],
    'a name of 255'        => ['std', str_repeat('é', 255), []],
    'an empty key'         => ['', 'Standard', ['key-invalid']],
    'a slash'              => ['a/b', 'Standard', ['key-invalid']],
    'an uppercase letter'  => ['Std', 'Standard', ['key-invalid']],
    'a leading dash'       => ['-std', 'Standard', ['key-invalid']],
    'a trailing newline'   => ["std\n", 'Standard', ['key-invalid']],
    'a key of 65'          => [str_repeat('a', 65), 'Standard', ['key-invalid']],
    'an empty name'        => ['std', '', ['name-invalid']],
    'a blank name'         => ['std', '   ', ['name-invalid']],
    'a name of 256'        => ['std', str_repeat('é', 256), ['name-invalid']],
    'both'                 => ['A', '', ['key-invalid', 'name-invalid']],
]);

test('a version identical to the current one is not saved again', function () {
    $profile = Stores::profile();
    $same    = array_reverse(Profiles::example(), true);

    $version = Stores::for()->addVersion($profile, $same, Database::user('a'), builtOn: 1);

    expect($version->version)->toBe(1)
        ->and($profile->refresh()->current_version)->toBe(1)
        ->and(ProfileVersion::query()->count())->toBe(1);
});

test('an empty list and an empty object are the same definition', function () {
    $first   = Profiles::set(Profiles::example(), 'holiday_lists', []);
    $profile = Stores::profile('a', Profiles::example());

    $version = Stores::for()->addVersion($profile, $first);

    expect($version->version)->toBe(1);
});

test('a changed version is still saved, and a no-op is still checked', function () {
    $profile = Stores::profile();
    $store   = Stores::for();

    $changed = $store->addVersion($profile, Profiles::set(Profiles::example(), 'products.0.name', 'Renamed'));

    expect($changed->version)->toBe(2)
        ->and(Stores::refusal(fn () => $store->addVersion($profile->refresh(), Profiles::set(
            $changed->definition,
            'currency',
            'usd',
        ))))->not->toBe([]);
});

test('each new version takes the next number', function () {
    $profile = Stores::profile();
    $store   = Stores::for();

    $second = $store->addVersion($profile, Profiles::variant(2));
    $third  = $store->addVersion($profile->refresh(), Profiles::variant(3), builtOn: 2);

    expect([$second->version, $third->version])->toBe([2, 3])
        ->and($profile->refresh()->current_version)->toBe(3);
});

test('a version built on an older one is refused', function () {
    $profile = Stores::profile();
    Stores::for()->addVersion($profile, Profiles::variant(2));

    expect(Stores::refusal(fn () => Stores::for()->addVersion($profile->refresh(), Profiles::variant(3), builtOn: 1)))
        ->toBe(['version-outdated']);
});

test('the currency and distance unit are fixed for the life of a profile', function (string $field, string $value) {
    $profile = Stores::profile();

    expect(Stores::refusal(
        fn () => Stores::for()->addVersion($profile, Profiles::set(Profiles::example(), $field, $value)),
    ))->toBe(['fixed-unit-changed']);
})->with([
    'currency'      => ['currency', 'CAD'],
    'distance unit' => ['distance_unit', 'mi'],
]);

test('a unit cannot change under a stored override or live dated change', function (
    string $path,
    mixed $value,
    string $field,
    mixed $unit,
) {
    $profile = Stores::profile();
    Stores::customer('a', $profile, [$path => $value]);

    expect(Stores::refusal(
        fn () => Stores::for()->addVersion($profile, Profiles::set(Profiles::example(), $field, $unit)),
    ))->toBe(['unit-changed']);
})->with([
    'a parcel fee unit' => [
        'fees.heavy.thresholds',
        [['over' => 30, 'amount' => 50]],
        'fees.1.unit',
        'lb',
    ],
    'a manual charge quantity unit' => ['manual_charges.hourly.amount', 5000, 'manual_charges.0.quantity.unit', 'min'],
]);

test('an amount cannot switch between a number and a table column under an override or dated change', function (
    string $setup,
) {
    $profile = Stores::profile();
    $column  = ['column' => 'first', 'rate_structure' => 'rows'];
    if ($setup === 'override') {
        Stores::customer('a', $profile, ['fees.extra_handling.amount' => 2000]);
    } else {
        Stores::for()->addDatedChange($profile, 'fees.extra_handling.amount', 1700, '2026-12-01');
    }

    expect(Stores::refusal(
        fn () => Stores::for()->addVersion($profile, Profiles::set(Profiles::example(), 'fees.0.amount', $column)),
    ))->toBe(['unit-changed']);
})->with(['override', 'dated change']);

test('a number and a column can swap when nothing names the rule', function () {
    $profile = Stores::profile();
    $column  = ['column' => 'first', 'rate_structure' => 'rows'];

    $version = Stores::for()->addVersion($profile, Profiles::set(Profiles::example(), 'fees.0.amount', $column));

    expect($version->version)->toBe(2);
});

test('the same unit change is allowed when nothing names the rule', function () {
    $profile = Stores::profile();
    Stores::customer('a', $profile, ['fees.extra_handling.amount' => 2000]);

    $version = Stores::for()->addVersion($profile, Profiles::set(Profiles::example(), 'fees.1.unit', 'lb'));

    expect($version->version)->toBe(2);
});

test('a live dated change also holds its rule\'s unit', function () {
    $profile = Stores::profile();
    Stores::for()->addDatedChange($profile, 'manual_charges.hourly.amount', 4500, '2026-12-01');

    expect(Stores::refusal(
        fn () => Stores::for()->addVersion(
            $profile,
            Profiles::set(Profiles::example(), 'manual_charges.0.quantity.unit', 'min'),
        ),
    ))->toBe(['unit-changed']);
});

test('the undated value cannot change under a dated change already in effect', function () {
    $profile = Stores::profile();
    Stores::for()->addDatedChange($profile, 'subtotal_fees.percent.percentage', 1300, '2026-12-01');
    $changed = Profiles::set(Profiles::example(), 'subtotal_fees.0.percentage', 1250);
    $later   = Stores::for('a', '2026-12-05T12:00:00Z');

    expect(Stores::refusal(fn () => $later->addVersion($profile, $changed)))->toBe(['value-has-change-in-effect'])
        ->and(Stores::for()->addVersion($profile, $changed)->version)->toBe(2);
});

test('a version that leaves entries stale is refused with the list', function () {
    $profile  = Stores::profile();
    $customer = Stores::customer('a', $profile, ['fees.extra_handling.amount' => 2000]);
    $change   = Stores::for()->addDatedChange($profile, 'fees.extra_handling.amount', 1800, '2026-12-01');

    try {
        Stores::for()->addVersion($profile, Stores::withoutFee('extra_handling'));
        $refused = null;
    } catch (StoreRefused $caught) {
        $refused = $caught;
    }

    expect($refused?->problems[0]->key)->toBe('extended-service-rates.store.stale-entries')
        ->and(array_map(static fn (array $entry) => [$entry['kind'], $entry['uuid']], $refused?->stale ?? []))
        ->toEqualCanonicalizing([['customer', $customer->uuid], ['dated_change', $change->uuid]])
        ->and($profile->refresh()->current_version)->toBe(1);
});

test('a version accepted with stale entries records them', function () {
    $profile  = Stores::profile();
    $customer = Stores::customer('a', $profile, ['fees.extra_handling.amount' => 2000]);
    $fine     = Stores::for()->saveCustomer(
        Database::customer('a', 2),
        $profile,
        ['fees.heavy.thresholds' => [['over' => 30, 'amount' => 50]]],
    );
    $change   = Stores::for()->addDatedChange($profile, 'fees.extra_handling.amount', 1800, '2026-12-01');

    Stores::for()->addVersion($profile, Stores::withoutFee('extra_handling'), acceptStale: true);

    expect($customer->refresh()->checked_version)->toBe(2)
        ->and($customer->problems[0]['key'] ?? null)->toBe('extended-service-rates.profile.unknown-reference')
        ->and($change->refresh()->checked_version)->toBe(2)
        ->and($change->problems)->not->toBeNull()
        ->and($change->live)->toBe(1)
        ->and($fine->refresh()->checked_version)->toBe(2)
        ->and($fine->problems)->toBeNull();
});

test('a version accepted for a list of stale entries is saved only when it covers them all', function () {
    $profile  = Stores::profile();
    $customer = Stores::customer('a', $profile, ['fees.extra_handling.amount' => 2000]);
    $change   = Stores::for()->addDatedChange($profile, 'fees.extra_handling.amount', 1800, '2026-12-01');
    $without  = Stores::withoutFee('extra_handling');

    // The console shows the list and sends back what it showed. An entry that turned stale since
    // then, as the change here, was never shown, so nothing is saved.
    expect(Stores::refusal(fn () => Stores::for()->addVersion($profile, $without, acceptStale: [$customer->uuid])))
        ->toBe(['stale-entries'])
        ->and($profile->refresh()->current_version)->toBe(1);

    Stores::for()->addVersion($profile, $without, acceptStale: [$customer->uuid, $change->uuid]);

    expect($profile->refresh()->current_version)->toBe(2);
});

test('a row that no longer fits is stale', function () {
    $profile       = Stores::profile();
    $rateList      = Stores::rateList('a', Stores::customer('a', $profile));
    $row           = Stores::for()->saveRows($rateList, 'rows', [['values' => Stores::row()]])[0];
    $required      = Profiles::set(Profiles::example(), 'rate_structures.0.columns.4.required', true);

    expect(Stores::refusal(fn () => Stores::for()->addVersion($profile, $required)))->toBe(['stale-entries']);

    Stores::for()->addVersion($profile->refresh(), $required, acceptStale: true);

    expect($row->refresh()->checked_version)->toBe(2)
        ->and($row->problems[0]['key'] ?? null)->toBe('extended-service-rates.store.row-missing-value');
});

test('fixing a stale customer clears its mark', function () {
    $profile  = Stores::profile();
    $customer = Stores::customer('a', $profile, ['fees.extra_handling.amount' => 2000]);
    Stores::for()->addVersion($profile, Stores::withoutFee('extra_handling'), acceptStale: true);

    $fixed = Stores::for()->saveCustomer($customer->customer_uuid, $profile->refresh(), []);

    expect($fixed->problems)->toBeNull()
        ->and($fixed->checked_version)->toBe(2)
        ->and(Customer::query()->count())->toBe(1);
});

test('another company\'s profile is refused', function () {
    $profile = Stores::profile('b');

    expect(fn () => Stores::for('a')->addVersion($profile, Profiles::example()))
        ->toThrow(Fleetbase\ExtendedServiceRates\Models\CrossCompanyReference::class)
        ->and(ProfileVersion::query()->where('profile_uuid', $profile->uuid)->count())->toBe(1)
        ->and($profile->refresh()->current_version)->toBe(1);
});

test('versions can be added one after another through the same profile object', function () {
    $profile = Stores::profile();

    Stores::for()->addVersion($profile, Profiles::variant(2));
    $third = Stores::for()->addVersion($profile, Profiles::variant(3));

    expect($third->version)->toBe(3)->and($profile->current_version)->toBe(3);
});

test('a version can be added through a copy of the profile loaded before the last one', function () {
    $profile = Stores::profile();
    $copy    = Profile::query()->findOrFail($profile->uuid);
    Stores::for()->addVersion($profile, Profiles::variant(2));

    $third = Stores::for()->addVersion($copy, Profiles::variant(3));

    expect($third->version)->toBe(3)->and($copy->current_version)->toBe(3);
});

test('a profile keeps its company, key and fixed units', function (string $field, string $value) {
    $profile = Stores::profile();

    expect(fn () => $profile->update([$field => $value]))->toThrow(ImmutableRecord::class)
        ->and($profile->refresh()->{$field})->not->toBe($value);
})->with([
    'company'       => ['company_uuid', Database::company('b')],
    'key'           => ['key', 'other'],
    'currency'      => ['currency', 'EUR'],
    'distance unit' => ['distance_unit', 'mi'],
]);

test('a key taken between the check and the insert is refused as profile-exists', function () {
    // The rival request commits the same key right after this one's check finds it free.
    $taken      = false;
    $connection = (new Profile())->getConnection();
    $connection->listen(static function ($query) use (&$taken, $connection): void {
        $isCheck = str_contains($query->sql, 'exists') && str_contains($query->sql, 'extended_service_rates_profiles');
        if ($taken === false && $isCheck) {
            $taken = true;
            $connection->table('extended_service_rates_profiles')->insert([
                'uuid' => 'rival', 'company_uuid' => Database::company('a'), 'key' => 'main',
                'name' => 'Rival', 'currency' => 'USD', 'distance_unit' => 'km',
            ]);
        }
    });

    expect(Stores::refusal(fn () => Stores::profile('a')))->toBe(['profile-exists']);
});

test('a stale row is found when the profile has more customers and rate lists than one chunk', function () {
    $profile = Stores::profile();
    $store   = Stores::for();
    $last    = null;
    foreach (range(1, 501) as $number) {
        $contact = Database::customer('a', $number + 10);
        Profile::query()->getConnection()->table('contacts')->insert([
            'uuid' => $contact, 'company_uuid' => Database::company('a'), 'type' => 'customer', 'name' => "C$number",
        ]);
        $last = $store->saveRateList($store->saveCustomer($contact, $profile), 'Main');
    }
    $row      = $store->saveRows($last, 'rows', [['values' => Stores::row()]])[0];
    $required = Profiles::set(Profiles::example(), 'rate_structures.0.columns.4.required', true);

    try {
        $store->addVersion($profile, $required);
        $stale = [];
    } catch (StoreRefused $refused) {
        $stale = array_column($refused->stale, 'uuid');
    }

    expect($stale)->toBe([$row->uuid]);
});
