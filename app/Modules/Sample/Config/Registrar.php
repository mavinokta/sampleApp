<?php

declare(strict_types=1);

namespace Modules\Sample\Config;

/**
 * CodeIgniter 4 Official Config Registrar for the Sample Module.
 *
 * Automatically registers the `sample_user` group, `sample.*` permissions, and default role matrix into `Config\AuthGroups`.
 */
final class Registrar
{
    /**
     * Registers the `sample_user` group, `sample.*` permissions, and default role matrix into `Config\AuthGroups`.
     *
     * @return array{groups: array<string, array{title: string, description: string}>, permissions: array<string, string>, matrix: array<string, list<string>>}
     */
    public static function AuthGroups(): array
    {
        return [
            'groups' => [
                'sample_user' => [
                    'title'       => 'Sample.registrar.group_title',
                    'description' => 'Sample.registrar.group_desc',
                ],
            ],
            'permissions' => [
                'sample.access' => 'Sample.registrar.sample_access',
                'sample.view'   => 'Sample.registrar.sample_view',
                'sample.action' => 'Sample.registrar.sample_action',
            ],
            'matrix' => [
                'superadmin'  => ['sample.*'],
                'admin'       => ['sample.*'],
                'sample_user' => ['profile.*', 'sample.access', 'sample.view'],
            ],
        ];
    }
}
