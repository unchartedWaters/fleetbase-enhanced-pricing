<?php

namespace Fleetbase\EnhancedPricing\Admin;

use Fleetbase\EnhancedPricing\Models\Customer;
use Fleetbase\EnhancedPricing\Models\PriceList;
use Fleetbase\EnhancedPricing\Models\PriceListRow;
use Fleetbase\EnhancedPricing\Models\Profile;
use Fleetbase\EnhancedPricing\Profile\Problem;
use Fleetbase\EnhancedPricing\Store\PricingStore;
use Fleetbase\EnhancedPricing\Store\RowCheck;
use Fleetbase\EnhancedPricing\Store\StoreContext;
use Fleetbase\EnhancedPricing\Store\StoreRefused;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The console's price table grid: one customer's rows of one price table, saved from the grid or a
 * file, and written out as a file. Rows are checked by the store, the same rules pricing uses, so
 * a refused save names the grid or file row at fault and writes nothing.
 *
 * A grid save replaces the table's rows, so it must come with the token of the rows it was loaded
 * with: a save from a grid another admin has since changed is refused (rows-changed), not allowed
 * to delete their rows.
 *
 * The token is checked inside the transaction, under the profile's row lock, which is taken before
 * any other read: two saves made together queue up, and the second sees the first's rows and is
 * refused. A file import with replace checks the token when one is sent; a loader sends none.
 */
final class PriceListGrid
{
    public const MAX_LABEL = 100;

    private readonly StoreContext $context;

    private readonly PricingStore $store;

    /**
     * @param (callable(): \DateTimeImmutable)|null $clock
     */
    public function __construct(private readonly string $company, ?callable $clock = null)
    {
        $this->context = new StoreContext($company, $clock);
        $this->store   = new PricingStore($company, $clock);
    }

    /**
     * A fingerprint of a table's rows on a price list: which rows there are, what each holds and when it
     * last changed. The values are part of it because updated_at has a resolution of one second.
     *
     * @param list<PriceListRow> $rows
     */
    public static function token(array $rows): string
    {
        $parts = array_map(
            static fn (PriceListRow $row): string => $row->uuid . '|' . $row->updated_at . '|' . json_encode($row->values),
            $rows,
        );
        sort($parts);

        return hash('sha256', implode("\n", $parts));
    }

    /**
     * @param list<array<mixed>> $rows
     *
     * @return array{rows: int, token: string}
     */
    public function save(string $customerUuid, string $label, string $tableKey, array $rows, bool $replace, ?string $token): array
    {
        return $this->apply($customerUuid, $label, $tableKey, $rows, $replace, $token, true, true);
    }

    /**
     * @return array{rows: int, token: string}
     */
    public function import(
        string $customerUuid,
        string $label,
        string $tableKey,
        string $filename,
        string $content,
        bool $replace,
        ?string $token = null,
    ): array {
        $bytes = base64_decode($content, true);
        if ($bytes === false) {
            throw AdminRefused::invalid('import-not-text');
        }
        [, $table, $currency] = $this->target($customerUuid, $tableKey);
        $rows                 = PriceListSheet::parse($filename, $bytes, $table, $currency);

        // A file replaces on request only, and never with nothing. It is checked against the grid's
        // token only when one is sent: a loader replaces without one.
        return $this->apply($customerUuid, $label, $tableKey, $rows, $replace, $token, $token !== null, false);
    }

    /**
     * @return array{filename: string, mime: string, content: string}
     */
    public function export(string $customerUuid, string $priceListUuid, string $tableKey, string $format): array
    {
        if (in_array($format, ['csv', 'xlsx'], true) === false) {
            throw AdminRefused::invalid('field-invalid', [], 'format');
        }
        [$customer, $table, $currency]      = $this->target($customerUuid, $tableKey);
        $priceList                          = PriceList::firstOf(
            PriceList::ofCompany($this->company)->whereKey($priceListUuid),
        );
        if ($priceList === null || $priceList->pricing_customer_uuid !== $customer->uuid) {
            throw AdminRefused::notFound();
        }
        $rows = $this->tableRows($priceList, $tableKey);
        usort($rows, static fn (PriceListRow $left, PriceListRow $right): int => json_encode($left->key_values) <=> json_encode($right->key_values));
        $file = PriceListSheet::render($format, $table, $currency, array_map(
            static fn (PriceListRow $row): array => $row->values ?? [],
            $rows,
        ));

        return [
            'filename' => preg_replace('/[^A-Za-z0-9._-]+/', '_', "$tableKey-{$priceList->label}") . ".$format",
            'mime'     => $file['mime'],
            'content'  => base64_encode($file['bytes']),
        ];
    }

