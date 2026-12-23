<?php
/**
 * MenuMng — HTML + Alpine.js Engine Script (`usermng/menu/script.php`)
 *
 * - Included By : `app/Modules/MenuMng/Views/usermng/menu/index.php`
 * - Provides    : Alpine.js reactive state, hardened `requestJson()`, dirty guards, and handlers.
 *
 * @var \CodeIgniter\View\View           $this
 * @var bool|null                        $canAction
 * @var bool|null                        $canViewDetails
 * @var list<array<string, mixed>>|null  $menuTree
 * @var list<array<string, mixed>>|null  $headers
 * @var list<array<string, mixed>>|null  $languages
 * @var list<array<string, mixed>>|null  $allPermissions
 * @var list<array<string, mixed>>|null  $availableIcons
 * @var array<string, mixed>|null        $controllerRoutesMap
 * @var list<array<string, mixed>>|null  $auditLogs
 */
$jsonFlags     = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$alpinePayload = [
    'canAction'           => ! empty($canAction),
    'canViewDetails'      => ! empty($canViewDetails) || ! empty($canAction),
    'menuTree'            => $menuTree ?? [],
    'headers'             => $headers ?? [],
    'languages'           => $languages ?? [],
    'availablePermissions' => $allPermissions ?? [],
    'availableIcons'      => $availableIcons ?? [],
    'controllerRoutesMap' => $controllerRoutesMap ?? [],
    'auditLogs'           => $auditLogs ?? [],
    'csrfName'            => csrf_token(),
    'csrfHash'            => csrf_hash(),
    'csrfHeader'          => csrf_header(),
    'urls'                => [
        'csrf'    => site_url('/menumng/csrf'),
        'save'    => site_url('/menumng/save'),
        'update'  => site_url('/menumng/update/'),
        'active'  => site_url('/menumng/active/'),
        'delete'  => site_url('/menumng/delete/'),
        'reorder' => site_url('/menumng/reorder'),
        'login'   => site_url('/login'),
    ],
    'labels' => [
        'orderPrefix'   => lang('MenuMng.order_prefix'),
        'orderFirst'    => lang('MenuMng.order_first'),
        'orderLast'     => lang('MenuMng.order_last'),
        'newHeader'      => lang('MenuMng.new_main_header'),
        'editFormTitle'  => lang('MenuMng.form_edit'),
        'newItem'        => lang('MenuMng.new_menu_item'),
        'subItem'        => lang('MenuMng.sub_item'),
        'titleRequired'  => lang('MenuMng.title_required'),
        'created'        => lang('MenuMng.created_success'),
        'updated'        => lang('MenuMng.updated_success'),
        'readonlyReason' => lang('MenuMng.readonly_reason'),
        'saveError'     => lang('MenuMng.save_error'),
        'connError'     => lang('MenuMng.server_conn_error'),
        'statusUpdated' => lang('MenuMng.status_updated_msg'),
        'statusFailed'  => lang('MenuMng.status_update_failed'),
        'deleted'       => lang('MenuMng.deleted_msg'),
        'deleteFailed'  => lang('MenuMng.delete_failed'),
        'deleteError'   => lang('MenuMng.delete_error'),
        'reorderSaved'  => lang('MenuMng.reorder_saved_msg'),
        'reorderFailed' => lang('MenuMng.reorder_failed'),
        'reorderError'  => lang('MenuMng.reorder_conn_error'),
        'toastSuccess'  => lang('MenuMng.toast_success_title'),
        'toastDeleted'  => lang('MenuMng.toast_deleted_title'),
        'toastStatus'   => lang('MenuMng.toast_status_title'),
        'toastError'    => lang('MenuMng.toast_error_title'),
        'actCreate'     => lang('MenuMng.audit_action_create'),
        'actUpdate'     => lang('MenuMng.audit_action_update'),
        'actStatus'     => lang('MenuMng.audit_action_status_change'),
        'actDelete'     => lang('MenuMng.audit_action_delete'),
    ],
    'iconCategories' => [
        ['key' => 'all', 'label' => lang('MenuMng.icon_cat_all')],
        ['key' => 'navigation', 'label' => lang('MenuMng.icon_cat_navigation')],
        ['key' => 'users_security', 'label' => lang('MenuMng.icon_cat_users_security')],
        ['key' => 'commerce_data', 'label' => lang('MenuMng.icon_cat_commerce_data')],
        ['key' => 'actions_comm', 'label' => lang('MenuMng.icon_cat_actions_comm')],
    ],
    'colorPalette' => [
        ['key' => 'brand', 'dotCls' => 'bg-primary', 'label' => lang('MenuMng.color_brand')],
        ['key' => 'sky', 'dotCls' => 'bg-info', 'label' => lang('MenuMng.color_sky')],
        ['key' => 'emerald', 'dotCls' => 'bg-success', 'label' => lang('MenuMng.color_emerald')],
        ['key' => 'violet', 'dotCls' => 'bg-secondary', 'label' => lang('MenuMng.color_violet')],
        ['key' => 'amber', 'dotCls' => 'bg-warning', 'label' => lang('MenuMng.color_amber')],
        ['key' => 'rose', 'dotCls' => 'bg-error', 'label' => lang('MenuMng.color_rose')],
    ],
];
?>
<script <?= csp_script_nonce() ?>>
    window.__MENUMNG_PAYLOAD__ = <?= json_encode($alpinePayload, $jsonFlags) ?>;

    /**
     * Initializes the Alpine.js reactive state for sidebar menu hierarchy and audit history.
     *
     * @returns {Record<string, any>} Alpine component state object
     */
    function buildMenuMngAlpineState() {
        const P = window.__MENUMNG_PAYLOAD__ || {};
        const L = P.labels || {};
        const H = () => window.__MENUMNG_HELPERS__ || {};
        const FH = () => window.__MENUMNG_FORM_HELPERS__ || {};
        const blankForm = H().createBlankForm
            ? H().createBlankForm((P.menuTree || []).length + 1)
            : { id: null, updated_at: null, is_header: 0, header_type: 'direct', parent_id: '', title: '', title_lang: {}, route_path: '', icon: 'pi pi-shield', icon_color: '', default_color: 'brand', permission_name: '', sort_order: (P.menuTree || []).length + 1, is_active: 1 };
        const initialSnap = H().serializeForm ? H().serializeForm(blankForm) : '';
        const normalizeTab = (rawTab) => (rawTab === 'audit' && Boolean(P.canViewDetails)) ? 'audit' : 'tree';

        return {
            canAction: Boolean(P.canAction),
            canViewDetails: Boolean(P.canViewDetails),
            menuTree: P.menuTree || [],
            headers: P.headers || [],
            languages: P.languages || [],
            availablePermissions: P.availablePermissions || [],
            availableIcons: P.availableIcons || [],
            controllerRoutesMap: P.controllerRoutesMap || {},
            auditLogs: P.auditLogs || [],
            iconCategories: P.iconCategories || [],
            colorPalette: P.colorPalette || [],
            activeTab: normalizeTab(new URLSearchParams(window.location.search).get('tab')),
            selectedController: '',
            selectedRoute: '',
            lastAutoTitle: '',
            showTitleLangs: false,
            treeSearchQuery: '',
            collapsedGroups: {},
            draggedHeaderIndex: null,
            dragOverHeaderIndex: null,
            draggedSubItemInfo: null,
            dragOverSubItemInfo: null,
            activeForm: blankForm,
            savedFormSnapshot: initialSnap,
            iconModalOpen: false,
            iconSearchQuery: '',
            selectedIconCategory: 'all',
            unsavedModalOpen: false,
            unsavedDetail: '',
            pendingDiscardCallback: null,
            feedbackMsg: '',
            feedbackType: 'success',
            saving: false,
            savingReorder: false,
            isDeleting: false,
            togglingIds: {},
            deleteModalOpen: false,
            deleteTargetId: null,
            deleteTargetTitle: '',
            toasts: [],
            toastCounter: 0,
            csrfName: P.csrfName || 'csrf_test_name',
            csrfHash: P.csrfHash || '',
            csrfHeader: P.csrfHeader || 'X-CSRF-TOKEN',
            urls: P.urls || {},

            /** Checks whether the editor form contains unsaved changes. @returns {boolean} */
            get isEditorDirty() {
                return this.canAction && H().serializeForm(this.activeForm) !== this.savedFormSnapshot;
            },
            /** Checks whether a tree search filter is currently active. @returns {boolean} */
            get isSearchingTree() {
                return String(this.treeSearchQuery || '').trim() !== '';
            },
            /** Checks whether controller route map metadata is loaded. @returns {boolean} */
            get hasRouteMap() {
                return Object.keys(this.controllerRoutesMap || {}).length > 0;
            },
            /** Counts non-empty localized title entries for the edited item. @returns {number} */
            get filledLangCount() {
                const map = this.activeForm.title_lang || {};
                return (this.languages || []).filter((l) => map[l.code] && String(map[l.code]).trim() !== '').length;
            },
            /** Computes sort order dropdown options for the active form level. @returns {Array<{ value: number, label: string }>} */
            get sortOrderOptions() { return H().buildSortOrderOptions(this.activeForm, this.menuTree, L); },
            /** Resolves parent header metadata for submenu live preview. @returns {Record<string, any>|null} */
            get parentHeaderPreview() {
                if (Number(this.activeForm.is_header) === 1 || !this.activeForm.parent_id || Number(this.activeForm.parent_id) <= 0) {
                    return null;
                }
                const grp = (this.menuTree || []).find((g) => Number(g.header.id) === Number(this.activeForm.parent_id));
                if (!grp || !grp.header) {
                    return null;
                }
                return { title: grp.header.title || '', icon: grp.header.icon || 'pi pi-folder', color: this.normalizeColorKey(grp.header.color, 'brand') };
            },
            /** Checks if edited form is a sub-item under a header. @returns {boolean} */
            get isSubMenuForm() {
                return Boolean(this.parentHeaderPreview);
            },
            /** Resolves automatic fallback palette color. @returns {string} */
            get defaultColorKey() {
                return this.parentHeaderPreview ? this.parentHeaderPreview.color : this.normalizeColorKey(this.activeForm.default_color, 'brand');
            },
            /** Resolves effective preview palette color. @returns {string} */
            get effectiveColorKey() {
                return this.normalizeColorKey(this.activeForm.icon_color, '') || this.defaultColorKey;
            },
            /** Collects normalized route strings from `controllerRoutesMap`. @returns {Set<string>} */
            get allKnownRoutesSet() {
                return H().collectKnownRoutes(this.controllerRoutesMap);
            },
            /** Checks whether all group headers are collapsed. @returns {boolean} */
            get areAllCollapsed() {
                const groupHeaders = this.menuTree.filter((g) => g.header.is_header == 1 && !g.header.route_path);
                return groupHeaders.length > 0 && groupHeaders.every((g) => Boolean(this.collapsedGroups[g.header.id]));
            },
            /** Checks whether at least one group is visible in tree. @returns {boolean} */
            get hasVisibleMenuGroups() {
                return (this.menuTree || []).some((g) => this.isGroupVisible(g));
            },
            /** Returns normalized route paths assigned in the menu tree. @returns {Set<string>} */
            get usedMenuPaths() {
                return H().collectUsedPaths(this.menuTree);
            },
            /** Returns route entries for selected controller. @returns {Array<Record<string, any>>} */
            get availableRoutes() {
                return this.selectedController ? (this.controllerRoutesMap[this.selectedController] || []) : [];
            },
            /** Returns icons filtered by active Level-2 category tab and search query. @returns {Array<Record<string, any>>} */
            get filteredIcons() {
                return H().filterIcons(this.availableIcons, this.selectedIconCategory, this.iconSearchQuery);
            },
            /** Initializes history popstate, dirty snapshot, and beforeunload listeners. @returns {void} */
            init() {
                this.savedFormSnapshot = H().serializeForm(this.activeForm);
                window.addEventListener('popstate', () => {
                    this.activeTab = normalizeTab(new URLSearchParams(window.location.search).get('tab'));
                });
                window.addEventListener('beforeunload', (event) => {
                    if (this.isEditorDirty) {
                        event.preventDefault();
                        event.returnValue = '';
                    }
                });
            },
            /** Returns localized editor header title avoiding nested ternaries. @returns {string} */
            editorCardTitle() {
                if (this.activeForm && this.activeForm.id) {
                    return L.editFormTitle || 'Edit';
                }
                return Number(this.activeForm && this.activeForm.is_header) === 1 ? (L.newHeader || 'New Header') : (L.newItem || 'New Item');
            },
            /** Returns read-only notice tooltip when `canAction` is false. @returns {string} */
            readonlyReasonTooltip() {
                return this.canAction ? '' : (L.readonlyReason || '');
            },
            /** Returns alert class for floating toast type avoiding nested ternaries. @param {string} type @returns {string} */
            toastAlertClass(type) {
                const map = { success: 'alert-success', error: 'alert-error' };
                return map[type] || 'alert-info';
            },
            /** Returns PrimeIcon class for floating toast type avoiding nested ternaries. @param {string} type @returns {string} */
            toastIconClass(type) {
                const map = { success: 'pi pi-check-circle', error: 'pi pi-exclamation-triangle' };
                return map[type] || 'pi pi-info-circle';
            },
            /** Switches Level-1 tab and updates URL `?tab=` parameter cleanly. @param {'tree'|'audit'} tab @returns {void} */
            setActiveTab(tab) {
                this.activeTab = normalizeTab(tab);
                if (window.history && typeof window.history.replaceState === 'function') {
                    const url = new URL(window.location.href);
                    url.searchParams.set('tab', this.activeTab);
                    window.history.replaceState({}, '', url.toString());
                }
            },
            /** Adds a 4-second floating toast message. @param {'success'|'error'|'info'} type @param {string} title @param {string} message @returns {void} */
            addToast(type, title, message) {
                const id = ++this.toastCounter;
                this.toasts.push({ id, type, title, message });
                setTimeout(() => this.removeToast(id), 4000);
            },
            /** Removes a floating toast by ID. @param {number} id @returns {void} */
            removeToast(id) {
                this.toasts = this.toasts.filter((item) => item.id !== id);
            },
            /** Shows inline feedback alert message. @param {string} msg @param {'success'|'error'} [type='success'] @returns {void} */
            showFeedback(msg, type = 'success') {
                this.feedbackMsg = msg;
                this.feedbackType = type;
                if (type === 'success') {
                    this.addToast('success', L.toastSuccess || 'Success', msg);
                }
            },
            /** Updates primary title into active locale slot. @returns {void} */
            onPrimaryTitleInput() { FH().syncPrimaryTitle(this.activeForm); },
            /** Updates primary title when editing active locale entry. @param {string} code @returns {void} */
            onLangTitleInput(code) { FH().syncLangTitle(this.activeForm, code); },
            /** Switches form between root header and sub-link levels. @param {0|1} level @returns {void} */
            setItemLevel(level) {
                this.activeForm.is_header = level;
                if (level === 1) {
                    this.activeForm.parent_id = '';
                }
            },
            /** Switches root header behavior mode. @param {'group'|'direct'} key @returns {void} */
            selectHeaderBehavior(key) {
                this.activeForm.header_type = key;
                if (key === 'group') {
                    this.activeForm.route_path = '';
                    this.selectedController = '';
                    this.selectedRoute = '';
                }
            },
            /** Updates preview default color and sort order on parent header change. @returns {void} */
            onParentHeaderChange() { FH().syncParentChange(this.activeForm, this.menuTree); },
            /** Normalizes raw color key into canonical palette token. @param {string} raw @param {string} [fallback=''] @returns {string} */
            normalizeColorKey(raw, fallback = '') { return H().normalizeColorKey(raw, fallback); },
            /** Returns palette classes for preview and tree containers. @param {string} color @returns {Record<string, string>} */
            colorTokens(color) { return H().colorTokens(color); },
            /** Returns swatch dot class. @param {string} color @returns {string} */
            getColorDotClass(color) { return this.colorTokens(color).dot; },
            /** Returns tree icon container class. @param {string} color @returns {string} */
            getTreeIconBoxClasses(color) { return this.colorTokens(color).box; },
            /** Returns preview main item classes. @param {string} color @param {boolean} active @returns {string} */
            getPreviewMainBtnClasses(color, active) { return active ? this.colorTokens(color).mainActive : 'bg-white dark:bg-dark text-link dark:text-darklink border border-ld'; },
            /** Returns preview main icon classes. @param {string} color @param {boolean} active @returns {string} */
            getPreviewMainIconClasses(color, active) { return active ? 'text-white' : this.colorTokens(color).text; },
            /** Returns preview submenu classes. @param {string} color @param {boolean} active @returns {string} */
            getPreviewSubLinkClasses(color, active) { return active ? this.colorTokens(color).subActive : 'bg-white dark:bg-dark text-muted border border-ld'; },
            /** Returns preview submenu icon classes. @param {string} color @param {boolean} active @returns {string} */
            getPreviewSubIconClasses(color, active) { return this.colorTokens(color).text + (active ? '' : ' opacity-85'); },
            /** Maps legacy icon tokens to PrimeIcons v8 classes. @param {string} icon @param {string} [fallback='pi pi-folder'] @returns {string} */
            mapToPrimeIcon(icon, fallback = 'pi pi-folder') { return H().mapToPrimeIcon(icon, fallback); },
            /** Checks if a menu item points to an uninstalled module or unknown route. @param {Record<string, any>} item @returns {boolean} */
            isRouteBroken(item) { return FH().isRouteBroken(item, this.hasRouteMap, this.allKnownRoutesSet); },
            /** Toggles header collapse state. @param {number} headerId @returns {void} */
            toggleGroupCollapse(headerId) { this.collapsedGroups[headerId] = !this.collapsedGroups[headerId]; },
            /** Returns whether a header is collapsed. @param {number} headerId @returns {boolean} */
            isGroupCollapsed(headerId) { return !this.isSearchingTree && Boolean(this.collapsedGroups[headerId]); },
            /** Expands or collapses all header groups. @returns {void} */
            toggleCollapseAll() { this.collapsedGroups = FH().buildCollapseMap(this.menuTree, !this.areAllCollapsed); },
            /** Checks if a menu entry matches tree search query. @param {Record<string, any>} item @returns {boolean} */
            matchesTreeSearch(item) { return H().matchesTreeSearch(item, this.treeSearchQuery); },
            /** Checks if a group or any of its children match search query. @param {Record<string, any>} group @returns {boolean} */
            isGroupVisible(group) {
                if (!this.isSearchingTree || this.matchesTreeSearch(group.header)) {
                    return true;
                }
                return Array.isArray(group.items) && group.items.some((sub) => this.matchesTreeSearch(sub));
            },
            /** Returns filtered sub-items for a menu group. @param {Record<string, any>} group @returns {Array<Record<string, any>>} */
            getFilteredSubItems(group) {
                if (!Array.isArray(group.items)) {
                    return [];
                }
                if (!this.isSearchingTree || this.matchesTreeSearch(group.header)) {
                    return group.items;
                }
                return group.items.filter((sub) => this.matchesTreeSearch(sub));
            },
            /** Checks if a route is assigned in menu. @param {string} path @returns {boolean} */
            isRouteUsed(path) {
                if (!path) {
                    return false;
                }
                return this.usedMenuPaths.has(path.trim().replace(/\/+$/, '') || '/');
            },
            /** Checks if any route of controller is assigned in menu. @param {string} controllerName @returns {boolean} */
            isControllerUsed(controllerName) { return H().isControllerUsed(controllerName, this.controllerRoutesMap, this.usedMenuPaths); },
            /** Applies suggested metadata from route entry on create forms. @param {Record<string, any>} routeObj @returns {void} */
            applyRouteSuggestions(routeObj) { this.lastAutoTitle = FH().applyRouteSuggest(this.activeForm, routeObj, this.lastAutoTitle); },
            /** Updates route field when controller dropdown changes. @returns {void} */
            onControllerChange() {
                this.selectedRoute = '';
                if (this.availableRoutes.length > 0) {
                    const firstRoute = this.availableRoutes[0];
                    this.selectedRoute = firstRoute.path;
                    this.activeForm.route_path = firstRoute.path;
                    this.applyRouteSuggestions(firstRoute);
                }
            },
            /** Updates route field when route dropdown changes. @returns {void} */
            onRouteSelect() {
                if (this.selectedRoute) {
                    this.activeForm.route_path = this.selectedRoute;
                    const found = this.availableRoutes.find((r) => r.path === this.selectedRoute);
                    if (found) {
                        this.applyRouteSuggestions(found);
                    }
                }
            },
            /** Matches an existing route path to its controller dropdown entry. @param {string} path @returns {void} */
            syncControllerFromPath(path) {
                const match = H().findControllerAndRoute(path, this.controllerRoutesMap);
                this.selectedController = match.controller;
                this.selectedRoute = match.route;
            },
            /** Sets active form icon and closes picker modal. @param {string} iconName @returns {void} */
            selectIcon(iconName) {
                this.activeForm.icon = iconName;
                this.iconModalOpen = false;
            },
            /** Scrolls editor card into view cleanly. @returns {void} */
            scrollToEditor() {
                document.getElementById('menu-editor-scroll')?.scrollTo({ top: 0, behavior: 'smooth' });
                const el = document.getElementById('menu-editor-card');
                if (el && window.innerWidth < 1024) {
                    el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            },
            /** Resets form directly and updates dirty snapshot. @returns {void} */
            applyResetForm() {
                this.selectedController = '';
                this.selectedRoute = '';
                this.lastAutoTitle = '';
                const blank = H().createBlankForm((this.menuTree || []).length + 1);
                this.activeForm = blank;
                this.savedFormSnapshot = H().serializeForm(blank);
            },
            /** Guards switching form context when dirty edits exist. @param {string} detail @param {Function} fn @returns {void} */
            guardUnsavedSwitch(detail, fn) {
                if (!this.isEditorDirty) {
                    fn();
                    return;
                }
                this.unsavedDetail = detail;
                this.pendingDiscardCallback = fn;
                this.unsavedModalOpen = true;
            },
            /** Confirms discarding dirty changes and runs queued callback. @returns {void} */
            confirmDiscardChanges() {
                const cb = this.pendingDiscardCallback;
                this.unsavedModalOpen = false;
                this.unsavedDetail = '';
                this.pendingDiscardCallback = null;
                if (typeof cb === 'function') {
                    cb();
                }
            },
            /** Cancels discarding dirty changes. @returns {void} */
            cancelDiscardChanges() {
                this.unsavedModalOpen = false;
                this.unsavedDetail = '';
                this.pendingDiscardCallback = null;
            },
            /** Requests editor form reset. @returns {void} */
            resetForm() { this.guardUnsavedSwitch(this.activeForm.title || L.newItem || 'New Item', () => this.applyResetForm()); },
            /** Opens form to create a new root header. @returns {void} */
            openCreateHeader() {
                if (!this.canAction) {
                    return;
                }
                this.guardUnsavedSwitch(L.newHeader || 'New Header', () => {
                    this.setActiveTab('tree');
                    this.selectedController = '';
                    this.selectedRoute = '';
                    this.lastAutoTitle = '';
                    const nextForm = H().createBlankForm((this.menuTree || []).length + 1);
                    nextForm.is_header = 1;
                    nextForm.header_type = 'group';
                    nextForm.icon = 'pi pi-folder';
                    this.activeForm = nextForm;
                    this.savedFormSnapshot = H().serializeForm(nextForm);
                    this.scrollToEditor();
                });
            },
            /** Opens form to create a standalone or child menu item. @param {Record<string, any>|null} header @returns {void} */
            openCreateItem(header) {
                if (!this.canAction) {
                    return;
                }
                const label = header ? header.title : (L.newItem || 'New Item');
                this.guardUnsavedSwitch(label, () => {
                    this.setActiveTab('tree');
                    this.selectedController = '';
                    this.selectedRoute = '';
                    this.lastAutoTitle = '';
                    const nextForm = FH().buildCreateItemForm(header, this.menuTree, H().createBlankForm);
                    this.activeForm = nextForm;
                    this.savedFormSnapshot = H().serializeForm(nextForm);
                    this.scrollToEditor();
                });
            },
            /** Loads an existing menu item or header into editor. @param {Record<string, any>} item @returns {void} */
            editItem(item) {
                if (!this.canAction) {
                    return;
                }
                this.guardUnsavedSwitch(item.title || `#${item.id}`, () => {
                    this.setActiveTab('tree');
                    this.lastAutoTitle = '';
                    const nextForm = H().buildEditForm(item);
                    this.activeForm = nextForm;
                    this.savedFormSnapshot = H().serializeForm(nextForm);
                    this.syncControllerFromPath(nextForm.route_path);
                    this.scrollToEditor();
                });
            },
            /** Returns badge class for audit action. @param {string} action @returns {string} */
            auditBadgeClass(action) {
                const map = { create: 'badge-success', update: 'badge-warning', status_change: 'badge-info', delete: 'badge-error' };
                return map[action] || 'badge-neutral';
            },
            /** Formats localized audit action label. @param {string} action @returns {string} */
            formatAuditActionLabel(action) {
                const map = { create: L.actCreate, update: L.actUpdate, status_change: L.actStatus, delete: L.actDelete };
                return map[action] || String(action || '-');
            },
            /** Formats SQL timestamp to `DD.MM.YYYY HH:MM`. @param {string} rawDate @returns {string} */
            formatAuditDateTime(rawDate) { return H().formatAuditDateTime(rawDate); },
            /** Formats one side of an audit diff entry. @param {Record<string, any>} diff @param {'old'|'new'} side @returns {string} */
            formatAuditDiffValue(diff, side) { return H().formatAuditDiffValue(diff, side); },
            /** Applies refreshed tree, header, and audit arrays from server responses. @param {Record<string, any>} data @returns {void} */
            applyServerTreePayload(data) {
                if (Array.isArray(data.menuTree)) {
                    this.menuTree = data.menuTree;
                }
                if (Array.isArray(data.headers)) {
                    this.headers = data.headers;
                }
                if (Array.isArray(data.auditLogs)) {
                    this.auditLogs = data.auditLogs;
                }
            },
            /** Synchronizes CSRF token into state, `<meta>`, and DOM hidden inputs. @param {Record<string, any>} data @returns {void} */
            syncCsrf(data) { H().syncCsrfState(this, data); },
            /** Executes CSRF-aware AJAX JSON request without retrying RBAC `403` errors. @param {string} url @param {Record<string, any>} payload @param {boolean} [retryOnCsrf=true] @returns {Promise<Record<string, any>>} */
            async requestJson(url, payload, retryOnCsrf = true) { return H().sendJsonPost(this, url, payload, retryOnCsrf); },
            /** Toggles active/passive status with per-row lock and rollback on error. @param {Record<string, any>} item @returns {Promise<void>} */
            async toggleActiveStatus(item) { return FH().runToggleStatus(this, item, L, H()); },
            /** Saves or updates active menu form. @returns {Promise<void>} */
            async saveMenuForm() { return FH().runSaveForm(this, L, H()); },
            /** Opens delete modal for selected item. @param {number} id @param {string} title @returns {void} */
            deleteMenuItem(id, title) {
                if (!this.canAction) {
                    return;
                }
                this.deleteTargetId = id;
                this.deleteTargetTitle = title;
                this.isDeleting = false;
                this.deleteModalOpen = true;
            },
            /** Executes delete API call inside busy lock. @returns {Promise<void>} */
            async confirmDeleteMenuItem() { return FH().runDeleteItem(this, L); },
            /** Starts header drag when search filter is inactive and click is not on an inner control. @param {DragEvent} e @param {number} gIndex @returns {void} */
            onHeaderDragStart(e, gIndex) {
                if (!this.canAction || this.savingReorder || this.isSearchingTree || this.draggedSubItemInfo) {
                    return;
                }
                if (e.target && e.target.closest && (e.target.closest('button') || e.target.closest('a') || e.target.closest('input'))) {
                    e.preventDefault();
                    return;
                }
                this.draggedHeaderIndex = gIndex;
                e.dataTransfer.effectAllowed = 'move';
            },
            /** Tracks header drag over target. @param {DragEvent} e @param {number} gIndex @returns {void} */
            onHeaderDragOver(e, gIndex) {
                if (this.canAction && !this.isSearchingTree && this.draggedHeaderIndex !== null && this.draggedHeaderIndex !== gIndex) {
                    this.dragOverHeaderIndex = gIndex;
                }
            },
            /** Clears header drag highlight on leave. @param {DragEvent} e @param {number} gIndex @returns {void} */
            onHeaderDragLeave(e, gIndex) {
                if (this.dragOverHeaderIndex === gIndex) {
                    this.dragOverHeaderIndex = null;
                }
            },
            /** Persists reordered header positions on drop with snapshot rollback on failure. @param {DragEvent} e @param {number} gIndex @returns {Promise<void>} */
            async onHeaderDrop(e, gIndex) {
                if (!this.canAction || this.isSearchingTree) {
                    return;
                }
                const prevTree = JSON.parse(JSON.stringify(this.menuTree || []));
                if (FH().reorderHeader(this.menuTree, this.draggedHeaderIndex, gIndex)) {
                    this.draggedHeaderIndex = null;
                    this.dragOverHeaderIndex = null;
                    await this.saveReorderedTree(prevTree);
                } else {
                    this.onHeaderDragEnd();
                }
            },
            /** Clears header drag state on drag end. @returns {void} */
            onHeaderDragEnd() {
                this.draggedHeaderIndex = null;
                this.dragOverHeaderIndex = null;
            },
            /** Starts sub-item drag when search filter is inactive. @param {DragEvent} e @param {number} gIndex @param {number} iIndex @returns {void} */
            onItemDragStart(e, gIndex, iIndex) {
                if (!this.canAction || this.savingReorder || this.isSearchingTree) {
                    return;
                }
                this.draggedSubItemInfo = { gIndex, iIndex };
                e.stopPropagation();
            },
            /** Tracks sub-item drag over target. @param {DragEvent} e @param {number} gIndex @param {number} iIndex @returns {void} */
            onItemDragOver(e, gIndex, iIndex) {
                if (this.canAction && !this.isSearchingTree && this.draggedSubItemInfo) {
                    this.dragOverSubItemInfo = { gIndex, iIndex };
                    e.stopPropagation();
                }
            },
            /** Clears sub-item hover highlight when cursor leaves item row. @param {DragEvent} e @param {number} gIndex @param {number} iIndex @returns {void} */
            onItemDragLeave(e, gIndex, iIndex) {
                if (this.dragOverSubItemInfo && this.dragOverSubItemInfo.gIndex === gIndex && this.dragOverSubItemInfo.iIndex === iIndex) {
                    this.dragOverSubItemInfo = null;
                }
            },
            /** Resets active sub-item drag highlights on drag end. @returns {void} */
            onItemDragEnd() {
                this.draggedSubItemInfo = null;
                this.dragOverSubItemInfo = null;
            },
            /** Drops dragged sub-item onto target position. @param {DragEvent} e @param {number} targetGIndex @param {number} targetIIndex @returns {Promise<void>} */
            async onItemDrop(e, targetGIndex, targetIIndex) {
                e.stopPropagation();
                if (!this.canAction || this.isSearchingTree || !this.draggedSubItemInfo) {
                    return;
                }
                const { gIndex: srcG, iIndex: srcI } = this.draggedSubItemInfo;
                if (srcG === targetGIndex && srcI === targetIIndex) {
                    this.onItemDragEnd();
                    return;
                }
                const prevTree = JSON.parse(JSON.stringify(this.menuTree || []));
                if (FH().relocateSubItem(this.menuTree, srcG, srcI, targetGIndex, targetIIndex)) {
                    this.onItemDragEnd();
                    await this.saveReorderedTree(prevTree);
                } else {
                    this.onItemDragEnd();
                }
            },
            /** Drops dragged sub-item into group body area. @param {DragEvent} e @param {number} targetGIndex @returns {Promise<void>} */
            async onSubitemAreaDrop(e, targetGIndex) {
                if (!this.canAction || this.isSearchingTree || !this.draggedSubItemInfo) {
                    return;
                }
                if (this.dragOverSubItemInfo && this.dragOverSubItemInfo.gIndex === targetGIndex) {
                    return;
                }
                const { gIndex: srcG, iIndex: srcI } = this.draggedSubItemInfo;
                const prevTree = JSON.parse(JSON.stringify(this.menuTree || []));
                if (FH().relocateSubItem(this.menuTree, srcG, srcI, targetGIndex, null)) {
                    this.onItemDragEnd();
                    await this.saveReorderedTree(prevTree);
                } else {
                    this.onItemDragEnd();
                }
            },
            /** Persists new sort orders to server via `POST /menumng/reorder` with rollback on error. @param {Array<Record<string, any>>|null} [prevTree=null] @returns {Promise<void>} */
            async saveReorderedTree(prevTree = null) {
                if (!this.canAction || this.savingReorder) {
                    return;
                }
                this.savingReorder = true;
                try {
                    const data = await this.requestJson(this.urls.reorder, { orders: H().buildReorderOrders(this.menuTree) });
                    if (data.redirected) {
                        return;
                    }
                    if (data.success) {
                        this.applyServerTreePayload(data);
                        this.addToast('success', L.toastSuccess || 'Success', L.reorderSaved);
                        window.dispatchEvent(new CustomEvent('menu-tree-updated'));
                    } else {
                        if (Array.isArray(prevTree)) {
                            this.menuTree = prevTree;
                        }
                        this.showFeedback(data.message || L.reorderFailed, 'error');
                    }
                } catch {
                    if (Array.isArray(prevTree)) {
                        this.menuTree = prevTree;
                    }
                    this.showFeedback(L.reorderError, 'error');
                } finally {
                    this.savingReorder = false;
                }
            }
        };
    }

    document.addEventListener('alpine:init', () => {
        Alpine.data('menuMngState', buildMenuMngAlpineState);
    });
</script>
