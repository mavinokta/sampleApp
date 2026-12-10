<?php

declare(strict_types=1);

/**
 * Sample Module — AddTabs (DashboardTab, ProfileTab, SettingsTab) Language File (Turkish - tr)
 *
 * Shared by `lang('SampleAddTabs.xxx')` (PHP / HTML) and `useI18n().t('SampleAddTabs.xxx')` (Vue 3 SPA).
 */
return [
    'dashboard_tab' => [
        'title'            => 'Sample Özeti',
        'subtitle'         => 'Yeni modül geliştiricileri için örnek Kontrol Paneli (`/dashboard`) sekmesi (`SampleTabDashboardController` + `Views/addtabs/dashboard/index.php` + `SampleTabDashboard.vue`).',
        'badge'            => 'Sample AddTab',
        'list_btn'         => 'Sample Listesi',
        'kpi_total_title'  => 'Toplam Sample Kaydı',
        'kpi_source_model' => 'Kaynak: SampleModel',
        'kpi_active_title' => 'Aktif Kayıtlar',
        'kpi_active_sub'   => 'Yayında olan is_active = 1',
        'kpi_trash_title'  => 'Çöp Kutusu (Trash)',
        'kpi_trash_sub'    => 'Soft-delete ile korunan kayıtlar',
        'kpi_prof_title'   => 'Kullanıcı Profilleri',
        'kpi_prof_sub'     => 'Kaynak: SampleProfileModel',
        'recent_title'     => 'Son Eklenen Sample Kayıtları',
        'recent_subtitle'  => 'SampleModel üzerinden çekilen son 5 kayıt',
        'view_all_link'    => 'Tümünü Gör',
        'col_id'           => 'ID',
        'col_title'        => 'Kayıt Başlığı',
        'col_status'       => 'Durum',
        'empty_records'       => 'Henüz kayıt bulunmuyor.',
        'active'              => 'Aktif',
        'passive'             => 'Pasif',
        'preview_landing_btn' => 'Landing Önizle',
        'field_desc_label'    => 'Açıklama',
        'last_sql_update'     => 'Son SQL Güncellemesi:',
    ],
    'profile_tab' => [
        'title'             => 'Sample (Hello World)',
        'subtitle'          => 'Yeni modül geliştiricileri için örnek iç sayfa (`SampleTabProfileController` + `Views/addtabs/profile/index.php` + `SampleTabProfile.vue`) profil eklentisi.',
        'banner_title'      => 'Sample (Hello World) Şablon Profil Eklentisi',
        'banner_desc'       => 'Yeni bir modül geliştirirken `Config/Module.php`, `Controllers/SampleTabProfileController.php`, `Views/addtabs/profile/index.php` ve `Frontend/views/SampleTabProfile.vue` yapısını şablon olarak kopyalayabilirsiniz.',
        'active_record_lbl' => 'SQL `sample_items` Aktif Kayıt:',
        'open_sample_btn'   => 'Sample Sayfasını Aç',
        'card_title'        => 'Kullanıcıya Özel Sample Verileri (`sample_profiles`)',
        'card_subtitle'     => 'Bu veriler çekirdek `users` tablosunu kirletmeden modülün kendi `sample_profiles` tablosunda (Resmi CI4 `snake_case` sütunlarla) tutulur.',
        'signature_label'   => 'Kişisel Karşılama İmzası (`signature`)',
        'signature_ph'      => 'Örn: Hello World!',
        'note_label'        => 'Örnek Modül Notu (`note`)',
        'note_ph'           => 'Kullanıcıya özel örnek modül notu...',
        'last_updated'      => 'Son güncelleme:',
        'saving_btn'        => 'Kaydediliyor...',
        'save_btn'          => 'Sample Bilgilerini Kaydet',
        'invalid_user_err'  => 'Geçersiz kullanıcı kimliği.',
        'validation_err'    => 'Doğrulama hatası.',
        'saved_msg'         => 'Sample (Hello World) profil bilgileri başarıyla kaydedildi.',
        'save_failed_err'   => 'Kayıt başarısız.',
        'conn_error'        => 'Sunucu bağlantı hatası oluştu.',
    ],
    'settings_tab' => [
        'title'            => 'Sample (Hello World) Ayarları',
        'subtitle'         => 'Yeni modül geliştiricileri için örnek yönetim sekmesi (`Config/Module.php` -> `settingsTabs`) şablonu.',
        'badge'            => 'Sample Modülü',
        'greeting_label'   => 'Varsayılan Karşılama Metni (Hello Signature)',
        'greeting_ph'      => 'Örn: Hello World!',
        'dev_banner_label' => 'Geliştirici Rehber Bannerını Göster',
        'dev_banner_desc'  => 'Aktif olduğunda Sample modül ekranlarında şablon dosya yolları ve mimari ipuçları gösterilir.',
    ],
];
