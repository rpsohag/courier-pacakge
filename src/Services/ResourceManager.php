<?php

namespace Zatiq\Courier\Services;

/**
 * Resource Manager
 *
 * Manages resource cleanup and prevents memory leaks in long-running processes.
 * Ensures proper disposal of resources like HTTP clients, file handles, and large objects.
 */
class ResourceManager
{
    protected array $resources = [];

    protected array $cleanupCallbacks = [];

    /**
     * Register a resource for cleanup.
     */
    public function register(string $key, mixed $resource, ?callable $cleanup = null): void
    {
        $this->resources[$key] = $resource;

        if ($cleanup !== null) {
            $this->cleanupCallbacks[$key] = $cleanup;
        }
    }

    /**
     * Get a registered resource.
     */
    public function get(string $key): mixed
    {
        return $this->resources[$key] ?? null;
    }

    /**
     * Remove and cleanup a specific resource.
     */
    public function release(string $key): void
    {
        if (isset($this->cleanupCallbacks[$key])) {
            try {
                ($this->cleanupCallbacks[$key])($this->resources[$key] ?? null);
            } catch (\Exception $e) {
                // Log but don't throw - cleanup failures shouldn't break the app
                if (function_exists('logger')) {
                    logger()->error('Resource cleanup failed', [
                        'key' => $key,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        unset($this->resources[$key], $this->cleanupCallbacks[$key]);
    }

    /**
     * Cleanup all registered resources.
     */
    public function releaseAll(): void
    {
        foreach (array_keys($this->resources) as $key) {
            $this->release($key);
        }
    }

    /**
     * Force garbage collection.
     */
    public function forceGarbageCollection(): void
    {
        // Clear circular references
        if (class_exists('gc_collect_cycles')) {
            $cyclesCollected = gc_collect_cycles();
        }

        // Force memory cleanup
        if (function_exists('gc_mem_caches')) {
            gc_mem_caches();
        }
    }

    /**
     * Get current memory usage.
     */
    public function getMemoryUsage(): array
    {
        return [
            'current' => memory_get_usage(),
            'peak' => memory_get_peak_usage(),
            'current_mb' => round(memory_get_usage() / 1024 / 1024, 2),
            'peak_mb' => round(memory_get_peak_usage() / 1024 / 1024, 2),
        ];
    }

    /**
     * Check if memory limit is approaching.
     */
    public function isMemoryLimitApproaching(float $threshold = 0.9): bool
    {
        $memoryLimit = $this->getMemoryLimit();
        $currentUsage = memory_get_usage();

        return $currentUsage >= ($memoryLimit * $threshold);
    }

    /**
     * Get the memory limit in bytes.
     */
    protected function getMemoryLimit(): int
    {
        $memoryLimit = ini_get('memory_limit');

        if ($memoryLimit === '-1') {
            // No limit set, use a default of 1GB
            return 1024 * 1024 * 1024;
        }

        // Convert to bytes
        $memoryLimit = strtolower($memoryLimit);
        $multipliers = [
            'g' => 1024 * 1024 * 1024,
            'm' => 1024 * 1024,
            'k' => 1024,
        ];

        foreach ($multipliers as $suffix => $multiplier) {
            if (str_ends_with($memoryLimit, $suffix)) {
                return (int) $memoryLimit * $multiplier;
            }
        }

        return (int) $memoryLimit;
    }

    /**
     * Cleanup if memory is running low.
     */
    public function cleanupIfNeeded(): void
    {
        if ($this->isMemoryLimitApproaching(0.8)) {
            $this->releaseAll();
            $this->forceGarbageCollection();
        }
    }
}
