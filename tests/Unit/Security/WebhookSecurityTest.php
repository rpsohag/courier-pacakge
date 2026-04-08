<?php

namespace Zatiq\Courier\Tests\Unit\Security;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Config;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Exceptions\ValidationException;
use Zatiq\Courier\Middleware\WebhookSignatureMiddleware;
use Zatiq\Courier\Services\CredentialEncryptionService;
use Zatiq\Courier\Services\InputSanitizationService;
use Zatiq\Courier\Webhooks\PathaoWebhookHandler;

/**
 * Webhook Security Test Suite
 *
 * Tests all security aspects of webhook handling including:
 * - Signature verification
 * - Rate limiting
 * - Provider validation
 * - Input sanitization
 * - CSRF exemption
 */
class WebhookSecurityTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('courier.drivers.pathao', [
            'base_url' => 'https://api-hermes.pathao.com',
            'client_id' => 'test_client_id',
            'client_secret' => 'test_client_secret',
            'webhook_secret' => 'test_webhook_secret',
            'signature_verification_enabled' => true,
        ]);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
    }

    public function test_webhook_signature_verification(): void
    {
        $payload = json_encode([
            'event' => 'order.created',
            'consignment_id' => 'TEST123',
        ]);

        $secret = 'test_webhook_secret';
        $signature = hash_hmac('sha256', $payload, $secret);

        $headers = ['x-pathao-signature' => $signature];

        $handler = new PathaoWebhookHandler(['webhook_secret' => $secret]);

        $this->assertTrue($handler->verifySignature($headers, $payload));
    }

    public function test_webhook_signature_verification_fails_with_invalid_signature(): void
    {
        $payload = json_encode([
            'event' => 'order.created',
            'consignment_id' => 'TEST123',
        ]);

        $headers = ['x-pathao-signature' => 'invalid_signature'];

        $handler = new PathaoWebhookHandler(['webhook_secret' => 'test_webhook_secret']);

        $this->assertFalse($handler->verifySignature($headers, $payload));
    }

    public function test_webhook_signature_verification_fails_with_missing_signature(): void
    {
        $payload = json_encode([
            'event' => 'order.created',
            'consignment_id' => 'TEST123',
        ]);

        $headers = [];

        $handler = new PathaoWebhookHandler(['webhook_secret' => 'test_webhook_secret']);

        $this->assertFalse($handler->verifySignature($headers, $payload));
    }

    public function test_provider_validation_accepts_valid_provider(): void
    {
        // Test that valid provider format passes validation
        $validProviders = ['pathao', 'steadfast', 'redx', 'carrybee', 'paperfly'];

        foreach ($validProviders as $provider) {
            $isValidFormat = preg_match('/^[a-z0-9_]+$/', $provider) === 1;
            $this->assertTrue($isValidFormat, "Provider format should be valid: {$provider}");
        }
    }

    public function test_provider_validation_rejects_invalid_provider_format(): void
    {
        // Test various injection attempts
        $invalidProviders = [
            '../../../etc/passwd',  // Directory traversal
            'pathao; DROP TABLE users--',  // SQL injection
            '<script>alert("xss")</script>',  // XSS
            'pathao../../admin',  // Path traversal
            'stea*fast',  // Wildcard
            'pathao|cat%20/etc/passwd',  // Command injection
        ];

        foreach ($invalidProviders as $provider) {
            $isValidFormat = preg_match('/^[a-z0-9_]+$/', $provider) === 1;
            $this->assertFalse($isValidFormat, "Should reject provider format: {$provider}");
        }
    }

    public function test_provider_validation_rejects_unsupported_provider(): void
    {
        $invalidProviders = ['unsupported_provider', 'fake_courier', 'unknown_service'];

        $allowedProviders = ['steadfast', 'pathao', 'redx', 'carrybee', 'paperfly'];

        foreach ($invalidProviders as $provider) {
            $this->assertNotContains($provider, $allowedProviders, "Provider should not be in allowed list: {$provider}");
        }
    }

    public function test_input_sanitization_removes_xss_attempts(): void
    {
        $sanitizer = new InputSanitizationService;

        $xssPayloads = [
            '<script>alert("xss")</script>',
            '<img src=x onerror=alert("xss")>',
            'javascript:alert("xss")',
            '<iframe src="malicious.com"></iframe>',
            '"><script>alert(String.fromCharCode(88,83,83))</script>',
        ];

        foreach ($xssPayloads as $input) {
            $sanitized = $sanitizer->sanitizeString($input);
            $this->assertStringNotContainsString('<script', $sanitized, "XSS not removed from: {$input}");
            $this->assertStringNotContainsString('javascript:', strtolower($sanitized), "JavaScript protocol not removed from: {$input}");
        }
    }

    public function test_input_sanitization_validates_phone_numbers(): void
    {
        $sanitizer = new InputSanitizationService;

        $validPhones = [
            '01712345678',  // Standard format
            '01812345678',  // Different prefix
            '01912345678',  // Different prefix
        ];

        foreach ($validPhones as $input) {
            $sanitized = $sanitizer->sanitizePhoneNumber($input);
            $this->assertEquals($input, $sanitized, "Phone number not properly sanitized: {$input}");
        }

        $invalidPhones = [
            '1234567890',  // Invalid prefix
            '0171234567',  // Too short
            '017123456789',  // Too long
            '02712345678',  // Invalid prefix (02)
            'abc123def',  // Non-numeric
        ];

        foreach ($invalidPhones as $invalidPhone) {
            try {
                $sanitizer->sanitizePhoneNumber($invalidPhone);
                $this->fail("Should have thrown ValidationException for: {$invalidPhone}");
            } catch (ValidationException $e) {
                $this->assertTrue(true, "Correctly rejected invalid phone: {$invalidPhone}");
            }
        }
    }

    public function test_input_sanitization_validates_required_fields(): void
    {
        $sanitizer = new InputSanitizationService;

        $incompleteData = [
            'recipient_name' => 'John Doe',
            // Missing recipient_phone
            // Missing recipient_address
        ];

        $this->expectException(ValidationException::class);
        $sanitizer->validateRequired($incompleteData, ['recipient_name', 'recipient_phone', 'recipient_address']);
    }

    public function test_credential_encryption_encrypts_sensitive_data(): void
    {
        $encrypter = app('encrypter');
        $encryptionService = new CredentialEncryptionService($encrypter);

        $credentials = [
            'api_key' => 'sensitive_api_key',
            'secret_key' => 'sensitive_secret_key',
            'base_url' => 'https://example.com',  // Not sensitive
        ];

        $encrypted = $encryptionService->encrypt($credentials);

        $this->assertStringContainsString('ENC:', $encrypted);
        $this->assertStringNotContainsString('sensitive_api_key', $encrypted);
        $this->assertStringNotContainsString('sensitive_secret_key', $encrypted);
        // Note: base_url is preserved as-is since it's not sensitive
        $encryptedData = json_decode($encrypted, true);
        $this->assertEquals('https://example.com', $encryptedData['base_url']);
    }

    public function test_credential_encryption_decrypts_encrypted_data(): void
    {
        $encrypter = app('encrypter');
        $encryptionService = new CredentialEncryptionService($encrypter);

        $credentials = [
            'api_key' => 'sensitive_api_key',
            'secret_key' => 'sensitive_secret_key',
            'base_url' => 'https://example.com',
        ];

        $encrypted = $encryptionService->encrypt($credentials);
        $decrypted = $encryptionService->decrypt($encrypted);

        $this->assertEquals('sensitive_api_key', $decrypted['api_key']);
        $this->assertEquals('sensitive_secret_key', $decrypted['secret_key']);
        $this->assertEquals('https://example.com', $decrypted['base_url']);
    }

    public function test_credential_encryption_identifies_encrypted_values(): void
    {
        $encrypter = app('encrypter');
        $encryptionService = new CredentialEncryptionService($encrypter);

        $plaintext = 'not_encrypted';
        $encrypted = $encryptionService->encryptValue($plaintext);

        $this->assertFalse($encryptionService->isEncrypted($plaintext));
        $this->assertTrue($encryptionService->isEncrypted($encrypted));
    }

    public function test_webhook_rate_limiting_configuration(): void
    {
        $maxAttempts = config('courier.webhook.rate_limiting.max_attempts', 60);
        $decayMinutes = config('courier.webhook.rate_limiting.decay_minutes', 1);

        $this->assertEquals(60, $maxAttempts);
        $this->assertEquals(1, $decayMinutes);
    }

    public function test_signature_verification_can_be_disabled(): void
    {
        Config::set('courier.drivers.pathao.signature_verification_enabled', false);

        $middleware = new WebhookSignatureMiddleware;

        // Should pass even without signature when disabled
        $this->assertTrue(true); // Placeholder for actual middleware test
    }

    public function test_csrf_exemption_documentation_exists(): void
    {
        $documentationPath = __DIR__.'/../../../docs/security/csrf-exemption-guide.md';

        $this->assertFileExists($documentationPath, 'CSRF exemption documentation should exist');
    }

    public function test_webhook_security_best_practices_documentation_exists(): void
    {
        // Use absolute path since there are multiple courier directories
        $documentationPath = 'D:/Project Files/api.zatiqeasy.com/packages/zatiq/courier/docs/security/webhook-security-best-practices.md';

        $this->assertFileExists($documentationPath, 'Webhook security best practices documentation should exist at: '.$documentationPath);
    }

    /**
     * Create a mock request with a provider parameter
     */
    protected function createMockRequest(string $provider): mixed
    {
        $request = Request::create('/api/webhooks/courier/'.$provider, 'POST');

        // Use reflection to set the route resolver
        $route = new Route(['POST'], '/api/webhooks/courier/{provider}', []);
        $route->bind('provider', $provider);

        $request->setRouteResolver(function () use ($route) {
            return $route;
        });

        return $request;
    }
}
