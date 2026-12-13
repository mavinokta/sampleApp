<?php
/**
 * MenuMng — Audit Timeline Tab, Categorized Icon Library Modal, Unsaved Guard & Delete Modal (`usermng/menu/modals_and_audit.php`)
 *
 * - Included By : `Modules\MenuMng\Views\usermng\menu\index`
 * - Purpose     : Independent screen-local view section keeping `menu/index.php` modular with 100% Vue 3 parity.
 *
 * @var \CodeIgniter\View\View $this
 */
?>
  <!-- Level-1 Tab 2: HMAC-Chained Menu Change History -->
  <div x-show="canViewDetails && activeTab === 'audit'" x-cloak class="card p-0 overflow-hidden">
   <div class="card-header">
    <div class="section-header">
     <div class="section-icon-box-secondary">
      <i class="pi pi-history text-base"></i>
     </div>
     <div>
      <h3 class="section-title"><?= esc(lang('MenuMng.audit_title')) ?></h3>
      <p class="section-subtitle"><?= esc(lang('MenuMng.audit_subtitle')) ?></p>
     </div>
    </div>
    <span class="badge-pill-primary" x-text="(auditLogs || []).length"></span>
   </div>

   <div class="p-5">
    <div x-show="!auditLogs || auditLogs.length === 0" class="empty-state">
     <i class="pi pi-history text-2xl opacity-50"></i>
     <p><?= esc(lang('MenuMng.audit_empty')) ?></p>
    </div>

    <div x-show="auditLogs && auditLogs.length > 0" class="timeline-list">
     <template x-for="entry in auditLogs" :key="entry.id">
      <div class="timeline-card">
       <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-ld">
        <div class="flex flex-wrap items-center gap-2">
         <span :class="auditBadgeClass(entry.action)" x-text="formatAuditActionLabel(entry.action)"></span>
         <span class="text-sm font-bold text-ld" x-text="(entry.details && (entry.details.target || entry.details.name)) || ('#' + (entry.record_id || 0))"></span>
         <template x-if="entry.details && entry.details.group">
          <span class="badge-neutral font-mono" x-text="entry.details.group"></span>
         </template>
        </div>
        <div class="flex items-center gap-3 text-xs text-muted">
         <span class="inline-flex items-center gap-1 font-medium">
          <i class="pi pi-user text-xs"></i>
          <span x-text="entry.username || '<?= esc(lang('App.system_user'), 'js') ?>'"></span>
         </span>
         <span class="font-mono" x-text="formatAuditDateTime(entry.created_at)"></span>
        </div>
       </div>

       <template x-if="entry.details && entry.details.changes && Object.keys(entry.details.changes).length > 0">
        <div class="mt-2.5 space-y-1.5">
         <template x-for="[fieldKey, diff] in Object.entries(entry.details.changes)" :key="fieldKey">
          <div class="diff-row">
           <span class="font-mono font-semibold text-ld shrink-0" x-text="fieldKey"></span>
           <div class="flex flex-wrap items-center gap-2 min-w-0 font-mono text-xs">
            <span class="px-2 py-0.5 rounded bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error truncate max-w-xs" x-text="formatAuditDiffValue(diff, 'old')"></span>
            <i class="pi pi-arrow-right text-xs text-muted shrink-0"></i>
            <span class="px-2 py-0.5 rounded bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success truncate max-w-xs" x-text="formatAuditDiffValue(diff, 'new')"></span>
           </div>
          </div>
         </template>
        </div>
       </template>
      </div>
     </template>
    </div>
   </div>
  </div>

  <!-- Icon Picker Modal (Teleported, Level-2 Sub-Tab Bar) -->
  <template x-teleport="body">
   <div
    x-show="iconModalOpen"
    role="dialog"
    aria-modal="true"
    aria-label="<?= esc(lang('MenuMng.icon_modal_title'), 'attr') ?>"
    @click.self="iconModalOpen = false"
    @keydown.escape.window="if (iconModalOpen) { iconModalOpen = false; }"
    class="modal-backdrop"
    x-cloak
   >
    <div class="modal-card max-w-2xl w-full p-6 space-y-4">
     <div class="flex items-center justify-between gap-3 pb-3 border-b border-ld">
      <div class="section-header">
       <div class="section-icon-box">
        <i class="pi pi-star text-base"></i>
       </div>
       <h3 class="section-title"><?= esc(lang('MenuMng.icon_modal_title')) ?></h3>
      </div>
      <button type="button" @click="iconModalOpen = false" aria-label="<?= esc(lang('MenuMng.btn_close'), 'attr') ?>" class="text-muted hover:text-ld cursor-pointer p-1">
       <i class="pi pi-times text-lg"></i>
      </button>
     </div>

     <!-- Level-2 Category Navigation -->
     <nav role="tablist" class="sub-tab-bar overflow-x-auto">
      <template x-for="cat in iconCategories" :key="cat.key">
       <button
        type="button"
        role="tab"
        :aria-selected="selectedIconCategory === cat.key"
        @click="selectedIconCategory = cat.key"
        :class="selectedIconCategory === cat.key ? 'sub-tab-item-active' : ''"
        class="sub-tab-item shrink-0"
       >
        <span x-text="cat.label"></span>
       </button>
      </template>
     </nav>

     <div class="flex flex-col sm:flex-row gap-3 items-center justify-between">
      <div class="relative w-full sm:w-72">
       <i class="pi pi-search input-icon-left"></i>
       <input
        type="text"
        x-model="iconSearchQuery"
        placeholder="<?= esc(lang('MenuMng.icon_search_placeholder'), 'attr') ?>"
        aria-label="<?= esc(lang('MenuMng.icon_search_placeholder'), 'attr') ?>"
        class="form-control text-xs pl-9 pr-8"
       />
       <button x-show="iconSearchQuery" type="button" @click="iconSearchQuery = ''" aria-label="<?= esc(lang('App.reset'), 'attr') ?>" class="input-icon-right hover:text-ld cursor-pointer">
        <i class="pi pi-times text-xs"></i>
       </button>
      </div>
      <span class="badge-primary font-semibold">
       PrimeIcons (<span x-text="filteredIcons.length"></span>/<span x-text="availableIcons.length"></span>)
      </span>
     </div>

     <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 gap-3 max-h-72 overflow-y-auto pr-1 custom-scrollbar">
      <template x-for="iconItem in filteredIcons" :key="iconItem.name">
       <button
        type="button"
        @click="selectIcon(iconItem.name)"
        :class="activeForm.icon === iconItem.name ? 'border-primary bg-lightprimary text-primary font-bold ring-2 ring-primary/20' : 'border-ld hover:border-primary/40 bg-white dark:bg-dark text-ld'"
        class="p-3 rounded-md border flex flex-col items-center justify-center gap-2 text-center transition-all hover:scale-105 cursor-pointer"
        :title="iconItem.label || iconItem.name"
       >
        <i :class="mapToPrimeIcon(iconItem.name)" class="text-2xl text-primary"></i>
        <span class="text-xs truncate w-full" x-text="iconItem.label || iconItem.name"></span>
       </button>
      </template>
      <div x-show="filteredIcons.length === 0" x-cloak class="empty-state col-span-full">
       <i class="pi pi-inbox text-2xl opacity-50"></i>
       <p><?= esc(lang('App.no_records')) ?></p>
      </div>
     </div>

     <div class="form-actions">
      <button type="button" @click="iconModalOpen = false" class="btn-outline">
       <i class="pi pi-times text-xs"></i>
       <span><?= esc(lang('MenuMng.btn_close')) ?></span>
      </button>
     </div>
    </div>
   </div>
  </template>

  <!-- Unsaved Editor Changes Guard Modal -->
  <template x-teleport="body">
   <div
    x-show="unsavedModalOpen"
    role="dialog"
    aria-modal="true"
    aria-label="<?= esc(lang('MenuMng.unsaved_changes_title'), 'attr') ?>"
    @click.self="cancelDiscardChanges()"
    @keydown.escape.window="if (unsavedModalOpen && !deleteModalOpen) { cancelDiscardChanges(); }"
    class="modal-backdrop"
    x-cloak
   >
    <div class="modal-card max-w-md w-full p-6 space-y-5">
     <div class="flex items-start gap-4">
      <div class="section-icon-box-warning w-12 h-12 shrink-0">
       <i class="pi pi-exclamation-triangle text-xl"></i>
      </div>
      <div class="flex-1 min-w-0">
       <h3 class="text-base font-bold text-ld"><?= esc(lang('MenuMng.unsaved_changes_title')) ?></h3>
       <p class="mt-1.5 text-xs text-muted leading-relaxed"><?= esc(lang('MenuMng.unsaved_changes_desc')) ?></p>
       <p x-show="unsavedDetail" class="mt-2 font-mono text-xs text-primary font-semibold truncate" x-text="unsavedDetail"></p>
      </div>
     </div>
     <div class="form-actions">
      <button type="button" @click="cancelDiscardChanges()" class="btn-outline">
       <i class="pi pi-arrow-left text-xs"></i>
       <span><?= esc(lang('MenuMng.stay_on_form')) ?></span>
      </button>
      <button type="button" @click="confirmDiscardChanges()" class="btn">
       <i class="pi pi-check text-xs"></i>
       <span><?= esc(lang('MenuMng.discard_and_continue')) ?></span>
      </button>
     </div>
    </div>
   </div>
  </template>

  <!-- Delete Confirmation Modal (Teleported + Busy Lock) -->
  <template x-teleport="body">
   <div
    x-show="deleteModalOpen"
    role="dialog"
    aria-modal="true"
    aria-label="<?= esc(lang('MenuMng.delete_modal_title'), 'attr') ?>"
    @click.self="if (!isDeleting) { deleteModalOpen = false; }"
    @keydown.escape.window="if (deleteModalOpen && !isDeleting) { deleteModalOpen = false; }"
    class="modal-backdrop"
    x-cloak
   >
    <div class="modal-card max-w-md w-full p-6 space-y-5">
     <div class="flex items-start gap-4">
      <div class="section-icon-box-error w-12 h-12 shrink-0">
       <i class="pi pi-exclamation-triangle text-xl"></i>
      </div>
      <div class="flex-1 min-w-0">
       <h3 class="text-base font-bold text-ld"><?= esc(lang('MenuMng.delete_modal_title')) ?></h3>
       <p class="mt-1.5 text-xs text-muted leading-relaxed">
        <span class="font-bold text-ld" x-text="deleteTargetTitle"></span> — <?= esc(lang('MenuMng.delete_modal_desc')) ?>
       </p>
      </div>
     </div>
     <div class="form-actions">
      <button type="button" :disabled="isDeleting" @click="deleteModalOpen = false" class="btn-outline">
       <i class="pi pi-times text-xs"></i>
       <span><?= esc(lang('MenuMng.btn_cancel')) ?></span>
      </button>
      <button type="button" :disabled="isDeleting" @click="confirmDeleteMenuItem()" class="btn-error">
       <i class="pi text-xs" :class="isDeleting ? 'pi-spin pi-spinner' : 'pi-trash'"></i>
       <span><?= esc(lang('MenuMng.btn_confirm_delete')) ?></span>
      </button>
     </div>
    </div>
   </div>
  </template>

  <!-- Floating Auto-Dismiss Toast Stack -->
  <template x-teleport="body">
   <div class="fixed bottom-4 right-4 z-[100] flex flex-col gap-2 max-w-sm w-full pointer-events-none">
    <template x-for="toast in toasts" :key="toast.id">
     <div
      :class="toastAlertClass(toast.type)"
      class="pointer-events-auto shadow-lg justify-between"
     >
      <div class="flex items-start gap-2.5 min-w-0">
       <i :class="toastIconClass(toast.type)" class="text-base shrink-0 mt-0.5"></i>
       <div class="min-w-0">
        <div class="font-bold text-xs" x-text="toast.title"></div>
        <div class="text-xs opacity-90 break-words" x-text="toast.message"></div>
       </div>
      </div>
      <button type="button" @click="removeToast(toast.id)" aria-label="<?= esc(lang('MenuMng.btn_close'), 'attr') ?>" class="opacity-70 hover:opacity-100 cursor-pointer shrink-0">
       <i class="pi pi-times text-xs"></i>
      </button>
     </div>
    </template>
   </div>
  </template>

