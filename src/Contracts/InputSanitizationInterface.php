<?php

namespace Zatiq\Courier\Contracts;

use Zatiq\Courier\Exceptions\ValidationException;

/**
 * Input Sanitization Interface
 *
 * Provides methods for sanitizing and validating user input to prevent
 * security vulnerabilities like XSS, SQL injection, and data injection.
 */
interface InputSanitizationInterface
{
    /**
     * Sanitize delivery request data
     *
     * @param  array<string, mixed>  $data  The delivery data to sanitize
     * @return array<string, mixed> The sanitized data
     */
    public function sanitizeDeliveryData(array $data): array;

    /**
     * Sanitize a phone number for Bangladesh
     *
     * @param  string  $phone  The phone number to sanitize
     * @return string The sanitized phone number
     *
     * @throws ValidationException
     */
    public function sanitizePhoneNumber(string $phone): string;

    /**
     * Sanitize an address
     *
     * @param  string  $address  The address to sanitize
     * @return string The sanitized address
     */
    public function sanitizeAddress(string $address): string;

    /**
     * Sanitize a string to prevent XSS attacks
     *
     * @param  string  $input  The input string
     * @return string The sanitized string
     */
    public function sanitizeString(string $input): string;

    /**
     * Validate and sanitize numeric input
     *
     * @param  mixed  $value  The value to validate
     * @param  bool  $allowZero  Whether to allow zero as a valid value
     * @return float|null The sanitized numeric value or null if invalid
     */
    public function sanitizeNumeric(mixed $value, bool $allowZero = false): ?float;

    /**
     * Sanitize array input recursively
     *
     * @param  array<mixed>  $input  The input array
     * @return array<mixed> The sanitized array
     */
    public function sanitizeArray(array $input): array;
}
