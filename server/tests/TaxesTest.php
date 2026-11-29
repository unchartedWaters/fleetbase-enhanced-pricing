<?php

use Fleetbase\EnhancedPricing\Profile\ProfileValidator;
use Fleetbase\EnhancedPricing\Tests\Support\Orders;
use Fleetbase\EnhancedPricing\Tests\Support\Profiles;

// Taxes are percentage subtotal fees, one per tax, each with its own name, code and rate. The
// engine has no tax setting, so this holds every rule a tax relies on. Every fee and subtotal fee
// of the example profile starts turned off; an order of one 5 kg entity is a $27.00 tiered line.

beforeEach(function () {
    $profile = Profiles::example();
    foreach ([0, 1, 2] as $index) {
        $profile = Profiles::set($profile, "subtotal_fees.$index.enabled", false);
        $profile = Profiles::set($profile, "fees.$index.enabled", false);
    }
    $profile['products'][] = ['code' => 'GST', 'name' => 'GST'];
    $profile['products'][] = ['code' => 'STATE_TAX', 'name' => 'State sales tax'];

    $tax = static fn (string $key, string $name, string $product, int $rate, array $on): array => [
        'key'             => $key,
        'name'            => $name,
        'product'         => $product,
        'applies_to'      => $on,
        'requires'        => [],
        'skipped_for'     => [],
        'mode'            => 'percentage',
        'percentage'      => $rate,
        'amount'          => null,
        'charge'          => 'per_order',
        'if_missing'      => 'stop',
        'minimum'         => null,
        'maximum'         => null,
        'effective_from'  => null,
        'effective_until' => null,
        'enabled'         => true,
    ];

    // GST 5% and a state tax of 7%, both on the tiered line. The state tax is listed after GST.
    $this->profile = $profile;
    $this->taxes   = static fn (array $stateOn): array => Profiles::set(
        Profiles::set($profile, 'subtotal_fees.3', $tax('gst', 'GST', 'GST', 500, ['TIERED'])),
        'subtotal_fees.4',
        $tax('state', 'State sales tax', 'STATE_TAX', 700, $stateOn),
    );
});

test('the profile with two taxes has no problems', function () {
    expect((new ProfileValidator())->check(($this->taxes)(['TIERED'])))->toBe([]);
});

test('two taxes on the same lines are each a line of their own, rounded on their own', function () {
    $quote = Orders::price(['profile' => ($this->taxes)(['TIERED'])]);

    // 5% of $27.00 is $1.35 and 7% is $1.89.
    expect(array_slice(Orders::lines($quote), 1))->toBe([
        ['GST', 'GST (5% of 27.00)', 1, 135, 135],
        ['STATE_TAX', 'State sales tax (7% of 27.00)', 1, 189, 189],
    ])->and($quote->total())->toBe(2700 + 135 + 189);
});

test('a tax that lists an earlier tax is charged on it too', function () {
    $quote = Orders::price(['profile' => ($this->taxes)(['TIERED', 'GST'])]);

    // 7% of $28.35 is $1.9845, which rounds to $1.98.
    expect(array_slice(Orders::lines($quote), 2))->toBe([
        ['STATE_TAX', 'State sales tax (7% of 28.35)', 1, 198, 198],
    ]);
});

test('a customer override of a rate to 0 leaves that tax off the order', function () {
    $quote = Orders::price([
        'profile'   => ($this->taxes)(['TIERED']),
        'overrides' => ['subtotal_fees.gst.percentage' => 0],
    ]);

    expect(array_slice(Orders::lines($quote), 1))->toBe([
        ['STATE_TAX', 'State sales tax (7% of 27.00)', 1, 189, 189],
    ]);
});

test('a dated change of a rate takes effect on its date', function () {
    $changes = [['path' => 'subtotal_fees.gst.percentage', 'value' => 600, 'effective_from' => '2027-03-05']];
    $before  = Orders::price(['profile' => ($this->taxes)(['TIERED']), 'changes' => $changes]);
    $after   = Orders::price(['profile' => ($this->taxes)(['TIERED']), 'changes' => $changes, 'pickup' => Orders::SATURDAY]);

    expect(Orders::lines($before)[1])->toBe(['GST', 'GST (5% of 27.00)', 1, 135, 135])
        ->and(Orders::lines($after)[1])->toBe(['GST', 'GST (6% of 27.00)', 1, 162, 162]);
});

test('a tax is left off an order without the products it applies to', function () {
    $profile = ($this->taxes)(['TIERED']);
    $profile = Profiles::set($profile, 'subtotal_fees.3.applies_to', ['DISTANCE']);

    $quote = Orders::price(['profile' => $profile]);

    expect(array_column(Orders::lines($quote), 0))->toBe(['TIERED', 'STATE_TAX']);
});
