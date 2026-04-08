<?php

namespace Zatiq\Courier;

use Illuminate\Support\ServiceProvider;
use Zatiq\Courier\Cache\CourierCacheManager;
use Zatiq\Courier\CircuitBreaker\CircuitBreakerService;
use Zatiq\Courier\Contracts\CredentialEncryptionInterface;
use Zatiq\Courier\Contracts\InputSanitizationInterface;
use Zatiq\Courier\Contracts\TokenManagerInterface;
use Zatiq\Courier\HealthCheck\HealthCheckService;
use Zatiq\Courier\Logging\CourierLogger;
use Zatiq\Courier\Middleware\RateLimitMiddleware;
use Zatiq\Courier\Middleware\WebhookProviderValidationMiddleware;
use Zatiq\Courier\Middleware\WebhookSignatureMiddleware;
use Zatiq\Courier\Services\ConnectionPoolManager;
use Zatiq\Courier\Services\CredentialEncryptionService;
use Zatiq\Courier\Services\InputSanitizationService;
use Zatiq\Courier\Services\PathaoTokenService;
use Zatiq\Courier\Services\ResourceManager;
use Zatiq\Courier\Services\TokenManager;

class CourierServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Merge configuration
        $this->mergeConfigFrom(
            __DIR__.'/../config/courier.php',
            'courier'
        );

        // Register courier log channel
        $this->app->singleton('courier.log', function ($app) {
            $channel = config('courier.logging.channel', 'stack');

            // Ensure the channel exists, fall back to default stack
            if (! $app['log']->channels()->has($channel)) {
                $channel = $app['log']->getDefaultDriver();
            }

            return $app['log']->channel($channel);
        });

        // Register main manager as singleton
        $this->app->singleton(CourierManager::class, function ($app) {
            return new CourierManager($app);
        });

        // Register circuit breaker service
        $this->app->singleton(CircuitBreakerService::class, function ($app) {
            return new CircuitBreakerService($app['cache']->store(), config('courier.circuit_breaker'));
        });

        // Register cache manager
        $this->app->singleton(CourierCacheManager::class, function ($app) {
            return new CourierCacheManager($app['cache']->store(), config('courier.cache'));
        });

        // Register logger
        $this->app->singleton(CourierLogger::class, function ($app) {
            return new CourierLogger(
                $app['log'],
                config('courier.logging')
            );
        });

        // Register rate limit middleware
        $this->app->singleton(RateLimitMiddleware::class, function ($app) {
            return new RateLimitMiddleware($app['cache']->store());
        });

        // Register credential encryption service
        $this->app->singleton(CredentialEncryptionInterface::class, function ($app) {
            return new CredentialEncryptionService($app['encrypter']);
        });

        // Register input sanitization service
        $this->app->singleton(InputSanitizationInterface::class, function ($app) {
            return new InputSanitizationService;
        });

        // Register token manager
        $this->app->singleton(TokenManagerInterface::class, function ($app) {
            return new TokenManager($app['cache']->store(), config('courier'));
        });

        // Register Pathao token service
        $this->app->singleton(PathaoTokenService::class, function ($app) {
            return new PathaoTokenService(
                config('courier.drivers.pathao'),
                $app[TokenManagerInterface::class]
            );
        });

        // Register connection pool manager
        $this->app->singleton(ConnectionPoolManager::class, function ($app) {
            $config = config('courier.connection_pool', []);

            return new ConnectionPoolManager($app['cache']->store(), $config);
        });

        // Register resource manager
        $this->app->singleton(ResourceManager::class, function ($app) {
            return new ResourceManager;
        });

        // Register health check service
        $this->app->singleton(HealthCheckService::class, function ($app) {
            return new HealthCheckService($app[CourierManager::class]);
        });

        // Alias the manager to 'courier'
        $this->app->alias(CourierManager::class, 'courier');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Define courier log channel
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/courier.php' => config_path('courier.php'),
            ], 'courier-config');

            $this->publishes([
                __DIR__.'/../database/migrations/' => database_path('migrations'),
            ], 'courier-migrations');
        }

        // Load routes
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');

        // Register middleware aliases
        $router = $this->app['router'];
        $router->aliasMiddleware('courier.webhook.signature', WebhookSignatureMiddleware::class);
        $router->aliasMiddleware('courier.webhook.provider', WebhookProviderValidationMiddleware::class);

        // Register commands if any
        if ($this->app->runningInConsole()) {
            $this->commands([
                // Add artisan commands here when implemented
            ]);
        }
    }
}
