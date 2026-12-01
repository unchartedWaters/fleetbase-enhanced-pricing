<?php

namespace Fleetbase\ExtendedServiceRates\Models;

/**
 * A row of one of the profile's rate structures, on a rate list. row_key is the SHA-256 of the key columns'
 * values as a JSON array, kept in key_values; it is set when the row is first saved and never
 * recomputed. The store checks the values; this model checks only the rate list's company.
 *
 * @property string                          $rate_list_uuid
 * @property string                          $table_key
 * @property string                          $row_key
 * @property list<mixed>|null                $key_values
 * @property array<mixed>|null               $values
 * @property int|null                        $checked_version
 * @property list<array<string, mixed>>|null $problems
 * @property array<mixed>|null               $meta
 */
final class RateListRow extends PricingModel
{
    protected const PARENTS = ['rate_list_uuid' => RateList::class];

    protected const FIXED = ['rate_list_uuid', 'table_key', 'row_key', 'key_values'];

    protected $table = 'extended_service_rates_rate_list_rows';

    protected $fillable = [
        'company_uuid',
        'rate_list_uuid',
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
