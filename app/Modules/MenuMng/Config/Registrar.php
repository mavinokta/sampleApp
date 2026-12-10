<?php

declare(strict_types=1);

namespace Modules\MenuMng\Config;

/**
 * CodeIgniter 4 Official Config Registrar for the MenuMng Module.
 *
 * Automatically registers `menu.*` permissions and default role matrix into `Config\AuthGroups`.
 */
final class Registrar
{
    /**
     * Registers MenuMng permissions and default role matrix into `Config\AuthGroups`.
     *
     * @return array{permissions: array<string, string>, matrix: array<string, list<string>>}
     */
    public static function AuthGroups(): array
    {
        return [
            'permissions' => [
                'menu.access' => lang('MenuMng.registrar.menu_access'),
                'menu.view'   => lang('MenuMng.registrar.menu_view'),
                'menu.action' => lang('MenuMng.registrar.menu_action'),
            ],
            'matrix' => [
                'superadmin' => ['menu.*'],
                'admin'      => ['menu.*'],
            ],
        ];
    }
}
