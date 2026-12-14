<?php

declare(strict_types=1);

namespace Modules\UserMng\Validation;

use CodeIgniter\Shield\Authentication\Passwords;

/**
 * UserMngValidation Class (Biblio Gold Standard Validation Rules)
 *
 * Provides centralized validation rules and input normalization for user creation (`save`),
 * profile updates (`updateProfile`), administrator notes (`updateNotes`),
 * password changes (`changePassword`), and profile image uploads (`updateProfileImage`).
 */
final class UserMngValidation
{
    /**
     * Cleans and trims `"null"` or `"undefined"` string values received via FormData or POST.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $cleaned = [];
        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $cleaned[$key] = $value === [] ? '' : $value;
            } elseif (is_string($value)) {
                $trimmed = trim($value);
                if (in_array(strtolower($trimmed), ['null', 'undefined'], true)) {
                    $cleaned[$key] = '';
                } else {
                    $cleaned[$key] = $trimmed;
                }
            } else {
                $cleaned[$key] = $value;
            }
        }

        return $cleaned;
    }

    /**
     * Returns validation rules for creating a new user (`UserMngAddController::save`).
     *
     * @param list<string> $allowedGroups
     *
     * @return array<string, array<string, mixed>>
     */
    public static function createRules(array $allowedGroups = []): array
    {
        $tables          = config('Auth')->tables;
        $usersTable      = $tables['users'] ?? 'shield_users';
        $identitiesTable = $tables['identities'] ?? 'shield_auth_identities';
        $cleanGroups     = array_values(array_filter(array_map('trim', $allowedGroups)));
        if ($cleanGroups === []) {
            $groupRules  = ['required', 'in_list[__none__]'];
            $groupErrors = [
                'required' => 'UserMng.validation.groups.invalid',
                'in_list'  => 'UserMng.validation.groups.invalid',
            ];
        } else {
            $groupList   = implode(',', $cleanGroups);
            $groupRules  = ['permit_empty', "in_list[{$groupList}]"];
            $groupErrors = [
                'in_list' => 'UserMng.validation.groups.invalid',
            ];
        }
        $minLength       = max(1, (int) (config('Auth')->minimumPasswordLength ?? 8));
        $passwordMaxRule = Passwords::getMaxLengthRule();

        return [
            'username' => [
                'label'  => 'UserMng.username',
                'rules'  => [
                    'required',
                    'min_length[3]',
                    'max_length[30]',
                    'regex_match[/\A[a-zA-Z0-9\.]+\z/]',
                    "is_unique[{$usersTable}.username]",
                ],
                'errors' => [
                    'required'    => 'UserMng.addmodul.username_required',
                    'min_length'  => 'UserMng.addmodul.username_required',
                    'max_length'  => 'UserMng.addmodul.username_required',
                    'regex_match' => 'UserMng.username_invalid_chars',
                    'is_unique'   => 'UserMng.username_taken',
                ],
            ],
            'email' => [
                'label'  => 'UserMng.email',
                'rules'  => [
                    'required',
                    'max_length[254]',
                    'valid_email',
                    "is_unique[{$identitiesTable}.secret]",
                ],
                'errors' => [
                    'required'    => 'UserMng.validation.email.required',
                    'max_length'  => 'UserMng.validation.email.maxLength',
                    'valid_email' => 'UserMng.validation.email.valid',
                    'is_unique'   => 'UserMng.validation.email.unique',
                ],
            ],
            'password' => [
                'label'  => 'UserMng.password',
                'rules'  => ['required', "min_length[{$minLength}]", $passwordMaxRule],
                'errors' => [
                    'required'   => 'UserMng.addmodul.password_required',
                    'min_length' => 'UserMng.addmodul.password_required',
                    'max_byte'   => 'Auth.errorPasswordTooLongBytes',
                    'max_length' => 'UserMng.password_max_length',
                ],
            ],
            'password_confirm' => [
                'label'  => 'UserMng.password_confirm',
                'rules'  => ['required', 'matches[password]'],
                'errors' => [
                    'required' => 'UserMng.addmodul.password_confirm_required',
                    'matches'  => 'UserMng.addmodul.password_confirm_matches',
                ],
            ],
            'first_name' => [
                'label'  => 'UserMng.name',
                'rules'  => ['required', 'min_length[2]', 'max_length[50]', 'regex_match[/^[\p{L}\p{M}\s.\'-]+$/u]'],
                'errors' => [
                    'required'    => 'UserMng.validation.firstName.required',
                    'min_length'  => 'UserMng.validation.firstName.minLength',
                    'max_length'  => 'UserMng.validation.firstName.maxLength',
                    'regex_match' => 'UserMng.validation.firstName.regex_match',
                ],
            ],
            'last_name' => [
                'label'  => 'UserMng.lastName',
                'rules'  => ['required', 'min_length[2]', 'max_length[50]', 'regex_match[/^[\p{L}\p{M}\s.\'-]+$/u]'],
                'errors' => [
                    'required'    => 'UserMng.validation.lastName.required',
                    'min_length'  => 'UserMng.validation.lastName.minLength',
                    'max_length'  => 'UserMng.validation.lastName.maxLength',
                    'regex_match' => 'UserMng.validation.lastName.regex_match',
                ],
            ],
            'group' => [
                'label'  => 'UserMng.user_group',
                'rules'  => $groupRules,
                'errors' => $groupErrors,
            ],
            'active' => [
                'label'  => 'UserMng.status',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false]'],
                'errors' => [
                    'in_list' => 'UserMng.validation.status.invalid',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for updating a user profile (`UserMngProfileController::updateProfile`).
     *
     * @param list<string> $allowedGenders
     *
     * @return array<string, array<string, mixed>>
     */
    public static function profileUpdateRules(array $allowedGenders = ['male', 'female']): array
    {
        $genderList = implode(',', array_filter(array_map('trim', $allowedGenders))) ?: 'male,female';

        return [
            'first_name' => [
                'label'  => 'UserMng.name',
                'rules'  => ['required', 'min_length[2]', 'max_length[50]', 'regex_match[/^[\p{L}\p{M}\s.\'-]+$/u]'],
                'errors' => [
                    'required'    => 'UserMng.validation.firstName.required',
                    'min_length'  => 'UserMng.validation.firstName.minLength',
                    'max_length'  => 'UserMng.validation.firstName.maxLength',
                    'regex_match' => 'UserMng.validation.firstName.regex_match',
                ],
            ],
            'last_name' => [
                'label'  => 'UserMng.lastName',
                'rules'  => ['required', 'min_length[2]', 'max_length[50]', 'regex_match[/^[\p{L}\p{M}\s.\'-]+$/u]'],
                'errors' => [
                    'required'    => 'UserMng.validation.lastName.required',
                    'min_length'  => 'UserMng.validation.lastName.minLength',
                    'max_length'  => 'UserMng.validation.lastName.maxLength',
                    'regex_match' => 'UserMng.validation.lastName.regex_match',
                ],
            ],
            'phone_country_code' => [
                'label'  => 'UserMng.phone_country_code',
                'rules'  => ['permit_empty', 'max_length[5]', 'regex_match[/^\+?[0-9]{1,4}$/]'],
                'errors' => [
                    'max_length'  => 'UserMng.validation.phoneCountryCode.invalid',
                    'regex_match' => 'UserMng.validation.phoneCountryCode.invalid',
                ],
            ],
            'phone' => [
                'label'  => 'UserMng.phone',
                'rules'  => ['permit_empty', 'min_length[7]', 'max_length[20]', 'regex_match[/^[0-9+\-\s()]+$/]'],
                'errors' => [
                    'min_length'  => 'UserMng.validation.phone.minLength',
                    'max_length'  => 'UserMng.validation.phone.maxLength',
                    'regex_match' => 'UserMng.validation.phone.numeric',
                ],
            ],
            'age' => [
                'label'  => 'UserMng.age',
                'rules'  => ['permit_empty', 'integer', 'greater_than[0]', 'less_than[150]'],
                'errors' => [
                    'integer'      => 'UserMng.validation.age.numeric',
                    'greater_than' => 'UserMng.validation.age.min',
                    'less_than'    => 'UserMng.validation.age.max',
                ],
            ],
            'gender' => [
                'label'  => 'UserMng.gender',
                'rules'  => ['permit_empty', "in_list[{$genderList}]"],
                'errors' => [
                    'in_list' => 'UserMng.validation.gender.invalid',
                ],
            ],
            'country' => [
                'label'  => 'UserMng.country',
                'rules'  => ['permit_empty', 'max_length[8]', 'alpha_numeric'],
                'errors' => [
                    'max_length'    => 'UserMng.validation.country.invalid',
                    'alpha_numeric' => 'UserMng.validation.country.invalid',
                ],
            ],
            'city' => [
                'label'  => 'UserMng.city',
                'rules'  => ['permit_empty', 'max_length[20]'],
                'errors' => [
                    'max_length' => 'UserMng.validation.city.maxLength',
                ],
            ],
            'nationality' => [
                'label'  => 'UserMng.nationality',
                'rules'  => ['permit_empty', 'max_length[50]'],
                'errors' => [
                    'max_length' => 'UserMng.validation.nationality.maxLength',
                ],
            ],
            'active' => [
                'label'  => 'UserMng.status',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false]'],
                'errors' => [
                    'in_list' => 'UserMng.validation.status.invalid',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for changing a user's password (`UserMngSecurityController::changePassword`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function passwordRules(): array
    {
        $minLength       = max(1, (int) (config('Auth')->minimumPasswordLength ?? 8));
        $passwordMaxRule = Passwords::getMaxLengthRule();

        return [
            'newPassword' => [
                'label'  => 'UserMng.security.new_password',
                'rules'  => ['required', "min_length[{$minLength}]", $passwordMaxRule],
                'errors' => [
                    'required'   => 'UserMng.password_new_req',
                    'min_length' => 'UserMng.password_min_length',
                    'max_byte'   => 'Auth.errorPasswordTooLongBytes',
                    'max_length' => 'UserMng.password_max_length',
                ],
            ],
            'confirmPassword' => [
                'label'  => 'UserMng.security.confirm_password',
                'rules'  => ['required', 'matches[newPassword]'],
                'errors' => [
                    'required' => 'UserMng.password_confirm_req',
                    'matches'  => 'UserMng.security_tab.passwords_not_match',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for administrator notes.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function notesRules(): array
    {
        return [
            'notes' => [
                'label'  => 'UserMng.admin_notes_label',
                'rules'  => ['permit_empty', 'max_length[5000]'],
                'errors' => [
                    'max_length' => 'UserMng.validation.notes.maxLength',
                ],
            ],
        ];
    }

    /**
     * Returns file upload validation rules for profile images (2MB max, JPG/PNG/WebP only).
     *
     * @param string $field Uploaded file field name (`image` or `photo`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function imageRules(string $field = 'image'): array
    {
        return [
            $field => [
                'label'  => 'UserMng.profile_image.title',
                'rules'  => [
                    "uploaded[{$field}]",
                    "is_image[{$field}]",
                    "mime_in[{$field},image/jpg,image/jpeg,image/png,image/webp]",
                    "ext_in[{$field},jpg,jpeg,png,webp]",
                    "max_size[{$field},2048]",
                ],
                'errors' => [
                    'uploaded' => 'UserMng.no_file_uploaded',
                    'is_image' => 'UserMng.validation.image.invalid',
                    'mime_in'  => 'UserMng.validation.image.invalid',
                    'ext_in'   => 'UserMng.validation.image.invalid',
                    'max_size' => 'UserMng.image_size_exceeded',
                ],
            ],
        ];
    }
}
