<?php

namespace Zatiq\Courier\Contracts;

use Illuminate\Contracts\Encryption\DecryptException;

/**
 * Credential Encryption Interface
 *
 * Provides methods for encrypting and decrypting sensitive courier credentials.
 */
interface CredentialEncryptionInterface
{
    /**
     * Encrypt sensitive credentials
     *
     * @param  array<string, string>  $credentials  The credentials to encrypt
     * @return string The encrypted credentials as a JSON string
     */
    public function encrypt(array $credentials): string;

    /**
     * Decrypt encrypted credentials
     *
     * @param  string  $encrypted  The encrypted credentials JSON string
     * @return array<string, string> The decrypted credentials
     *
     * @throws DecryptException
     */
    public function decrypt(string $encrypted): array;

    /**
     * Encrypt a single credential value
     *
     * @param  string  $value  The value to encrypt
     * @return string The encrypted value
     */
    public function encryptValue(string $value): string;

    /**
     * Decrypt a single credential value
     *
     * @param  string  $encrypted  The encrypted value
     * @return string The decrypted value
     *
     * @throws DecryptException
     */
    public function decryptValue(string $encrypted): string;

    /**
     * Check if a value is encrypted
     *
     * @param  string  $value  The value to check
     * @return bool True if the value appears to be encrypted
     */
    public function isEncrypted(string $value): bool;
}
