<?php

namespace Zatiq\Courier\Tests\Unit\Services;

use Orchestra\Testbench\TestCase;
use Zatiq\Courier\Contracts\TokenManagerInterface;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Exceptions\AuthenticationException;
use Zatiq\Courier\Models\Token;
use Zatiq\Courier\Services\TokenManager;

/**
 * Token Manager Test Suite
 *
 * Tests token storage, retrieval, expiration checking, and refresh functionality.
 */
class TokenManagerTest extends TestCase
{
    protected TokenManagerInterface $tokenManager;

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
            'username' => 'test@example.com',
            'password' => 'test_password',
            'access_token' => 'test_access_token',
            'refresh_token' => 'test_refresh_token',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->tokenManager = new TokenManager(
            $this->app['cache']->store(),
            config('courier')
        );
    }

    public function test_token_creation(): void
    {
        $token = new Token(
            'test_access_token',
            'test_refresh_token',
            3600, // expires in 1 hour
            'Bearer',
            'read write'
        );

        $this->assertEquals('test_access_token', $token->getAccessToken());
        $this->assertEquals('test_refresh_token', $token->getRefreshToken());
        $this->assertEquals('Bearer', $token->getTokenType());
        $this->assertEquals('read write', $token->getScope());
        $this->assertFalse($token->isExpired());
    }

    public function test_token_expiration_checking(): void
    {
        // Create a token with a far-future expiration date
        $futureTimestamp = time() + 3600; // 1 hour from now
        $token = new Token(
            'test_access_token',
            'test_refresh_token',
            $futureTimestamp,
            'Bearer'
        );

        // Should not be expired yet
        $this->assertFalse($this->tokenManager->isTokenExpired($token), 'Token should not be expired yet');

        // Should be expired with a large buffer
        $this->assertTrue($this->tokenManager->isTokenExpired($token, 7200), 'Token should be expired with large buffer');
    }

    public function test_token_storage_and_retrieval(): void
    {
        $token = new Token(
            'test_access_token',
            'test_refresh_token',
            3600,
            'Bearer',
            'read write'
        );

        // Store the token
        $this->tokenManager->storeToken('pathao', $token);

        // Retrieve the token
        $retrievedToken = $this->tokenManager->getToken('pathao');

        $this->assertNotNull($retrievedToken);
        $this->assertEquals('test_access_token', $retrievedToken->getAccessToken());
        $this->assertEquals('test_refresh_token', $retrievedToken->getRefreshToken());
        $this->assertEquals('Bearer', $retrievedToken->getTokenType());
    }

    public function test_token_deletion(): void
    {
        $token = new Token(
            'test_access_token',
            'test_refresh_token',
            3600,
            'Bearer'
        );

        // Store the token
        $this->tokenManager->storeToken('pathao', $token);

        // Verify it exists
        $this->assertNotNull($this->tokenManager->getToken('pathao'));

        // Delete the token
        $this->tokenManager->deleteToken('pathao');

        // Verify it's gone
        $this->assertNull($this->tokenManager->getToken('pathao'));
    }

    public function test_token_serialization(): void
    {
        $token = new Token(
            'test_access_token',
            'test_refresh_token',
            3600,
            'Bearer',
            'read write'
        );

        $array = $token->toArray();
        $restoredToken = Token::fromArray($array);

        $this->assertEquals($token->getAccessToken(), $restoredToken->getAccessToken());
        $this->assertEquals($token->getRefreshToken(), $restoredToken->getRefreshToken());
        $this->assertEquals($token->getTokenType(), $restoredToken->getTokenType());
        $this->assertEquals($token->getScope(), $restoredToken->getScope());
    }

    public function test_token_with_unix_timestamp_expiration(): void
    {
        // Create token with unix timestamp expiration (far in future)
        $futureTimestamp = time() + 3600;
        $token = new Token(
            'test_access_token',
            'test_refresh_token',
            $futureTimestamp,
            'Bearer'
        );

        $this->assertEquals($futureTimestamp, $token->getExpiresAt());
        $this->assertFalse($token->isExpired());
    }

    public function test_token_without_refresh_token(): void
    {
        $token = new Token(
            'test_access_token',
            null, // No refresh token
            3600,
            'Bearer'
        );

        $this->assertNull($token->getRefreshToken());
        $this->assertFalse($token->hasRefreshToken());
    }

    public function test_get_fresh_access_token_returns_valid_token(): void
    {
        $token = new Token(
            'test_access_token',
            'test_refresh_token',
            3600, // 1 hour
            'Bearer'
        );

        $this->tokenManager->storeToken('pathao', $token);

        $accessToken = $this->tokenManager->getFreshAccessToken('pathao');

        $this->assertEquals('test_access_token', $accessToken);
    }

    public function test_get_fresh_access_token_throws_exception_when_token_not_found(): void
    {
        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Authentication token not found for provider');

        $this->tokenManager->getFreshAccessToken('pathao');
    }

    public function test_expired_token_without_refresh_token_throws_exception(): void
    {
        // Create an already expired token without refresh token
        $token = new Token(
            'test_access_token',
            null, // No refresh token
            0, // Already expired
            'Bearer'
        );

        $this->tokenManager->storeToken('pathao', $token);

        $this->expectException(AuthenticationException::class);

        $this->tokenManager->getFreshAccessToken('pathao');
    }

    public function test_token_get_expires_in(): void
    {
        $token = new Token(
            'test_access_token',
            'test_refresh_token',
            3600, // 1 hour
            'Bearer'
        );

        $expiresInSeconds = $token->getExpiresIn();

        // Should be approximately 3600 seconds (give or take a few seconds for execution time)
        $this->assertGreaterThan(3590, $expiresInSeconds);
        $this->assertLessThanOrEqual(3600, $expiresInSeconds);
    }

    public function test_cache_key_generation(): void
    {
        $reflection = new \ReflectionClass($this->tokenManager);
        $method = $reflection->getMethod('getCacheKey');
        $method->setAccessible(true);

        $cacheKey = $method->invoke($this->tokenManager, 'pathao');

        $this->assertEquals('courier_token:pathao', $cacheKey);
    }

    public function test_token_with_large_expires_in_value(): void
    {
        // Test handling of large expiresIn values that might be unix timestamps
        $largeValue = 2000000000; // Year 2033
        $token = new Token(
            'test_access_token',
            'test_refresh_token',
            $largeValue,
            'Bearer'
        );

        $this->assertEquals($largeValue, $token->getExpiresAt());
    }
}
