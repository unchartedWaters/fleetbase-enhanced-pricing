<?php

use Fleetbase\ExtendedServiceRates\Pricing\EntityInput;
use Fleetbase\ExtendedServiceRates\Pricing\PricingEngine;
use Fleetbase\ExtendedServiceRates\Pricing\PricingRequest;
use Fleetbase\ExtendedServiceRates\Profile\ProfileValidator;
use Fleetbase\ExtendedServiceRates\Tests\Support\Docs;
use Fleetbase\ExtendedServiceRates\Tests\Support\Profiles;

test('the pricing engine example prices as the guide shows', function () {
    $request = new PricingRequest(
        profile: Profiles::example(),
        serviceRate: 'distance',
        pickupAt: new DateTimeImmutable('2027-03-03T15:00:00Z'),
        timezone: 'America/Toronto',
        entities: [new EntityInput(weight: 42, weightUnit: 'kg')],
        distanceMeters: 7000,
    );

    expect((new PricingEngine())->price($request)->toArray())
        ->toBe(Docs::jsonAfter('docs/pricing-engine.md', 'example-quote'));
});

test('the example profile the docs link to has no problems', function () {
    $profile = json_decode(Docs::text('server/tests/Fixtures/example-profile.json'), true);

    expect((new ProfileValidator())->check($profile))->toBe([]);
});

test('every JSON block in the docs parses', function (string $file) {
    $broken = array_filter(Docs::jsonBlocks($file), static fn (string $block): bool => Docs::parses($block) === false);

    expect($broken)->toBe([]);
})->with(Docs::FILES);

test('every relative link in the docs points at a file', function (string $file) {
    $missing = array_filter(
        Docs::relativeLinks($file),
        static fn (string $link): bool => file_exists(dirname(Docs::path($file)) . '/' . $link) === false,
    );

    expect(array_values($missing))->toBe([]);
})->with(Docs::FILES);

test('no user-facing text uses the old product names', function () {
    $texts = array_merge(
        [Docs::text('translations/en-us.yaml'), Docs::text('addon/extension.js'), Docs::text('extension.json')],
        array_map([Docs::class, 'text'], Docs::FILES),
    );

    foreach ($texts as $text) {
        expect($text)->not->toMatch('/Enhanced (Pricing|Rates)/i');
    }
});

test('the console menu is titled Extended Service Rates', function () {
    $menu = Docs::text('addon/extension.js');

    expect($menu)->toMatch("/\\n\\s+title: 'Extended Service Rates',/")
        ->and($menu)->not->toMatch("/title: 'Pricing/");
});

test('the translations call the profile method a rate method, and keep Pricing out of the product name', function () {
    $yaml = Docs::text('translations/en-us.yaml');

    expect($yaml)->toMatch('/service_rate: "Rate method"/')
        ->and($yaml)->not->toMatch('/: "[^"]*[Pp]ricing profile/')
        ->and($yaml)->not->toMatch('/title: "Pricing"/');
});

test('the overview explains how it fits with Service Rates', function () {
    expect(Docs::text('docs/overview.md'))->toContain('## How it fits with Service Rates');
});
