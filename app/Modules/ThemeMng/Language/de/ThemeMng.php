<?php

declare(strict_types=1);

/**
 * ThemeMng Module — Theme & Layout Manager Language File (German - de)
 *
 * Shared by `lang('ThemeMng.xxx')` (PHP / HTML) and `useI18n().t('ThemeMng.xxx')` (Vue 3 SPA).
 */
return [
    // Module manifest metadata
    'manifest' => [
        'title'       => 'Design- & Ansichtsverwaltung',
        'description' => 'Haupt-Admin-Panel-Rahmen (layout/tailwind.php), Seitennummerierung (Pager), Systemfehlerseiten, Startseiten-Loader und Dashboard-Zentrale.',
        'cat_label'   => 'Design- & Ansichtsverwaltung',
    ],

    // Shield AuthGroups permissions
    'registrar' => [
        'theme_access' => 'Berechtigung für den Zugriff auf Design- und Darstellungseinstellungen',
        'theme_view'   => 'Berechtigung zum Einsehen von Design- und Vorlagendetails',
        'theme_action' => 'Berechtigung zum Bearbeiten von Systemdesigns und Vorlagen',
    ],
];