    /**
     * @param list<array<mixed>> $rows
     *
     * @return array{rows: int, token: string}
     */
    private function apply(
        string $customerUuid,
        string $label,
        string $tableKey,
        array $rows,
        bool $replace,
        ?string $token,
        bool $checkToken,
        bool $allowEmpty,
    ): array {
        $label = trim($label);
        if ($label === '' || mb_strlen($label) > self::MAX_LABEL) {
            throw AdminRefused::invalid('field-invalid', [], 'price_list');
        }
        $profile        = $this->target($customerUuid, $tableKey)[3];
        [$send, $lines] = $this->normalize($rows);
        if ($replace && $send === [] && $allowEmpty === false) {
            throw AdminRefused::invalid('replace-empty');
        }

        try {
            return $this->context->transaction(function () use ($profile, $customerUuid, $label, $tableKey, $send, $replace, $token, $checkToken): array {
                // Lock ordering: the profile row is locked before this transaction reads anything.
                // Under InnoDB's REPEATABLE READ the first plain SELECT fixes the snapshot every
                // later plain read uses, so a lock taken after one would let this save read rows
                // another save has since replaced. The store's own lock on the same row (inside
                // saveRows) is then already held.
                $this->context->lock($profile);
                $customer      = $this->customer($customerUuid);
                $priceList     = PriceList::firstOf(
                    PriceList::ofCompany($this->company)->where('pricing_customer_uuid', $customer->uuid)->where('label', $label),
                ) ?? $this->store->savePriceList($customer, $label);
                if ($replace && $checkToken) {
                    $existing = $this->tableRows($priceList, $tableKey);
                    if ($existing !== [] && $token !== self::token($existing)) {
                        throw self::rowsChanged();
                    }
                }
                $this->store->saveRows($priceList, $tableKey, $send, $replace);

                return ['rows' => count($send), 'token' => self::token($this->tableRows($priceList, $tableKey))];
            });
        } catch (UniqueConstraintViolationException) {
            // A writer that bypassed the lock got the same row in first: the grid is out of date.
            throw self::rowsChanged();
        } catch (StoreRefused $refused) {
            throw AdminRefused::fromStore(new StoreRefused(array_map(static fn (Problem $problem): Problem => new Problem(preg_replace_callback('/^(\d+)(?=\.|$)/', static fn (array $m): string => (string) ($lines[(int) $m[1]] ?? $m[1]), $problem->path) ?? $problem->path, $problem->key, $problem->params), $refused->problems)));
        }
    }

    private static function rowsChanged(): AdminRefused
    {
        return new AdminRefused(409, ['refused' => 'rows-changed', 'problems' => [(new Problem('', 'enhanced-pricing.admin.rows-changed'))->toArray()]]);
    }

    /**
     * The rows to store: text trimmed, blank cells and blank rows dropped, and each row's line in
     * the grid or file, so a problem found at row n of what was sent names the line the person sees.
     *
     * @param list<array<mixed>> $rows
     *
     * @return array{0: list<array{values: array<mixed>}>, 1: list<int>}
     */
    private function normalize(array $rows): array
    {
        $send  = [];
        $lines = [];
        foreach ($rows as $index => $row) {
            if (is_array($row['values'] ?? null) === false) {
                throw AdminRefused::invalid('field-invalid', [], "$index.values");
            }
            $values = [];
            foreach ($row['values'] as $key => $value) {
                $value = is_string($value) ? trim($value) : $value;
                if ($value !== null && $value !== '') {
                    $values[(string) $key] = $value;
                }
            }
            if ($values !== []) {
                $send[]  = ['values' => $values];
                $lines[] = is_int($row['line'] ?? null) ? $row['line'] : $index + 1;
            }
        }

        return [$send, $lines];
    }

    private function customer(string $uuid): Customer
    {
        return Customer::firstOf(Customer::ofCompany($this->company)->whereKey($uuid)) ?? throw AdminRefused::notFound();
    }

    /**
     * @return array{0: Customer, 1: array<string, mixed>, 2: string, 3: Profile} the customer, the price table of its profile, the profile's currency and the profile
     */
    private function target(string $customerUuid, string $tableKey): array
    {
        $customer = $this->customer($customerUuid);
        $profile  = $customer->profile() ?? throw AdminRefused::notFound();
        $table    = RowCheck::table((new ProfileState($this->context, $profile))->normalized, $tableKey);
        if ($table === null) {
            throw AdminRefused::problems([StoreRefused::problem('row-unknown-table', ['table' => $tableKey], 'table_key')]);
        }

        return [$customer, $table, $profile->currency, $profile];
    }

    /**
     * @return list<PriceListRow>
     */
    private function tableRows(PriceList $priceList, string $tableKey): array
    {
        return PriceListRow::listOf(
            PriceListRow::ofCompany($this->company)
                ->where('price_list_uuid', $priceList->uuid)
                ->where('table_key', $tableKey),
        );
    }
}
