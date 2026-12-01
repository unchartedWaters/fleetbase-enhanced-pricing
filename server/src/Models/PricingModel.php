<?php

namespace Fleetbase\ExtendedServiceRates\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;

/**
 * A row of one of the extension's tables: a plain Eloquent model with a uuid key, on the Fleetbase
 * connection, with no soft deletes, so a removed row never blocks its unique key. Every table has
 * company_uuid, and each parent a row points at must belong to the same company.
 *
 * @property string      $uuid
 * @property string      $company_uuid
 * @property string|null $created_at
 * @property string|null $updated_at
 */
abstract class PricingModel extends Model
{
    /**
     * The columns that point at a parent, and the parent's class.
     *
     * @var array<string, class-string<PricingModel>>
     */
    protected const PARENTS = [];

    /**
     * Parent columns that may be NULL (no parent); a value in them must still be the company's.
     *
     * @var list<string>
     */
    protected const NULLABLE_PARENTS = [];

    /**
     * Columns that never change once saved, besides company_uuid, which no record changes.
     *
     * @var list<string>
     */
    protected const FIXED = [];

    protected $primaryKey = 'uuid';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @return string|null
     */
    public function getConnectionName()
    {
        $connection = $this->connection ?: Config::get('fleetbase.connection.db', 'mysql');

        return is_string($connection) ? $connection : null;
    }

    /**
     * Every read of company data starts here.
     *
     * @return Builder<static>
     */
    public static function ofCompany(string $company): Builder
    {
        return static::query()->where('company_uuid', $company);
    }

    /**
     * The rows a query of this model finds, typed.
     *
     * @param Builder<static> $query
     *
     * @return list<static>
     */
    public static function listOf(Builder $query): array
    {
        return array_values($query->get()->all());
    }

    /**
     * The first row a query of this model finds, typed.
     *
     * @param Builder<static> $query
     */
    public static function firstOf(Builder $query): ?static
    {
        return $query->first();
    }

    /**
     * Saves a new row.
     *
     * @param array<string, mixed> $attributes
     */
    public static function createWith(array $attributes): static
    {
        return static::query()->create($attributes);
    }

    protected static function booted(): void
    {
        static::creating(static function (PricingModel $model): void {
            if (blank($model->getAttribute('uuid'))) {
                $model->setAttribute('uuid', (string) Str::uuid());
            }
        });
        // No record moves company. Then a parent in another company is reported, even on a column
        // that can't change, before any other change to a fixed column.
        static::saving(static function (PricingModel $model): void {
            if ($model->exists && $model->isDirty('company_uuid')) {
                throw new ImmutableRecord($model::class);
            }
            $model->checkParents();
            if ($model->exists && $model::FIXED !== [] && $model->isDirty($model::FIXED)) {
                throw new ImmutableRecord($model::class);
            }
        });
    }

    /**
     * @throws CrossCompanyReference
     */
    protected function checkParents(): void
    {
        $company = $this->getAttribute('company_uuid');
        foreach (static::PARENTS as $column => $class) {
            if ($this->exists && $this->isDirty([$column, 'company_uuid']) === false) {
                continue;
            }
            $parent = $this->getAttribute($column);
            if ($parent === null && in_array($column, static::NULLABLE_PARENTS, true)) {
                continue;
            }
            $found  = is_string($company) && is_string($parent)
                && $class::ofCompany($company)->whereKey($parent)->exists();
            if ($found === false) {
                throw new CrossCompanyReference(static::class, $column);
            }
        }
    }
}
