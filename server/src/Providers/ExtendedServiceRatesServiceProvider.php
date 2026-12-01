<?php

namespace Fleetbase\ExtendedServiceRates\Providers;

use Fleetbase\Providers\CoreServiceProvider;

/**
 * Loads the extension's tables and the console's routes. The extension has no commands yet.
 */
class ExtendedServiceRatesServiceProvider extends CoreServiceProvider
{
    /**
     * Core observers stay registered by CoreServiceProvider. Leaving this inherited would register
     * them again from this extension.
     *
     * @var array<string, class-string>
     */
    public $observers = [];

    /**
     * @return void
     */
    public function register()
    {
        $this->app->register(CoreServiceProvider::class);
    }

    /**
     * CoreServiceProvider::boot reloads core routes and migrations, so this provider does not call
     * it a second time, and loads only its own migrations and routes.
     *
     * @return void
     */
    public function boot()
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../migrations');
        $this->loadRoutesFrom(__DIR__ . '/../routes.php');
    }
}
