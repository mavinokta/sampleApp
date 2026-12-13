<?php

declare(strict_types=1);

/**
 * Sample Module — AddTabs (DashboardTab, ProfileTab, SettingsTab) Language File (German - de)
 *
 * Shared by `lang('SampleAddTabs.xxx')` (PHP / HTML) and `useI18n().t('SampleAddTabs.xxx')` (Vue 3 SPA).
 */
return [
    'dashboard_tab' => [
        'title'               => 'Beispielübersicht',
        'subtitle'            => 'Beispiel-Dashboard-Tab-Vorlage (`/dashboard`) (`SampleTabDashboardController` + `Views/addtabs/dashboard/index.php` + `SampleTabDashboard.vue`) für Modulentwickler.',
        'badge'               => 'Beispiel-AddTab',
        'list_btn'            => 'Beispielliste',
        'kpi_total_title'     => 'Beispieldatensätze gesamt',
        'kpi_source_model'    => 'Quelle: SampleModel',
        'kpi_active_title'    => 'Aktive Datensätze',
        'kpi_active_sub'      => 'Veröffentlicht is_active = 1',
        'kpi_trash_title'     => 'Papierkorb',
        'kpi_trash_sub'       => 'Durch Soft-Delete geschützte Datensätze',
        'kpi_prof_title'      => 'Benutzerprofile',
        'kpi_prof_sub'        => 'Quelle: SampleProfileModel',
        'recent_title'        => 'Kürzlich hinzugefügte Beispieldatensätze',
        'recent_subtitle'     => 'Letzte 5 über SampleModel geladene Datensätze',
        'view_all_link'       => 'Alle anzeigen',
        'col_id'              => 'ID',
        'col_title'           => 'Datensatztitel',
        'col_status'          => 'Status',
        'empty_records'       => 'Noch keine Datensätze gefunden.',
        'active'              => 'Aktiv',
        'passive'             => 'Inaktiv',
        'preview_landing_btn' => 'Startseiten-Vorschau',
        'field_desc_label'    => 'Beschreibung',
        'last_sql_update'     => 'Letzte SQL-Aktualisierung:',
    ],
    'profile_tab' => [
        'title'             => 'Beispiel (Hello World)',
        'subtitle'          => 'Beispiel-Unterseiten-Profilerweiterung (`SampleTabProfileController` + `Views/addtabs/profile/index.php` + `SampleTabProfile.vue`) für Modulentwickler.',
        'banner_title'      => 'Beispielvorlagen-Profilerweiterung (Hello World)',
        'banner_desc'       => 'Bei der Entwicklung eines neuen Moduls können Sie diese Struktur (`Config/Module.php`, `Controllers/SampleTabProfileController.php`, `Views/addtabs/profile/index.php` und `Frontend/views/SampleTabProfile.vue`) als Vorlage übernehmen.',
        'active_record_lbl' => 'Aktiver SQL-Datensatz `sample_items`:',
        'open_sample_btn'   => 'Beispielseite öffnen',
        'card_title'        => 'Benutzerspezifische Beispieldaten (`sample_profiles`)',
        'card_subtitle'     => 'Diese Daten werden in der moduleigenen Tabelle `sample_profiles` (mit offiziellen CI4-`snake_case`-Spalten) gespeichert, ohne die Kerntabelle `users` zu belasten.',
        'signature_label'   => 'Persönliche Grußsignatur (`signature`)',
        'signature_ph'      => 'z. B. Hallo Welt!',
        'note_label'        => 'Beispielmodul-Notiz (`note`)',
        'note_ph'           => 'Benutzerspezifische Notiz für das Beispielmodul...',
        'last_updated'      => 'Zuletzt aktualisiert:',
        'saving_btn'        => 'Wird gespeichert...',
        'save_btn'          => 'Beispieldaten speichern',
        'invalid_user_err'  => 'Ungültige Benutzer-ID.',
        'validation_err'    => 'Validierungsfehler.',
        'saved_msg'         => 'Profildaten des Beispielmoduls (Hello World) erfolgreich gespeichert.',
        'save_failed_err'   => 'Speichern fehlgeschlagen.',
        'conn_error'        => 'Serververbindungsfehler.',
    ],
    'settings_tab' => [
        'title'            => 'Beispielmodul-Einstellungen (Hello World)',
        'subtitle'         => 'Beispiel-Einstellungs-Tab-Vorlage (`Config/Module.php` -> `settingsTabs`) für Modulentwickler.',
        'badge'            => 'Beispielmodul',
        'greeting_label'   => 'Standard-Begrüßungstext (Grußsignatur)',
        'greeting_ph'      => 'z. B. Hallo Welt!',
        'dev_banner_label' => 'Entwicklerleitfaden-Banner anzeigen',
        'dev_banner_desc'  => 'Wenn aktiviert, werden auf den Seiten des Beispielmoduls Vorlagendateipfade und Architekturhinweise angezeigt.',
    ],
];
