<?php

declare(strict_types=1);

namespace Modules\UserMng\Config;

use CodeIgniter\Shield\Authentication\Actions\Email2FA;
use Modules\UserMng\Filters\ActiveAccountAuthFilter;
use Modules\UserMng\Libraries\ComplexityValidator;
use Modules\UserMng\Models\UserModel;

/**
 * CodeIgniter 4 Official Config Registrar for the UserMng Module.
 *
 * Automatically registers `usermng.*` permissions into `Config\AuthGroups`,
 * Shield authentication views/validators/userProvider/`shield_*` table names/runtime site flags into `Config\Auth`,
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
                'usermng.access' => lang('UserMng.registrar.usermng_access'),
                'usermng.view'   => lang('UserMng.registrar.usermng_view'),
                'usermng.action' => lang('UserMng.registrar.usermng_action'),
            ],
            'matrix' => [
                'superadmin' => ['usermng.*'],
                'admin'      => ['usermng.*'],
            ],
        ];
    }

    /**
     * Registers UserMng theme views, custom password validators, UserModel, `shield_*` table names,
     * and database-backed registration/2FA flags into `Config\Auth` without modifying stock Shield `Auth.php`.
     *
     * @return array{views: array<string, string>, passwordValidators: list<class-string>, userProvider: class-string, tables: array<string, string>, allowRegistration?: bool, actions?: array<string, class-string|null>}
     */
    public static function Auth(): array
    {
        $overrides = [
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
            'passwordValidators' => [
                ComplexityValidator::class,
            ],
            'userProvider' => UserModel::class,
            'tables'       => [
                'users'             => 'shield_users',
                'identities'        => 'shield_auth_identities',
                'logins'            => 'shield_auth_logins',
                'token_logins'      => 'shield_auth_token_logins',
                'remember_tokens'   => 'shield_auth_remember_tokens',
                'groups_users'      => 'shield_auth_groups_users',
                'permissions_users' => 'shield_auth_permissions_users',
            ],
        ];

        try {
            if (function_exists('setting')) {
                $allowReg = setting('Site.allowRegistration');
                if ($allowReg !== null) {
                    $overrides['allowRegistration'] = (bool) $allowReg;
                }

                $force2FA = setting('Site.force2FA');
                if ($force2FA !== null && (bool) $force2FA === true) {
                    $overrides['actions'] = [
                        'login' => Email2FA::class,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Ignore when database or settings table is not yet initialized
        }

        return $overrides;
    }

    /**
     * Registers filter aliases plus CSRF, active-account, rate-limit, and Honeypot filter protection for Shield authentication routes via `Config\Filters`.
     *
     * @return array{aliases: array<string, class-string>, filters: array{csrf: array{before: list<string>}, active_account_auth: array{before: list<string>}, auth-rates: array{before: list<string>}, honeypot: array{before: list<string>, after: list<string>}}}
     */
    public static function Filters(): array
    {
        // Registration endpoints use LegalMng's `legal_register_guard` multi-class alias
        // so CSRF executes strictly once prior to LegalConsentFilter without key collisions.
        $csrfAuthRoutes = [
            'login',
            'login/*',
            'auth/a/*',
            'forgot-password',
            'sifremi-unuttum',
        ];

        $honeypotAuthRoutes = [
            'login',
            'login/*',
            'register',
            'register/*',
            'auth/a/*',
            'forgot-password',
            'sifremi-unuttum',
        ];

        $authAccountRoutes = [
            'login',
            'login/*',
            'forgot-password',
            'sifremi-unuttum',
        ];

        return [
            'aliases' => [
                'active_account_auth' => ActiveAccountAuthFilter::class,
            ],
            'filters' => [
                'csrf' => [
                    'before' => $csrfAuthRoutes,
                ],
                'active_account_auth' => [
                    'before' => $authAccountRoutes,
                ],
                'auth-rates' => [
                    'before' => [
                        'login*',
                        'register',
                        'register/*',
                        'auth/a/*',
                        'forgot-password',
                        'sifremi-unuttum',
                    ],
                ],
                'honeypot' => [
                    'before' => $honeypotAuthRoutes,
                    'after'  => $honeypotAuthRoutes,
                ],
            ],
        ];
    }
}
