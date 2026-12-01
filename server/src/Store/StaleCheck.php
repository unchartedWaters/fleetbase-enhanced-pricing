<?php

namespace Fleetbase\ExtendedServiceRates\Store;

use Fleetbase\ExtendedServiceRates\Models\Customer;
use Fleetbase\ExtendedServiceRates\Models\DatedChange;
use Fleetbase\ExtendedServiceRates\Models\PricingModel;
use Fleetbase\ExtendedServiceRates\Models\Profile;
use Fleetbase\ExtendedServiceRates\Models\RateList;
use Fleetbase\ExtendedServiceRates\Models\RateListRow;
use Fleetbase\ExtendedServiceRates\Profile\ChangeValidator;
use Fleetbase\ExtendedServiceRates\Profile\OverrideValidator;
use Fleetbase\ExtendedServiceRates\Profile\Problem;

/**
 * Checks every entry stored against a profile, its customers' overrides, its live dated changes
 * and its customers' rate list rows, against a new version of the profile. Each entry carries a
 * fingerprint of what was checked, so a second pass inside the profile lock rechecks only what
 * changed since the first. Entries keep the record's class and uuid, not the record, and rows are
 * read in chunks, so a large profile isn't held in memory.
 *
 * @phpstan-type Entry array{
 *     kind: string,
 *     class: class-string<PricingModel>,
 *     uuid: string,
 *     fingerprint: string,
 *     problems: list<Problem>,
 * }
 */
final class StaleCheck
{
    private const CHUNK = 500;

    /** @var list<array{path: string, value: mixed, effective_from: string}> the live changes that pass their own checks */
    private array $live = [];

    private string $liveHash = '';

    /**
     * @param array<string, mixed> $definition the new version as saved
     * @param array<string, mixed> $normalized the new version normalized
     */
    public function __construct(
        private readonly string $company,
        private readonly array $definition,
        private readonly array $normalized,
    ) {
    }

    /**
     * @param array<string, Entry> $earlier entries from an earlier pass, by uuid
     *
     * @return array<string, Entry> by uuid
     */
    public function run(Profile $profile, array $earlier = []): array
    {
        $customers = Customer::listOf(Customer::ofCompany($this->company)->where('profile_uuid', $profile->uuid));
        $changes   = DatedChange::ofCompany($this->company)->where('profile_uuid', $profile->uuid)->where('live', 1);
        $changes->getQuery()->orderBy('effective_from');
        $changes = DatedChange::listOf($changes);
        $this->loadLive($changes);

        $entries = [];
        foreach ($customers as $customer) {
            $entries[$customer->uuid] = $this->reuse($earlier, $customer, 'customer', $this->customer(...));
        }
        // The uuid lists go to the database in chunks: one query cannot bind more than 65,535 values.
        foreach (array_chunk(array_map(self::uuid(...), $customers), self::CHUNK) as $customerChunk) {
            $rateLists = RateList::ofCompany($this->company);
            $rateLists->getQuery()->whereIn('pricing_customer_uuid', $customerChunk);
            $rateListUuids = array_map(self::uuid(...), RateList::listOf($rateLists));
            foreach (array_chunk($rateListUuids, self::CHUNK) as $rateListChunk) {
                $rows = RateListRow::ofCompany($this->company);
                $rows->getQuery()->whereIn('rate_list_uuid', $rateListChunk);
                $rows->chunkById(self::CHUNK, function (iterable $chunk) use (&$entries, $earlier): void {
                    foreach ($chunk as $row) {
                        $entries[$row->uuid] = $this->reuse($earlier, $row, 'row', $this->row(...));
                    }
                }, 'uuid');
            }
        }

        return $entries + $this->changes($changes, $earlier);
    }

    /**
     * The live changes that pass their own checks, which customers' overrides are resolved with.
     *
     * @param list<DatedChange> $changes
     */
    private function loadLive(array $changes): void
    {
        $list = array_map(static fn (DatedChange $change) => [
            'path'           => $change->path,
            'value'          => $change->value,
            'effective_from' => $change->effective_from,
        ], $changes);
        $broken = [];
        foreach ((new ChangeValidator())->checkEach($this->definition, $list) as $problem) {
            $broken[(int) strstr($problem->path . '.', '.', true)] = true;
        }
        $this->live     = array_values(array_diff_key($list, $broken));
        $this->liveHash = hash('sha256', (string) json_encode($this->live));
    }

