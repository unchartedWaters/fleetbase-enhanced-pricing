<?php

use Fleetbase\ExtendedServiceRates\Admin\Settings;
use Fleetbase\ExtendedServiceRates\Models\Settings as Stored;
use Fleetbase\ExtendedServiceRates\Tests\Support\Database;
use Fleetbase\ExtendedServiceRates\Tests\Support\Stores;

// The admin page's company settings: the default profile and whether orders are priced.

beforeEach(function () {
    Database::fresh();
    Database::seed();
});

function adminSettings(string $company = 'a'): Settings
{
    return new Settings(Database::company($company));
}

test('a company with no settings has no default, orders off, and its profiles to pick from', function () {
    Stores::profile('a');
    Stores::profile('b', null, 'other');

    expect(adminSettings()->show())->toBe([
        'default_profile'       => null,
        'order_pricing_enabled' => false,
        'profiles'              => [['key' => 'main', 'name' => 'Main']],
    ]);
});

test('saving sets the default, then enables pricing, and keeps what is not sent', function () {
    Stores::profile('a');

    $first  = adminSettings()->save(['default_profile' => 'main']);
    $second = adminSettings()->save(['order_pricing_enabled' => true]);

    expect($first['default_profile'])->toBe('main')->and($first['order_pricing_enabled'])->toBeFalse()
        ->and($second)->toMatchArray(['default_profile' => 'main', 'order_pricing_enabled' => true])
        ->and(Stored::ofCompany(Database::company('a'))->count())->toBe(1);
});

test('the default must be one of the company\'s profiles', function () {
    Stores::profile('b');

    foreach (['main', 5] as $key) {
        $refusal = adminRefusal(fn () => adminSettings()->save(['default_profile' => $key]));
        expect($refusal['status'])->toBe(422)->and($refusal['problems'][0]['path'])->toBe('default_profile');
    }
});

test('pricing orders needs a default profile, now and later', function () {
    Stores::profile('a');

    $now = adminRefusal(fn () => adminSettings()->save(['order_pricing_enabled' => true]));
    adminSettings()->save(['default_profile' => 'main', 'order_pricing_enabled' => true]);
    $later = adminRefusal(fn () => adminSettings()->save(['default_profile' => null]));
    $bad   = adminRefusal(fn () => adminSettings()->save(['order_pricing_enabled' => 'yes']));

    expect($now['problems'][0]['key'])->toBe('extended-service-rates.admin.order-pricing-needs-default')
        ->and($later['problems'][0]['key'])->toBe('extended-service-rates.admin.order-pricing-needs-default')
        ->and($bad['problems'][0]['path'])->toBe('order_pricing_enabled')
        ->and(adminSettings()->show()['default_profile'])->toBe('main');
});

test('the default can be cleared while pricing is off', function () {
    Stores::profile('a');
    adminSettings()->save(['default_profile' => 'main']);

    expect(adminSettings()->save(['default_profile' => null])['default_profile'])->toBeNull();
});
