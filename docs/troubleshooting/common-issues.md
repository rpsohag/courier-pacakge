# Troubleshooting Guide

This guide helps you diagnose and resolve common issues when using the Zatiq/Courier package.

## Table of Contents

1. [Authentication Issues](#authentication-issues)
2. [API Request Failures](#api-request-failures)
3. [Webhook Problems](#webhook-problems)
4. [Performance Issues](#performance-issues)
5. [Configuration Problems](#configuration-problems)
6. [Memory Issues](#memory-issues)
7. [Queue Job Failures](#queue-job-failures)

---

## Authentication Issues

### Issue: "Access token not configured for Pathao"

**Symptoms:**
```
Zatiq\Courier\Exceptions\ApiException: Access token not configured for Pathao
```

**Causes:**
1. Missing or empty `access_token` in configuration
2. Token refresh not configured
3. Invalid credentials

**Solutions:**

1. **Check Configuration:**
```php
// config/courier.php
'drivers' => [
    'pathao' => [
        'client_id' => env('PATAO_CLIENT_ID'),
        'client_secret' => env('PATAO_CLIENT_SECRET'),
        'refresh_token' => env('PATAO_REFRESH_TOKEN'),
        'access_token' => env('PATAO_ACCESS_TOKEN'), // Optional
    ],
],
```

2. **Set Environment Variables:**
```bash
PATAO_CLIENT_ID=your_client_id
PATAO_CLIENT_SECRET=your_client_secret
PATAO_REFRESH_TOKEN=your_refresh_token
```

3. **Enable Automatic Token Refresh:**
The package will automatically refresh tokens when configured properly. Ensure your `refresh_token` is valid.

### Issue: "Invalid credentials" error

**Symptoms:**
```
Zatiq\Courier\Exceptions\ApiException: Invalid credentials
HTTP 401 Unauthorized
```

**Solutions:**

1. **Verify API Keys:**
```bash
php artisan tinker
>>> config('courier.drivers.steadfast.api_key')
```

2. **Test API Credentials:**
Make a test request directly to the courier API to verify credentials.

3. **Check Credential Encryption:**
If using encrypted credentials, ensure `APP_KEY` is set correctly:
```bash
php artisan key:generate
```

---

## API Request Failures

### Issue: "Circuit breaker is open" errors

**Symptoms:**
```
Zatiq\Courier\Exceptions\ApiException: The courier service 'pathao' is service unavailable.
HTTP 503 Service Unavailable
```

**Causes:**
1. Too many recent failures (circuit breaker opened)
2. Courier API is actually down
3. Network connectivity issues

**Solutions:**

1. **Wait for Automatic Recovery:**
The circuit breaker will automatically attempt recovery after the configured timeout:
```php
// config/courier.php
'circuit_breaker' => [
    'retry_timeout' => 60, // seconds
],
```

2. **Manually Reset Circuit Breaker:**
```php
use Zatiq\Courier\CircuitBreaker\DistributedCircuitBreaker;

$circuitBreaker = app(DistributedCircuitBreaker::class);
$circuitBreaker->reset('pathao');
```

3. **Check Circuit Breaker Metrics:**
```php
$metrics = $circuitBreaker->getMetrics('pathao');
// Returns: ['state', 'failures', 'threshold', 'opened_at']
```

4. **Adjust Failure Threshold:**
```php
'circuit_breaker' => [
    'failure_threshold' => 5, // Increase threshold
],
```

### Issue: "Rate limit exceeded"

**Symptoms:**
```
Zatiq\Courier\Exceptions\RateLimitException: Too many requests
```

**Solutions:**

1. **Check Rate Limit Configuration:**
```php
'rate_limiting' => [
    'enabled' => true,
    'max_requests' => 60,
    'per_seconds' => 60,
],
```

2. **Implement Exponential Backoff:**
```php
use Illuminate\Support\Facades\Http;

Http::macro('retryWithBackoff', function () {
    return Http::retry(3, function ($attempt) {
        return [100, 250, 500][$attempt] * $attempt;
    });
});
```

3. **Use Queue Jobs with Delay:**
```php
CreateDeliveryJob::dispatch($data)
    ->delay(now()->addSeconds(30));
```

### Issue: "Connection timeout"

**Symptoms:**
```
GuzzleHttp\Exception\ConnectException: cURL error 28: Connection timeout
```

**Solutions:**

1. **Increase Timeout:**
```php
// In AbstractCourier or provider
protected function executeRequest(...): array
{
    $response = Http::timeout(60) // Increase from default 30
        ->send($method, $url, [...]);
}
```

2. **Check Network Connectivity:**
```bash
ping api.steadfast.com
traceroute api.steadfast.com
```

3. **Verify Proxy Settings:**
```php
// config/courier.php
'drivers' => [
    'steadfast' => [
        'proxy' => env('HTTP_PROXY'), // If needed
    ],
],
```

---

## Webhook Problems

### Issue: "Webhook signature verification failed"

**Symptoms:**
```
Zatiq\Courier\Exceptions\WebhookException: Invalid webhook signature
```

**Solutions:**

1. **Verify Webhook Secret:**
```bash
# Check environment variable
echo $PATAO_WEBHOOK_SECRET

# Or check in tinker
php artisan tinker
>>> config('courier.drivers.pathao.webhook_secret')
```

2. **Check Signature Format:**
Different couriers use different signature formats:
- **Pathao:** HMAC-SHA256 hex digest
- **Steadfast:** May use base64-encoded HMAC

3. **Test Signature Verification:**
```php
use Zatiq\Courier\Services\InputSanitizationService;

$payload = json_encode(['test' => 'data']);
$secret = 'your_webhook_secret';
$signature = hash_hmac('sha256', $payload, $secret);

// Compare with received signature
$expected = hash_hmac('sha256', $payload, $secret);
if (hash_equals($expected, $receivedSignature)) {
    // Valid
}
```

4. **Check Webhook URL:**
Ensure the webhook URL is correctly registered with the courier:
```bash
# For Pathao dashboard
Webhook URL: https://your-domain.com/api/webhooks/courier/pathao
```

### Issue: "Webhook not being received"

**Symptoms:**
- Webhook endpoint returns 404
- No webhook logs in Laravel logs

**Solutions:**

1. **Verify Route Registration:**
```bash
php artisan route:list | grep webhook
```

Expected output:
```
POST api/webhooks/courier/{provider}
```

2. **Check CSRF Exemption:**
Webhook routes should be exempt from CSRF:
```php
// app/Http/Middleware/VerifyCsrfToken.php
protected $except = [
    'api/webhooks/*',
];
```

3. **Test Webhook Endpoint:**
```bash
curl -X POST https://your-domain.com/api/webhooks/courier/pathao \
  -H "Content-Type: application/json" \
  -d '{"test": "data"}'
```

4. **Check Rate Limiting:**
```php
// Verify webhook rate limiting is not blocking
'rate_limiting' => [
    'webhooks' => [
        'max_requests' => 100, // Sufficient limit
        'per_seconds' => 60,
    ],
],
```

---

## Performance Issues

### Issue: Slow delivery creation

**Symptoms:**
- Delivery requests taking >5 seconds
- Timeout errors during peak load

**Solutions:**

1. **Enable Connection Pooling:**
Connection pooling is enabled by default. Verify it's working:
```php
use Zatiq\Courier\Services\ConnectionPoolManager;

$pool = app(ConnectionPoolManager::class);
$stats = $pool->getStats('steadfast');
// Should show reused connections
```

2. **Use Queue Jobs:**
Don't create deliveries synchronously:
```php
// Instead of:
$courier->createDeliveryRequest($data, $receipt, $deliveryService);

// Use:
CreateDeliveryJob::dispatch($driver, $data, $receipt, $deliveryService);
```

3. **Enable Bulk Operations:**
```php
// Process multiple deliveries at once
$deliveries = DeliveryRequestFactory::createBulk(50);
foreach (array_chunk($deliveries, 10) as $chunk) {
    BulkCreateDeliveryJob::dispatch($chunk);
}
```

4. **Optimize Database Queries:**
Use eager loading to prevent N+1 queries:
```php
$receipts = DeliveryReceipt::with('deliveryService')->get();
```

### Issue: High memory usage

**Symptoms:**
- Queue jobs consuming excessive memory
- Out of memory errors

**Solutions:**

1. **Monitor Memory Usage:**
```php
use Zatiq\Courier\Services\ResourceManager;

$resourceManager = app(ResourceManager::class);
$stats = $resourceManager->getMemoryUsage();
Log::info('Memory usage', $stats);
```

2. **Clear Driver Cache:**
```php
$courierManager = app(CourierManager::class);
$courierManager->forgetAllDrivers(); // Free memory
```

3. **Process in Batches:**
```php
// Instead of processing 1000 at once
DeliveryReceipt::chunk(100, function ($receipts) {
    foreach ($receipts as $receipt) {
        // Process batch
    }
});
```

4. **Enable Memory Cleanup:**
Queue jobs automatically cleanup resources, but you can force it:
```php
$resourceManager->forceGarbageCollection();
```

---

## Configuration Problems

### Issue: "Driver not found"

**Symptoms:**
```
Zatiq\Courier\Exceptions\ConfigurationException: Unsupported driver: xyz
```

**Solutions:**

1. **Check Driver Name:**
```php
// Correct
$courier = CourierManager::driver('steadfast');

// Incorrect
$courier = CourierManager::driver('Steadfast'); // Case sensitive
$courier = CourierManager::driver('stead_fast'); // Wrong format
```

2. **Verify Driver Configuration:**
```php
// config/courier.php
'drivers' => [
    'steadfast' => [ // Must match driver name
        'api_key' => env('STEADFAST_API_KEY'),
        'secret_key' => env('STEADFAST_SECRET_KEY'),
        'base_url' => 'https://steadfast.com/api',
    ],
],
```

3. **Clear Configuration Cache:**
```bash
php artisan config:clear
php artisan cache:clear
```

### Issue: Environment variables not loading

**Symptoms:**
- Configuration values are null
- Courier credentials missing

**Solutions:**

1. **Verify .env File:**
```bash
# .env
STEADFAST_API_KEY=your_api_key
STEADFAST_SECRET_KEY=your_secret_key
```

2. **Check .env File Location:**
Ensure .env is in the project root, not in the package directory.

3. **Reload Environment:**
```bash
php artisan config:clear
composer dump-autoload
```

4. **Test Environment Variables:**
```bash
php artisan tinker
>>> env('STEADFAST_API_KEY')
=> null # Should show your API key
```

---

## Memory Issues

### Issue: Memory leaks in long-running processes

**Symptoms:**
- Memory usage grows over time
- Queue workers crash with OOM

**Solutions:**

1. **Enable Queue Job Memory Management:**
```php
// Queue jobs automatically cleanup memory
// Verify in CreateDeliveryJob.php
public int $memoryLimit = 128 * 1024 * 1024; // 128MB
```

2. **Restart Queue Workers Regularly:**
```bash
# In supervisor
program:laravel-queue
command=php artisan queue:work --max-jobs=1000 --max-time=3600
```

3. **Monitor Memory Usage:**
```php
use Zatiq\Courier\Services\ResourceManager;

$resourceManager = app(ResourceManager::class);
if ($resourceManager->isMemoryLimitApproaching(0.8)) {
    Log::warning('Memory limit approaching');
    $resourceManager->cleanupIfNeeded();
}
```

4. **Profile Memory Usage:**
```bash
php artisan queue:work --timeout=300 --memory=256
```

---

## Queue Job Failures

### Issue: Jobs failing silently

**Symptoms:**
- Jobs marked as failed in queue
- No error logs

**Solutions:**

1. **Enable Queue Logging:**
```php
// config/queue.php
'connections' => [
    'redis' => [
        'driver' => 'redis',
        // ...
        'after_commit' => true, // Ensure logging happens
    ],
],
```

2. **Check Failed Job Table:**
```bash
php artisan queue:failed

# Retry specific job
php artisan queue:retry {job_id}

# Retry all failed jobs
php artisan queue:retry all
```

3. **Implement Job Failure Handling:**
```php
class CreateDeliveryJob implements ShouldQueue
{
    public function failed(Throwable $exception): void
    {
        Log::error('Delivery job failed', [
            'driver' => $this->driver,
            'error' => $exception->getMessage(),
        ]);
    }
}
```

4. **Configure Queue Job Retries:**
```php
class CreateDeliveryJob implements ShouldQueue
{
    public int $tries = 3; // Retry 3 times
    public int $timeout = 120; // 2 minutes max
}
```

### Issue: Jobs stuck in pending state

**Symptoms:**
- Jobs not processing
- Queue backlog growing

**Solutions:**

1. **Check Queue Worker Status:**
```bash
ps aux | grep "queue:work"
```

2. **Restart Queue Workers:**
```bash
# If using supervisord
supervisorctl restart laravel-queue:*

# Or manually
php artisan queue:restart
```

3. **Verify Queue Connection:**
```bash
php artisan queue:work --queue=default,courier
```

4. **Check Queue Driver:**
```bash
# .env
QUEUE_CONNECTION=redis # Ensure using persistent driver
```

---

## Getting Help

If you're still experiencing issues:

1. **Check Logs:**
```bash
tail -f storage/logs/laravel.log
```

2. **Enable Debug Mode:**
```bash
# .env
APP_DEBUG=true
```

3. **Run Diagnostics:**
```bash
php artisan courier:diagnose
```

4. **Check GitHub Issues:**
https://github.com/zatiq/courier/issues

5. **Create Bug Report:**
Include:
- Laravel version
- Package version
- Error message
- Stack trace
- Configuration (sanitized)
- Steps to reproduce

---

## Prevention

### Best Practices

1. **Monitor Health:**
   - Set up health check endpoints
   - Monitor circuit breaker states
   - Track error rates

2. **Test Thoroughly:**
   - Use test factories
   - Mock external APIs in tests
   - Test error scenarios

3. **Configure Properly:**
   - Use environment variables
   - Set appropriate timeouts
   - Configure rate limits

4. **Handle Errors:**
   - Implement retry logic
   - Use circuit breakers
   - Log errors appropriately

5. **Optimize Performance:**
   - Use queue jobs
   - Enable connection pooling
   - Process in batches
