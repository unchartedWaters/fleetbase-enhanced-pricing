<?php

namespace Fleetbase\ExtendedServiceRates\Models;

/**
 * How an order was priced: priced (with the quote bought for it), failed (with the problem) or
 * skipped (with the reason in problem_key). One row per order.
 *
 * @property string                    $order_uuid
 * @property string                    $status
 * @property string|null               $quote_uuid
 * @property string|null               $problem_key
 * @property array<string, mixed>|null $problem_params
 * @property array<string, mixed>|null $source
 * @property string|null               $profile_key
 * @property int|null                  $profile_version
 */
final class OrderPricing extends PricingModel
{
    public const PRICED = 'priced';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    protected $table = 'extended_service_rates_order_pricings';

    protected $fillable = [
        'company_uuid',
        'order_uuid',
        'status',
        'quote_uuid',
        'problem_key',
        'problem_params',
        'source',
        'profile_key',
        'profile_version',
    ];

    /** @var array<string, string> */
    protected $casts = ['problem_params' => 'array', 'source' => 'array', 'profile_version' => 'integer'];
}
