<?php

namespace Fleetbase\ExtendedServiceRates\Auth\Schemas;

/**
 * The extension's permissions, made by `php artisan fleetbase:create-permissions`: "see extension"
 * and the three below, each prefixed with the schema name. Fleetbase permissions
 * are three words, "service action resource", so each resource is one hyphenated word.
 */
class ExtendedServiceRates
{
    public string $name = 'extended-service-rates';

    public string $policyName = 'ExtendedServiceRates';

    /** @var list<string> */
    public array $guards = ['sanctum'];

    /**
     * "manage pricing-profile": the profile editor and dated changes. "manage rate-list":
     * customers, overrides, rate lists and rows. "manage manual-charge": charges on orders.
     *
     * @var list<string>
     */
    public array $permissions = ['manage pricing-profile', 'manage rate-list', 'manage manual-charge'];

    /** @var list<array<string, mixed>> */
    public array $resources = [];

    /** @var list<array{name: string, description: string, permissions: list<string>}> */
    public array $policies = [
        [
            'name'        => 'ExtendedServiceRatesManager',
            'description' => 'Manage pricing profiles, rate lists and manual charges.',
            'permissions' => ['see extension', 'manage pricing-profile', 'manage rate-list', 'manage manual-charge'],
        ],
        [
            'name'        => 'ExtendedServiceRatesRateLists',
            'description' => 'See pricing profiles and manage customers\' rate lists.',
            'permissions' => ['see extension', 'manage rate-list'],
        ],
    ];
}
