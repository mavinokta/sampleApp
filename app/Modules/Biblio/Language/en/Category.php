<?php

declare(strict_types=1);

/**
 * Biblio Module — Categories Language File (English - en)
 *
 * Shared by `lang('Category.xxx')` (PHP / HTML) and `useI18n().t('Category.xxx')` (Vue 3 SPA).
 */
return [
    // Common actions and messages
    'module_name'                    => 'Categories',
    'add_title'                      => 'Add New Category',
    'edit_title'                     => 'Edit Category',
    'list_title'                     => 'Category List',
    'add_new'                        => 'Add New Category',
    'edit'                           => 'Edit',
    'delete'                         => 'Delete Category',
    'actions'                        => 'Actions',
    'no_records'                     => 'No categories found.',
    'confirm_delete'                 => 'Are you sure you want to delete this category?',

    // Delete confirmation
    'delete_confirm_title'           => 'Confirm Delete',
    'delete_confirm_button'          => 'Yes, delete it!',
    'delete_cancel_button'           => 'Cancel',

    // Search placeholders
    'search_name_placeholder'        => 'Search by name...',
    'search_description_placeholder' => 'Search in description...',

    // Success and error messages
    'created_success'                => 'Category created successfully.',
    'updated_success'                => 'Category updated successfully.',
    'deleted_success'                => 'Category deleted successfully.',
    'create_error'                   => 'Failed to create category.',
    'update_error'                   => 'Failed to update category.',
    'delete_error'                   => 'Failed to delete category.',
    'record_not_found'               => 'Category not found.',
    'concurrent_update_conflict'     => 'This category was updated by another user while you were editing. Please reload the latest data and try again.',
    'conflict_error'                 => 'This category was updated by another user. The latest data has been loaded; please review and save again.',
    'have_dependencies'              => 'There are records linked to this category.',
    'validation_error'               => 'Validation error occurred.',

    // Field labels
    'category_name'                  => 'Category Name',
    'category_description'           => 'Description',
    'description_help_text'          => 'Enter a detailed description of the category.',
    'book_count'                     => 'Book Count',
    'books_badge'                    => '{0} Books',
    'view_books'                     => 'View Books',
    'list_books_by_category'         => 'List books by this category',
    'soft_delete_desc'               => 'The record will be moved to the Recycle Bin (can be restored anytime).',
    'cancel'                         => 'Cancel',
    'update'                         => 'Update',
    'back'                           => 'Back',

    // Form fields
    'field' => [
        'name' => [
            'placeholder' => 'Enter category name...',
            'required'    => 'Category name is required.',
        ],
        'description' => [
            'placeholder' => 'Enter category description...',
        ],
    ],

    'button' => [
        'search' => 'Search',
        'reset'  => 'Reset',
        'save'   => 'Save',
    ],

    // Validation messages
    'validation' => [
        'name' => [
            'required'        => 'Category name is required.',
            'unique'          => 'This category name is already registered.',
            'unique_in_trash' => 'A deleted category with this name already exists in the Recycle Bin. Please restore or permanently delete it from the Recycle Bin first.',
            'min_length'      => 'Category name must be at least 2 characters long.',
            'max_length'      => 'Category name must not exceed 255 characters.',
        ],
        'description' => [
            'max_length' => 'Category description must not exceed 1000 characters.',
        ],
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
    'dependency_active_books'  => 'There are {0} active books belonging to this category ({1}). You must delete or reassign these books first.',
    'dependency_trashed_books' => 'There are {0} books in the recycle bin belonging to this category. You must permanently delete them first.',
];
