<?php

namespace Fleetbase\ExtendedServiceRates\Rating;

use Fleetbase\ExtendedServiceRates\Profile\ChangeValidator;
use Fleetbase\ExtendedServiceRates\Profile\InvalidProfile;
use Fleetbase\ExtendedServiceRates\Profile\OverridePaths;
use Fleetbase\ExtendedServiceRates\Profile\OverrideValidator;
use Fleetbase\ExtendedServiceRates\Profile\ProfileResolver;
use Fleetbase\ExtendedServiceRates\Profile\ProfileValidator;
use Fleetbase\ExtendedServiceRates\Profile\Schema;

/**
 * Checks a rating request's profile, overrides, dated changes and timezone, then resolves the
 * profile for the pickup's local date and checks the result again. The first problem stops
 * rating.
 */
final class RequestResolver
{
    /**
     * @return array{
     *     profile: array<string, mixed>,
     *     allowed: list<string>|null,
     *     changes: array<string, string>,
     *     local: \DateTimeImmutable,
     * }
     *
     * @throws RatingFailed
     */
    public function resolve(RatingRequest $request): array
    {
        [$profile, $local] = $this->checkRequest($request);
        $resolved          = (new ProfileResolver())->resolve(
            $profile,
            $request->overrides,
            $request->datedChanges,
            $local->format('Y-m-d'),
        );
        $problems          = (new ProfileValidator())->recheck($resolved['profile']);
        if ($problems !== []) {
            $path = OverridePaths::keyed($resolved['profile'], $problems[0]->path);
            throw RatingFailed::because('profile-invalid-for-order', ['path' => $path]);
        }

        return [
            'profile' => $resolved['profile'],
            'allowed' => $resolved['allowed'],
            'changes' => $resolved['changes'],
            'local'   => $local,
        ];
    }

    /**
     * Checks the profile, overrides, changes and timezone, and returns the normalized profile and
     * the pickup's local time.
     *
     * @return array{array<string, mixed>, \DateTimeImmutable}
     */
    private function checkRequest(RatingRequest $request): array
    {
        try {
            $profile = (new ProfileValidator())->normalize($request->profile);
        } catch (InvalidProfile $invalid) {
            throw RatingFailed::because('profile-invalid', ['problems' => count($invalid->problems)]);
        }
        $problems = (new OverrideValidator())->check($request->profile, $request->overrides);
        if ($problems !== []) {
            $params = ['customer' => $request->labels['customer'] ?? ''];
            if ($problems[0]->path === '') {
                throw RatingFailed::because('overrides-invalid-all', $params);
            }
            throw RatingFailed::because('overrides-invalid', ['path' => $problems[0]->path] + $params);
        }
        $problems = (new ChangeValidator())->checkEach($request->profile, $request->datedChanges);
        if ($problems !== []) {
            $path = $this->changePath($request, $problems[0]->path);
            if ($path === '') {
                throw RatingFailed::because('changes-invalid-all');
            }
            throw RatingFailed::because('changes-invalid', ['path' => $path]);
        }
        try {
            if (Schema::isTimezone($request->timezone) === false) {
                throw new \InvalidArgumentException('Not an IANA timezone');
            }

            return [$profile, $request->pickupAt->setTimezone(new \DateTimeZone($request->timezone))];
        } catch (\Throwable) {
            throw RatingFailed::because('timezone-invalid', ['timezone' => $request->timezone]);
        }
    }

    /**
     * The path a refused dated change names, rather than its place in the list: a problem at
     * "2.value" is about the third change, whose path may be "fees.heavy.minimum".
     */
    private function changePath(RatingRequest $request, string $problemPath): string
    {
        $index = explode('.', $problemPath)[0];
        if (ctype_digit($index) === false) {
            return $problemPath;
        }
        $path = $request->datedChanges[(int) $index]['path'] ?? null;

        return is_string($path) ? $path : $problemPath;
    }
}
