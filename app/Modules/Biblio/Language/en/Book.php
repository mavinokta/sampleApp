<?php

declare(strict_types=1);

/**
 * Biblio Module — Book Catalog Language File (English - en)
 *
 * Shared by `lang('Book.xxx')` (PHP / HTML) and `useI18n().t('Book.xxx')` (Vue 3 SPA).
 */
return [
    // Common actions and messages
    'title'                      => 'Books',
    'module_name'                => 'Books',
    'list_title'                 => 'Book List',
    'show_title'                 => 'Book Details',
    'add_new'                    => 'Add New Book',
    'add'                        => 'Add',
    'edit'                       => 'Edit',
    'delete'                     => 'Delete Book',
    'view'                       => 'View Book',
    'search'                     => 'Search',
    'reset'                      => 'Reset',
    'actions'                    => 'Actions',
    'no_records'                 => 'No books found.',
    'confirm_delete'             => 'Are you sure you want to delete this book?',
    'total_records'              => 'Total: {0}, Showing: {1}',

    // Add, Edit and Delete Titles
    'add_title'                  => 'Add New Book',
    'edit_title'                 => 'Edit Book',
    'delete_title'               => 'Delete Book',

    // Delete confirmation
    'delete_confirm_title'       => 'Confirm Delete',
    'delete_confirm_button'      => 'Yes, delete it!',
    'delete_cancel_button'       => 'Cancel',

    // Success and error messages
    'created_success'            => 'Book created successfully.',
    'updated_success'            => 'Book updated successfully.',
    'deleted_success'            => 'Book deleted successfully.',
    'create_error'               => 'Failed to create book.',
    'update_error'               => 'Failed to update book.',
    'delete_error'               => 'Failed to delete book.',
    'record_not_found'           => 'Book not found.',
    'bulk_update_success'        => 'Books updated successfully.',
    'bulk_update_error'          => 'Failed to update books.',
    'bulk_update'                => 'Bulk Update',
    'selected_books'             => '{0} Books Selected',
    'all_categories'             => 'All Categories',
    'all_authors'                => 'All Authors',
    'all_statuses'               => 'All Statuses',
    'no_books_selected'          => 'No books selected.',
    'no_changes'                 => 'No changes to apply.',
    'status_update_success'      => 'Book status updated successfully.',
    'status_update_error'        => 'Failed to update book status.',
    'validation_error'           => 'Form validation error.',
    'concurrent_update_conflict' => 'This book was updated by another user while you were editing. Please reload the latest data and re-apply your changes.',
    'conflict_error'             => 'This record was updated by another user. The latest data has been loaded; please review your changes and save again.',
    'gallery_image_alt'          => 'Gallery image',
    'image_preview_alt'          => 'Image preview',
    'gallery_files_skipped'      => 'The following gallery files were rejected (only JPG, PNG, WEBP, GIF, max 2MB): {0}',
    'bulk_too_many'              => 'At most {0} records can be processed at once.',
    'bulk_action_error'          => 'An error occurred during the bulk action; no changes were applied.',

    // Field labels
    'book_name'                  => 'Book Name',
    'book_description'           => 'Description',
    'book_author_id'             => 'Author',
    'book_category_id'           => 'Category',
    'book_isbn'                  => 'ISBN',
    'book_publish_date'          => 'Publish Date',
    'book_editor'                => 'Editor',
    'is_active_label'            => 'Active',
    'book_image'                 => 'Cover Image',
    'book_author_name'           => 'Author Name',
    'book_active'                => 'Active Status',
    'singing_days'               => 'Signing Days',

    // Help texts
    'description_help_text'      => 'Enter a detailed description of the book.',

    // Form fields
    'field' => [
        'author' => [
            'select' => 'Select author...',
        ],
        'category' => [
            'select' => 'Select category...',
        ],
        'active'   => 'Active',
        'inactive' => 'Inactive',
        'status'   => 'Status',
    ],

    // Validation messages
    'validation' => [
        'name' => [
            'required'        => 'Book name is required.',
            'unique'          => 'The book name must be unique.',
            'unique_in_trash' => 'A deleted book with this name already exists in the Recycle Bin. Please restore or permanently delete it from the Recycle Bin first.',
            'min_length'      => 'The book name must be at least 2 characters long.',
            'max_length'      => 'The book name must not exceed 255 characters.',
        ],
        'author' => [
            'required'  => 'Author ID is required.',
            'numeric'   => 'Author ID must be numeric.',
            'not_found' => 'The selected author was not found or is in the Recycle Bin.',
        ],
        'description' => [
            'max_length' => 'The description must not exceed 5000 characters.',
        ],
        'isbn' => [
            'min_length' => 'The ISBN must be at least 10 characters long.',
            'max_length' => 'The ISBN must not exceed 20 characters.',
            'format'     => 'The ISBN may only contain digits, X and hyphens (-).',
        ],
        'publish_date' => [
            'valid_date' => 'The publish date must be a valid date (YYYY-MM-DD).',
        ],
        'singingdays' => [
            'invalid' => 'Invalid signing day range. Format: DD.MM.YYYY - DD.MM.YYYY',
            'order'   => 'The signing day start date cannot be after the end date.',
        ],
        'editor' => [
            'max_length' => 'The editor name must not exceed 255 characters.',
        ],
        'category' => [
            'required'  => 'Category ID is required.',
            'numeric'   => 'Category ID must be numeric.',
            'not_found' => 'The selected category was not found or is in the Recycle Bin.',
        ],
        'image' => [
            'is_image' => 'The uploaded file must be an image.',
            'mime_in'  => 'The image must be in JPG, JPEG, PNG, WEBP or GIF format.',
            'max_size' => 'The image size must not exceed 2MB.',
        ],
        'is_active' => [
            'in_list' => 'Active status must be 0 or 1.',
        ],
        'gallery_direction' => [
            'required' => 'Gallery reorder direction is required.',
            'in_list'  => 'Invalid gallery reorder direction.',
        ],
    ],

    'server_error' => 'Server error occurred.',

    // Toast messages
    'toast' => [
        'success' => [
            'title' => 'Success!',
        ],
        'error' => [
            'title' => 'Error!',
        ],
        'update' => [
            'title' => 'Success!',
        ],
        'delete' => [
            'title'   => 'Success!',
            'message' => 'Book deleted successfully.',
        ],
        'warning' => [
            'title'   => 'Warning!',
            'message' => 'Please check the validation errors in the form.',
        ],
        'status' => [
            'success_title'      => 'Success',
            'error_title'        => 'Error',
            'server_error_title' => 'Server Error',
        ],
    ],

    // Additional UI, Gallery, Quick-View, Bulk & Quick-Add translations
    'export_csv'                 => 'Download CSV / Excel',
    'csv_excel'                  => 'CSV / Excel',
    'search_book_name'           => 'Search by Book Name...',
    'search_isbn'                => 'Search by ISBN...',
    'bulk_select_status'         => '-- Select Status --',
    'bulk_select_category'       => '-- Select Category --',
    'bulk_select_author'         => '-- Select Author --',
    'bulk_delete'                => 'Delete Selected',
    'bulk_delete_confirm'        => 'Are you sure you want to move selected books to the Recycle Bin?',
    'quick_view_title'           => 'Book Quick Preview',
    'full_detail_page'           => 'Full Detail Page',
    'soft_delete_desc'           => 'The record will be moved to the Recycle Bin (can be restored anytime).',
    'filter_by_author_title'     => 'Filter books by this author',
    'filter_by_category_title'   => 'Filter books by this category',
    'click_to_select_image'      => 'Click to Select Image',
    'click_to_change_image'      => 'Click to Change',
    'image_formats_hint'         => 'JPG, PNG, WEBP, GIF (Max 2MB)',
    'remove_image'               => 'Remove Image',
    'gallery_title'              => 'Book Gallery (Multiple Images)',
    'gallery_subtitle_add'       => 'Upload additional images or select cover',
    'gallery_subtitle_edit'      => 'Set as main cover with star or delete',
    'gallery_add_multi'          => 'Add Multiple',
    'gallery_empty_click'        => 'Click to select multiple gallery images',
    'gallery_saved_images'       => 'Saved Gallery Images',
    'gallery_new_uploads'        => 'New Uploads',
    'gallery_set_cover'          => 'Set as Main Cover',
    'gallery_move_left'          => 'Move Left',
    'gallery_move_right'         => 'Move Right',
    'gallery_zoom'               => 'Zoom',
    'zoom_image'                 => 'Zoom Image',
    'gallery_count'              => '{0} Images',
    'quick_add_author'           => 'New Author',
    'quick_add_author_title'     => 'Quick Add Author',
    'quick_add_category'         => 'New Category',
    'quick_add_category_title'   => 'Quick Add Category',
    'save_and_select'            => 'Save & Select',
    'cancel'                     => 'Cancel',
    'save'                       => 'Save',
    'update'                     => 'Update',
    'back'                       => 'Back',
    'no_cover_image'             => 'No Cover Image',
    'no_singing_days'            => 'No signing days defined for this book.',
    'select_date_range_error'    => 'Please select start and end dates from the calendar.',
    'invalid_date_range_error'   => 'End date cannot be earlier than start date.',
    'duplicate_date_range_error' => 'This signing day date range is already added.',
    'cover_selected_title'       => 'Cover Selected',
    'cover_selected_msg'         => 'Selected image has been set as the main cover.',
    'reorder_success_title'      => 'Order Updated',
    'reorder_success_msg'        => 'Gallery order updated.',
    'gallery_empty_edit'         => 'No gallery images yet. Click to add.',
    'bulk_delete_success'        => '{0} books moved to trash.',
    'bulk_update_count_success'  => '{0} books updated successfully.',
    'gallery_not_found'          => 'Gallery image not found.',
    'gallery_deleted_success'    => 'Gallery image deleted.',
    'connection_error'           => 'Connection error.',
    'id'                         => 'ID',
    'home'                       => 'Home',
    'loading'                    => 'Loading...',
    'per_page'                   => 'Per Page:',
    'click_to_activate'          => 'Click to activate',
    'click_to_deactivate'        => 'Click to deactivate',
    'bulk_make_active'           => 'Set Active',
    'bulk_make_passive'          => 'Set Inactive',
    'pagination' => [
        'first' => 'First Page',
        'prev'  => 'Previous',
        'next'  => 'Next',
        'last'  => 'Last Page',
        'page'  => 'Page',
    ],
];
