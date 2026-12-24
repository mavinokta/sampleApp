<?php
/**
 * Book List (HTML + Alpine.js Engine) Script (`bibliobook/list/script.php`)
 *
 * - Included By : `app/Modules/Biblio/Views/bibliobook/list/index.php`
 * - Provides    :
 *   `bookListPage()` Alpine.js component state factory (bulk row selection, delete confirmation modals,
 *   race-safe quick-view modal, reactive live active/inactive status toggle `POST /bibliobook/active/{id}`,
 *   and declarative toast notifications).
 *
 * @var \CodeIgniter\View\View                    $this
 * @var list<\Modules\Biblio\Entities\BiblioBook> $books
 */
$bListJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
$bFlashSuccess  = (string) (session()->getFlashdata('success') ?? '');
$bFlashError    = (string) (session()->getFlashdata('error') ?? '');
$initialActiveStates = [];
foreach (($books ?? []) as $bItem) {
    $bId = (int) ($bItem->id ?? 0);
    if ($bId > 0) {
        $initialActiveStates[$bId] = ((int) ($bItem->is_active ?? 1) === 1);
    }
}
?>
<script <?= csp_script_nonce() ?>>
const biblioBookListCsrf = <?= json_encode(['headerName' => csrf_header(), 'tokenName' => csrf_token(), 'hash' => csrf_hash()], $bListJsonFlags) ?>;
const biblioBookListUrls = <?= json_encode([
    'activeBase'  => site_url('/bibliobook/active/'),
    'apiShowBase' => site_url('/bibliobook/api/show/'),
], $bListJsonFlags) ?>;

/**
 * Creates the reactive Alpine.js state object for the Book List page.
 *
 * @returns {Record<string, any>} Alpine.js component state and action methods
 */
