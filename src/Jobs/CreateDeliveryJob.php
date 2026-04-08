<?php

namespace Zatiq\Courier\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Zatiq\Courier\CourierManager;
use Zatiq\Courier\Services\ResourceManager;

class CreateDeliveryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $driver;

    protected array $orderData;

    protected mixed $receipt;

    protected mixed $deliveryService;

    public int $memoryLimit = 128 * 1024 * 1024; // 128MB

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(string $driver, array $orderData, mixed $receipt, mixed $deliveryService)
    {
        $this->driver = $driver;
        $this->orderData = $orderData;
        $this->receipt = $receipt;
        $this->deliveryService = $deliveryService;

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
            $result = $courier->createDeliveryRequest(
                $this->orderData,
                $this->receipt,
                $this->deliveryService
            );

            // Handle successful result
            // Dispatch event or update receipt with tracking information
            // Users should extend this job or listen for events
            if ($result['success'] ?? false) {
                // Emit event for successful delivery creation
                // event(new DeliveryCreated($this->receipt, $result));
            }

            // Cleanup data after processing
            $this->cleanup();

            $memoryAfter = memory_get_usage();
            $this->logMemoryUsage($memoryBefore, $memoryAfter);

        } catch (\Exception $e) {
            // Cleanup on failure
            $this->cleanup();

            // Handle failure - log error and optionally update receipt status
            // Users can extend this job to add custom failure handling
            // event(new DeliveryCreationFailed($this->receipt, $e->getMessage()));

            // Force garbage collection if memory is high
            $resourceManager->cleanupIfNeeded();

            throw $e;
        } finally {
            // Always cleanup the courier driver from cache
            $courierManager->forgetDriver($this->driver);
        }
    }

    /**
     * Cleanup large objects to prevent memory leaks.
     */
    protected function cleanup(): void
    {
        $this->orderData = [];
    }

    /**
     * Log memory usage for monitoring.
     */
    protected function logMemoryUsage(int $before, int $after): void
    {
        $usedMb = round(($after - $before) / 1024 / 1024, 2);
        $totalMb = round(memory_get_usage() / 1024 / 1024, 2);

        if (function_exists('logger')) {
            logger()->info('CreateDeliveryJob memory usage', [
                'driver' => $this->driver,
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
        // Additional cleanup if needed
        $this->cleanup();

        // Use courier logger if available
        $logger = app(\Zatiq\Courier\Logging\CourierLogger::class);
        $logger->logger()->error('CreateDeliveryJob failed', [
            'driver' => $this->driver,
            'receipt_id' => $this->receipt?->id,
            'error' => $exception->getMessage(),
            'trace' => config('courier.logging.include_sensitive_data', false) ? $exception->getTraceAsString() : null,
        ]);
    }
}
