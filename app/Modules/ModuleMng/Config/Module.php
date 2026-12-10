<?php

declare(strict_types=1);

/**
 * ModuleMng Module Manifest (`app/Modules/ModuleMng/Config/Module.php`).
 *
 * Defines module metadata, route prefixes, database tables, sidebar menu items,
 * and permission category metadata for the System Module Manager.
 */
return [
    'key'            => 'modulemng',
    'name'           => 'ModuleMng',
    'isCore'         => true,
    'title'          => lang('ModuleMng.manifest.title'),
    'description'    => lang('ModuleMng.manifest.description'),
    'installVersion' => '1.0.0',
    'version'        => '1.0.0',
    'icon'           => 'pi pi-box',
    'color'          => 'indigo',
    'routePrefixes'  => [
        'modulemng',
    ],
    'tables' => [
        'systemmodules',
        'activity_logs',
    ],
    'menus' => [
        [
            'header' => lang('ModuleMng.manifest.menu_header'),
            'items'  => [
                ['title' => lang('ModuleMng.manifest.menu_item'), 'path' => '/modulemng', 'icon' => 'pi pi-box', 'perm' => 'modulemng.access'],
            ],
        ],
    ],
    'auth' => [
        'categories' => [
            'modulemng' => ['label' => lang('ModuleMng.manifest.cat_label'), 'icon' => 'pi pi-box'],
        ],
    ],
];
