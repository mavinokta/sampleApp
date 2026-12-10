<?php

declare(strict_types=1);

/**
 * Biblio Module — Book Catalog Language File (Turkish - tr)
 *
 * Shared by `lang('Book.xxx')` (PHP / HTML) and `useI18n().t('Book.xxx')` (Vue 3 SPA).
 */
return [
    // Common actions and messages
    'title'                      => 'Kitaplar',
    'module_name'                => 'Kitaplar',
    'list_title'                 => 'Kitap Listesi',
    'show_title'                 => 'Kitap Detayları',
    'add_new'                    => 'Yeni Kitap Ekle',
    'add'                        => 'Ekle',
    'edit'                       => 'Düzenle',
    'delete'                     => 'Sil',
    'view'                       => 'Görüntüle',
    'search'                     => 'Ara',
    'reset'                      => 'Sıfırla',
    'actions'                    => 'İşlemler',
    'no_records'                 => 'Hiç kitap bulunamadı.',
    'confirm_delete'             => 'Bu kitabı silmek istediğinizden emin misiniz?',
    'total_records'              => 'Toplam: {0}, Gösterilen: {1}',

    // Add, Edit and Delete Titles
    'add_title'                  => 'Yeni Kitap Ekle',
    'edit_title'                 => 'Kitap Düzenle',
    'delete_title'               => 'Kitap Sil',

    // Delete confirmation
    'delete_confirm_title'       => 'Silmeyi Onayla',
    'delete_confirm_button'      => 'Evet, sil!',
    'delete_cancel_button'       => 'İptal',

    // Success and error messages
    'created_success'            => 'Kitap başarıyla oluşturuldu.',
    'updated_success'            => 'Kitap başarıyla güncellendi.',
    'deleted_success'            => 'Kitap başarıyla silindi.',
    'create_error'               => 'Kitap oluşturulamadı.',
    'update_error'               => 'Kitap güncellenemedi.',
    'delete_error'               => 'Kitap silinemedi.',
    'record_not_found'           => 'Kitap bulunamadı.',
    'bulk_update_success'        => 'Kitaplar başarıyla güncellendi.',
    'bulk_update_error'          => 'Kitaplar güncellenemedi.',
    'bulk_update'                => 'Toplu Güncelle',
    'selected_books'             => '{0} Kitap Seçildi',
    'all_categories'             => 'Tüm Kategoriler',
    'all_authors'                => 'Tüm Yazarlar',
    'all_statuses'               => 'Tüm Durumlar',
    'no_books_selected'          => 'Hiçbir kitap seçilmedi.',
    'no_changes'                 => 'Uygulanacak değişiklik yok.',
    'status_update_success'      => 'Kitap durumu başarıyla güncellendi.',
    'status_update_error'        => 'Kitap durumu güncellenemedi.',
    'validation_error'           => 'Form doğrulama hatası.',
    'concurrent_update_conflict' => 'Bu kitap siz düzenlerken başka bir kullanıcı tarafından güncellendi. Lütfen güncel veriyi yükleyip değişikliklerinizi tekrar uygulayın.',
    'conflict_error'             => 'Bu kayıt başka bir kullanıcı tarafından güncellendi. Güncel veri yüklendi, lütfen değişikliklerinizi kontrol edip tekrar kaydedin.',
    'gallery_image_alt'          => 'Galeri görseli',
    'image_preview_alt'          => 'Görsel önizleme',
    'gallery_files_skipped'      => 'Şu galeri dosyaları reddedildi (yalnızca JPG, PNG, WEBP, GIF, en fazla 2MB): {0}',
    'bulk_too_many'              => 'Tek seferde en fazla {0} kayıt işlenebilir.',
    'bulk_action_error'          => 'Toplu işlem sırasında bir hata oluştu, hiçbir değişiklik uygulanmadı.',

    // Field labels
    'book_name'                  => 'Kitap Adı',
    'book_description'           => 'Açıklama',
    'book_author_id'             => 'Yazar',
    'book_category_id'           => 'Kategori',
    'book_isbn'                  => 'ISBN',
    'book_publish_date'          => 'Yayın Tarihi',
    'book_editor'                => 'Editör',
    'is_active_label'            => 'Aktif',
    'book_image'                 => 'Kapak Resmi',
    'book_author_name'           => 'Yazar Adı',
    'book_active'                => 'Aktiflik Durumu',
    'singing_days'               => 'İmza Günleri',

    // Help texts
    'description_help_text'      => 'Kitabın detaylı açıklamasını giriniz.',

    // Form fields
    'field' => [
        'author' => [
            'select' => 'Yazar seçiniz...',
        ],
        'category' => [
            'select' => 'Kategori seçiniz...',
        ],
        'active'   => 'Aktif',
        'inactive' => 'Pasif',
        'status'   => 'Durum',
    ],

    // Validation messages
    'validation' => [
        'name' => [
            'required'        => 'Kitap adı gereklidir.',
            'unique'          => 'Kitap adı benzersiz olmalıdır.',
            'unique_in_trash' => 'Bu kitap adıyla Çöp Kutusu\'nda silinmiş bir kayıt bulunuyor. Lütfen önce Çöp Kutusu\'ndan geri yükleyin veya kalıcı olarak silin.',
            'min_length'      => 'Kitap adı en az 2 karakter uzunluğunda olmalıdır.',
            'max_length'      => 'Kitap adı en fazla 255 karakter uzunluğunda olabilir.',
        ],
        'author' => [
            'required'  => 'Yazar ID gereklidir.',
            'numeric'   => 'Yazar ID sayısal olmalıdır.',
            'not_found' => 'Seçilen yazar bulunamadı veya çöp kutusunda.',
        ],
        'description' => [
            'max_length' => 'Açıklama en fazla 5000 karakter uzunluğunda olabilir.',
        ],
        'isbn' => [
            'min_length' => 'ISBN en az 10 karakter uzunluğunda olmalıdır.',
            'max_length' => 'ISBN en fazla 20 karakter uzunluğunda olabilir.',
            'format'     => 'ISBN yalnızca rakam, X ve tire (-) içerebilir.',
        ],
        'publish_date' => [
            'valid_date' => 'Yayın tarihi geçerli bir tarih olmalıdır (YYYY-AA-GG).',
        ],
        'singingdays' => [
            'invalid' => 'İmza günü aralığı geçersiz. Biçim: GG.AA.YYYY - GG.AA.YYYY',
            'order'   => 'İmza günü başlangıç tarihi bitiş tarihinden sonra olamaz.',
        ],
        'editor' => [
            'max_length' => 'Editör adı en fazla 255 karakter uzunluğunda olabilir.',
        ],
        'category' => [
            'required'  => 'Kategori ID gereklidir.',
            'numeric'   => 'Kategori ID sayısal olmalıdır.',
            'not_found' => 'Seçilen kategori bulunamadı veya çöp kutusunda.',
        ],
        'image' => [
            'is_image' => 'Yüklenen dosya bir resim olmalıdır.',
            'mime_in'  => 'Resim JPG, JPEG, PNG, WEBP veya GIF formatında olmalıdır.',
            'max_size' => 'Resim boyutu 2MB\'ı geçmemelidir.',
        ],
        'is_active' => [
            'in_list' => 'Aktiflik durumu yalnızca 0 veya 1 olabilir.',
        ],
        'gallery_direction' => [
            'required' => 'Galeri sıralama yönü gereklidir.',
            'in_list'  => 'Galeri sıralama yönü geçersiz.',
        ],
    ],

    'server_error' => 'Sunucu hatası oluştu.',

    // Toast messages
    'toast' => [
        'success' => [
            'title' => 'Başarılı!',
        ],
        'error' => [
            'title' => 'Hata!',
        ],
        'update' => [
            'title' => 'Başarılı!',
        ],
        'delete' => [
            'title'   => 'Başarılı!',
            'message' => 'Kitap başarıyla silindi.',
        ],
        'warning' => [
            'title'   => 'Uyarı!',
            'message' => 'Lütfen formdaki doğrulama hatalarını kontrol edin.',
        ],
        'status' => [
            'success_title'      => 'Başarılı',
            'error_title'        => 'Hata',
            'server_error_title' => 'Sunucu Hatası',
        ],
    ],

    // Additional UI, Gallery, Quick-View, Bulk & Quick-Add translations
    'export_csv'                 => 'CSV / Excel İndir',
    'csv_excel'                  => 'CSV / Excel',
    'search_book_name'           => 'Kitap Adı ile ara...',
    'search_isbn'                => 'ISBN ile ara...',
    'bulk_select_status'         => '-- Durum Seç --',
    'bulk_select_category'       => '-- Kategori Seç --',
    'bulk_select_author'         => '-- Yazar Seç --',
    'bulk_delete'                => 'Seçilenleri Sil',
    'bulk_delete_confirm'        => 'Seçili kitapları Çöp Kutusu\'na taşımak istediğinize emin misiniz?',
    'quick_view_title'           => 'Kitap Hızlı Önizleme',
    'full_detail_page'           => 'Tam Detay Sayfası',
    'soft_delete_desc'           => 'Kayıt Çöp Kutusu\'na taşınacaktır (istenildiğinde geri yüklenebilir).',
    'filter_by_author_title'     => 'Bu yazara ait kitapları filtrele',
    'filter_by_category_title'   => 'Bu kategoriye ait kitapları filtrele',
    'click_to_select_image'      => 'Resim Seçmek için Tıklayın',
    'click_to_change_image'      => 'Değiştirmek için Tıklayın',
    'image_formats_hint'         => 'JPG, PNG, WEBP, GIF (Maks. 2MB)',
    'remove_image'               => 'Resmi Kaldır',
    'gallery_title'              => 'Kitap Galerisi (Çoklu Resim)',
    'gallery_subtitle_add'       => 'Ek görseller yükleyin veya kapak seçin',
    'gallery_subtitle_edit'      => 'Yıldız ile ana kapak yapın veya silin',
    'gallery_add_multi'          => 'Çoklu Ekle',
    'gallery_empty_click'        => 'Çoklu galeri resmi seçmek için tıklayın',
    'gallery_saved_images'       => 'Kayıtlı Galeri Görselleri',
    'gallery_new_uploads'        => 'Yeni Yüklenecekler',
    'gallery_set_cover'          => 'Ana Kapak Resmi Yap',
    'gallery_move_left'          => 'Sola Taşı',
    'gallery_move_right'         => 'Sağa Taşı',
    'gallery_zoom'               => 'Büyüt',
    'zoom_image'                 => 'Görseli Büyüt',
    'gallery_count'              => '{0} Görsel',
    'quick_add_author'           => 'Yeni Yazar',
    'quick_add_author_title'     => 'Hızlı Yazar Ekle',
    'quick_add_category'         => 'Yeni Kategori',
    'quick_add_category_title'   => 'Hızlı Kategori Ekle',
    'save_and_select'            => 'Kaydet ve Seç',
    'cancel'                     => 'İptal',
    'save'                       => 'Kaydet',
    'update'                     => 'Güncelle',
    'back'                       => 'Geri Dön',
    'no_cover_image'             => 'Kapak Resmi Yok',
    'no_singing_days'            => 'Bu kitap için tanımlanmış imza günü bulunmamaktadır.',
    'select_date_range_error'    => 'Lütfen başlangıç ve bitiş tarihlerini takvimden seçiniz.',
    'invalid_date_range_error'   => 'Bitiş tarihi başlangıç tarihinden önce olamaz.',
    'duplicate_date_range_error' => 'Bu imza günü tarih aralığı zaten eklenmiş.',
    'cover_selected_title'       => 'Kapak Seçildi',
    'cover_selected_msg'         => 'Seçilen görsel ana kapak resmi olarak ayarlandı.',
    'reorder_success_title'      => 'Sıralama Güncellendi',
    'reorder_success_msg'        => 'Galeri sıralaması güncellendi.',
    'gallery_empty_edit'         => 'Henüz galeri resmi yok. Eklemek için tıklayın.',
    'bulk_delete_success'        => '{0} kitap çöp kutusuna taşındı.',
    'bulk_update_count_success'  => '{0} kitap başarıyla güncellendi.',
    'gallery_not_found'          => 'Galeri resmi bulunamadı.',
    'gallery_deleted_success'    => 'Galeri resmi silindi.',
    'connection_error'           => 'Bağlantı hatası.',
    'id'                         => 'ID',
    'home'                       => 'Ana Sayfa',
    'loading'                    => 'Yükleniyor...',
    'per_page'                   => 'Sayfa Başına:',
    'click_to_activate'          => 'Aktif yapmak için tıklayın',
    'click_to_deactivate'        => 'Pasif yapmak için tıklayın',
    'bulk_make_active'           => 'Aktif Yap',
    'bulk_make_passive'          => 'Pasif Yap',
    'pagination' => [
        'first' => 'İlk Sayfa',
        'prev'  => 'Önceki',
        'next'  => 'Sonraki',
        'last'  => 'Son Sayfa',
        'page'  => 'Sayfa',
    ],
];
