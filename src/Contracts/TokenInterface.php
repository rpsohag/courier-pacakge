<?php

namespace Zatiq\Courier\Contracts;

/**
 * Token Interface
 *
 * Represents an OAuth2 token with access token, refresh token, and expiration.
 */
interface TokenInterface
{
    /**
     * Get the access token
     */
    public function getAccessToken(): string;

    /**
     * Get the refresh token (if available)
     */
    public function getRefreshToken(): ?string;

    /**
     * Get the token type (usually "Bearer")
     */
    public function getTokenType(): string;

    /**
     * Get the expiration timestamp
     *
     * @return int Unix timestamp
     */
    public function getExpiresAt(): int;

    /**
     * Get the scope of the token
     */
    public function getScope(): ?string;

    /**
     * Check if the token is expired
     *
     * @param  int  $bufferSeconds  Buffer time in seconds before actual expiration
     * @return bool True if token is expired
     */
    public function isExpired(int $bufferSeconds = 0): bool;

    /**
     * Convert token to array representation
     *
     * @return array<string, mixed>
     */
    public function toArray(): array;

    /**
     * Create token from array representation
     *
     * @param  array<string, mixed>  $data  The token data
     */
    public static function fromArray(array $data): self;
}
