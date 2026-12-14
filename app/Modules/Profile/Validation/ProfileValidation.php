<?php

declare(strict_types=1);

namespace Modules\Profile\Validation;

use CodeIgniter\Shield\Authentication\Passwords;

/**
 * ProfileValidation Class (Biblio Gold Standard Validation Rules)
 *
 * Provides centralized validation rules (`VAL-01`..`VAL-04`) and input normalization for
 * personal profile updates, password changes, email verification, device revocation,
 * account deletion, and profile image uploads.
 *
 * NOTE: `id` and `user_id` are never accepted from POST; they are resolved from the session (`auth()->id()`).
 */
final class ProfileValidation
{
    /**
     * Cleans and trims `"null"` or `"undefined"` string values received via FormData or POST.
     *
     * @param array<string, mixed> $input Raw request fields
     *
     * @return array<string, mixed> Normalized fields
     */
    public static function normalizeInput(array $input): array
    {
        $cleaned = [];
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $cleaned[$key] = $value === [] ? '' : $value;
            } elseif (is_string($value)) {
                $trimmed       = trim($value);
                $cleaned[$key] = in_array(strtolower($trimmed), ['null', 'undefined'], true) ? '' : $trimmed;
            } else {
                $cleaned[$key] = $value;
            }
        }

        return $cleaned;
    }

    /**
     * Returns validation rules for the personal profile form.
     *
     * @param list<string> $allowedGenders Allowed gender codes (e.g. `['male', 'female']`)
     *
     * @return array<string, array<string, mixed>>
     */
    public static function rules(array $allowedGenders = ['male', 'female']): array
    {
        $genderList = implode(',', array_filter(array_map('trim', $allowedGenders))) ?: 'male,female';

        return [
            'first_name' => [
                'label'  => 'Profile.firstName',
                'rules'  => ['required', 'min_length[2]', 'max_length[50]', 'regex_match[/^[\p{L}\p{M}\s.\'-]+$/u]'],
                'errors' => [
                    'required'    => 'Profile.firstName.required',
                    'min_length'  => 'Profile.firstName.min_length',
                    'max_length'  => 'Profile.firstName.max_length',
                    'regex_match' => 'Profile.firstName.regex_match',
                ],
            ],
            'last_name' => [
                'label'  => 'Profile.lastName',
                'rules'  => ['required', 'min_length[2]', 'max_length[50]', 'regex_match[/^[\p{L}\p{M}\s.\'-]+$/u]'],
                'errors' => [
                    'required'    => 'Profile.lastName.required',
                    'min_length'  => 'Profile.lastName.min_length',
                    'max_length'  => 'Profile.lastName.max_length',
                    'regex_match' => 'Profile.lastName.regex_match',
                ],
            ],
            'phone_country_code' => [
                'label'  => 'Profile.phoneCountryCode',
                'rules'  => ['permit_empty', 'max_length[5]', 'regex_match[/^\+?[0-9]{1,4}$/]'],
                'errors' => [
                    'max_length'  => 'Profile.phoneCountryCode.in_list',
                    'regex_match' => 'Profile.phoneCountryCode.in_list',
                ],
            ],
            'phone' => [
                'label'  => 'Profile.phone',
                'rules'  => ['permit_empty', 'min_length[7]', 'max_length[20]', 'regex_match[/^[0-9+\-\s()]+$/]'],
                'errors' => [
                    'min_length'  => 'Profile.phone.min_length',
                    'max_length'  => 'Profile.phone.max_length',
                    'regex_match' => 'Profile.phone.numeric',
                ],
            ],
            'age' => [
                'label'  => 'Profile.age',
                'rules'  => ['permit_empty', 'integer', 'greater_than[0]', 'less_than[150]'],
                'errors' => [
                    'integer'      => 'Profile.validation.age_invalid',
                    'greater_than' => 'Profile.validation.age_invalid',
                    'less_than'    => 'Profile.validation.age_invalid',
                ],
            ],
            'gender' => [
                'label'  => 'Profile.gender',
                'rules'  => ['permit_empty', "in_list[{$genderList}]"],
                'errors' => [
                    'in_list' => 'Profile.validation.gender_invalid',
                ],
            ],
            'country' => [
                'label'  => 'Profile.country',
                'rules'  => ['permit_empty', 'max_length[8]', 'alpha_numeric'],
                'errors' => [
                    'max_length'    => 'Profile.country.invalid',
                    'alpha_numeric' => 'Profile.country.invalid',
                ],
            ],
            'city' => [
                'label'  => 'Profile.city',
                'rules'  => ['permit_empty', 'max_length[20]'],
                'errors' => [
                    'max_length' => 'Profile.city.max_length',
                ],
            ],
            'nationality' => [
                'label'  => 'Profile.nationality',
                'rules'  => ['permit_empty', 'max_length[50]'],
                'errors' => [
                    'max_length' => 'Profile.validation.nationality_max',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for changing the user's password.
     *
     * @param bool $skipCurrentPassword Omit current password verification during Magic Link or passwordless onboarding.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function passwordRules(bool $skipCurrentPassword = false): array
    {
        $minLength       = max(1, (int) (config('Auth')->minimumPasswordLength ?? 8));
        $passwordMaxRule = Passwords::getMaxLengthRule();
        $rules           = [];

        if (! $skipCurrentPassword) {
            $rules['currentPassword'] = [
                'label'  => 'Profile.profile_page.current_password',
                'rules'  => ['required', $passwordMaxRule],
                'errors' => [
                    'required'   => 'Profile.validation.current_password_required',
                    'max_byte'   => 'Auth.errorPasswordTooLongBytes',
                    'max_length' => 'Profile.validation.password_max',
                ],
            ];
        }

        $rules['newPassword'] = [
            'label'  => 'Profile.profile_page.new_password',
            'rules'  => ['required', "min_length[{$minLength}]", $passwordMaxRule],
            'errors' => [
                'required'   => 'Profile.validation.new_password_required',
                'min_length' => 'Profile.validation.new_password_min',
                'max_byte'   => 'Auth.errorPasswordTooLongBytes',
                'max_length' => 'Profile.validation.password_max',
            ],
        ];

        $rules['confirmPassword'] = [
            'label'  => 'Profile.profile_page.new_password_confirm',
            'rules'  => ['required', 'matches[newPassword]'],
            'errors' => [
                'required' => 'Profile.validation.confirm_password_required',
                'matches'  => 'Profile.profile_page.password_mismatch',
            ],
        ];

        return $rules;
    }

    /**
     * Returns file upload validation rules for profile images (2MB max, JPG/PNG/WebP only).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function imageRules(): array
    {
        return [
            'image' => [
                'label'  => 'Profile.profile_image_label',
                'rules'  => [
                    'uploaded[image]',
                    'is_image[image]',
                    'mime_in[image,image/jpg,image/jpeg,image/png,image/webp]',
                    'ext_in[image,jpg,jpeg,png,webp]',
                    'max_size[image,2048]',
                ],
                'errors' => [
                    'uploaded' => 'Profile.invalid_file_upload',
                    'is_image' => 'Profile.invalid_file_upload',
                    'mime_in'  => 'Profile.invalid_file_upload',
                    'ext_in'   => 'Profile.invalid_file_upload',
                    'max_size' => 'Profile.camera_modal.err_file_size',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for requesting an email address change (`requestEmailChange`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function emailChangeRules(): array
    {
        return [
            'new_email' => [
                'label'  => 'Profile.profile_page.new_email',
                'rules'  => ['required', 'max_length[254]', 'valid_email'],
                'errors' => [
                    'required'    => 'Profile.invalid_email',
                    'max_length'  => 'Profile.invalid_email',
                    'valid_email' => 'Profile.invalid_email',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for verifying a 6-digit email verification code (`verifyEmail`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function verifyEmailCodeRules(): array
    {
        return [
            'code' => [
                'label'  => 'Profile.profile_page.enter_code',
                'rules'  => ['required', 'max_length[10]', 'regex_match[/^[0-9]{6}$/]'],
                'errors' => [
                    'required'    => 'Profile.verification_code_required',
                    'max_length'  => 'Profile.profile_page.invalid_code',
                    'regex_match' => 'Profile.profile_page.invalid_code',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for revoking a single active device session (`revokeSingleDevice`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function revokeDeviceRules(): array
    {
        return [
            'deviceId' => [
                'label'  => 'Profile.profile_page.active_devices_title',
                'rules'  => ['required', 'string', 'max_length[80]', 'regex_match[/^(?:dev_[a-f0-9]{16}|rem_[0-9]{1,15})$/]'],
                'errors' => [
                    'required'    => 'Profile.validation.device_id_invalid',
                    'string'      => 'Profile.validation.device_id_invalid',
                    'max_length'  => 'Profile.validation.device_id_invalid',
                    'regex_match' => 'Profile.validation.device_id_invalid',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for account closure confirmation (`deleteMyAccount`).
     * Enforces `currentPassword` when a local password exists, or `confirmIdentity`
     * (account email/username) for passwordless Google OAuth accounts.
     *
     * @param bool $requiresPassword True when user has a local `email_password` secret
     *
     * @return array<string, array<string, mixed>>
     */
    public static function deleteAccountRules(bool $requiresPassword = true): array
    {
        if (! $requiresPassword) {
            return [
                'confirmIdentity' => [
                    'label'  => 'Profile.profile_page.delete_identity_placeholder',
                    'rules'  => ['required', 'string', 'max_length[254]'],
                    'errors' => [
                        'required'   => 'Profile.validation.delete_identity_required',
                        'string'     => 'Profile.validation.delete_identity_required',
                        'max_length' => 'Profile.validation.delete_identity_mismatch',
                    ],
                ],
            ];
        }

        $passwordMaxRule = Passwords::getMaxLengthRule();

        return [
            'currentPassword' => [
                'label'  => 'Profile.profile_page.current_password',
                'rules'  => ['required', 'string', $passwordMaxRule],
                'errors' => [
                    'required'   => 'Profile.validation.current_password_required',
                    'string'     => 'Profile.validation.current_password_required',
                    'max_byte'   => 'Auth.errorPasswordTooLongBytes',
                    'max_length' => 'Profile.validation.password_max',
                ],
            ],
        ];
    }
}
