<?php

declare(strict_types=1);

namespace Modules\Profile\Services;

use CodeIgniter\HTTP\IncomingRequest;
use Modules\Profile\Validation\ProfileValidation;

/**
 * ProfileService (Gold Standard Profile Data Normalization Service)
 *
 * Uses `ProfileValidation::normalizeInput()` for type-safe input normalization,
 * ISO country uppercasing, phone code alignment (`90` without leading `+`),
 * and default fallback resolution when updating user profiles.
 */
final class ProfileService
{
    /**
     * Extracts and normalizes profile form fields from a validated array or HTTP request.
     *
     * @param IncomingRequest|array<string, mixed> $input           Normalized POST array or incoming HTTP request
     * @param object|null                          $existingProfile Existing profile row for fallback values
     *
     * @return array<string, mixed> Normalized profile column data
     */
    public function prepareProfileData(IncomingRequest|array $input, ?object $existingProfile = null): array
    {
        $raw = ProfileValidation::normalizeInput([
            'first_name'         => $this->extractScalar($input, 'first_name'),
            'last_name'          => $this->extractScalar($input, 'last_name'),
            'phone_country_code' => $this->extractScalar($input, 'phone_country_code'),
            'phone'              => $this->extractScalar($input, 'phone'),
            'age'                => $this->extractScalar($input, 'age'),
            'gender'             => $this->extractScalar($input, 'gender'),
            'nationality'        => $this->extractScalar($input, 'nationality'),
            'country'            => $this->extractScalar($input, 'country'),
            'city'               => $this->extractScalar($input, 'city'),
        ]);

        $firstName   = $this->collapseWhitespace((string) $raw['first_name']);
        $lastName    = $this->collapseWhitespace((string) $raw['last_name']);
        $country     = $raw['country'] !== '' ? strtoupper((string) $raw['country']) : 'TR';
        $nationality = $raw['nationality'] !== '' ? strtoupper((string) $raw['nationality']) : $country;
        $rawPhone    = ltrim((string) $raw['phone_country_code'], '+');
        $fallbackCode = ltrim((string) ($existingProfile->phone_country_code ?? '90'), '+');
        $phoneCode   = $rawPhone !== '' ? $rawPhone : ($fallbackCode !== '' ? $fallbackCode : '90');

        return [
            'first_name'         => $firstName,
            'last_name'          => $lastName,
            'full_name'          => trim($firstName . ' ' . $lastName),
            'phone_country_code' => $phoneCode,
            'phone'              => $raw['phone'] !== '' ? (string) $raw['phone'] : null,
            'age'                => $raw['age'] !== '' ? (string) $raw['age'] : null,
            'gender'             => $raw['gender'] !== '' ? (string) $raw['gender'] : null,
            'country'            => $country,
            'city'               => $raw['city'] !== '' ? (string) $raw['city'] : null,
            'nationality'        => $nationality,
        ];
    }

    /**
     * Safely reads a scalar field value from an associative array or `IncomingRequest`.
     * Non-scalar values (e.g. malformed array POST inputs) return an empty string to avoid conversion errors.
     *
     * @param IncomingRequest|array<string, mixed> $input Source array or HTTP request
     * @param string                               $key   Field name
     *
     * @return string
     */
    private function extractScalar(IncomingRequest|array $input, string $key): string
    {
        $value = $input instanceof IncomingRequest
            ? $input->getPost($key)
            : ($input[$key] ?? null);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Trims and collapses consecutive Unicode whitespace characters to a single space.
     *
     * @param string $value Raw string value
     *
     * @return string
     */
    private function collapseWhitespace(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
