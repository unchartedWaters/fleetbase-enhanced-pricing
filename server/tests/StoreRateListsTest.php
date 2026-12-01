<?php

use Fleetbase\ExtendedServiceRates\Models\Customer;
use Fleetbase\ExtendedServiceRates\Models\RateList;
use Fleetbase\ExtendedServiceRates\Models\RateListRow;
use Fleetbase\ExtendedServiceRates\Pricing\ServiceFee;
use Fleetbase\ExtendedServiceRates\Store\RowCheck;
use Fleetbase\ExtendedServiceRates\Tests\Support\Database;
use Fleetbase\ExtendedServiceRates\Tests\Support\Profiles;
use Fleetbase\ExtendedServiceRates\Tests\Support\Stores;
use Illuminate\Database\Capsule\Manager as Capsule;

// Customers, their overrides, rate lists and rows.

beforeEach(function () {
    Database::fresh();
    Database::seed();
});

test('a customer must be a customer contact of the company', function (string $contact) {
    $profile = Stores::profile();

    expect(Stores::refusal(fn () => Stores::for()->saveCustomer($contact, $profile)))->toBe(['not-a-customer'])
        ->and(Customer::query()->count())->toBe(0);
})->with([
    'another company\'s customer'      => [fn () => Database::customer('b')],
    'a contact that isn\'t a customer' => [fn () => Database::contact('a')],
    'an unknown contact'               => [fn () => Database::customer('a', 9)],
    'a deleted customer'               => [function () {
        Capsule::table('contacts')->where('uuid', Database::customer('a'))
            ->update(['deleted_at' => '2026-01-01 00:00:00']);

        return Database::customer('a');
    }],
]);

test('overrides must name values the profile defines, with the right type', function (array $overrides, string $key) {
    $profile = Stores::profile();

    expect(Stores::refusal(fn () => Stores::customer('a', $profile, $overrides)))->toContain($key)
        ->and(Customer::query()->count())->toBe(0);
})->with([
    'unknown value' => [['fees.nothing.amount' => 100], 'unknown-reference'],
    'wrong type'    => [['fees.extra_handling.amount' => 'ten'], 'wrong-type'],
]);

test('overrides sent replace the stored ones, absent keeps them and empty clears them', function () {
    $profile = Stores::profile();
    $store   = Stores::for();
    $uuid    = Database::customer('a');

    $store->saveCustomer($uuid, $profile, ['fees.extra_handling.amount' => 2000]);
    $kept = $store->saveCustomer($uuid, $profile, null, ['branch' => 'north']);
    expect($kept->overrides)->toBe(['fees.extra_handling.amount' => 2000])
        ->and($kept->meta)->toBe(['branch' => 'north']);

    $replaced = $store->saveCustomer($uuid, $profile, ['fees.heavy.thresholds' => [['over' => 30, 'amount' => 50]]]);
    expect($replaced->overrides)->toBe(['fees.heavy.thresholds' => [['over' => 30, 'amount' => 50]]]);

    expect($store->saveCustomer($uuid, $profile, [])->overrides)->toBe([])
        ->and(Customer::query()->count())->toBe(1);
});

test('overrides sent again are checked again, even when unchanged', function () {
    $profile  = Stores::profile();
    $customer = Stores::customer('a', $profile, ['fees.extra_handling.amount' => 2000]);
    Stores::for()->addVersion($profile, Stores::withoutFee('extra_handling'), acceptStale: true);

    $again = fn () => Stores::for()->saveCustomer($customer->customer_uuid, $profile, $customer->overrides);

    expect(Stores::refusal($again))->toContain('unknown-reference');
});

test('a customer with rate lists cannot move to another profile', function () {
    $profile = Stores::profile();
    $other   = Stores::profile('a', null, 'other');
    Stores::rateList('a', Stores::customer('a', $profile));

    expect(Stores::refusal(fn () => Stores::for()->saveCustomer(Database::customer('a'), $other)))
        ->toBe(['customer-has-rate-lists']);
});

