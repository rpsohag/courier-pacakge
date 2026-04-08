<?php

namespace Zatiq\Courier\Models;

use Zatiq\Courier\Contracts\TokenInterface;

/**
 * Token Model
 *
 * Represents an OAuth2 token with access token, refresh token, and expiration.
 */
class Token implements TokenInterface
{
    protected string $accessToken;

    protected ?string $refreshToken;

    protected string $tokenType;

    protected int $expiresAt;

    protected ?string $scope;

    /**
     * Create a new token instance
     *
     * @param  string  $accessToken  The access token
     * @param  string|null  $refreshToken  The refresh token (optional)
     * @param  int  $expiresIn  Time in seconds until expiration (or unix timestamp if large)
     * @param  string  $tokenType  The token type (default: "Bearer")
     * @param  string|null  $scope  The token scope (optional)
     */
    public function __construct(
        string $accessToken,
        ?string $refreshToken,
        int $expiresIn,
        string $tokenType = 'Bearer',
        ?string $scope = null
    ) {
        $this->accessToken = $accessToken;
        $this->refreshToken = $refreshToken;
        $this->tokenType = $tokenType;
        $this->scope = $scope;

        // If expiresIn is large (looks like a unix timestamp), use it directly
        // Otherwise, treat it as seconds from now
        if ($expiresIn > 1000000000) {
            $this->expiresAt = $expiresIn;
        } else {
            $this->expiresAt = time() + $expiresIn;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getAccessToken(): string
    {
        return $this->accessToken;
    }

    /**
     * {@inheritdoc}
     */
    public function getRefreshToken(): ?string
    {
        return $this->refreshToken;
    }

    /**
     * {@inheritdoc}
     */
    public function getTokenType(): string
    {
        return $this->tokenType;
    }

    /**
     * {@inheritdoc}
     */
    public function getExpiresAt(): int
    {
        return $this->expiresAt;
    }

    /**
     * {@inheritdoc}
     */
    public function getScope(): ?string
    {
        return $this->scope;
    }

    /**
     * {@inheritdoc}
     */
    public function isExpired(int $bufferSeconds = 0): bool
    {
        return time() >= ($this->expiresAt - $bufferSeconds);
    }

    /**
     * {@inheritdoc}
     */
    public function toArray(): array
    {
        return [
            'access_token' => $this->accessToken,
            'refresh_token' => $this->refreshToken,
            'token_type' => $this->tokenType,
            'expires_at' => $this->expiresAt,
            'scope' => $this->scope,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['access_token'],
            $data['refresh_token'] ?? null,
            $data['expires_at'] ?? ($data['expires_in'] ?? 3600),
            $data['token_type'] ?? 'Bearer',
            $data['scope'] ?? null
        );
    }

    /**
     * Check if this token has a refresh token
     */
    public function hasRefreshToken(): bool
    {
        return ! empty($this->refreshToken);
    }

    /**
     * Get the time until expiration in seconds
     */
    public function getExpiresIn(): int
    {
        return max(0, $this->expiresAt - time());
    }
}
