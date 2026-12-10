<?php
/**
 * RoleMng — Role & Permission Matrix Alpine.js State Script (`usermng/groups/script.php`)
 * - Included By : `app/Modules/RoleMng/Views/usermng/groups/index.php`
 * - Provides    : Alpine.js reactive state and interactive handlers for `RoleMng`
 *
 * @var \CodeIgniter\View\View           $this
 * @var list<array<string, mixed>>|null  $groups
 * @var array<string, mixed>|null        $permissionGroups
 * @var array<string, list<string>>|null $groupMatrix
 * @var array<string, mixed>|null        $categoryMeta
 * @var array<string, mixed>|null        $directPermissions
 * @var int|null                         $uniqueAssignedUsers
 * @var bool|null                        $canManageRoles
 * @var bool|null                        $canViewDetails
 * @var bool|null                        $isSuperAdmin
 * @var int|null                         $currentUserId
 * @var list<array<string, mixed>>|null  $auditHistory
 */
$jsonFlags     = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$alpinePayload = [
    'groups'              => array_values($groups ?? []),
    'permissionGroups'    => $permissionGroups ?? [],
    'groupMatrix'         => $groupMatrix ?? [],
    'categoryMeta'        => $categoryMeta ?? [],
    'directPermissions'   => $directPermissions ?? ['users' => [], 'summary' => ['user_count' => 0, 'assignment_count' => 0, 'redundant_count' => 0]],
    'uniqueAssignedUsers' => (int) ($uniqueAssignedUsers ?? 0),
    'canManageRoles'      => (bool) ($canManageRoles ?? false),
    'canViewDetails'      => (bool) ($canViewDetails ?? false),
    'isSuperAdmin'        => (bool) ($isSuperAdmin ?? false),
    'currentUserId'       => (int) ($currentUserId ?? 0),
    'auditHistory'        => array_values($auditHistory ?? []),
    'csrf'                => [
        'tokenName'  => csrf_token(),
        'headerName' => config('Security')->headerName ?? 'X-CSRF-TOKEN',
        'hash'       => csrf_hash(),
    ],
    'urls' => [
        'csrf'                   => site_url('rolemng/csrf'),
        'saveGroup'              => site_url('rolemng/save'),
        'groupUsers'             => site_url('rolemng/group-users'),
        'removeGroupMember'      => site_url('rolemng/remove-group-member'),
        'revokeDirectPermission' => site_url('rolemng/revoke-direct-permission'),
        'userEditBase'           => site_url('usermng/edit'),
        'login'                  => site_url('login'),
    ],
];
?>
<script>
    window.__ROLEMNG_PAYLOAD__ = <?= json_encode($alpinePayload, $jsonFlags) ?>;
    /**
     * Alpine.js state factory for RoleMng matrix management (`usermng/groups/index.php`).
     *
     * @returns {Record<string, any>} Alpine reactive component state
     */
    function roleMngGroupsPage() {
        const payload = window.__ROLEMNG_PAYLOAD__ || {};
        /** Normalizes `?tab=` value. @param {string|null|undefined} rawTab @returns {'matrix'|'direct'|'audit'} */
        const normalizeTab = (rawTab) => (rawTab === 'direct' || rawTab === 'audit') ? rawTab : 'matrix';
        /** Checks whether any listed object property contains lowercase Turkish search `q`. @param {Record<string, any>} item @param {Array<string>} fields @param {string} q @returns {boolean} */
        const matchesQueryFields = (item, fields, q) => fields.some((k) => item[k] && String(item[k]).toLocaleLowerCase('tr').includes(q));
        return {
            groups: payload.groups || [],
            permissionGroups: payload.permissionGroups || {},
            groupMatrix: payload.groupMatrix || {},
            categoryMeta: payload.categoryMeta || {},
            directPermissions: payload.directPermissions || { users: [], summary: { user_count: 0, assignment_count: 0, redundant_count: 0 } },
            uniqueAssignedUsers: Number(payload.uniqueAssignedUsers || 0),
            canManageRoles: Boolean(payload.canManageRoles),
            canViewDetails: Boolean(payload.canViewDetails),
            isSuperAdmin: Boolean(payload.isSuperAdmin),
            currentUserId: Number(payload.currentUserId || 0),
            auditHistory: Array.isArray(payload.auditHistory) ? payload.auditHistory : [],
            csrf: payload.csrf || { headerName: 'X-CSRF-TOKEN', hash: '' },
            urls: payload.urls || {},
            activeTab: normalizeTab((new URLSearchParams(window.location.search)).get('tab')),
            selectedGroup: null,
            selectedPermissions: [],
            groupSearchQuery: '',
            permissionSearchQuery: '',
            directSearchQuery: '',
            directFilterMode: 'all',
            selectedCategory: Object.keys(payload.permissionGroups || {})[0] || 'usermng',
            membersModal: { open: false, loading: false, group: null, members: [], search: '' },
            confirmModal: { open: false, busy: false, action: '', title: '', desc: '', detail: '', confirmLabel: '', payload: null },
            saving: false,
            toasts: [],
            toastCounter: 0,

            /** Initializes selection and browser listeners. @returns {void} */
            init() {
                if (this.groups.length > 0) {
                    this.applySelectGroup(this.groups[0]);
                }
                window.addEventListener('popstate', () => {
                    this.activeTab = normalizeTab((new URLSearchParams(window.location.search)).get('tab'));
                });
                window.addEventListener('beforeunload', (event) => {
                    if (this.isMatrixDirty && this.canEditSelectedGroup) {
                        event.preventDefault();
                        event.returnValue = '';
                    }
                });
            },

            /** Switches tab and updates `?tab=` URL parameter. @param {'matrix'|'direct'|'audit'} tab @returns {void} */
            setActiveTab(tab) {
                this.activeTab = normalizeTab(tab);
                if (typeof window !== 'undefined' && window.history && typeof window.history.replaceState === 'function') {
                    const url = new URL(window.location.href);
                    url.searchParams.set('tab', this.activeTab);
                    window.history.replaceState({}, '', url.toString());
                }
            },

            /** Checks whether the actor may edit the selected group. @returns {boolean} */
            get canEditSelectedGroup() {
                return Boolean(
                    this.canManageRoles &&
                    this.selectedGroup &&
                    this.selectedGroup.can_edit !== false &&
                    (this.selectedGroup.name !== 'superadmin' || this.isSuperAdmin)
                );
            },

            /** Returns mandatory recovery permission keys locked on the active group. @returns {Array<string>} */
            get lockedPermissions() {
                return (this.selectedGroup && Array.isArray(this.selectedGroup.locked_permissions))
                    ? this.selectedGroup.locked_permissions
                    : [];
            },

            /** Checks whether a permission key is mandatory-locked on the selected group. @param {string} permName @returns {boolean} */
            isPermissionLocked(permName) {
                return this.lockedPermissions.includes(permName);
            },

            /** Checks whether current checkboxes differ from persisted matrix. @returns {boolean} */
            get isMatrixDirty() {
                if (!this.selectedGroup || !this.selectedGroup.name) {
                    return false;
                }
                const saved = Array.from(new Set((this.groupMatrix[this.selectedGroup.name] || []).map(String))).sort();
                const current = Array.from(new Set((this.selectedPermissions || []).map(String))).sort();
                if (saved.length !== current.length) {
                    return true;
                }
                return current.some((val, idx) => val !== saved[idx]);
            },

            /** Opens the confirmation modal cleanly. @param {Record<string, any>} cfg @returns {void} */
            openConfirmModal(cfg) {
                this.confirmModal = {
                    open: true,
                    busy: false,
                    action: cfg.action || '',
                    title: cfg.title || '',
                    desc: cfg.desc || '',
                    detail: cfg.detail || '',
                    confirmLabel: cfg.confirmLabel || '',
                    payload: cfg.payload || null
                };
            },

            /** Synchronizes server payload updates into reactive Alpine properties. @param {Record<string, any>} data @returns {void} */
            applyMutationResponseData(data) {
                if (Array.isArray(data.groups)) {
                    this.groups = data.groups;
                    if (this.selectedGroup) {
                        const updatedSel = data.groups.find((g) => g.name === this.selectedGroup.name);
                        if (updatedSel) {
                            this.selectedGroup = { ...updatedSel };
                        }
                    }
                }
                if (typeof data.uniqueAssignedUsers === 'number') {
                    this.uniqueAssignedUsers = data.uniqueAssignedUsers;
                }
                if (Array.isArray(data.members)) {
                    this.membersModal.members = data.members;
                }
                if (data.directPermissions) {
                    this.directPermissions = data.directPermissions;
                }
                if (Array.isArray(data.auditHistory)) {
                    this.auditHistory = data.auditHistory;
                }
            },

            /** Applies group selection and loads saved permissions. @param {Record<string, any>} group @returns {void} */
            applySelectGroup(group) {
                this.selectedGroup = { ...group };
                this.selectedPermissions = [...(this.groupMatrix[group.name] || [])];
            },

            /** Switches group, confirming first when unsaved edits exist. @param {Record<string, any>} group @returns {void} */
            selectGroup(group) {
                if (!group || (this.selectedGroup && this.selectedGroup.name === group.name)) {
                    return;
                }
                if (this.isMatrixDirty && this.canEditSelectedGroup) {
                    this.openConfirmModal({
                        action: 'discard_switch',
                        title: <?= json_encode(lang('RoleMng.unsaved_switch_title'), $jsonFlags) ?>,
                        desc: <?= json_encode(lang('RoleMng.unsaved_switch_desc'), $jsonFlags) ?>,
                        detail: `@${this.selectedGroup.name} → @${group.name}`,
                        confirmLabel: <?= json_encode(lang('RoleMng.discard_and_switch_btn'), $jsonFlags) ?>,
                        payload: { group: { ...group } }
                    });
                    return;
                }
                this.applySelectGroup(group);
            },

            /** Resets unsaved permission edits back to persisted matrix. @returns {void} */
            resetSelectedPermissions() {
                if (this.selectedGroup) {
                    this.selectedPermissions = [...(this.groupMatrix[this.selectedGroup.name] || [])];
                }
            },

            /** Filters role groups by search query. @returns {Array<Record<string, any>>} */
            get filteredGroups() {
                const q = String(this.groupSearchQuery || '').toLocaleLowerCase('tr').trim();
                return q ? this.groups.filter((g) => matchesQueryFields(g, ['title', 'name', 'description'], q)) : this.groups;
            },

            /** Sums total permissions across all categories. @returns {number} */
            get totalPermissionsCount() {
                return Object.values(this.permissionGroups || {}).reduce((acc, perms) => acc + (Array.isArray(perms) ? perms.length : 0), 0);
            },

            /** Sums role assignment slots across all groups. @returns {number} */
            get totalRoleAssignments() {
                return (this.groups || []).reduce((acc, g) => acc + (parseInt(g.user_count, 10) || 0), 0);
            },

            /** Returns permissions filtered by search query or active category. @returns {Array<Record<string, any>>} */
            get displayedPermissions() {
                const q = String(this.permissionSearchQuery || '').toLocaleLowerCase('tr').trim();
                if (!q) {
                    return this.permissionGroups[this.selectedCategory] || [];
                }
                const matches = [];
                Object.entries(this.permissionGroups || {}).forEach(([cat, perms]) => {
                    const catMatch = String(cat).toLocaleLowerCase('tr').includes(q);
                    (perms || []).forEach((p) => {
                        if (catMatch || matchesQueryFields(p, ['title', 'name', 'description'], q)) {
                            matches.push(p);
                        }
                    });
                });
                return matches;
            },

            /** Resolves PrimeIcon class for a Shield group key. @param {string} name @returns {string} */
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

            /** Resolves PrimeIcon class for a permission category key. @param {string} category @returns {string} */
            getCategoryIcon(category) {
                if (this.categoryMeta && this.categoryMeta[category] && this.categoryMeta[category].icon) {
                    return this.categoryMeta[category].icon;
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

            /** Formats a category label with uppercase module prefix. @param {string} cat @returns {string} */
            formatCategoryName(cat) {
                if (!cat) {
                    return '';
                }
                if (this.categoryMeta && this.categoryMeta[cat] && this.categoryMeta[cat].label) {
                    return `${this.categoryMeta[cat].label} (${String(cat).toUpperCase()})`;
                }
                return String(cat).toUpperCase();
            },

            /** Returns TailwindAdmin badge class for an audit action. @param {string} action @returns {string} */
            auditBadgeClass(action) {
                const map = { create: 'badge-success', update: 'badge-warning', delete: 'badge-error', purge: 'badge-error', restore: 'badge-primary' };
                return map[action] || 'badge-neutral';
            },

            /** Formats audit timestamp as `DD.MM.YYYY`. @param {string|null|undefined} rawDate @returns {string} */
            formatDateTR(rawDate) {
                const str = String(rawDate || '').trim();
                const m = str.match(/^(\d{4})-(\d{2})-(\d{2})/);
                return m ? `${m[3]}.${m[2]}.${m[1]}` : (str || '-');
            },

            /** Formats one side of an audit diff object. @param {Record<string, any>} diff @param {'old'|'new'} side @returns {string} */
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

            /** Counts selected permissions inside `perms`. @param {Array<Record<string, any>>} perms @returns {number} */
            getCategorySelectedCount(perms) {
                return Array.isArray(perms) ? perms.filter((p) => this.selectedPermissions.includes(p.name)).length : 0;
            },

            /** Checks whether every permission in `perms` is selected. @param {Array<Record<string, any>>} perms @returns {boolean} */
            isCategoryFullySelected(perms) {
                return Array.isArray(perms) && perms.length > 0 && perms.every((p) => this.selectedPermissions.includes(p.name));
            },

            /** Toggles editable permissions in a category while keeping locked keys. @param {Array<Record<string, any>>} perms @returns {void} */
            toggleCategoryPermissions(perms) {
                if (!Array.isArray(perms) || !this.canEditSelectedGroup) {
                    return;
                }
                const editableKeys = perms.filter((p) => !this.isPermissionLocked(p.name)).map((p) => p.name);
                if (this.isCategoryFullySelected(perms)) {
                    this.selectedPermissions = this.selectedPermissions.filter((p) => !editableKeys.includes(p));
                } else {
                    this.selectedPermissions = Array.from(new Set([...this.selectedPermissions, ...perms.map((p) => p.name)]));
                }
            },

            /** Selects all permissions across all categories. @returns {void} */
            selectAllPermissions() {
                if (!this.canEditSelectedGroup) {
                    return;
                }
                const all = [];
                Object.values(this.permissionGroups || {}).forEach((perms) => {
                    (perms || []).forEach((p) => all.push(p.name));
                });
                this.selectedPermissions = Array.from(new Set(all));
            },

            /** Clears editable permissions while keeping locked keys. @returns {void} */
            clearAllPermissions() {
                if (this.canEditSelectedGroup) {
                    this.selectedPermissions = [...this.lockedPermissions];
                }
            },

            /** Adds a 4-second auto-dismissing toast notification. @param {'success'|'error'|'info'} type @param {string} title @param {string} message @returns {void} */
            addToast(type, title, message) {
                const id = ++this.toastCounter;
                this.toasts.push({ id, type, title, message });
                setTimeout(() => this.removeToast(id), 4000);
            },

            /** Removes toast by ID. @param {number} id @returns {void} */
            removeToast(id) {
                this.toasts = this.toasts.filter((t) => t.id !== id);
            },

            /** Syncs CSRF hash across state, meta tag, and hidden DOM inputs. @param {string} headerName @param {string} hash @returns {void} */
            syncCsrfHash(headerName, hash) {
                if (!hash) {
                    return;
                }
                this.csrf.headerName = headerName || this.csrf.headerName || 'X-CSRF-TOKEN';
                this.csrf.hash = String(hash);
                const meta = document.querySelector(`meta[name="${this.csrf.headerName}"]`);
                if (meta) {
                    meta.setAttribute('content', String(hash));
                }
                if (typeof window.__syncCsrfTokenDom === 'function') {
                    window.__syncCsrfTokenDom(String(hash));
                }
            },

            /**
             * Executes CSRF-aware AJAX fetch with strict `csrf_rejected` single retry and `401`/redirect handling.
             * @param {string} url
             * @param {{ method?: string, body?: FormData|null }} options
             * @returns {Promise<Record<string, any>>}
             */
            async requestJson(url, { method = 'GET', body = null } = {}) {
                const headerName = (this.csrf && this.csrf.headerName) || 'X-CSRF-TOKEN';
                const buildHeaders = () => {
                    const hdrs = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
                    if (method !== 'GET') {
                        const meta = document.querySelector(`meta[name="${headerName}"]`);
                        const tokenHash = (meta && meta.getAttribute('content')) || (this.csrf && this.csrf.hash) || '';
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
                    window.location.href = (data && data.redirect) || this.urls.login || '/login';
                    return { success: false, redirected: true };
                }

                if (res.status === 403 && method !== 'GET' && data && data.error_code === 'csrf_rejected' && this.urls.csrf) {
                    const csrfRes = await fetch(this.urls.csrf, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                    const csrfData = await csrfRes.json().catch(() => ({}));
                    if (csrfData && csrfData.hash) {
                        this.syncCsrfHash(csrfData.headerName || headerName, csrfData.hash);
                        res = await fetch(url, { method, headers: buildHeaders(), body });
                        data = await res.json().catch(() => ({}));
                    }
                }

                const rotated = res.headers && (res.headers.get(headerName) || res.headers.get('x-csrf-token'));
                if (rotated) {
                    this.syncCsrfHash(headerName, rotated);
                }

                return data;
            },

            /** Persists selected permissions matrix via AJAX POST. @returns {Promise<void>} */
            async saveGroup() {
                if (!this.canEditSelectedGroup || !this.selectedGroup || !this.selectedGroup.name || this.saving) {
                    return;
                }
                this.saving = true;
                try {
                    const fd = new FormData();
                    fd.append('name', this.selectedGroup.name);
                    this.selectedPermissions.forEach((p) => fd.append('permissions[]', p));
                    const data = await this.requestJson(this.urls.saveGroup, { method: 'POST', body: fd });
                    if (data && data.redirected) {
                        return;
                    }
                    if (data && data.success) {
                        const synced = Array.isArray(data.savedPermissions) ? [...data.savedPermissions] : [...this.selectedPermissions];
                        this.selectedPermissions = synced;
                        this.groupMatrix[this.selectedGroup.name] = [...synced];
                        this.applyMutationResponseData(data);
                        this.addToast('success', <?= json_encode(lang('RoleMng.toast_success_title'), $jsonFlags) ?>, data.message || <?= json_encode(lang('RoleMng.group_saved_success'), $jsonFlags) ?>);
                    } else {
                        this.addToast('error', <?= json_encode(lang('RoleMng.toast_error_title'), $jsonFlags) ?>, (data && data.message) || <?= json_encode(lang('RoleMng.group_save_error'), $jsonFlags) ?>);
                    }
                } catch (e) {
                    this.addToast('error', <?= json_encode(lang('RoleMng.toast_error_title'), $jsonFlags) ?>, <?= json_encode(lang('RoleMng.connection_error_msg'), $jsonFlags) ?>);
                } finally {
                    this.saving = false;
                }
            },

            /** Filters direct-permission user records by search query and mode. @returns {Array<Record<string, any>>} */
            get filteredDirectUsers() {
                const list = (this.directPermissions && Array.isArray(this.directPermissions.users)) ? this.directPermissions.users : [];
                const q = String(this.directSearchQuery || '').toLocaleLowerCase('tr').trim();
                const mode = this.directFilterMode || 'all';
                return list
                    .map((u) => {
                        let perms = Array.isArray(u.permissions) ? u.permissions : [];
                        if (mode === 'extra') {
                            perms = perms.filter((p) => !p.redundant);
                        } else if (mode === 'redundant') {
                            perms = perms.filter((p) => Boolean(p.redundant));
                        }
                        if (q && !matchesQueryFields(u, ['full_name', 'username', 'email'], q)) {
                            perms = perms.filter((p) => matchesQueryFields(p, ['key', 'title'], q));
                        }
                        return perms.length > 0 ? { ...u, permissions: perms } : null;
                    })
                    .filter(Boolean);
            },

            /** Filters active group members inside the modal. @returns {Array<Record<string, any>>} */
            get filteredMembers() {
                const members = Array.isArray(this.membersModal.members) ? this.membersModal.members : [];
                const q = String(this.membersModal.search || '').toLocaleLowerCase('tr').trim();
                return q ? members.filter((m) => matchesQueryFields(m, ['full_name', 'username', 'email'], q)) : members;
            },

            /** Opens Group Members modal and fetches live members. @param {Record<string, any>} group @returns {Promise<void>} */
            async openGroupMembersModal(group) {
                if (!group || !group.name || !this.canViewDetails) {
                    return;
                }
                this.membersModal = { open: true, loading: true, group: { ...group }, members: [], search: '' };
                try {
                    const data = await this.requestJson(`${this.urls.groupUsers}/${encodeURIComponent(group.name)}`);
                    if (data && data.redirected) {
                        return;
                    }
                    if (data && data.success) {
                        this.membersModal.members = Array.isArray(data.members) ? data.members : [];
                        if (data.group) {
                            this.membersModal.group = data.group;
                        }
                    } else {
                        this.addToast('error', <?= json_encode(lang('RoleMng.toast_error_title'), $jsonFlags) ?>, (data && data.message) || <?= json_encode(lang('RoleMng.connection_error_msg'), $jsonFlags) ?>);
                    }
                } catch (e) {
                    this.addToast('error', <?= json_encode(lang('RoleMng.toast_error_title'), $jsonFlags) ?>, <?= json_encode(lang('RoleMng.connection_error_msg'), $jsonFlags) ?>);
                } finally {
                    this.membersModal.loading = false;
                }
            },

            /** Prompts confirmation before removing a member from a group. @param {Record<string, any>} member @returns {void} */
            requestRemoveGroupMember(member) {
                if (!member || !this.membersModal.group) {
                    return;
                }
                this.openConfirmModal({
                    action: 'remove_member',
                    title: <?= json_encode(lang('RoleMng.remove_member_confirm_title'), $jsonFlags) ?>,
                    desc: <?= json_encode(lang('RoleMng.remove_member_confirm_desc'), $jsonFlags) ?>,
                    detail: `@${member.username} ← @${this.membersModal.group.name}`,
                    payload: { user_id: member.id, group: this.membersModal.group.name }
                });
            },

            /** Prompts confirmation before revoking a direct permission. @param {Record<string, any>} user @param {string} permKey @returns {void} */
            requestRevokeDirectPermission(user, permKey) {
                if (!user || !permKey) {
                    return;
                }
                this.openConfirmModal({
                    action: 'revoke_perm',
                    title: <?= json_encode(lang('RoleMng.revoke_perm_confirm_title'), $jsonFlags) ?>,
                    desc: <?= json_encode(lang('RoleMng.revoke_perm_confirm_desc'), $jsonFlags) ?>,
                    detail: `@${user.username} ← ${permKey}`,
                    payload: { user_id: user.id, permission: permKey }
                });
            },

            /** Executes confirmed group-switch discard, member removal, or direct-permission revocation. @returns {Promise<void>} */
            async executeConfirmAction() {
                const action = this.confirmModal.action;
                if (action === 'discard_switch') {
                    const targetGroup = this.confirmModal.payload && this.confirmModal.payload.group;
                    this.confirmModal.open = false;
                    if (targetGroup) {
                        this.applySelectGroup(targetGroup);
                    }
                    return;
                }
                if (this.confirmModal.busy) {
                    return;
                }
                const url = action === 'remove_member' ? this.urls.removeGroupMember : this.urls.revokeDirectPermission;
                if (!url) {
                    return;
                }
                this.confirmModal.busy = true;
                try {
                    const fd = new FormData();
                    Object.entries(this.confirmModal.payload || {}).forEach(([k, v]) => fd.append(k, String(v)));
                    const data = await this.requestJson(url, { method: 'POST', body: fd });
                    if (data && data.redirected) {
                        return;
                    }
                    if (data && data.success) {
                        this.applyMutationResponseData(data);
                        this.confirmModal.open = false;
                        this.addToast('success', <?= json_encode(lang('RoleMng.toast_success_title'), $jsonFlags) ?>, data.message || '');
                    } else {
                        this.addToast('error', <?= json_encode(lang('RoleMng.toast_error_title'), $jsonFlags) ?>, (data && data.message) || <?= json_encode(lang('RoleMng.connection_error_msg'), $jsonFlags) ?>);
                    }
                } catch (e) {
                    this.addToast('error', <?= json_encode(lang('RoleMng.toast_error_title'), $jsonFlags) ?>, <?= json_encode(lang('RoleMng.connection_error_msg'), $jsonFlags) ?>);
                } finally {
                    this.confirmModal.busy = false;
                }
            }
        };
    }
</script>
