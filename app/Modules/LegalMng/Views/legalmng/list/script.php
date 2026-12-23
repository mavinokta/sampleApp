<?php
/**
 * LegalMng List Alpine.js Script (`app/Modules/LegalMng/Views/legalmng/list/script.php`)
 *
 * Provides the Alpine.js reactive controller (`legalMngApp`) for the HTML engine.
 * - Included By : `app/Modules/LegalMng/Views/legalmng/list/index.php`
 *
 * @var \CodeIgniter\View\View      $this
 * @var list<array<string, mixed>>  $legalPages
 * @var array<string, bool>         $policySettings
 * @var array<string, string>       $companyImprint
 * @var bool                        $canAction
 * @var bool|null                   $canView
 * @var bool|null                   $canHostPreview
 */
$legalState = [
    'legalPages'     => $legalPages ?? [],
    'policySettings' => $policySettings ?? ['requireRegisterConsent' => true, 'showCookieBanner' => true, 'showPanelFooter' => true, 'showMarketingConsent' => true],
    'companyImprint' => $companyImprint ?? ['companyName' => '', 'companyAddress' => '', 'companyEmail' => '', 'companyPhone' => '', 'companyTaxNo' => '', 'companyKep' => ''],
    'canAction'      => $canAction ?? false,
    'canView'        => $canView ?? ($canAction ?? false),
    'canHostPreview' => $canHostPreview ?? true,
    'csrfHash'       => csrf_hash(),
];
$legalJson = json_encode($legalState, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
?>
<script <?= csp_script_nonce() ?>>
    window.__LEGALMNG_STATE__ = <?= $legalJson ?>;

    /**
     * Alpine.js state controller for LegalMng management views.
     *
     * @returns {Object} Reactive state and action methods
     */
    function legalMngApp() {
        const initData = window.__LEGALMNG_STATE__ || {};
        return {
            legalPages: initData.legalPages || [],
            policySettings: initData.policySettings || { requireRegisterConsent: true, showCookieBanner: true, showPanelFooter: true, showMarketingConsent: true },
            companyImprint: initData.companyImprint || { companyName: '', companyAddress: '', companyEmail: '', companyPhone: '', companyTaxNo: '', companyKep: '' },
            imprintForm: { ...(initData.companyImprint || { companyName: '', companyAddress: '', companyEmail: '', companyPhone: '', companyTaxNo: '', companyKep: '' }) },
            canAction: !!initData.canAction,
            canView: initData.canView !== undefined ? !!initData.canView : !!initData.canAction,
            canHostPreview: initData.canHostPreview !== undefined ? !!initData.canHostPreview : true,
            csrfHash: initData.csrfHash || '',
            searchQuery: '',
            showModal: false,
            showImprintModal: false,
            sudoModalOpen: false,
            sudoPassword: '',
            sudoError: '',
            sudoSubmitting: false,
            pendingSudoFn: null,
            deleteModalOpen: false,
            deleteTarget: null,
            saving: false,
            busyAction: false,
            feedbackMsg: '',
            errorMsg: '',
            toastTimer: null,
            form: {
                id: 0,
                module_key: 'global',
                slug: 'about',
                title_tr: '',
                content_tr: '',
                title_en: '',
                content_en: '',
                show_in_footer: 1,
                show_in_register: 0,
                sort_order: 1,
                is_active: 1,
                updated_at: ''
            },

            /**
             * Initialize keyboard listeners (`Escape` closes active modals).
             *
             * @returns {void}
             */
            init() {
                window.addEventListener('keydown', (ev) => {
                    if (ev.key !== 'Escape') {
                        return;
                    }
                    if (this.sudoModalOpen) {
                        this.sudoModalOpen = false;
                    } else if (this.deleteModalOpen) {
                        this.deleteModalOpen = false;
                        this.deleteTarget = null;
                    } else if (this.showModal) {
                        this.showModal = false;
                    } else if (this.showImprintModal) {
                        this.showImprintModal = false;
                    }
                });
            },

            /**
             * Read the active CSRF token from DOM meta tag or initial state.
             *
             * @returns {string}
             */
            getCsrf() {
                return document.querySelector('meta[name="X-CSRF-TOKEN"]')?.getAttribute('content') || this.csrfHash;
            },

            /**
             * Synchronize a rotated CSRF token back to state, meta tags, and hidden inputs.
             *
             * @param {Response|null} res Fetch response object
             * @param {string|null} [bodyHash] Optional JSON body CSRF token
             * @returns {void}
             */
            syncCsrf(res, bodyHash = '') {
                const headerHash = res ? (res.headers.get('X-CSRF-TOKEN') || res.headers.get('x-csrf-token')) : '';
                const nextHash = headerHash || bodyHash || '';
                if (nextHash) {
                    this.csrfHash = nextHash;
                    if (typeof window.__syncCsrfTokenDom === 'function') {
                        window.__syncCsrfTokenDom(nextHash);
                    } else {
                        document.querySelector('meta[name="X-CSRF-TOKEN"]')?.setAttribute('content', nextHash);
                    }
                }
            },

            /**
             * Fetch a fresh CSRF hash from `/legalmng/csrf` and update DOM meta/state.
             *
             * @returns {Promise<string>} Refreshed CSRF hash or empty string
             */
            async refreshCsrf() {
                try {
                    const res = await fetch('<?= esc(site_url('/legalmng/csrf'), 'js') ?>', {
                        method: 'GET',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    if (res.status === 401 || res.redirected) {
                        window.location.assign('<?= esc(site_url('/login'), 'js') ?>');
                        return '';
                    }
                    const data = await res.json().catch(() => ({}));
                    const headerHash = res.headers.get('X-CSRF-TOKEN') || res.headers.get('x-csrf-token') || '';
                    const nextHash = headerHash || data.hash || '';
                    if (nextHash) {
                        this.syncCsrf(res, nextHash);
                    }
                    return nextHash;
                } catch (e) {
                    return '';
                }
            },

            /**
             * Execute a CSRF-protected JSON POST request with 401 auth redirect handling
             * and single CSRF retry on non-FORBIDDEN 403 responses.
             *
             * @param {string} url Endpoint URL
             * @param {Object|null} [body=null] Optional JSON payload
             * @param {boolean} [retryOn403=true] Whether to refresh CSRF and retry once on 403
             * @returns {Promise<{res: Response, data: Object}>} Response and parsed JSON data
             */
            async postJson(url, body = null, retryOn403 = true) {
                const headers = {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.getCsrf()
                };
                const fetchOpts = { method: 'POST', headers };
                if (body !== null) {
                    headers['Content-Type'] = 'application/json';
                    fetchOpts.body = JSON.stringify(body);
                }

                const res = await fetch(url, fetchOpts);
                if (res.status === 401 || (res.redirected && String(res.url || '').includes('/login'))) {
                    window.location.assign('<?= esc(site_url('/login'), 'js') ?>');
                    return { res, data: {} };
                }

                const data = await res.json().catch(() => ({}));
                this.syncCsrf(res, data.csrfHash);

                const isForbidden403 = Boolean(
                    data && (
                        data.error_code === 'FORBIDDEN'
                        || data.code === 'FORBIDDEN'
                        || data.forbidden === true
                        || ((data.success === false || data.status === 'error')
                            && !/csrf|disallowed|securityexception/i.test(String(data.message || data.error || '')))
                    )
                );
                if (res.status === 403 && retryOn403 && !isForbidden403) {
                    const refreshed = await this.refreshCsrf();
                    if (refreshed) {
                        return this.postJson(url, body, false);
                    }
                }

                return { res, data };
            },

            /**
             * Display a temporary success alert banner (4000ms).
             *
             * @param {string} msg Success message
             * @returns {void}
             */
            showSuccess(msg) {
                this.errorMsg = '';
                this.feedbackMsg = msg || '';
                if (this.toastTimer) {
                    clearTimeout(this.toastTimer);
                }
                if (this.feedbackMsg) {
                    this.toastTimer = setTimeout(() => {
                        this.feedbackMsg = '';
                    }, 4000);
                }
            },

            /**
             * Display a temporary error alert banner (4000ms).
             *
             * @param {string} msg Error message
             * @returns {void}
             */
            showError(msg) {
                this.feedbackMsg = '';
                this.errorMsg = msg || '<?= esc(lang('LegalMng.msg_error'), 'js') ?>';
                if (this.toastTimer) {
                    clearTimeout(this.toastTimer);
                }
                this.toastTimer = setTimeout(() => {
                    this.errorMsg = '';
                }, 4000);
            },

            /**
             * Extract a displayable error message from a failed JSON payload.
             *
             * @param {Object} data Parsed response payload
             * @returns {string}
             */
            extractErrorMessage(data) {
                if (data && data.errors && typeof data.errors === 'object') {
                    const joined = Object.values(data.errors).filter(Boolean).join(' ');
                    if (joined) {
                        return joined;
                    }
                }
                if (data && data.message) {
                    return String(data.message);
                }
                return '<?= esc(lang('LegalMng.msg_error'), 'js') ?>';
            },

            /**
             * Return legal pages filtered by the search input.
             *
             * @returns {Array<Object>}
             */
            filteredPages() {
                const q = (this.searchQuery || '').trim().toLocaleLowerCase('tr');
                return this.legalPages.filter(r => {
                    if (!q) {
                        return true;
                    }
                    const haystack = [
                        r.slug || '',
                        r.title_tr || '',
                        r.content_tr || '',
                        r.title_en || '',
                        r.content_en || ''
                    ].join(' ').toLocaleLowerCase('tr');
                    return haystack.includes(q);
                });
            },

            /**
             * Open the create or edit legal document modal.
             *
             * @param {Object|null} [row=null] Existing row to edit or null
             * @returns {void}
             */
            openModal(row = null) {
                if (!this.canAction || (row && !this.canView)) {
                    return;
                }
                if (row) {
                    this.form = {
                        id: Number(row.id),
                        module_key: 'global',
                        slug: row.slug || 'about',
                        title_tr: row.title_tr || '',
                        content_tr: row.content_tr || '',
                        title_en: row.title_en || '',
                        content_en: row.content_en || '',
                        show_in_footer: Number(row.show_in_footer ?? 1),
                        show_in_register: Number(row.show_in_register ?? 0),
                        sort_order: Number(row.sort_order || 1),
                        is_active: Number(row.is_active ?? 1),
                        updated_at: row.updated_at || ''
                    };
                } else {
                    this.form = {
                        id: 0,
                        module_key: 'global',
                        slug: 'custom-page',
                        title_tr: '',
                        content_tr: '',
                        title_en: '',
                        content_en: '',
                        show_in_footer: 1,
                        show_in_register: 0,
                        sort_order: this.legalPages.length + 1,
                        is_active: 1,
                        updated_at: ''
                    };
                }
                this.showModal = true;
            },

            /**
             * Open the corporate imprint modal with an isolated draft copy.
             *
             * @returns {void}
             */
            openImprintModal() {
                if (!this.canAction || !this.canView) {
                    return;
                }
                this.imprintForm = {
                    companyName: '',
                    companyAddress: '',
                    companyEmail: '',
                    companyPhone: '',
                    companyTaxNo: '',
                    companyKep: '',
                    ...(this.companyImprint || {})
                };
                this.showImprintModal = true;
            },

            /**
             * Create a new legal page or update an existing one with conflict checking.
             * Preserves open modal draft on 409 Conflict so user edits are not lost.
             *
             * @returns {Promise<void>}
             */
            async savePage() {
                if (!this.canAction || this.saving) {
                    return;
                }
                this.saving = true;
                try {
                    const isEdit = Number(this.form.id) > 0;
                    const url = isEdit
                        ? ('<?= esc(site_url('/legalmng/update'), 'js') ?>/' + this.form.id)
                        : '<?= esc(site_url('/legalmng/save'), 'js') ?>';
                    const payload = isEdit
                        ? { ...this.form, expected_updated_at: this.form.updated_at || '' }
                        : { ...this.form };

                    const { res, data } = await this.postJson(url, payload);
                    if (res.ok && data.success) {
                        this.legalPages = data.legalPages || [];
                        this.showSuccess(data.message || '');
                        this.showModal = false;
                        return;
                    }
                    if (res.status === 409 && Array.isArray(data.legalPages)) {
                        this.legalPages = data.legalPages;
                        const latest = data.legalPages.find(p => Number(p.id) === Number(this.form.id));
                        if (latest && latest.updated_at) {
                            this.form.updated_at = latest.updated_at;
                        }
                    }
                    this.showError(this.extractErrorMessage(data));
                } catch (e) {
                    this.showError('<?= esc(lang('LegalMng.msg_error'), 'js') ?>');
                } finally {
                    this.saving = false;
                }
            },

            /**
             * Toggle the active status of a legal page inline.
             *
             * @param {Object} row Target legal page row
             * @returns {Promise<void>}
             */
            async toggleActive(row) {
                if (!this.canAction || this.busyAction) {
                    return;
                }
                this.busyAction = true;
                try {
                    const { res, data } = await this.postJson('<?= esc(site_url('/legalmng/active'), 'js') ?>/' + row.id);
                    if (res.ok && data.success) {
                        this.legalPages = data.legalPages || [];
                        this.showSuccess(data.message || '');
                        return;
                    }
                    this.showError(this.extractErrorMessage(data));
                } catch (e) {
                    this.showError('<?= esc(lang('LegalMng.msg_error'), 'js') ?>');
                } finally {
                    this.busyAction = false;
                }
            },

            /**
             * Atomically swap a legal page up or down in sort order.
             *
             * @param {Object} row Target legal page row
             * @param {'up'|'down'} direction Reorder direction
             * @returns {Promise<void>}
             */
            async reorderRow(row, direction) {
                if (!this.canAction || this.busyAction) {
                    return;
                }
                this.busyAction = true;
                try {
                    const { res, data } = await this.postJson('<?= esc(site_url('/legalmng/reorder'), 'js') ?>/' + row.id, { direction });
                    if (res.ok && data.success) {
                        this.legalPages = data.legalPages || [];
                        return;
                    }
                    this.showError(this.extractErrorMessage(data));
                } catch (e) {
                    this.showError('<?= esc(lang('LegalMng.msg_error'), 'js') ?>');
                } finally {
                    this.busyAction = false;
                }
            },

            /**
             * Open the Sudo password modal and queue a retry callback.
             *
             * @param {Function} retryFn Callback accepting the verified Sudo password
             * @param {string} [errMsg=''] Optional feedback message from an incorrect attempt
             * @returns {void}
             */
            openSudoPrompt(retryFn, errMsg = '') {
                this.pendingSudoFn = retryFn;
                this.sudoPassword = '';
                this.sudoError = errMsg || '';
                this.sudoModalOpen = true;
            },

            /**
             * Confirm the Sudo password modal and replay the queued action.
             *
             * @returns {Promise<void>}
             */
            async submitSudo() {
                if (!this.pendingSudoFn || this.sudoSubmitting || !this.sudoPassword) {
                    return;
                }
                const pwd = this.sudoPassword;
                const fn = this.pendingSudoFn;
                this.sudoSubmitting = true;
                this.sudoError = '';
                try {
                    this.sudoModalOpen = false;
                    this.sudoPassword = '';
                    this.pendingSudoFn = null;
                    await fn(pwd);
                } finally {
                    this.sudoSubmitting = false;
                }
            },

            /**
             * Open the Alpine confirmation modal before deleting a row.
             *
             * @param {Object} row Target legal page row
             * @returns {void}
             */
            openDeleteModal(row) {
                if (!this.canAction || this.busyAction) {
                    return;
                }
                this.deleteTarget = row;
                this.deleteModalOpen = true;
            },

            /**
             * Confirm and execute permanent deletion of the selected row (handles Sudo Mode 428).
             *
             * @param {string} [pwd=''] Optional inline Sudo password
             * @param {Object|null} [explicitTarget=null] Row reference preserved across Sudo retry
             * @returns {Promise<void>}
             */
            async confirmDelete(pwd = '', explicitTarget = null) {
                const target = explicitTarget || this.deleteTarget;
                this.deleteModalOpen = false;
                this.deleteTarget = null;
                if (!this.canAction || this.busyAction || !target || !target.id) {
                    return;
                }
                this.busyAction = true;
                try {
                    const body = pwd ? { sudoPassword: pwd } : null;
                    const { res, data } = await this.postJson('<?= esc(site_url('/legalmng/delete'), 'js') ?>/' + target.id, body);
                    if (res.ok && data.success) {
                        this.legalPages = data.legalPages || [];
                        this.showSuccess(data.message || '');
                        return;
                    }
                    if (res.status === 428 || data.sudoRequired) {
                        this.openSudoPrompt(
                            (confirmedPwd) => this.confirmDelete(confirmedPwd, target),
                            pwd ? this.extractErrorMessage(data) : ''
                        );
                        return;
                    }
                    this.showError(this.extractErrorMessage(data));
                } catch (e) {
                    this.showError('<?= esc(lang('LegalMng.msg_error'), 'js') ?>');
                } finally {
                    this.busyAction = false;
                }
            },

            /**
             * Toggle one of the global legal policy boolean settings (handles Sudo Mode 428).
             *
             * @param {string} settingKey Policy setting identifier
             * @param {string} [pwd=''] Optional inline Sudo password
             * @returns {Promise<void>}
             */
            async togglePolicy(settingKey, pwd = '') {
                if (!this.canAction || this.busyAction) {
                    return;
                }
                this.busyAction = true;
                try {
                    const body = pwd ? { settingKey, sudoPassword: pwd } : { settingKey };
                    const { res, data } = await this.postJson('<?= esc(site_url('/legalmng/toggle-setting'), 'js') ?>', body);
                    if (res.ok && data.success) {
                        this.policySettings = data.policySettings || this.policySettings;
                        this.showSuccess(data.message || '');
                        return;
                    }
                    if (res.status === 428 || data.sudoRequired) {
                        this.openSudoPrompt(
                            (confirmedPwd) => this.togglePolicy(settingKey, confirmedPwd),
                            pwd ? this.extractErrorMessage(data) : ''
                        );
                        return;
                    }
                    this.showError(this.extractErrorMessage(data));
                } catch (e) {
                    this.showError('<?= esc(lang('LegalMng.msg_error'), 'js') ?>');
                } finally {
                    this.busyAction = false;
                }
            },

            /**
             * Save corporate imprint & data controller settings from the isolated draft copy.
             *
             * @returns {Promise<void>}
             */
            async saveImprint() {
                if (!this.canAction || this.saving) {
                    return;
                }
                this.saving = true;
                try {
                    const { res, data } = await this.postJson('<?= esc(site_url('/legalmng/save-imprint'), 'js') ?>', this.imprintForm);
                    if (res.ok && data.success) {
                        this.companyImprint = data.companyImprint || this.companyImprint;
                        this.showSuccess(data.message || '');
                        this.showImprintModal = false;
                        return;
                    }
                    this.showError(this.extractErrorMessage(data));
                } catch (e) {
                    this.showError('<?= esc(lang('LegalMng.msg_error'), 'js') ?>');
                } finally {
                    this.saving = false;
                }
            },

            /**
             * Seed default bilingual legal page templates when missing.
             *
             * @returns {Promise<void>}
             */
            async seedDefaults() {
                if (!this.canAction || this.busyAction) {
                    return;
                }
                this.busyAction = true;
                try {
                    const { res, data } = await this.postJson('<?= esc(site_url('/legalmng/seed-defaults'), 'js') ?>');
                    if (res.ok && data.success) {
                        this.legalPages = data.legalPages || [];
                        this.showSuccess(data.message || '');
                        return;
                    }
                    this.showError(this.extractErrorMessage(data));
                } catch (e) {
                    this.showError('<?= esc(lang('LegalMng.msg_error'), 'js') ?>');
                } finally {
                    this.busyAction = false;
                }
            }
        };
    }
</script>
