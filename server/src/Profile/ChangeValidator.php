<?php

namespace Fleetbase\ExtendedServiceRates\Profile;

use Fleetbase\ExtendedServiceRates\Profile\Schema as S;

/**
 * Checks dated changes to a profile's global values. Each change names a value by its override
 * path; only money, percents and numbers may change by date, and the profile as resolved at each
 * date a change takes effect must still pass every check.
 */
final class ChangeValidator
{
    public const MAX_CHANGES = 1000;

    /**
     * Every check, for when changes are saved: each change on its own, then the profile at each
     * date a change takes effect, with every change up to it applied.
     *
     * @param array<string, mixed> $profile the profile as saved
     * @param array<mixed>         $changes list of { path, value, effective_from }
     *
     * @return list<Problem>
     */
    public function check(array $profile, array $changes): array
    {
        return $this->run($profile, $changes, true);
    }

    /**
     * Each change on its own: a known path that can change by date, a value of the right type, and
     * one change per path and date. Pricing uses this, since it checks the profile with the
     * changes in effect on its date anyway.
     *
     * @param array<string, mixed> $profile the profile as saved
     * @param array<mixed>         $changes list of { path, value, effective_from }
     *
     * @return list<Problem>
     */
    public function checkEach(array $profile, array $changes): array
    {
        return $this->run($profile, $changes, false);
    }

    /**
     * @param array<string, mixed> $profile
     * @param array<mixed>         $changes
     *
     * @return list<Problem>
     */
    private function run(array $profile, array $changes, bool $applied): array
    {
        try {
            $normalized = (new ProfileValidator())->normalize($profile);
        } catch (InvalidProfile $invalid) {
            return $invalid->problems;
        }
        if (count($changes) > self::MAX_CHANGES) {
            return [Problem::atPath('', 'too-many', ['max' => self::MAX_CHANGES])];
        }

        $schema = new S();
        $seen   = [];
        $valid  = [];
        foreach (array_values($changes) as $index => $raw) {
            $change = $this->change($schema, $normalized, $raw, $index, $seen);
            if ($change !== null) {
                $valid[$index] = $change['resolved'];
            }
        }
        if ($applied) {
            $this->timelineProblems($schema, $normalized, $valid);
        }

        return $schema->problems();
    }

    /**
     * The profile as each date's changes leave it, for when changes are saved together. Changes
     * and overrides must already have passed their own checks. A customer's overrides beat any
     * dated value, as in pricing. Dates are the distinct effective_from values, so a change that
     * is only valid once an earlier one is in effect passes, and a pair that breaks a check
     * from the later date on does not.
     *
     * @param array<string, mixed>                                            $normalized the profile, normalized
     * @param list<array{path: string, value: mixed, effective_from: string}> $changes
     * @param array<mixed>                                                    $overrides  path => value
     *
     * @return array<string, Problem> the first problem at each date the profile fails, by date
     */
    public function timeline(array $normalized, array $changes, array $overrides = []): array
    {
        $dates = array_unique(array_column($changes, 'effective_from'));
        sort($dates);
        $failed = [];
        foreach ($dates as $date) {
            $resolved = (new ProfileResolver())->resolve($normalized, $overrides, $changes, $date)['profile'];
            $problems = (new ProfileValidator())->recheck($resolved);
            if ($problems !== []) {
                $path          = OverridePaths::keyed($resolved, $problems[0]->path);
                $failed[$date] = Problem::atPath('', 'change-timeline-invalid', ['date' => $date, 'path' => $path]);
            }
        }

        return $failed;
    }

    /**
     * Adds each failing date's problem to the changes taking effect on it, at "N.effective_from".
     *
     * @param array<string, mixed>                                                  $normalized
     * @param array<int, array{path: string, value: mixed, effective_from: string}> $valid      by place in the list
     */
    private function timelineProblems(S $schema, array $normalized, array $valid): void
    {
        foreach ($this->timeline($normalized, array_values($valid)) as $date => $problem) {
            foreach ($valid as $index => $change) {
                if ($change['effective_from'] === $date) {
                    $schema->add(new Problem("$index.effective_from", $problem->key, $problem->params));
                }
            }
        }
    }

    /**
     * Checks one change on its own, returning it as the resolver takes it.
     *
     * @param array<string, mixed> $normalized
     * @param array<string, true>  $seen       path and date of the changes before it
     *
     * @return array{resolved: array{path: string, value: mixed, effective_from: string}}|null
     */
    private function change(S $schema, array $normalized, mixed $raw, int $index, array &$seen): ?array
    {
        $change = $schema->fields($raw, [
            'path'           => S::type('text'),
            'value'          => S::nullable(S::type('raw')),
            'effective_from' => S::type('date'),
        ], (string) $index);
        if ($change === null || is_string($change['path']) === false) {
            return null;
        }
        $found = OverridePaths::find($normalized, $change['path']);
        if ($found === null) {
            $schema->add(OverridePaths::unknown($normalized, $change['path'], "$index.path"));

            return null;
        }
        if ($found['dated'] === false || $found['pointer'] === null) {
            $schema->add(Problem::atPath("$index.path", 'not-dated', ['path' => $change['path']]));

            return null;
        }
        $key = $change['path'] . '@' . ProfileReferences::text($change['effective_from']);
        if (isset($seen[$key])) {
            $schema->add(Problem::atPath(
                "$index.effective_from",
                'duplicate',
                ['value' => ProfileReferences::text($change['effective_from'])],
            ));

            return null;
        }
        $seen[$key] = true;
        $before     = count($schema->problems());
        ($found['check'])($schema, $change['value'], "$index.value");

        if (count($schema->problems()) !== $before) {
            return null;
        }
        $date = ProfileReferences::text($change['effective_from']);

        return ['resolved' => ['path' => $change['path'], 'value' => $change['value'], 'effective_from' => $date]];
    }
}
