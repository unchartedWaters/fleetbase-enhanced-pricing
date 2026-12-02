<?php

use Fleetbase\ExtendedServiceRates\Orders\FleetOpsQuoteSink;
use Fleetbase\ExtendedServiceRates\Tests\Support\Database;
use Fleetbase\ExtendedServiceRates\Tests\Support\FleetOpsDoubles;
use Illuminate\Database\Capsule\Manager as Capsule;

// The Fleet-Ops quote sink, against stand-in Fleet-Ops models on fake tables.

beforeEach(function () {
    Database::fresh();
    Database::seed();
    FleetOpsDoubles::tables();
    $this->sink    = new FleetOpsQuoteSink(FleetOpsDoubles::QUOTE, FleetOpsDoubles::ITEM, FleetOpsDoubles::ORDER);
    $this->company = Database::company('a');
    $this->quote   = FleetOpsDoubles::priced()['quote'];
});

test('a quote is an ordinary service quote with no service rate and one item per line', function () {
    $uuid = $this->sink->create($this->company, $this->quote, ['profile' => 'main'], new DateTimeImmutable('2999-01-01'));

    $row   = Capsule::table('service_quotes')->where('uuid', $uuid)->first();
    $items = Capsule::table('service_quote_items')->where('service_quote_uuid', $uuid)->get();
    expect($row->service_rate_uuid)->toBeNull()
        ->and($row->amount)->toBe(5400)
        ->and($row->currency)->toBe('USD')
        ->and($row->company_uuid)->toBe($this->company)
        ->and($row->request_id)->toStartWith('esr_')
        ->and(json_decode($row->meta, true))->toBe(['extended_service_rates' => ['profile' => 'main']])
        ->and($items)->toHaveCount(1)
        ->and($items[0]->details)->toBe('Base')
        ->and($items[0]->code)->toBe('BASE')
        ->and((int) $items[0]->amount)->toBe(5400);
});

test('item amounts must add up to the quote amount', function () {
    $this->quote['lines'][0]['unit_amount'] = 100; // 2 x 100, but the total says 5400

    expect(fn () => $this->sink->create($this->company, $this->quote, [], null))->toThrow(RuntimeException::class)
        ->and(Capsule::table('service_quotes')->count())->toBe(0)
        ->and(Capsule::table('service_quote_items')->count())->toBe(0);
});

test('purchase buys the quote for the order and clears its expiry', function () {
    $uuid = $this->sink->create($this->company, $this->quote, [], new DateTimeImmutable('2999-01-01'));

    $this->sink->purchase($this->company, Database::order('a'), $uuid, ['via' => 'esr']);

    expect(FleetOpsDoubles::ORDER::$purchases)->toBe([[$uuid, ['via' => 'esr']]])
        ->and(Capsule::table('orders')->where('uuid', Database::order('a'))->value('purchase_rate_uuid'))->not->toBeNull()
        ->and(Capsule::table('service_quotes')->where('uuid', $uuid)->value('expired_at'))->toBeNull();
});

test('purchase finds a quote the expiry scope hides, and only the company\'s own order', function () {
    $uuid = $this->sink->create($this->company, $this->quote, [], new DateTimeImmutable('2000-01-01'));

    $this->sink->purchase($this->company, Database::order('a'), $uuid, []);
    expect(Capsule::table('service_quotes')->where('uuid', $uuid)->value('expired_at'))->toBeNull();

    expect(fn () => $this->sink->purchase($this->company, Database::order('b'), $uuid, []))->toThrow(RuntimeException::class);
});

test('exists is true only for the company\'s own live quote', function () {
    $uuid = $this->sink->create($this->company, $this->quote, [], null);

    expect($this->sink->exists($this->company, $uuid))->toBeTrue()
        ->and($this->sink->exists(Database::company('b'), $uuid))->toBeFalse()
        ->and($this->sink->exists($this->company, 'nope'))->toBeFalse();
    Capsule::table('service_quotes')->where('uuid', $uuid)->update(['deleted_at' => '2026-01-01 00:00:00']);
    expect($this->sink->exists($this->company, $uuid))->toBeFalse();
});

test('render gives the keys of Fleet-Ops\' quote resource', function () {
    $uuid = $this->sink->create($this->company, $this->quote, ['profile' => 'main'], null);

    $shown = $this->sink->render($this->company, $uuid);

    expect($shown['uuid'])->toBe($uuid)
        ->and($shown['public_id'])->toStartWith('quote_')
        ->and($shown['request_id'])->toStartWith('esr_')
        ->and($shown['amount'])->toBe(5400)
        ->and($shown['currency'])->toBe('USD')
        ->and($shown['service_rate_name'])->toBe('Extended Service Rates')
        ->and($shown['service_name'])->toBe('Extended Service Rates')
        ->and($shown['items'])->toBe([['details' => 'Base', 'amount' => 5400, 'code' => 'BASE']])
        ->and($shown['meta'])->toBe(['extended_service_rates' => ['profile' => 'main']]);
});

test('without the Fleet-Ops classes the sink refuses instead of fataling', function () {
    $sink = new FleetOpsQuoteSink();

    expect(fn () => $sink->create($this->company, $this->quote, [], null))->toThrow(RuntimeException::class);
});

test('buying a quote for an order that already has a purchase rate is refused', function () {
    FleetOpsDoubles::order('a');
    $uuid = $this->sink->create($this->company, $this->quote, [], null);
    Capsule::table('orders')->update(['purchase_rate_uuid' => 'rate-1']);

    expect(fn () => $this->sink->purchase($this->company, Database::order('a'), $uuid, []))
        ->toThrow(Fleetbase\ExtendedServiceRates\Orders\AlreadyPurchased::class)
        ->and(FleetOpsDoubles::ORDER::$purchases)->toBe([]);
});
