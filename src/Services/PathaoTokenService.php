<?php

namespace Zatiq\Courier\Services;

use Illuminate\Support\Facades\Http;
use Zatiq\Courier\Contracts\TokenInterface;
use Zatiq\Courier\Exceptions\ApiException;
use Zatiq\Courier\Models\Token;

/**
 * Pathao Token Service
 *
 * Handles Pathao-specific token operations including authentication,
 * token refresh, and access token management.
 */
class PathaoTokenService
{
    protected array $config;

    protected TokenManagerInterface $tokenManager;

    public function __construct(array $config, TokenManagerInterface $tokenManager)
    {
        $this->config = $config;
        $this->tokenManager = $tokenManager;
    }

    /**
     * Authenticate with Pathao and get an access token
     *
     * @return TokenInterface The obtained token
     *
     * @throws ApiException
     */
    public function authenticate(): TokenInterface
    {
        $response = Http::post($this->getAuthUrl(), [
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'username' => $this->config['username'],
            'password' => $this->config['password'],
            'grant_type' => 'password',
        ]);

        if ($response->failed()) {
            throw ApiException::requestFailed(
                'Pathao authentication failed: '.$response->body(),
                $response->status()
            );
        }

        $data = $response->json();

        if (! isset($data['data']['access_token'])) {
            throw ApiException::requestFailed(
                'Invalid response from Pathao authentication endpoint',
                500
            );
        }

        $tokenData = $data['data'];

        return new Token(
            $tokenData['access_token'],
            $tokenData['refresh_token'] ?? null,
            $tokenData['expires_in'] ?? 3600,
            $tokenData['token_type'] ?? 'Bearer',
            $tokenData['scope'] ?? null
        );
    }

    /**
     * Refresh an expired Pathao access token
     *
     * @param  string  $refreshToken  The refresh token
     * @return TokenInterface The new token
     *
     * @throws ApiException
     */
    public function refreshToken(string $refreshToken): TokenInterface
    {
        $response = Http::post($this->getRefreshUrl(), [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
        ]);

        if ($response->failed()) {
            throw ApiException::requestFailed(
                'Pathao token refresh failed: '.$response->body(),
                $response->status()
            );
        }

        $data = $response->json();

        if (! isset($data['data']['access_token'])) {
            throw ApiException::requestFailed(
                'Invalid response from Pathao token refresh endpoint',
                500
            );
        }

        $tokenData = $data['data'];

        return new Token(
            $tokenData['access_token'],
            $tokenData['refresh_token'] ?? $refreshToken, // Use old refresh token if not provided
            $tokenData['expires_in'] ?? 3600,
            $tokenData['token_type'] ?? 'Bearer',
            $tokenData['scope'] ?? null
        );
    }

    /**
     * Get a valid access token, authenticating or refreshing if necessary
     *
     * @return string The access token
     *
     * @throws ApiException
     */
    public function getAccessToken(): string
    {
        try {
            // Try to get a fresh token from the token manager
            return $this->tokenManager->getFreshAccessToken('pathao');
        } catch (\Exception $e) {
            // If token manager fails, try to authenticate
            $token = $this->authenticate();

            // Store the new token
            $this->tokenManager->storeToken('pathao', $token);

            return $token->getAccessToken();
        }
    }

    /**
     * Check if the current access token is valid
     *
     * @return bool True if token is valid
     */
    public function isAccessTokenValid(): bool
    {
        try {
            $token = $this->tokenManager->getToken('pathao');

            if ($token === null) {
                return false;
            }

            return ! $this->tokenManager->isTokenExpired($token);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Get the authentication URL
     */
    protected function getAuthUrl(): string
    {
        $baseUrl = $this->config['base_url'] ?? 'https://api-hermes.pathao.com';

        return $baseUrl.'/aladdin/api/v1/issue-token';
    }

    /**
     * Get the refresh token URL
     */
    protected function getRefreshUrl(): string
    {
        $baseUrl = $this->config['base_url'] ?? 'https://api-hermes.pathao.com';

        return $baseUrl.'/aladdin/api/v1/refresh-token';
    }
}
