<?php
/**
 * UserMng — User List Alpine.js State and CSRF Helpers Script
 * - Included By : `app/Modules/UserMng/Views/usermng/list/index.php`
 * - Provides    : Alpine.js reactive state and interactive handlers for `UserMng`
 *
 * @var \CodeIgniter\View\View      $this
 * @var string|null                 $search
 * @var array<string, mixed>|null   $dataLike
 * @var array<string, int>|null     $summary
 * @var string|null                 $csrfHeaderName
 */
$csrfPayload = [
    'tokenName'  => csrf_token(),
    'headerName' => (string) ($csrfHeaderName ?? 'X-CSRF-TOKEN'),
    'hash'       => csrf_hash(),
];
$initialSearch = (string) ($search ?? ($dataLike['q'] ?? ''));
?>
<script <?= csp_script_nonce() ?>>
    window.__USERMNG_LIST_CSRF__ = <?= json_encode($csrfPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    if (typeof window.userMngListApp !== 'function') {
        /**
         * Alpine.js state factory for the UserMng list page (`usermng/list/index.php`).
         *
         * @returns {Record<string, any>} Alpine reactive component state
         */
        window.userMngListApp = function () {
            return {
                search: <?= json_encode($initialSearch, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                kpiActive: <?= (int) ($summary['active'] ?? 0) ?>,
                kpiInactive: <?= (int) ($summary['inactive'] ?? 0) ?>,
                togglingIds: {},
                deleting: false,
                ajaxError: '',
                deleteModalOpen: false,
                deleteUrl: '',
                deleteTitle: '',
                sudoModal: { open: false, password: '', error: '', mode: 'delete', toggleUid: 0, toggleCurrent: 0 },
                csrf: window.__USERMNG_LIST_CSRF__ || {},
                /**
                 * Submits user deletion via CSRF-protected AJAX POST with Sudo Mode (`428`) support.
                 *
                 * @param {string} [inlinePwd=''] Optional Sudo Mode confirmation password
                 * @returns {Promise<void>}
                 */
                async submitDelete(inlinePwd = '') {
                    if (!this.deleteUrl || this.deleting) {
                        return;
                    }
                    this.deleting = true;
                    this.ajaxError = '';
                    this.sudoModal.error = '';
                    try {
                        const fd = new FormData();
                        if (inlinePwd) {
                            fd.append('sudo_password', inlinePwd);
                        }
                        const data = await this.postWithCsrf(this.deleteUrl, fd);
                        if (data && data.sudoRequired) {
                            this.deleteModalOpen = false;
                            this.sudoModal = this.sudoModal.open
                                ? { ...this.sudoModal, open: true, mode: 'delete', password: '', error: data.message || <?= json_encode(lang('App.sudo.required'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?> }
                                : { open: true, password: '', error: '', mode: 'delete', toggleUid: 0, toggleCurrent: 0 };
                            return;
                        }
                        if (data && data.success) {
                            this.deleteModalOpen = false;
                            this.sudoModal = { open: false, password: '', error: '', mode: 'delete', toggleUid: 0, toggleCurrent: 0 };
                            window.location.assign(window.location.pathname + window.location.search);
                            return;
                        }
                        this.deleteModalOpen = false;
                        this.ajaxError = (data && data.message) || <?= json_encode(lang('UserMng.delete_error'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                    } catch (_) {
                        this.deleteModalOpen = false;
                        this.ajaxError = <?= json_encode(lang('UserMng.delete_error'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                    } finally {
                        this.deleting = false;
                    }
                },
                /**
                 * Submits a CSRF-protected KPI quick-filter POST or resets filters.
                 *
                 * @param {'all'|'active'|'inactive'|'direct'} mode Target KPI filter mode
                 * @returns {void}
                 */
                applyKpiFilter(mode) {
                    if (mode === 'all') {
                        window.location.href = '<?= esc(site_url('/usermng/reset'), 'js') ?>';
                        return;
                    }
                    if (this.$refs.kpiActiveInput && this.$refs.kpiDirectInput && this.$refs.kpiFilterForm) {
                        if (mode === 'active') {
                            this.$refs.kpiActiveInput.value = '1';
                        } else if (mode === 'inactive') {
                            this.$refs.kpiActiveInput.value = '0';
                        } else {
                            this.$refs.kpiActiveInput.value = '';
                        }
                        this.$refs.kpiDirectInput.value = mode === 'direct' ? '1' : '';
                        this.$refs.kpiFilterForm.submit();
                    }
                },
                /**
                 * Submits a CSRF-protected server-side sort POST while preserving existing session filters.
                 *
                 * @param {string} col        Target sort column key
                 * @param {string} currentCol Currently sorted column key
                 * @param {string} currentDir Current sort direction (`ASC` or `DESC`)
                 * @returns {void}
                 */
                submitSort(col, currentCol, currentDir) {
                    const nextDir = (currentCol === col && currentDir === 'ASC') ? 'DESC' : 'ASC';
                    if (this.$refs.sortOrderInput && this.$refs.sortForm) {
                        this.$refs.sortOrderInput.value = `${col} ${nextDir}`;
                        this.$refs.sortForm.submit();
                    }
                },
                /**
                 * Opens the delete confirmation modal for the clicked user row button.
                 *
                 * @param {HTMLElement} el Button element holding `data-delete-*` attributes
                 * @returns {void}
                 */
                openDeleteModal(el) {
                    this.deleteUrl = el.dataset.deleteUrl || '';
                    this.deleteTitle = el.dataset.deleteTitle || '';
                    this.deleteModalOpen = true;
                },
                /**
                 * Toggles a user's active status via AJAX POST with Sudo Mode (`428`) support and returns the resulting numeric flag.
                 *
                 * @param {number|string}  uId              Target user ID
                 * @param {boolean|number} currentActive    Current active state
                 * @param {string}         [inlinePwd='']   Optional Sudo Mode confirmation password
                 * @returns {Promise<number>} Updated active state (`1` or `0`)
                 */
                async toggleUserActive(uId, currentActive, inlinePwd = '') {
                    const prev = currentActive ? 1 : 0;
                    if (this.togglingIds[uId]) {
                        return prev;
                    }
                    this.togglingIds = { ...this.togglingIds, [uId]: true };
                    this.ajaxError = '';
                    this.sudoModal.error = '';
                    const newActive = !currentActive;
                    const fd = new FormData();
                    fd.append('data', newActive ? 'true' : 'false');
                    if (inlinePwd) {
                        fd.append('sudo_password', inlinePwd);
                    }
                    try {
                        const data = await this.postWithCsrf('<?= esc(site_url('/usermng/active/'), 'js') ?>' + uId, fd);
                        if (data && data.sudoRequired) {
                            this.sudoModal = this.sudoModal.open
                                ? { ...this.sudoModal, open: true, mode: 'toggle', toggleUid: Number(uId), toggleCurrent: prev, password: '', error: data.message || <?= json_encode(lang('App.sudo.required'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?> }
                                : { open: true, password: '', error: '', mode: 'toggle', toggleUid: Number(uId), toggleCurrent: prev };
                            return prev;
                        }
                        if (data && data.success) {
                            this.sudoModal = { open: false, password: '', error: '', mode: 'delete', toggleUid: 0, toggleCurrent: 0 };
                            const resolved = data.active !== undefined ? (Number(data.active) ? 1 : 0) : (newActive ? 1 : 0);
                            if (resolved !== prev) {
                                if (resolved === 1) {
                                    this.kpiActive = Math.max(0, Number(this.kpiActive || 0) + 1);
                                    this.kpiInactive = Math.max(0, Number(this.kpiInactive || 0) - 1);
                                } else {
                                    this.kpiActive = Math.max(0, Number(this.kpiActive || 0) - 1);
                                    this.kpiInactive = Math.max(0, Number(this.kpiInactive || 0) + 1);
                                }
                            }
                            window.dispatchEvent(new CustomEvent('usermng-active-updated', { detail: { id: Number(uId), active: resolved } }));
                            return resolved;
                        }
                        if (data && data.message) {
                            this.ajaxError = data.message;
                        }
                    } catch (_) {
                        // Preserve current status badge on transient network failure
                    } finally {
                        const nextMap = { ...this.togglingIds };
                        delete nextMap[uId];
                        this.togglingIds = nextMap;
                    }
                    return prev;
                },
                /**
                 * Submits the active Sudo Mode modal password for either pending user deletion or status toggle.
                 *
                 * @returns {void}
                 */
                submitListSudo() {
                    if (!this.sudoModal.password || !this.sudoModal.password.trim()) {
                        this.sudoModal.error = <?= json_encode(lang('App.sudo.required'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                        return;
                    }
                    if (this.sudoModal.mode === 'toggle' && this.sudoModal.toggleUid > 0) {
                        this.toggleUserActive(this.sudoModal.toggleUid, this.sudoModal.toggleCurrent, this.sudoModal.password);
                    } else {
                        this.submitDelete(this.sudoModal.password);
                    }
                },
                /**
                 * Sends a CSRF-protected AJAX POST request, syncing rotated response headers,
                 * redirecting on expired sessions, and retrying once on CSRF 403 (never RBAC JSON 403).
                 *
                 * @param {string}   url      Target endpoint URL
                 * @param {FormData} formData Payload body
                 * @returns {Promise<Record<string, any>>} Parsed JSON payload
                 */
                async postWithCsrf(url, formData) {
                    const headerName = (this.csrf && this.csrf.headerName) || 'X-CSRF-TOKEN';
                    const syncDomToken = (token, targetHeader = headerName) => {
                        if (!token) {
                            return;
                        }
                        if (!this.csrf) {
                            this.csrf = {};
                        }
                        this.csrf.hash = token;
                        this.csrf.headerName = targetHeader;
                        const meta = document.querySelector(`meta[name="${targetHeader}"]`);
                        if (meta) {
                            meta.setAttribute('content', token);
                        }
                        if (typeof window.__syncCsrfTokenDom === 'function') {
                            window.__syncCsrfTokenDom(token);
                        }
                    };
                    const headers = {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    };
                    if (this.csrf && this.csrf.hash) {
                        headers[headerName] = this.csrf.hash;
                    }
                    let res = await fetch(url, { method: 'POST', headers, body: formData });
                    if (res.status === 401 || (res.redirected && /\/(login|auth\/a\/)/i.test(res.url || ''))) {
                        window.location.assign(res.url || '<?= esc(site_url('/login'), 'js') ?>');
                        return {};
                    }
                    if (res.status === 403) {
                        const errJson = await res.clone().json().catch(() => null);
                        if (errJson && (errJson.success === false || errJson.status === 'error')) {
                            const rotatedOnErr = res.headers && (res.headers.get(headerName) || res.headers.get('x-csrf-token'));
                            if (rotatedOnErr) {
                                syncDomToken(rotatedOnErr, headerName);
                            }
                            return errJson;
                        }
                        const csrfRes = await fetch('<?= esc(site_url('/usermng/csrf'), 'js') ?>', {
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                        });
                        if (csrfRes.status === 401 || (csrfRes.redirected && /\/(login|auth\/a\/)/i.test(csrfRes.url || ''))) {
                            window.location.assign(csrfRes.url || '<?= esc(site_url('/login'), 'js') ?>');
                            return {};
                        }
                        const csrfJson = await csrfRes.json().catch(() => ({}));
                        if (csrfJson && csrfJson.success && csrfJson.hash) {
                            const nextHeader = csrfJson.headerName || headerName;
                            syncDomToken(csrfJson.hash, nextHeader);
                            headers[nextHeader] = csrfJson.hash;
                            res = await fetch(url, { method: 'POST', headers, body: formData });
                            if (res.status === 401 || (res.redirected && /\/(login|auth\/a\/)/i.test(res.url || ''))) {
                                window.location.assign(res.url || '<?= esc(site_url('/login'), 'js') ?>');
                                return {};
                            }
                        }
                    }
                    const rotated = res.headers && (res.headers.get(headerName) || res.headers.get('x-csrf-token'));
                    if (rotated) {
                        syncDomToken(rotated, headerName);
                    }
                    const json = await res.json().catch(() => ({}));
                    if (res.status === 428 && json && typeof json === 'object') {
                        json.sudoRequired = true;
                    }
                    return json;
                }
            };
        };
    }
</script>

