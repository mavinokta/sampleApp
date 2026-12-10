<?php

declare(strict_types=1);

/**
 * Biblio Module — Authors Language File (English - en)
 *
 * Shared by `lang('Author.xxx')` (PHP / HTML) and `useI18n().t('Author.xxx')` (Vue 3 SPA).
 */
return [
    // Common actions and messages
    'module_name'                => 'Authors',
    'add_title'                  => 'Add New Author',
    'edit_title'                 => 'Edit Author',
    'list_title'                 => 'Author List',
    'add_new'                    => 'Add New Author',
    'edit'                       => 'Edit',
    'delete'                     => 'Delete Author',
    'actions'                    => 'Actions',
    'no_records'                 => 'No authors found.',
    'confirm_delete'             => 'Are you sure you want to delete this author?',

    // Delete confirmation
    'delete_confirm_title'       => 'Confirm Delete',
    'delete_confirm_button'      => 'Yes, delete it!',
    'delete_cancel_button'       => 'Cancel',

    // Search placeholders
    'search_name_placeholder'    => 'Search by name...',
    'search_bio_placeholder'     => 'Search in biography...',

    // Success and error messages
    'created_success'            => 'Author created successfully.',
    'updated_success'            => 'Author updated successfully.',
    'deleted_success'            => 'Author deleted successfully.',
    'create_error'               => 'Failed to create author.',
    'update_error'               => 'Failed to update author.',
    'delete_error'               => 'Failed to delete author.',
    'record_not_found'           => 'Author not found.',
    'concurrent_update_conflict' => 'This author was updated by another user while you were editing. Please reload the latest data and try again.',
    'conflict_error'             => 'This author was updated by another user. The latest data has been loaded; please review and save again.',
    'validation_error'           => 'Validation error occurred.',
    'have_dependencies'          => 'There are records linked to this author.',

    // Field labels
    'author_name'                => 'Author Name',
    'author_biography'           => 'Biography',
    'biography_help_text'        => 'Enter a detailed biography of the author.',
    'book_count'                 => 'Book Count',
    'books_badge'                => '{0} Books',
    'view_books'                 => 'View Books',
    'list_books_by_author'       => 'List books by this author',
    'soft_delete_desc'           => 'The record will be moved to the Recycle Bin (can be restored anytime).',
    'cancel'                     => 'Cancel',
    'update'                     => 'Update',
    'back'                       => 'Back',

    // Form fields
    'field' => [
        'name' => [
            'placeholder' => 'Enter author name...',
            'required'    => 'Author name is required.',
        ],
        'biography' => [
            'placeholder' => 'Enter author biography...',
        ],
    ],

    // Validation messages
    'validation' => [
        'name' => [
            'required'        => 'Author name is required.',
            'unique'          => 'This author name is already registered.',
            'unique_in_trash' => 'A deleted author with this name already exists in the Recycle Bin. Please restore or permanently delete it from the Recycle Bin first.',
            'min_length'      => 'Author name must be at least 2 characters long.',
            'max_length'      => 'Author name must not exceed 255 characters.',
        ],
        'biography' => [
            'max_length' => 'Author biography must not exceed 1000 characters.',
        ],
    ],

    'button' => [
        'search' => 'Search',
        'reset'  => 'Reset',
        'save'   => 'Save',
    ],

    // Toast messages
    'toast' => [
        'success' => [
            'title' => 'Success!',
        ],
        'error' => [
            'title' => 'Error!',
        ],
        'delete' => [
            'title' => 'Success!',
        ],
        'warning' => [
            'message' => 'Please check the validation errors in the form.',
        ],
    ],
    'dependency_active_books'  => 'There are {0} active books belonging to this author ({1}). You must delete or reassign these books first.',
    'dependency_trashed_books' => 'There are {0} books in the recycle bin belonging to this author. You must permanently delete them first.',
];
