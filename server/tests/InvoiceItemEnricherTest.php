<?php

use Fleetbase\ExtendedServiceRates\Invoices\InvoiceItemObserver;
use Fleetbase\ExtendedServiceRates\Invoices\ItemEnricher;
use Fleetbase\ExtendedServiceRates\Tests\Support\Database;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Psr\Log\AbstractLogger;

// Invoice enrichment: a Ledger invoice line built from an Extended Service Rates quote gets its
// billing code and product in meta. Fake Ledger and Fleet-Ops tables on SQLite.

function invoiceLog(): object
{
    return new class extends AbstractLogger {
        /** @var list<string> */
        public array $warnings = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->warnings[] = (string) $message;
        }
    };
}

/**
 * One invoice of company A for an order bought with a quote of two items, and the invoice's lines
 * as Ledger makes them. Options: meta (quote meta), rate (false: no purchase rate), lines (override).
 *
 * @return list<string> the lines' uuids
 */
function invoiceWorld(array $o = []): array
{
    Database::fresh();
    Schema::dropIfExists('orders');
    Schema::create('orders', static function (Blueprint $t): void {
        $t->increments('id');
        $t->string('uuid')->nullable();
        $t->string('company_uuid')->nullable();
        $t->string('payload_uuid')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('ledger_invoices', static function (Blueprint $t): void {
        $t->increments('id');
        $t->string('uuid');
        $t->string('company_uuid')->nullable();
        $t->string('order_uuid')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('ledger_invoice_items', static function (Blueprint $t): void {
        $t->increments('id');
        $t->string('uuid');
        $t->string('invoice_uuid')->nullable();
        $t->string('description');
        $t->integer('quantity')->default(1);
        $t->integer('unit_price')->default(0);
        $t->integer('amount')->default(0);
        $t->json('meta')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('purchase_rates', static function (Blueprint $t): void {
        $t->increments('id');
        $t->string('uuid');
        $t->string('company_uuid')->nullable();
        $t->string('service_quote_uuid')->nullable();
        $t->string('payload_uuid')->nullable();
        $t->timestamp('deleted_at')->nullable();
        $t->timestamp('created_at')->nullable();
    });
    Schema::create('service_quotes', static function (Blueprint $t): void {
        $t->increments('id');
        $t->string('uuid');
        $t->string('company_uuid')->nullable();
        $t->json('meta')->nullable();
    });
    Schema::create('service_quote_items', static function (Blueprint $t): void {
        $t->increments('id');
        $t->string('uuid');
        $t->string('service_quote_uuid')->nullable();
        $t->string('amount')->nullable();
        $t->string('details')->nullable();
        $t->string('code')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });

    $meta = $o['meta'] ?? ['extended_service_rates' => ['lines' => [
        ['product' => 'TIERED', 'name' => 'Tiered delivery', 'billing_code' => '4010-NORTH'],
        ['product' => 'SEPARATE', 'name' => 'Separate entity type', 'billing_code' => 'SEPARATE'],
    ]]];
    Capsule::table('orders')->insert(['uuid' => 'order-1', 'company_uuid' => $o['orderCompany'] ?? 'A', 'payload_uuid' => 'payload-1']);
    Capsule::table('ledger_invoices')->insert(['uuid' => 'inv-1', 'company_uuid' => 'A', 'order_uuid' => 'order-1']);
    if (($o['rate'] ?? true) !== false) {
        Capsule::table('purchase_rates')->insert([
            ['uuid' => 'old', 'company_uuid' => 'A', 'service_quote_uuid' => 'quote-old', 'payload_uuid' => 'payload-1', 'created_at' => '2026-01-01'],
            ['uuid' => 'new', 'company_uuid' => 'A', 'service_quote_uuid' => 'quote-1', 'payload_uuid' => 'payload-1', 'created_at' => '2026-02-01'],
        ]);
    }
    Capsule::table('service_quotes')->insert([
        ['uuid' => 'quote-1', 'company_uuid' => 'A', 'meta' => json_encode($meta)],
        ['uuid' => 'quote-old', 'company_uuid' => 'A', 'meta' => null],
    ]);
    Capsule::table('service_quote_items')->insert($o['quoteItems'] ?? [
        ['uuid' => 'q1', 'service_quote_uuid' => 'quote-1', 'amount' => '5400', 'details' => 'Tiered delivery', 'code' => '4010-NORTH'],
        ['uuid' => 'q2', 'service_quote_uuid' => 'quote-1', 'amount' => '900', 'details' => 'Separate entity type', 'code' => 'SEPARATE'],
    ]);

    $uuids = [];
    foreach ($o['lines'] ?? [['Tiered delivery', 5400, '{"keep":1}'], ['Separate entity type', 900, null]] as $i => [$description, $amount, $lineMeta]) {
        $uuids[] = $uuid = "line-$i";
        Capsule::table('ledger_invoice_items')->insert([
            'uuid'       => $uuid, 'invoice_uuid' => 'inv-1', 'description' => $description,
            'unit_price' => $amount, 'amount' => $amount, 'meta' => $lineMeta,
        ]);
    }

    return $uuids;
}

function invoiceEnrich(string $uuid, ?object $log = null): void
{
    $row = (array) Capsule::table('ledger_invoice_items')->where('uuid', $uuid)->first();
    (new ItemEnricher($log))->enrich($row);
}

function invoiceMeta(string $uuid): mixed
{
    $meta = Capsule::table('ledger_invoice_items')->where('uuid', $uuid)->value('meta');

    return is_string($meta) ? json_decode($meta, true) : null;
}

test('a matching line gets its billing code and product and keeps its meta', function () {
    [$first, $second] = invoiceWorld();
    invoiceEnrich($first);
    invoiceEnrich($second);

    expect(invoiceMeta($first))->toBe([
        'billing_code' => '4010-NORTH',
        'product'      => ['name' => 'Tiered delivery', 'code' => 'TIERED'],
        'keep'         => 1,
    ])->and(invoiceMeta($second)['billing_code'])->toBe('SEPARATE');
});

test('enriching twice changes nothing more', function () {
    [$first] = invoiceWorld();
    invoiceEnrich($first);
    $once = invoiceMeta($first);
    invoiceEnrich($first);

    expect(invoiceMeta($first))->toBe($once);
});

test('the observer enriches the line it is given', function () {
    [$first] = invoiceWorld();
    $row     = (array) Capsule::table('ledger_invoice_items')->where('uuid', $first)->first();
    (new InvoiceItemObserver(new ItemEnricher()))->created(new class($row) {
        public function __construct(private array $row)
        {
        }

        public function getAttributes(): array
        {
            return $this->row;
        }
    });

    expect(invoiceMeta($first)['billing_code'])->toBe('4010-NORTH');
});

test('a line with another description or amount is left alone and logged', function () {
    [$first, $second] = invoiceWorld(['lines' => [['Renamed', 5400, null], ['Separate entity type', 901, null]]]);
    $log              = invoiceLog();
    invoiceEnrich($first, $log);
    invoiceEnrich($second, $log);

    expect(invoiceMeta($first))->toBeNull()->and(invoiceMeta($second))->toBeNull()->and($log->warnings)->toHaveCount(2);
});

test('an invoice of a quote that is not an Extended Service Rates quote is left alone', function () {
    [$first] = invoiceWorld(['meta' => ['something_else' => true]]);
    invoiceEnrich($first);

    expect(invoiceMeta($first))->toBe(['keep' => 1]);
});

test('an order without a purchase rate is left alone', function () {
    [$first] = invoiceWorld(['rate' => false]);
    invoiceEnrich($first);

    expect(invoiceMeta($first))->toBe(['keep' => 1]);
});

test('two identical lines map one to one onto their own quote items', function () {
    $same             = ['Delivery', 500, null];
    [$first, $second] = invoiceWorld([
        'lines'      => [$same, $same],
        'meta'       => ['extended_service_rates' => ['lines' => [
            ['product' => 'P1', 'name' => 'Delivery', 'billing_code' => 'C1'],
            ['product' => 'P2', 'name' => 'Delivery', 'billing_code' => 'C2'],
        ]]],
        'quoteItems' => [
            ['uuid' => 'q1', 'service_quote_uuid' => 'quote-1', 'amount' => '500', 'details' => 'Delivery', 'code' => 'C1'],
            ['uuid' => 'q2', 'service_quote_uuid' => 'quote-1', 'amount' => '500', 'details' => 'Delivery', 'code' => 'C2'],
        ],
    ]);
    invoiceEnrich($second);
    invoiceEnrich($first);

    expect(invoiceMeta($first)['billing_code'])->toBe('C1')
        ->and(invoiceMeta($second)['billing_code'])->toBe('C2')
        ->and(invoiceMeta($second)['product']['code'])->toBe('P2');
});

test("another company's order is never read, with no session", function () {
    [$first] = invoiceWorld(['orderCompany' => 'B']);
    invoiceEnrich($first);

    expect(invoiceMeta($first))->toBe(['keep' => 1]);
});

test('an exception inside enrichment is swallowed and logged', function () {
    [$first] = invoiceWorld();
    Schema::drop('service_quote_items');
    $log = invoiceLog();
    invoiceEnrich($first, $log);

    expect($log->warnings)->toHaveCount(1);
});

test('even a failing log does not throw', function () {
    [$first] = invoiceWorld();
    Schema::drop('service_quote_items');

    invoiceEnrich($first, new class extends AbstractLogger {
        public function log($level, string|Stringable $message, array $context = []): void
        {
            throw new RuntimeException('log down');
        }
    });

    expect(invoiceMeta($first))->toBe(['keep' => 1]);
});

function invoiceRow(string $uuid): array
{
    return (array) Capsule::table('ledger_invoice_items')->where('uuid', $uuid)->first();
}

/** @return array{0: array<string, mixed>, 1: array<string, mixed>} a quote line of the engine, and its quote item */
function invoicePair(string $code, int $amount, int $quantity = 1, int $unit = 0): array
{
    return [
        ['product' => "P$code", 'name' => 'Delivery', 'billing_code' => $code, 'quantity' => $quantity, 'unit_amount' => $unit ?: $amount, 'amount' => $amount],
        ['uuid' => "q$code", 'service_quote_uuid' => 'quote-1', 'amount' => (string) $amount, 'details' => 'Delivery', 'code' => $code],
    ];
}

test('duplicate lines take the quote items with the same description and amount in order, skipping others between', function () {
    [$a, $x]      = invoicePair('C1', 500);
    [$b, $y]      = invoicePair('C2', 500);
    [$c, $z]      = invoicePair('C3', 700);
    $z['details'] = 'Other';
    $c['name']    = 'Other';
    $lines        = [['Delivery', 500, null], ['Other', 700, null], ['Delivery', 500, null]];
    $uuids        = invoiceWorld(['lines' => $lines, 'meta' => ['extended_service_rates' => ['lines' => [$a, $c, $b]]], 'quoteItems' => [$x, $z, $y]]);
    foreach ($uuids as $uuid) {
        invoiceEnrich($uuid);
    }

    expect(invoiceMeta($uuids[0])['billing_code'])->toBe('C1')
        ->and(invoiceMeta($uuids[1])['billing_code'])->toBe('C3')
        ->and(invoiceMeta($uuids[2])['billing_code'])->toBe('C2')
        ->and(invoiceMeta($uuids[2])['product']['code'])->toBe('PC2');
});

test('a line is matched to its quote item even when Ledger copied the items in another order', function () {
    [$a, $x]          = invoicePair('C1', 500);
    [$b, $y]          = invoicePair('C2', 900);
    $b['name']        = 'Fee';
    $y['details']     = 'Fee';
    [$first, $second] = invoiceWorld(['lines' => [['Fee', 900, null], ['Delivery', 500, null]], 'meta' => ['extended_service_rates' => ['lines' => [$a, $b]]], 'quoteItems' => [$x, $y]]);
    invoiceEnrich($first);
    invoiceEnrich($second);

    expect(invoiceMeta($first)['billing_code'])->toBe('C2')->and(invoiceMeta($first)['product']['name'])->toBe('Fee')
        ->and(invoiceMeta($second)['billing_code'])->toBe('C1')->and(invoiceMeta($second)['product']['name'])->toBe('Delivery');
});

test('a quantity above one sets quantity and unit price, never amount or tax', function () {
    [$a, $x] = invoicePair('C1', 1500, 3, 500);
    [$line]  = invoiceWorld(['lines' => [['Delivery', 1500, null]], 'meta' => ['extended_service_rates' => ['lines' => [$a]]], 'quoteItems' => [$x]]);
    invoiceEnrich($line);
    $row = invoiceRow($line);

    expect([$row['quantity'], $row['unit_price'], $row['amount']])->toBe([3, 500, 1500])->and(invoiceMeta($line)['billing_code'])->toBe('C1');
});

test('a quantity that does not multiply to the amount, or is below one, leaves meta only', function (int $quantity, int $unit) {
    [$a, $x] = invoicePair('C1', 1500, $quantity, $unit);
    [$line]  = invoiceWorld(['lines' => [['Delivery', 1500, null]], 'meta' => ['extended_service_rates' => ['lines' => [$a]]], 'quoteItems' => [$x]]);
    invoiceEnrich($line);
    $row = invoiceRow($line);

    expect([$row['quantity'], $row['unit_price'], $row['amount']])->toBe([1, 1500, 1500])->and(invoiceMeta($line)['billing_code'])->toBe('C1');
})->with([[3, 499], [0, 1500], [-3, -500]]);

test('a line someone else changed is not overwritten, only its meta', function (string $column, int $value) {
    [$a, $x] = invoicePair('C1', 1500, 3, 500);
    [$line]  = invoiceWorld(['lines' => [['Delivery', 1500, null]], 'meta' => ['extended_service_rates' => ['lines' => [$a]]], 'quoteItems' => [$x]]);
    Capsule::table('ledger_invoice_items')->where('uuid', $line)->update([$column => $value]);
    invoiceEnrich($line);
    $row = invoiceRow($line);

    expect($row[$column])->toBe($value)->and($row['quantity'] === 3)->toBeFalse()->and(invoiceMeta($line)['billing_code'])->toBe('C1');
})->with([['quantity', 2], ['unit_price', 1400]]);

test('a line with no matching quote item is left untouched', function () {
    [$a, $x] = invoicePair('C1', 1500, 3, 500);
    [$line]  = invoiceWorld(['lines' => [['Delivery', 1400, null]], 'meta' => ['extended_service_rates' => ['lines' => [$a]]], 'quoteItems' => [$x]]);
    $before  = invoiceRow($line);
    invoiceEnrich($line);

    expect(invoiceRow($line))->toBe($before);
});
