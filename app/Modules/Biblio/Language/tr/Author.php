<?php

declare(strict_types=1);

/**
 * Biblio Module — Authors Language File (Turkish - tr)
 *
 * Shared by `lang('Author.xxx')` (PHP / HTML) and `useI18n().t('Author.xxx')` (Vue 3 SPA).
 */
return [
    // Common actions and messages
    'module_name'                => 'Yazarlar',
    'add_title'                  => 'Yeni Yazar Ekle',
    'edit_title'                 => 'Yazarı Düzenle',
    'list_title'                 => 'Yazar Listesi',
    'add_new'                    => 'Yeni Yazar Ekle',
    'edit'                       => 'Düzenle',
    'delete'                     => 'Yazarı Sil',
    'actions'                    => 'İşlemler',
    'no_records'                 => 'Hiç yazar bulunamadı.',
    'confirm_delete'             => 'Bu yazarı silmek istediğinizden emin misiniz?',

    // Delete confirmation
    'delete_confirm_title'       => 'Silmeyi Onayla',
    'delete_confirm_button'      => 'Evet, sil!',
    'delete_cancel_button'       => 'İptal',

    // Search placeholders
    'search_name_placeholder'    => 'İsme göre ara...',
    'search_bio_placeholder'     => 'Biyografide ara...',

    // Success and error messages
    'created_success'            => 'Yazar başarıyla oluşturuldu.',
    'updated_success'            => 'Yazar başarıyla güncellendi.',
    'deleted_success'            => 'Yazar başarıyla silindi.',
    'create_error'               => 'Yazar oluşturulamadı.',
    'update_error'               => 'Yazar güncellenemedi.',
    'delete_error'               => 'Yazar silinemedi.',
    'record_not_found'           => 'Yazar bulunamadı.',
    'concurrent_update_conflict' => 'Bu yazar siz düzenlerken başka bir kullanıcı tarafından güncellendi. Lütfen güncel veriyi yükleyip tekrar deneyin.',
    'conflict_error'             => 'Bu yazar başka bir kullanıcı tarafından güncellendi. Güncel veri yüklendi, lütfen kontrol edip tekrar kaydedin.',
    'validation_error'           => 'Doğrulama hatası oluştu.',
    'have_dependencies'          => 'Bu yazara bağlı kayıtlar var.',

    // Field labels
    'author_name'                => 'Yazar Adı',
    'author_biography'           => 'Biyografi',
    'biography_help_text'        => 'Yazarın detaylı biyografisini giriniz.',
    'book_count'                 => 'Kitap Sayısı',
    'books_badge'                => '{0} Kitap',
    'view_books'                 => 'Kitapları Gör',
    'list_books_by_author'       => 'Bu yazara ait kitapları listele',
    'soft_delete_desc'           => 'Kayıt Çöp Kutusu\'na taşınacaktır (istenildiğinde geri yüklenebilir).',
    'cancel'                     => 'İptal',
    'update'                     => 'Güncelle',
    'back'                       => 'Geri Dön',

    // Form fields
    'field' => [
        'name' => [
            'placeholder' => 'Yazar adını girin...',
            'required'    => 'Yazar adı gereklidir.',
        ],
        'biography' => [
            'placeholder' => 'Yazar biyografisini girin...',
        ],
    ],

    // Validation messages
    'validation' => [
        'name' => [
            'required'        => 'Yazar adı gereklidir.',
            'unique'          => 'Bu isimli yazar kayıtlıdır.',
            'unique_in_trash' => 'Bu yazar adıyla Çöp Kutusu\'nda silinmiş bir kayıt bulunuyor. Lütfen önce Çöp Kutusu\'ndan geri yükleyin veya kalıcı olarak silin.',
            'min_length'      => 'Yazar adı en az 2 karakter uzunluğunda olmalıdır.',
            'max_length'      => 'Yazar adı en fazla 255 karakter uzunluğunda olabilir.',
        ],
        'biography' => [
            'max_length' => 'Yazar biyografisi en fazla 1000 karakter uzunluğunda olabilir.',
        ],
    ],

    'button' => [
        'search' => 'Ara',
        'reset'  => 'Sıfırla',
        'save'   => 'Kaydet',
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
    'dependency_active_books'  => 'Bu yazara ait {0} adet aktif kitap bulunmaktadır ({1}). Önce bu kitapları silmeli veya başka bir yazara aktarmalısınız.',
    'dependency_trashed_books' => 'Bu yazara ait {0} adet çöp kutusunda kitap bulunmaktadır. Önce çöp kutusundaki kitapları kalıcı olarak silmelisiniz.',
];
