<?php

namespace Zatiq\Courier\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Zatiq\Courier\Contracts\ExtendedCourierInterface;
use Zatiq\Courier\Contracts\WebhookHandlerInterface;
use Zatiq\Courier\Exceptions\WebhookVerificationException;

/**
 * Webhook Signature Verification Middleware
 *
 * Verifies webhook signatures to ensure requests are genuinely from
 * the courier providers and not tampered with.
 */
class WebhookSignatureMiddleware
{
    /**
     * Handle an incoming request
     *
     * @return mixed
     *
     * @throws WebhookVerificationException
     */
    public function handle(Request $request, Closure $next)
    {
        $provider = $request->route('provider');

        // Skip verification if not configured (development mode)
        if (! $this->isSignatureVerificationEnabled($provider)) {
            return $next($request);
        }

        // Verify the webhook signature
        if (! $this->verifySignature($request, $provider)) {
            throw WebhookVerificationException::invalidSignature($provider);
        }

        return $next($request);
    }

    /**
     * Verify the webhook signature
     */
    protected function verifySignature(Request $request, string $provider): bool
    {
        $payload = $request->getContent();
        $headers = $request->headers->all();

        // Get the signature verification service
        $handler = $this->getWebhookHandler($provider);

        if ($handler === null) {
            // Provider doesn't support webhooks, but that's ok
            return true;
        }

        return $handler->verifySignature($headers, $payload);
    }

    /**
     * Get the webhook handler for a provider
     */
    protected function getWebhookHandler(string $provider): ?WebhookHandlerInterface
    {
        $courier = app('courier')->driver($provider);

        if ($courier instanceof ExtendedCourierInterface) {
            return $courier->getWebhookHandler();
        }

        return null;
    }

    /**
     * Check if signature verification is enabled for a provider
     */
    protected function isSignatureVerificationEnabled(string $provider): bool
    {
        return Config::get("courier.drivers.{$provider}.webhook_signature_enabled", true);
    }
}