test('meta is at most 4 KB', function () {
    $profile = Stores::profile();

    expect(Stores::refusal(
        fn () => Stores::for()->saveCustomer(Database::customer('a'), $profile, null, ['n' => str_repeat('x', 4100)]),
    ))->toBe(['meta-too-large']);
});

test('rows are checked against the rate structure', function (array $row, string $key, string $table = 'rows') {
    $rateList = Stores::rateList();

    expect(Stores::refusal(fn () => Stores::for()->saveRows($rateList, $table, [['values' => $row]])))->toBe([$key]);
})->with([
    'unknown table'     => [Stores::row(), 'row-unknown-table', 'nothing'],
    'unknown column'    => [Stores::row('R1', ['colour' => 'red']), 'row-unknown-column'],
    'wrong type'        => [Stores::row('R1', ['first' => '10.00']), 'row-wrong-type'],
    'negative money'    => [Stores::row('R1', ['first' => -1]), 'row-wrong-type'],
    'missing required'  => [['code' => 'R1', 'first' => 1000, 'second' => 900], 'row-missing-value'],
    'blank key column'  => [Stores::row(''), 'row-missing-value'],
    'text too long'     => [Stores::row(str_repeat('x', 256)), 'row-wrong-type'],
]);

test('a blank optional column is accepted', function (mixed $blank) {
    $rateList = Stores::rateList();

    $rows = Stores::for()->saveRows($rateList, 'rows', [['values' => Stores::row('R1', ['separate_price' => $blank])]]);

    expect($rows)->toHaveCount(1)->and($rows[0]->problems)->toBeNull()->and($rows[0]->checked_version)->toBe(1);
})->with(['null' => [null], 'empty' => ['']]);

test('one bad row stops the whole batch and nothing is written', function () {
    $rateList = Stores::rateList();

    $keys = Stores::refusal(fn () => Stores::for()->saveRows($rateList, 'rows', [
        ['values' => Stores::row('R1')],
        ['values' => Stores::row('R2', ['first' => 'x'])],
    ]));

    expect($keys)->toBe(['row-wrong-type'])->and(RateListRow::query()->count())->toBe(0);
});

test('a key sent twice in one call is refused', function () {
    $rateList = Stores::rateList();

    expect(Stores::refusal(fn () => Stores::for()->saveRows($rateList, 'rows', [
        ['values' => Stores::row('R1')],
        ['values' => Stores::row('R1', ['first' => 1100])],
    ])))->toBe(['duplicate-row']);
});

test('keys of several columns cannot collide', function () {
    $profile = Profiles::set(Profiles::example(), 'rate_structures.0.columns', [
        ['key' => 'from', 'type' => 'text', 'required' => true],
        ['key' => 'to', 'type' => 'text', 'required' => true],
        ['key' => 'first', 'type' => 'money', 'required' => true],
        ['key' => 'second', 'type' => 'money', 'required' => true],
        ['key' => 'third', 'type' => 'money', 'required' => true],
        ['key' => 'separate_price', 'type' => 'money', 'required' => false],
        ['key' => 'code', 'type' => 'text', 'required' => true],
    ]);
    $profile      = Profiles::set($profile, 'rate_structures.0.row_key', ['from', 'to']);
    $rateList     = Stores::rateList('a', Stores::customer('a', Stores::profile('a', $profile)));
    $prices       = ['first' => 1, 'second' => 1, 'third' => 1, 'code' => 'x'];

    $rows = Stores::for()->saveRows($rateList, 'rows', [
        ['values' => ['from' => 'a', 'to' => 'b c'] + $prices],
        ['values' => ['from' => 'a b', 'to' => 'c'] + $prices],
    ]);

    expect($rows[0]->row_key)->not->toBe($rows[1]->row_key)
        ->and($rows[0]->key_values)->toBe(['a', 'b c']);
});