<script <?= csp_script_nonce() ?>>
    /**
     * Stateless Alpine.js pure helper functions for the MenuMng hierarchy manager view.
     */
    window.__MENUMNG_HELPERS__ = (function () {
        const ICON_CAT_MAP = {
            'pi pi-home': 'navigation', 'pi pi-th-large': 'navigation', 'pi pi-bars': 'navigation',
            'pi pi-list': 'navigation', 'pi pi-folder': 'navigation', 'pi pi-globe': 'navigation',
            'pi pi-link': 'navigation', 'pi pi-search': 'navigation', 'pi pi-filter': 'navigation',
            'pi pi-map-marker': 'navigation', 'pi pi-compass': 'navigation',
            'pi pi-user': 'users_security', 'pi pi-users': 'users_security', 'pi pi-user-plus': 'users_security',
            'pi pi-user-edit': 'users_security', 'pi pi-shield': 'users_security', 'pi pi-verified': 'users_security',
            'pi pi-lock': 'users_security', 'pi pi-key': 'users_security', 'pi pi-id-card': 'users_security',
            'pi pi-eye': 'users_security', 'pi pi-exclamation-triangle': 'users_security',
            'pi pi-box': 'commerce_data', 'pi pi-shopping-cart': 'commerce_data', 'pi pi-shopping-bag': 'commerce_data',
            'pi pi-book': 'commerce_data', 'pi pi-chart-bar': 'commerce_data', 'pi pi-chart-line': 'commerce_data',
            'pi pi-chart-pie': 'commerce_data', 'pi pi-table': 'commerce_data', 'pi pi-database': 'commerce_data',
            'pi pi-credit-card': 'commerce_data', 'pi pi-wallet': 'commerce_data', 'pi pi-ticket': 'commerce_data',
            'pi pi-percentage': 'commerce_data', 'pi pi-calculator': 'commerce_data', 'pi pi-truck': 'commerce_data',
            'pi pi-building': 'commerce_data', 'pi pi-briefcase': 'commerce_data', 'pi pi-server': 'commerce_data'
        };
        const LEGACY_ICON_MAP = {
            'layout-dashboard': 'pi pi-th-large', GridIcon: 'pi pi-th-large', LayoutDashboardIcon: 'pi pi-th-large',
            home: 'pi pi-home', HomeIcon: 'pi pi-home', FolderIcon: 'pi pi-folder', 'folder-tree': 'pi pi-folder',
            package: 'pi pi-box', BoxCubeIcon: 'pi pi-box', BoxIcon: 'pi pi-box', DocsIcon: 'pi pi-file',
            PageIcon: 'pi pi-file', TableIcon: 'pi pi-table', monitor: 'pi pi-desktop', radio: 'pi pi-wifi',
            settings: 'pi pi-cog', 'settings-2': 'pi pi-sliders-h', SettingsIcon: 'pi pi-cog', sliders: 'pi pi-sliders-h',
            users: 'pi pi-users', UserGroupIcon: 'pi pi-users', 'user-plus': 'pi pi-user-plus', UserCircleIcon: 'pi pi-user',
            user: 'pi pi-user', PlugInIcon: 'pi pi-shield', shield: 'pi pi-shield', 'shield-check': 'pi pi-shield',
            award: 'pi pi-star', sparkles: 'pi pi-sparkles', 'menu-square': 'pi pi-bars', MenuIcon: 'pi pi-bars',
            globe: 'pi pi-globe', ListIcon: 'pi pi-list', history: 'pi pi-history', TrashIcon: 'pi pi-trash',
            BellIcon: 'pi pi-bell', CheckIcon: 'pi pi-check', PlusIcon: 'pi pi-plus', LogoutIcon: 'pi pi-sign-out'
        };
        const COLOR_ALIASES = {
            brand: 'brand', indigo: 'brand', sky: 'sky', cyan: 'sky', emerald: 'emerald',
            teal: 'emerald', violet: 'violet', purple: 'violet', amber: 'amber', rose: 'rose'
        };
        const COLOR_TOKENS = {
            brand: { dot: 'bg-primary', text: 'text-primary', mainActive: 'bg-primary text-white font-semibold shadow-sm', subActive: 'text-primary font-semibold bg-lightprimary dark:bg-darkprimary', box: 'bg-lightprimary dark:bg-darkprimary text-primary' },
            emerald: { dot: 'bg-success', text: 'text-success', mainActive: 'bg-success text-white font-semibold shadow-sm', subActive: 'text-successemphasis dark:text-success font-semibold bg-lightsuccess dark:bg-darksuccess', box: 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success' },
            sky: { dot: 'bg-info', text: 'text-info', mainActive: 'bg-info text-white font-semibold shadow-sm', subActive: 'text-info font-semibold bg-lightinfo dark:bg-darkinfo', box: 'bg-lightinfo dark:bg-darkinfo text-info' },
            violet: { dot: 'bg-secondary', text: 'text-secondary', mainActive: 'bg-secondary text-white font-semibold shadow-sm', subActive: 'text-secondary font-semibold bg-lightsecondary dark:bg-darksecondary', box: 'bg-lightsecondary dark:bg-darksecondary text-secondary' },
            amber: { dot: 'bg-warning', text: 'text-warning', mainActive: 'bg-warning text-white font-semibold shadow-sm', subActive: 'text-warningemphasis dark:text-warning font-semibold bg-lightwarning dark:bg-darkwarning', box: 'bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning' },
            rose: { dot: 'bg-error', text: 'text-error', mainActive: 'bg-error text-white font-semibold shadow-sm', subActive: 'text-erroremphasis dark:text-error font-semibold bg-lighterror dark:bg-darkerror', box: 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error' }
        };

        /** Serializes form fields deterministically for dirty-state checks. @param {Record<string, any>} form @returns {string} */
        function serializeForm(form) {
            const langMap = {};
            Object.keys((form && form.title_lang) || {}).sort().forEach((k) => {
                const v = String(form.title_lang[k] || '').trim();
                if (v !== '') {
                    langMap[k] = v;
                }
            });
            return JSON.stringify({
                id: form.id || null,
                is_header: Number(form.is_header || 0),
                header_type: String(form.header_type || 'direct'),
                parent_id: form.parent_id ? String(form.parent_id) : '',
                title: String(form.title || ''),
                title_lang: langMap,
                route_path: String(form.route_path || ''),
                icon: String(form.icon || ''),
                icon_color: String(form.icon_color || ''),
                permission_name: String(form.permission_name || ''),
                sort_order: Number(form.sort_order || 1),
                is_active: Number(form.is_active ? 1 : 0)
            });
        }

        /** Creates a blank menu editor form object. @param {number} [sortOrder=1] @returns {Record<string, any>} */
        function createBlankForm(sortOrder) {
            return {
                id: null, updated_at: null, is_header: 0, header_type: 'direct', parent_id: '',
                title: '', title_lang: {}, route_path: '', icon: 'pi pi-shield', icon_color: '',
                default_color: 'brand', permission_name: '', sort_order: sortOrder || 1, is_active: 1
            };
        }

        /** Builds an editor form object from an existing item record. @param {Record<string, any>} item @returns {Record<string, any>} */
        function buildEditForm(item) {
            const isH = Number(item.is_header || 0);
            let headerType = 'direct';
            if (isH === 1) {
                headerType = item.route_path ? 'direct' : 'group';
            }
            return {
                id: item.id,
                updated_at: item.updated_at || null,
                is_header: isH,
                header_type: headerType,
                parent_id: item.parent_id ? String(item.parent_id) : '',
                title: item.title || '',
                title_lang: item.title_lang && typeof item.title_lang === 'object' ? { ...item.title_lang } : {},
                route_path: item.route_path || '',
                icon: item.icon || 'pi pi-folder',
                icon_color: item.icon_color || '',
                default_color: item.default_color || item.color || 'brand',
                permission_name: item.permission_name || '',
                sort_order: Number(item.sort_order || 1),
                is_active: Number(item.is_active !== undefined ? item.is_active : 1)
            };
        }

        /** Normalizes a color token into one of the six palette keys. @param {string} raw @param {string} [fallback=''] @returns {string} */
        function normalizeColorKey(raw, fallback) {
            const key = String(raw || '').trim().toLowerCase();
            if (!key) {
                return fallback || '';
            }
            return COLOR_ALIASES[key] || fallback || '';
        }

        /** Resolves Tailwind palette class tokens for a color key. @param {string} color @returns {Record<string, string>} */
        function colorTokens(color) {
            return COLOR_TOKENS[normalizeColorKey(color, 'brand')] || COLOR_TOKENS.brand;
        }

        /** Converts legacy icon names to PrimeIcons v8 classes. @param {string} icon @param {string} [fallback='pi pi-folder'] @returns {string} */
        function mapToPrimeIcon(icon, fallback) {
            const fb = fallback || 'pi pi-folder';
            if (!icon) {
                return fb;
            }
            if (typeof icon === 'string' && icon.startsWith('pi ')) {
                return icon;
            }
            if (typeof icon === 'string' && icon.startsWith('pi-')) {
                return 'pi ' + icon;
            }
            return LEGACY_ICON_MAP[icon] || fb;
        }

        /** Collects normalized route strings from `controllerRoutesMap`. @param {Record<string, any>} map @returns {Set<string>} */
        function collectKnownRoutes(map) {
            const set = new Set(['/', '/dashboard']);
            for (const routes of Object.values(map || {})) {
                if (Array.isArray(routes)) {
                    routes.forEach((r) => {
                        if (r.path) {
                            set.add(r.path.trim().replace(/\/+$/, '') || '/');
                        }
                    });
                }
            }
            return set;
        }

        /** Collects route strings currently referenced by the menu tree. @param {Array<Record<string, any>>} tree @returns {Set<string>} */
        function collectUsedPaths(tree) {
            const paths = new Set();
            (tree || []).forEach((group) => {
                if (group.header && group.header.route_path) {
                    paths.add(group.header.route_path.trim().replace(/\/+$/, '') || '/');
                }
                (group.items || []).forEach((item) => {
                    if (item.route_path) {
                        paths.add(item.route_path.trim().replace(/\/+$/, '') || '/');
                    }
                });
            });
            return paths;
        }

        /** Checks if any route belonging to a controller is assigned in the menu tree. @param {string} cName @param {Record<string, any>} map @param {Set<string>} usedPaths @returns {boolean} */
        function isControllerUsed(cName, map, usedPaths) {
            const routes = cName ? ((map && map[cName]) || []) : [];
            if (!routes.length) {
                return false;
            }
            return routes.some((r) => {
                if (!r.path) {
                    return false;
                }
                const cleanR = r.path.trim().replace(/\/+$/, '') || '/';
                if (usedPaths.has(cleanR)) {
                    return true;
                }
                for (const mPath of usedPaths) {
                    if (mPath !== '/' && cleanR !== '/' && (mPath === cleanR || mPath.startsWith(cleanR + '/') || cleanR.startsWith(mPath + '/'))) {
                        return true;
                    }
                }
                return false;
            });
        }

        /** Matches a path to its controller and route entry. @param {string} path @param {Record<string, any>} map @returns {{ controller: string, route: string }} */
        function findControllerAndRoute(path, map) {
            if (!path) {
                return { controller: '', route: '' };
            }
            const cleanPath = path.trim().replace(/\/+$/, '') || '/';
            for (const [cName, routes] of Object.entries(map || {})) {
                const found = routes.find((r) => (r.path ? (r.path.trim().replace(/\/+$/, '') || '/') : '') === cleanPath);
                if (found) {
                    return { controller: cName, route: found.path };
                }
            }
            return { controller: '', route: '' };
        }

        /** Filters icons by category tab and search query. @param {Array<Record<string, any>>} icons @param {string} category @param {string} query @returns {Array<Record<string, any>>} */
        function filterIcons(icons, category, query) {
            let list = icons || [];
            if (category && category !== 'all') {
                list = list.filter((icon) => (ICON_CAT_MAP[icon.name] || 'actions_comm') === category);
            }
            const q = String(query || '').trim().toLocaleLowerCase('tr');
            if (!q) {
                return list;
            }
            return list.filter((icon) =>
                String(icon.name || '').toLocaleLowerCase('tr').includes(q)
                || String(icon.label || '').toLocaleLowerCase('tr').includes(q)
            );
        }

        /** Formats SQL timestamp into `DD.MM.YYYY HH:MM`. @param {string} rawDate @returns {string} */
        function formatAuditDateTime(rawDate) {
            const str = String(rawDate || '').trim();
            const m = str.match(/^(\d{4})-(\d{2})-(\d{2})(?:\s+(\d{2}:\d{2}))?/);
            if (!m) {
                return str || '-';
            }
            return `${m[3]}.${m[2]}.${m[1]}${m[4] ? ' ' + m[4] : ''}`;
        }

        /** Formats one side of an audit diff entry. @param {Record<string, any>} diff @param {'old'|'new'} side @returns {string} */
        function formatAuditDiffValue(diff, side) {
            if (!diff || typeof diff !== 'object') {
                return '-';
            }
            const val = diff[side];
            if (val === null || val === undefined || val === '') {
                return '-';
            }
            return typeof val === 'object' ? JSON.stringify(val) : String(val);
        }

        /** Serializes hierarchical menu tree into `/menumng/reorder` payload items. @param {Array<Record<string, any>>} tree @returns {Array<Record<string, any>>} */
        function buildReorderOrders(tree) {
            const orders = [];
            (tree || []).forEach((group, gIdx) => {
                orders.push({ id: group.header.id, sort_order: gIdx + 1, parent_id: group.header.parent_id || null });
                (group.items || []).forEach((item, iIdx) => {
                    orders.push({ id: item.id, sort_order: iIdx + 1, parent_id: group.header.id });
                });
            });
            return orders;
        }

        /** Computes sort order dropdown options for active form level. @param {Record<string, any>} form @param {Array<Record<string, any>>} tree @param {Record<string, string>} L @returns {Array<{ value: number, label: string }>} */
        function buildSortOrderOptions(form, tree, L) {
            let count = 1;
            if (Number(form.is_header) === 1 || !form.parent_id || Number(form.parent_id) === 0) {
                count = (tree || []).length + (form.id ? 0 : 1);
            } else {
                const group = (tree || []).find((g) => Number(g.header.id) === Number(form.parent_id));
                count = (group && group.items ? group.items.length : 0) + (form.id ? 0 : 1);
            }
            count = Math.max(count, 1);
            return Array.from({ length: count }, (_, idx) => {
                const i = idx + 1;
                let suffix = '';
                if (i === 1) {
                    suffix = ` (${L.orderFirst || 'First'})`;
                } else if (i === count && count > 1) {
                    suffix = ` (${L.orderLast || 'Last'})`;
                }
                return { value: i, label: `${i}. ${L.orderPrefix || 'Order'}${suffix}` };
            });
        }

        /** Checks whether an item matches tree search query. @param {Record<string, any>} item @param {string} query @returns {boolean} */
        function matchesTreeSearch(item, query) {
            const q = String(query || '').trim().toLocaleLowerCase('tr');
            if (!q) {
                return true;
            }
            const localized = Object.values((item && item.title_lang) || {}).join(' ');
            return `${item.title || ''} ${localized} ${item.route_path || ''} ${item.permission_name || ''}`.toLocaleLowerCase('tr').includes(q);
        }

        /** Builds `/menumng/save` or `/menumng/update` payload from editor state. @param {Record<string, any>} form @returns {Record<string, any>} */
        function buildSavePayload(form) {
            const routePath = (Number(form.is_header) === 1 && form.header_type === 'group') ? '' : (form.route_path || '');
            return {
                id: form.id || 0,
                expected_updated_at: form.updated_at || '',
                is_header: form.is_header == 1 ? 1 : 0,
                header_type: form.header_type || 'direct',
                parent_id: (form.is_header == 0 && form.parent_id) ? form.parent_id : '',
                title: form.title,
                title_lang: form.title_lang || {},
                route_path: routePath,
                icon: form.icon || 'pi pi-folder',
                icon_color: form.icon_color || '',
                permission_name: form.permission_name || '',
                sort_order: form.sort_order || 1,
                is_active: form.is_active ? 1 : 0
            };
        }

        /** Synchronizes CSRF hash across Alpine state, meta header tag, and DOM hidden inputs. @param {Record<string, any>} ctx @param {Record<string, any>} data @returns {void} */
        function syncCsrfState(ctx, data) {
            if (!data || typeof data !== 'object') {
                return;
            }
            if (data.csrfName) {
                ctx.csrfName = data.csrfName;
            }
            const nextHash = data.csrfHash || data.hash || '';
            if (nextHash) {
                ctx.csrfHash = String(nextHash);
                const metaEl = document.querySelector(`meta[name="${ctx.csrfHeader}"]`);
                if (metaEl) {
                    metaEl.setAttribute('content', ctx.csrfHash);
                }
                if (typeof window.__syncCsrfTokenDom === 'function') {
                    window.__syncCsrfTokenDom(ctx.csrfHash);
                }
            }
        }

        /** Sends CSRF-hardened AJAX POST JSON request without retrying RBAC 403 denials. @param {Record<string, any>} ctx @param {string} url @param {Record<string, any>} payload @param {boolean} retryOnCsrf @returns {Promise<Record<string, any>>} */
        async function sendJsonPost(ctx, url, payload, retryOnCsrf) {
            const metaEl = document.querySelector(`meta[name="${ctx.csrfHeader}"]`);
            const hash = ctx.csrfHash || (metaEl ? metaEl.getAttribute('content') : '') || '';
            const bodyObj = { ...(payload || {}) };
            if (ctx.csrfName && hash) {
                bodyObj[ctx.csrfName] = hash;
            }
            const res = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', [ctx.csrfHeader]: hash },
                body: JSON.stringify(bodyObj)
            });
            if (res.redirected && /\/(login|auth\/a\/)/.test(res.url || '')) {
                window.location.assign(res.url);
                return { success: false, redirected: true };
            }
            const data = await res.json().catch(() => ({}));
            if (res.status === 401) {
                window.location.assign((data && data.redirect) || ctx.urls.login || '/login');
                return { success: false, redirected: true };
            }
            if (res.status === 403 && retryOnCsrf && data.error_code !== 'FORBIDDEN' && data.code !== 'permission_denied' && !data.csrfHash && ctx.urls.csrf) {
                const csrfRes = await fetch(ctx.urls.csrf, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                syncCsrfState(ctx, await csrfRes.json().catch(() => ({})));
                return sendJsonPost(ctx, url, payload, false);
            }
            const headerHash = res.headers && (res.headers.get(ctx.csrfHeader) || res.headers.get('x-csrf-token'));
            if (headerHash) {
                syncCsrfState(ctx, { csrfHash: headerHash });
            }
            syncCsrfState(ctx, data);
            return data;
        }

        return {
            serializeForm, createBlankForm, buildEditForm, normalizeColorKey, colorTokens,
            mapToPrimeIcon, collectKnownRoutes, collectUsedPaths, isControllerUsed,
            findControllerAndRoute, filterIcons, formatAuditDateTime, formatAuditDiffValue,
            buildReorderOrders, buildSortOrderOptions, matchesTreeSearch, buildSavePayload,
            syncCsrfState, sendJsonPost
        };
    })();
</script>
