<?php

use Fleetbase\EnhancedPricing\Providers\EnhancedPricingServiceProvider;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;

// The console's endpoints: each sits behind Fleetbase's console session middleware, and each
// action asks the authorizer first, since Fleetbase checks no permissions for these controllers.

/**
 * @return array<string, array{middleware: list<string>, action: string}>
 */
function adminRoutes(): array
{
    $container = new Container();
    Container::setInstance($container);
    $router = new Router(new Dispatcher($container), $container);
    $container->instance('router', $router);
    $container->instance('config', new Illuminate\Config\Repository([]));
    Facade::setFacadeApplication($container);
    Facade::clearResolvedInstances();
    Route::swap($router);

    require __DIR__ . '/../src/routes.php';

    $routes = [];
    foreach ($router->getRoutes()->getRoutes() as $route) {
        foreach ($route->methods() as $method) {
            if ($method !== 'HEAD') {
                $routes["$method /" . $route->uri()] = [
                    'middleware' => array_values($route->gatherMiddleware()),
                    'action'     => $route->getActionName(),
                ];
            }
        }
    }
    ksort($routes);

    return $routes;
}

test('the console endpoints are the admin page\'s, behind the console session', function () {
    $routes = adminRoutes();

    expect(array_keys($routes))->toBe([
        'DELETE /enhanced-pricing/int/v1/admin/dated-changes/{uuid}',
        'DELETE /enhanced-pricing/int/v1/admin/manual-charges/{uuid}',
        'GET /enhanced-pricing/int/v1/admin/dated-changes',
        'GET /enhanced-pricing/int/v1/admin/form',
        'GET /enhanced-pricing/int/v1/admin/holiday-calendars',
        'GET /enhanced-pricing/int/v1/admin/holiday-calendars/{country}',
        'GET /enhanced-pricing/int/v1/admin/orders/{order}/manual-charges',
        'GET /enhanced-pricing/int/v1/admin/profiles',
        'GET /enhanced-pricing/int/v1/admin/profiles/{key}',
        'GET /enhanced-pricing/int/v1/admin/rate-lists',
        'GET /enhanced-pricing/int/v1/admin/rate-lists/{uuid}',
        'GET /enhanced-pricing/int/v1/admin/rate-lists/{uuid}/export',
        'POST /enhanced-pricing/int/v1/admin/dated-changes',
        'POST /enhanced-pricing/int/v1/admin/orders/{order}/manual-charges',
        'POST /enhanced-pricing/int/v1/admin/preview',
        'POST /enhanced-pricing/int/v1/admin/profiles',
        'POST /enhanced-pricing/int/v1/admin/rate-lists/{uuid}/import',
        'PUT /enhanced-pricing/int/v1/admin/customers/{customer}',
        'PUT /enhanced-pricing/int/v1/admin/profiles/{key}',
        'PUT /enhanced-pricing/int/v1/admin/rate-lists/{uuid}/rows',
    ]);
    foreach ($routes as $name => $route) {
        expect($route['middleware'])->toBe(['fleetbase.protected'], $name);
    }
});

test('every console action asks the authorizer before anything else', function () {
    foreach (adminRoutes() as $name => $route) {
        [$class, $method] = explode('@', $route['action']);
        $reflection       = new ReflectionMethod($class, $method);
        $lines            = file((string) $reflection->getFileName());
        $body             = implode('', array_slice($lines, $reflection->getStartLine(), 4));

        expect($body)->toMatch('/\$refused = Authorizer::refusal\(\$request, /', $name);
    }
});

// A preview reads any customer's overrides and rate list rows, so "see extension" (which a charges-only user
// holds) is not enough. The form spec and holiday calendars are bundled data with no customer in them.
// An order's manual charges are added and removed with "manage manual-charge"; the profile and rate list
// permissions may read them too.
test('only reading rights open the preview, only seeing opens the bundled data, only charges open charges', function () {
    $needs = [
        'POST /enhanced-pricing/int/v1/admin/preview'                        => 'PROFILES, Authorizer::RATE_LISTS',
        'GET /enhanced-pricing/int/v1/admin/form'                            => 'SEE',
        'GET /enhanced-pricing/int/v1/admin/holiday-calendars'               => 'SEE',
        'GET /enhanced-pricing/int/v1/admin/holiday-calendars/{country}'     => 'SEE',
        'GET /enhanced-pricing/int/v1/admin/orders/{order}/manual-charges'   => 'CHARGES, Authorizer::PROFILES, Authorizer::RATE_LISTS',
        'POST /enhanced-pricing/int/v1/admin/orders/{order}/manual-charges'  => 'CHARGES',
        'DELETE /enhanced-pricing/int/v1/admin/manual-charges/{uuid}'        => 'CHARGES',
    ];
    foreach (adminRoutes() as $name => $route) {
        [$class, $method] = explode('@', $route['action']);
        $reflection       = new ReflectionMethod($class, $method);
        $lines            = file((string) $reflection->getFileName());
        $body             = implode('', array_slice($lines, $reflection->getStartLine(), 4));

        if (isset($needs[$name])) {
            expect($body)->toContain('Authorizer::refusal($request, Authorizer::' . $needs[$name] . ')');
        } else {
            expect($body)->not->toContain('Authorizer::SEE');
        }
    }
});

test('the provider loads the routes', function () {
    $source = (string) file_get_contents((new ReflectionClass(EnhancedPricingServiceProvider::class))->getFileName());

    expect($source)->toContain("\$this->loadRoutesFrom(__DIR__ . '/../routes.php');");
});