test('a number key is the same key however it is written', function () {
    $zone         = ['key' => 'zone', 'type' => 'number', 'required' => true];
    $profile      = Profiles::set(Profiles::example(), 'rate_structures.0.columns.5', $zone);
    $profile      = Profiles::set($profile, 'rate_structures.0.row_key', ['zone']);
    $rateList     = Stores::rateList('a', Stores::customer('a', Stores::profile('a', $profile)));

    $first  = Stores::for()->saveRows($rateList, 'rows', [['values' => Stores::row('R1', ['zone' => '1.50'])]]);
    $second = Stores::for()->saveRows($rateList, 'rows', [['values' => Stores::row('R2', ['zone' => 1.5])]]);

    expect($second[0]->uuid)->toBe($first[0]->uuid)
        ->and($second[0]->values['code'])->toBe('R2')
        ->and(RateListRow::query()->count())->toBe(1);
});

test('a rerun updates a row without changing its uuid or key', function () {
    $rateList   = Stores::rateList();
    $first      = Stores::for()->saveRows($rateList, 'rows', [['values' => Stores::row('R1')]])[0];

    $rerun = [['values' => Stores::row('R1', ['first' => 1500]), 'meta' => ['n' => 1]]];
    $again = Stores::for()->saveRows($rateList, 'rows', $rerun)[0];

    expect($again->uuid)->toBe($first->uuid)
        ->and($again->row_key)->toBe($first->row_key)
        ->and($again->values['first'])->toBe(1500)
        ->and($again->meta)->toBe(['n' => 1]);
});

test('a call sends at most 5,000 rows', function () {
    $rateList  = Stores::rateList();
    $rows      = array_map(static fn (int $n) => ['values' => Stores::row("R$n")], range(1, 5001));

    expect(Stores::refusal(fn () => Stores::for()->saveRows($rateList, 'rows', $rows)))->toBe(['too-many-rows']);
});

test('a rate list holds at most 2,000 rows, counted across calls', function () {
    $rateList   = Stores::rateList();
    $first      = array_map(static fn (int $n) => ['values' => Stores::row("R$n")], range(1, 1500));
    Stores::for()->saveRows($rateList, 'rows', $first);

    $more = array_map(static fn (int $n) => ['values' => Stores::row("R$n")], range(1001, 2001));
    expect(Stores::refusal(fn () => Stores::for()->saveRows($rateList, 'rows', $more)))->toBe(['too-many-rows-on-rate-list']);

    $rerun = array_map(static fn (int $n) => ['values' => Stores::row("R$n", ['first' => 1])], range(1, 1500));
    expect(Stores::for()->saveRows($rateList, 'rows', $rerun))->toHaveCount(1500)
        ->and(RateListRow::query()->count())->toBe(1500);
});

test('saving many rows takes a bounded number of queries', function () {
    $rateList  = Stores::rateList();
    $rows      = array_map(static fn (int $n) => ['values' => Stores::row("R$n")], range(1, 1000));

    $connection = Capsule::connection();
    $connection->enableQueryLog();
    Stores::for()->saveRows($rateList, 'rows', $rows);
    $inserts = count($connection->getQueryLog());
    // MySQL hands JSON objects back with their keys sorted, so stored values come back reordered.
    foreach (RateListRow::query()->get() as $row) {
        $values = $row->values;
        krsort($values);
        Capsule::table('extended_service_rates_rate_list_rows')->where('uuid', $row->uuid)
            ->update(['values' => json_encode($values)]);
    }
    $connection->flushQueryLog();
    Stores::for()->saveRows($rateList, 'rows', $rows);
    $unchanged = count($connection->getQueryLog());

    expect($inserts)->toBeLessThan(40)->and($unchanged)->toBeLessThan(40);
});

test('the row check agrees with the engine on every column type', function (string $type, mixed $value) {
    $fits   = (new ReflectionMethod(ServiceFee::class, 'valueFits'))->invoke(null, $type, $value);
    $column = ['key' => 'c', 'type' => $type, 'required' => true];

    expect(RowCheck::valueFits($column, $value))->toBe($fits);
})->with(function () {
    $values = [0, 1, -1, 100000, 100001, 100000000, 100000001, 1.5, '1.5', '1.50', '-1', 'x', '', true, null, [1]];
    $values = [...$values, str_repeat('y', 255), str_repeat('y', 256), str_repeat('é', 255)];
    foreach (['text', 'money', 'integer', 'number'] as $type) {
        foreach ($values as $index => $value) {
            yield "$type #$index" => [$type, $value];
        }
    }
});

