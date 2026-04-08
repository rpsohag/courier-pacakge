<?php

namespace Zatiq\Courier\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Zatiq\Courier\CourierManager;
use Zatiq\Courier\Services\ResourceManager;

class TrackOrderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $driver;

    protected string $trackingNumber;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(string $driver, string $trackingNumber)
    {
        $this->driver = $driver;
        $this->trackingNumber = $trackingNumber;

        $this->onQueue(config('courier.queue.queue', 'courier'));

        // Use configured connection or fall back to default queue connection
        $connection = config('courier.queue.connection');
        if ($connection) {
            $this->onConnection($connection);
        }
    }

    public function handle(CourierManager $courierManager): void
    {
        $memoryBefore = memory_get_usage();
        $resourceManager = app(ResourceManager::class);

        try {
            $courier = $courierManager->driver($this->driver);
            $tracking = $courier->trackOrder($this->trackingNumber);

            // Handle tracking result
            // Users can extend this job or listen for events
            // event(new OrderTracked($this->trackingNumber, $tracking));

            $memoryAfter = memory_get_usage();
            $this->logMemoryUsage($memoryBefore, $memoryAfter);

        } catch (\Exception $e) {
            // Force garbage collection if memory is high
            $resourceManager->cleanupIfNeeded();

            // Handle failure - log error
            // event(new OrderTrackingFailed($this->trackingNumber, $e->getMessage()));
            throw $e;
        } finally {
            // Always cleanup the courier driver from cache
            $courierManager->forgetDriver($this->driver);
        }
    }

    /**
     * Log memory usage for monitoring.
     */
    protected function logMemoryUsage(int $before, int $after): void
    {
        $usedMb = round(($after - $before) / 1024 / 1024, 2);
        $totalMb = round(memory_get_usage() / 1024 / 1024, 2);

        if (function_exists('logger')) {
            logger()->info('TrackOrderJob memory usage', [
                'driver' => $this->driver,
                'tracking_number' => $this->trackingNumber,
                'used_mb' => $usedMb,
                'total_mb' => $totalMb,
            ]);
        }
    }

    /**
     * Handle job failure.
     */
    public function failed(\Throwable $exception): void
    {
        // Use courier logger if available
        $logger = app(\Zatiq\Courier\Logging\CourierLogger::class);
        $logger->logger()->error('TrackOrderJob failed', [
            'driver' => $this->driver,
            'tracking_number' => $this->trackingNumber,
            'error' => $exception->getMessage(),
            'trace' => config('courier.logging.include_sensitive_data', false) ? $exception->getTraceAsString() : null,
        ]);
    }
}
