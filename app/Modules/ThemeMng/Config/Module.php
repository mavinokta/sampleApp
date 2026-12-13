<?php

declare(strict_types=1);

/**
 * ThemeMng Module Manifest (`app/Modules/ThemeMng/Config/Module.php`).
 *
 * Defines module metadata, route prefixes, and permission category metadata
 * for the Theme, Landing, Dashboard & Dual-Engine Switcher module.
 */
return [
    'key'            => 'thememng',
    'name'           => 'ThemeMng',
    'isCore'         => true,
    'title'          => lang('ThemeMng.manifest.title'),
    'description'    => lang('ThemeMng.manifest.description'),
    'installVersion' => '1.0.0',
    'version'        => '1.0.0',
    'icon'           => 'pi pi-palette',
    'color'          => 'violet',
    'routePrefixes'  => [
        'dashboard',
        'favicon.svg',
        'landing',
        'preview-page',
        'switch-engine',
        'switch-language',
    ],
    'tables' => [],
    'menus'  => [],
    'auth'   => [
        'categories' => [
            'theme' => ['label' => lang('ThemeMng.manifest.cat_label'), 'icon' => 'pi pi-palette'],
        ],
    ],
];
