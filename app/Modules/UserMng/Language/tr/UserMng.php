<?php

declare(strict_types=1);

/**
 * UserMng Module — User Account & Security Management Language File (Turkish - tr)
 *
 * Shared by `lang('UserMng.xxx')` (PHP / HTML) and `useI18n().t('UserMng.xxx')` (Vue 3 SPA).
 */
return [
    // Page Titles
    'module_name' => 'Kullanıcı Yönetimi',
    'module_title' => 'Kullanıcı Yönetimi',
    'title' => 'Kullanıcı Yönetimi',
    'list_title' => 'Kullanıcı Listesi',
    'permission_title' => 'Kullanıcı İzinleri',
    'basic_info_title' => 'Temel Bilgiler',
    'account_settings' => 'Hesap Ayarları',
    'user_group' => 'Kullanıcı Grubu',
    'account_info' => 'Hesap Bilgileri',
    'personal_info' => 'Kişisel Bilgiler',

    // Actions
    'new_user' => 'Yeni Kullanıcı',
    'new_group' => 'Yeni Grup Ekle',
    'edit_user' => 'Kullanıcıyı Düzenle',
    'delete_user' => 'Kullanıcıyı Sil',
    'manage_permissions' => 'İzinleri Yönet',

    // Table Headers
    'id' => 'ID',
    'username' => 'Kullanıcı Adı',
    'name' => 'Ad',
    'lastName' => 'Soyad',
    'password' => 'Şifre',
    'password_confirm' => 'Şifre Tekrar',
    'email' => 'E-posta',
    'phone' => 'Telefon',
    'age' => 'Yaş',
    'gender' => 'Cinsiyet',
    'country' => 'Ülke',
    'city' => 'Şehir',
    'status' => 'Durum',
    'actions' => 'İşlemler',
    'name_surname' => 'Adı Soyadı',
    'email_phone' => 'E-posta / Telefon',
    'education_job' => 'Eğitim / Meslek',
    'age_gender' => 'Yaş / Cinsiyet',
    'country_city' => 'Ülke / Şehir',
    'showing_records' => 'Toplam {0}, {1} kayıt gösteriliyor',
    'all' => 'Hepsi',
    'search' => 'Ara',
    'reset' => 'Sıfırla',
    'edit' => 'Düzenle',
    'delete' => 'Sil',
    'profession' => 'Meslek',
    'license' => 'Ehliyet',
    'lang_filter' => 'Dil',
    'phone_label' => 'Telefon',
    'email_label' => 'E-posta',
    'age_label' => 'Yaş',
    'name_label' => 'Ad',
    'education' => 'Eğitim',
    // Status Labels
    'active' => 'Aktif',
    'inactive' => 'Pasif',

    // Messages
    'delete_confirm' => 'Bu kullanıcıyı silmek istediğinizden emin misiniz?',
    'delete_success' => 'Kullanıcı başarıyla silindi',
    'delete_error' => 'Kullanıcı silinirken hata oluştu',
    'confirm_title' => 'Emin misiniz?',
    'confirm_text' => 'Bu kullanıcı kalıcı olarak silinecektir!',
    'yes_delete' => 'Evet, sil!',
    'deleted' => 'Silindi!',
    'deleted_message' => 'Kullanıcı başarıyla silindi.',
    'error' => 'Hata!',
    'error_message' => 'Bir şeyler ters gitti',
    'delete_denied' => 'Kullanıcı silme izniniz yok',
    'profile_not_found' => 'Kullanıcı profili bulunamadı',
    'profile_update_success' => 'Kullanıcı profili başarıyla güncellendi',
    'profile_update_error' => 'Kullanıcı profili güncellenirken hata oluştu: {0}',
    'image_upload_failed' => 'Profil fotoğrafı yüklenirken hata oluştu.',
    'email_not_specified' => 'E-Posta Belirtilmedi',
    'update_profile_btn' => 'Profil Bilgilerini Güncelle',
    'form_validation_error' => 'Lütfen form alanlarını kontrol ediniz',
    'ok' => 'Tamam',
    'ajax_error' => 'Kullanıcı güncellenirken bir hata oluştu',

    // IziToast Messages
    'izitoast' => [
        'success' => 'İşlem Başarılı',
        'addsuccess' => 'Kayıt Başarılı',
        'editsuccess' => 'Güncelleme Başarılı',
        'deletesuccess' => 'Silme İşlemi Başarılı',
        'error' => 'Hata Oluştu',
        'norecord' => 'Kayıt Bulunamadı',
        'validation' => 'Doğrulama Hatası',
        'no_access' => 'Erişim Reddedildi'
    ],

    // Add module messages
    'addmodul' => [
        'create_success' => 'Kullanıcı başarıyla oluşturuldu',
        'create_error' => 'Kullanıcı oluşturulurken hata oluştu',
        'create_denied' => 'Kullanıcı oluşturma izniniz yok',
        'user_creation_failed' => 'Kullanıcı hesabı oluşturulamadı',
        'add_title' => 'Yeni Kullanıcı Ekle',
        'create_user' => 'Kullanıcı Oluştur',
        'username' => 'Kullanıcı Adı',
        'username_required' => 'Kullanıcı adı gerekli (3-30 karakter)',
        'username_placeholder' => 'johndoe123',
        'email' => 'E-posta',
        'email_required_valid' => 'Geçerli bir e-posta adresi gerekli',
        'email_placeholder' => 'ornek@email.com',
        'password' => 'Şifre',
        'password_required' => 'En az 8 karakterli bir şifre gerekli',
        'password_placeholder' => 'Güçlü bir şifre girin',
        'password_confirm' => 'Şifre Tekrar',
        'password_confirm_required' => 'Şifre tekrar alanı gerekli',
        'password_confirm_matches' => 'Şifreler eşleşmiyor',
        'password_confirm_placeholder' => 'Şifrenizi tekrar girin',
        'first_name' => 'Ad',
        'first_name_required' => 'Ad alanı zorunludur (2-50 karakter)',
        'account_info' => 'Hesap Bilgileri',
        'personal_info' => 'Kişisel Bilgiler',
        'account_settings' => 'Hesap Ayarları',
        'user_active' => 'Kullanıcı Aktif',
        'user_active_help' => 'Kullanıcı hesabı aktif olarak oluşturulacak',
        'user_group' => 'Kullanıcı Grubu',
        'select_group' => 'Grup Seçiniz (Opsiyonel)',
        'user_group_help' => 'Kullanıcıya atanacak yetki grubu',
        'back' => 'Geri Dön',
        'clear' => 'Temizle',
    ],

    'permission_update_success' => 'İzinler başarıyla güncellendi',
    'permission_update_error' => 'İzinler güncellenirken hata oluştu',
    'no_users_found' => 'Kullanıcı bulunamadı',

    // Search
    'search_placeholder' => 'Kullanıcı ara...',
    'reset_search' => 'Aramayı Sıfırla',

    // Permissions
    'groups_section' => 'Kullanıcı Grupları',
    'permissions_section' => 'Doğrudan İzinler',
    'update_permissions' => 'İzinleri Güncelle',
    'cancel' => 'İptal',
    'yetkiler' => 'Yetkiler',
    'notes_coming_soon' => 'Bilgi notları yakında.',
    'permissions_list' => [
        'select_groups' => 'Kullanıcının dahil olduğu grupları seçin',
        'assign_direct' => 'Kullanıcıya özel yetkiler verin',
        'show_all' => 'Tümünü Göster',
        'search' => 'Yetki ara...',
    ],

    // Tabs
    'tab' => [
        'profile' => 'Profil',
        'career' => 'Kariyer',
        'notes' => 'Notlar',
        'security' => 'Güvenlik',
        'permissions' => 'Yetkiler',
    ],

    // Profile Edit
    'profile' => [
        'title' => 'Profil Bilgileri',
        'basic_info' => 'Temel Bilgiler',
        'contact_info' => 'İletişim Bilgileri',
        'address_info' => 'Adres Bilgileri',
        'personal_info' => 'Kişisel Bilgiler',
        'save' => 'Değişiklikleri Kaydet',
        'update_success' => 'Profil başarıyla güncellendi',
        'update_error' => 'Profil güncellenirken hata oluştu',
    ],

    // Profile Image
    'profile_image' => [
        'title' => 'Profil Resmi',
        'change_from' => 'Profil resminizi değiştirin',
        'max_size' => 'Maksimum boyut: 2MB',
        'take_photo' => 'Kameradan Çek',
        'new_image' => 'Yeni Resim'
    ],
    // Profile Edit Tab
    'edit_profile' => [
        'profile_picture' => 'Profil Resmi',
        'upload' => 'Yükle',
        'camera' => 'Kamera',
        'allowed_formats' => 'İzin verilen formatlar: JPG, JPEG, PNG, WEBP. Maksimum: 2MB',
        'first_name' => 'Ad',
        'last_name' => 'Soyad',
        'gender' => 'Cinsiyet',
        'male' => 'Erkek',
        'female' => 'Kadın',
        'other' => 'Diğer',
        'age' => 'Yaş',
        'phone' => 'Telefon',
        'nationality' => 'Uyruk',
        'country' => 'Ülke',
        'city' => 'Şehir',
        'select' => 'Seçiniz',
        'account_status' => 'Hesap Durumu',
        'active' => 'Aktif',
        'passive' => 'Pasif',
        'update_profile' => 'Profili Güncelle',
        'cancel' => 'İptal',
        'validation' => [
            'first_name_required' => 'Ad alanı zorunludur (2-50 karakter)',
            'last_name_required' => 'Soyad alanı zorunludur (2-50 karakter)',
            'gender_required' => 'Cinsiyet seçimi gerekli',
            'age_range' => 'Yaş 1-149 arasında olmalıdır',
            'phone_required' => 'Geçerli bir telefon numarası giriniz (7-20 karakter)',
            'nationality_required' => 'Uyruk seçimi gerekli',
            'country_required' => 'Ülke seçimi gerekli',
            'city_required' => 'Şehir seçimi gerekli'
        ]
    ],

    // Password Strength
    'password_strength' => [
        'very_weak' => 'Çok Zayıf',
        'weak' => 'Zayıf',
        'medium' => 'Orta',
        'strong' => 'Güçlü',
        'very_strong' => 'Çok Güçlü'
    ],

    // Security
    'security' => [
        'title' => 'Güvenlik Ayarları',
        'change_password' => 'Şifre Değiştir',
        'current_password' => 'Mevcut Şifre',
        'new_password' => 'Yeni Şifre',
        'confirm_password' => 'Yeni Şifre (Tekrar)',
        'password_instructions' => 'Şifre en az 8 karakter uzunluğunda olmalı ve en az bir büyük harf, bir küçük harf, bir rakam ve bir özel karakter içermelidir.',
        'password_success' => 'Kullanıcı şifresi başarıyla güncellendi.',
        'password_error' => 'Şifre değiştirme işlemi başarısız oldu.',
        'update' => 'Şifreyi Değiştir',
    ],

    // Security Tab
    'security_tab' => [
        'account_security' => 'Hesap Güvenliği',
        'manage_security_settings' => 'Hesabınızın güvenlik ayarlarını buradan yönetin',
        'username' => 'Kullanıcı Adı',
        'email' => 'E-posta',
        'user_group' => 'Kullanıcı Grubu',
        'no_group' => 'Grup Yok',
        'registered_email' => 'Kayıtlı E-posta',
        'auth_app' => 'Kimlik Doğrulama Uygulaması (Kullanılmıyor)',
        'google_auth' => 'Google kimlik doğrulama uygulaması (Kullanılmıyor)',
        'another_email' => 'Yedek E-posta (Kullanılmıyor)',
        'email_verification' => 'Doğrulama bağlantısı gönderilecek e-posta (Kullanılmıyor)',
        'sms_recovery' => 'SMS Kurtarma (Kullanılmıyor)',
        'phone_number' => 'Telefon numaranız veya başka bir yöntem (Kullanılmıyor)',
        'setup' => 'Ayarla',
        'password_change_info' => 'Şifrenizi değiştirmek için mevcut şifrenizi ve yeni şifrenizi girin.',
        'admin_password_change_info' => 'Kullanıcının şifresini güncellemek için yeni bir şifre girin.',
        'current_password' => 'Mevcut Şifre',
        'new_password' => 'Yeni Şifre',
        'confirm_password' => 'Yeni Şifre (Tekrar)',
        'current_password_required' => 'Mevcut şifrenizi giriniz.',
        'current_password_incorrect' => 'Mevcut şifreniz yanlış.',
        'password_requirements' => 'Şifre en az 8 karakter uzunluğunda olmalı ve en az bir büyük harf, bir küçük harf, bir rakam ve bir özel karakter içermelidir.',
        'passwords_not_match' => 'Şifreler eşleşmiyor.',
        'password_success' => 'Kullanıcı şifresi başarıyla güncellendi.',
        'password_error' => 'Şifre değiştirme işlemi başarısız oldu.',
        'change_password' => 'Şifreyi Değiştir',
        'save' => 'Kaydet',
        'cancel' => 'İptal'
    ],

    // Career
    'career' => [
        'title' => 'Kariyer Bilgileri',
        'education_level' => 'Eğitim Seviyesi',
        'education_field' => 'Eğitim Alanı',
        'professional_skills' => 'Mesleki Beceriler',
        'driving_license' => 'Sürücü Belgesi',
        'native_language' => 'Ana Dil',
        'foreign_languages' => 'Yabancı Diller',
        'language' => 'Dil',
        'level' => 'Seviye',
        'add_language' => 'Dil Ekle',
        'save' => 'Bilgileri Güncelle',
    ],

    // Career Tab
    'career_tab' => [
        'education_info' => 'Eğitim Bilgileri',
        'education_level' => 'Eğitim Düzeyi',
        'education_field' => 'Eğitim Alanı',
        'select' => 'Seçiniz',
        'other' => 'Diğer',
        'other_field' => 'Diğer Meslek/Alan',
        'professional_skills' => 'Mesleki Yeterlilikler',
        'professional_skills_hint' => 'Mesleki yeterliliklerinizi ve sertifikalarınızı yazınız',

        'language_driving' => 'Dil ve Sürücü Belgesi',
        'driving_license' => 'Sürücü Ehliyeti',
        'no_license' => 'Yok',
        'native_language' => 'Ana Dili',
        'foreign_languages' => 'Yabancı Diller',
        'language' => 'Dil',
        'level' => 'Seviye',
        'add_language' => 'Dil Ekle',

        'passport_info' => 'Pasaport Bilgileri',
        'has_passport' => 'Pasaportum var',
        'passport_type' => 'Pasaport Türü',

        'visa_info' => 'Vize Başvuru Bilgileri',
        'application_status' => 'Başvuru Durumu',
        'appointment_date' => 'Randevu Tarihi',

        'residence_info' => 'İkametgah Bilgileri',
        'residence_city' => 'İkamet Ettiğiniz İl',
        'other_foreign' => 'Diğer (Yurtdışı)',

        'update_info' => 'Bilgileri Güncelle',

        'validation' => [
            'education_level_required' => 'Eğitim düzeyi seçimi gerekli',
            'residence_city_required' => 'İkamet ili seçimi gerekli',
            'native_language_required' => 'Ana dil seçimi gerekli'
        ]
    ],
    // Access Control
    'access_denied' => 'Bu alana erişim izniniz yok',
    'edit_denied' => 'Kullanıcı düzenleme izniniz yok',
    'permission_denied' => 'Kullanıcı izinlerini yönetme yetkiniz yok',

    // Form messages
    'form' => [
        'error_title' => 'Form Hatası',
        'error_text' => 'Lütfen form alanlarını kontrol ediniz',
        'success_title' => 'Başarılı!',
        'success_text' => 'Kullanıcı başarıyla oluşturuldu',
        'error_title_general' => 'Hata!',
        'error_text_general' => 'Kullanıcı oluşturulurken bir hata oluştu',
        'error_title_request' => 'İstek Hatası',
        'error_text_request' => 'Sunucuyla iletişim sırasında bir hata oluştu',
        'button_ok' => 'Tamam',
    ],

    // Select2 fields
    'select2' => [
        'select_country' => 'Ülke seçiniz',
        'select_country_first' => 'Önce ülke seçiniz',
        'select_city' => 'Şehir seçiniz',
    ],

    // Validation Messages
    'validation' => [
        'firstName' => [
            'required' => 'Ad alanı zorunludur',
            'minLength' => 'Ad en az 2 karakter uzunluğunda olmalıdır',
            'maxLength' => 'Ad 50 karakteri geçemez',
            'regex_match' => 'Ad yalnızca harf, boşluk, nokta, kesme işareti veya tire içerebilir',
        ],
        'lastName' => [
            'required' => 'Soyad alanı zorunludur',
            'minLength' => 'Soyad en az 2 karakter uzunluğunda olmalıdır',
            'maxLength' => 'Soyad 50 karakteri geçemez',
            'regex_match' => 'Soyad yalnızca harf, boşluk, nokta, kesme işareti veya tire içerebilir',
        ],
        'email' => [
            'required' => 'E-posta adresi zorunludur',
            'valid' => 'Lütfen geçerli bir e-posta adresi giriniz',
            'maxLength' => 'E-posta adresi 254 karakteri geçemez',
            'unique' => 'Bu e-posta adresi zaten kullanımda'
        ],
        'age' => [
            'required' => 'Yaş alanı zorunludur',
            'numeric' => 'Yaş bir sayı olmalıdır',
            'min' => 'Yaş 0\'dan büyük olmalıdır',
            'max' => 'Yaş 150\'den küçük olmalıdır'
        ],
        'gender' => [
            'required' => 'Cinsiyet alanı zorunludur',
            'invalid' => 'Lütfen geçerli bir cinsiyet seçiniz'
        ],
        'phoneCountryCode' => [
            'required' => 'Ülke kodu zorunludur',
            'invalid' => 'Lütfen geçerli bir ülke kodu seçiniz'
        ],
        'phone' => [
            'required' => 'Telefon numarası zorunludur',
            'numeric' => 'Telefon numarası sadece rakam, boşluk veya +, -, (, ) karakterlerini içerebilir',
            'minLength' => 'Telefon numarası en az 7 karakter olmalıdır',
            'maxLength' => 'Telefon numarası en fazla 20 karakter olabilir'
        ],
        'groups' => [
            'invalid' => 'Seçilen gruplardan bir veya daha fazlası geçersiz'
        ],
        'permissions' => [
            'invalid' => 'Seçilen izinlerden bir veya daha fazlası geçersiz'
        ],
        'country' => ['invalid' => 'Lütfen geçerli bir ülke seçiniz'],
        'city' => ['maxLength' => 'Şehir alanı 20 karakteri geçemez'],
        'nationality' => ['maxLength' => 'Uyruk alanı 50 karakteri geçemez'],
        'notes' => ['maxLength' => 'Yönetici notları 5000 karakteri geçemez'],
        'status' => ['invalid' => 'Geçersiz hesap durumu değeri'],
        'image' => ['invalid' => 'Geçersiz profil görseli. Yalnızca JPG, PNG veya WEBP (en fazla 2 MB) yükleyebilirsiniz.'],
    ],

    'language' => [
        'level' => [
            'A1' => 'Başlangıç',
            'A2' => 'Temel',
            'B1' => 'Orta',
            'B2' => 'İyi',
            'C1' => 'İleri',
            'C2' => 'Uzman',
        ],
    ],
    // Form Sections
    'location_info' => 'Konum Bilgileri',
    // Form Fields
    'last_name' => 'Soyad',
    'nationality' => 'Uyruk',
    'phone_country_code' => 'Ülke Kodu',
    // Form Help Text
    'select' => 'Seçiniz',
    // Buttons
    'back' => 'Geri Dön',

    // Form Validation Messages (additional)
    'last_name_required' => 'Soyad alanı zorunludur (2-50 karakter)',
    'gender_required' => 'Cinsiyet seçimi gerekli',
    'age_required' => 'Yaş 1-149 arasında olmalıdır',
    'phone_required' => 'Geçerli bir telefon numarası giriniz (7-20 karakter)',
    'nationality_required' => 'Uyruk seçimi gerekli',
    'country_required' => 'Ülke seçimi gerekli',
    'city_required' => 'Şehir seçimi gerekli',

    // Groups/Roles (Base Shield Core Groups)
    'groups' => [
        'superadmin' => [
            'title' => 'Süper Yönetici',
            'description' => 'Sistem üzerinde tam yetkiye sahiptir.'
        ],
        'admin' => [
            'title' => 'Yönetici',
            'description' => 'Sistemin günlük yönetim ve kontrol yetkisine sahiptir.'
        ],
        'developer' => [
            'title' => 'Geliştirici',
            'description' => 'Sistem geliştirme ve programlama yetkisine sahiptir.'
        ],
        'user' => [
            'title' => 'Kullanıcı',
            'description' => 'Standart sistem kullanıcısıdır.'
        ],
        'beta' => [
            'title' => 'Beta Kullanıcısı',
            'description' => 'Beta aşamasındaki özelliklere erişim yetkisine sahiptir.'
        ],
    ],

    // Camera Interface
    'camera' => [
        'take_photo' => 'Fotoğraf Çek',
        'retake' => 'Tekrar Çek',
        'save' => 'Kaydet ve Yükle',
        'close' => 'Kapat'
    ],

    // Core Shield & UserMng permission names and descriptions
    // (All other modules resolve their own titles/descriptions via their own Config/Module.php & Config/Registrar.php)
    'permission_names' => [
        'admin.access' => [
            'title' => 'Yönetici Alanı Erişimi',
            'description' => 'Yönetici paneline giriş yapma yetkisi.'
        ],
        'admin.settings' => [
            'title' => 'Sistem Ayarları',
            'description' => 'Genel sistem ayarlarını ve yapılandırmalarını yönetme yetkisi.'
        ],
        'users.manage-admins' => [
            'title' => 'Yöneticileri Yönetme',
            'description' => 'Diğer yönetici hesaplarını yönetme yetkisi.'
        ],
        'users.create' => [
            'title' => 'Standart Kullanıcı Oluşturma',
            'description' => 'Yönetici olmayan standart kullanıcı hesapları oluşturma yetkisi.'
        ],
        'users.edit' => [
            'title' => 'Standart Kullanıcı Düzenleme',
            'description' => 'Standart kullanıcı hesap bilgilerini düzenleme yetkisi.'
        ],
        'users.delete' => [
            'title' => 'Standart Kullanıcı Silme',
            'description' => 'Standart kullanıcı hesaplarını silme yetkisi.'
        ],
        'beta.access' => [
            'title' => 'Beta Özellikleri',
            'description' => 'Geliştirme aşamasındaki deneysel beta özelliklerine erişim yetkisi.'
        ],
        'usermng.access' => [
            'title' => 'Kullanıcı Yönetimi Erişimi',
            'description' => 'Kullanıcı yönetimi listesini görüntüleme yetkisi.'
        ],
        'usermng.view' => [
            'title' => 'Kullanıcı Detay Görüntüleme',
            'description' => 'Kullanıcı profil ve güvenlik detaylarını salt okunur inceleme yetkisi.'
        ],
        'usermng.action' => [
            'title' => 'Kullanıcı Yönetimi İşlemleri',
            'description' => 'Kullanıcı ekleme, düzenleme, durum değiştirme ve silme yetkisi.'
        ],
    ],

    // Controller & API Messages
    'user_not_found'          => 'Kullanıcı bulunamadı.',
    'status_update_success'   => 'Kullanıcı durumu başarıyla güncellendi.',
    'status_update_error'     => 'Kullanıcı durumu güncellenemedi.',
    'notes_saved_success'     => 'Yönetici notları başarıyla kaydedildi.',
    'invalid_request'         => 'Geçersiz istek yöntemi.',
    'no_file_uploaded'        => 'Dosya yüklenmedi.',
    'image_updated_success'   => 'Profil resmi başarıyla güncellendi.',
    'country_code_required'   => 'Ülke kodu belirtilmedi.',
    'password_user_id_req'    => 'Kullanıcı ID gereklidir.',
    'password_user_id_int'    => 'Geçersiz kullanıcı ID.',
    'password_new_req'        => 'Yeni şifre alanı zorunludur.',
    'password_min_length'     => 'Yeni şifre en az 8 karakter olmalıdır.',
    'password_max_length'     => 'Yeni şifre izin verilen maksimum uzunluğu aşamaz.',
    'password_confirm_req'    => 'Şifre tekrarı alanı zorunludur.',
    'gender_male'             => 'Erkek',
    'gender_female'           => 'Kadın',
    'login_success'                => 'Giriş başarılı!',
    'invalid_email_or_password'    => 'E-posta veya şifre hatalı',
    'logout_success'               => 'Başarıyla çıkış yapıldı.',
    'invalid_username_or_password' => 'Kullanıcı adı veya şifre hatalı',

    'manifest' => [
        'title'       => 'Kullanıcı Yönetimi',
        'description' => 'CodeIgniter Shield tabanlı sistem kullanıcı hesapları, durum kontrolü, kullanıcı ekleme/düzenleme ve güvenlik işlemleri yönetimi.',
        'menu_header' => 'Sistem Yönetimi',
        'menu_item'   => 'Kullanıcı Yönetimi',
        'cat_label'   => 'Kullanıcı Yönetimi',
    ],
    'registrar' => [
        'usermng_access' => 'Kullanıcı yönetimi listesine erişebilir',
        'usermng_view'   => 'Kullanıcı detaylarını görüntüleyebilir',
        'usermng_action' => 'Kullanıcı ekleyebilir, düzenleyebilir, durumunu değiştirebilir ve silebilir',
    ],

    'auth_page' => [
        'login_subtitle'       => 'Lütfen hesabınıza giriş yapmak için bilgilerinizi giriniz.',
        'google_login'         => 'Google ile Giriş Yap',
        'google_register'      => 'Google ile Kayıt Ol',
        'or_with_email'        => 'veya e-posta ile',
        'email_placeholder'    => 'ornek@alanadi.com',
        'username_placeholder' => 'kullanici.adi',
        'register_subtitle'    => '{0} ailesine katılmak için hemen hesabınızı oluşturun.',
        'forgot_title'         => 'Şifremi Unuttum',
        'forgot_heading'       => 'Şifrenizi mi Unuttunuz?',
        'forgot_subtitle'      => 'Hesabınıza kayıtlı e-posta adresinizi girin, size tek tıkla şifresiz giriş yapabileceğiniz güvenli bir bağlantı gönderelim.',
        'send_magic_link'      => 'Giriş Bağlantısı Gönder',
        'spam_notice'          => "E-posta gelen kutunuza birkaç dakika içinde ulaşmazsa lütfen 'Spam / İstenmeyen' klasörünüzü kontrol ediniz.",
        'twofa_subtitle'       => 'Güvenliğiniz için kayıtlı e-posta adresinize tek kullanımlık 6 haneli bir doğrulama kodu göndereceğiz.',
        'twofa_verify_sub'     => 'E-posta adresinize gönderilen 6 haneli güvenlik kodunu aşağıya giriniz.',
        'activate_subtitle'    => 'Hesabınızı etkinleştirmek için e-posta adresinize gönderilen 6 haneli aktivasyon kodunu giriniz.',
        'code_label'           => '6 Haneli Doğrulama Kodu',
        'all_rights_reserved'  => 'Tüm hakları saklıdır.',
        'switch_to_en'         => 'Switch to English',
        'switch_to_tr'         => 'Türkçe\'ye Geç',
    ],

    // UI & Audit Trail Keys
    'password_reset_by_admin'     => '******** (Yönetici tarafından sıfırlandı)',
    'user_can_login'              => 'Kullanıcı sisteme giriş yapabilir',
    'user_account_passive'        => 'Kullanıcı hesabı pasif durumda',
    'user_account_active'         => 'Kullanıcı Hesabı Aktif',
    'user_account_passive_label'  => 'Kullanıcı Hesabı Pasif',
    'export_csv_excel'            => 'CSV / Excel İndir',
    'csv_excel'                   => 'CSV / Excel',
    'total_prefix'                => 'Toplam',
    'records_from'                => 'kayıttan',
    'showing_sfx'                 => 'gösteriliyor.',
    'first_page'                  => 'İlk Sayfa',
    'prev_page'                   => 'Önceki Sayfa',
    'next_page'                   => 'Sonraki Sayfa',
    'last_page'                   => 'Son Sayfa',
    'upload_image'                => 'Resim Yükle',
    'image_format_hint'           => 'JPG, PNG, WEBP formatı (Max: 2MB)',
    'phone_number'                => 'Telefon Numarası',
    'code_short'                  => 'Kod',
    'save_tab_info_sfx'           => 'Bilgilerini Kaydet',
    'tab_saved_sfx'               => 'başarıyla kaydedildi.',
    'admin_notes_hint'            => 'Bu alandan kullanıcı ile ilgili özel yönetim notlarını kaydedebilirsiniz.',
    'admin_notes_label'           => 'Yönetici Notları',
    'admin_notes_placeholder'     => 'Kullanıcı hakkında notlar yazabilirsiniz...',
    'save_notes_btn'              => 'Notları Kaydet',
    'username_readonly'           => 'Kullanıcı Adı (Değiştirilemez)',
    'registered_email_readonly'   => 'Kayıtlı E-Posta (Değiştirilemez)',
    'no_email_address'            => 'E-Posta Adresi Yok',
    'min_6_chars_placeholder'     => 'En az 8 karakter',
    'repeat_password_placeholder' => 'Şifreyi tekrar giriniz',
    'audit_trail_title'           => 'Kullanıcı & Profil İşlem Geçmişi (Audit Trail)',
    'audit_trail_subtitle'        => 'Bu kullanıcı hesabı ve profili üzerinde gerçekleşen son değişiklikler',
    'audit_action_sfx'            => 'İşlem',
    'audit_empty'                 => 'Henüz kayıtlı bir işlem geçmişi bulunmuyor.',
    'system_actor'                => 'Sistem',
    'shield_groups_heading'       => 'Kullanıcı Rol Grupları (Shield Groups)',
    'active_permissions_sfx'      => 'Aktif Yetki',
    'module_categories_heading'   => 'Modül Kategorileri',
    'permissions_sfx'             => 'Yetkileri',
    'toggle_all_category'         => 'Tümünü Seç / Kaldır',
    'inherited_prefix'            => 'Miras',
    'direct_badge'                => 'Doğrudan',
    'update_roles_and_perms_btn'  => 'Rol & Yetkileri Güncelle',
    'direct_perms_sfx'            => 'Özel Yetki',
    'direct_perms_tooltip'          => 'Doğrudan tanımlanmış özel yetkiler (düzenlemek için tıklayın):',
    'direct_perms_readonly_tooltip' => 'Doğrudan tanımlanmış özel yetkiler:',
    'filter_direct_perms_only'    => 'Sadece Özel Yetkililer',
    'direct_perms_category_title' => 'Özel Yetkiler',
    'direct_perms_category_hint'  => 'Standart rol grupları dışında bu kullanıcıya doğrudan tanımlanan özel yetkiler.',
    'direct_perms_empty'          => 'Bu kullanıcıya tanımlı özel yetki bulunmuyor. Soldaki modül kategorilerinden doğrudan yetki ekleyebilirsiniz.',
    'you_badge'                   => 'Siz',
    'self_status_locked_hint'     => 'Kendi hesabınızı pasife alamazsınız',
    'self_delete_locked_hint'     => 'Kendi hesabınızı silemezsiniz',
    'protected_account_hint'      => 'Bu hesabı yönetmek için yetki seviyeniz yeterli değil',
    'quick_permissions_hint'      => 'Rol ve yetkileri düzenle',
    'kpi_total_users'             => 'Toplam Kullanıcı',
    'kpi_active_users'            => 'Aktif Hesap',
    'kpi_inactive_users'          => 'Pasif Hesap',
    'kpi_direct_perm_users'       => 'Özel Yetkili',
    'last_active_col'             => 'Son Aktiflik',
    'never_active'                => 'Henüz giriş yok',
    'unsaved_perms_warning'       => 'Kaydedilmemiş rol veya yetki değişiklikleriniz var.',
    'min_8_chars_placeholder'     => 'En az 8 karakter (Büyük/küçük harf, rakam, sembol)',
    'show_password'               => 'Şifreyi göster',
    'hide_password'               => 'Şifreyi gizle',
    'generate_password_btn'       => 'Güçlü Şifre Üret',
    'copy_password_btn'           => 'Şifreyi Kopyala',
    'password_copied'             => 'Kopyalandı!',
    'selected_file_prefix'        => 'Seçilen dosya:',
    'readonly_badge'              => 'Salt Okunur Görünüm',
    'readonly_notice'             => 'Bu kullanıcı kaydını salt okunur modda görüntülüyorsunuz. Değişiklik yapma yetkiniz bulunmuyor.',
    'view_user_details'           => 'Kullanıcı Detayları',
    'view_only_hint'              => 'Kullanıcı detaylarını salt okunur görüntüle',
    'optimistic_conflict'         => 'Bu kullanıcı kaydı başka bir oturumda güncellendi. Güncel veriler yüklendi, lütfen kontrol edip tekrar deneyin.',
    'image_size_exceeded'           => 'Seçilen görsel 2 MB sınırını aşıyor.',
    'email_filter_placeholder'      => 'E-posta ara...',
    'username_invalid_chars'        => 'Kullanıcı adı yalnızca harf, rakam ve nokta (.) içerebilir.',
    'username_taken'                => 'Bu kullanıcı adı zaten kullanımda.',
    'perm_panel'                  => [
        'group_sfx'                 => 'Grup',
        'permission_sfx'            => 'Yetki',
        'category_sfx'              => 'Kategori',
        'selected_sfx'              => 'Aktif',
        'search_group_placeholder'  => 'Rol grubu ara...',
        'search_perm_placeholder'   => 'İzin kodu veya açıklama ara...',
        'permission_matrix_heading' => 'Doğrudan Özel Yetki Matrisi',
        'module_permissions_sfx'    => 'Modül Yetkileri',
        'manifest_permissions_hint' => 'Grup mirası dışındaki özel izinleri bu kullanıcıya doğrudan atayabilirsiniz.',
        'select_all'                => 'Tümünü Seç',
        'clear_all'                 => 'Temizle',
        'select_all_in_category'    => 'Kategoridekileri Seç',
        'deselect_all_in_category'  => 'Kategoridekileri Kaldır',
        'saving'                    => 'Kaydediliyor...',
        'reset_changes_btn'         => 'Değişiklikleri Geri Al',
    ],
    // Google OAuth 2.0 sign-in & consent-verified registration
    'google_auth' => [
        'continue_with_google'      => 'Google ile Devam Et',
        'or_divider'                => 'veya',
        'complete_title'            => 'Google ile Kaydı Tamamla',
        'complete_subtitle'         => 'Hesabınızı oluşturmak için kullanıcı adınızı belirleyin ve yasal metinleri onaylayın.',
        'verified_email_label'      => 'Doğrulanmış Google E-Postası',
        'verified_email_hint'       => 'Bu e-posta Google hesabınızdan doğrulanmış olarak alındı ve değiştirilemez.',
        'username_label'            => 'Kullanıcı Adı',
        'username_hint'             => '3–30 karakter; yalnızca harf, rakam ve nokta (.) kullanabilirsiniz.',
        'complete_submit'           => 'Kaydı Tamamla ve Giriş Yap',
        'cancel_back'               => 'Giriş Ekranına Dön',
        'disabled_or_unconfigured'  => 'Google ile giriş şu anda devre dışı veya sunucuda yapılandırılmamış.',
        'registration_disabled'     => 'Yeni kullanıcı kayıtları şu anda kapalıdır. Yalnızca mevcut hesaplarla giriş yapabilirsiniz.',
        'cancelled'                 => 'Google girişi iptal edildi.',
        'invalid_state'             => 'Google oturum güvenlik doğrulaması geçersiz veya süresi dolmuş. Lütfen tekrar deneyin.',
        'oauth_error'               => 'Google ile kimlik doğrulama tamamlanamadı. Lütfen daha sonra tekrar deneyin.',
        'unverified_email'          => 'Google hesabınıza ait doğrulanmış bir e-posta adresi alınamadı.',
        'session_expired'           => 'Google kayıt oturumunuzun süresi doldu. Lütfen Google ile tekrar devam edin.',
        'account_inactive'          => 'Bu hesap devre dışı veya askıya alınmış olduğu için giriş yapılamadı.',
        'link_conflict'             => 'Bu Google hesabı sistemde başka bir kullanıcıya bağlı.',
        'create_failed'             => 'Hesap oluşturulurken beklenmeyen bir hata oluştu. Lütfen tekrar deneyin.',
        'login_success'             => 'Google hesabınızla başarıyla giriş yaptınız.',
        'register_success'          => 'Google hesabınızla kaydınız tamamlandı ve giriş yapıldı.',
    ],
    // Fallback username shown in the audit history for entries without a user
    'audit_system_user' => 'Sistem',
];
