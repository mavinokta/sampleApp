<?php

declare(strict_types=1);

/**
 * RoleMng Module Manifest (`app/Modules/RoleMng/Config/Module.php`).
 *
 * Defines module metadata, route prefixes, sidebar menu items,
 * and permission category metadata for the Role & Permission Matrix Manager module.
 */
return [
    'key'            => 'rolemng',
    'name'           => 'RoleMng',
    'isCore'         => true,
    'title'          => lang('RoleMng.manifest.title'),
    'description'    => lang('RoleMng.manifest.description'),
    'installVersion' => '1.0.0',
    'version'        => '1.0.0',
    'icon'           => 'pi pi-shield',
    'color'          => 'teal',
    'routePrefixes'  => [
        'rolemng',
    ],
    'tables' => [],
    'menus' => [
        [
            'header' => lang('RoleMng.manifest.menu_header'),
            'items'  => [
                ['title' => lang('RoleMng.manifest.menu_item'), 'path' => '/rolemng', 'icon' => 'pi pi-shield', 'perm' => 'rolemng.access'],
            ],
        ],
    ],
    'auth' => [
        'categories' => [
            'rolemng' => ['label' => lang('RoleMng.manifest.cat_label'), 'icon' => 'pi pi-shield'],
        ],
    ],
];
