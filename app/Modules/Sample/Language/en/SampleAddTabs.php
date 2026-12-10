<?php

declare(strict_types=1);

/**
 * Sample Module — AddTabs (DashboardTab, ProfileTab, SettingsTab) Language File (English - en)
 *
 * Shared by `lang('SampleAddTabs.xxx')` (PHP / HTML) and `useI18n().t('SampleAddTabs.xxx')` (Vue 3 SPA).
 */
return [
    'dashboard_tab' => [
        'title'            => 'Sample Summary',
        'subtitle'         => 'Sample Dashboard (`/dashboard`) tab template (`SampleTabDashboardController` + `Views/addtabs/dashboard/index.php` + `SampleTabDashboard.vue`) for new module developers.',
        'badge'            => 'Sample AddTab',
        'list_btn'         => 'Sample List',
        'kpi_total_title'  => 'Total Sample Records',
        'kpi_source_model' => 'Source: SampleModel',
        'kpi_active_title' => 'Active Records',
        'kpi_active_sub'   => 'Published is_active = 1',
        'kpi_trash_title'  => 'Trash Box',
        'kpi_trash_sub'    => 'Records protected by soft-delete',
        'kpi_prof_title'   => 'User Profiles',
        'kpi_prof_sub'     => 'Source: SampleProfileModel',
        'recent_title'     => 'Recently Added Sample Records',
        'recent_subtitle'  => 'Last 5 records fetched via SampleModel',
        'view_all_link'    => 'View All',
        'col_id'           => 'ID',
        'col_title'        => 'Record Title',
        'col_status'       => 'Status',
        'empty_records'       => 'No records found yet.',
        'active'              => 'Active',
        'passive'             => 'Inactive',
        'preview_landing_btn' => 'Preview Landing',
        'field_desc_label'    => 'Description',
        'last_sql_update'     => 'Last SQL Update:',
    ],
    'profile_tab' => [
        'title'             => 'Sample (Hello World)',
        'subtitle'          => 'Sample inner page (`SampleTabProfileController` + `Views/addtabs/profile/index.php` + `SampleTabProfile.vue`) profile addon for new module developers.',
        'banner_title'      => 'Sample (Hello World) Template Profile Addon',
        'banner_desc'       => 'When developing a new module, you can copy this structure (`Config/Module.php`, `Controllers/SampleTabProfileController.php`, `Views/addtabs/profile/index.php`, and `Frontend/views/SampleTabProfile.vue`) as a template.',
        'active_record_lbl' => 'SQL `sample_items` Active Record:',
        'open_sample_btn'   => 'Open Sample Page',
        'card_title'        => 'User-Specific Sample Data (`sample_profiles`)',
        'card_subtitle'     => 'This data is stored in the module\'s own `sample_profiles` table (using Official CI4 `snake_case` columns) without polluting the core `users` table.',
        'signature_label'   => 'Personal Greeting Signature (`signature`)',
        'signature_ph'      => 'e.g. Hello World!',
        'note_label'        => 'Sample Module Note (`note`)',
        'note_ph'           => 'User-specific sample module note...',
        'last_updated'      => 'Last updated:',
        'saving_btn'        => 'Saving...',
        'save_btn'          => 'Save Sample Info',
        'invalid_user_err'  => 'Invalid user ID.',
        'validation_err'    => 'Validation error.',
        'saved_msg'         => 'Sample (Hello World) profile info saved successfully.',
        'save_failed_err'   => 'Save failed.',
        'conn_error'        => 'Server connection error.',
    ],
    'settings_tab' => [
        'title'            => 'Sample (Hello World) Settings',
        'subtitle'         => 'Sample settings tab (`Config/Module.php` -> `settingsTabs`) template for new module developers.',
        'badge'            => 'Sample Module',
        'greeting_label'   => 'Default Greeting Text (Hello Signature)',
        'greeting_ph'      => 'e.g. Hello World!',
        'dev_banner_label' => 'Show Developer Guide Banner',
        'dev_banner_desc'  => 'When enabled, template file paths and architectural hints are displayed on Sample module screens.',
    ],
];
