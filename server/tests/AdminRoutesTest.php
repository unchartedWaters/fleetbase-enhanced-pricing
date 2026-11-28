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
        'GET /enhanced-pricing/int/v1/admin/dated-changes',
        'GET /enhanced-pricing/int/v1/admin/form',
        'GET /enhanced-pricing/int/v1/admin/holiday-calendars',
        'GET /enhanced-pricing/int/v1/admin/holiday-calendars/{country}',
        'GET /enhanced-pricing/int/v1/admin/price-lists',
        'GET /enhanced-pricing/int/v1/admin/price-lists/{uuid}',
        'GET /enhanced-pricing/int/v1/admin/price-lists/{uuid}/export',
        'GET /enhanced-pricing/int/v1/admin/profiles',
        'GET /enhanced-pricing/int/v1/admin/profiles/{key}',
        'POST /enhanced-pricing/int/v1/admin/dated-changes',
        'POST /enhanced-pricing/int/v1/admin/preview',
        'POST /enhanced-pricing/int/v1/admin/price-lists/{uuid}/import',
        'POST /enhanced-pricing/int/v1/admin/profiles',
        'PUT /enhanced-pricing/int/v1/admin/customers/{customer}',
        'PUT /enhanced-pricing/int/v1/admin/price-lists/{uuid}/rows',
        'PUT /enhanced-pricing/int/v1/admin/profiles/{key}',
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

// A preview reads any customer's overrides and price list rows, so "see extension" (which a charges-only user
// holds) is not enough. The form spec and holiday calendars are bundled data with no customer in them.
test('only reading rights open the preview, and only seeing opens the bundled data', function () {
    $needs = [
        'POST /enhanced-pricing/int/v1/admin/preview'                        => 'PROFILES, Authorizer::PRICE_LISTS',
        'GET /enhanced-pricing/int/v1/admin/form'                            => 'SEE',
        'GET /enhanced-pricing/int/v1/admin/holiday-calendars'               => 'SEE',
        'GET /enhanced-pricing/int/v1/admin/holiday-calendars/{country}'     => 'SEE',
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
