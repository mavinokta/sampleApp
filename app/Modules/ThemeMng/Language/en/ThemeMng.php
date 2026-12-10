<?php

declare(strict_types=1);

/**
 * ThemeMng Module — Theme & Layout Manager Language File (English - en)
 *
 * Shared by `lang('ThemeMng.xxx')` (PHP / HTML) and `useI18n().t('ThemeMng.xxx')` (Vue 3 SPA).
 */
return [
    // Module manifest metadata
    'manifest' => [
        'title'       => 'Theme & View Manager',
        'description' => 'Main admin panel shell (layout/tailwind.php), pagination (pager), system error screens, landing page loader, and Dashboard center.',
        'cat_label'   => 'Theme & View Manager',
    ],

    // Shield AuthGroups permissions
    'registrar' => [
        'theme_access' => 'Permission to access theme and appearance settings',
        'theme_view'   => 'Permission to inspect theme and template details',
        'theme_action' => 'Permission to edit system themes and templates',
    ],
];
