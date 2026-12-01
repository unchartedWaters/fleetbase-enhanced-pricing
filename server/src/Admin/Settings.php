<?php

namespace Fleetbase\ExtendedServiceRates\Admin;

use Fleetbase\ExtendedServiceRates\Models\Profile;
use Fleetbase\ExtendedServiceRates\Models\Settings as StoredSettings;

/**
 * The company's pricing settings as the admin page reads and saves them: the default profile, and
 * whether orders are priced. Pricing orders needs a default profile to fall back on.
 */
final class Settings
{
    public function __construct(private readonly string $company)
    {
    }

    /**
     * @return array{default_profile: string|null, order_pricing_enabled: bool, profiles: list<array{key: string, name: string}>}
     */
    public function show(): array
    {
        $query = Profile::ofCompany($this->company);
        $query->getQuery()->orderBy('name')->orderBy('key');
        $profiles = Profile::listOf($query);
        $default  = StoredSettings::defaultProfile($this->company);

        return [
            'default_profile'       => $default?->key,
            'order_pricing_enabled' => StoredSettings::of($this->company)?->order_pricing_enabled ?? false,
            'profiles'              => array_map(
                static fn (Profile $profile): array => ['key' => $profile->key, 'name' => $profile->name],
                $profiles,
            ),
        ];
    }

    /**
     * Saves what $input names (default_profile: a key or null; order_pricing_enabled: a boolean) and
     * keeps the rest.
     *
     * @param array<string, mixed> $input
     *
     * @return array{default_profile: string|null, order_pricing_enabled: bool, profiles: list<array{key: string, name: string}>}
     */
    public function save(array $input): array
    {
        $row     = StoredSettings::of($this->company);
        $default = $row?->default_profile_uuid;
        $enabled = $row?->order_pricing_enabled ?? false;
        if (array_key_exists('default_profile', $input)) {
            $key = $input['default_profile'];
            if ($key === null) {
                $default = null;
            } elseif (is_string($key)) {
                $default = (Profile::firstOf(Profile::ofCompany($this->company)->where('key', $key))
                    ?? throw AdminRefused::invalid('default-profile-unknown', [], 'default_profile'))->uuid;
            } else {
                throw AdminRefused::invalid('field-invalid', [], 'default_profile');
            }
        }
        if (array_key_exists('order_pricing_enabled', $input)) {
            $enabled = is_bool($input['order_pricing_enabled'])
                ? $input['order_pricing_enabled']
                : throw AdminRefused::invalid('field-invalid', [], 'order_pricing_enabled');
        }
        if ($enabled && $default === null) {
            throw AdminRefused::invalid('order-pricing-needs-default', [], 'order_pricing_enabled');
        }
        $values = ['default_profile_uuid' => $default, 'order_pricing_enabled' => $enabled];
        $row === null
            ? StoredSettings::createWith(['company_uuid' => $this->company] + $values)
            : $row->fill($values)->save();

        return $this->show();
    }
}
