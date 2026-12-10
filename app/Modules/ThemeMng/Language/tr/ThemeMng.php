<?php

declare(strict_types=1);

/**
 * ThemeMng Module — Theme & Layout Manager Language File (Turkish - tr)
 *
 * Shared by `lang('ThemeMng.xxx')` (PHP / HTML) and `useI18n().t('ThemeMng.xxx')` (Vue 3 SPA).
 */
return [
    // Module manifest metadata
    'manifest' => [
        'title'       => 'Tema & Görünüm Yöneticisi',
        'description' => 'Ana yönetim paneli kabuğu (layout/tailwind.php), sayfalama (pager), sistem hata ekranları, karşılama ön yüzü (Landing) yükleyicisi ve Dashboard merkezi.',
        'cat_label'   => 'Tema & Görünüm Yöneticisi',
    ],

    // Shield AuthGroups permissions
    'registrar' => [
        'theme_access' => 'Tema ve görünüm ayarlarına erişim yetkisi',
        'theme_view'   => 'Tema ve şablon detaylarını inceleme yetkisi',
        'theme_action' => 'Sistem temalarını ve şablonlarını düzenleme yetkisi',
    ],
];
