<?php

declare(strict_types=1);

/**
 * Biblio Module — Categories Language File (Turkish - tr)
 *
 * Shared by `lang('Category.xxx')` (PHP / HTML) and `useI18n().t('Category.xxx')` (Vue 3 SPA).
 */
return [
    // Common actions and messages
    'module_name'                    => 'Kategoriler',
    'add_title'                      => 'Yeni Kategori Ekle',
    'edit_title'                     => 'Kategoriyi Düzenle',
    'list_title'                     => 'Kategori Listesi',
    'add_new'                        => 'Yeni Kategori Ekle',
    'edit'                           => 'Düzenle',
    'delete'                         => 'Kategoriyi Sil',
    'actions'                        => 'İşlemler',
    'no_records'                     => 'Hiç kategori bulunamadı.',
    'confirm_delete'                 => 'Bu kategoriyi silmek istediğinizden emin misiniz?',

    // Delete confirmation
    'delete_confirm_title'           => 'Silmeyi Onayla',
    'delete_confirm_button'          => 'Evet, sil!',
    'delete_cancel_button'           => 'İptal',

    // Search placeholders
    'search_name_placeholder'        => 'İsme göre ara...',
    'search_description_placeholder' => 'Açıklamada ara...',

    // Success and error messages
    'created_success'                => 'Kategori başarıyla oluşturuldu.',
    'updated_success'                => 'Kategori başarıyla güncellendi.',
    'deleted_success'                => 'Kategori başarıyla silindi.',
    'create_error'                   => 'Kategori oluşturulamadı.',
    'update_error'                   => 'Kategori güncellenemedi.',
    'delete_error'                   => 'Kategori silinemedi.',
    'record_not_found'               => 'Kategori bulunamadı.',
    'concurrent_update_conflict'     => 'Bu kategori siz düzenlerken başka bir kullanıcı tarafından güncellendi. Lütfen güncel veriyi yükleyip tekrar deneyin.',
    'conflict_error'                 => 'Bu kategori başka bir kullanıcı tarafından güncellendi. Güncel veri yüklendi, lütfen kontrol edip tekrar kaydedin.',
    'have_dependencies'              => 'Bu kategoriye bağlı kayıtlar var.',
    'validation_error'               => 'Doğrulama hatası oluştu.',

    // Field labels
    'category_name'                  => 'Kategori Adı',
    'category_description'           => 'Açıklama',
    'description_help_text'          => 'Kategorinin detaylı açıklamasını giriniz.',
    'book_count'                     => 'Kitap Sayısı',
    'books_badge'                    => '{0} Kitap',
    'view_books'                     => 'Kitapları Gör',
    'list_books_by_category'         => 'Bu kategoriye ait kitapları listele',
    'soft_delete_desc'               => 'Kayıt Çöp Kutusu\'na taşınacaktır (istenildiğinde geri yüklenebilir).',
    'cancel'                         => 'İptal',
    'update'                         => 'Güncelle',
    'back'                           => 'Geri Dön',

    // Form fields
    'field' => [
        'name' => [
            'placeholder' => 'Kategori adını girin...',
            'required'    => 'Kategori adı gereklidir.',
        ],
        'description' => [
            'placeholder' => 'Kategori açıklamasını girin...',
        ],
    ],

    'button' => [
        'search' => 'Ara',
        'reset'  => 'Sıfırla',
        'save'   => 'Kaydet',
    ],

    // Validation messages
    'validation' => [
        'name' => [
            'required'        => 'Kategori adı gereklidir.',
            'unique'          => 'Bu kategori adı zaten kayıtlıdır.',
            'unique_in_trash' => 'Bu kategori adıyla Çöp Kutusu\'nda silinmiş bir kayıt bulunuyor. Lütfen önce Çöp Kutusu\'ndan geri yükleyin veya kalıcı olarak silin.',
            'min_length'      => 'Kategori adı en az 2 karakter uzunluğunda olmalıdır.',
            'max_length'      => 'Kategori adı en fazla 255 karakter uzunluğunda olabilir.',
        ],
        'description' => [
            'max_length' => 'Kategori açıklaması en fazla 1000 karakter uzunluğunda olabilir.',
        ],
    ],

    // Toast messages
    'toast' => [
        'success' => [
            'title' => 'Başarılı!',
        ],
        'error' => [
            'title' => 'Hata!',
        ],
        'delete' => [
            'title' => 'Başarılı!',
        ],
        'warning' => [
            'message' => 'Lütfen formdaki doğrulama hatalarını kontrol edin.',
        ],
    ],
    'dependency_active_books'  => 'Bu kategoriye ait {0} adet aktif kitap bulunmaktadır ({1}). Önce bu kitapları silmeli veya başka bir kategoriye aktarmalısınız.',
    'dependency_trashed_books' => 'Bu kategoriye ait {0} adet çöp kutusunda kitap bulunmaktadır. Önce çöp kutusundaki kitapları kalıcı olarak silmelisiniz.',
];
