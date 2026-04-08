# Zatiq/Courier Package Architecture

## Overview

The Zatiq/Courier package is a Laravel package that provides a unified interface for integrating with multiple courier services in Bangladesh. It implements enterprise-grade patterns for security, reliability, and performance.

## Table of Contents

1. [Core Architecture](#core-architecture)
2. [Design Patterns](#design-patterns)
3. [Component Overview](#component-overview)
4. [Data Flow](#data-flow)
5. [Extension Points](#extension-points)

---

## Core Architecture

### Layered Architecture

The package follows a layered architecture with clear separation of concerns:

```
┌─────────────────────────────────────────┐
│         Application Layer               │
│  (Jobs, Controllers, Event Listeners)   │
└─────────────────────────────────────────┘
                  ↓
┌─────────────────────────────────────────┐
│          Manager Layer                  │
│       (CourierManager)                  │
└─────────────────────────────────────────┘
                  ↓
┌─────────────────────────────────────────┐
│         Provider Layer                  │
│  (AbstractCourier, Courier Providers)   │
└─────────────────────────────────────────┘
                  ↓
┌─────────────────────────────────────────┐
│       Service Layer                     │
│  (TokenManager, ConnectionPool, etc.)   │
└─────────────────────────────────────────┘
                  ↓
┌─────────────────────────────────────────┐
│      Infrastructure Layer               │
│   (Cache, HTTP, Database, etc.)        │
└─────────────────────────────────────────┘
```

---

## Design Patterns

### 1. Manager Pattern

**Location:** `src/CourierManager.php`

The Manager Pattern provides a unified interface for accessing multiple courier implementations.

```php
$courier = CourierManager::driver('steadfast');
$result = $courier->createDeliveryRequest($data, $receipt, $deliveryService);
```

**Benefits:**
- Single entry point for all courier operations
- Driver caching for performance
- Dynamic driver resolution
- Easy testing and mocking

### 2. Factory Pattern

**Location:** `src/Factories/*`

Each courier has a dedicated factory for creating configured instances.

```php
protected function getFactory(string $driver): CourierFactoryInterface
{
    return match ($driver) {
        'steadfast' => new SteadfastFactory,
        'pathao' => new PathaoFactory,
        // ...
    };
}
```

**Benefits:**
- Separates object creation from usage
- Centralized configuration
- Easy to add new couriers
- Testable object creation

### 3. Strategy Pattern

**Location:** `src/CircuitBreaker/States/*`

The Circuit Breaker uses the Strategy Pattern to encapsulate state-specific behavior.

```php
$closedState = new ClosedState(3);
$openState = $closedState->handleFailure(); // Transitions to OpenState
```

**Benefits:**
- Each state is self-contained
- Easy to add new states
- State transitions are explicit
- Single Responsibility Principle

### 4. Template Method Pattern

**Location:** `src/Providers/AbstractCourier.php`

Base classes define the skeleton of algorithms, letting subclasses override specific steps.

```php
abstract class AbstractCourier implements CourierInterface
{
    public function createDeliveryRequest(array $data, ...): array
    {
        $this->validateDeliveryData($data);
        $this->sanitizeInput($data);
        return $this->makeRequest('POST', '/create-delivery', $data);
    }

    abstract protected function getHeaders(): array;
    abstract protected function getDriverName(): string;
}
```

**Benefits:**
- Consistent behavior across providers
- Code reuse
- Enforced structure
- Easy to extend

### 5. Dependency Injection

**Location:** All service classes

All dependencies are injected through constructors, following Inversion of Control (IoC).

```php
public function __construct(
    array $config,
    ?RetryMiddleware $retryMiddleware = null,
    ?CircuitBreakerService $circuitBreaker = null,
    ?CourierLogger $logger = null
) {
    $this->config = $config;
    $this->retryMiddleware = $retryMiddleware ?? app(RetryMiddleware::class);
    // ...
}
```

**Benefits:**
- Loose coupling
- Easy testing
- Flexible configuration
- Better maintainability

---

## Component Overview

### 1. Courier Manager

**Purpose:** Central orchestration point for courier operations.

**Responsibilities:**
- Driver instantiation and caching
- Webhook handling
- Dynamic method dispatching
- Default driver management

### 2. Courier Providers

**Purpose:** Implement courier-specific API integrations.

**Key Classes:**
- `AbstractCourier` - Base class with common functionality
- `SteadfastCourier` - Steadfast API implementation
- `PathaoCourier` - Pathao API implementation
- `RedxCourier` - RedX API implementation
- `CarrybeeCourier` - Carrybee API implementation
- `PaperflyCourier` - Paperfly API implementation

**Common Features:**
- Request validation
- Input sanitization
- Error handling
- Logging
- Retry logic
- Circuit breaker integration

### 3. Circuit Breaker

**Purpose:** Prevent cascading failures and provide resilience.

**Components:**
- `CircuitBreakerService` - Main circuit breaker implementation
- `DistributedCircuitBreaker` - Multi-server circuit breaker
- `ClosedState` - Normal operation
- `OpenState` - Blocking requests
- `HalfOpenState` - Testing recovery

**Features:**
- Configurable failure thresholds
- Automatic recovery testing
- Distributed state management
- Metrics and monitoring

### 4. Token Management

**Purpose:** Handle OAuth2 token lifecycle for Pathao.

**Components:**
- `TokenManager` - Generic token management
- `PathaoTokenService` - Pathao-specific OAuth2
- `Token` - Token value object

**Features:**
- Automatic token refresh
- Token caching
- Expiration handling
- Thread-safe operations

### 5. Security Services

**Purpose:** Protect against common vulnerabilities.

**Components:**
- `WebhookSignatureMiddleware` - Webhook signature verification
- `InputSanitizationService` - Input sanitization
- `CredentialEncryptionService` - Credential encryption

**Features:**
- HMAC-SHA256 signature verification
- XSS prevention
- SQL injection prevention
- Secure credential storage

### 6. Connection Pool Manager

**Purpose:** Optimize HTTP connection reuse.

**Features:**
- Connection pooling
- Automatic cleanup
- Configurable pool size
- Statistics tracking

---

## Data Flow

### Delivery Creation Flow

```
User Request
    ↓
CreateDeliveryJob (Queued)
    ↓
CourierManager::driver()
    ↓
Courier Provider::createDeliveryRequest()
    ↓
validateDeliveryData() → sanitizeInput()
    ↓
CircuitBreaker::call()
    ↓
RetryMiddleware::retry()
    ↓
HTTP Request (with Connection Pool)
    ↓
Response Processing
    ↓
Return Result
```

### Webhook Handling Flow

```
Courier Webhook
    ↓
WebhookSignatureMiddleware (verify signature)
    ↓
WebhookProviderValidationMiddleware (validate provider)
    ↓
RateLimitMiddleware (check rate limits)
    ↓
WebhookController::handle()
    ↓
CourierManager::handleWebhook()
    ↓
Courier Webhook Handler
    ↓
Event Dispatch (if applicable)
    ↓
Response
```

---

## Extension Points

### Adding a New Courier

1. **Create Courier Provider:**

```php
class NewCourier extends AbstractCourier
{
    protected function getHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->config['api_key'],
            'Content-Type' => 'application/json',
        ];
    }

    protected function getDriverName(): string
    {
        return 'new_courier';
    }

    protected function getBaseUrl(): string
    {
        return $this->config['base_url'];
    }
}
```

2. **Create Factory:**

```php
class NewCourierFactory implements CourierFactoryInterface
{
    public function create(array $config): CourierInterface
    {
        return new NewCourier(
            $config,
            app(RetryMiddleware::class),
            app(CircuitBreakerService::class),
            app(CourierLogger::class)
        );
    }
}
```

3. **Register in CourierManager:**

```php
protected function getFactory(string $driver): CourierFactoryInterface
{
    return match ($driver) {
        // ... existing drivers
        'new_courier' => new NewCourierFactory,
        default => throw ConfigurationException::unsupportedDriver($driver),
    };
}
```

4. **Add Configuration:**

```php
// config/courier.php
'drivers' => [
    'new_courier' => [
        'api_key' => env('NEW_COURIER_API_KEY'),
        'base_url' => 'https://api.newcourier.com',
        // ...
    ],
],
```

### Custom Webhook Handlers

```php
use Zatiq\Courier\Contracts\WebhookHandlerInterface;

class CustomWebhookHandler implements WebhookHandlerInterface
{
    public function handle(array $payload, array $headers = []): array
    {
        // Custom webhook processing logic
        return [
            'success' => true,
            'event' => $payload['event_type'] ?? 'unknown',
        ];
    }
}
```

### Custom Middleware

```php
use Zatiq\Courier\Contracts\CourierInterface;

class LoggingDecorator implements CourierInterface
{
    public function __construct(protected CourierInterface $courier)
    {
    }

    public function createDeliveryRequest(array $data, ...): array
    {
        Log::info('Creating delivery', ['data' => $data]);
        $result = $this->courier->createDeliveryRequest($data, ...);
        Log::info('Delivery created', ['result' => $result]);
        return $result;
    }

    // Implement other interface methods...
}
```

---

## Security Architecture

### Defense in Depth

1. **Input Validation** - Validate all input data
2. **Input Sanitization** - Sanitize for XSS, SQL injection
3. **Authentication** - Secure credential handling
4. **Authorization** - Provider whitelist validation
5. **Rate Limiting** - Prevent abuse
6. **Signature Verification** - Webhook authenticity
7. **Encryption** - Credentials at rest
8. **Circuit Breaking** - Prevent cascading failures

### Security Layers

```
┌─────────────────────────────────────────┐
│     Application Security                │
│  (Input Validation, Sanitization)       │
└─────────────────────────────────────────┘
                  ↓
┌─────────────────────────────────────────┐
│     API Security                        │
│  (Authentication, Rate Limiting)        │
└─────────────────────────────────────────┘
                  ↓
┌─────────────────────────────────────────┐
│     Data Security                       │
│  (Encryption, Token Management)         │
└─────────────────────────────────────────┘
                  ↓
┌─────────────────────────────────────────┐
│     Infrastructure Security             │
│  (Webhook Verification, Circuit Breaker)│
└─────────────────────────────────────────┘
```

---

## Performance Architecture

### Optimization Strategies

1. **Connection Pooling** - Reuse HTTP connections
2. **Caching** - Token caching, driver caching
3. **Queue Jobs** - Asynchronous processing
4. **Circuit Breaking** - Fast failure
5. **Retry Logic** - Automatic retry with backoff
6. **Bulk Operations** - Batch processing

### Memory Management

1. **Resource Cleanup** - Automatic resource disposal
2. **Connection Limits** - Prevent memory exhaustion
3. **Driver Caching Control** - Manual cache clearing
4. **Queue Job Optimization** - Memory-aware jobs

---

## Monitoring & Observability

### Logging

- API calls (request/response)
- Circuit breaker state changes
- Token refresh events
- Security events
- Performance metrics

### Metrics

- Request latency
- Error rates
- Circuit breaker state
- Token refresh frequency
- Connection pool usage

### Health Checks

- Courier availability
- API health
- Cache connectivity
- Queue health

---

## Testing Architecture

### Test Suites

1. **Unit Tests** - Individual component testing
2. **Integration Tests** - Component interaction testing
3. **Security Tests** - Vulnerability testing
4. **Performance Tests** - Load and stress testing
5. **Memory Tests** - Memory leak detection

### Test Utilities

- Factories for test data generation
- Fixtures for API responses
- Mock helpers for HTTP requests
- Test doubles for external services

---

## Summary

The Zatiq/Courier package architecture is designed for:

- **Reliability** - Circuit breaker, retry logic, error handling
- **Security** - Multi-layered security approach
- **Performance** - Connection pooling, caching, async processing
- **Maintainability** - Clear separation of concerns, design patterns
- **Extensibility** - Easy to add new couriers and features
- **Testability** - Dependency injection, mocking support

The architecture follows SOLID principles and Laravel best practices, making it a robust foundation for courier integrations in Laravel applications.
