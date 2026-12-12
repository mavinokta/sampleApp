<?php

declare(strict_types=1);

namespace Modules\UserMng\Validation;

/**
 * Validation rules for finalizing a new account via Google OAuth 2.0 (`GoogleLoginController::completeSubmit`).
 */
final class GoogleCompleteValidation
{
    /**
     * Returns validation rules for the username chosen during Google registration completion.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function rules(): array
    {
        $tables     = config('Auth')->tables;
        $usersTable = $tables['users'] ?? 'shield_users';

        return [
            'username' => [
                'label'  => lang('UserMng.google_auth.username_label'),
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
        ];
    }
}
