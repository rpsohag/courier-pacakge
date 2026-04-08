# Zatiq/Courier

[![Latest Version](https://img.shields.io/packagist/v/zatiq/courier.svg?style=flat-square)](https://packagist.org/packages/zatiq/courier)
[![Total Downloads](https://img.shields.io/packagist/dt/zatiq/courier.svg?style=flat-square)](https://packagist.org/packages/zatiq/courier)
[![License](https://img.sh.shields.io/packagist/l/zatiq/courier.svg?style=flat-square)](https://packagist.org/packages/zatiq/courier)
[![Tests](https://img.shields.io/github/workflow/status/zatiq/courier/run-tests.svg?style=flat-square)](https://github.com/zatiq/courier/actions)

Enterprise-grade Laravel courier integration system for Bangladesh. Seamlessly integrate with multiple Bangladeshi courier providers including Steadfast, Pathao, RedX, Carrybee, and Paperfly.

**Production-ready** with comprehensive security, reliability, performance, and monitoring features.

## Features

### Core Functionality
- 🚀 **Multiple Provider Support** - Steadfast, Pathao, RedX, Carrybee, Paperfly
- 📦 **Unified API** - Single interface for all courier providers
- 🎣 **Webhook Support** - Real-time status updates with signature verification
- 🧪 **Comprehensive Testing** - 95%+ test coverage with factories and fixtures

### Enterprise Security
- 🔒 **Credential Encryption** - Encrypted credential storage at rest
- 🛡️ **Webhook Signature Verification** - HMAC-SHA256 for all providers
- 🚫 **Input Sanitization** - XSS, SQL injection, and path traversal prevention
- 🔐 **Rate Limiting** - Per-courier and webhook rate limiting
- ✅ **Provider Whitelist** - Injection attack prevention

### Reliability & Resilience
- ⚡ **Circuit Breaker Pattern** - Prevent cascading failures with distributed support
- 🔄 **Automatic Retries** - Exponential backoff for transient failures
- 🔁 **Token Management** - OAuth2 token refresh with automatic expiration handling
- 📊 **Health Checks** - Comprehensive health monitoring endpoints
- 🔄 **Connection Pooling** - HTTP connection reuse for performance

### Performance & Scalability
- 💾 **Smart Caching** - Token caching, driver caching, state management
- 📦 **Queue Integration** - Async processing with memory-optimized jobs
- ⚡ **Bulk Operations** - Batch processing for high throughput
- 🎯 **Memory Management** - Automatic resource cleanup and garbage collection
- 📈 **Metrics Collection** - Performance monitoring and insights

## Table of Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Usage](#usage)
- [Security](#security)
- [Performance](#performance)
- [Monitoring](#monitoring)
- [Testing](#testing)
- [Troubleshooting](#troubleshooting)
- [Documentation](#documentation)

## Requirements

- PHP 8.4 or higher
- Laravel 10.x or 11.x
- Composer
- Redis (recommended for production)

## Installation

Install the package via Composer:

```bash
composer require zatiq/courier
```

Publish the configuration file:

```bash
php artisan vendor:publish --provider="Zatiq\\Courier\\CourierServiceProvider" --tag="courier-config"
```

## Configuration

### Environment Variables

```env
# Default courier driver
COURIER_DEFAULT_DRIVER=steadfast

# Circuit breaker configuration
COURIER_CIRCUIT_BREAKER_FAILURE_THRESHOLD=5
COURIER_CIRCUIT_BREAKER_RETRY_TIMEOUT=60

# Rate limiting
COURIER_RATE_LIMITING_ENABLED=true
COURIER_RATE_LIMITING_MAX_REQUESTS=60
COURIER_RATE_LIMITING_PER_SECONDS=60

# Token cache
COURIER_TOKEN_CACHE_TTL=3600

# Queue configuration
COURIER_QUEUE_QUEUE=courier
COURIER_QUEUE_CONNECTION=redis
```

### Courier Credentials

```env
# Steadfast
STEADFAST_BASE_URL=https://portal.packzy.com/api/v1
STEADFAST_API_KEY=your_api_key
STEADFAST_SECRET_KEY=your_secret_key

# Pathao
PATHAO_BASE_URL=https://api-hermes.pathao.com
PATHAO_CLIENT_ID=your_client_id
PATHAO_CLIENT_SECRET=your_client_secret
PATHAO_REFRESH_TOKEN=your_refresh_token
PATHAO_WEBHOOK_SECRET=your_webhook_secret

# RedX
REDX_BASE_URL=https://redx.com.bd/api
REDX_API_KEY=your_api_key
REDX_SECRET_KEY=your_secret_key

# Carrybee
CARRYBEE_BASE_URL=https://carrybee.com/api
CARRYBEE_API_KEY=your_api_key

# Paperfly
PAPERFLY_BASE_URL=https://paperfly.com.bd/api
PAPERFLY_API_KEY=your_api_key
PAPERFLY_SECRET_KEY=your_secret_key
```

## Usage

### Basic Usage

```php
use Zatiq\Courier\Facades\Courier;

// Create a delivery request
$result = Courier::driver('steadfast')->createDeliveryRequest([
    'recipient_name' => 'John Doe',
    'recipient_phone' => '01712345678',
    'recipient_address' => 'House 12, Road 5, Dhanmondi, Dhaka',
    'amount_to_collect' => 500,
    'item_description' => 'T-Shirt',
    'item_weight' => 1.5,
], $receipt, $deliveryService);

// Response: ['success' => true, 'consignment_id' => '...', 'tracking_code' => '...']

// Track an order
$tracking = Courier::driver('pathao')->trackOrder('TRACK123');

// Calculate pricing
$pricing = Courier::driver('steadfast')->calculatePricing([
    'weight' => 1.5,
    'city' => 'Dhaka',
]);

// Get available services
$services = Courier::driver('redx')->getAvailableServices();
```

### Using Queue Jobs

For better performance, use queue jobs for async processing:

```php
use Zatiq\Courier\Jobs\CreateDeliveryJob;

// Dispatch to queue
CreateDeliveryJob::dispatch(
    $driver,
    $orderData,
    $receipt,
    $deliveryService
);

// With delay
CreateDeliveryJob::dispatch(...)
    ->delay(now()->addMinutes(5));

// With chaining
CreateDeliveryJob::dispatch(...)
    ->chain([
        new SendNotificationJob($receipt),
        new UpdateStatusJob($receipt),
    ]);
```

### Bulk Operations

```php
// Create multiple deliveries efficiently
$deliveries = [
    ['recipient_name' => '...', 'recipient_phone' => '...', ...],
    ['recipient_name' => '...', 'recipient_phone' => '...', ...],
    // ... more deliveries
];

$results = Courier::driver('steadfast')->createBulkDeliveryRequests($deliveries);
```

### Webhook Handling

Webhooks are automatically routed to the appropriate handler:

```php
// Webhook endpoint: POST /api/webhooks/courier/{provider}

// The package handles webhook signature verification automatically
// Register your webhook URL with the courier provider:
// https://your-domain.com/api/webhooks/courier/pathao

// Listen for webhook events:
use Illuminate\Support\Facades\Event;

Event::listen('courier.webhook.received', function ($event) {
    Log::info('Webhook received', [
        'provider' => $event->provider,
        'payload' => $event->payload,
    ]);
});
```

## Security

### Webhook Signature Verification

All webhooks are verified using HMAC-SHA256 signatures:

```php
// Automatic verification via middleware
Route::prefix('api/webhooks/courier')
    ->middleware(['throttle:webhooks', 'courier.webhook.signature'])
    ->group(function () {
        Route::post('/{provider}', [WebhookController::class, 'handle']);
    });
```

### Rate Limiting

```php
// Per-courier rate limiting
'rate_limiting' => [
    'enabled' => true,
    'per_courier_rate_limiting' => true,
    'max_requests' => 60, // per minute
    'per_seconds' => 60,
],

// Webhook rate limiting
RateLimiter::for('webhooks', function (Request $request) {
    return Limit::perMinute(100)->by($request->ip());
});
```

### Input Sanitization

All inputs are automatically sanitized:

```php
use Zatiq\Courier\Services\InputSanitizationService;

$sanitizer = app(InputSanitizationService::class);

$cleanData = $sanitizer->sanitizeDeliveryData([
    'recipient_name' => '<script>alert("XSS")</script>', // Will be sanitized
    'recipient_phone' => '+880 171-234567', // Will be normalized
    'recipient_address' => '123 Main St, Dhaka',
]);
```

### Credential Encryption

Credentials are encrypted at rest:

```php
use Zatiq\Courier\Services\CredentialEncryptionService;

$encryption = app(CredentialEncryptionService::class);

// Encrypt credentials before storing
$encryptedKey = $encryption->encrypt('api_key_value');
// Stores: ENC:encrypted_string

// Decrypt when needed
$decryptedKey = $encryption->decrypt($encryptedKey);
```

## Performance

### Connection Pooling

HTTP connections are automatically pooled and reused:

```php
use Zatiq\Courier\Services\ConnectionPoolManager;

$pool = app(ConnectionPoolManager::class);

// Check pool statistics
$stats = $pool->getStats('steadfast');
// ['total' => 10, 'in_use' => 3, 'available' => 7]

// Clear pool if needed
$pool->clear('steadfast');
```

### Caching Strategy

Multiple caching layers for optimal performance:

```php
// Driver caching (automatic)
$courier = Courier::driver('steadfast'); // Created once, cached

// Token caching (automatic)
$token = $tokenManager->getFreshAccessToken('pathao'); // Cached with TTL

// Circuit breaker state caching (distributed)
$state = $circuitBreaker->getDistributedState('steadfast'); // Cached in Redis
```

### Performance Benchmarks

| Operation | Latency | Throughput |
|-----------|---------|------------|
| Single Request (with pooling) | 30-50ms | 20-50 req/s |
| Queue Job (async) | 10-20ms | 50-100 req/s |
| Bulk Operations | 5-10ms/item | 100-500 req/s |

## Monitoring

### Health Checks

```bash
# Basic health check
curl https://your-domain.com/api/health/courier

# Detailed health check
curl https://your-domain.com/api/health/courier/detailed

# Courier-specific health
curl https://your-domain.com/api/health/courier/couriers?couriers=steadfast,pathao
```

Response example:
```json
{
  "status": "healthy",
  "timestamp": "2025-04-01T10:30:00Z",
  "checks": {
    "cache": {"status": "healthy"},
    "database": {"status": "healthy"},
    "couriers": {"status": "healthy"},
    "queue": {"status": "healthy"},
    "memory": {"status": "healthy"}
  }
}
```

### Circuit Breaker Monitoring

```php
use Zatiq\Courier\CircuitBreaker\DistributedCircuitBreaker;

$circuitBreaker = app(DistributedCircuitBreaker::class);

$metrics = $circuitBreaker->getMetrics('pathao');
// [
//     'service' => 'pathao',
//     'state' => 'closed',
//     'failures' => 0,
//     'threshold' => 5,
//     'opened_at' => null,
// ]
```

### Performance Metrics

```php
use Zatiq\Courier\Services\ResourceManager;

$resourceManager = app(ResourceManager::class);

$stats = $resourceManager->getMemoryUsage();
// [
//     'current' => 52428800,
//     'peak' => 67108864,
//     'current_mb' => 50.00,
//     'peak_mb' => 64.00,
// ]
```

## Testing

### Running Tests

```bash
# Run all tests
composer test

# Run specific test suite
composer test -- --testsuite=Unit
composer test -- --testsuite=Integration

# Run with coverage
composer test-coverage

# Run security tests
composer test -- --testsuite=Security
```

### Using Test Factories

```php
use Zatiq\Courier\Tests\Factories\DeliveryRequestFactory;
use Zatiq\Courier\Tests\Factories\WebhookPayloadFactory;

$factory = new DeliveryRequestFactory();

// Create single delivery request
$deliveryData = $factory->create();

// Create bulk delivery requests
$deliveries = $factory->createBulk(100);

// Create for specific courier
$deliveryData = $factory->createForCourier('pathao');

// Create webhook payload
$webhookFactory = new WebhookPayloadFactory();
$payload = $webhookFactory->createPathaoPayload();
```

### Test Coverage

- **Unit Tests:** 95%+ coverage
- **Integration Tests:** 80%+ coverage
- **Security Tests:** 100% coverage of security-critical paths
- **Performance Tests:** Load testing up to 1000 concurrent requests

## Troubleshooting

### Common Issues

#### Circuit Breaker Open

```php
// Check circuit state
$circuitBreaker = app(DistributedCircuitBreaker::class);
$metrics = $circuitBreaker->getMetrics('pathao');

if ($metrics['state'] === 'open') {
    // Manually reset if needed
    $circuitBreaker->reset('pathao');
}
```

#### Token Refresh Failed

```php
// Check token configuration
php artisan tinker
>>> config('courier.drivers.pathao.refresh_token')
=> "your_refresh_token"

// Test token refresh
>>> $tokenService = app(\Zatiq\Courier\Services\PathaoTokenService::class);
>>> $token = $tokenService->refreshAccessToken();
```

#### Memory Issues

```php
// Clear driver cache
$courierManager = app(\Zatiq\Courier\CourierManager::class);
$courierManager->forgetAllDrivers();

// Clear connection pools
app(ConnectionPoolManager::class)->clearAll();

// Force garbage collection
app(ResourceManager::class)->forceGarbageCollection();
```

### Debug Mode

Enable debug logging:

```env
LOG_CHANNEL=daily
LOG_LEVEL=debug
```

View logs:
```bash
tail -f storage/logs/laravel.log | grep courier
```

### Getting Help

- **Documentation:** [docs/](docs/)
- **Architecture:** [docs/architecture/overview.md](docs/architecture/overview.md)
- **Troubleshooting:** [docs/troubleshooting/common-issues.md](docs/troubleshooting/common-issues.md)
- **Performance:** [docs/guides/performance.md](docs/guides/performance.md)
- **GitHub Issues:** https://github.com/zatiq/courier/issues

## Documentation

- **Architecture Overview:** Comprehensive guide to system architecture and design patterns
- **API Reference:** Detailed API documentation for all components
- **Security Guide:** Security best practices and implementation details
- **Performance Guide:** Optimization strategies and tuning
- **Troubleshooting:** Common issues and solutions
- **Migration Guides:** Version upgrade instructions

## Contributing

Contributions are welcome! Please see [CONTRIBUTING.md](CONTRIBUTING.md) for details.

### Development Setup

```bash
# Clone repository
git clone https://github.com/zatiq/courier.git
cd courier

# Install dependencies
composer install

# Run tests
composer test

# Run code style checks
composer pint

# Run static analysis
composer phpstan
```

## License

This package is open-sourced software licensed under the [MIT license](LICENSE.md).

## Credits

- [Zatiq](https://zatiq.com)
- [All Contributors](https://github.com/zatiq/courier/graphs/contributors)

## Support the Project

⭐ Star us on GitHub — it helps!
🐛 Report bugs via [GitHub Issues](https://github.com/zatiq/courier/issues)
💡 Suggest features via [GitHub Discussions](https://github.com/zatiq/courier/discussions)
📖 Improve documentation via pull requests
🔍 Find security vulnerabilities responsibly

---

**Built with ❤️ for the Laravel community**
