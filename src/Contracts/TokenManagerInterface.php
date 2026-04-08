<?php

namespace Zatiq\Courier\Contracts;

use Zatiq\Courier\Exceptions\AuthenticationException;

/**
 * Token Manager Interface
 *
 * Provides methods for managing OAuth2 tokens for courier providers.
 */
interface TokenManagerInterface
{
    /**
     * Get an access token for a provider
     *
     * @param  string  $provider  The courier provider name
     * @return TokenInterface|null The token or null if not found
     */
    public function getToken(string $provider): ?TokenInterface;

    /**
     * Store a token for a provider
     *
     * @param  string  $provider  The courier provider name
     * @param  TokenInterface  $token  The token to store
     */
    public function storeToken(string $provider, TokenInterface $token): void;

    /**
     * Refresh an access token using refresh token
     *
     * @param  string  $provider  The courier provider name
     * @return TokenInterface The new token
     *
     * @throws AuthenticationException
     */
    public function refreshToken(string $provider): TokenInterface;

    /**
     * Check if a token is expired or will expire soon
     *
     * @param  TokenInterface  $token  The token to check
     * @param  int  $bufferSeconds  Buffer time in seconds before actual expiration (default: 300 = 5 minutes)
     * @return bool True if token is expired or will expire soon
     */
    public function isTokenExpired(TokenInterface $token, int $bufferSeconds = 300): bool;

    /**
     * Delete a token for a provider
     *
     * @param  string  $provider  The courier provider name
     */
    public function deleteToken(string $provider): void;

    /**
     * Get a fresh access token, refreshing if necessary
     *
     * @param  string  $provider  The courier provider name
     * @return string The access token
     *
     * @throws AuthenticationException
     */
    public function getFreshAccessToken(string $provider): string;
}
