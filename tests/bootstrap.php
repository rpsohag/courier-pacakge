<?php

/*
|--------------------------------------------------------------------------
| Test Bootstrap
|--------------------------------------------------------------------------
|
| This file is used to bootstrap the test environment for the package.
|
*/

use Illuminate\Support\Facades\Facade;
use Zatiq\Courier\CourierServiceProvider;

// Set up the environment
putenv('APP_ENV=testing');
putenv('CACHE_DRIVER=array');
putenv('SESSION_DRIVER=array');
putenv('QUEUE_CONNECTION=sync');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');

// Load the composer autoloader
require_once __DIR__.'/../vendor/autoload.php';

// Boot the application
$app = (function () {
    $app = require __DIR__.'/../vendor/orchestra/testbench-core/laravel/create-application.php';

    // Register service providers
    $app->register(CourierServiceProvider::class);

    // Set up configuration
    $app['config']->set('courier.default', 'steadfast');
    $app['config']->set('courier.drivers.steadfast', [
        'base_url' => 'https://portal.packzy.com/api/v1',
        'api_key' => 'test_api_key',
        'secret_key' => 'test_secret_key',
    ]);

    return $app;
})();

// Make the app available globally
if (! function_exists('app')) {
    function app($abstract = null, array $parameters = [])
    {
        if (is_null($abstract)) {
            return $app;
        }

        return $app->make($abstract, $parameters);
    }
}

// Set up facades
Facade::setFacadeApplication($app);

// Return the app for testing
return $app;
