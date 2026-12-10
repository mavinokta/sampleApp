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
                    'title'       => lang('Sample.registrar.group_title'),
                    'description' => lang('Sample.registrar.group_desc'),
                ],
            ],
            'permissions' => [
                'sample.access' => lang('Sample.registrar.sample_access'),
                'sample.view'   => lang('Sample.registrar.sample_view'),
                'sample.action' => lang('Sample.registrar.sample_action'),
            ],
            'matrix' => [
                'superadmin'  => ['sample.*'],
                'admin'       => ['sample.*'],
                'sample_user' => ['profile.*', 'sample.access', 'sample.view'],
            ],
        ];
    }
}
