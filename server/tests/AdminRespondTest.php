<?php

use Fleetbase\ExtendedServiceRates\Admin\AdminRefused;
use Fleetbase\ExtendedServiceRates\Http\Controllers\Internal\v1\ConsoleController;
use Fleetbase\ExtendedServiceRates\Http\Controllers\Internal\v1\ProfileController;
use Fleetbase\ExtendedServiceRates\Models\CrossCompanyReference;
use Fleetbase\ExtendedServiceRates\Models\Profile;
use Fleetbase\ExtendedServiceRates\Tests\Support\Messages;
use Illuminate\Container\Container;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// What the console sees when a write fails for a reason that is not a refusal: another company's
// record reads as missing, a collision is a conflict, and anything else is a bare error that is
// reported, never a message that names tables or values.

/**
 * @return array{0: int, 1: array<string, mixed>, 2: list<Throwable>} status, body and what was reported
 */
function responded(Closure $work): array
{
    $reported = [];
    Container::getInstance()->instance(ExceptionHandler::class, new class($reported) implements ExceptionHandler {
        /** @param list<Throwable> $reported */
        public function __construct(private array &$reported)
        {
        }

        public function report(Throwable $e): void
        {
            $this->reported[] = $e;
        }

        public function shouldReport(Throwable $e): bool
        {
            return true;
        }

        public function render($request, Throwable $e): never
        {
            throw $e;
        }

        public function renderForConsole($output, Throwable $e): void
        {
        }
    });
    $controller = new class extends ConsoleController {
        public function run(Closure $work): JsonResponse
        {
            return $this->respond($work);
        }
    };
    $response = $controller->run($work);

    return [$response->getStatusCode(), (array) json_decode((string) $response->getContent(), true), $reported];
}

test('a refusal keeps its status and body', function () {
    [$status, $body] = responded(fn () => throw AdminRefused::notFound());

    expect($status)->toBe(404)->and($body)->toBe(['refused' => 'not-found']);
});

test('another company\'s record is not found', function () {
    [$status, $body, $reported] = responded(fn () => throw new CrossCompanyReference(Profile::class, 'uuid'));

    expect($status)->toBe(404)->and($body)->toBe(['refused' => 'not-found'])->and($reported)->toBe([]);
});

test('a unique key collision is a translated conflict', function () {
    [$status, $body] = responded(fn () => throw new UniqueConstraintViolationException('mysql', 'insert into secrets', [], new RuntimeException('Duplicate entry')));

    expect($status)->toBe(409)
        ->and($body)->toBe([
            'refused'  => 'conflict',
            'problems' => [['path' => '', 'key' => 'extended-service-rates.admin.conflict', 'params' => []]],
        ])
        ->and(Messages::translations()['admin']['conflict'] ?? null)->toBeString();
});

test('anything else is reported and answered with a bare error', function () {
    [$status, $body, $reported] = responded(fn () => throw new RuntimeException('SQLSTATE: table pricing_x'));

    expect($status)->toBe(500)
        ->and($body)->toBe(['refused' => 'error'])
        ->and($reported)->toHaveCount(1)
        ->and($reported[0]->getMessage())->toBe('SQLSTATE: table pricing_x');
});

test('a save must name the version it was built on, as a whole number', function () {
    $refusal = static function (array $input): array {
        try {
            ProfileController::builtOn(Request::create('/', 'PUT', $input));
        } catch (AdminRefused $refused) {
            return $refused->body['problems'][0];
        }

        return [];
    };

    expect(ProfileController::builtOn(Request::create('/', 'PUT', ['built_on' => 3])))->toBe(3)
        ->and($refusal([]))->toMatchArray(['path' => 'built_on', 'key' => 'extended-service-rates.admin.field-required'])
        ->and($refusal(['built_on' => '3']))->toMatchArray([
            'path' => 'built_on',
            'key'  => 'extended-service-rates.admin.field-invalid',
        ]);
});
