<?php

namespace Fleetbase\EnhancedPricing\Admin;

use Fleetbase\EnhancedPricing\Models\Customer;
use Fleetbase\EnhancedPricing\Models\PriceList;
use Fleetbase\EnhancedPricing\Models\PriceListRow;
use Fleetbase\EnhancedPricing\Models\Profile;
use Fleetbase\EnhancedPricing\Store\PriceListStore;
use Fleetbase\EnhancedPricing\Store\StoreContext;
use Fleetbase\EnhancedPricing\Store\StoreRefused;
use Illuminate\Database\Eloquent\Builder;

/**
 * The admin page's customers of a profile, and one customer's overrides next to the global values,
 * its stale marks, and its price lists and rows. The page shows overrides read-only and edits a price list's rows
 * through PriceListGrid. A loader saves a customer's profile and overrides here, then its price lists' rows
 * through PriceListGrid (plan, Console changes in the order form).
 */
final class Customers
{
    public const PER_PAGE = 50;

    private readonly StoreContext $context;

    private readonly Names $names;

    /**
     * @param (callable(): \DateTimeImmutable)|null $clock
     */
    public function __construct(private readonly string $company, ?callable $clock = null)
    {
        $this->context = new StoreContext($company, $clock);
        $this->names   = new Names($company);
    }

    /**
     * One page of the profile's customers. $query keeps those whose name contains it (any case),
     * $stale only those with problems, and $sort is "name" or "-name". total counts the customers
     * kept. A page past the last is the last.
     *
     * @return array{customers: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function list(
        string $profileKey,
        int $page = 1,
        int $perPage = self::PER_PAGE,
        string $query = '',
        bool $stale = false,
        string $sort = 'name',
    ): array {
        $profile = Profile::firstOf(Profile::ofCompany($this->company)->where('key', $profileKey))
            ?? throw AdminRefused::notFound();
        $perPage = max(1, min(self::PER_PAGE, $perPage));
        $found   = Customer::ofCompany($this->company)->where('profile_uuid', $profile->uuid);
        if ($stale) {
            $found->whereNotNull('problems');
        }
        [$order, $names] = $this->ordered($found, trim($query), $sort === '-name');
        $total           = count($order);
        $page            = max(1, min($page, intdiv($total + $perPage - 1, $perPage)));
        $pageUuids       = array_slice(array_keys($order), ($page - 1) * $perPage, $perPage);
        $customers       = Customer::listOf(Customer::ofCompany($this->company)->whereKey($pageUuids));
        $position        = array_flip($pageUuids);
        usort(
            $customers,
            static fn (Customer $left, Customer $right): int => $position[$left->uuid] <=> $position[$right->uuid],
        );
        $priceListQuery = PriceList::ofCompany($this->company);
        $priceListQuery->getQuery()->whereIn('pricing_customer_uuid', $pageUuids);
        $priceLists     = Counts::by($priceListQuery, 'pricing_customer_uuid');

        return [
            'customers' => array_map(fn (Customer $customer): array => [
                'uuid'                  => $customer->uuid,
                'customer_uuid'         => $customer->customer_uuid,
                'name'                  => $names[$customer->customer_uuid] ?? '',
                'overrides'             => count($customer->overrides ?? []),
                'price_lists'           => $priceLists[$customer->uuid] ?? 0,
                'checked_version'       => $customer->checked_version,
                'problems'              => $customer->problems,
            ], $customers),
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
        ];
    }

    /**
     * The customers' uuids in name order, each with a sort key, and the names of their contacts.
     * The name lives in Fleet-Ops' table, so all of the profile's customers (uuids only) are read,
     * named, filtered and sorted before one page is loaded.
     *
     * @param Builder<Customer> $found
     *
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private function ordered(Builder $found, string $contains, bool $descending): array
    {
        $uuids = [];
        foreach ($found->getQuery()->get(['uuid', 'customer_uuid']) as $row) {
            if (is_string($row->uuid ?? null) && is_string($row->customer_uuid ?? null)) {
                $uuids[$row->uuid] = $row->customer_uuid;
            }
        }
        $names = $this->names->customers(array_values($uuids));
        $order = [];
        foreach ($uuids as $uuid => $contact) {
            $name = $names[$contact] ?? '';
            if ($contains === '' || mb_stripos($name, $contains) !== false) {
                $order[$uuid] = mb_strtolower($name) . "\0" . $uuid;
            }
        }
        $descending ? arsort($order) : asort($order);

        return [$order, $names];
    }

    /**
     * Puts a Fleet-Ops customer (a contact of type customer, of this company) on a profile, or
     * updates its overrides: null keeps the stored ones, [] clears them. A money or percent
     * override ten or more times away from the global value is refused as a likely unit slip,
     * unless $acceptLargeChange.
     *
     * @param array<string, mixed>|null $overrides
     *
     * @return array<string, mixed> the customer, as show() returns it
     */
    public function save(string $customerUuid, string $profileKey, ?array $overrides, bool $acceptLargeChange = false): array
    {
        $profile = Profile::firstOf(Profile::ofCompany($this->company)->where('key', $profileKey))
            ?? throw AdminRefused::notFound();
        try {
            $customer = (new PriceListStore($this->context))->saveCustomer(
                $customerUuid,
                $profile,
                $overrides,
                null,
                $acceptLargeChange,
            );
        } catch (StoreRefused $refused) {
            throw AdminRefused::fromStore($refused);
        }

        return $this->show($customer->uuid);
    }

