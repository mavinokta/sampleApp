<?php
/**
 * UserMng — User Edit View Alpine.js State Script (`usermng/edit/script.php`)
 * - Included By : `Modules\UserMng\Views\usermng\edit\index`
 * - Provides    : `userEditState` Alpine.js state factory (tab switcher, city
 *                 loader `GET /usermng/states/(:segment)`, avatar upload, and Shield matrix state).
 *
 * @var \CodeIgniter\View\View $this
 * @var string|null              $activeTab
 */
$secConfig      = config('Security');
$editCsrfHeader = (string) ($secConfig->headerName ?? 'X-CSRF-TOKEN');
$editCsrfHash   = (string) csrf_hash();
$bEditJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('userEditState', () => ({
        activeTab: <?= json_encode($activeTab ?? '', $bEditJsonFlags) ?> || (new URLSearchParams(window.location.search)).get('tab') || 'profile',
        activeCategory: 'admin',
        groupSearchQuery: '',
        permissionSearchQuery: '',
        isActive: true,
        userGroups: [],
        userPermissions: [],
        savedGroups: [],
        savedPermissions: [],
        allGroups: {},
        shieldAllGroups: {},
        permissionGroups: {},
        shieldMatrix: {},
        categoryMeta: {},
        citiesLoading: false,
        profileSubmitting: false,
        notesSubmitting: false,
        securitySubmitting: false,
        permissionsSubmitting: false,
        imageUploading: false,
        avatarPreviewUrl: '',
        avatarFileName: '',
        ajaxSuccess: '',
        ajaxError: '',
        csrfHeaderName: <?= json_encode($editCsrfHeader, $bEditJsonFlags) ?>,
        csrfHash: <?= json_encode($editCsrfHash, $bEditJsonFlags) ?>,
        newPassword: '',
        confirmPassword: '',
        showCurrentPassword: false,
        showNewPassword: false,
        showConfirmPassword: false,
        passwordCopied: false,

        /**
         * Generates a random 16-character password meeting Shield complexity rules.
         * @returns {void}
         */
        generatePassword() {
            const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
            const lower = 'abcdefghijkmnopqrstuvwxyz';
            const digits = '23456789';
            const symbols = '!@#$%&*?+-=';
            const all = upper + lower + digits + symbols;
            const randInt = (max) => {
                if (window.crypto && window.crypto.getRandomValues) {
                    const buf = new Uint32Array(1);
                    window.crypto.getRandomValues(buf);
                    return buf[0] % max;
                }
                return Math.floor(Math.random() * max);
            };
            const pick = (pool) => pool[randInt(pool.length)];
            const chars = [pick(upper), pick(upper), pick(lower), pick(lower), pick(digits), pick(digits), pick(symbols), pick(symbols)];
            while (chars.length < 16) {
                chars.push(pick(all));
            }
            for (let i = chars.length - 1; i > 0; i--) {
                const j = randInt(i + 1);
                [chars[i], chars[j]] = [chars[j], chars[i]];
            }
            this.newPassword = chars.join('');
            this.confirmPassword = this.newPassword;
            this.showNewPassword = true;
            this.showConfirmPassword = true;
            this.passwordCopied = false;
        },

        /**
         * Copies the generated or typed password to the user's clipboard.
         * @returns {void}
         */
        copyPassword() {
            if (!this.newPassword || !navigator.clipboard || !navigator.clipboard.writeText) {
                return;
            }
            navigator.clipboard.writeText(this.newPassword).then(() => {
                this.passwordCopied = true;
                setTimeout(() => { this.passwordCopied = false; }, 2000);
            }).catch(() => {});
        },

        /**
         * Switches the active edit tab and synchronizes the URL `?tab=` parameter cleanly.
         * @param {string} tabKey Target tab identifier
         * @returns {void}
         */
        switchTab(tabKey) {
            this.activeTab = tabKey;
            if (window.history && window.history.replaceState) {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tabKey);
                if (tabKey !== 'permissions') {
                    url.searchParams.delete('cat');
                }
                window.history.replaceState(null, '', url.pathname + url.search + url.hash);
            }
        },

        /**
         * Prevents duplicate submission and password confirmation mismatch on the security tab form.
         * @param {SubmitEvent} event Form submit event
         * @returns {void}
         */
        handleSecurityFormSubmit(event) {
            if (this.securitySubmitting || this.newPassword !== this.confirmPassword) {
                if (event && typeof event.preventDefault === 'function') {
                    event.preventDefault();
                }
                return;
            }
            this.securitySubmitting = true;
        },

        /**
         * Sends a CSRF-protected multipart POST request, handling 401/auth redirects
         * and retrying once on CSRF 403 (never RBAC JSON 403).
         * @param {string}   url      Target endpoint URL
         * @param {FormData} formData Multipart payload body
         * @returns {Promise<Record<string, any>>} Parsed JSON payload
         */
        async postFormWithCsrf(url, formData) {
            const headerName = this.csrfHeaderName || 'X-CSRF-TOKEN';
            const syncDomToken = (token, targetHeader = headerName) => {
                if (!token) {
                    return;
                }
                this.csrfHash = token;
                this.csrfHeaderName = targetHeader;
                const targetMeta = document.querySelector(`meta[name="${targetHeader}"]`);
                if (targetMeta) {
                    targetMeta.setAttribute('content', token);
                }
                if (typeof window.__syncCsrfTokenDom === 'function') {
                    window.__syncCsrfTokenDom(token);
                }
            };
            const isAuthRedirect = (r) => r.status === 401 || (r.redirected && /\/(login|auth\/a\/)/i.test(r.url || ''));
            const meta = document.querySelector(`meta[name="${headerName}"]`);
            const activeHash = (meta && meta.getAttribute('content')) || this.csrfHash;
            const headers = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
            if (activeHash) {
                headers[headerName] = activeHash;
            }
            let res = await fetch(url, { method: 'POST', headers, body: formData });
            if (isAuthRedirect(res)) {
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
                if (isAuthRedirect(csrfRes)) {
                    window.location.assign(csrfRes.url || '<?= esc(site_url('/login'), 'js') ?>');
                    return {};
                }
                const csrfJson = await csrfRes.json().catch(() => ({}));
                if (csrfJson && csrfJson.success && csrfJson.hash) {
                    const nextHeader = csrfJson.headerName || headerName;
                    syncDomToken(csrfJson.hash, nextHeader);
                    headers[nextHeader] = csrfJson.hash;
                    res = await fetch(url, { method: 'POST', headers, body: formData });
                    if (isAuthRedirect(res)) {
                        window.location.assign(res.url || '<?= esc(site_url('/login'), 'js') ?>');
                        return {};
                    }
                }
            }
            const rotated = res.headers && (res.headers.get(headerName) || res.headers.get('x-csrf-token'));
            if (rotated) {
                syncDomToken(rotated, headerName);
            }
            return res.json().catch(() => ({}));
        },

        /**
         * Validates size (2MB max), previews, and immediately uploads the chosen avatar via AJAX.
         * @param {Event}  event     File input change event
         * @param {string} uploadUrl Endpoint URL for `updateProfileImage`
         * @returns {Promise<void>}
         */
        async handleAvatarPreview(event, uploadUrl = '') {
            const inputEl = event && event.target ? event.target : null;
            const file = inputEl && inputEl.files ? inputEl.files[0] : null;
            this.ajaxError = '';
            this.ajaxSuccess = '';
            if (!file) {
                return;
            }
            if (file.size > 2 * 1024 * 1024) {
                this.ajaxError = <?= json_encode(lang('UserMng.image_size_exceeded'), $bEditJsonFlags) ?>;
                if (inputEl) {
                    inputEl.value = '';
                }
                return;
            }
            const prevPreview = this.avatarPreviewUrl;
            const restorePreview = () => {
                if (this.avatarPreviewUrl && this.avatarPreviewUrl.startsWith('blob:') && window.URL && window.URL.revokeObjectURL) {
                    window.URL.revokeObjectURL(this.avatarPreviewUrl);
                }
                this.avatarPreviewUrl = prevPreview;
                this.avatarFileName = '';
            };
            this.avatarFileName = file.name || '';
            if (window.URL && window.URL.createObjectURL) {
                if (prevPreview && prevPreview.startsWith('blob:') && window.URL && window.URL.revokeObjectURL) {
                    window.URL.revokeObjectURL(prevPreview);
                }
                this.avatarPreviewUrl = window.URL.createObjectURL(file);
            }
            if (!uploadUrl || this.imageUploading) {
                return;
            }
            this.imageUploading = true;
            try {
                const fd = new FormData();
                fd.append('image', file);
                const data = await this.postFormWithCsrf(uploadUrl, fd);
                if (data && data.success) {
                    if (data.thumbPath || data.imagePath) {
                        if (this.avatarPreviewUrl && this.avatarPreviewUrl.startsWith('blob:') && window.URL && window.URL.revokeObjectURL) {
                            window.URL.revokeObjectURL(this.avatarPreviewUrl);
                        }
                        this.avatarPreviewUrl = data.thumbPath || data.imagePath;
                    }
                    if (data.updated_at) {
                        document.querySelectorAll('input[name="expectedUpdatedAt"]').forEach((el) => { el.value = data.updated_at; });
                    }
                    this.ajaxSuccess = data.message || <?= json_encode(lang('UserMng.image_updated_success'), $bEditJsonFlags) ?>;
                } else {
                    restorePreview();
                    this.ajaxError = (data && data.message) || <?= json_encode(lang('UserMng.ajax_error'), $bEditJsonFlags) ?>;
                }
            } catch (_) {
                restorePreview();
                this.ajaxError = <?= json_encode(lang('UserMng.ajax_error'), $bEditJsonFlags) ?>;
            } finally {
                this.imageUploading = false;
                if (inputEl) {
                    inputEl.value = '';
                }
            }
        },

        /**
         * Checks whether role group or direct permission selections differ from the saved baseline.
         * @returns {boolean}
         */
        get isPermissionsDirty() {
            const norm = (arr) => JSON.stringify([...new Set(arr || [])].sort());
            return norm(this.userGroups) !== norm(this.savedGroups) || norm(this.userPermissions) !== norm(this.savedPermissions);
        },

        /**
         * Resolves the TailwindAdmin badge utility class for a Shield group key.
         * @param {string} gKey Shield group slug
         * @returns {string}
         */
        getGroupBadgeClass(gKey) {
            const map = { superadmin: 'badge-error', admin: 'badge-primary', developer: 'badge-secondary', beta: 'badge-warning', user: 'badge-neutral' };
            return map[String(gKey || 'user').toLowerCase().trim()] || 'badge-info';
        },

        /**
         * Resolves the translated title for a Shield group key.
         * @param {string} gKey Shield group slug
         * @returns {string}
         */
        getGroupTitle(gKey) {
            const allInfo = this.allGroups && this.allGroups[gKey];
            const info = this.shieldAllGroups && this.shieldAllGroups[gKey];
            return (allInfo && allInfo.title) || (info && info.title) || gKey;
        },

        /**
         * Reverts pending group and direct permission edits back to the saved baseline.
         * @returns {void}
         */
        resetPermissions() {
            this.userGroups = [...this.savedGroups];
            this.userPermissions = [...this.savedPermissions];
        },

        /**
         * Reloads the city select for the chosen country from `GET /usermng/states/(:segment)`.
         * @param {string} countryCode ISO2 country code
         * @returns {Promise<void>}
         */
        async loadCitiesForCountry(countryCode) {
            const select = this.$refs.profileCitySelect;
            if (!select) {
                return;
            }
            const placeholder = <?= json_encode(lang('UserMng.select'), $bEditJsonFlags) ?>;
            const fillOptions = (states) => {
                select.replaceChildren();
                const empty = document.createElement('option');
                empty.value = '';
                empty.textContent = placeholder;
                select.appendChild(empty);
                states.forEach((st) => {
                    const opt = document.createElement('option');
                    opt.value = st.id;
                    opt.textContent = st.name || st.text || '';
                    select.appendChild(opt);
                });
                select.value = '';
            };
            if (!countryCode) {
                fillOptions([]);
                return;
            }
            this.citiesLoading = true;
            try {
                const res = await fetch('<?= esc(site_url('usermng/states'), 'js') ?>/' + encodeURIComponent(countryCode), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json().catch(() => ({}));
                fillOptions(data && data.success && Array.isArray(data.states) ? data.states : []);
            } catch (_) {
                // Keep existing city list on transient failure
            } finally {
                this.citiesLoading = false;
            }
        },

        /**
         * Hydrates initial Alpine reactive state from `data-payload` and registers window listeners.
         * @returns {void}
         */
        init() {
            try {
                const payload = JSON.parse(this.$el.dataset.payload || '{}');
                this.isActive = Boolean(payload.userActive);
                this.userGroups = Array.isArray(payload.userGroups) ? payload.userGroups : [];
                this.userPermissions = Array.isArray(payload.userPermissions) ? payload.userPermissions : [];
                this.savedGroups = [...this.userGroups];
                this.savedPermissions = [...this.userPermissions];
                this.allGroups = payload.allGroups || payload.shieldAllGroups || {};
                this.shieldAllGroups = payload.shieldAllGroups || {};
                this.permissionGroups = payload.permissionGroups || {};
                this.shieldMatrix = payload.shieldMatrix || {};
                this.categoryMeta = payload.categoryMeta || {};
                const urlCat = (new URLSearchParams(window.location.search)).get('cat') || '';
                const catKeys = Object.keys(this.permissionGroups);
                if (urlCat === 'direct' || urlCat === '__direct__') {
                    this.activeCategory = '__direct__';
                } else if (urlCat && this.permissionGroups[urlCat]) {
                    this.activeCategory = urlCat;
                } else if (catKeys.length > 0 && !this.permissionGroups[this.activeCategory]) {
                    this.activeCategory = catKeys[0];
                } else if (catKeys.length === 0) {
                    this.activeCategory = '__direct__';
                }
            } catch (_) {
                // Ignore malformed payload
            }
            window.addEventListener('beforeunload', (e) => {
                if (this.isPermissionsDirty && !this.permissionsSubmitting) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
            window.addEventListener('popstate', () => {
                const params = new URLSearchParams(window.location.search);
                this.activeTab = params.get('tab') || 'profile';
                const popCat = params.get('cat') || '';
                if (popCat === 'direct' || popCat === '__direct__') {
                    this.activeCategory = '__direct__';
                } else if (popCat && this.permissionGroups[popCat]) {
                    this.activeCategory = popCat;
                }
            });
        },

        /**
         * Toggles membership of a Shield role group key.
         * @param {string} gKey Role group key
         * @returns {void}
         */
        toggleGroup(gKey) {
            const idx = this.userGroups.indexOf(gKey);
            if (idx >= 0) {
                this.userGroups.splice(idx, 1);
            } else {
                this.userGroups.push(gKey);
            }
        },

        /**
         * Checks whether a permission key is inherited from any selected role group.
         * @param {string} permName Permission key
         * @returns {boolean}
         */
        isInherited(permName) {
            return this.getInheritedGroups(permName).length > 0;
        },

        /**
         * Returns the list of group titles that grant the given permission.
         * @param {string} permName Permission key
         * @returns {string[]}
         */
        getInheritedGroups(permName) {
            const groups = [];
            for (const gKey of this.userGroups) {
                const gInfo = (this.allGroups && this.allGroups[gKey]) || (this.shieldAllGroups && this.shieldAllGroups[gKey]) || {};
                const matrixPerms = this.shieldMatrix[gKey] || [];
                for (const rule of matrixPerms) {
                    if (rule === permName || rule === '*') {
                        groups.push(gInfo.title || gKey);
                        break;
                    }
                    if (typeof rule === 'string' && rule.endsWith('.*')) {
                        const prefix = rule.slice(0, -2);
                        if (permName === prefix || permName.startsWith(prefix + '.')) {
                            groups.push(gInfo.title || gKey);
                            break;
                        }
                    }
                }
            }
            return groups;
        },

        /**
         * Checks whether a permission is active either directly or via group inheritance.
         * @param {string} permName Permission key
         * @returns {boolean}
         */
        isPermActive(permName) {
            return this.userPermissions.includes(permName) || this.isInherited(permName);
        },

        /**
         * Toggles a direct user permission when not already inherited from a group.
         * @param {string} permName Permission key
         * @returns {void}
         */
        togglePerm(permName) {
            if (this.isInherited(permName)) {
                return;
            }
            const idx = this.userPermissions.indexOf(permName);
            if (idx >= 0) {
                this.userPermissions.splice(idx, 1);
            } else {
                this.userPermissions.push(permName);
            }
        },

        /**
         * Counts active permissions in a specific category.
         * @param {string} catKey Permission category key
         * @returns {number}
         */
        getCategoryActiveCount(catKey) {
            return (this.permissionGroups[catKey] || []).filter(p => this.isPermActive(p.name)).length;
        },

        /**
         * Counts direct user permissions belonging to a specific category.
         * @param {string} catKey Permission category key
         * @returns {number}
         */
        getCategoryDirectCount(catKey) {
            return (this.permissionGroups[catKey] || []).filter(p => this.userPermissions.includes(p.name)).length;
        },

        /**
         * Returns total active permissions across all categories.
         * @returns {number}
         */
        get totalActiveCount() {
            let count = 0;
            for (const catKey in this.permissionGroups) {
                count += this.getCategoryActiveCount(catKey);
            }
            return count;
        },

        /**
         * Returns flat list of all permission keys across all categories.
         * @returns {string[]}
         */
        get allPermissionNames() {
            const names = [];
            for (const catKey in this.permissionGroups) {
                (this.permissionGroups[catKey] || []).forEach(p => {
                    if (p && p.name) {
                        names.push(p.name);
                    }
                });
            }
            return names;
        },

        /**
         * Returns total number of defined permissions.
         * @returns {number}
         */
        get totalPermissionsCount() {
            return this.allPermissionNames.length;
        },

        /**
         * Counts how many permissions a role group grants via the matrix.
         * @param {string} groupKey Role group key
         * @returns {number}
         */
        getGroupPermissionCount(groupKey) {
            const rules = this.shieldMatrix[groupKey] || [];
            if (!Array.isArray(rules) || rules.length === 0) {
                return 0;
            }
            if (rules.includes('*')) {
                return this.totalPermissionsCount;
            }
            const matched = new Set();
            this.allPermissionNames.forEach(pName => {
                for (const rule of rules) {
                    if (rule === pName || rule === '*') {
                        matched.add(pName);
                        break;
                    }
                    if (typeof rule === 'string' && rule.endsWith('.*')) {
                        const prefix = rule.slice(0, -2);
                        if (pName === prefix || pName.startsWith(prefix + '.')) {
                            matched.add(pName);
                            break;
                        }
                    }
                }
            });
            return matched.size;
        },

        /**
         * Filters Shield role groups by `groupSearchQuery` using Turkish locale rules.
         * @returns {Array<{key: string, title: string, description: string}>}
         */
        get filteredShieldGroups() {
            const q = String(this.groupSearchQuery || '').toLocaleLowerCase('tr').trim();
            const entries = Object.entries(this.shieldAllGroups || {}).map(([key, info]) => ({
                key,
                title: (info && info.title) || key,
                description: (info && info.description) || ''
            }));
            if (!q) {
                return entries;
            }
            return entries.filter(g =>
                String(g.title).toLocaleLowerCase('tr').includes(q) ||
                String(g.key).toLocaleLowerCase('tr').includes(q) ||
                String(g.description).toLocaleLowerCase('tr').includes(q)
            );
        },

        /**
         * Builds the list of permission objects assigned directly to this user across all categories.
         * @returns {Array<Object>}
         */
        get directPermissionsList() {
            const directSet = new Set(this.userPermissions || []);
            const items = [];
            const seen = new Set();
            for (const [catKey, perms] of Object.entries(this.permissionGroups || {})) {
                (perms || []).forEach(p => {
                    if (p && p.name && directSet.has(p.name) && !seen.has(p.name)) {
                        seen.add(p.name);
                        items.push({ ...p, _category: catKey });
                    }
                });
            }
            (this.userPermissions || []).forEach(pName => {
                if (pName && !seen.has(pName)) {
                    seen.add(pName);
                    items.push({ name: pName, title: pName, description: '', _category: String(pName).split('.')[0] || 'custom' });
                }
            });
            return items;
        },

        /**
         * Filters displayed permissions by `permissionSearchQuery` or `activeCategory`.
         * @returns {Array<Object>}
         */
        get displayedPermissions() {
            const q = String(this.permissionSearchQuery || '').toLocaleLowerCase('tr').trim();
            if (!q) {
                if (this.activeCategory === '__direct__') {
                    return this.directPermissionsList;
                }
                return this.permissionGroups[this.activeCategory] || [];
            }
            const matches = [];
            for (const [cat, perms] of Object.entries(this.permissionGroups || {})) {
                (perms || []).forEach(p => {
                    if (
                        (p.title && String(p.title).toLocaleLowerCase('tr').includes(q)) ||
                        (p.name && String(p.name).toLocaleLowerCase('tr').includes(q)) ||
                        (p.description && String(p.description).toLocaleLowerCase('tr').includes(q)) ||
                        String(cat).toLocaleLowerCase('tr').includes(q)
                    ) {
                        matches.push(p);
                    }
                });
            }
            return matches;
        },

        /**
         * Checks whether all permissions in the given category are currently active.
         * @param {string} catKey Permission category key
         * @returns {boolean}
         */
        isCategoryFullySelected(catKey) {
            const perms = this.permissionGroups[catKey] || [];
            return perms.length > 0 && perms.every(p => this.isPermActive(p.name));
        },

        /**
         * Toggles all non-inherited permissions within a category.
         * @param {string} catKey Permission category key
         * @returns {void}
         */
        toggleAllCategoryPerms(catKey) {
            const toggleable = (this.permissionGroups[catKey] || []).filter(p => !this.isInherited(p.name));
            if (toggleable.length === 0) {
                return;
            }
            const allToggleableActive = toggleable.every(p => this.userPermissions.includes(p.name));
            toggleable.forEach(p => {
                const idx = this.userPermissions.indexOf(p.name);
                if (allToggleableActive) {
                    if (idx >= 0) {
                        this.userPermissions.splice(idx, 1);
                    }
                } else if (idx < 0) {
                    this.userPermissions.push(p.name);
                }
            });
        },

        /**
         * Selects all non-inherited direct permissions across all categories.
         * @returns {void}
         */
        selectAllDirectPermissions() {
            this.allPermissionNames.forEach(pName => {
                if (!this.isInherited(pName) && !this.userPermissions.includes(pName)) {
                    this.userPermissions.push(pName);
                }
            });
        },

        /**
         * Clears all directly assigned user permissions.
         * @returns {void}
         */
        clearAllDirectPermissions() {
            this.userPermissions = [];
        },

        /**
         * Resolves the PrimeIcon class for a Shield group key.
         * @param {string} gKey Role group key
         * @returns {string}
         */
        getGroupIcon(gKey) {
            const key = String(gKey || '').toLocaleLowerCase('tr');
            const rules = [
                ['admin', 'pi pi-shield'], ['editor', 'pi pi-code'], ['write', 'pi pi-code'],
                ['developer', 'pi pi-code'], ['manager', 'pi pi-briefcase'], ['user', 'pi pi-user'], ['member', 'pi pi-user']
            ];
            const found = rules.find(([needle]) => key.includes(needle));
            return found ? found[1] : 'pi pi-users';
        },

        /**
         * Resolves the PrimeIcon class for a permission category key.
         * @param {string} catKey Permission category key
         * @returns {string}
         */
        getCategoryIcon(catKey) {
            if (this.categoryMeta?.[catKey]?.icon) {
                return this.categoryMeta[catKey].icon;
            }
            const key = String(catKey || '').toLocaleLowerCase('tr');
            const rules = [['admin', 'pi pi-shield'], ['user', 'pi pi-users'], ['menu', 'pi pi-bars'], ['setting', 'pi pi-sliders-h']];
            const found = rules.find(([needle]) => key.includes(needle));
            return found ? found[1] : 'pi pi-cog';
        },

        /**
         * Formats a permission category header with its uppercase key code.
         * @param {string} catKey Permission category key
         * @returns {string}
         */
        formatCategoryName(catKey) {
            if (!catKey) {
                return '';
            }
            const lbl = this.categoryMeta?.[catKey]?.label;
            return lbl ? `${lbl} (${String(catKey).toUpperCase()})` : String(catKey).toUpperCase();
        }
    }));
});
</script>
