<?php

namespace Zatiq\Courier\Services;

use Zatiq\Courier\Contracts\InputSanitizationInterface;
use Zatiq\Courier\Exceptions\ValidationException;

/**
 * Input Sanitization Service
 *
 * Provides comprehensive input sanitization to prevent security vulnerabilities
 * including XSS, SQL injection, and data injection attacks.
 */
class InputSanitizationService implements InputSanitizationInterface
{
    /**
     * Bangladesh phone number patterns
     */
    protected array $phonePatterns = [
        '/^(\+880|880)?1[3-9]\d{8}$/', // +8801712345678 or 8801712345678 or 01712345678
    ];

    /**
     * Maximum lengths for various fields
     */
    protected array $maxFieldLengths = [
        'recipient_name' => 255,
        'recipient_phone' => 15,
        'recipient_address' => 1000,
        'item_description' => 500,
        'note' => 500,
    ];

    /**
     * {@inheritdoc}
     */
    public function sanitizeDeliveryData(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $sanitized[$key] = match ($key) {
                'recipient_name', 'item_description', 'note' => $this->sanitizeString((string) $value),
                'recipient_phone' => $this->sanitizePhoneNumber((string) $value),
                'recipient_address' => $this->sanitizeAddress((string) $value),
                'amount_to_collect', 'item_weight', 'item_quantity' => $this->sanitizeNumeric($value, true),
                'delivery_type', 'item_type' => $this->sanitizeNumeric($value, false),
                default => $this->sanitizeValue($value),
            };
        }

        return $sanitized;
    }

    /**
     * {@inheritdoc}
     */
    public function sanitizePhoneNumber(string $phone): string
    {
        // Remove all non-numeric characters
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);

        if (empty($cleanPhone)) {
            throw ValidationException::invalidPhoneNumber('Phone number cannot be empty');
        }

        // Validate Bangladesh phone number format
        // Should start with 01 followed by 9 digits, or 8801 followed by 9 digits
        if (preg_match('/^01[3-9]\d{8}$/', $cleanPhone)) {
            return $cleanPhone; // Already in correct format (01XXXXXXXXX)
        }

        if (preg_match('/^8801[3-9]\d{8}$/', $cleanPhone)) {
            return $cleanPhone; // Already in correct format (8801XXXXXXXXX)
        }

        throw ValidationException::invalidPhoneNumber(
            "Invalid Bangladesh phone number format: {$phone}. ".
            'Expected format: 01XXXXXXXXX or +8801XXXXXXXXX'
        );
    }

    /**
     * {@inheritdoc}
     */
    public function sanitizeAddress(string $address): string
    {
        $cleanAddress = trim($address);

        if (empty($cleanAddress)) {
            throw ValidationException::missingRequiredField('recipient_address');
        }

        // Remove potential XSS attacks
        $cleanAddress = strip_tags($cleanAddress);

        // Remove excessive whitespace
        $cleanAddress = preg_replace('/\s+/', ' ', $cleanAddress);

        // Truncate if too long
        $maxLength = $this->maxFieldLengths['recipient_address'];
        if (strlen($cleanAddress) > $maxLength) {
            $cleanAddress = substr($cleanAddress, 0, $maxLength);
        }

        return $cleanAddress;
    }

    /**
     * {@inheritdoc}
     */
    public function sanitizeString(string $input): string
    {
        // Remove null bytes
        $cleanString = str_replace("\0", '', $input);

        // Strip HTML and PHP tags
        $cleanString = strip_tags($cleanString);

        // Remove dangerous protocols like javascript:
        $cleanString = preg_replace('/javascript:/i', '', $cleanString);

        // Remove data: URLs that could execute code
        $cleanString = preg_replace('/data:/i', '', $cleanString);

        // Remove vbscript: protocol
        $cleanString = preg_replace('/vbscript:/i', '', $cleanString);

        // Convert special characters to HTML entities
        $cleanString = htmlspecialchars($cleanString, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Remove excessive whitespace
        $cleanString = preg_replace('/\s+/', ' ', trim($cleanString));

        // Check max length for this field
        $maxLength = 255;
        if (strlen($cleanString) > $maxLength) {
            $cleanString = substr($cleanString, 0, $maxLength);
        }

        return $cleanString;
    }

    /**
     * {@inheritdoc}
     */
    public function sanitizeNumeric(mixed $value, bool $allowZero = false): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        // Convert to float
        $numeric = filter_var($value, FILTER_VALIDATE_FLOAT);

        if ($numeric === false) {
            throw ValidationException::invalidFieldValue(
                'Invalid numeric value: '.var_export($value, true)
            );
        }

        // Check if zero is allowed
        if (! $allowZero && $numeric == 0) {
            throw ValidationException::invalidFieldValue(
                'Value cannot be zero'
            );
        }

        // Check for reasonable ranges
        if ($numeric < 0) {
            throw ValidationException::invalidFieldValue(
                'Value cannot be negative'
            );
        }

        if ($numeric > 999999.99) {
            throw ValidationException::invalidFieldValue(
                'Value exceeds maximum allowed amount'
            );
        }

        return $numeric;
    }

    /**
     * {@inheritdoc}
     */
    public function sanitizeArray(array $input): array
    {
        $sanitized = [];

        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $sanitized[$this->sanitizeString($key)] = $this->sanitizeArray($value);
            } elseif (is_string($value)) {
                $sanitized[$this->sanitizeString($key)] = $this->sanitizeString($value);
            } else {
                $sanitized[$this->sanitizeString($key)] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * Sanitize a value based on its type
     *
     * @param  mixed  $value  The value to sanitize
     * @return mixed The sanitized value
     */
    protected function sanitizeValue(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->sanitizeString($value);
        }

        if (is_array($value)) {
            return $this->sanitizeArray($value);
        }

        if (is_numeric($value)) {
            return $this->sanitizeNumeric($value);
        }

        return $value;
    }

    /**
     * Validate required fields are present and not empty
     *
     * @param  array<string, mixed>  $data  The data to validate
     * @param  array<string>  $required  Required field names
     *
     * @throws ValidationException
     */
    public function validateRequired(array $data, array $required): void
    {
        $missing = [];

        foreach ($required as $field) {
            if (! isset($data[$field]) || empty($data[$field])) {
                $missing[] = $field;
            }
        }

        if (! empty($missing)) {
            throw ValidationException::missingRequiredField(implode(', ', $missing));
        }
    }

    /**
     * Set maximum field length
     *
     * @param  string  $field  The field name
     * @param  int  $maxLength  The maximum length
     */
    public function setMaxFieldLength(string $field, int $maxLength): void
    {
        $this->maxFieldLengths[$field] = $maxLength;
    }

    /**
     * Get maximum field length
     *
     * @param  string  $field  The field name
     * @return int|null The maximum length or null if not set
     */
    public function getMaxFieldLength(string $field): ?int
    {
        return $this->maxFieldLengths[$field] ?? null;
    }
}