    /**
     * @return array<string, mixed>
     */
    public function show(string $uuid): array
    {
        $customer = Customer::firstOf(Customer::ofCompany($this->company)->whereKey($uuid))
            ?? throw AdminRefused::notFound();
        $profile  = $customer->profile() ?? throw AdminRefused::notFound();
        $state    = new ProfileState($this->context, $profile);
        $paths    = array_map(
            static fn (int|string $path): string => (string) $path,
            array_keys($customer->overrides ?? []),
        );
        sort($paths);

        return [
            'uuid'            => $customer->uuid,
            'customer_uuid'   => $customer->customer_uuid,
            'name'            => $this->names->customers([$customer->customer_uuid])[$customer->customer_uuid] ?? '',
            'profile'         => [
                'key'             => $profile->key,
                'name'            => $profile->name,
                'currency'        => $profile->currency,
                'current_version' => $profile->current_version,
                'columns'         => self::columns($state->normalized),
                'tables'          => self::tables($state->normalized),
            ],
            'checked_version' => $customer->checked_version,
            'problems'        => $customer->problems,
            'overrides'       => array_map(static fn (string $path): array => [
                'path'    => $path,
                'value'   => ($customer->overrides ?? [])[$path] ?? null,
                'default' => $state->globalValue($path),
                'change'  => $state->changeInEffect($path),
            ], $paths),
            'price_lists'           => $this->priceLists($customer),
        ];
    }

    /**
     * Each price table's column types, so the console shows money columns in the profile's
     * currency.
     *
     * @param array<string, mixed> $normalized
     *
     * @return array<string, array<string, string>>
     */
    private static function columns(array $normalized): array
    {
        $tables = [];
        foreach (is_array($normalized['price_tables'] ?? null) ? $normalized['price_tables'] : [] as $table) {
            if (is_array($table) === false || is_string($table['key'] ?? null) === false) {
                continue;
            }
            $columns = [];
            foreach (is_array($table['columns'] ?? null) ? $table['columns'] : [] as $column) {
                if (is_array($column) && is_string($column['key'] ?? null) && is_string($column['type'] ?? null)) {
                    $columns[$column['key']] = $column['type'];
                }
            }
            $tables[$table['key']] = $columns;
        }

        return $tables;
    }

    /**
     * Each price table's layout, for the grid: its columns in order and its row key.
     *
     * @param array<string, mixed> $normalized
     *
     * @return list<array<string, mixed>>
     */
    private static function tables(array $normalized): array
    {
        $tables = [];
        foreach (is_array($normalized['price_tables'] ?? null) ? $normalized['price_tables'] : [] as $table) {
            if (is_array($table) === false || is_string($table['key'] ?? null) === false) {
                continue;
            }
            $columns = [];
            foreach (is_array($table['columns'] ?? null) ? $table['columns'] : [] as $column) {
                if (is_array($column) && is_string($column['key'] ?? null) && is_string($column['type'] ?? null)) {
                    $columns[] = [
                        'key'      => $column['key'],
                        'name'     => is_string($column['name'] ?? null) ? $column['name'] : null,
                        'type'     => $column['type'],
                        'required' => ($column['required'] ?? false) === true,
                    ];
                }
            }
            $tables[] = ['key' => $table['key'], 'columns' => $columns, 'row_key' => array_values(array_filter(is_array($table['row_key'] ?? null) ? $table['row_key'] : [], 'is_string'))];
        }

        return $tables;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function priceLists(Customer $customer): array
    {
        $query = PriceList::ofCompany($this->company)->where('pricing_customer_uuid', $customer->uuid);
        $query->getQuery()->orderBy('label');
        $priceLists     = PriceList::listOf($query);
        $rows           = [];
        $query          = PriceListRow::ofCompany($this->company);
        $priceListUuids = array_map(static fn (PriceList $priceList): string => $priceList->uuid, $priceLists);
        $query->getQuery()->whereIn('price_list_uuid', $priceListUuids);
        foreach (PriceListRow::listOf($query) as $row) {
            $rows[$row->price_list_uuid][] = $row;
        }

        return array_map(static function (PriceList $priceList) use ($rows): array {
            $own    = $rows[$priceList->uuid] ?? [];
            $tokens = [];
            foreach ($own as $row) {
                $tokens[$row->table_key][] = $row;
            }
            usort($own, static fn (PriceListRow $left, PriceListRow $right): int => [
                $left->table_key,
                json_encode($left->key_values),
            ] <=> [$right->table_key, json_encode($right->key_values)]);

            return [
                'uuid'   => $priceList->uuid,
                'label'  => $priceList->label,
                // What a grid sends back with a replace, so it can't delete rows it never saw.
                'tokens' => array_map(PriceListGrid::token(...), $tokens),
                'rows'   => array_map(static fn (PriceListRow $row): array => [
                    'uuid'            => $row->uuid,
                    'table_key'       => $row->table_key,
                    'key_values'      => $row->key_values,
                    'values'          => $row->values,
                    'checked_version' => $row->checked_version,
                    'problems'        => $row->problems,
                ], $own),
            ];
        }, $priceLists);
    }
}
