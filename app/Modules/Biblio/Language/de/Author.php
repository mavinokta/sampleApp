<?php

declare(strict_types=1);

/**
 * Biblio Module — Authors Language File (German - de)
 *
 * Shared by `lang('Author.xxx')` (PHP / HTML) and `useI18n().t('Author.xxx')` (Vue 3 SPA).
 */
return [
    // Common actions and messages
    'module_name'                => 'Autoren',
    'add_title'                  => 'Neuen Autor hinzufügen',
    'edit_title'                 => 'Autor bearbeiten',
    'list_title'                 => 'Autorenliste',
    'add_new'                    => 'Neuen Autor hinzufügen',
    'edit'                       => 'Bearbeiten',
    'delete'                     => 'Autor löschen',
    'actions'                    => 'Aktionen',
    'no_records'                 => 'Keine Autoren gefunden.',
    'confirm_delete'             => 'Möchten Sie diesen Autor wirklich löschen?',

    // Delete confirmation
    'delete_confirm_title'       => 'Löschen bestätigen',
    'delete_confirm_button'      => 'Ja, löschen!',
    'delete_cancel_button'       => 'Abbrechen',

    // Search placeholders
    'search_name_placeholder'    => 'Nach Namen suchen...',
    'search_bio_placeholder'     => 'In der Biografie suchen...',

    // Success and error messages
    'created_success'            => 'Autor erfolgreich erstellt.',
    'updated_success'            => 'Autor erfolgreich aktualisiert.',
    'deleted_success'            => 'Autor erfolgreich gelöscht.',
    'create_error'               => 'Autor konnte nicht erstellt werden.',
    'update_error'               => 'Autor konnte nicht aktualisiert werden.',
    'delete_error'               => 'Autor konnte nicht gelöscht werden.',
    'record_not_found'           => 'Autor nicht gefunden.',
    'concurrent_update_conflict' => 'Dieser Autor wurde während Ihrer Bearbeitung von einem anderen Benutzer aktualisiert. Bitte laden Sie die neuesten Daten neu und versuchen Sie es erneut.',
    'conflict_error'             => 'Dieser Autor wurde von einem anderen Benutzer aktualisiert. Die neuesten Daten wurden geladen; bitte überprüfen und erneut speichern.',
    'validation_error'           => 'Validierungsfehler aufgetreten.',
    'have_dependencies'          => 'Mit diesem Autor sind Datensätze verknüpft.',

    // Field labels
    'author_name'                => 'Autorenname',
    'author_biography'           => 'Biografie',
    'biography_help_text'        => 'Geben Sie eine ausführliche Biografie des Autors ein.',
    'book_count'                 => 'Buchanzahl',
    'books_badge'                => '{0} Bücher',
    'view_books'                 => 'Bücher anzeigen',
    'list_books_by_author'       => 'Bücher dieses Autors auflisten',
    'soft_delete_desc'           => 'Der Datensatz wird in den Papierkorb verschoben (kann jederzeit wiederhergestellt werden).',
    'cancel'                     => 'Abbrechen',
    'update'                     => 'Aktualisieren',
    'back'                       => 'Zurück',

    // Form fields
    'field' => [
        'name' => [
            'placeholder' => 'Autorennamen eingeben...',
            'required'    => 'Der Autorenname ist erforderlich.',
        ],
        'biography' => [
            'placeholder' => 'Autorenbiografie eingeben...',
        ],
    ],

    // Validation messages
    'validation' => [
        'name' => [
            'required'        => 'Der Autorenname ist erforderlich.',
            'unique'          => 'Dieser Autorenname ist bereits registriert.',
            'unique_in_trash' => 'Ein gelöschter Autor mit diesem Namen existiert bereits im Papierkorb. Bitte stellen Sie ihn zuerst wieder her oder löschen Sie ihn endgültig aus dem Papierkorb.',
            'min_length'      => 'Der Autorenname muss mindestens 2 Zeichen lang sein.',
            'max_length'      => 'Der Autorenname darf maximal 255 Zeichen lang sein.',
        ],
        'biography' => [
            'max_length' => 'Die Autorenbiografie darf maximal 1000 Zeichen lang sein.',
        ],
    ],

    'button' => [
        'search' => 'Suchen',
        'reset'  => 'Zurücksetzen',
        'save'   => 'Speichern',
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
    'dependency_active_books'  => 'Es gibt {0} aktive Bücher, die zu diesem Autor ({1}) gehören. Sie müssen diese Bücher zuerst löschen oder neu zuweisen.',
    'dependency_trashed_books' => 'Es befinden sich {0} Bücher dieses Autors im Papierkorb. Sie müssen diese zuerst endgültig löschen.',
];
