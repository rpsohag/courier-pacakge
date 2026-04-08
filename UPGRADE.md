# Upgrade Guide

## Upgrading from 0.x to 1.0

This guide helps you upgrade from version 0.x to 1.0 of the Zatiq/Courier package.

## Breaking Changes

### 1. Configuration Changes

**Before (0.x):**
```php
// config/courier.php
'api_key' => env('STEADFAST_API_KEY', 'default_key'),
```

**After (1.0):**
```php
// config/courier.php
'api_key' => env('STEADFAST_API_KEY'), // No default value for security
```

**Action Required:** Set all credentials in environment variables.

### 2. Webhook Route Changes

**Before (0.x):**
```php
Route::post('webhooks/{provider}', 'WebhookController@handle');
```

**After (1.0):**
```php
Route::prefix('api/webhooks/courier')
    ->middleware(['throttle:webhooks', 'courier.webhook.signature'])
    ->group(function () {
        Route::post('/{provider}', [WebhookController::class, 'handle']);
    });
```

**Action Required:** Update webhook URLs registered with courier providers.

### 3. Circuit Breaker State Management

**Before (0.x):**
```php
// Direct cache access
if ($this->cache->has("circuit_breaker:{$service}:open")) {
    // Circuit is open
}
```

**After (1.0):**
```php
// State-based management
if ($this->getCircuitState($service) === 'open') {
    // Circuit is open
}
```

**Action Required:** No action required if using high-level API.

### 4. Token Management

**Before (0.x):**
```php
// Manual token refresh
$token = $this->config['access_token'];
```

**After (1.0):**
```php
// Automatic token refresh
$token = $tokenManager->getFreshAccessToken('pathao');
```

**Action Required:** Configure refresh tokens for Pathao.

## New Features

### Security Enhancements

1. **Webhook Signature Verification** - Automatic HMAC-SHA256 verification
2. **Input Sanitization** - XSS and SQL injection prevention
3. **Credential Encryption** - Encrypted credential storage
4. **Rate Limiting** - Per-courier and webhook rate limiting

### Performance Improvements

1. **Connection Pooling** - HTTP connection reuse
2. **Memory Management** - Automatic resource cleanup
3. **Bulk Operations** - Batch processing support
4. **Enhanced Caching** - Multiple cache layers

### Reliability Features

1. **Distributed Circuit Breaker** - Multi-server support
2. **Automatic Token Refresh** - OAuth2 token lifecycle management
3. **Health Checks** - Comprehensive monitoring endpoints
4. **Enhanced Error Handling** - Better exception messages

## Migration Steps

### Step 1: Update Dependencies

```bash
composer update zatiq/courier
```

### Step 2: Update Configuration

1. Publish new configuration file:
```bash
php artisan vendor:publish --provider="Zatiq\\Courier\\CourierServiceProvider" --tag="courier-config" --force
```

2. Review and update environment variables:
```bash
# Add new variables
COURIER_CIRCUIT_BREAKER_FAILURE_THRESHOLD=5
COURIER_CIRCUIT_BREAKER_RETRY_TIMEOUT=60
COURIER_RATE_LIMITING_ENABLED=true
```

3. Set all credentials in environment variables (no defaults).

### Step 3: Update Webhook URLs

```bash
# Old webhook URL format
https://your-domain.com/webhooks/pathao

# New webhook URL format
https://your-domain.com/api/webhooks/courier/pathao
```

Update webhook URLs in courier provider dashboards.

### Step 4: Clear Caches

```bash
php artisan config:clear
php artisan cache:clear
php artisan route:clear
php artisan view:clear
```

### Step 5: Test Integration

1. Test basic operations:
```php
Courier::driver('steadfast')->trackOrder('TEST123');
```

2. Test webhooks (if using):
```bash
curl -X POST https://your-domain.com/api/webhooks/courier/pathao \
  -H "Content-Type: application/json" \
  -d '{"consignment_id": "TEST", "status": "pending"}'
```

3. Check health endpoint:
```bash
curl https://your-domain.com/api/health/courier
```

### Step 6: Monitor Logs

```bash
tail -f storage/logs/laravel.log
```

Look for deprecation warnings or errors.

## Feature Deprecations

### Removed Features

1. **Hardcoded API Keys** - No longer supported for security
2. **Direct Cache Access** - Use provided APIs instead
3. **Manual Token Management** - Use TokenManager instead

### Deprecated Features

1. **Old Webhook Routes** - Will be removed in 2.0
2. **Non-state Circuit Breaker** - Use state-based API
3. **Synchronous Token Refresh** - Use TokenManager

## Rollback Plan

If you encounter issues:

### Temporary Rollback

```bash
# Rollback to previous version
composer require zatiq/courier:0.9.0

# Clear caches
php artisan config:clear
php artisan cache:clear
```

### Report Issues

- Create GitHub issue with details
- Include error logs
- Specify Laravel and PHP versions
- Provide steps to reproduce

## Testing Checklist

- [ ] Basic delivery creation works
- [ ] Order tracking works
- [ ] Webhooks are received and verified
- [ ] Circuit breaker functions correctly
- [ ] Token refresh works (for Pathao)
- [ ] Health check endpoint responds
- [ ] Queue jobs process correctly
- [ ] No error logs for normal operations
- [ ] Performance is acceptable

## Post-Upgrade Optimization

After upgrading, consider these optimizations:

### 1. Enable Connection Pooling

Connection pooling is enabled by default. Monitor pool statistics:

```bash
curl https://your-domain.com/api/health/courier/detailed | jq .connection_pools
```

### 2. Configure Rate Limiting

Set appropriate rate limits based on your usage:

```env
COURIER_RATE_LIMITING_MAX_REQUESTS=100
COURIER_RATE_LIMITING_PER_SECONDS=60
```

### 3. Monitor Circuit Breaker

Check circuit breaker status regularly:

```php
use Zatiq\Courier\CircuitBreaker\DistributedCircuitBreaker;

$circuitBreaker = app(DistributedCircuitBreaker::class);
$metrics = $circuitBreaker->getMetrics('steadfast');
```

### 4. Optimize Queue Workers

Configure queue workers for optimal performance:

```bash
# supervisor.conf
[program:laravel-queue]
command=php artisan queue:work --sleep=3 --tries=3 --max-time=3600 --memory=256
autostart=true
autorestart=true
numprocs=3
```

### 5. Set Up Monitoring

Configure health check monitoring:

```bash
# Add to your monitoring system
# Check endpoint every 30 seconds
curl https://your-domain.com/api/health/courier/ping
```

## Support

If you need assistance with the upgrade:

1. **Documentation:** [README.md](README.md)
2. **Troubleshooting:** [docs/troubleshooting/common-issues.md](docs/troubleshooting/common-issues.md)
3. **GitHub Issues:** https://github.com/zatiq/courier/issues
4. **Community:** https://github.com/zatiq/courier/discussions

## Version Compatibility

| Package Version | Laravel Version | PHP Version | Support Status |
|----------------|----------------|-------------|----------------|
| 1.0.x | 10.x, 11.x | 8.4+ | ✅ Latest |
| 0.9.x | 9.x, 10.x | 8.2+ | ⚠️ Maintenance |
| 0.8.x | 8.x, 9.x | 8.1+ | ❌ EOL |

---

**Need Help?** Open a GitHub issue or start a discussion!