function bookListPage() {
    return {
        deleteModalOpen: false,
        deleteUrl: '',
        deleteTitle: '',
        bulkDeleteModalOpen: false,
        selectedIds: [],
        allIds: [<?= ! empty($books) ? implode(',', array_map(static fn ($b) => (int) $b->id, $books)) : '' ?>],
        activeStates: <?= json_encode((object) $initialActiveStates, $bListJsonFlags) ?>,
        busyStates: {},
        toastMessage: <?= json_encode($bFlashError !== '' ? $bFlashError : $bFlashSuccess, $bListJsonFlags) ?>,
        toastType: <?= json_encode($bFlashError !== '' ? 'error' : 'success', $bListJsonFlags) ?>,
        toastTimer: null,
        /**
         * Auto-dismisses any initial server-side flash toast notification after 4 seconds.
         *
         * @returns {void}
         */
        init() {
            if (this.toastMessage) {
                this.toastTimer = setTimeout(() => {
                    this.toastMessage = '';
                }, 4000);
            }
        },
        quickViewOpen: false,
        quickViewLoading: false,
        quickViewBook: null,
        quickViewSingingDays: [],
        quickViewGallery: [],
        quickViewLogs: [],
        lightboxImage: null,
        // Race-condition guard: only the response of the latest quick-view request is applied
        quickViewRequestId: 0,
        /**
         * Displays a temporary toast notification banner.
         *
         * @param {'success'|'error'} type Toast severity
         * @param {string}            msg  Toast message
         * @returns {void}
         */
        showNotice(type, msg) {
            this.toastType = type;
            this.toastMessage = msg;
            if (this.toastTimer) {
                clearTimeout(this.toastTimer);
            }
            this.toastTimer = setTimeout(() => {
                this.toastMessage = '';
            }, 4000);
        },
        /**
         * Selects or deselects all book IDs on the current page.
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
        /**
         * Resolves whether a given book ID is currently marked active in reactive state.
         *
         * @param {number}  bookId             Target book ID
         * @param {boolean} [fallback=true]    Fallback state when not found
         * @returns {boolean} True when active
         */
        isBookActive(bookId, fallback = true) {
            return Object.prototype.hasOwnProperty.call(this.activeStates, bookId)
                ? Boolean(this.activeStates[bookId])
                : Boolean(fallback);
        },
        /**
         * Toggles the active/inactive status of a book row via AJAX (`POST /bibliobook/active/{id}`).
         *
         * @param {number}  bookId          Target book ID
         * @param {boolean} [fallback=true] Fallback initial active state
         * @returns {Promise<void>}
         */
        async toggleStatus(bookId, fallback = true) {
            if (this.busyStates[bookId]) {
                return;
            }
            this.busyStates[bookId] = true;

            const isCurrentlyActive = this.isBookActive(bookId, fallback);
            const newActiveState = isCurrentlyActive ? 0 : 1;
            const formData = new FormData();
            formData.append('is_active', newActiveState === 1 ? '1' : '0');

            const csrfHeaderName = biblioBookListCsrf.headerName || 'X-CSRF-TOKEN';
            const csrfMetaEl = document.querySelector(`meta[name="${csrfHeaderName}"]`);
            const csrfHash = (csrfMetaEl && csrfMetaEl.getAttribute('content')) || biblioBookListCsrf.hash;

            try {
                const res = await fetch(biblioBookListUrls.activeBase + encodeURIComponent(bookId), {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        [csrfHeaderName]: csrfHash,
                    },
                    body: formData,
                });
                const headerCsrf = res.headers && res.headers.get
                    ? (res.headers.get(csrfHeaderName) || res.headers.get('x-csrf-token') || '')
                    : '';
                const raw = await res.text();
                let data = {};
                try {
                    data = raw ? JSON.parse(raw) : {};
                } catch (_) {
                    data = {};
                }
                const nextHash = headerCsrf || (data && (data.csrfHash || data.csrf_hash)) || '';
                if (nextHash) {
                    biblioBookListCsrf.hash = nextHash;
                    if (typeof window.__syncCsrfTokenDom === 'function') {
                        window.__syncCsrfTokenDom(nextHash);
                    } else {
                        if (csrfMetaEl) {
                            csrfMetaEl.setAttribute('content', nextHash);
                        }
                        document.querySelectorAll(`input[name="${biblioBookListCsrf.tokenName}"]`).forEach(el => {
                            el.value = nextHash;
                        });
                    }
                }
                if (data && data.success) {
                    this.activeStates[bookId] = (newActiveState === 1);
                    this.showNotice('success', data.message || <?= json_encode(lang('Book.status_update_success'), $bListJsonFlags) ?>);
                } else {
                    this.showNotice('error', (data && data.message) || <?= json_encode(lang('Book.status_update_error'), $bListJsonFlags) ?>);
                }
            } catch (e) {
                this.showNotice('error', <?= json_encode(lang('Book.status_update_error'), $bListJsonFlags) ?>);
            } finally {
                this.busyStates[bookId] = false;
            }
        },
        /**
         * Opens the single-record delete confirmation modal from a button element's dataset.
         *
         * @param {HTMLElement} el Button element with `data-delete-url` and `data-delete-title`
         * @returns {void}
         */
        openDeleteModal(el) {
            this.deleteUrl = el.dataset.deleteUrl || '';
            this.deleteTitle = el.dataset.deleteTitle || '';
            this.deleteModalOpen = true;
        },
        /**
         * Opens the Quick-View modal and loads full book details via `GET /bibliobook/api/show/{id}`.
         *
         * @param {number} bookId Target book ID
         * @returns {Promise<void>}
         */
        async openQuickView(bookId) {
            const requestId = ++this.quickViewRequestId;
            this.quickViewOpen = true;
            this.quickViewLoading = true;
            this.quickViewBook = null;
            this.quickViewSingingDays = [];
            this.quickViewGallery = [];
            this.quickViewLogs = [];
            try {
                const res = await fetch(biblioBookListUrls.apiShowBase + encodeURIComponent(bookId), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const raw = await res.text();
                let data = {};
                try {
                    data = raw ? JSON.parse(raw) : {};
                } catch (_) {
                    data = {};
                }
                if (requestId !== this.quickViewRequestId) {
                    return;
                }
                if (data && data.success && data.book) {
                    this.quickViewBook = data.book;
                    this.quickViewSingingDays = data.book.singing_days || [];
                    this.quickViewGallery = data.book.gallery_images || [];
                    this.quickViewLogs = data.book.activity_logs || [];
                } else {
                    this.quickViewOpen = false;
                    this.showNotice('error', (data && data.message) || <?= json_encode(lang('Book.connection_error'), $bListJsonFlags) ?>);
                }
            } catch (e) {
                if (requestId === this.quickViewRequestId) {
                    this.quickViewOpen = false;
                    this.showNotice('error', <?= json_encode(lang('Book.connection_error'), $bListJsonFlags) ?>);
                }
            } finally {
                if (requestId === this.quickViewRequestId) {
                    this.quickViewLoading = false;
                }
            }
        }
    };
}
</script>
