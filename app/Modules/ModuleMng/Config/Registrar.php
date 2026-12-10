<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Config;

/**
 * CodeIgniter 4 Official Config Registrar for the ModuleMng Module.
 *
 * Automatically registers `modulemng.*` permissions and default role matrix into `Config\AuthGroups`.
 */
final class Registrar
{
    /**
     * Registers ModuleMng permissions and default role matrix into `Config\AuthGroups`.
     *
     * @return array{permissions: array<string, string>, matrix: array<string, list<string>>}
     */
    public static function AuthGroups(): array
    {
        return [
            'permissions' => [
                'modulemng.access' => lang('ModuleMng.registrar.modulemng_access'),
                'modulemng.view'   => lang('ModuleMng.registrar.modulemng_view'),
                'modulemng.action' => lang('ModuleMng.registrar.modulemng_action'),
            ],
            'matrix' => [
                'superadmin' => ['modulemng.*'],
                'admin'      => ['modulemng.*'],
            ],
        ];
    }
}
