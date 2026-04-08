<?php

namespace Zatiq\Courier\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Zatiq\Courier\Contracts\CredentialEncryptionInterface;

/**
 * Credential Encryption Service
 *
 * Handles encryption and decryption of sensitive courier credentials
 * using Laravel's encryption facilities.
 */
class CredentialEncryptionService implements CredentialEncryptionInterface
{
    protected Encrypter $encrypter;

    protected array $sensitiveKeys = [
        'api_key',
        'secret_key',
        'client_secret',
        'password',
        'access_token',
        'refresh_token',
        'webhook_secret',
        'private_key',
        'authorization',
    ];

    public function __construct(Encrypter $encrypter)
    {
        $this->encrypter = $encrypter;
    }

    /**
     * {@inheritdoc}
     */
    public function encrypt(array $credentials): string
    {
        // Encrypt sensitive fields
        $encrypted = [];

        foreach ($credentials as $key => $value) {
            if ($this->isSensitiveKey($key) && ! empty($value)) {
                $encrypted[$key] = $this->encryptValue($value);
            } else {
                $encrypted[$key] = $value;
            }
        }

        return json_encode($encrypted);
    }

    /**
     * {@inheritdoc}
     */
    public function decrypt(string $encrypted): array
    {
        $decoded = json_decode($encrypted, true);

        if (! is_array($decoded)) {
            throw new \InvalidArgumentException('Invalid encrypted credentials format');
        }

        // Decrypt sensitive fields
        $decrypted = [];

        foreach ($decoded as $key => $value) {
            if ($this->isSensitiveKey($key) && ! empty($value)) {
                try {
                    $decrypted[$key] = $this->decryptValue($value);
                } catch (\Exception $e) {
                    // Value might not be encrypted (legacy data)
                    $decrypted[$key] = $value;
                }
            } else {
                $decrypted[$key] = $value;
            }
        }

        return $decrypted;
    }

    /**
     * {@inheritdoc}
     */
    public function encryptValue(string $value): string
    {
        try {
            // Add a prefix to identify encrypted values
            return 'ENC:'.$this->encrypter->encrypt($value);
        } catch (\Exception $e) {
            throw new \RuntimeException("Failed to encrypt credential value: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function decryptValue(string $encrypted): string
    {
        // Check if value has the encryption prefix
        if (! str_starts_with($encrypted, 'ENC:')) {
            // Try to decrypt anyway (legacy compatibility)
            return $this->encrypter->decrypt($encrypted);
        }

        try {
            $actualEncrypted = substr($encrypted, 4); // Remove 'ENC:' prefix

            return $this->encrypter->decrypt($actualEncrypted);
        } catch (\Exception $e) {
            throw new \RuntimeException("Failed to decrypt credential value: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function isEncrypted(string $value): bool
    {
        // Check for our encryption prefix
        if (str_starts_with($value, 'ENC:')) {
            return true;
        }

        // Try to decrypt - if it fails, it's probably not encrypted
        try {
            $this->encrypter->decrypt($value);

            return true;
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Check if a key should be treated as sensitive
     *
     * @param  string  $key  The credential key name
     * @return bool True if the key is sensitive
     */
    protected function isSensitiveKey(string $key): bool
    {
        return in_array(strtolower($key), $this->sensitiveKeys);
    }

    /**
     * Get the list of sensitive credential keys
     *
     * @return array<string> List of sensitive keys
     */
    public function getSensitiveKeys(): array
    {
        return $this->sensitiveKeys;
    }

    /**
     * Add a custom sensitive key
     *
     * @param  string  $key  The key to mark as sensitive
     */
    public function addSensitiveKey(string $key): void
    {
        if (! in_array(strtolower($key), $this->sensitiveKeys)) {
            $this->sensitiveKeys[] = strtolower($key);
        }
    }

    /**
     * Remove a key from the sensitive list
     *
     * @param  string  $key  The key to remove
     */
    public function removeSensitiveKey(string $key): void
    {
        $this->sensitiveKeys = array_filter(
            $this->sensitiveKeys,
            fn ($k) => $k !== strtolower($key)
        );
    }
}
