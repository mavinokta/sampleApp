<?php
/**
 * Book Create (HTML + Alpine.js Engine) Script (`bibliobook/add/script.php`)
 *
 * - Included By : `app/Modules/Biblio/Views/bibliobook/add/index.php`
 * - Provides    : `bookAddPage(initialState)` Alpine.js state factory for the Book Create screen
 *                 (cover preview, pending multi-image gallery, signing days, quick author/category creation).
 *
 * @var \CodeIgniter\View\View $this
 */
$bAddJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
?>
<script <?= csp_script_nonce() ?>>
const biblioBookAddCsrf = <?= json_encode(['headerName' => csrf_header(), 'tokenName' => csrf_token(), 'hash' => csrf_hash()], $bAddJsonFlags) ?>;
const biblioBookAddUrls = <?= json_encode([
    'authorSave'   => site_url('/biblioauthor/api/save'),
    'categorySave' => site_url('/bibliocategory/api/save'),
], $bAddJsonFlags) ?>;

/**
 * Sends a CSRF-protected AJAX POST request and syncs the rotated CSRF hash across the DOM.
 *
 * @param {string}        url  Target endpoint URL
 * @param {FormData|null} body Optional multipart form payload
 * @returns {Promise<Record<string, any>>} Parsed JSON response
 */
async function biblioBookAddPost(url, body = null) {
    const headerName = biblioBookAddCsrf.headerName || 'X-CSRF-TOKEN';
    const metaEl = document.querySelector(`meta[name="${headerName}"]`);
    const headers = {
        'X-Requested-With': 'XMLHttpRequest',
        [headerName]: (metaEl && metaEl.getAttribute('content')) || biblioBookAddCsrf.hash,
    };
    const res = await fetch(url, { method: 'POST', headers, body: body || new FormData() });
    const headerCsrf = res.headers && res.headers.get
        ? (res.headers.get(headerName) || res.headers.get('x-csrf-token') || '')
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
        biblioBookAddCsrf.hash = nextHash;
        if (typeof window.__syncCsrfTokenDom === 'function') {
            window.__syncCsrfTokenDom(nextHash);
        } else {
            if (metaEl) {
                metaEl.setAttribute('content', nextHash);
            }
            document.querySelectorAll(`input[name="${biblioBookAddCsrf.tokenName}"]`).forEach(el => {
                el.value = nextHash;
            });
        }
    }
    return data;
}

/**
 * Inserts a newly created author or category `<option>` in Turkish alphabetical order and selects it.
 *
 * @param {HTMLSelectElement|null} selectEl Target `<select>` element
 * @param {string}                 label    Option display text
 * @param {number|string}          value    Option value ID
 * @returns {void}
 */
function biblioAddInsertSortedOption(selectEl, label, value) {
    if (!selectEl) {
        return;
    }
    const text = String(label ?? '');
    const opt = new Option(text, String(value), true, true);
    const template = Array.from(selectEl.options).find(o => o.value !== '');
    if (template && template.className) {
        opt.className = template.className;
    }
    const before = Array.from(selectEl.options).find(o =>
        o.value !== '' && o.text.localeCompare(text, 'tr', { sensitivity: 'base', numeric: true }) > 0
    );
    selectEl.add(opt, before || null);
    selectEl.value = String(value);
}

/**
 * Creates the reactive Alpine.js state object for the Book Create form.
 *
 * @param {Record<string, any>} initialState Initial form state (`bookActive`, `singingDays`)
 * @returns {Record<string, any>} Alpine.js component state and methods
 */
