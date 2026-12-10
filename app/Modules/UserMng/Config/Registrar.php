<?php

declare(strict_types=1);

namespace Modules\UserMng\Config;

use Modules\UserMng\Libraries\ComplexityValidator;
use Modules\UserMng\Models\UserModel;

/**
 * CodeIgniter 4 Official Config Registrar for the UserMng Module.
 *
 * Automatically registers `usermng.*` permissions into `Config\AuthGroups`,
 * Shield authentication views/validators/userProvider into `Config\Auth`,
 * and CSRF before-filters for authentication routes into `Config\Filters`.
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
     * Registers UserMng theme views, custom password validators, and UserModel into `Config\Auth`.
     *
     * @return array{views: array<string, string>, passwordValidators: list<class-string>, userProvider: class-string}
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
                'magic-link-message'        => '\Modules\UserMng\Views\auth\magic_link_message',
            ],
            'passwordValidators' => [
                ComplexityValidator::class,
            ],
            'userProvider' => UserModel::class,
        ];
    }

    /**
     * Registers CSRF, rate-limit, and Honeypot filter protection for Shield authentication routes via `Config\Filters::$filters`.
     *
     * @return array{filters: array{csrf: array{before: list<string>}, auth-rates: array{before: list<string>}, honeypot: array{before: list<string>, after: list<string>}}}
     */
    public static function Filters(): array
    {
        $authFormRoutes = [
            'login',
            'login/*',
            'register',
            'auth/a/*',
            'forgot-password',
            'sifremi-unuttum',
        ];

        return [
            'filters' => [
                'csrf' => [
                    'before' => $authFormRoutes,
                ],
                'auth-rates' => [
                    'before' => [
                        'login*',
                        'register',
                        'auth/*',
                        'forgot-password',
                        'sifremi-unuttum',
                    ],
                ],
                'honeypot' => [
                    'before' => $authFormRoutes,
                    'after'  => $authFormRoutes,
                ],
            ],
        ];
    }
}
