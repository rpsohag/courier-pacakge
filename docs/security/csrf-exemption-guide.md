# CSRF Exemption Guide for Courier Webhooks

## Overview

The Zatiq Courier package receives webhook callbacks from external courier providers (Pathao, Steadfast, RedX, Carrybee, Paperfly). Since these are stateless HTTP POST requests from third-party servers, they **must** be exempt from CSRF protection.

## Why CSRF Exemption is Required

CSRF (Cross-Site Request Forgery) protection is designed for browser-based requests where cookies are automatically sent. Webhooks from courier providers:

1. **Don't use browser cookies** - They use API keys/signatures for authentication
2. **Come from external servers** - Not from user browsers
3. **Are stateless** - Each request is independently authenticated
4. **Use signature verification** - More secure than CSRF tokens for API endpoints

## How to Exempt Courier Webhook Routes

### Option 1: Exempt Specific Route (Recommended)

Add courier webhook routes to the `$except` array in your CSRF middleware:

**File:** `app/Http/Middleware/VerifyCsrfToken.php`

```php
<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        // Exclude courier webhook routes from CSRF verification
        'api/webhooks/courier/*',
    ];
}
```

### Option 2: Exempt All Webhook Routes (Not Recommended)

You can also exempt all webhook routes:

```php
protected $except = [
    'api/webhooks/*',
];
```

⚠️ **Warning:** This will exempt ALL webhook routes from CSRF protection. Only use this if you're sure all webhook routes have proper authentication.

## Security Considerations

### Webhook Signature Verification

CSRF exemption is safe because we use **webhook signature verification** instead:

1. **HMAC Signature Verification** - Each webhook is signed with provider-specific secrets
2. **Timestamp Validation** - Prevents replay attacks
3. **IP Whitelisting** - Optional IP-based access control
4. **Rate Limiting** - Prevents abuse (60 requests/minute per IP)

### Configuration

Enable/disable signature verification per provider in `.env`:

```env
# Enable signature verification (recommended: true)
COURIER_WEBHOOK_SIGNATURE_VERIFICATION_ENABLED=true

# Optional: Restrict webhooks to specific IPs
COURIER_WEBHOOK_ALLOWED_IPS=103.108.68.125,103.108.68.126

# Rate limiting
COURIER_WEBHOOK_RATE_LIMIT_MAX=60
COURIER_WEBHOOK_RATE_LIMIT_DECAY=1
```

## Testing CSRF Exemption

### Test Without Signature (Should Fail)

```bash
curl -X POST http://your-app.com/api/webhooks/courier/pathao \
  -H "Content-Type: application/json" \
  -d '{"event":"test"}'
```

Expected response: `403 Forbidden` (signature verification failed)

### Test With Valid Signature (Should Succeed)

Use the provider's webhook testing tools or simulate with correct signature.

## Troubleshooting

### Webhooks Returning 419/CSRF Token Mismatch

**Problem:** Webhook routes are not exempt from CSRF verification.

**Solution:** Add routes to CSRF exception array as shown in Option 1 above.

### Signature Verification Failing

**Problem:** Webhook signature verification is rejecting valid webhooks.

**Solution:** Check configuration:

1. Verify `webhook_secret` is set correctly in `.env`
2. Check if signature header name matches provider's documentation
3. Ensure request payload isn't modified by middleware before verification

### Rate Limiting Blocking Legitimate Traffic

**Problem:** High-volume webhooks are being rate-limited.

**Solution:** Adjust rate limits in `.env`:

```env
COURIER_WEBHOOK_RATE_LIMIT_MAX=120  # Increase to 120/minute
COURIER_WEBHOOK_RATE_LIMIT_DECAY=1
```

## Best Practices

1. **Always enable signature verification** in production
2. **Use IP whitelisting** when providers have static IP ranges
3. **Monitor webhook failures** via logs for security issues
4. **Test webhook exemption** in development before deploying
5. **Keep webhook secrets secure** - rotate them regularly
6. **Use HTTPS** for all webhook endpoints in production

## Additional Security Resources

- [Webhook Security Best Practices](./webhook-security-best-practices.md)
- [Rate Limiting Configuration](../../README.md#configuration)
- [Troubleshooting Guide](../troubleshooting/common-issues.md)

## Support

If you encounter issues with CSRF exemption or webhook security:

1. Check logs: `storage/logs/laravel.log`
2. Verify configuration: `php artisan config:clear`
3. Test webhook endpoints manually
4. Review security documentation

For additional help, contact security@zatiqeasy.com or open an issue on GitHub.
