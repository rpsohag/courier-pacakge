<?php

namespace Zatiq\Courier\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Zatiq\Courier\Exceptions\WebhookVerificationException;
use Zatiq\Courier\Facades\Courier;

/**
 * Webhook Controller
 *
 * Handles incoming webhook requests from courier providers with proper
 * security validation, rate limiting, and error handling.
 */
class WebhookController
{
    /**
     * Allowed courier providers (whitelist for security)
     */
    protected array $allowedProviders = [
        'steadfast',
        'pathao',
        'redx',
        'carrybee',
        'paperfly',
    ];

    /**
     * Handle incoming webhook from a courier provider
     *
     * @param  Request  $request  The incoming HTTP request
     * @param  string  $provider  The courier provider name
     *
     * @throws WebhookVerificationException
     */
    public function handle(Request $request, string $provider): JsonResponse
    {
        // Validate provider is in whitelist
        if (! in_array($provider, $this->allowedProviders)) {
            return response()->json([
                'success' => false,
                'error' => 'Invalid provider',
                'message' => "Provider '{$provider}' is not supported",
            ], 400);
        }

        try {
            $result = Courier::handleWebhook(
                $provider,
                $request->all(),
                $request->headers->all()
            );

            // Log successful webhook processing
            logger()->info('Courier webhook processed', [
                'provider' => $provider,
                'event' => $result['event'] ?? 'unknown',
                'success' => $result['success'] ?? false,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json($result, 200);
        } catch (WebhookVerificationException $e) {
            // Log security-related failures
            logger()->warning('Courier webhook verification failed', [
                'provider' => $provider,
                'error' => $e->getMessage(),
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'verification_failed',
                'message' => 'Webhook signature verification failed',
            ], 403);
        } catch (\Exception $e) {
            // Log unexpected errors
            logger()->error('Courier webhook processing error', [
                'provider' => $provider,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Don't expose internal errors to external callers
            return response()->json([
                'success' => false,
                'error' => 'processing_error',
                'message' => 'An error occurred while processing the webhook',
            ], 500);
        }
    }
}
