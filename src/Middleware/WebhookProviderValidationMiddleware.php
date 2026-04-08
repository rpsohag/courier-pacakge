<?php

namespace Zatiq\Courier\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Webhook Provider Validation Middleware
 *
 * Validates that the webhook provider parameter is valid and supported.
 * This prevents directory traversal and injection attacks.
 */
class WebhookProviderValidationMiddleware
{
    /**
     * Allowed courier providers
     */
    protected array $allowedProviders = [
        'steadfast',
        'pathao',
        'redx',
        'carrybee',
        'paperfly',
    ];

    /**
     * Handle an incoming request
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $provider = $request->route('provider');

        // Validate provider format (alphanumeric and underscore only)
        if (! $this->isValidProviderFormat($provider)) {
            return response()->json([
                'success' => false,
                'error' => 'invalid_provider_format',
                'message' => 'Invalid provider format',
            ], 400);
        }

        // Validate provider is in whitelist
        if (! $this->isAllowedProvider($provider)) {
            return response()->json([
                'success' => false,
                'error' => 'unsupported_provider',
                'message' => "Provider '{$provider}' is not supported",
                'supported_providers' => $this->allowedProviders,
            ], 400);
        }

        // Validate provider is configured
        if (! $this->isProviderConfigured($provider)) {
            return response()->json([
                'success' => false,
                'error' => 'provider_not_configured',
                'message' => "Provider '{$provider}' is not configured",
            ], 503);
        }

        return $next($request);
    }

    /**
     * Validate provider format to prevent injection attacks
     */
    protected function isValidProviderFormat(?string $provider): bool
    {
        if ($provider === null) {
            return false;
        }

        // Only allow alphanumeric characters and underscores
        // This prevents directory traversal and injection attacks
        return preg_match('/^[a-z0-9_]+$/', $provider) === 1;
    }

    /**
     * Check if provider is in the allowed list
     */
    protected function isAllowedProvider(string $provider): bool
    {
        return in_array($provider, $this->allowedProviders);
    }

    /**
     * Check if provider is configured
     */
    protected function isProviderConfigured(string $provider): bool
    {
        $config = config("courier.drivers.{$provider}");

        return $config !== null && ! empty($config);
    }
}
