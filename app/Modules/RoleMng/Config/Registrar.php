<?php

declare(strict_types=1);

namespace Modules\RoleMng\Config;

use Modules\RoleMng\Filters\CustomPermissionFilter;

/**
 * CodeIgniter 4 Official Config Registrar for the RoleMng Module.
 *
 * Automatically discovered by `BaseConfig::registerProperties()` when `Config\AuthGroups`
 * and `Config\Filters` are instantiated, registering the module's permissions, role matrix,
 * and `custom_permission` route filter.
 */
final class Registrar
{
    /**
     * Registers RoleMng permissions and default role matrix into `Config\AuthGroups`.
     *
     * @return array{permissions: array<string, string>, matrix: array<string, list<string>>}
     */
    public static function AuthGroups(): array
    {
        return [
            'permissions' => [
                'rolemng.access' => lang('RoleMng.registrar.rolemng_access'),
                'rolemng.view'   => lang('RoleMng.registrar.rolemng_view'),
                'rolemng.action' => lang('RoleMng.registrar.rolemng_action'),
            ],
            'matrix' => [
                'superadmin' => ['rolemng.*'],
                'admin'      => ['rolemng.*'],
            ],
        ];
    }

    /**
     * Registers RoleMng filters into `Config\Filters`.
     *
     * @return array{aliases: array<string, class-string>}
     */
    public static function Filters(): array
    {
        return [
            'aliases' => [
                'custom_permission' => CustomPermissionFilter::class,
            ],
        ];
    }
}
