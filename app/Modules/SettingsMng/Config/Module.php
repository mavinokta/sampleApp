<?php

declare(strict_types=1);

/**
 * SettingsMng Module Manifest (`app/Modules/SettingsMng/Config/Module.php`).
 *
 * Defines module metadata, route prefixes, database tables, sidebar menu items,
 * and permission category metadata for the Central Site Settings module.
 */
return [
    'key'            => 'settingsmng',
    'name'           => 'SettingsMng',
    'isCore'         => true,
    'title'          => lang('Settings.manifest.title'),
    'description'    => lang('Settings.manifest.description'),
    'installVersion' => '1.0.0',
    'version'        => '1.0.0',
    'icon'           => 'pi pi-sliders-h',
    'color'          => 'brand',
    'routePrefixes'  => [
        'settings',
        'maintenance',
    ],
    'tables' => [],
    'menus' => [
        [
            'header' => lang('Settings.manifest.menu_header'),
            'items'  => [
                ['title' => lang('Settings.manifest.menu_item'), 'path' => '/settings', 'icon' => 'pi pi-sliders-h', 'perm' => 'settings.access'],
            ],
        ],
    ],
    'auth' => [
        'categories' => [
            'settings' => ['label' => lang('Settings.manifest.cat_label'), 'icon' => 'pi pi-sliders-h'],
        ],
    ],
];
