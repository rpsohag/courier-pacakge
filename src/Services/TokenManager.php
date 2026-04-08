<?php

namespace Zatiq\Courier\Services;

use GuzzleHttp\Client;
use Illuminate\Contracts\Cache\Repository as Cache;
use Zatiq\Courier\Contracts\TokenInterface;
use Zatiq\Courier\Contracts\TokenManagerInterface;
use Zatiq\Courier\Exceptions\AuthenticationException;
use Zatiq\Courier\Models\Token;

/**
 * Token Manager Service
 *
 * Manages OAuth2 tokens for courier providers with caching and automatic refresh.
 */
class TokenManager implements TokenManagerInterface
{
    protected Cache $cache;

    protected array $config;

    protected int $defaultCacheTTL = 3600; // 1 hour

    /**
     * Create a new token manager instance
     */
    public function __construct(Cache $cache, array $config = [])
    {
        $this->cache = $cache;
        $this->config = $config;
    }

    /**
     * {@inheritdoc}
     */
    public function getToken(string $provider): ?TokenInterface
    {
        $cachedToken = $this->cache->get($this->getCacheKey($provider));

        if ($cachedToken === null) {
            return null;
        }

        return Token::fromArray($cachedToken);
    }

    /**
     * {@inheritdoc}
     */
    public function storeToken(string $provider, TokenInterface $token): void
    {
        $cacheKey = $this->getCacheKey($provider);
        $tokenData = $token->toArray();

        // Cache until token expiration + buffer time
        $cacheTTL = $token->getExpiresIn() - 300; // 5 minutes before expiration

        if ($cacheTTL > 0) {
            $this->cache->put($cacheKey, $tokenData, $cacheTTL);
        } else {
            // Token is already expired, don't cache it
            $this->cache->forget($cacheKey);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function refreshToken(string $provider): TokenInterface
    {
        $currentToken = $this->getToken($provider);

        if ($currentToken === null || ! $currentToken->hasRefreshToken()) {
            throw AuthenticationException::cannotRefreshToken($provider, 'No refresh token available');
        }

        // Get the provider's refresh configuration
        $refreshConfig = $this->getRefreshConfig($provider);

        if ($refreshConfig === null) {
            throw AuthenticationException::cannotRefreshToken($provider, 'Refresh configuration not found');
        }

        try {
            // Make refresh request
            $newTokenData = $this->makeRefreshRequest($provider, $currentToken->getRefreshToken(), $refreshConfig);

            // Create new token
            $newToken = Token::fromArray($newTokenData);

            // Store new token
            $this->storeToken($provider, $newToken);

            return $newToken;
        } catch (\Exception $e) {
            throw AuthenticationException::tokenRefreshFailed($provider, $e->getMessage());
        }
    }

    /**
     * {@inheritdoc}
     */
    public function isTokenExpired(TokenInterface $token, int $bufferSeconds = 300): bool
    {
        return $token->isExpired($bufferSeconds);
    }

    /**
     * {@inheritdoc}
     */
    public function deleteToken(string $provider): void
    {
        $this->cache->forget($this->getCacheKey($provider));
    }

    /**
     * {@inheritdoc}
     */
    public function getFreshAccessToken(string $provider): string
    {
        $lock = $this->cache->lock("courier_token:{$provider}:refresh", 10);

        try {
            if ($lock->get()) {
                // Double-check after acquiring lock
                $token = $this->getToken($provider);

                if ($token === null) {
                    throw AuthenticationException::tokenNotFound($provider);
                }

                if ($this->isTokenExpired($token)) {
                    if ($token->hasRefreshToken()) {
                        $token = $this->refreshToken($provider);
                    } else {
                        throw AuthenticationException::tokenExpired($provider);
                    }
                }

                return $token->getAccessToken();
            }

            // Wait and retry if lock not acquired
            sleep(1);

            return $this->getFreshAccessToken($provider);
        } finally {
            $lock?->release();
        }
    }

    /**
     * Make a refresh token request to the provider
     *
     * @param  string  $provider  The courier provider name
     * @param  string  $refreshToken  The refresh token
     * @param  array<string, mixed>  $config  The refresh configuration
     * @return array<string, mixed> The new token data
     */
    protected function makeRefreshRequest(string $provider, string $refreshToken, array $config): array
    {
        $timeout = config('courier.timeouts.token_refresh', 30);

        $httpClient = new Client([
            'timeout' => $timeout,
            'verify' => true,
        ]);

        $response = $httpClient->post($config['refresh_url'], [
            'form_params' => [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
                'client_id' => $config['client_id'],
                'client_secret' => $config['client_secret'],
            ],
            'headers' => [
                'Accept' => 'application/json',
            ],
        ]);

        $body = $response->getBody()->getContents();
        $data = json_decode($body, true);

        if ($data === null) {
            throw new \RuntimeException('Invalid JSON response from token refresh endpoint');
        }

        if (! isset($data['access_token'])) {
            throw new \RuntimeException('Access token not found in refresh response');
        }

        return [
            'access_token' => $data['access_token'],
            'refresh_token' => $data['refresh_token'] ?? $refreshToken,
            'token_type' => $data['token_type'] ?? 'Bearer',
            'expires_in' => $data['expires_in'] ?? 3600,
            'scope' => $data['scope'] ?? null,
        ];
    }

    /**
     * Get the cache key for a provider's token
     */
    protected function getCacheKey(string $provider): string
    {
        return "courier_token:{$provider}";
    }

    /**
     * Get the refresh configuration for a provider
     */
    protected function getRefreshConfig(string $provider): ?array
    {
        $configKey = "courier.drivers.{$provider}";

        $driverConfig = config($configKey);

        if ($driverConfig === null) {
            return null;
        }

        // Provider-specific refresh configuration
        return match ($provider) {
            'pathao' => [
                'refresh_url' => ($driverConfig['base_url'] ?? '').'/aladdin/api/v1/refresh-token',
                'client_id' => $driverConfig['client_id'] ?? null,
                'client_secret' => $driverConfig['client_secret'] ?? null,
            ],
            'redx' => [
                'refresh_url' => ($driverConfig['base_url'] ?? '').'/oauth/token',
                'client_id' => $driverConfig['client_id'] ?? null,
                'client_secret' => $driverConfig['client_secret'] ?? null,
            ],
            'carrybee' => [
                'refresh_url' => ($driverConfig['base_url'] ?? '').'/oauth/v2/token',
                'client_id' => $driverConfig['client_id'] ?? null,
                'client_secret' => $driverConfig['client_secret'] ?? null,
            ],
            default => null,
        };
    }
}
