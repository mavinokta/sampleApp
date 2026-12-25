<?php

declare(strict_types=1);

namespace Modules\UserMng\Config;

use CodeIgniter\Shield\Authentication\Actions\EmailActivator;
use Modules\UserMng\Filters\ActiveAccountAuthFilter;
use Modules\UserMng\Filters\ActiveDateThrottleFilter;
use Modules\UserMng\Libraries\ComplexityValidator;
use Modules\UserMng\Models\UserModel;

/**
 * CodeIgniter 4 Official Config Registrar for the UserMng Module.
 *
 * Automatically registers `usermng.*` permissions into `Config\AuthGroups`,
 * Shield authentication views/validators/userProvider/`shield_*` table names into `Config\Auth`,
 * and CSRF/active-account/rate-limit filters for authentication routes into `Config\Filters`.
 */
final class Registrar
{
    /**
     * Registers UserMng permissions and default role matrix into `Config\AuthGroups`.
     *
     * @return array{permissions: array<string, string>, matrix: array<string, list<string>>}
     */
    public static function AuthGroups(): array
    {
        return [
            'permissions' => [
                'usermng.access' => 'UserMng.registrar.usermng_access',
                'usermng.view'   => 'UserMng.registrar.usermng_view',
                'usermng.action' => 'UserMng.registrar.usermng_action',
            ],
            'matrix' => [
                'superadmin' => ['usermng.*'],
                'admin'      => ['usermng.*'],
            ],
        ];
    }

    /**
     * Registers UserMng theme views, custom password validators, UserModel, and `shield_*` table names into
     * `Config\Auth` without modifying stock Shield `Auth.php`. Runtime registration/2FA toggles are persisted by
     * `SettingsStateLibrary` as official Shield settings (`setting('Auth.allowRegistration')`, `setting('Auth.actions')`).
     *
     * @return array{views: array<string, string>, actions: array<string, class-string|null>, passwordValidators: list<class-string>, userProvider: class-string, recordActiveDate: bool, tables: array<string, string>}
     */
    public static function Auth(): array
    {
        return [
            'views' => [
                'login'                      => '\Modules\UserMng\Views\auth\login',
                'register'                   => '\Modules\UserMng\Views\auth\register',
                'layout'                     => '\Modules\UserMng\Views\auth\layout',
                'action_email_2fa'           => '\Modules\UserMng\Views\auth\email_2fa_show',
                'action_email_2fa_verify'    => '\Modules\UserMng\Views\auth\email_2fa_verify',
                'action_email_activate_show' => '\Modules\UserMng\Views\auth\email_activate_show',
                'magic-link-login'           => '\Modules\UserMng\Views\auth\magic_link_form',
                'magic-link-message'         => '\Modules\UserMng\Views\auth\magic_link_message',
            ],
            'actions' => [
                'register' => EmailActivator::class,
            ],
            'passwordValidators' => [
                ComplexityValidator::class,
            ],
            'userProvider'     => UserModel::class,
            'recordActiveDate' => false,
            'tables'           => [
                'users'             => 'shield_users',
                'identities'        => 'shield_auth_identities',
                'logins'            => 'shield_auth_logins',
                'token_logins'      => 'shield_auth_token_logins',
                'remember_tokens'   => 'shield_auth_remember_tokens',
                'groups_users'      => 'shield_auth_groups_users',
                'permissions_users' => 'shield_auth_permissions_users',
            ],
        ];
    }

    /**
     * Registers filter aliases plus CSRF, rate-limit, active-account, and Honeypot filter protection for Shield authentication routes via `Config\Filters`.
     *
     * @return array{aliases: array<string, class-string>, filters: array{csrf: array{before: list<string>}, auth-rates: array{before: list<string>}, 'throttle:10,60,auth_rates': array{before: list<string>}, active_account_auth: array{before: list<string>}, honeypot: array{before: list<string>, after: list<string>}, active_date_throttle: array{after: list<string>}}}
     */
    public static function Filters(): array
    {
        // Registration endpoints use LegalMng's `legal_register_guard` multi-class alias
        // so CSRF executes strictly once prior to LegalConsentFilter without key collisions.
        // Keeping `forgot-password` here guarantees CSRF and `auth-rates` run before
        // `active_account_auth` and `honeypot` in CI4's filter execution order.
        $csrfAuthRoutes = [
            'login',
            'login/*',
            'auth/a/*',
            'forgot-password',
        ];

        $authRateRoutes = [
            'login*',
            'register',
            'register/*',
            'auth/a/*',
            'forgot-password',
        ];

        $honeypotAuthRoutes = [
            'login',
            'login/*',
            'register',
            'register/*',
            'auth/a/*',
            'forgot-password',
        ];

        $authAccountRoutes = [
            'login',
            'login/*',
            'forgot-password',
        ];

        return [
            'aliases' => [
                'active_account_auth'  => ActiveAccountAuthFilter::class,
                'active_date_throttle' => ActiveDateThrottleFilter::class,
            ],
            'filters' => [
                'csrf' => [
                    'before' => $csrfAuthRoutes,
                ],
                'auth-rates' => [
                    'before' => $authRateRoutes,
                ],
                'throttle:10,60,auth_rates' => [
                    'before' => $authRateRoutes,
                ],
                'active_account_auth' => [
                    'before' => $authAccountRoutes,
                ],
                'honeypot' => [
                    'before' => $honeypotAuthRoutes,
                    'after'  => $honeypotAuthRoutes,
                ],
                'active_date_throttle' => [
                    'after' => ['*'],
                ],
            ],
        ];
    }
}
