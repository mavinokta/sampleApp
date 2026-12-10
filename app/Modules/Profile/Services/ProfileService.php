<?php

declare(strict_types=1);

namespace Modules\Profile\Services;

use CodeIgniter\HTTP\IncomingRequest;
use Modules\Profile\Validation\ProfileValidation;

/**
 * ProfileService (Gold Standard Profile Data Normalization Service)
 *
 * Uses `ProfileValidation::normalizeInput()` for safe input normalization
 * and default fallback resolution when updating user profiles.
 */
final class ProfileService
{
    /**
     * Extracts and normalizes profile form fields from the incoming request.
     *
     * @param IncomingRequest $request         Current HTTP request
     * @param object|null     $existingProfile Existing profile row for fallback values
     *
     * @return array<string, mixed> Normalized profile column data
     */
    public function prepareProfileData(IncomingRequest $request, ?object $existingProfile = null): array
    {
        $raw = ProfileValidation::normalizeInput([
            'first_name'         => (string) ($request->getPost('first_name') ?? ''),
            'last_name'          => (string) ($request->getPost('last_name') ?? ''),
            'phone_country_code' => (string) ($request->getPost('phone_country_code') ?? ''),
            'phone'              => (string) ($request->getPost('phone') ?? ''),
            'age'                => (string) ($request->getPost('age') ?? ''),
            'gender'             => (string) ($request->getPost('gender') ?? ''),
            'nationality'        => (string) ($request->getPost('nationality') ?? ''),
            'country'            => (string) ($request->getPost('country') ?? ''),
            'city'               => (string) ($request->getPost('city') ?? ''),
        ]);

        $firstName   = (string) $raw['first_name'];
        $lastName    = (string) $raw['last_name'];
        $country     = $raw['country'] !== '' ? (string) $raw['country'] : 'TR';
        $nationality = $raw['nationality'] !== '' ? (string) $raw['nationality'] : $country;
        $phoneCode   = $raw['phone_country_code'] !== ''
            ? (string) $raw['phone_country_code']
            : ((string) ($existingProfile->phone_country_code ?? '+90') ?: '+90');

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
}
