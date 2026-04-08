<?php

namespace Zatiq\Courier\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Zatiq\Courier\CircuitBreaker\DistributedCircuitBreaker;
use Zatiq\Courier\HealthCheck\HealthCheckService;

/**
 * Health Check Controller
 *
 * Provides HTTP endpoints for health monitoring.
 */
class HealthCheckController extends Controller
{
    protected HealthCheckService $healthCheck;

    public function __construct(HealthCheckService $healthCheck)
    {
        $this->healthCheck = $healthCheck;
    }

    /**
     * Get basic health status.
     */
    public function index(): JsonResponse
    {
        $status = $this->healthCheck->getHealthStatus();

        $httpCode = match ($status['status']) {
            'healthy' => 200,
            'degraded' => 200, // Still functional but with warnings
            'unhealthy' => 503, // Service unavailable
            default => 200,
        };

        return response()->json($status, $httpCode);
    }

    /**
     * Get detailed health status.
     */
    public function detailed(): JsonResponse
    {
        $status = $this->healthCheck->getDetailedHealthStatus();

        $httpCode = match ($status['status']) {
            'healthy' => 200,
            'degraded' => 200,
            'unhealthy' => 503,
            default => 200,
        };

        return response()->json($status, $httpCode);
    }

    /**
     * Get health status for specific couriers.
     */
    public function couriers(Request $request): JsonResponse
    {
        $couriers = $request->query('couriers');
        $courierList = $couriers ? explode(',', $couriers) : ['steadfast', 'pathao', 'redx', 'carrybee', 'paperfly'];

        $results = [];
        foreach ($courierList as $courier) {
            $results[$courier] = $this->checkCourier($courier);
        }

        $allHealthy = collect($results)->every(fn ($result) => $result['status'] === 'healthy');

        return response()->json([
            'status' => $allHealthy ? 'healthy' : 'unhealthy',
            'couriers' => $results,
        ], $allHealthy ? 200 : 503);
    }

    /**
     * Ping endpoint for load balancers.
     */
    public function ping(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'timestamp' => now()->toIso8601String(),
        ], 200);
    }

    /**
     * Check individual courier service.
     */
    protected function checkCourier(string $courier): array
    {
        try {
            $config = config("courier.drivers.{$courier}");

            if (! $config) {
                return [
                    'status' => 'unconfigured',
                    'message' => 'Courier not configured',
                ];
            }

            // Check circuit breaker status
            $circuitBreaker = app(DistributedCircuitBreaker::class);
            $metrics = $circuitBreaker->getMetrics($courier);

            $healthStatus = 'healthy';
            if ($metrics['state'] === 'open') {
                $healthStatus = 'unhealthy';
            } elseif ($metrics['failures'] > 0) {
                $healthStatus = 'degraded';
            }

            return [
                'status' => $healthStatus,
                'circuit_breaker' => $metrics,
                'configured' => true,
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'unhealthy',
                'message' => $e->getMessage(),
            ];
        }
    }
}
