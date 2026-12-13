<?php

declare(strict_types=1);

/**
 * Biblio Module — Book Catalog Language File (German - de)
 *
 * Shared by `lang('Book.xxx')` (PHP / HTML) and `useI18n().t('Book.xxx')` (Vue 3 SPA).
 */
return [
    // Common actions and messages
    'title'                      => 'Bücher',
    'module_name'                => 'Bücher',
    'list_title'                 => 'Buchliste',
    'show_title'                 => 'Buchdetails',
    'add_new'                    => 'Neues Buch hinzufügen',
    'add'                        => 'Hinzufügen',
    'edit'                       => 'Bearbeiten',
    'delete'                     => 'Buch löschen',
    'view'                       => 'Buch anzeigen',
    'search'                     => 'Suchen',
    'reset'                      => 'Zurücksetzen',
    'actions'                    => 'Aktionen',
    'no_records'                 => 'Keine Bücher gefunden.',
    'confirm_delete'             => 'Möchten Sie dieses Buch wirklich löschen?',
    'total_records'              => 'Gesamt: {0}, Angezeigt: {1}',

    // Add, Edit and Delete Titles
    'add_title'                  => 'Neues Buch hinzufügen',
    'edit_title'                 => 'Buch bearbeiten',
    'delete_title'               => 'Buch löschen',

    // Delete confirmation
    'delete_confirm_title'       => 'Löschen bestätigen',
    'delete_confirm_button'      => 'Ja, löschen!',
    'delete_cancel_button'       => 'Abbrechen',

    // Success and error messages
    'created_success'            => 'Buch erfolgreich erstellt.',
    'updated_success'            => 'Buch erfolgreich aktualisiert.',
    'deleted_success'            => 'Buch erfolgreich gelöscht.',
    'create_error'               => 'Buch konnte nicht erstellt werden.',
    'update_error'               => 'Buch konnte nicht aktualisiert werden.',
    'delete_error'               => 'Buch konnte nicht gelöscht werden.',
    'record_not_found'           => 'Buch nicht gefunden.',
    'bulk_update_success'        => 'Bücher erfolgreich aktualisiert.',
    'bulk_update_error'          => 'Bücher konnten nicht aktualisiert werden.',
    'bulk_update'                => 'Massenaktualisierung',
    'selected_books'             => '{0} Bücher ausgewählt',
    'all_categories'             => 'Alle Kategorien',
    'all_authors'                => 'Alle Autoren',
    'all_statuses'               => 'Alle Status',
    'no_books_selected'          => 'Keine Bücher ausgewählt.',
    'no_changes'                 => 'Keine anzuwendenden Änderungen vorhanden.',
    'status_update_success'      => 'Buchstatus erfolgreich aktualisiert.',
    'status_update_error'        => 'Buchstatus konnte nicht aktualisiert werden.',
    'validation_error'           => 'Formularvalidierungsfehler.',
    'concurrent_update_conflict' => 'Dieses Buch wurde während Ihrer Bearbeitung von einem anderen Benutzer aktualisiert. Bitte laden Sie die neuesten Daten neu und wenden Sie Ihre Änderungen erneut an.',
    'conflict_error'             => 'Dieser Datensatz wurde von einem anderen Benutzer aktualisiert. Die neuesten Daten wurden geladen; bitte überprüfen Sie Ihre Änderungen und speichern Sie erneut.',
    'gallery_image_alt'          => 'Galeriebild',
    'image_preview_alt'          => 'Bildvorschau',
    'gallery_files_skipped'      => 'Die folgenden Galeriedateien wurden abgelehnt (nur JPG, PNG, WEBP, GIF, max. 2 MB): {0}',
    'bulk_too_many'              => 'Es können höchstens {0} Datensätze gleichzeitig verarbeitet werden.',
    'bulk_action_error'          => 'Während der Massenaktion ist ein Fehler aufgetreten; es wurden keine Änderungen vorgenommen.',

    // Field labels
    'book_name'                  => 'Buchtitel',
    'book_description'           => 'Beschreibung',
    'book_author_id'             => 'Autor',
    'book_category_id'           => 'Kategorie',
    'book_isbn'                  => 'ISBN',
    'book_publish_date'          => 'Erscheinungsdatum',
    'book_editor'                => 'Herausgeber',
    'is_active_label'            => 'Aktiv',
    'book_image'                 => 'Titelbild',
    'book_author_name'           => 'Autorenname',
    'book_active'                => 'Aktivstatus',
    'singing_days'               => 'Signiertage',

    // Help texts
    'description_help_text'      => 'Geben Sie eine ausführliche Beschreibung des Buches ein.',

    // Form fields
    'field' => [
        'author' => [
            'select' => 'Autor auswählen...',
        ],
        'category' => [
            'select' => 'Kategorie auswählen...',
        ],
        'active'   => 'Aktiv',
        'inactive' => 'Inaktiv',
        'status'   => 'Status',
    ],

    // Validation messages
    'validation' => [
        'name' => [
            'required'        => 'Der Buchtitel ist erforderlich.',
            'unique'          => 'Der Buchtitel muss eindeutig sein.',
            'unique_in_trash' => 'Ein gelöschtes Buch mit diesem Namen existiert bereits im Papierkorb. Bitte stellen Sie es zuerst wieder her oder löschen Sie es endgültig aus dem Papierkorb.',
            'min_length'      => 'Der Buchtitel muss mindestens 2 Zeichen lang sein.',
            'max_length'      => 'Der Buchtitel darf maximal 255 Zeichen lang sein.',
        ],
        'author' => [
            'required'  => 'Die Autoren-ID ist erforderlich.',
            'numeric'   => 'Die Autoren-ID muss numerisch sein.',
            'not_found' => 'Der ausgewählte Autor wurde nicht gefunden oder befindet sich im Papierkorb.',
        ],
        'description' => [
            'max_length' => 'Die Beschreibung darf maximal 5000 Zeichen lang sein.',
        ],
        'isbn' => [
            'min_length' => 'Die ISBN muss mindestens 10 Zeichen lang sein.',
            'max_length' => 'Die ISBN darf maximal 20 Zeichen lang sein.',
            'format'     => 'Die ISBN darf nur Ziffern, X und Bindestriche (-) enthalten.',
        ],
        'publish_date' => [
            'valid_date' => 'Das Erscheinungsdatum muss ein gültiges Datum sein (YYYY-MM-DD).',
        ],
        'singingdays' => [
            'invalid' => 'Ungültiger Signiertag-Zeitraum. Format: DD.MM.YYYY - DD.MM.YYYY',
            'order'   => 'Das Startdatum der Signiertage darf nicht nach dem Enddatum liegen.',
        ],
        'editor' => [
            'max_length' => 'Der Name des Herausgebers darf maximal 255 Zeichen lang sein.',
        ],
        'category' => [
            'required'  => 'Die Kategorie-ID ist erforderlich.',
            'numeric'   => 'Die Kategorie-ID muss numerisch sein.',
            'not_found' => 'Die ausgewählte Kategorie wurde nicht gefunden oder befindet sich im Papierkorb.',
        ],
        'image' => [
            'is_image' => 'Die hochgeladene Datei muss ein Bild sein.',
            'mime_in'  => 'Das Bild muss im Format JPG, JPEG, PNG, WEBP oder GIF vorliegen.',
            'max_size' => 'Die Bildgröße darf 2 MB nicht überschreiten.',
        ],
        'is_active' => [
            'in_list' => 'Der Aktivstatus muss 0 oder 1 sein.',
        ],
        'gallery_direction' => [
            'required' => 'Die Sortierrichtung der Galerie ist erforderlich.',
            'in_list'  => 'Ungültige Sortierrichtung der Galerie.',
        ],
    ],

    'server_error' => 'Ein Serverfehler ist aufgetreten.',

    // Toast messages
    'toast' => [
        'success' => [
            'title' => 'Erfolg!',
        ],
        'error' => [
            'title' => 'Fehler!',
        ],
        'update' => [
            'title' => 'Erfolg!',
        ],
        'delete' => [
            'title'   => 'Erfolg!',
            'message' => 'Buch erfolgreich gelöscht.',
        ],
        'warning' => [
            'title'   => 'Warnung!',
            'message' => 'Bitte überprüfen Sie die Validierungsfehler im Formular.',
        ],
        'status' => [
            'success_title'      => 'Erfolg',
            'error_title'        => 'Fehler',
            'server_error_title' => 'Serverfehler',
        ],
    ],

    // Additional UI, Gallery, Quick-View, Bulk & Quick-Add translations
    'export_csv'                 => 'CSV / Excel herunterladen',
    'csv_excel'                  => 'CSV / Excel',
    'search_book_name'           => 'Nach Buchtitel suchen...',
    'search_isbn'                => 'Nach ISBN suchen...',
    'bulk_select_status'         => '-- Status auswählen --',
    'bulk_select_category'       => '-- Kategorie auswählen --',
    'bulk_select_author'         => '-- Autor auswählen --',
    'bulk_delete'                => 'Ausgewählte löschen',
    'bulk_delete_confirm'        => 'Möchten Sie die ausgewählten Bücher wirklich in den Papierkorb verschieben?',
    'quick_view_title'           => 'Buch-Schnellvorschau',
    'full_detail_page'           => 'Vollständige Detailseite',
    'soft_delete_desc'           => 'Der Datensatz wird in den Papierkorb verschoben (kann jederzeit wiederhergestellt werden).',
    'filter_by_author_title'     => 'Bücher nach diesem Autor filtern',
    'filter_by_category_title'   => 'Bücher nach dieser Kategorie filtern',
    'click_to_select_image'      => 'Klicken, um Bild auszuwählen',
    'click_to_change_image'      => 'Klicken zum Ändern',
    'image_formats_hint'         => 'JPG, PNG, WEBP, GIF (Max. 2 MB)',
    'remove_image'               => 'Bild entfernen',
    'gallery_title'              => 'Buchgalerie (Mehrere Bilder)',
    'gallery_subtitle_add'       => 'Zusätzliche Bilder hochladen oder Titelbild auswählen',
    'gallery_subtitle_edit'      => 'Mit Stern als Haupttitelbild festlegen oder löschen',
    'gallery_add_multi'          => 'Mehrere hinzufügen',
    'gallery_empty_click'        => 'Klicken, um mehrere Galeriebilder auszuwählen',
    'gallery_saved_images'       => 'Gespeicherte Galeriebilder',
    'gallery_new_uploads'        => 'Neue Uploads',
    'gallery_set_cover'          => 'Als Haupttitelbild festlegen',
    'gallery_move_left'          => 'Nach links verschieben',
    'gallery_move_right'         => 'Nach rechts verschieben',
    'gallery_zoom'               => 'Vergrößern',
    'zoom_image'                 => 'Bild vergrößern',
    'gallery_count'              => '{0} Bilder',
    'quick_add_author'           => 'Neuer Autor',
    'quick_add_author_title'     => 'Autor schnell hinzufügen',
    'quick_add_category'         => 'Neue Kategorie',
    'quick_add_category_title'   => 'Kategorie schnell hinzufügen',
    'save_and_select'            => 'Speichern & auswählen',
    'cancel'                     => 'Abbrechen',
    'save'                       => 'Speichern',
    'update'                     => 'Aktualisieren',
    'back'                       => 'Zurück',
    'no_cover_image'             => 'Kein Titelbild',
    'no_singing_days'            => 'Für dieses Buch sind keine Signiertage definiert.',
    'select_date_range_error'    => 'Bitte wählen Sie Start- und Enddatum im Kalender aus.',
    'invalid_date_range_error'   => 'Das Enddatum darf nicht vor dem Startdatum liegen.',
    'duplicate_date_range_error' => 'Dieser Signiertag-Zeitraum wurde bereits hinzugefügt.',
    'cover_selected_title'       => 'Titelbild ausgewählt',
    'cover_selected_msg'         => 'Das ausgewählte Bild wurde als Haupttitelbild festgelegt.',
    'reorder_success_title'      => 'Reihenfolge aktualisiert',
    'reorder_success_msg'        => 'Die Galeriereihenfolge wurde aktualisiert.',
    'gallery_empty_edit'         => 'Noch keine Galeriebilder vorhanden. Klicken zum Hinzufügen.',
    'bulk_delete_success'        => '{0} Bücher in den Papierkorb verschoben.',
    'bulk_update_count_success'  => '{0} Bücher erfolgreich aktualisiert.',
    'gallery_not_found'          => 'Galeriebild nicht gefunden.',
    'gallery_deleted_success'    => 'Galeriebild gelöscht.',
    'connection_error'           => 'Verbindungsfehler.',
    'id'                         => 'ID',
    'home'                       => 'Startseite',
    'loading'                    => 'Wird geladen...',
    'per_page'                   => 'Pro Seite:',
    'click_to_activate'          => 'Klicken zum Aktivieren',
    'click_to_deactivate'        => 'Klicken zum Deaktivieren',
    'bulk_make_active'           => 'Aktiv setzen',
    'bulk_make_passive'          => 'Inaktiv setzen',
    'pagination' => [
        'first' => 'Erste Seite',
        'prev'  => 'Zurück',
        'next'  => 'Weiter',
        'last'  => 'Letzte Seite',
        'page'  => 'Seite',
    ],
];
