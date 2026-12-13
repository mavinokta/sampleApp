<?php
/**
 * ThemeMng — View Template (`layout/global_delete_modal.php`)
 *
 * - Included By : `Modules\ThemeMng` host layout / tab container
 *
 * @var \CodeIgniter\View\View $this
 */
?>
        <!-- Global Visual Delete Confirmation Modal (HTML + Alpine.js Engine) -->
        <div
            x-data="globalDeleteModalController()"
            @open-delete-modal.window="openModal($event.detail)"
            @keydown.escape.window="closeModal()"
        >
            <form x-ref="deletePostForm" method="post" :action="targetUrl" class="hidden">
                <?= csrf_field() ?>
            </form>

            <template x-teleport="body">
                <div
                    x-show="open"
                    x-cloak
                    @click.self="closeModal()"
                    class="modal-backdrop transition-all duration-300"
                >
                    <div
                        x-show="open"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="global-delete-modal-title"
                        aria-describedby="global-delete-modal-desc"
                        x-transition:enter="transition ease-out duration-200"
                        x-transition:enter-start="opacity-0 scale-95"
                        x-transition:enter-end="opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-150"
                        x-transition:leave-start="opacity-100 scale-100"
                        x-transition:leave-end="opacity-0 scale-95"
                        class="modal-card max-w-md space-y-5 relative overflow-hidden font-sans"
                    >
                        <!-- Top Danger Glow -->
                        <div class="absolute -top-10 -left-10 w-32 h-32 bg-error/10 rounded-full blur-2xl pointer-events-none"></div>

                        <div class="flex items-start gap-4">
                            <div class="section-icon-box-error w-12 h-12 shrink-0">
                                <i class="pi pi-exclamation-triangle text-xl"></i>
                            </div>
                            <div class="space-y-1">
                                <h3 id="global-delete-modal-title" class="font-bold text-sm text-ld" x-text="title"></h3>
                                <p id="global-delete-modal-desc" class="text-xs text-muted leading-relaxed" x-text="message"></p>
                            </div>
                        </div>

                        <div
                            x-show="itemTitle !== ''"
                            class="p-3 rounded-md bg-lightgray dark:bg-darkgray/30 border border-ld font-mono text-xs font-semibold text-ld truncate"
                        >
                            &ldquo;<span x-text="itemTitle"></span>&rdquo;
                        </div>

                        <div class="form-actions">
                            <button
                                type="button"
                                @click="closeModal()"
                                class="btn-outline w-full sm:w-auto"
                            >
                                <?= esc(lang('App.header.delete_cancel')) ?>
                            </button>
                            <button
                                type="button"
                                :disabled="submitting"
                                @click="confirmDelete()"
                                class="btn-error w-full sm:w-auto"
                            >
                                <i class="pi pi-trash text-xs"></i>
                                <span><?= esc(lang('App.header.delete_yes')) ?></span>
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        </div>
        <script <?= csp_script_nonce() ?>>
        /**
         * Builds the Alpine.js controller for the shared HTML delete confirmation modal.
         *
         * @returns {Object} Modal state and submission handlers
         */
        function globalDeleteModalController() {
            return {
                open: false,
                submitting: false,
                title: window.__DELETE_MODAL_DEFAULTS__.title,
                message: window.__DELETE_MODAL_DEFAULTS__.message,
                itemTitle: '',
                targetUrl: '',
                method: 'POST',
                onConfirm: null,

                /**
                 * Opens the modal with caller-supplied confirmation parameters.
                 *
                 * @param {Object|null} detail Custom event payload
                 * @returns {void}
                 */
                openModal(detail) {
                    const payload = detail || {};
                    this.open = true;
                    this.submitting = false;
                    this.targetUrl = this.resolveSameOriginUrl(payload.url || '');
                    this.method = String(payload.method || 'POST').toUpperCase();
                    this.title = payload.title || window.__DELETE_MODAL_DEFAULTS__.title;
                    this.message = payload.message || window.__DELETE_MODAL_DEFAULTS__.message;
                    this.itemTitle = String(payload.itemTitle || '').trim();
                    this.onConfirm = payload.onConfirm || null;
                },

                /**
                 * Closes the modal when no submission is currently in flight.
                 *
                 * @returns {void}
                 */
                closeModal() {
                    if (this.submitting) {
                        return;
                    }
                    this.open = false;
                },

                /**
                 * Ensures delete targets strictly match the current HTTP(S) origin.
                 *
                 * @param {string} rawUrl Candidate action URL
                 * @returns {string} Verified same-origin URL or empty string
                 */
                resolveSameOriginUrl(rawUrl) {
                    const clean = String(rawUrl || '').trim();
                    if (!clean) {
                        return '';
                    }
                    try {
                        const resolved = new URL(clean, window.location.origin);
                        if ((resolved.protocol === 'http:' || resolved.protocol === 'https:') && resolved.origin === window.location.origin) {
                            return resolved.href;
                        }
                    } catch (e) {
                        return '';
                    }
                    return '';
                },

                /**
                 * Synchronizes the hidden CSRF field from `<meta>` before submitting the POST form.
                 *
                 * @returns {void}
                 */
                syncFormCsrfToken() {
                    const headerName = (window.__SITE_SETTINGS__ && window.__SITE_SETTINGS__.csrfHeaderName) || 'X-CSRF-TOKEN';
                    const tokenName = (window.__SITE_SETTINGS__ && window.__SITE_SETTINGS__.csrfTokenName) || 'csrf_test_name';
                    const meta = document.querySelector('meta[name="' + headerName + '"]') || document.querySelector('meta[name="X-CSRF-TOKEN"]');
                    const formEl = this.$refs.deletePostForm;
                    if (!meta || !formEl) {
                        return;
                    }
                    const latestToken = meta.getAttribute('content') || '';
                    const hiddenInput = formEl.querySelector('input[name="' + tokenName + '"]') || formEl.querySelector('input[type="hidden"]');
                    if (hiddenInput && latestToken) {
                        hiddenInput.value = latestToken;
                    }
                },

                /**
                 * Executes the delete callback, POST form submission, or validated navigation once.
                 *
                 * @returns {void}
                 */
                confirmDelete() {
                    if (this.submitting) {
                        return;
                    }
                    this.submitting = true;
                    this.open = false;
                    if (typeof this.onConfirm === 'function') {
                        this.onConfirm();
                        return;
                    }
                    if (!this.targetUrl) {
                        this.submitting = false;
                        return;
                    }
                    if (this.method === 'GET') {
                        window.location.href = this.targetUrl;
                        return;
                    }
                    this.syncFormCsrfToken();
                    this.$refs.deletePostForm.submit();
                }
            };
        }
        </script>