function bookAddPage(initialState = {}) {
    let previewUid = 0;
    return {
        imagePreview: null,
        galleryFiles: [],
        galleryPreviews: [],
        lightboxImage: null,
        toastMessage: '',
        toastType: 'success',
        toastTimer: null,
        bookActive: initialState.bookActive ?? true,
        singingDays: initialState.singingDays ?? [],
        singingStart: '',
        singingEnd: '',
        singingError: '',
        quickAuthorModal: false,
        newAuthorName: '',
        newAuthorBio: '',
        quickAuthorError: '',
        quickCategoryModal: false,
        newCategoryName: '',
        newCategoryDesc: '',
        quickCategoryError: '',
        quickSaving: false,
        submitting: false,
        /**
         * Displays a temporary toast notification banner.
         *
         * @param {string}                  msg  Toast message
         * @param {'success'|'error'} [type='success'] Toast severity
         * @returns {void}
         */
        showNotice(msg, type = 'success') {
            if (this.toastTimer) {
                clearTimeout(this.toastTimer);
            }
            this.toastMessage = msg;
            this.toastType = type;
            this.toastTimer = setTimeout(() => {
                this.toastMessage = '';
                this.toastTimer = null;
            }, 4000);
        },
        /**
         * Revokes an object URL if it uses the `blob:` protocol.
         *
         * @param {string|null} url Candidate URL
         * @returns {void}
         */
        revokeIfBlob(url) {
            if (typeof url === 'string' && url.startsWith('blob:')) {
                URL.revokeObjectURL(url);
            }
        },
        /**
         * Generates a live preview URL when a cover image file is selected.
         *
         * @param {Event} e File input change event
         * @returns {void}
         */
        handleFile(e) {
            const file = e.target.files[0];
            if (file) {
                this.revokeIfBlob(this.imagePreview);
                this.imagePreview = URL.createObjectURL(file);
            }
        },
        /**
         * Clears the selected cover image file and resets its preview.
         *
         * @returns {void}
         */
        clearImage() {
            this.revokeIfBlob(this.imagePreview);
            this.imagePreview = null;
            const inp = document.getElementById('image');
            if (inp) {
                inp.value = '';
            }
        },
        /**
         * Synchronizes `this.galleryFiles` back into the `#gallery_images` file input via `DataTransfer`.
         *
         * @returns {void}
         */
        syncGalleryInput() {
            const dt = new DataTransfer();
            this.galleryFiles.forEach(f => dt.items.add(f));
            const inp = document.getElementById('gallery_images');
            if (inp) {
                inp.files = dt.files;
            }
        },
        /**
         * Appends newly selected files to the pending gallery queue.
         *
         * @param {Event} e File input change event
         * @returns {void}
         */
        handleGalleryFiles(e) {
            const files = Array.from(e.target.files || []);
            files.forEach(file => {
                this.galleryFiles.push(file);
                this.galleryPreviews.push({ uid: ++previewUid, name: file.name, url: URL.createObjectURL(file) });
            });
            this.syncGalleryInput();
        },
        /**
         * Removes a pending gallery image at the given index.
         *
         * @param {number} idx Pending gallery index
         * @returns {void}
         */
        removePendingGallery(idx) {
            const removed = this.galleryPreviews[idx];
            this.galleryFiles.splice(idx, 1);
            this.galleryPreviews.splice(idx, 1);
            if (removed) {
                this.revokeIfBlob(removed.url);
            }
            this.syncGalleryInput();
        },
        /**
         * Moves a pending gallery image left (`prev`) or right (`next`).
         *
         * @param {number}        idx       Current index
         * @param {'prev'|'next'} direction Target direction
         * @returns {void}
         */
        movePendingGallery(idx, direction) {
            const target = direction === 'prev' ? idx - 1 : idx + 1;
            if (target < 0 || target >= this.galleryPreviews.length) {
                return;
            }
            const tmpFile = this.galleryFiles[idx];
            this.galleryFiles[idx] = this.galleryFiles[target];
            this.galleryFiles[target] = tmpFile;
            const tmpPrev = this.galleryPreviews[idx];
            this.galleryPreviews[idx] = this.galleryPreviews[target];
            this.galleryPreviews[target] = tmpPrev;
            this.syncGalleryInput();
        },
        /**
         * Promotes a pending gallery file to cover image and moves any previous pending cover file into the gallery.
         *
         * @param {number} idx Pending gallery index
         * @returns {void}
         */
        setPendingAsCover(idx) {
            const chosenFile = this.galleryFiles[idx];
            const chosenPreview = this.galleryPreviews[idx];
            if (!chosenFile || !chosenPreview) {
                return;
            }

            const coverInput = document.getElementById('image');
            const prevCoverFile = coverInput && coverInput.files && coverInput.files[0] ? coverInput.files[0] : null;
            const prevCoverPreview = this.imagePreview;

            this.galleryFiles.splice(idx, 1);
            this.galleryPreviews.splice(idx, 1);

            if (prevCoverFile && typeof prevCoverPreview === 'string' && prevCoverPreview.startsWith('blob:')) {
                this.galleryFiles.push(prevCoverFile);
                this.galleryPreviews.push({ uid: ++previewUid, name: prevCoverFile.name, url: prevCoverPreview });
            }
            this.syncGalleryInput();

            const dtCover = new DataTransfer();
            dtCover.items.add(chosenFile);
            if (coverInput) {
                coverInput.files = dtCover.files;
            }
            this.imagePreview = chosenPreview.url;
            this.showNotice(<?= json_encode(lang('Book.cover_selected_msg'), $bAddJsonFlags) ?>);
        },
        /**
         * Validates and adds a `DD.MM.YYYY - DD.MM.YYYY` signing day range to `this.singingDays`.
         *
         * @returns {void}
         */
        addSingingDay() {
            this.singingError = '';
            if (!this.singingStart || !this.singingEnd) {
                this.singingError = <?= json_encode(lang('Book.select_date_range_error'), $bAddJsonFlags) ?>;
                return;
            }
            if (this.singingEnd < this.singingStart) {
                this.singingError = <?= json_encode(lang('Book.invalid_date_range_error'), $bAddJsonFlags) ?>;
                return;
            }
            const rangeStr = this.singingStart.split('-').reverse().join('.') + ' - ' + this.singingEnd.split('-').reverse().join('.');
            if (this.singingDays.includes(rangeStr)) {
                this.singingError = <?= json_encode(lang('Book.duplicate_date_range_error'), $bAddJsonFlags) ?>;
                return;
            }
            this.singingDays.push(rangeStr);
            this.singingStart = '';
            this.singingEnd = '';
        },
        /**
         * Submits the Quick-Create Author modal via AJAX and selects the created author.
         *
         * @returns {Promise<void>}
         */
        async saveQuickAuthor() {
            if (this.quickSaving) {
                return;
            }
            if (!this.newAuthorName.trim()) {
                this.quickAuthorError = <?= json_encode(lang('Author.field.name.required'), $bAddJsonFlags) ?>;
                return;
            }
            this.quickSaving = true;
            this.quickAuthorError = '';
            try {
                const fd = new FormData();
                fd.append('name', this.newAuthorName.trim());
                fd.append('biography', this.newAuthorBio.trim());
                const data = await biblioBookAddPost(biblioBookAddUrls.authorSave, fd);
                if (data.success && data.author) {
                    biblioAddInsertSortedOption(document.getElementById('author_id'), data.author.name, data.author.id);
                    this.quickAuthorModal = false;
                    this.newAuthorName = '';
                    this.newAuthorBio = '';
                    this.showNotice(data.message || <?= json_encode(lang('Author.created_success'), $bAddJsonFlags) ?>);
                } else {
                    this.quickAuthorError = data.errors ? Object.values(data.errors).join(' ') : (data.message || <?= json_encode(lang('Author.create_error'), $bAddJsonFlags) ?>);
                }
            } catch (e) {
                this.quickAuthorError = <?= json_encode(lang('Book.connection_error'), $bAddJsonFlags) ?>;
            } finally {
                this.quickSaving = false;
            }
        },
        /**
         * Submits the Quick-Create Category modal via AJAX and selects the created category.
         *
         * @returns {Promise<void>}
         */
        async saveQuickCategory() {
            if (this.quickSaving) {
                return;
            }
            if (!this.newCategoryName.trim()) {
                this.quickCategoryError = <?= json_encode(lang('Category.field.name.required'), $bAddJsonFlags) ?>;
                return;
            }
            this.quickSaving = true;
            this.quickCategoryError = '';
            try {
                const fd = new FormData();
                fd.append('name', this.newCategoryName.trim());
                fd.append('description', this.newCategoryDesc.trim());
                const data = await biblioBookAddPost(biblioBookAddUrls.categorySave, fd);
                if (data.success && data.category) {
                    biblioAddInsertSortedOption(document.getElementById('category_id'), data.category.name, data.category.id);
                    this.quickCategoryModal = false;
                    this.newCategoryName = '';
                    this.newCategoryDesc = '';
                    this.showNotice(data.message || <?= json_encode(lang('Category.created_success'), $bAddJsonFlags) ?>);
                } else {
                    this.quickCategoryError = data.errors ? Object.values(data.errors).join(' ') : (data.message || <?= json_encode(lang('Category.create_error'), $bAddJsonFlags) ?>);
                }
            } catch (e) {
                this.quickCategoryError = <?= json_encode(lang('Book.connection_error'), $bAddJsonFlags) ?>;
            } finally {
                this.quickSaving = false;
            }
        }
    };
}
</script>

