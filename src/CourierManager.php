<?php

namespace Zatiq\Courier;

use Illuminate\Contracts\Foundation\Application;
use Zatiq\Courier\Contracts\CourierFactoryInterface;
use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\Contracts\ExtendedCourierInterface;
use Zatiq\Courier\Exceptions\ConfigurationException;
use Zatiq\Courier\Factories\CarrybeeFactory;
use Zatiq\Courier\Factories\PaperflyFactory;
use Zatiq\Courier\Factories\PathaoFactory;
use Zatiq\Courier\Factories\RedxFactory;
use Zatiq\Courier\Factories\SteadfastFactory;
use Zatiq\Courier\Services\ConnectionPoolManager;

class CourierManager
{
    protected Application $app;

    protected array $drivers = [];

    /**
     * Create a new Courier manager instance.
     */
    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    /**
     * Get a courier driver instance.
     */
    public function driver(string $driver): CourierInterface
    {
        if (! isset($this->drivers[$driver])) {
            $this->drivers[$driver] = $this->createDriver($driver);
        }

        return $this->drivers[$driver];
    }

    /**
     * Create a new driver instance.
     */
    protected function createDriver(string $driver): CourierInterface
    {
        $factory = $this->getFactory($driver);
        $config = $this->getConfig($driver);

        if (! $config) {
            throw ConfigurationException::missingCredentials($driver);
        }

        // Get connection pool if enabled
        $connectionPool = null;
        if (config('courier.connection_pool.enabled', false)) {
            $connectionPool = $this->app->make(ConnectionPoolManager::class);
        }

        return $factory->create($config, $connectionPool);
    }

    /**
     * Get the factory for the given driver.
     */
    protected function getFactory(string $driver): CourierFactoryInterface
    {
        return match ($driver) {
            'steadfast' => new SteadfastFactory,
            'pathao' => new PathaoFactory,
            'redx' => new RedxFactory,
            'carrybee' => new CarrybeeFactory,
            'paperfly' => new PaperflyFactory,
            default => throw ConfigurationException::unsupportedDriver($driver),
        };
    }

    /**
     * Get the configuration for the given driver.
     */
    protected function getConfig(string $driver): ?array
    {
        return config("courier.drivers.{$driver}");
    }

    /**
     * Get the default driver name.
     */
    public function getDefaultDriver(): string
    {
        return config('courier.default');
    }

    /**
     * Set the default driver name.
     */
    public function setDefaultDriver(string $name): void
    {
        config(['courier.default' => $name]);
    }

    /**
     * Forget a cached driver instance.
     */
    public function forgetDriver(string $driver): void
    {
        unset($this->drivers[$driver]);
    }

    /**
     * Clear all cached driver instances.
     * Use this to free memory when drivers are no longer needed.
     */
    public function forgetAllDrivers(): void
    {
        $this->drivers = [];
    }

    /**
     * Get the number of cached drivers.
     */
    public function getDriverCount(): int
    {
        return count($this->drivers);
    }

    /**
     * Get all cached driver names.
     */
    public function getCachedDrivers(): array
    {
        return array_keys($this->drivers);
    }

    /**
     * Handle incoming webhook from a courier provider.
     *
     * @param  string  $provider  The courier provider name (e.g., 'pathao', 'steadfast')
     * @param  array<string, mixed>  $payload  The webhook payload data
     * @param  array<string, string>  $headers  The HTTP headers from the webhook request
     * @return array{success: bool, error?: string, event?: string, consignment_id?: string}
     */
    public function handleWebhook(string $provider, array $payload, array $headers = []): array
    {
        try {
            $courier = $this->driver($provider);

            // Check if courier supports webhooks (ExtendedCourierInterface)
            if ($courier instanceof ExtendedCourierInterface) {
                $handler = $courier->getWebhookHandler();

                if ($handler === null) {
                    return [
                        'success' => false,
                        'error' => "Webhooks not supported for {$provider}",
                    ];
                }

                return $handler->handle($payload, $headers);
            }

            return [
                'success' => false,
                'error' => "Webhooks not supported for {$provider}",
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Dynamically call the default driver instance.
     */
    public function __call(string $method, array $parameters)
    {
        $defaultDriver = $this->getDefaultDriver();

        return $this->driver($defaultDriver)->{$method}(...$parameters);
    }
}
