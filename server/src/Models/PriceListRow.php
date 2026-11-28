<?php

namespace Fleetbase\EnhancedPricing\Models;

/**
 * A row of one of the profile's price tables, on a price list. row_key is the SHA-256 of the key columns'
 * values as a JSON array, kept in key_values; it is set when the row is first saved and never
 * recomputed. The store checks the values; this model checks only the price list's company.
 *
 * @property string                          $price_list_uuid
 * @property string                          $table_key
 * @property string                          $row_key
 * @property list<mixed>|null                $key_values
 * @property array<mixed>|null               $values
 * @property int|null                        $checked_version
 * @property list<array<string, mixed>>|null $problems
 * @property array<mixed>|null               $meta
 */
final class PriceListRow extends PricingModel
{
    protected const PARENTS = ['price_list_uuid' => PriceList::class];

    protected const FIXED = ['price_list_uuid', 'table_key', 'row_key', 'key_values'];

    protected $table = 'enhanced_pricing_price_list_rows';

    protected $fillable = [
        'company_uuid',
        'price_list_uuid',
        'table_key',
        'row_key',
        'key_values',
        'values',
        'checked_version',
        'problems',
        'meta',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'key_values'      => 'array',
        'values'          => 'array',
        'checked_version' => 'integer',
        'problems'        => 'array',
        'meta'            => 'array',
    ];
}
