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
 * @var array<string, string>|null       $groupMatrixHashes
 * @var array<string, mixed>|null        $categoryMeta
 * @var array<string, mixed>|null        $directPermissions
 * @var int|null                         $uniqueAssignedUsers
 * @var bool|null                        $canManageRoles
 * @var bool|null                        $canViewDetails
 * @var bool|null                        $isSuperAdmin
 * @var int|null                         $currentUserId
 * @var list<array<string, mixed>>|null  $auditHistory
 * @var string|null                      $csrfHeaderName
 */
$jsonFlags     = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$alpinePayload = [
    'groups'              => array_values($groups ?? []),
    'permissionGroups'    => $permissionGroups ?? [],
    'groupMatrix'         => $groupMatrix ?? [],
    'groupMatrixHashes'   => $groupMatrixHashes ?? [],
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
        'headerName' => (string) ($csrfHeaderName ?? csrf_header()),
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
<script <?= csp_script_nonce() ?>>
    window.__ROLEMNG_PAYLOAD__ = <?= json_encode($alpinePayload, $jsonFlags) ?>;
    /**
     * Alpine.js state factory for RoleMng matrix management (`usermng/groups/index.php`).
     *
     * @returns {Record<string, any>} Alpine reactive component state
     */
    function roleMngGroupsPage() {
        const payload = window.__ROLEMNG_PAYLOAD__ || {};
        const ui = window.__ROLEMNG_UI__ || {};
        return {
            groups: payload.groups || [],
            permissionGroups: payload.permissionGroups || {},
            groupMatrix: payload.groupMatrix || {},
            groupMatrixHashes: payload.groupMatrixHashes || {},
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
            activeTab: ui.normalizeTab ? ui.normalizeTab((new URLSearchParams(window.location.search)).get('tab')) : 'matrix',
            selectedGroup: null,
            selectedPermissions: [],
            groupSearchQuery: '',
            permissionSearchQuery: '',
            directSearchQuery: '',
            directFilterMode: 'all',
            selectedCategory: Object.keys(payload.permissionGroups || {})[0] || 'usermng',
            membersModal: { open: false, loading: false, group: null, members: [], search: '' },
            membersRequestSeq: 0,
            confirmModal: { open: false, busy: false, action: '', title: '', desc: '', detail: '', confirmLabel: '', payload: null },
            sudoModal: { open: false, password: '', error: '', target: 'save_group' },
            saving: false,
            toasts: [],
            toastCounter: 0,

            /**
             * Initializes selection and browser navigation/unload listeners.
             *
             * @returns {void}
             */
            init() {
                if (this.groups.length > 0) {
                    this.applySelectGroup(this.groups[0]);
                }
                window.addEventListener('popstate', () => {
                    this.activeTab = ui.normalizeTab((new URLSearchParams(window.location.search)).get('tab'));
                });
                window.addEventListener('beforeunload', (event) => {
                    if (this.isMatrixDirty && this.canEditSelectedGroup) {
                        event.preventDefault();
                        event.returnValue = '';
                    }
                });
            },

            /**
             * Switches tab and updates `?tab=` URL query parameter.
             *
             * @param {'matrix'|'direct'|'audit'} tab Target tab key
             * @returns {void}
             */
            setActiveTab(tab) {
                this.activeTab = ui.normalizeTab(tab);
                if (typeof window !== 'undefined' && window.history && typeof window.history.replaceState === 'function') {
                    const url = new URL(window.location.href);
                    url.searchParams.set('tab', this.activeTab);
                    window.history.replaceState({}, '', url.toString());
                }
            },

            /**
             * Checks whether the actor may edit the selected group.
             *
             * @returns {boolean}
             */
            get canEditSelectedGroup() {
                return Boolean(
                    this.canManageRoles &&
                    this.selectedGroup &&
                    this.selectedGroup.can_edit !== false &&
                    (this.selectedGroup.name !== 'superadmin' || this.isSuperAdmin)
                );
            },

            /**
             * Returns mandatory recovery permission keys locked on the active group.
             *
             * @returns {Array<string>}
             */
            get lockedPermissions() {
                return (this.selectedGroup && Array.isArray(this.selectedGroup.locked_permissions))
                    ? this.selectedGroup.locked_permissions
                    : [];
            },

            /**
             * Checks whether a permission key is mandatory-locked on the selected group.
             *
             * @param {string} permName Permission key
             * @returns {boolean}
             */
            isPermissionLocked(permName) {
                return this.lockedPermissions.includes(permName);
            },

            /**
             * Checks whether the current admin holds permission scope to toggle `perm`.
             *
             * @param {Record<string, any>} perm Permission descriptor
             * @returns {boolean}
             */
            isPermissionInActorScope(perm) {
                return Boolean(this.isSuperAdmin || !perm || perm.actor_can !== false);
            },

            /**
             * Checks whether current checkboxes differ from persisted matrix.
             *
             * @returns {boolean}
             */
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

            /**
             * Opens the confirmation modal cleanly.
             *
             * @param {Record<string, any>} cfg Modal configuration payload
             * @returns {void}
             */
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

            /**
             * Synchronizes server payload updates into reactive Alpine properties.
             *
             * @param {Record<string, any>} data Server response object
             * @returns {void}
             */
            applyMutationResponseData(data) {
                ui.applyMutationPayload(this, data);
            },

            /**
             * Applies group selection and loads saved permissions.
             *
             * @param {Record<string, any>} group Role group descriptor
             * @returns {void}
             */
            applySelectGroup(group) {
                this.selectedGroup = { ...group };
                this.selectedPermissions = [...(this.groupMatrix[group.name] || [])];
            },

            /**
             * Switches group, confirming first when unsaved edits exist.
             *
             * @param {Record<string, any>} group Target role group descriptor
             * @returns {void}
             */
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

            /**
             * Resets unsaved permission edits back to persisted matrix.
             *
             * @returns {void}
             */
            resetSelectedPermissions() {
                if (this.selectedGroup) {
                    this.selectedPermissions = [...(this.groupMatrix[this.selectedGroup.name] || [])];
                }
            },

            /**
             * Filters role groups by search query.
             *
             * @returns {Array<Record<string, any>>}
             */
            get filteredGroups() {
                const q = String(this.groupSearchQuery || '').toLocaleLowerCase('tr').trim();
                return q ? this.groups.filter((g) => ui.matchesQueryFields(g, ['title', 'name', 'description'], q)) : this.groups;
            },

            /**
             * Sums total permissions across all categories.
             *
             * @returns {number}
             */
            get totalPermissionsCount() {
                return Object.values(this.permissionGroups || {}).reduce((acc, perms) => acc + (Array.isArray(perms) ? perms.length : 0), 0);
            },

            /**
             * Sums role assignment slots across all groups.
             *
             * @returns {number}
             */
            get totalRoleAssignments() {
                return (this.groups || []).reduce((acc, g) => acc + (parseInt(g.user_count, 10) || 0), 0);
            },

            /**
             * Returns permissions filtered by search query or active category.
             *
             * @returns {Array<Record<string, any>>}
             */
            get displayedPermissions() {
                const q = String(this.permissionSearchQuery || '').toLocaleLowerCase('tr').trim();
                if (!q) {
                    return this.permissionGroups[this.selectedCategory] || [];
                }
                const matches = [];
                Object.entries(this.permissionGroups || {}).forEach(([cat, perms]) => {
                    const catMatch = String(cat).toLocaleLowerCase('tr').includes(q);
                    (perms || []).forEach((p) => {
                        if (catMatch || ui.matchesQueryFields(p, ['title', 'name', 'description'], q)) {
                            matches.push(p);
                        }
                    });
                });
                return matches;
            },

            /** Resolves PrimeIcons class for group key. @param {string} name @returns {string} */
            getGroupIcon(name) {
                return ui.getGroupIcon(name);
            },

            /** Resolves PrimeIcons class for category key. @param {string} category @returns {string} */
            getCategoryIcon(category) {
                return ui.getCategoryIcon(category, this.categoryMeta);
            },

            /** Formats category label with scope suffix. @param {string} cat @returns {string} */
            formatCategoryName(cat) {
                return ui.formatCategoryName(cat, this.categoryMeta);
            },

            /** Returns badge class for audit action. @param {string} action @returns {string} */
            auditBadgeClass(action) {
                return ui.auditBadgeClass(action);
            },

            /** Formats SQL timestamp to DD.MM.YYYY. @param {string|null|undefined} rawDate @returns {string} */
            formatDateTR(rawDate) {
                return ui.formatDateTR(rawDate);
            },

            /** Formats audit diff side value. @param {Record<string, any>} diff @param {'old'|'new'} side @returns {string} */
            formatAuditDiffValue(diff, side) {
                return ui.formatAuditDiffValue(diff, side);
            },

            /** Returns toast card CSS classes. @param {'success'|'warning'|'error'|'info'} type @returns {string} */
            toastCardClass(type) {
                return ui.toastCardClass(type);
            },

            /** Returns toast icon box CSS class. @param {'success'|'warning'|'error'|'info'} type @returns {string} */
            toastIconBoxClass(type) {
                return ui.toastIconBoxClass(type);
            },

            /** Returns toast icon class name. @param {'success'|'warning'|'error'|'info'} type @returns {string} */
            toastIconName(type) {
                return ui.toastIconName(type);
            },

            /**
             * Counts selected permissions inside `perms`.
             *
             * @param {Array<Record<string, any>>} perms Category permission descriptors
             * @returns {number}
             */
            getCategorySelectedCount(perms) {
                return Array.isArray(perms) ? perms.filter((p) => this.selectedPermissions.includes(p.name)).length : 0;
            },

            /**
             * Checks whether every permission in `perms` is selected.
             *
             * @param {Array<Record<string, any>>} perms Category permission descriptors
             * @returns {boolean}
             */
            isCategoryFullySelected(perms) {
                return Array.isArray(perms) && perms.length > 0 && perms.every((p) => this.selectedPermissions.includes(p.name));
            },

            /**
             * Toggles editable in-scope permissions in a category while keeping locked keys.
             *
             * @param {Array<Record<string, any>>} perms Category permission descriptors
             * @returns {void}
             */
            toggleCategoryPermissions(perms) {
                if (!Array.isArray(perms) || !this.canEditSelectedGroup) {
                    return;
                }
                const editable = perms.filter((p) => !this.isPermissionLocked(p.name) && this.isPermissionInActorScope(p)).map((p) => p.name);
                const allEditableSelected = editable.length > 0 && editable.every((k) => this.selectedPermissions.includes(k));
                if (allEditableSelected) {
                    this.selectedPermissions = this.selectedPermissions.filter((p) => !editable.includes(p));
                } else {
                    this.selectedPermissions = Array.from(new Set([...this.selectedPermissions, ...editable]));
                }
            },

            /**
             * Selects all in-scope permissions across all categories while preserving saved out-of-scope keys.
             *
             * @returns {void}
             */
            selectAllPermissions() {
                if (!this.canEditSelectedGroup) {
                    return;
                }
                const savedOutOfScope = (this.selectedPermissions || []).filter((k) => {
                    const found = Object.values(this.permissionGroups || {}).flat().find((p) => p.name === k);
                    return found && !this.isPermissionInActorScope(found);
                });
                const inScope = [];
                Object.values(this.permissionGroups || {}).forEach((perms) => {
                    (perms || []).forEach((p) => {
                        if (this.isPermissionInActorScope(p)) {
                            inScope.push(p.name);
                        }
                    });
                });
                this.selectedPermissions = Array.from(new Set([...savedOutOfScope, ...inScope]));
            },

            /**
             * Clears editable in-scope permissions while keeping locked and saved out-of-scope keys.
             *
             * @returns {void}
             */
            clearAllPermissions() {
                if (!this.canEditSelectedGroup) {
                    return;
                }
                const preservedOutOfScope = (this.selectedPermissions || []).filter((k) => {
                    const found = Object.values(this.permissionGroups || {}).flat().find((p) => p.name === k);
                    return found && !this.isPermissionInActorScope(found);
                });
                this.selectedPermissions = Array.from(new Set([...this.lockedPermissions, ...preservedOutOfScope]));
            },

            /**
             * Adds a 4-second auto-dismissing toast notification.
             *
             * @param {'success'|'warning'|'error'|'info'} type    Toast level
             * @param {string}                             title   Toast heading
             * @param {string}                             message Toast message
             * @returns {void}
             */
            addToast(type, title, message) {
                const id = ++this.toastCounter;
                this.toasts.push({ id, type, title, message });
                setTimeout(() => this.removeToast(id), 4000);
            },

            /**
             * Removes a toast notification by ID.
             *
             * @param {number} id Toast entry identifier
             * @returns {void}
             */
            removeToast(id) {
                this.toasts = this.toasts.filter((t) => t.id !== id);
            },

            /**
             * Persists selected permissions matrix via AJAX POST with optimistic `expected_matrix_hash` protection.
             *
             * @returns {Promise<void>}
             */
            async saveGroup(inlinePwd = '') {
                if (!this.canEditSelectedGroup || !this.selectedGroup || !this.selectedGroup.name || this.saving) {
                    return;
                }
                this.saving = true;
                this.sudoModal.error = '';
                try {
                    const fd = new FormData();
                    fd.append('name', this.selectedGroup.name);
                    fd.append('expected_matrix_hash', String((this.groupMatrixHashes && this.groupMatrixHashes[this.selectedGroup.name]) || ''));
                    if (inlinePwd) {
                        fd.append('sudo_password', inlinePwd);
                    }
                    this.selectedPermissions.forEach((p) => fd.append('permissions[]', p));
                    const data = await ui.requestJson(this.csrf, this.urls, this.urls.saveGroup, { method: 'POST', body: fd });
                    if (data && data.redirected) {
                        return;
                    }
                    if (data && data.sudoRequired) {
                        this.sudoModal = this.sudoModal.open
                            ? { open: true, target: 'save_group', password: '', error: data.message || <?= json_encode(lang('App.sudo.required'), $jsonFlags) ?> }
                            : { open: true, target: 'save_group', password: '', error: '' };
                        return;
                    }
                    if (data && data.conflict) {
                        this.applyMutationResponseData(data);
                        this.selectedPermissions = [...(this.groupMatrix[this.selectedGroup.name] || [])];
                        this.addToast('warning', <?= json_encode(lang('RoleMng.toast_info_title'), $jsonFlags) ?>, data.message || <?= json_encode(lang('RoleMng.matrix_conflict_error'), $jsonFlags) ?>);
                        return;
                    }
                    if (data && data.success) {
                        this.sudoModal = { open: false, password: '', error: '', target: 'save_group' };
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

            /**
             * Filters direct-permission user records by search query and mode.
             *
             * @returns {Array<Record<string, any>>}
             */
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
                        if (q && !ui.matchesQueryFields(u, ['full_name', 'username', 'email'], q)) {
                            perms = perms.filter((p) => ui.matchesQueryFields(p, ['key', 'title'], q));
                        }
                        return perms.length > 0 ? { ...u, permissions: perms } : null;
                    })
                    .filter(Boolean);
            },

            /**
             * Filters active group members inside the modal.
             *
             * @returns {Array<Record<string, any>>}
             */
            get filteredMembers() {
                const members = Array.isArray(this.membersModal.members) ? this.membersModal.members : [];
                const q = String(this.membersModal.search || '').toLocaleLowerCase('tr').trim();
                return q ? members.filter((m) => ui.matchesQueryFields(m, ['full_name', 'username', 'email'], q)) : members;
            },

            /**
             * Opens Group Members modal and fetches live members with sequence race-condition protection.
             *
             * @param {Record<string, any>} group Selected Shield group descriptor
             * @returns {Promise<void>}
             */
            async openGroupMembersModal(group) {
                if (!group || !group.name || !this.canViewDetails) {
                    return;
                }
                const reqSeq = ++this.membersRequestSeq;
                this.membersModal = { open: true, loading: true, group: { ...group }, members: [], search: '' };
                try {
                    const data = await ui.requestJson(this.csrf, this.urls, `${this.urls.groupUsers}/${encodeURIComponent(group.name)}`);
                    if (reqSeq !== this.membersRequestSeq || (data && data.redirected)) {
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
                    if (reqSeq === this.membersRequestSeq) {
                        this.addToast('error', <?= json_encode(lang('RoleMng.toast_error_title'), $jsonFlags) ?>, <?= json_encode(lang('RoleMng.connection_error_msg'), $jsonFlags) ?>);
                    }
                } finally {
                    if (reqSeq === this.membersRequestSeq) {
                        this.membersModal.loading = false;
                    }
                }
            },

            /**
             * Prompts confirmation before removing a member from a group.
             *
             * @param {Record<string, any>} member Target member record
             * @returns {void}
             */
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

            /**
             * Prompts confirmation before revoking a direct permission.
             *
             * @param {Record<string, any>} user    Target user record
             * @param {string}              permKey Permission key
             * @returns {void}
             */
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

            /**
             * Executes confirmed group-switch discard, member removal, or direct-permission revocation with Sudo Mode support.
             *
             * @param {string} [inlinePwd=''] Optional Sudo Mode confirmation password
             * @returns {Promise<void>}
             */
            async executeConfirmAction(inlinePwd = '') {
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
                this.sudoModal.error = '';
                try {
                    const fd = ui.buildConfirmFormData(this.confirmModal.payload, inlinePwd);
                    const data = await ui.requestJson(this.csrf, this.urls, url, { method: 'POST', body: fd });
                    if (data && data.redirected) {
                        return;
                    }
                    if (data && data.sudoRequired) {
                        this.sudoModal = this.sudoModal.open
                            ? { open: true, target: 'confirm_action', password: '', error: data.message || <?= json_encode(lang('App.sudo.required'), $jsonFlags) ?> }
                            : { open: true, target: 'confirm_action', password: '', error: '' };
                        return;
                    }
                    if (data && data.success) {
                        this.sudoModal = { open: false, password: '', error: '', target: 'save_group' };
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
            },

            /**
             * Dispatches Sudo Mode password confirmation to the active matrix save or member/permission revocation.
             *
             * @returns {void}
             */
            submitSudoConfirm() {
                if (!this.sudoModal.password || !this.sudoModal.password.trim()) {
                    this.sudoModal.error = <?= json_encode(lang('App.sudo.required'), $jsonFlags) ?>;
                    return;
                }
                if (this.sudoModal.target === 'confirm_action') {
                    this.executeConfirmAction(this.sudoModal.password);
                } else {
                    this.saveGroup(this.sudoModal.password);
                }
            }
        };
    }
</script>
