<?php

namespace Fleetbase\ExtendedServiceRates\Quotes;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Routing\Events\RouteMatched;

/** Puts AppendExtendedQuote on exactly the three Fleet-Ops routes that list quotes or service rates. */
final class Registration
{
    public const SERVICE_ID = ResponseMerger::SERVICE_ID;

    /** Fleet-Ops 0.8.3 routes (server/src/routes.php) have no names, so each is found by its controller action. */
    private const ROUTES = [
        'Fleetbase\FleetOps\Http\Controllers\Internal\v1\ServiceQuoteController@preliminaryQuery'   => 'internal',
        'Fleetbase\FleetOps\Http\Controllers\Api\v1\ServiceQuoteController@query'                   => 'api',
        'Fleetbase\FleetOps\Http\Controllers\Internal\v1\ServiceRateController@getServicesForRoute' => 'rates',
    ];

    public static function register(?Dispatcher $events = null): void
    {
        ($events ?? app(Dispatcher::class))->listen(RouteMatched::class, static function (RouteMatched $matched): void {
            $kind = self::ROUTES[$matched->route->getActionName()] ?? null;
            if ($kind !== null) {
                $matched->route->middleware(AppendExtendedQuote::class . ':' . $kind);
            }
        });
    }
}
