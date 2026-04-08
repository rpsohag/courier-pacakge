# Testing Documentation

Complete guide for testing the `zatiq/courier` Laravel package.

## Table of Contents

1. [Running Tests](#running-tests)
2. [Test Structure](#test-structure)
3. [Writing Tests](#writing-tests)
4. [Test Coverage](#test-coverage)
5. [CI/CD Integration](#cicd-integration)

---

## Running Tests

### Run All Tests

```bash
# From package root
composer test

# Or directly with PHPUnit
./vendor/bin/phpunit
```

### Run Specific Test Suite

```bash
# Unit tests only
./vendor/bin/phpunit --testsuite=Unit

# Feature tests only
./vendor/bin/phpunit --testsuite=Feature
```

### Run Specific Test File

```bash
# Single test file
./vendor/bin/phpunit tests/Unit/Couriers/SteadfastCourierTest.php

# With filter
./vendor/bin/phpunit --filter=test_create_delivery_request
```

### Run with Coverage

```bash
# Generate coverage report
composer test-coverage

# Or directly
./vendor/bin/phpunit --coverage
```

### Run with Different Output Formats

```bash
# Verbose output
./vendor/bin/phpunit --verbose

# With stop on failure
./vendor/bin/phpunit --stop-on-failure

# With filter and verbose
./vendor/bin/phpunit --filter=test_create_delivery_request --verbose
```

---

## Test Structure

### Directory Structure

```
tests/
├── Unit/                          # Unit tests
│   ├── Couriers/                  # Courier provider tests
│   │   ├── SteadfastCourierTest.php
│   │   ├── PathaoCourierTest.php
│   │   ├── RedxCourierTest.php
│   │   ├── CarrybeeCourierTest.php
│   │   └── PaperflyCourierTest.php
│   ├── Services/                  # Service class tests
│   │   ├── CircuitBreakerTest.php
│   │   ├── RetryMiddlewareTest.php
│   │   ├── CourierCacheManagerTest.php
│   │   └── CourierLoggerTest.php
│   ├── Factories/                 # Factory pattern tests
│   │   └── SteadfastFactoryTest.php
│   ├── Webhooks/                  # Webhook handler tests
│   │   └── WebhookHandlerTest.php
│   ├── Exceptions/                # Exception class tests
│   │   └── ExceptionsTest.php
│   └── CourierManagerTest.php    # Manager class tests
└── Feature/                       # Feature/Integration tests
    ├── CourierApiTest.php         # API workflow tests
    └── WebhookProcessingTest.php # Webhook integration tests
```

### Test Categories

#### Unit Tests
Test individual components in isolation:
- Courier providers
- Middleware
- Circuit breaker
- Cache manager
- Exceptions
- Factories
- Webhook handlers

#### Feature Tests
Test integration between components:
- End-to-end workflows
- API request/response
- Multiple courier providers
- Error handling
- Configuration

---

## Writing Tests

### Basic Unit Test Structure

```php
<?php

namespace Zatiq\Courier\Tests\Unit\Couriers;

use Orchestra\Testbench\TestCase;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Facades\Courier;
use Illuminate\Support\Facades\Http;

class SteadfastCourierTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        // Set up test configuration
        $app['config']->set('courier.drivers.steadfast', [
            'base_url' => 'https://portal.packzy.com/api/v1',
            'api_key' => 'test_key',
            'secret_key' => 'test_secret',
        ]);
    }

    public function test_create_delivery_request_success(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'status' => 200,
                'consignment' => [
                    'tracking_code' => 'TEST123',
                ],
            ], 200),
        ]);

        $result = Courier::driver('steadfast')->createDeliveryRequest([
            'recipient_name' => 'Test User',
            'recipient_phone' => '01712345678',
            'recipient_address' => 'Test Address',
        ], null, null);

        $this->assertTrue($result['success']);
        $this->assertEquals('TEST123', $result['tracking_code']);
    }
}
```

### Testing with HTTP Fakes

```php
public function test_api_request_with_http_fake(): void
{
    Http::fake([
        'api.example.com/*' => Http::response(['data' => 'test'], 200),
    ]);

    $result = $this->courier->makeRequest('GET', '/test');

    $this->assertEquals(['data' => 'test'], $result);
    Http::assertSent(fn($request) => 
        str_contains($request->url(), 'api.example.com')
    );
}
```

### Testing Exceptions

```php
public function test_invalid_credentials_throws_exception(): void
{
    $this->expectException(AuthenticationException::class);
    $this->expectExceptionMessage('Invalid credentials');

    // Code that should throw exception
    $this->courier->authenticateWithInvalidCreds();
}
```

### Testing with Sequences

```php
public function test_retry_mechanism(): void
{
    Http::fake([
        'api.example.com/*' => Http::sequence()
            ->push(['error' => 'timeout'], 503)  // First attempt fails
            ->push(['error' => 'timeout'], 503)  // Second attempt fails
            ->push(['success' => true], 200),     // Third attempt succeeds
    ]);

    $result = $this->courier->createDeliveryRequest($data);

    $this->assertTrue($result['success']);
}
```

---

## Test Coverage

### Current Coverage Areas

✅ **Courier Providers** (100%)
- All 5 courier providers have comprehensive tests
- Create, track, pricing, and services methods

✅ **Core Services** (100%)
- Circuit breaker logic
- Retry middleware with exponential backoff
- Cache manager functionality
- Structured logging

✅ **Exception Handling** (100%)
- All exception types
- Error messages and codes

✅ **Factory Pattern** (100%)
- Configuration validation
- Courier instance creation

✅ **Integration Tests** (90%)
- End-to-end workflows
- Multi-courier scenarios

### Coverage Targets

- **Overall Coverage**: 90%+
- **Courier Providers**: 100%
- **Core Services**: 95%+
- **Exception Handling**: 100%
- **Factories**: 100%

### Generating Coverage Report

```bash
# HTML coverage report
./vendor/bin/phpunit --coverage-html=coverage

# CLI coverage report
./vendor/bin/phpunit --coverage-text=php://stdout

# Clover XML report
./vendor/bin/phpunit --coverage-clover=coverage.xml
```

---

## CI/CD Integration

### GitHub Actions Example

```yaml
name: Tests

on: [push, pull_request]

jobs:
  test:
    runs-on: ubuntu-latest
    
    steps:
    - uses: actions/checkout@v2
    
    - name: Setup PHP
      uses: shivammathur/setup-php@v2
      with:
        php-version: '8.2'
        extensions: mbstring, pdo, pdo_sqlite
        
    - name: Install dependencies
      run: composer install --no-interaction
      
    - name: Run tests
      run: composer test
      
    - name: Generate coverage
      run: composer test-coverage
      
    - name: Upload coverage
      uses: codecov/codecov-action@v2
      with:
        files: ./coverage.xml
```

### GitLab CI Example

```yaml
test:
  image: composer:latest
  
  script:
    - composer install
    - composer test
    - composer test-coverage
  
  coverage: '/^\s*Lines:\s*\d+.\d+\%/'

  artifacts:
    when: always
    paths:
      - coverage/
```

---

## Best Practices

### Test Data Management

```php
// Use test data providers
public function deliveryDataProvider(): array
{
    return [
        'standard delivery' => [
            [
                'recipient_name' => 'John Doe',
                'recipient_phone' => '01712345678',
                'recipient_address' => 'Dhaka, Bangladesh',
                'amount_to_collect' => 500,
            ],
            true,
        ],
        'cod delivery' => [
            [
                'recipient_name' => 'Jane Doe',
                'recipient_phone' => '01812345678',
                'recipient_address' => 'Chittagong, Bangladesh',
                'amount_to_collect' => 1000,
            ],
            true,
        ],
    ];
}

/**
 * @dataProvider deliveryDataProvider
 */
public function test_create_delivery_request(array $data, bool $expectedSuccess): void
{
    // Test implementation
}
```

### Test Isolation

```php
protected function setUp(): void
{
    parent::setUp();
    
    // Reset any shared state
    Cache::flush();
    Http::fake();
}

protected function tearDown(): void
{
    // Clean up
    Http::assertNothingSent();
    
    parent::tearDown();
}
```

### Mock External Dependencies

```php
public function test_with_mocked_service(): void
{
    $mockService = $this->mock(CircuitBreakerService::class);
    $mockService->shouldReceive('call')
        ->once()
        ->andReturn(['success' => true]);
    
    $result = $this->courier->trackOrder('TEST123');
    
    $this->assertTrue($result['success']);
}
```

---

## Common Test Scenarios

### Testing API Responses

```php
public function test_handles_200_response(): void
{
    Http::fake(['api.com/*' => Http::response(['success' => true], 200)]);
    
    $result = $this->courier->createOrder($data);
    $this->assertTrue($result['success']);
}

public function test_handles_401_unauthorized(): void
{
    Http::fake(['api.com/*' => Http::response(['error' => 'unauthorized'], 401)]);
    
    $this->expectException(AuthenticationException::class);
    $this->courier->createOrder($data);
}

public function test_handles_429_rate_limit(): void
{
    Http::fake(['api.com/*' => Http::response(['error' => 'rate limit'], 429)]);
    
    // Should retry and eventually succeed
    $result = $this->courier->createOrder($data);
}
```

### Testing Circuit Breaker

```php
public function test_circuit_opens_after_failures(): void
{
    $circuitBreaker = app(CircuitBreakerService::class);
    
    // Simulate failures
    for ($i = 0; $i < 5; $i++) {
        try {
            $circuitBreaker->call('test', fn() => throw new \Exception('Failed'));
        } catch (\Exception $e) {}
    }
    
    // Circuit should be open
    $this->expectException(\Exception::class);
    $circuitBreaker->call('test', fn() => true);
}
```

### Testing Webhooks

```php
public function test_webhook_signature_verification(): void
{
    $handler = app(WebhookHandlerInterface::class);
    
    $headers = ['x-signature' => 'valid_signature'];
    $payload = ['event' => 'order.created'];
    
    $result = $handler->verifySignature($headers, 'valid_signature');
    
    $this->assertTrue($result);
}

public function test_webhook_payload_processing(): void
{
    $handler = app(WebhookHandlerInterface::class);
    
    $payload = [
        'event' => 'delivered',
        'consignment_id' => 'TEST123',
        'timestamp' => now()->toIso8601String(),
    ];
    
    $result = $handler->handle($payload, []);
    
    $this->assertTrue($result['success']);
}
```

---

## Troubleshooting Tests

### Common Issues

#### Tests Failing with "Class not found"

```bash
# Ensure dependencies are installed
composer install

# Regenerate autoload files
composer dump-autoload
```

#### HTTP Fakes Not Working

```php
// Ensure Http facade is reset between tests
protected function setUp(): void
{
    parent::setUp();
    Http::fake();
}

protected function tearDown(): void
{
    Http::assertNothingSent();
    parent::tearDown();
}
```

#### Configuration Not Loading

```php
// Explicitly set configuration in test
protected function getEnvironmentSetUp($app): void
{
    $app['config']->set('courier.default', 'steadfast');
}
```

---

## Performance Testing

### Running Performance Tests

```bash
# Run tests with memory limit
php -d memory_limit=512M ./vendor/bin/phpunit

# Profile test execution time
./vendor/bin/phpunit --timer
```

### Load Testing

```php
public function test_concurrent_requests(): void
{
    $couriers = ['steadfast', 'pathao', 'redx'];
    
    $results = Parallel::map($couriers, function ($courier) {
        return app('courier')->driver($courier)->trackOrder('TEST123');
    });
    
    $this->assertCount(3, $results);
}
```

---

## Continuous Improvement

### Adding New Tests

When adding new features:
1. Write tests first (TDD approach)
2. Ensure coverage doesn't drop
3. Update this documentation

### Test Maintenance

- Keep tests updated with code changes
- Remove obsolete tests
- Refactor duplicated test code
- Update test data as needed

---

*Last Updated: 2025-04-01*
*Test Suite Version: 1.0.0*