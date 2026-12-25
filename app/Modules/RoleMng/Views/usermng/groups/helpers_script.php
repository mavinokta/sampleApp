<?php
/**
 * RoleMng — Stateless UI & HTTP Helpers (`usermng/groups/helpers_script.php`)
 *
 * - Included By : `app/Modules/RoleMng/Views/usermng/groups/index.php`
 * - Consumed By : `app/Modules/RoleMng/Views/usermng/groups/script.php` (`roleMngGroupsPage()`)
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<script <?= csp_script_nonce() ?>>
    /**
     * Stateless helper namespace shared by the RoleMng Alpine.js view.
     *
     * @type {Record<string, any>}
     */
    window.__ROLEMNG_UI__ = {
        /**
         * Normalizes the active URL `?tab=` parameter.
         *
         * @param {string|null|undefined} rawTab Raw query value
         * @returns {'matrix'|'direct'|'audit'}
         */
        normalizeTab(rawTab) {
            return (rawTab === 'direct' || rawTab === 'audit') ? rawTab : 'matrix';
        },

        /**
         * Checks whether any listed object property contains lowercase Turkish query `q`.
         *
         * @param {Record<string, any>} item   Candidate row
         * @param {Array<string>}       fields Property names to match
         * @param {string}              q      Lowercased search term
         * @returns {boolean}
         */
        matchesQueryFields(item, fields, q) {
            return fields.some((k) => item[k] && String(item[k]).toLocaleLowerCase('tr').includes(q));
        },

        /**
         * Resolves PrimeIcons class for a Shield group key.
         *
         * @param {string} name Shield group key
         * @returns {string}
         */
        getGroupIcon(name) {
            const key = String(name || '').toLocaleLowerCase('tr');
            if (key.includes('admin')) {
                return 'pi pi-shield';
            }
            if (key.includes('editor') || key.includes('write') || key.includes('developer')) {
                return 'pi pi-code';
            }
            if (key.includes('manager')) {
                return 'pi pi-briefcase';
            }
            if (key.includes('user') || key.includes('member')) {
                return 'pi pi-user';
            }
            return 'pi pi-users';
        },

        /**
         * Resolves PrimeIcons class for a permission category key.
         *
         * @param {string}              category     Permission category prefix
         * @param {Record<string, any>} categoryMeta Server-resolved category metadata
         * @returns {string}
         */
        getCategoryIcon(category, categoryMeta) {
            if (categoryMeta && categoryMeta[category] && categoryMeta[category].icon) {
                return categoryMeta[category].icon;
            }
            const key = String(category || '').toLocaleLowerCase('tr');
            if (key.includes('admin')) {
                return 'pi pi-shield';
            }
            if (key.includes('user')) {
                return 'pi pi-users';
            }
            if (key.includes('menu')) {
                return 'pi pi-bars';
            }
            return key.includes('setting') ? 'pi pi-sliders-h' : 'pi pi-cog';
        },

        /**
         * Formats a permission category label with its uppercase module prefix.
         *
         * @param {string}              cat          Permission category prefix
         * @param {Record<string, any>} categoryMeta Server-resolved category metadata
         * @returns {string}
         */
        formatCategoryName(cat, categoryMeta) {
            if (!cat) {
                return '';
            }
            if (categoryMeta && categoryMeta[cat] && categoryMeta[cat].label) {
                return `${categoryMeta[cat].label} (${String(cat).toUpperCase()})`;
            }
            return String(cat).toUpperCase();
        },

        /**
         * Returns TailwindAdmin badge class for an audit action.
         *
         * @param {string} action Audit log action key
         * @returns {string}
         */
        auditBadgeClass(action) {
            const map = { create: 'badge-success', update: 'badge-warning', delete: 'badge-error', purge: 'badge-error', restore: 'badge-primary' };
            return map[action] || 'badge-neutral';
        },

        /**
         * Formats an ISO/SQL timestamp as `DD.MM.YYYY`.
         *
         * @param {string|null|undefined} rawDate Raw timestamp value
         * @returns {string}
         */
        formatDateTR(rawDate) {
            const str = String(rawDate || '').trim();
            const m = str.match(/^(\d{4})-(\d{2})-(\d{2})/);
            return m ? `${m[3]}.${m[2]}.${m[1]}` : (str || '-');
        },

        /**
         * Formats one side of an audit diff object.
         *
         * @param {Record<string, any>} diff Diff object
         * @param {'old'|'new'}         side Target side
         * @returns {string}
         */
        formatAuditDiffValue(diff, side) {
            if (!diff || typeof diff !== 'object') {
                return '-';
            }
            const pre = side === 'old' ? diff.oldFormatted : diff.newFormatted;
            if (pre !== undefined && pre !== null && String(pre) !== '') {
                return String(pre);
            }
            const val = diff[side];
            return (val === null || val === undefined || val === '') ? '-' : String(val);
        },

        /**
         * Returns TailwindAdmin card classes for a toast type matching `useToast.js`.
         *
         * @param {'success'|'warning'|'error'|'info'} type Toast semantic level
         * @returns {string}
         */
        toastCardClass(type) {
            const borderMap = { success: 'border-success/30', warning: 'border-warning/30', error: 'border-error/30' };
            const border = borderMap[type] || 'border-primary/30';
            return `${border} bg-white/95 dark:bg-dark/95 text-ld pointer-events-auto p-4 rounded-md border shadow-xl backdrop-blur-md flex items-start gap-3 transition-all`;
        },

        /**
         * Returns TailwindAdmin icon box class for a toast type matching `useToast.js`.
         *
         * @param {'success'|'warning'|'error'|'info'} type Toast semantic level
         * @returns {string}
         */
        toastIconBoxClass(type) {
            const boxMap = { success: 'section-icon-box-success', warning: 'section-icon-box-warning', error: 'section-icon-box-error' };
            return boxMap[type] || 'section-icon-box';
        },

        /**
         * Returns PrimeIcons class for a toast type matching `useToast.js`.
         *
         * @param {'success'|'warning'|'error'|'info'} type Toast semantic level
         * @returns {string}
         */
        toastIconName(type) {
            const iconMap = { success: 'pi pi-check-circle text-base', warning: 'pi pi-exclamation-triangle text-base', error: 'pi pi-exclamation-circle text-base' };
            return iconMap[type] || 'pi pi-info-circle text-base';
        },

        /**
         * Synchronizes rotated CSRF hash into Alpine state, meta tag, and hidden DOM inputs.
         *
         * @param {Record<string, any>} csrfState  Alpine CSRF state object
         * @param {string}              headerName CSRF header name
         * @param {string}              hash       Fresh CSRF hash
         * @returns {void}
         */
        syncCsrfHash(csrfState, headerName, hash) {
            if (!hash) {
                return;
            }
            csrfState.headerName = headerName || csrfState.headerName || 'X-CSRF-TOKEN';
            csrfState.hash = String(hash);
            const meta = document.querySelector(`meta[name="${csrfState.headerName}"]`);
            if (meta) {
                meta.setAttribute('content', String(hash));
            }
            if (typeof window.__syncCsrfTokenDom === 'function') {
                window.__syncCsrfTokenDom(String(hash));
            }
        },

        /**
         * Executes CSRF-aware AJAX fetch with single 403 CSRF-token retry (never replaying RBAC/business 403s) and `401`/redirect handling.
         *
         * @param {Record<string, any>}                              csrfState CSRF state object
         * @param {Record<string, string>}                           urls      Endpoint dictionary
         * @param {string}                                           url       Target URL
         * @param {{ method?: string, body?: FormData|null }}        [options={}] Fetch options
         * @returns {Promise<Record<string, any>>}
         */
        async requestJson(csrfState, urls, url, { method = 'GET', body = null } = {}) {
            const headerName = (csrfState && csrfState.headerName) || 'X-CSRF-TOKEN';
            const buildHeaders = () => {
                const hdrs = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
                if (method !== 'GET') {
                    const meta = document.querySelector(`meta[name="${headerName}"]`);
                    const tokenHash = (meta && meta.getAttribute('content')) || (csrfState && csrfState.hash) || '';
                    if (tokenHash) {
                        hdrs[headerName] = tokenHash;
                    }
                }
                return hdrs;
            };

            let res = await fetch(url, { method, headers: buildHeaders(), body });
            if (res.redirected && /\/(login|auth\/a\/)/.test(res.url || '')) {
                window.location.href = res.url;
                return { success: false, redirected: true };
            }

            let data = await res.json().catch(() => ({}));
            if (res.status === 401) {
                window.location.href = (data && data.redirect) || urls.login || '/login';
                return { success: false, redirected: true };
            }

            const isAppDenial403 = Boolean(data && (data.error_code === 'FORBIDDEN' || data.success === false || data.status === 'error' || data.conflict));
            if (res.status === 403 && method !== 'GET' && !isAppDenial403 && urls.csrf) {
                const prevHash = (csrfState && csrfState.hash) || '';
                const csrfRes = await fetch(urls.csrf, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                if (csrfRes.ok && !csrfRes.redirected) {
                    const csrfData = await csrfRes.json().catch(() => ({}));
                    if (csrfData && csrfData.hash && String(csrfData.hash) !== prevHash) {
                        this.syncCsrfHash(csrfState, csrfData.headerName || headerName, csrfData.hash);
                        res = await fetch(url, { method, headers: buildHeaders(), body });
                        data = await res.json().catch(() => ({}));
                    }
                }
            }

            const rotated = res.headers && (res.headers.get(headerName) || res.headers.get('x-csrf-token'));
            if (rotated) {
                this.syncCsrfHash(csrfState, headerName, rotated);
            }

            if (res.status === 428 && data && typeof data === 'object') {
                data.sudoRequired = true;
            }

            return data;
        },

        /**
         * Builds a `FormData` payload for member/permission mutations with optional Sudo password.
         *
         * @param {Record<string, any>|null} payload   Key-value form parameters
         * @param {string}                   [inlinePwd=''] Optional Sudo Mode password
         * @returns {FormData}
         */
        buildConfirmFormData(payload, inlinePwd = '') {
            const fd = new FormData();
            Object.entries(payload || {}).forEach(([k, v]) => fd.append(k, String(v)));
            if (inlinePwd) {
                fd.append('sudo_password', inlinePwd);
            }
            return fd;
        },

        /**
         * Synchronizes RoleMng server mutation fields into reactive Alpine component state.
         *
         * @param {Record<string, any>} ctx  Alpine component instance
         * @param {Record<string, any>} data Parsed server response
         * @returns {void}
         */
        applyMutationPayload(ctx, data) {
            if (Array.isArray(data.groups)) {
                ctx.groups = data.groups;
                if (ctx.selectedGroup) {
                    const updatedSel = data.groups.find((g) => g.name === ctx.selectedGroup.name);
                    if (updatedSel) {
                        ctx.selectedGroup = { ...updatedSel };
                    }
                }
            }
            if (data.groupMatrix && typeof data.groupMatrix === 'object') {
                ctx.groupMatrix = data.groupMatrix;
            }
            if (data.groupMatrixHashes && typeof data.groupMatrixHashes === 'object') {
                ctx.groupMatrixHashes = data.groupMatrixHashes;
            }
            if (typeof data.uniqueAssignedUsers === 'number') {
                ctx.uniqueAssignedUsers = data.uniqueAssignedUsers;
            }
            if (Array.isArray(data.members)) {
                ctx.membersModal.members = data.members;
            }
            if (data.directPermissions) {
                ctx.directPermissions = data.directPermissions;
            }
            if (Array.isArray(data.auditHistory)) {
                ctx.auditHistory = data.auditHistory;
            }
        }
    };
</script>
