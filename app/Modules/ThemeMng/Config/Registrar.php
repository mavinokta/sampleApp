<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Config;

/**
 * CodeIgniter 4 Official Config Registrar for the ThemeMng Module.
 *
 * - `AuthGroups()` : Registers theme management permissions (`theme.access`, `theme.view`, `theme.action`) into `Config\AuthGroups`.
 * - `Pager()`      : Registers the Tailwind pagination template into `Config\Pager`.
 * - `Exceptions()` : Registers the system error views directory (`Modules/ThemeMng/Views/errors`) into `Config\Exceptions`.
 */
final class Registrar
{
    /**
     * Registers ThemeMng permissions and default role matrix into `Config\AuthGroups`.
     *
     * @return array{permissions: array<string, string>, matrix: array<string, list<string>>}
     */
    public static function AuthGroups(): array
    {
        return [
            'permissions' => [
                'theme.access' => lang('ThemeMng.registrar.theme_access'),
                'theme.view'   => lang('ThemeMng.registrar.theme_view'),
                'theme.action' => lang('ThemeMng.registrar.theme_action'),
            ],
            'matrix' => [
                'superadmin' => ['theme.*'],
                'admin'      => ['theme.*'],
                'developer'  => ['theme.*'],
            ],
        ];
    }

    /**
     * Registers the ThemeMng Tailwind pagination view template into `Config\Pager`.
     *
     * @return array{templates: array<string, string>}
     */
    public static function Pager(): array
    {
        return [
            'templates' => [
                'tailwind' => 'Modules\ThemeMng\Views\pager\tailwind',
            ],
        ];
    }

    /**
     * Registers ThemeMng error views path into `Config\Exceptions`.
     *
     * @return array{errorViewPath: string}
     */
    public static function Exceptions(): array
    {
        return [
            'errorViewPath' => APPPATH . 'Modules/ThemeMng/Views/errors',
        ];
    }
}
