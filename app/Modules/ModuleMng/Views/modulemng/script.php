<?php
/**
 * ============================================================================
 * ModuleMng — Alpine.js State Controller (`modulemng/script.php`)
 * ============================================================================
 * Included By: `Modules\ModuleMng\Views\modulemng\index` (after `helpers_script.php`)
 *
 * Provides the reactive Alpine component state, `tabValues` 409 sync, dirty-edit guard,
 * `AbortController` user search cancellation, `?tab=` `popstate` sync, and Sudo orchestration.
 *
 * @var \CodeIgniter\View\View $this
 */
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$connErrJs = json_encode(lang('ModuleMng.conn_error'), $jsonFlags);
?>
<script <?= csp_script_nonce() ?>>
    /**
     * Create the Alpine.js controller state for the HTML module management screen.
     *
     * @returns {Object} Alpine reactive state object
     */
    window.modulemngCreateAlpineState = function() {
        return {
            activeTab: 'modules',
            moduleSubTab: sessionStorage.getItem('modulemng_subtab') || 'core',
            allModules: window.__modulemngAllModules || [],
            auditHistory: window.__modulemngAuditHistory || [],
            tabHashes: window.__modulemngTabHashes || {},
            tabValues: window.__modulemngTabValues || {},
            editInfoSnapshot: '',
            permSearchAbort: null,
            permSearchSeq: 0,
            canAction: !!window.__modulemngCanAction,
            canViewDetails: !!window.__modulemngCanViewDetails,
            isSuperadmin: !!window.__modulemngIsSuperadmin,
            actionBanner: { type: 'success', text: '' },
            bannerTimer: null,
            uninstallModal: { open: false, key: '', purge: false, onConfirm: null },
            sudoModal: { open: false, password: '', submitting: false, error: '', url: '', payload: {}, onSuccess: null },
            editModal: {
                open: false, subTab: 'info', saving: false, key: '', name: '', title: '', description: '', icon: 'pi pi-box', color: 'brand',
                siteTitle: '', siteSlogan: '', version: '1.0.0', fileVersion: '1.0.0', updatedAt: '', isCore: false, enabled: true, hasUpdate: false,
                capabilities: {}, features: {}, dbStatus: {}, fileDefaults: {}
            },
            permUsersModal: {
                open: false, loading: false, revokingUserId: 0, permission: '', description: '', search: '',
                page: 1, perPage: 10, total: 0, overallTotal: 0, totalPages: 1, users: []
            },

            /**
             * Build subdirectory-safe URL for a relative module route path.
             *
             * @param {string} path Relative path starting with `/`
             * @returns {string} Prefixed path
             */
            modulemngPathUrl(path) {
                const raw = String(path || '');
                if (!raw || raw.startsWith('http://') || raw.startsWith('https://')) {
                    return raw;
                }
                const bp = String(window.modulemngBasePath || '');
                const norm = raw.startsWith('/') ? raw : ('/' + raw);
                return bp && !norm.startsWith(bp + '/') ? (bp + norm) : norm;
            },

            /**
             * Resolve reactive Scope & Integration Summary badges for a module key.
             *
             * @param {string} modKey Module key
             * @returns {Array<Object>} Badge list
             */
            getScopeBadges(modKey) {
                return typeof window.modulemngBuildScopeBadges === 'function'
                    ? window.modulemngBuildScopeBadges(this.getModule(modKey))
                    : [];
            },

            /**
             * Check whether the open Edit Identity form has unsaved local edits.
             *
             * @returns {boolean} True when dirty
             */
            isEditDirty() {
                if (!this.editModal.open || !this.editInfoSnapshot || typeof window.modulemngEditSnapshot !== 'function') {
                    return false;
                }
                return window.modulemngEditSnapshot(this.editModal) !== this.editInfoSnapshot;
            },

            /**
             * Display a temporary inline status banner (`4000ms` auto-dismiss).
             *
             * @param {'success'|'error'} type Banner severity
             * @param {string} text Message text
             * @returns {void}
             */
            showBanner(type, text) {
                this.actionBanner = { type: type || 'success', text: text || '' };
                if (this.bannerTimer) {
                    clearTimeout(this.bannerTimer);
                }
                if (text) {
                    this.bannerTimer = setTimeout(() => {
                        this.actionBanner.text = '';
                    }, 4000);
                }
            },

            /**
             * Resolve the live module descriptor from `allModules` by key.
             *
             * @param {string} modKey Module key
             * @returns {Object} Module object or empty fallback
             */
            getModule(modKey) {
                return this.allModules.find(m => m.key === modKey) || {};
            },

            /**
             * Classify a module into `core`, `active`, `passive`, or `uninstalled`.
             *
             * @param {string} modKey Module key
             * @returns {'core'|'active'|'passive'|'uninstalled'} Sub-tab category
             */
            getModuleCategory(modKey) {
                const mod = this.getModule(modKey);
                if (mod.isCore) {
                    return 'core';
                }
                if (mod.installed === false) {
                    return 'uninstalled';
                }
                return mod.enabled ? 'active' : 'passive';
            },

            /**
             * Count discovered modules belonging to a given filter sub-tab.
             *
             * @param {string} tabKey Sub-tab key
             * @returns {number} Matching module count
             */
            getSubTabCount(tabKey) {
                return this.allModules.filter(m => this.getModuleCategory(m.key) === tabKey).length;
            },

            /**
             * Check whether current user may disable or uninstall protected system modules.
             *
             * @param {string} modKey Module key
             * @returns {boolean} True when action is permitted
             */
            canControlProtected(modKey) {
                if (!this.canAction) {
                    return false;
                }
                if (this.isSuperadmin) {
                    return true;
                }
                const norm = String(modKey || '').toLowerCase();
                return norm !== 'auditmng' && norm !== 'taskqueuemng';
            },

            /**
             * Resolve Tailwind badge class for an audit timeline entry.
             *
             * @param {string} action Audit action type
             * @returns {string} Utility class name
             */
            auditBadgeClass(action) {
                const map = { create: 'badge-success', install: 'badge-success', update: 'badge-warning', delete: 'badge-error', purge: 'badge-error', sync: 'badge-info', status_change: 'badge-primary' };
                return map[action] || 'badge-neutral';
            },

            /**
             * Format a backend SQL timestamp into `DD.MM.YYYY`.
             *
             * @param {string} dateStr SQL datetime string
             * @returns {string} Formatted date string
             */
            formatAuditDate(dateStr) {
                const raw = String(dateStr || '').trim();
                const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
                return m ? `${m[3]}.${m[2]}.${m[1]}` : (raw || '-');
            },

            /**
             * Return stored optimistic concurrency hash for a settings tab.
             *
             * @param {string} tabKey Settings tab identifier
             * @param {string} [fallbackHash=''] Initial SSR hash fallback
             * @returns {string} SHA-256 hash
             */
            getTabHash(tabKey, fallbackHash = '') {
                return this.tabHashes[tabKey] || fallbackHash || '';
            },

            /**
             * Save a dynamic module settings tab live via AJAX without full-page reload.
             *
             * @param {SubmitEvent} ev Form submit event
             * @param {string} tabKey Settings tab identifier
             * @returns {void}
             */
            saveModuleTabAjax(ev, tabKey) {
                if (!this.canAction || !ev || !ev.target) {
                    return;
                }
                const formData = new FormData(ev.target);
                const payload = {};
                formData.forEach(function(val, key) {
                    if (key !== window.modulemngCsrfName) {
                        payload[key] = val;
                    }
                });
                const submitBtn = ev.target.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                }
                window.modulemngPostJson(ev.target.getAttribute('action'), payload)
                .then((data) => {
                    if (data && data._authRedirect) {
                        return;
                    }
                    if (data && data.valuesHash) {
                        this.tabHashes[tabKey] = data.valuesHash;
                    }
                    this.applyServerState(data);
                    if (data && data.message) {
                        this.showBanner(data.success ? 'success' : 'error', data.message);
                    }
                })
                .catch(() => {
                    this.showBanner('error', <?= $connErrJs ?>);
                })
                .finally(() => {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                    }
                });
            },

            /**
             * Switch the active main tab, close the edit workspace, and synchronize `?tab=` URL parameter.
             *
             * @param {string} tabKey Target tab identifier
             * @returns {void}
             */
            setActiveTab(tabKey) {
                if (tabKey === 'audit' && !this.canViewDetails) {
                    return;
                }
                this.activeTab = tabKey || 'modules';
                this.closeEditModal();
                try {
                    const url = new URL(window.location.href);
                    if (this.activeTab === 'modules') {
                        url.searchParams.delete('tab');
                    } else {
                        url.searchParams.set('tab', this.activeTab);
                    }
                    window.history.replaceState({}, '', url.toString());
                } catch (e) {}
            },

            /**
             * Synchronize `allModules`, `auditHistory`, tab hashes, and `editModal` from JSON responses.
             *
             * @param {Object} data JSON response payload
             * @returns {void}
             */
            applyServerState(data) {
                if (!data || typeof data !== 'object') {
                    return;
                }
                if (Array.isArray(data.auditHistory)) {
                    this.auditHistory = data.auditHistory;
                    window.__modulemngAuditHistory = data.auditHistory;
                }
                if (Array.isArray(data.moduleSettingsTabs)) {
                    data.moduleSettingsTabs.forEach((tRow) => {
                        if (tRow && tRow.key && tRow.valuesHash) {
                            this.tabHashes[tRow.key] = tRow.valuesHash;
                        }
                    });
                    if (typeof window.modulemngExtractTabValues === 'function') {
                        this.tabValues = Object.assign({}, this.tabValues, window.modulemngExtractTabValues(data.moduleSettingsTabs));
                    }
                }
                if (Array.isArray(data.installedModules)) {
                    this.allModules = data.installedModules;
                    window.__modulemngAllModules = data.installedModules;
                    if (this.editModal.open && this.editModal.key) {
                        const updated = this.allModules.find(m => m.key === this.editModal.key);
                        if (updated && updated.installed !== false) {
                            this.openEditModal(updated, this.editModal.subTab, this.isEditDirty());
                        } else {
                            this.closeEditModal();
                        }
                    }
                }
            },

            /**
             * Restore factory defaults from `editModal.fileDefaults` into the Edit Identity inputs.
             *
             * @returns {void}
             */
            loadFactoryDefaults() {
                const d = this.editModal.fileDefaults || {};
                if (d.title) {
                    this.editModal.title = d.title;
                }
                this.editModal.description = d.description || '';
                this.editModal.icon = d.icon || 'pi pi-box';
                this.editModal.color = d.color || 'brand';
                this.editModal.siteTitle = d.siteTitle || d.title || '';
                this.editModal.siteSlogan = d.siteSlogan || '';
            },

            /**
             * Open the direct permission users modal for a selected permission.
             *
             * @param {Object} perm Permission summary object
             * @returns {void}
             */
            openPermUsersModal(perm) {
                if (!perm || !perm.key || !this.canViewDetails) {
                    return;
                }
                this.permUsersModal.permission = perm.key;
                this.permUsersModal.description = perm.description || '';
                this.permUsersModal.search = '';
                this.permUsersModal.page = 1;
                this.permUsersModal.revokingUserId = 0;
                this.permUsersModal.overallTotal = Number(perm.directUserCount ?? (perm.directUsers ? perm.directUsers.length : 0));
                this.permUsersModal.total = this.permUsersModal.overallTotal;
                this.permUsersModal.users = Array.isArray(perm.directUsers) ? perm.directUsers.slice(0, 10) : [];
                this.permUsersModal.totalPages = Math.max(1, Math.ceil(this.permUsersModal.total / 10));
                this.permUsersModal.open = true;
                this.fetchPermUsers(1);
            },

            /**
             * Trigger search when the query is cleared or at least 3 characters long.
             *
             * @returns {void}
             */
            onPermUsersSearchInput() {
                const q = (this.permUsersModal.search || '').trim();
                if (q.length === 0 || q.length >= 3) {
                    this.fetchPermUsers(1);
                }
            },

            /**
             * Fetch paginated users holding a direct permission from the backend.
             *
             * @param {number} [targetPage=1] 1-based target page number
             * @returns {void}
             */
            fetchPermUsers(targetPage = 1) {
                if (!this.permUsersModal.permission) {
                    return;
                }
                if (this.permSearchAbort) {
                    this.permSearchAbort.abort();
                }
                this.permSearchAbort = new AbortController();
                const reqSeq = ++this.permSearchSeq;
                const q = (this.permUsersModal.search || '').trim();
                const effectiveSearch = q.length >= 3 ? q : '';
                this.permUsersModal.loading = true;
                const url = '<?= esc(site_url('/modulemng/permission-users'), 'js') ?>?permission='
                    + encodeURIComponent(this.permUsersModal.permission)
                    + '&page=' + encodeURIComponent(targetPage)
                    + '&search=' + encodeURIComponent(effectiveSearch);
                fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: this.permSearchAbort.signal
                })
                .then(r => {
                    if (window.modulemngHandleAuthResponse(r)) {
                        return { _authRedirect: true };
                    }
                    return r.json().catch(() => ({}));
                })
                .then(data => {
                    if (reqSeq !== this.permSearchSeq || (data && data._authRedirect)) {
                        return;
                    }
                    if (data && data.success) {
                        this.permUsersModal.users = Array.isArray(data.users) ? data.users : [];
                        this.permUsersModal.total = Number(data.total || 0);
                        this.permUsersModal.overallTotal = Number(data.overallTotal ?? data.total ?? 0);
                        this.permUsersModal.page = Number(data.page || 1);
                        this.permUsersModal.perPage = Number(data.perPage || 10);
                        this.permUsersModal.totalPages = Number(data.totalPages || 1);
                    } else {
                        this.showBanner('error', (data && data.message) ? data.message : <?= $connErrJs ?>);
                    }
                })
                .catch((err) => {
                    if (err && err.name === 'AbortError') {
                        return;
                    }
                    if (reqSeq === this.permSearchSeq) {
                        this.showBanner('error', <?= $connErrJs ?>);
                    }
                })
                .finally(() => {
                    if (reqSeq === this.permSearchSeq) {
                        this.permUsersModal.loading = false;
                    }
                });
            },

            /**
             * Revoke a directly assigned permission from a specific user.
             *
             * @param {Object} uItem User record item
             * @returns {void}
             */
            revokePermFromUser(uItem) {
                if (!this.canAction || !uItem || !uItem.userId || !this.permUsersModal.permission) {
                    return;
                }
                const permKey = this.permUsersModal.permission;
                this.permUsersModal.revokingUserId = Number(uItem.userId);
                window.modulemngPostJson(
                    '<?= esc(site_url('/modulemng/revoke-permission-user'), 'js') ?>',
                    { permission: permKey, userId: Number(uItem.userId) }
                )
                .then(data => {
                    if (data && data.success) {
                        this.applyServerState(data);
                        const rem = Number(data.remainingCount ?? Math.max(0, this.permUsersModal.overallTotal - 1));
                        this.permUsersModal.overallTotal = rem;
                        if (this.editModal.capabilities && Array.isArray(this.editModal.capabilities.permissionList)) {
                            const foundPerm = this.editModal.capabilities.permissionList.find(p => p.key === permKey);
                            if (foundPerm) {
                                foundPerm.directUserCount = rem;
                                if (Array.isArray(foundPerm.directUsers)) {
                                    foundPerm.directUsers = foundPerm.directUsers.filter(u => Number(u.userId) !== Number(uItem.userId));
                                }
                            }
                        }
                        if (rem === 0) {
                            this.permUsersModal.users = [];
                            this.permUsersModal.total = 0;
                            this.permUsersModal.open = false;
                        } else {
                            this.fetchPermUsers(this.permUsersModal.page);
                        }
                    } else if (data && data.message) {
                        this.showBanner('error', data.message);
                    }
                })
                .catch(() => {
                    this.showBanner('error', <?= $connErrJs ?>);
                })
                .finally(() => {
                    this.permUsersModal.revokingUserId = 0;
                });
            },

            /**
             * Confirm and execute the pending module uninstall callback with purge option.
             *
             * @returns {void}
             */
            confirmUninstallModal() {
                const fn = this.uninstallModal.onConfirm;
                const purge = Boolean(this.isSuperadmin && this.uninstallModal.purge);
                this.uninstallModal = { open: false, key: '', purge: false, onConfirm: null };
                if (typeof fn === 'function') {
                    fn(purge);
                }
            },

            /**
             * Submit the Sudo password modal and retry the blocked destructive request.
             *
             * @returns {void}
             */
            submitSudoConfirmation() {
                const sudoRequiredMsg = '<?= esc(lang('ModuleMng.sudo_required_msg'), 'js') ?>';
                if (!this.sudoModal.password || !this.sudoModal.url) {
                    this.sudoModal.error = sudoRequiredMsg;
                    return;
                }
                this.sudoModal.submitting = true;
                this.sudoModal.error = '';
                const nextPayload = Object.assign({}, this.sudoModal.payload || {}, { sudoPassword: this.sudoModal.password });
                const onOk = this.sudoModal.onSuccess;
                window.modulemngPostJson(this.sudoModal.url, nextPayload, true, onOk)
                .then((data) => {
                    if (data && data._sudoHandled) {
                        this.sudoModal.error = data.message || sudoRequiredMsg;
                        return;
                    }
                    this.sudoModal.open = false;
                    this.sudoModal.password = '';
                    if (data && data.success && typeof onOk === 'function') { onOk(data); }
                    window.modulemngEmitLiveUpdate(data, (data && data.message) ? data.message : '');
                })
                .catch(() => { this.sudoModal.error = <?= $connErrJs ?>; })
                .finally(() => { this.sudoModal.submitting = false; });
            },

            /**
             * Resolve initial/URL `?tab=` parameter and apply it safely.
             *
             * @returns {void}
             */
            syncTabFromUrl() {
                try {
                    const urlTab = new URLSearchParams(window.location.search).get('tab') || '';
                    const validTabs = Array.isArray(window.__modulemngTabKeys) ? window.__modulemngTabKeys : [];
                    if (urlTab === 'audit' && this.canViewDetails) {
                        this.activeTab = 'audit';
                        return;
                    }
                    if (urlTab && validTabs.includes(urlTab)) {
                        this.activeTab = urlTab;
                        return;
                    }
                    this.activeTab = 'modules';
                } catch (e) {}
            },

            /**
             * Restore edit workspace state and subscribe to live state, popstate, beforeunload, and Sudo events.
             *
             * @returns {void}
             */
            init() {
                window.addEventListener('modulemng-state-updated', (ev) => { this.applyServerState(ev.detail || {}); });
                window.addEventListener('modulemng-banner', (ev) => {
                    const d = ev.detail || {};
                    if (d.text) { this.showBanner(d.type || 'success', d.text); }
                });
                window.addEventListener('modulemng-confirm-uninstall', (ev) => {
                    const d = ev.detail || {};
                    this.uninstallModal = { open: true, key: d.key || '', purge: false, onConfirm: typeof d.execute === 'function' ? d.execute : null };
                });
                window.addEventListener('modulemng-sudo-required', (ev) => {
                    const d = ev.detail || {};
                    this.sudoModal = { open: true, password: '', submitting: false, error: '', url: d.url || '', payload: d.payload || {}, onSuccess: typeof d.onSuccess === 'function' ? d.onSuccess : null };
                });
                window.addEventListener('popstate', () => { this.syncTabFromUrl(); });
                window.addEventListener('beforeunload', (ev) => {
                    if (this.isEditDirty()) {
                        ev.preventDefault();
                        ev.returnValue = '';
                    }
                });
                this.syncTabFromUrl();
                if (this.activeTab !== 'modules') {
                    return;
                }
                try {
                    const savedKey = sessionStorage.getItem('modulemng_edit_key');
                    const savedSub = sessionStorage.getItem('modulemng_edit_subtab') || 'info';
                    if (savedKey) {
                        const found = this.allModules.find(m => m.key === savedKey);
                        if (found && found.installed !== false) {
                            this.openEditModal(found, (!this.canViewDetails && savedSub === 'system') ? 'info' : savedSub, false);
                        } else {
                            sessionStorage.removeItem('modulemng_edit_key');
                        }
                    }
                } catch (e) {}
            },

            /**
             * Open the full-width module edit workspace for a module.
             *
             * @param {Object} mod Target module record
             * @param {string} [initialSubTab='info'] Active edit sub-tab key
             * @param {boolean} [preserveDirty=false] When true, preserves dirty local identity edits
             * @returns {void}
             */
            openEditModal(mod, initialSubTab = 'info', preserveDirty = false) {
                if (!mod) {
                    return;
                }
                const safeSub = (!this.canViewDetails && initialSubTab === 'system') ? 'info' : (initialSubTab || 'info');
                const d = mod.fileDefaults || mod.manifestDefaults || {};
                this.editModal.key = mod.key || '';
                this.editModal.name = mod.name || mod.folder || '';
                if (!preserveDirty) {
                    this.editModal.title = mod.title || mod.name || '';
                    this.editModal.description = mod.description || '';
                    this.editModal.icon = mod.icon || 'pi pi-box';
                    this.editModal.color = mod.color || 'brand';
                    this.editModal.siteTitle = mod.siteTitle || mod.title || '';
                    this.editModal.siteSlogan = mod.siteSlogan || '';
                }
                this.editModal.version = mod.version || '1.0.0';
                this.editModal.fileVersion = mod.fileVersion || mod.version || '1.0.0';
                this.editModal.updatedAt = mod.updatedAt || '';
                this.editModal.isCore = !!mod.isCore;
                this.editModal.enabled = !!mod.enabled;
                this.editModal.hasUpdate = !!mod.hasUpdate;
                this.editModal.capabilities = mod.capabilities || {};
                this.editModal.features = mod.features || {};
                this.editModal.dbStatus = mod.dbStatus || {};
                this.editModal.fileDefaults = d;
                this.editModal.subTab = safeSub;
                this.editModal.open = true;
                if (!preserveDirty && typeof window.modulemngEditSnapshot === 'function') {
                    this.editInfoSnapshot = window.modulemngEditSnapshot(this.editModal);
                }
                try {
                    sessionStorage.setItem('modulemng_edit_key', this.editModal.key);
                    sessionStorage.setItem('modulemng_edit_subtab', this.editModal.subTab);
                } catch (e) {}
            },

            /**
             * Switch the active sub-tab inside the edit workspace.
             *
             * @param {string} tab Sub-tab identifier (`info`, `ui`, `system`)
             * @returns {void}
             */
            setEditSubTab(tab) {
                if (tab === 'system' && !this.canViewDetails) {
                    return;
                }
                this.editModal.subTab = tab;
                try {
                    sessionStorage.setItem('modulemng_edit_subtab', tab);
                } catch (e) {}
            },

            /**
             * Close the edit workspace and clear saved session keys.
             *
             * @returns {void}
             */
            closeEditModal() {
                this.editModal.open = false;
                try {
                    sessionStorage.removeItem('modulemng_edit_key');
                    sessionStorage.removeItem('modulemng_edit_subtab');
                } catch (e) {}
            }
        };
    };
</script>
