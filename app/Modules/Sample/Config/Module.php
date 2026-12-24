<?php

declare(strict_types=1);

use Modules\Sample\Controllers\SampleTabDashboardController;
use Modules\Sample\Controllers\SampleTabProfileController;
use Modules\Sample\Database\Seeds\SampleDemoSeeder;

/**
 * Sample (Hello World) Module Manifest (`app/Modules/Sample/Config/Module.php`).
 *
 * Defines module metadata, route prefixes, database tables, sidebar menu items,
 * landing theme metadata, permission categories, and cross-module tab definitions
 * for the Sample reference module.
 */
return [
    'key'            => 'sample',
    'name'           => 'Sample',
    'isCore'         => false,
    'title'          => lang('Sample.manifest.title'),
    'description'    => lang('Sample.manifest.description'),
    'installVersion' => '1.1.0',
    'version'        => '1.1.0',
    'icon'           => 'pi pi-sparkles',
    'color'          => 'amber',
    'seeder'         => SampleDemoSeeder::class,
    'routePrefixes'  => [
        'sample',
    ],
    'tables' => [
        'sample_items',
        'sample_profiles',
    ],
    'menus' => [
        [
            'header' => lang('Sample.manifest.menu_header'),
            'items'  => [
                ['title' => lang('Sample.manifest.menu_item'), 'path' => '/sample', 'icon' => 'pi pi-sparkles', 'perm' => 'sample.access'],
            ],
        ],
    ],
    'landing' => [
        'key'            => 'sample',
        'label'          => lang('Sample.manifest.landing_label'),
        'shortTitle'     => lang('Sample.manifest.landing_short_title'),
        'badge'          => lang('Sample.manifest.landing_badge'),
        'description'    => lang('Sample.manifest.landing_desc'),
        'siteTitle'      => 'SampleApp',
        'siteSlogan'     => lang('Sample.manifest.landing_slogan'),
        'view'           => 'Modules\Sample\Views\sample\landing\index',
        'logoView'       => 'Modules\Sample\Views\sample\landing\logo',
        'domainKeywords' => ['sample'],
        'color'          => 'amber',
    ],
    'auth' => [
        'categories' => [
            'sample' => ['label' => lang('Sample.manifest.cat_label'), 'icon' => 'pi pi-sparkles'],
        ],
    ],
    'dashboardTabs' => [
        [
            'key'          => 'sample_dashboard',
            'title'        => lang('SampleAddTabs.dashboard_tab.title'),
            'subtitle'     => lang('SampleAddTabs.dashboard_tab.subtitle'),
            'icon'         => 'pi pi-sparkles',
            'badge'        => lang('SampleAddTabs.dashboard_tab.badge'),
            'permission'   => 'sample.access',
            'handler'      => SampleTabDashboardController::class,
            'view'         => 'Modules\Sample\Views\addtabs\dashboard\index',
            'vueComponent' => 'SampleTabDashboard',
        ],
    ],
    'profileTabs' => [
        [
            'key'          => 'sample_hello',
            'title'        => lang('SampleAddTabs.profile_tab.title'),
            'subtitle'     => lang('SampleAddTabs.profile_tab.subtitle'),
            'icon'         => 'pi pi-sparkles',
            'scopes'       => ['profile', 'usermng'],
            'permission'   => 'sample.access',
            'handler'      => SampleTabProfileController::class,
            'view'         => 'Modules\Sample\Views\addtabs\profile\index',
            'vueComponent' => 'SampleTabProfile',
        ],
    ],
    'settingsTabs' => [
        [
            'key'      => 'sample_settings',
            'title'    => lang('SampleAddTabs.settings_tab.title'),
            'subtitle' => lang('SampleAddTabs.settings_tab.subtitle'),
            'icon'     => 'pi pi-sparkles',
            'badge'    => lang('SampleAddTabs.settings_tab.badge'),
            'fields'   => [
                [
                    'name'        => 'defaultGreeting',
                    'settingKey'  => 'Sample.defaultGreeting',
                    'label'       => lang('SampleAddTabs.settings_tab.greeting_label'),
                    'type'        => 'text',
                    'default'     => 'Hello World!',
                    'rules'       => 'permit_empty|string|max_length[191]',
                    'placeholder' => lang('SampleAddTabs.settings_tab.greeting_ph'),
                ],
                [
                    'name'        => 'showDeveloperBanner',
                    'settingKey'  => 'Sample.showDeveloperBanner',
                    'label'       => lang('SampleAddTabs.settings_tab.dev_banner_label'),
                    'description' => lang('SampleAddTabs.settings_tab.dev_banner_desc'),
                    'type'        => 'switch',
                    'default'     => true,
                    'rules'       => 'permit_empty|in_list[0,1,true,false]',
                ],
            ],
        ],
    ],
];
