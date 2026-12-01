<?php

namespace Fleetbase\ExtendedServiceRates\Models;

/**
 * A company's pricing settings: its default profile, and whether orders are priced.
 *
 * @property string|null $default_profile_uuid
 * @property bool        $order_pricing_enabled
 */
final class Settings extends PricingModel
{
    protected const PARENTS = ['default_profile_uuid' => Profile::class];

    protected const NULLABLE_PARENTS = ['default_profile_uuid'];

    protected $table = 'extended_service_rates_settings';

    protected $fillable = ['company_uuid', 'default_profile_uuid', 'order_pricing_enabled'];

    /** @var array<string, string> */
    protected $casts = ['order_pricing_enabled' => 'boolean'];

    public static function of(string $company): ?self
    {
        return self::firstOf(self::ofCompany($company));
    }

    /** The company's default profile; null when none is set. */
    public static function defaultProfile(string $company): ?Profile
    {
        $uuid = self::of($company)?->default_profile_uuid;

        return $uuid === null ? null : Profile::firstOf(Profile::ofCompany($company)->whereKey($uuid));
    }
}
