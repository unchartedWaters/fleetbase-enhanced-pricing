<?php

use Fleetbase\EnhancedPricing\Auth\Schemas\EnhancedPricing;
use Fleetbase\EnhancedPricing\Support\Authorizer;

// Fleetbase checks permissions only for resource controllers, so every console controller asks
// the authorizer itself. Portal users are refused on every console route; administrators pass.

// The four permissions, spelled as Fleetbase's three-word "service action resource":
// the console's abilities read only three words, and schema policies refuse other names.
test('the permission schema makes the four permissions', function () {
    $schema = new EnhancedPricing();

    expect($schema->name)->toBe('enhanced-pricing')
        ->and($schema->permissions)->toBe(['manage pricing-profile', 'manage rate-list', 'manage manual-charge'])
        ->and($schema->resources)->toBe([])
        ->and($schema->guards)->toBe(['sanctum']);
    foreach ($schema->policies as $policy) {
        foreach ($policy['permissions'] as $permission) {
            expect(count(explode(' ', "enhanced-pricing $permission")))->toBe(3);
        }
    }
    expect(array_column($schema->policies, 'name'))->toBe(['EnhancedPricingManager', 'EnhancedPricingRateLists']);
});

test('the authorizer decides by user type and held permissions', function (
    ?string $type,
    array $held,
    array $needed,
    bool $allowed,
) {
    expect(Authorizer::allows($type, $held, $needed))->toBe($allowed);
})->with([
    'no user'                         => [null, [], [Authorizer::SEE], false],
    'a portal user, even with rights' => ['customer', ['enhanced-pricing *'], [Authorizer::SEE], false],
    'an administrator'                => ['admin', [], [Authorizer::PROFILES], true],
    'a user with nothing'             => ['user', [], [Authorizer::SEE], false],
    'see extension to see'            => ['user', ['enhanced-pricing see extension'], [Authorizer::SEE], true],
    'see extension is not manage'     => ['user', ['enhanced-pricing see extension'], [Authorizer::PROFILES], false],
    'the wildcard'                    => ['user', ['enhanced-pricing *'], [Authorizer::PROFILES], true],
    'one of the needed'               => [
        'user',
        ['enhanced-pricing manage rate-list'],
        [Authorizer::PROFILES, Authorizer::RATE_LISTS],
        true,
    ],
    'a manage permission implies see' => ['user', ['enhanced-pricing manage rate-list'], [Authorizer::SEE], true],
    'manual charges is not profiles'  => [
        'user',
        ['enhanced-pricing manage manual-charge'],
        [Authorizer::PROFILES],
        false,
    ],
    'manual charges cannot read customers' => [
        'user',
        ['enhanced-pricing manage manual-charge'],
        [Authorizer::PROFILES, Authorizer::RATE_LISTS],
        false,
    ],
    'charges with nothing'              => ['user', [], [Authorizer::CHARGES], false],
    'charges with see extension only'   => ['user', ['enhanced-pricing see extension'], [Authorizer::CHARGES], false],
    'charges with profiles only'        => ['user', ['enhanced-pricing manage pricing-profile'], [Authorizer::CHARGES], false],
    'charges with rate lists only'      => ['user', ['enhanced-pricing manage rate-list'], [Authorizer::CHARGES], false],
    'charges with manage manual-charge' => ['user', ['enhanced-pricing manage manual-charge'], [Authorizer::CHARGES], true],
    'charges with the wildcard'         => ['user', ['enhanced-pricing *'], [Authorizer::CHARGES], true],
    'charges for an administrator'      => ['admin', [], [Authorizer::CHARGES], true],
    'charges for a customer'            => ['customer', ['enhanced-pricing manage manual-charge'], [Authorizer::CHARGES], false],
    'reading charges with profiles'     => ['user', ['enhanced-pricing manage pricing-profile'], [Authorizer::CHARGES, Authorizer::PROFILES, Authorizer::RATE_LISTS], true],
    'reading charges with rate lists'   => ['user', ['enhanced-pricing manage rate-list'], [Authorizer::CHARGES, Authorizer::PROFILES, Authorizer::RATE_LISTS], true],
    'reading charges with see only'     => ['user', ['enhanced-pricing see extension'], [Authorizer::CHARGES, Authorizer::PROFILES, Authorizer::RATE_LISTS], false],
    'reading charges with nothing'      => ['user', [], [Authorizer::CHARGES, Authorizer::PROFILES, Authorizer::RATE_LISTS], false],
    'reading charges for a customer'    => ['customer', ['enhanced-pricing manage rate-list'], [Authorizer::CHARGES, Authorizer::PROFILES, Authorizer::RATE_LISTS], false],
    'another extension\'s wildcard'     => ['user', ['fleet-ops *'], [Authorizer::SEE], false],
    'a driver'                          => ['driver', ['enhanced-pricing *'], [Authorizer::SEE], false],
    'a contact'                         => ['contact', ['enhanced-pricing *'], [Authorizer::SEE], false],
    'nothing needed is still refused'   => ['user', ['enhanced-pricing *'], [], false],
]);