test('another company\'s rate list or customer is refused', function () {
    $rateList = Stores::rateList('b');

    expect(fn () => Stores::for('a')->saveRows($rateList, 'rows', [['values' => Stores::row()]]))
        ->toThrow(Fleetbase\ExtendedServiceRates\Models\CrossCompanyReference::class)
        ->and(fn () => Stores::for('a')->saveRateList(Customer::query()->findOrFail($rateList->pricing_customer_uuid), 'Other'))
        ->toThrow(Fleetbase\ExtendedServiceRates\Models\CrossCompanyReference::class)
        ->and(fn () => Stores::for('a')->saveCustomer(Database::customer('a'), Stores::profile('b', null, 'b2')))
        ->toThrow(Fleetbase\ExtendedServiceRates\Models\CrossCompanyReference::class);
});

test('rows go only on a rate list the company has stored, whatever the rate list object says', function () {
    $rateList    = Stores::rateList('b');
    $forged      = new RateList([
        'company_uuid'          => Database::company('a'),
        'pricing_customer_uuid' => Stores::customer('a')->uuid,
    ]);
    $forged->uuid = $rateList->uuid;

    expect(fn () => Stores::for('a')->saveRows($forged, 'rows', [['values' => Stores::row()]]))
        ->toThrow(Fleetbase\ExtendedServiceRates\Models\CrossCompanyReference::class)
        ->and(RateListRow::query()->count())->toBe(0);
});

test('replacing a table keeps the rows sent and removes the others of that table only', function () {
    $customer      = Stores::customer();
    $rateList      = Stores::rateList('a', $customer);
    Stores::for()->saveRows($rateList, 'rows', [['values' => Stores::row('R1')], ['values' => Stores::row('R2')], ['values' => Stores::row('R3')]]);
    $other = Stores::rateList('a', $customer, 'Other');
    Stores::for()->saveRows($other, 'rows', [['values' => Stores::row('R1')]]);

    $saved = Stores::for()->saveRows($rateList, 'rows', [['values' => Stores::row('R1', ['first' => 1100])], ['values' => Stores::row('R4')]], true);

    $codes = array_map(static fn (RateListRow $row) => $row->values['code'], RateListRow::query()->where('rate_list_uuid', $rateList->uuid)->get()->all());
    sort($codes);
    expect($saved)->toHaveCount(2)
        ->and($codes)->toBe(['R1', 'R4'])
        ->and(RateListRow::query()->where('rate_list_uuid', $other->uuid)->count())->toBe(1);
});

test('replacing with a bad row removes nothing', function () {
    $rateList = Stores::rateList();
    Stores::for()->saveRows($rateList, 'rows', [['values' => Stores::row('R1')], ['values' => Stores::row('R2')]]);

    $keys = Stores::refusal(fn () => Stores::for()->saveRows($rateList, 'rows', [['values' => Stores::row('R1', ['first' => 'x'])]], true));

    expect($keys)->toBe(['row-wrong-type'])->and(RateListRow::query()->count())->toBe(2);
});

test('replacing with no rows empties the table', function () {
    $rateList = Stores::rateList();
    Stores::for()->saveRows($rateList, 'rows', [['values' => Stores::row('R1')]]);

    expect(Stores::for()->saveRows($rateList, 'rows', [], true))->toBe([])->and(RateListRow::query()->count())->toBe(0);
});

test('the rate list cap counts a replace after its removals', function () {
    $rateList = Stores::rateList();
    Stores::for()->saveRows($rateList, 'rows', array_map(static fn (int $n) => ['values' => Stores::row("R$n")], range(1, 2000)));

    $new = array_map(static fn (int $n) => ['values' => Stores::row("N$n")], range(1, 2000));

    expect(Stores::for()->saveRows($rateList, 'rows', $new, true))->toHaveCount(2000)->and(RateListRow::query()->count())->toBe(2000);
});
