<?php
/**
 * Trash Bin (HTML + Alpine.js Engine) Script (`bibliosystem/trash/script.php`)
 *
 * - Included By : `app/Modules/Biblio/Views/bibliosystem/trash/index.php`
 * - Provides    : `biblioTrashPage(allIds)` Alpine.js state factory for the Recycle Bin screen.
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<script <?= csp_script_nonce() ?>>
/**
 * Alpine.js component factory for the Recycle Bin screen (`bibliosystem/trash/index.php`).
 *
 * @param {number[]} allIds Current page record IDs for bulk selection
 * @returns {object} Reactive state and modal helpers for restoring and purging soft-deleted items
 */
function biblioTrashPage(allIds) {
    return {
        deleteModalOpen: false,
        deleteUrl: '',
        deleteTitle: '',
        bulkPurgeModalOpen: false,
        selectedIds: [],
        allIds: Array.isArray(allIds) ? allIds : [],
        /**
         * Selects or deselects all trashed record IDs on the current page.
         *
         * @returns {void}
         */
        toggleAll() {
            if (this.selectedIds.length === this.allIds.length) {
                this.selectedIds = [];
            } else {
                this.selectedIds = [...this.allIds];
            }
        },
        autoPurgeModalOpen: false,
        detailModalOpen: false,
        selectedItem: null,
        /**
         * Opens the trashed record detail modal.
         *
         * @param {Record<string, any>} item Serialized `trashDetailPayload` object
         * @returns {void}
         */
        openDetailModal(item) {
            this.selectedItem = item;
            this.detailModalOpen = true;
        },
        /**
         * Opens the permanent purge confirmation modal from a button element's dataset.
         *
         * @param {HTMLElement} el Button element with `data-delete-url` and `data-delete-title`
         * @returns {void}
         */
        openDeleteModal(el) {
            this.deleteUrl = el.dataset.deleteUrl || '';
            this.deleteTitle = el.dataset.deleteTitle || '';
            this.deleteModalOpen = true;
        }
    };
}
</script>

