<?php

declare(strict_types=1);

/**
 * Biblio Module — Categories Language File (German - de)
 *
 * Shared by `lang('Category.xxx')` (PHP / HTML) and `useI18n().t('Category.xxx')` (Vue 3 SPA).
 */
return [
    // Common actions and messages
    'module_name'                    => 'Kategorien',
    'add_title'                      => 'Neue Kategorie hinzufügen',
    'edit_title'                     => 'Kategorie bearbeiten',
    'list_title'                     => 'Kategorieliste',
    'add_new'                        => 'Neue Kategorie hinzufügen',
    'edit'                           => 'Bearbeiten',
    'delete'                         => 'Kategorie löschen',
    'actions'                        => 'Aktionen',
    'no_records'                     => 'Keine Kategorien gefunden.',
    'confirm_delete'                 => 'Möchten Sie diese Kategorie wirklich löschen?',

    // Delete confirmation
    'delete_confirm_title'           => 'Löschen bestätigen',
    'delete_confirm_button'          => 'Ja, löschen!',
    'delete_cancel_button'           => 'Abbrechen',

    // Search placeholders
    'search_name_placeholder'        => 'Nach Namen suchen...',
    'search_description_placeholder' => 'In der Beschreibung suchen...',

    // Success and error messages
    'created_success'                => 'Kategorie erfolgreich erstellt.',
    'updated_success'                => 'Kategorie erfolgreich aktualisiert.',
    'deleted_success'                => 'Kategorie erfolgreich gelöscht.',
    'create_error'                   => 'Kategorie konnte nicht erstellt werden.',
    'update_error'                   => 'Kategorie konnte nicht aktualisiert werden.',
    'delete_error'                   => 'Kategorie konnte nicht gelöscht werden.',
    'record_not_found'               => 'Kategorie nicht gefunden.',
    'concurrent_update_conflict'     => 'Diese Kategorie wurde während Ihrer Bearbeitung von einem anderen Benutzer aktualisiert. Bitte laden Sie die neuesten Daten neu und versuchen Sie es erneut.',
    'conflict_error'                 => 'Diese Kategorie wurde von einem anderen Benutzer aktualisiert. Die neuesten Daten wurden geladen; bitte überprüfen und erneut speichern.',
    'have_dependencies'              => 'Mit dieser Kategorie sind Datensätze verknüpft.',
    'validation_error'               => 'Validierungsfehler aufgetreten.',

    // Field labels
    'category_name'                  => 'Kategoriename',
    'category_description'           => 'Beschreibung',
    'description_help_text'          => 'Geben Sie eine ausführliche Beschreibung der Kategorie ein.',
    'book_count'                     => 'Buchanzahl',
    'books_badge'                    => '{0} Bücher',
    'view_books'                     => 'Bücher anzeigen',
    'list_books_by_category'         => 'Bücher dieser Kategorie auflisten',
    'soft_delete_desc'               => 'Der Datensatz wird in den Papierkorb verschoben (kann jederzeit wiederhergestellt werden).',
    'cancel'                         => 'Abbrechen',
    'update'                         => 'Aktualisieren',
    'back'                           => 'Zurück',

    // Form fields
    'field' => [
        'name' => [
            'placeholder' => 'Kategorienamen eingeben...',
            'required'    => 'Der Kategoriename ist erforderlich.',
        ],
        'description' => [
            'placeholder' => 'Kategoriebeschreibung eingeben...',
        ],
    ],

    'button' => [
        'search' => 'Suchen',
        'reset'  => 'Zurücksetzen',
        'save'   => 'Speichern',
    ],

    // Validation messages
    'validation' => [
        'name' => [
            'required'        => 'Der Kategoriename ist erforderlich.',
            'unique'          => 'Dieser Kategoriename ist bereits registriert.',
            'unique_in_trash' => 'Eine gelöschte Kategorie mit diesem Namen existiert bereits im Papierkorb. Bitte stellen Sie sie zuerst wieder her oder löschen Sie sie endgültig aus dem Papierkorb.',
            'min_length'      => 'Der Kategoriename muss mindestens 2 Zeichen lang sein.',
            'max_length'      => 'Der Kategoriename darf maximal 255 Zeichen lang sein.',
        ],
        'description' => [
            'max_length' => 'Die Kategoriebeschreibung darf maximal 1000 Zeichen lang sein.',
        ],
    ],

    // Toast messages
    'toast' => [
        'success' => [
            'title' => 'Erfolg!',
        ],
        'error' => [
            'title' => 'Fehler!',
        ],
        'delete' => [
            'title' => 'Erfolg!',
        ],
        'warning' => [
            'message' => 'Bitte überprüfen Sie die Validierungsfehler im Formular.',
        ],
    ],
    'dependency_active_books'  => 'Es gibt {0} aktive Bücher, die zu dieser Kategorie ({1}) gehören. Sie müssen diese Bücher zuerst löschen oder neu zuweisen.',
    'dependency_trashed_books' => 'Es befinden sich {0} Bücher dieser Kategorie im Papierkorb. Sie müssen diese zuerst endgültig löschen.',
];