    /**
     * @param array<string, Entry>                  $earlier
     * @param \Closure(PricingModel): list<Problem> $check
     *
     * @return Entry
     */
    private function reuse(array $earlier, PricingModel $model, string $kind, \Closure $check): array
    {
        $fingerprint = self::fingerprint($model);
        if ($kind === 'customer') {
            $fingerprint = hash('sha256', $fingerprint . $this->liveHash);
        }
        $entry       = $earlier[$model->uuid] ?? null;
        if ($entry !== null && $entry['fingerprint'] === $fingerprint) {
            $problems = $entry['problems'];
        } else {
            $problems = $check($model);
        }

        return [
            'kind'        => $kind,
            'class'       => $model::class,
            'uuid'        => $model->uuid,
            'fingerprint' => $fingerprint,
            'problems'    => $problems,
        ];
    }

    /**
     * @return list<Problem>
     */
    private function customer(PricingModel $customer): array
    {
        $overrides = $customer instanceof Customer ? ($customer->overrides ?? []) : [];

        $problems = (new OverrideValidator())->check($this->definition, $overrides);
        if ($problems === [] && $overrides !== []) {
            $problems = array_slice(
                array_values((new ChangeValidator())->timeline($this->normalized, $this->live, $overrides)),
                0,
                1,
            );
        }

        return $problems;
    }

    /**
     * @return list<Problem>
     */
    private function row(PricingModel $row): array
    {
        if ($row instanceof RateListRow === false) {
            return [];
        }
        $table = RowCheck::table($this->normalized, $row->table_key);
        if ($table === null) {
            return [StoreRefused::problem('row-unknown-table', ['table' => $row->table_key], 'table_key')];
        }
        $problems = RowCheck::check($table, $row->values ?? [], 'values', $this->normalized);
        if ($problems === [] && RowCheck::hash(RowCheck::keyValues($table, $row->values ?? [])) !== $row->row_key) {
            $problems[] = StoreRefused::problem('row-key-changed', ['table' => $row->table_key], 'row_key');
        }

        return $problems;
    }

    /**
     * Live changes are checked together, as pricing applies them. A problem at "N...." belongs to
     * change N, and one at "" (too many changes) to every change.
     *
     * @param list<DatedChange>    $changes
     * @param array<string, Entry> $earlier
     *
     * @return array<string, Entry>
     */
    private function changes(array $changes, array $earlier): array
    {
        $fingerprints = array_map(self::fingerprint(...), $changes);
        $unchanged    = $changes !== [];
        foreach ($changes as $index => $change) {
            $unchanged = $unchanged && ($earlier[$change->uuid]['fingerprint'] ?? null) === $fingerprints[$index];
        }

        $byIndex = array_fill(0, count($changes), []);
        if ($unchanged === false && $changes !== []) {
            $list = array_map(static fn (DatedChange $change) => [
                'path'           => $change->path,
                'value'          => $change->value,
                'effective_from' => $change->effective_from,
            ], $changes);
            foreach ((new ChangeValidator())->check($this->definition, $list) as $problem) {
                $index = strstr($problem->path . '.', '.', true);
                foreach ($problem->path === '' ? array_keys($changes) : [(int) $index] as $at) {
                    $byIndex[$at][] = $problem;
                }
            }
        }

        $entries = [];
        foreach ($changes as $index => $change) {
            $entries[$change->uuid] = [
                'kind'        => 'dated_change',
                'class'       => DatedChange::class,
                'uuid'        => $change->uuid,
                'fingerprint' => $fingerprints[$index],
                'problems'    => $unchanged ? $earlier[$change->uuid]['problems'] : $byIndex[$index],
            ];
        }

        return $entries;
    }

    private static function uuid(PricingModel $model): string
    {
        return $model->uuid;
    }

    private static function fingerprint(PricingModel $model): string
    {
        $fields = match (true) {
            $model instanceof Customer     => [$model->profile_uuid, $model->overrides],
            $model instanceof RateListRow  => [$model->table_key, $model->row_key, $model->values],
            $model instanceof DatedChange  => [$model->path, $model->value, $model->effective_from, $model->live],
            default                        => [],
        };

        return hash('sha256', (string) json_encode($fields));
    }
}
