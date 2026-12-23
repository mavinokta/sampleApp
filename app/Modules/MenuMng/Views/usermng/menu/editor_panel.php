<?php
/**
 * MenuMng — Inline Add / Edit Form Card (`usermng/menu/editor_panel.php`)
 *
 * - Included By : `Modules\MenuMng\Views\usermng\menu\index`
 * - Purpose     : Inline Add / Edit Form Card inside the Alpine.js `menuMngState` workspace.
 *
 * @var \CodeIgniter\View\View $this
 */
?>
   <!-- Right Column: Inline Add / Edit Form Card (100% Vue MenuMngEditorPanel Parity) -->
   <div id="menu-editor-card" x-show="canAction" x-cloak class="card p-0 flex flex-col lg:h-full lg:min-h-0 overflow-hidden">
    <div class="card-header">
     <h3 class="text-base font-bold text-ld flex items-center gap-2">
      <i class="pi pi-file-edit text-primary"></i>
      <span x-text="editorCardTitle()"></span>
     </h3>
     <div class="flex items-center gap-2">
      <span x-show="isEditorDirty" x-cloak class="badge-warning"><?= esc(lang('MenuMng.editing_badge')) ?></span>
      <button x-show="activeForm.id" type="button" @click="resetForm()" class="text-xs font-semibold text-muted hover:text-ld underline cursor-pointer">
       <?= esc(lang('App.reset')) ?>
      </button>
     </div>
    </div>

    <form action="<?= esc(site_url('/menumng/save'), 'attr') ?>" method="post" @submit.prevent="saveMenuForm" class="flex-1 flex flex-col min-h-0 overflow-hidden">
     <div id="menu-editor-scroll" class="flex-1 overflow-y-auto min-h-0 max-h-[70vh] lg:max-h-none p-5 space-y-4 custom-scrollbar">
      <?= csrf_field() ?>
      <!-- Item Level Selector -->
      <div class="surface-box flex items-center justify-between p-3">
       <div>
        <span class="block text-xs font-semibold text-ld"><?= esc(lang('MenuMng.item_level_label')) ?></span>
        <span class="block text-xs text-muted"><?= esc(lang('MenuMng.item_level_desc')) ?></span>
       </div>
       <div class="flex items-center gap-2">
        <button type="button" :aria-pressed="activeForm.is_header == 1" @click="setItemLevel(1)" :class="activeForm.is_header == 1 ? 'bg-primary text-white font-bold' : 'bg-lightgray dark:bg-darkgray text-ld'" class="px-3 py-1.5 rounded-md text-xs transition-colors cursor-pointer">
         <?= esc(lang('MenuMng.level_main_header')) ?>
        </button>
        <button type="button" :aria-pressed="activeForm.is_header == 0" @click="setItemLevel(0)" :class="activeForm.is_header == 0 ? 'bg-primary text-white font-bold' : 'bg-lightgray dark:bg-darkgray text-ld'" class="px-3 py-1.5 rounded-md text-xs transition-colors cursor-pointer">
         <?= esc(lang('MenuMng.level_sub_link')) ?>
        </button>
       </div>
      </div>

      <!-- Header Structure / Behavior -->
      <div x-show="activeForm.is_header == 1" class="space-y-1.5">
       <label class="block text-xs font-semibold text-ld"><?= esc(lang('MenuMng.header_behavior_label')) ?></label>
       <div class="grid grid-cols-2 gap-2">
        <button
         type="button"
         :aria-pressed="activeForm.header_type === 'group'"
         @click="selectHeaderBehavior('group')"
         :class="activeForm.header_type === 'group' ? 'bg-primary text-white font-bold shadow-xs' : 'bg-white dark:bg-dark text-ld border border-ld'"
         class="p-2.5 rounded-md text-left transition-all cursor-pointer space-y-0.5"
        >
         <div class="flex items-center gap-1.5 text-xs">
          <i class="pi pi-folder text-xs"></i>
          <span><?= esc(lang('MenuMng.header_type_group')) ?></span>
         </div>
         <span class="block text-xs opacity-80 leading-tight"><?= esc(lang('MenuMng.header_type_group_short')) ?></span>
        </button>
        <button
         type="button"
         :aria-pressed="activeForm.header_type === 'direct'"
         @click="selectHeaderBehavior('direct')"
         :class="activeForm.header_type === 'direct' ? 'bg-primary text-white font-bold shadow-xs' : 'bg-white dark:bg-dark text-ld border border-ld'"
         class="p-2.5 rounded-md text-left transition-all cursor-pointer space-y-0.5"
        >
         <div class="flex items-center gap-1.5 text-xs">
          <i class="pi pi-link text-xs"></i>
          <span><?= esc(lang('MenuMng.header_type_direct')) ?></span>
         </div>
         <span class="block text-xs opacity-80 leading-tight"><?= esc(lang('MenuMng.header_type_direct_short')) ?></span>
        </button>
       </div>
      </div>

      <!-- Header Parent Dropdown (when Sub Item) -->
      <div x-show="activeForm.is_header == 0" class="flex flex-col gap-1.5">
       <div class="flex items-center justify-between">
        <label class="form-label mb-0"><?= esc(lang('MenuMng.field_parent')) ?></label>
        <span class="text-xs text-muted"><?= esc(lang('MenuMng.optional_badge')) ?></span>
       </div>
       <select x-model="activeForm.parent_id" @change="onParentHeaderChange()" aria-label="<?= esc(lang('MenuMng.field_parent'), 'attr') ?>" class="form-select text-sm">
        <option value=""><?= esc(lang('MenuMng.parent_none_option')) ?></option>
        <template x-for="h in headers.filter(hdr => Number(hdr.id) !== Number(activeForm.id))" :key="h.id">
         <option :value="String(h.id)" x-text="h.title"></option>
        </template>
       </select>
       <span class="form-help"><?= esc(lang('MenuMng.parent_none_hint')) ?></span>
      </div>

      <!-- Menu Title Input + Right-Side Language Toggle Button -->
      <div class="flex flex-col gap-2">
       <div class="flex items-center justify-between">
        <label class="form-label mb-0"><?= esc(lang('MenuMng.val_title')) ?> *</label>
        <a href="<?= esc(site_url('/menulangmng'), 'attr') ?>" class="text-xs font-semibold text-primary hover:underline inline-flex items-center gap-1">
         <i class="pi pi-globe text-xs"></i>
         <span><?= esc(lang('MenuMng.menu_lang_mng_btn')) ?></span>
        </a>
       </div>
       <div class="flex items-stretch gap-2">
        <input type="text" x-model="activeForm.title" @input="onPrimaryTitleInput()" maxlength="255" required placeholder="<?= esc(lang('MenuMng.title_placeholder'), 'attr') ?>" class="form-control flex-1 text-sm" />
        <button
         type="button"
         @click="showTitleLangs = !showTitleLangs"
         title="<?= esc(lang('MenuMng.lang_toggle_tooltip'), 'attr') ?>"
         aria-label="<?= esc(lang('MenuMng.lang_toggle_tooltip'), 'attr') ?>"
         :aria-expanded="showTitleLangs"
         :class="showTitleLangs ? 'bg-primary text-white border-primary' : 'bg-lightgray dark:bg-darkgray text-ld border-ld hover:border-primary/40'"
         class="inline-flex items-center justify-center gap-1.5 px-3 rounded-md border text-xs font-bold transition-all cursor-pointer shrink-0"
        >
         <i class="pi pi-globe text-sm"></i>
         <span x-text="filledLangCount + '/' + languages.length"></span>
         <i class="pi pi-chevron-down text-xs transition-transform duration-200" :class="showTitleLangs ? 'rotate-180' : ''"></i>
        </button>
       </div>
       <div x-show="showTitleLangs" x-cloak class="p-3 rounded-md border border-primary/20 bg-lightprimary/60 space-y-2">
        <span class="text-xs font-bold text-primary flex items-center gap-1.5">
         <i class="pi pi-language text-xs"></i>
         <span><?= esc(lang('MenuMng.lang_toggle_btn')) ?></span>
        </span>
        <template x-for="lang in languages" :key="lang.code">
         <div class="flex items-center gap-2">
          <span class="w-12 px-2 py-1 rounded-md bg-white dark:bg-dark border border-ld text-xs font-mono font-bold text-center uppercase text-ld shrink-0" x-text="lang.code"></span>
          <input
           type="text"
           x-model="activeForm.title_lang[lang.code]"
           @input="onLangTitleInput(lang.code)"
           maxlength="255"
           :placeholder="((lang.name && (lang.name[(document.documentElement.lang || 'tr').toLowerCase()] || lang.name.tr || lang.name.en)) || lang.code.toUpperCase()) + ' (' + lang.code.toUpperCase() + ')...'"
           class="form-control px-2.5 py-1.5 text-xs"
          />
         </div>
        </template>
        <p class="form-help leading-snug"><?= esc(lang('MenuMng.lang_inputs_hint')) ?></p>
       </div>
      </div>

      <!-- Controller & Route Picker -->
      <div x-show="activeForm.is_header == 0 || activeForm.header_type === 'direct'" class="surface-box space-y-3 p-3.5">
       <div class="flex flex-col gap-1">
        <div class="flex items-center justify-between">
         <label class="text-xs font-bold text-primary flex items-center gap-1.5">
          <i class="pi pi-cog text-xs"></i>
          <span><?= esc(lang('MenuMng.select_controller_step')) ?></span>
         </label>
         <span class="text-xs text-successemphasis dark:text-success font-medium flex items-center gap-1">
          <span class="w-1.5 h-1.5 rounded-full bg-success inline-block"></span>
          <span><?= esc(lang('MenuMng.used_in_menu_legend')) ?></span>
         </span>
        </div>
        <select x-model="selectedController" @change="onControllerChange()" aria-label="<?= esc(lang('MenuMng.select_controller_step'), 'attr') ?>" class="form-select text-sm font-mono">
         <option value=""><?= esc(lang('MenuMng.select_controller_placeholder')) ?></option>
         <template x-for="cName in Object.keys(controllerRoutesMap).sort((a, b) => a.localeCompare(b, 'tr'))" :key="cName">
          <option
           :value="cName"
           x-text="cName + (isControllerUsed(cName) ? ' (<?= esc(lang('MenuMng.in_menu_badge'), 'js') ?>)' : '')"
          ></option>
         </template>
        </select>
       </div>
       <div x-show="selectedController && availableRoutes.length > 0" class="flex flex-col gap-1 pt-1">
        <label class="text-xs font-bold text-primary flex items-center gap-1.5">
         <i class="pi pi-link text-xs"></i>
         <span><?= esc(lang('MenuMng.select_route_step')) ?></span>
        </label>
        <select x-model="selectedRoute" @change="onRouteSelect()" aria-label="<?= esc(lang('MenuMng.select_route_step'), 'attr') ?>" class="form-select text-sm font-mono">
         <option value=""><?= esc(lang('MenuMng.select_route_placeholder')) ?></option>
         <template x-for="r in availableRoutes" :key="r.path">
          <option
           :value="r.path"
           x-text="r.label + (isRouteUsed(r.path) ? ' (<?= esc(lang('MenuMng.in_menu_badge'), 'js') ?>)' : '')"
          ></option>
         </template>
        </select>
       </div>
      </div>

      <!-- Route Path Input -->
      <div x-show="activeForm.is_header == 0 || activeForm.header_type === 'direct'" class="flex flex-col gap-1.5">
       <label class="form-label mb-0"><?= esc(lang('MenuMng.field_route')) ?> *</label>
       <input type="text" x-model="activeForm.route_path" maxlength="255" :required="activeForm.is_header == 0 || activeForm.header_type === 'direct'" placeholder="<?= esc(lang('MenuMng.route_placeholder'), 'attr') ?>" class="form-control text-sm font-mono" />
       <span class="form-help"><?= esc(lang('MenuMng.route_helper_hint')) ?></span>
      </div>

      <!-- Icon Picker Field with Trigger Button -->
      <div class="flex flex-col gap-1.5">
       <label class="form-label mb-0"><?= esc(lang('MenuMng.field_icon')) ?></label>
       <div class="surface-box flex items-center gap-3 p-2.5">
        <div class="w-10 h-10 rounded-md bg-white dark:bg-dark border border-ld flex items-center justify-center text-primary shrink-0 shadow-xs">
         <i :class="mapToPrimeIcon(activeForm.icon)" class="text-xl"></i>
        </div>
        <div class="min-w-0 flex-1">
         <div class="text-xs font-mono font-bold text-ld truncate" x-text="activeForm.icon || '<?= esc(lang('MenuMng.no_icon_selected'), 'js') ?>'"></div>
         <div class="text-xs text-muted"><?= esc(lang('MenuMng.icon_picker_hint')) ?></div>
        </div>
        <button type="button" @click="iconModalOpen = true" class="btn-outline-sm shrink-0">
         <i class="pi pi-th-large text-xs text-primary"></i>
         <span><?= esc(lang('MenuMng.icon_library_btn')) ?></span>
        </button>
       </div>
      </div>

      <!-- Menu Color Selector & Live Sidebar Preview -->
      <div class="flex flex-col gap-2.5">
       <div class="flex items-center justify-between">
        <label class="form-label mb-0"><?= esc(lang('MenuMng.field_icon_color')) ?></label>
        <span :class="activeForm.icon_color ? 'badge-primary' : 'badge-neutral'" x-text="activeForm.icon_color ? '<?= esc(lang('MenuMng.color_custom_badge'), 'js') ?>' : '<?= esc(lang('MenuMng.color_default_badge'), 'js') ?>'"></span>
       </div>

       <div class="flex flex-wrap gap-2">
        <button type="button" :aria-pressed="!activeForm.icon_color" @click="activeForm.icon_color = ''" :class="!activeForm.icon_color ? 'theme-swatch-btn theme-swatch-btn-active' : 'theme-swatch-btn'">
         <span :class="['w-3 h-3 rounded-full shrink-0 ring-1 ring-black/10', getColorDotClass(defaultColorKey)]"></span>
         <span x-text="isSubMenuForm ? '<?= esc(lang('MenuMng.color_auto_parent'), 'js') ?>' : '<?= esc(lang('MenuMng.color_auto_module'), 'js') ?>'"></span>
        </button>
        <template x-for="pal in colorPalette" :key="pal.key">
         <button type="button" :aria-pressed="activeForm.icon_color === pal.key" @click="activeForm.icon_color = pal.key" :class="activeForm.icon_color === pal.key ? 'theme-swatch-btn theme-swatch-btn-active' : 'theme-swatch-btn'">
          <span :class="['w-3 h-3 rounded-full shrink-0', pal.dotCls]"></span>
          <span x-text="pal.label"></span>
         </button>
        </template>
       </div>

       <div class="surface-box p-3 space-y-2.5">
        <div class="flex items-center justify-between text-xs font-semibold text-muted">
         <span class="flex items-center gap-1.5">
          <i class="pi pi-eye text-xs text-primary"></i>
          <span><?= esc(lang('MenuMng.color_preview_title')) ?></span>
         </span>
        </div>

        <template x-if="!isSubMenuForm">
         <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
          <div class="space-y-1">
           <span class="block text-xs text-muted"><?= esc(lang('MenuMng.preview_main_unselected')) ?></span>
           <div :class="['w-full flex items-center gap-2.5 px-3 py-2 rounded-md text-xs', getPreviewMainBtnClasses(effectiveColorKey, false)]">
            <i :class="[mapToPrimeIcon(activeForm.icon), getPreviewMainIconClasses(effectiveColorKey, false), 'text-sm shrink-0']"></i>
            <span class="truncate" x-text="activeForm.title || '<?= esc(lang('MenuMng.level_main_header'), 'js') ?>'"></span>
           </div>
          </div>
          <div class="space-y-1">
           <span class="block text-xs text-muted"><?= esc(lang('MenuMng.preview_main_selected')) ?></span>
           <div :class="['w-full flex items-center gap-2.5 px-3 py-2 rounded-md text-xs', getPreviewMainBtnClasses(effectiveColorKey, true)]">
            <i :class="[mapToPrimeIcon(activeForm.icon), getPreviewMainIconClasses(effectiveColorKey, true), 'text-sm shrink-0']"></i>
            <span class="truncate" x-text="activeForm.title || '<?= esc(lang('MenuMng.level_main_header'), 'js') ?>'"></span>
           </div>
          </div>
         </div>
        </template>

        <template x-if="isSubMenuForm">
         <div class="space-y-2">
          <div class="space-y-1">
           <span class="block text-xs text-muted"><?= esc(lang('MenuMng.preview_parent_header')) ?></span>
           <div :class="['w-full flex items-center justify-between px-3 py-2 rounded-md text-xs', getPreviewMainBtnClasses(parentHeaderPreview.color, false)]">
            <div class="flex items-center gap-2.5 min-w-0">
             <i :class="[mapToPrimeIcon(parentHeaderPreview.icon), getPreviewMainIconClasses(parentHeaderPreview.color, false), 'text-sm shrink-0']"></i>
             <span class="truncate font-semibold" x-text="parentHeaderPreview.title"></span>
            </div>
            <i class="pi pi-chevron-down text-xs text-muted shrink-0"></i>
           </div>
          </div>
          <div class="ml-3 pl-3 border-l border-ld grid grid-cols-1 sm:grid-cols-2 gap-2">
           <div class="space-y-1">
            <span class="block text-xs text-muted"><?= esc(lang('MenuMng.preview_sub_unselected')) ?></span>
            <div :class="['flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs', getPreviewSubLinkClasses(effectiveColorKey, false)]">
             <i :class="[mapToPrimeIcon(activeForm.icon, 'pi pi-circle'), getPreviewSubIconClasses(effectiveColorKey, false), 'text-xs shrink-0']"></i>
             <span class="truncate" x-text="activeForm.title || '<?= esc(lang('MenuMng.level_sub_link'), 'js') ?>'"></span>
            </div>
           </div>
           <div class="space-y-1">
            <span class="block text-xs text-muted"><?= esc(lang('MenuMng.preview_sub_selected')) ?></span>
            <div :class="['flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs', getPreviewSubLinkClasses(effectiveColorKey, true)]">
             <i :class="[mapToPrimeIcon(activeForm.icon, 'pi pi-circle'), getPreviewSubIconClasses(effectiveColorKey, true), 'text-xs shrink-0']"></i>
             <span class="truncate" x-text="activeForm.title || '<?= esc(lang('MenuMng.level_sub_link'), 'js') ?>'"></span>
            </div>
           </div>
          </div>
         </div>
        </template>
       </div>
      </div>

      <!-- Shield Permission Selection -->
      <div class="flex flex-col gap-1.5">
       <label class="form-label mb-0"><?= esc(lang('MenuMng.field_permission')) ?></label>
       <select x-model="activeForm.permission_name" aria-label="<?= esc(lang('MenuMng.field_permission'), 'attr') ?>" class="form-select text-sm font-mono">
        <option value=""><?= esc(lang('MenuMng.permission_public_option')) ?></option>
        <template x-for="perm in availablePermissions" :key="perm.name || perm">
         <option :value="perm.name || perm" x-text="perm.name ? `${perm.name} (${perm.title})` : perm"></option>
        </template>
       </select>
       <span class="form-help"><?= esc(lang('MenuMng.permission_public_hint')) ?></span>
      </div>

      <!-- Sort Order & Active Status Row -->
      <div class="grid grid-cols-2 gap-3 pt-2">
       <div class="flex flex-col gap-1.5">
        <label class="form-label mb-0"><?= esc(lang('MenuMng.field_sort_order')) ?></label>
        <select x-model.number="activeForm.sort_order" aria-label="<?= esc(lang('MenuMng.field_sort_order'), 'attr') ?>" class="form-select text-sm font-mono">
         <template x-for="opt in sortOrderOptions" :key="opt.value">
          <option :value="opt.value" x-text="opt.label"></option>
         </template>
        </select>
       </div>
       <div class="flex flex-col gap-1.5 justify-end">
        <label class="surface-box flex items-center gap-2.5 p-2.5 cursor-pointer">
         <input type="checkbox" x-model="activeForm.is_active" :true-value="1" :false-value="0" :checked="activeForm.is_active == 1" class="form-check-input cursor-pointer" />
         <span class="text-xs font-semibold text-ld"><?= esc(lang('MenuMng.field_active')) ?></span>
        </label>
       </div>
      </div>
     </div>

     <!-- Pinned Footer Submit Bar -->
     <div class="px-5 py-3.5 border-t border-ld bg-lightgray/50 dark:bg-darkgray/30 flex items-center justify-between gap-2 shrink-0">
      <button type="button" @click="resetForm()" class="btn-outline-sm">
       <i class="pi pi-refresh text-xs"></i>
       <span><?= esc(lang('App.reset')) ?></span>
      </button>
      <button type="submit" :disabled="saving" class="btn-sm">
       <i class="pi text-xs" :class="saving ? 'pi-spin pi-spinner' : 'pi-check'"></i>
       <span x-text="saving ? '<?= esc(lang('MenuMng.btn_saving'), 'js') ?>' : '<?= esc(lang('MenuMng.btn_save'), 'js') ?>'"></span>
      </button>
     </div>
    </form>
   </div>

<script <?= csp_script_nonce() ?>>
    /**
     * Pure form, tree-collapse, and drag-and-drop helpers for the MenuMng Alpine view.
     */
    window.__MENUMNG_FORM_HELPERS__ = (function () {
        /** Writes primary title into active locale slot of `title_lang`. @param {Record<string, any>} form @returns {void} */
        function syncPrimaryTitle(form) {
            if (!form.title_lang || typeof form.title_lang !== 'object') {
                form.title_lang = {};
            }
            const cur = (document.documentElement.lang || 'tr').toLocaleLowerCase('tr');
            form.title_lang[cur] = form.title;
            if (!form.title_lang.tr) {
                form.title_lang.tr = form.title;
            }
        }

        /** Synchronizes localized title back into primary title field. @param {Record<string, any>} form @param {string} code @returns {void} */
        function syncLangTitle(form, code) {
            const cur = (document.documentElement.lang || 'tr').toLocaleLowerCase('tr');
            if (code === cur || (code === 'tr' && !form.title)) {
                form.title = (form.title_lang && form.title_lang[code]) || '';
            }
        }

        /** Updates preview default color and default sort order when parent header changes. @param {Record<string, any>} form @param {Array<Record<string, any>>} tree @returns {void} */
        function syncParentChange(form, tree) {
            const grp = (tree || []).find((g) => Number(g.header.id) === Number(form.parent_id));
            if (form.parent_id) {
                form.default_color = (grp && grp.header && grp.header.color) ? grp.header.color : 'brand';
            }
            if (!form.id) {
                form.sort_order = form.parent_id
                    ? ((grp && grp.items ? grp.items.length : 0) + 1)
                    : ((tree || []).length + 1);
            }
        }

        /** Applies suggested title, icon, color, and permission from route metadata. @param {Record<string, any>} form @param {Record<string, any>} routeObj @param {string} lastAutoTitle @returns {string} */
        function applyRouteSuggest(form, routeObj, lastAutoTitle) {
            if (!routeObj || form.id) {
                return lastAutoTitle;
            }
            let nextAuto = lastAutoTitle;
            if ((!form.title.trim() || form.title === lastAutoTitle) && routeObj.suggestedTitle) {
                form.title = routeObj.suggestedTitle;
                nextAuto = routeObj.suggestedTitle;
            }
            if (routeObj.suggestedIcon) {
                form.icon = routeObj.suggestedIcon;
            }
            if (routeObj.suggestedColor) {
                form.default_color = routeObj.suggestedColor;
            }
            if (routeObj.suggestedPermission !== undefined) {
                form.permission_name = routeObj.suggestedPermission || '';
            }
            return nextAuto;
        }

        /** Checks whether a menu item references an uninstalled module or unknown route. @param {Record<string, any>} item @param {boolean} hasRouteMap @param {Set<string>} knownSet @returns {boolean} */
        function isRouteBroken(item, hasRouteMap, knownSet) {
            if (!item) {
                return false;
            }
            if (item.module_available === false) {
                return true;
            }
            if (!hasRouteMap || !item.route_path) {
                return false;
            }
            return !knownSet.has(item.route_path.trim().replace(/\/+$/, '') || '/');
        }

        /** Builds collapse-all map for group headers. @param {Array<Record<string, any>>} tree @param {boolean} targetState @returns {Record<number, boolean>} */
        function buildCollapseMap(tree, targetState) {
            const next = {};
            (tree || []).forEach((g) => {
                if (g.header.is_header == 1 && !g.header.route_path) {
                    next[g.header.id] = targetState;
                }
            });
            return next;
        }

        /** Reorders root header group in place. @param {Array<Record<string, any>>} tree @param {number|null} fromIndex @param {number|null} toIndex @returns {boolean} */
        function reorderHeader(tree, fromIndex, toIndex) {
            if (!Array.isArray(tree) || fromIndex === null || toIndex === null || fromIndex === toIndex) {
                return false;
            }
            const movedGroup = tree.splice(fromIndex, 1)[0];
            if (!movedGroup) {
                return false;
            }
            tree.splice(toIndex, 0, movedGroup);
            return true;
        }

        /** Moves a sub-item inside `tree` and updates `parent_id`. @param {Array<Record<string, any>>} tree @param {number} srcG @param {number} srcI @param {number} targetG @param {number|null} targetI @returns {boolean} */
        function relocateSubItem(tree, srcG, srcI, targetG, targetI) {
            if (!Array.isArray(tree) || !tree[srcG] || !tree[srcG].items || !tree[targetG]) {
                return false;
            }
            const [movedItem] = tree[srcG].items.splice(srcI, 1);
            if (!movedItem) {
                return false;
            }
            movedItem.parent_id = tree[targetG].header.id;
            const targetItems = tree[targetG].items || [];
            if (targetI === null || targetI === undefined) {
                targetItems.push(movedItem);
            } else {
                targetItems.splice(targetI, 0, movedItem);
            }
            tree[targetG].items = targetItems;
            return true;
        }

        /** Creates a pre-populated create form for a new header or child item. @param {Record<string, any>|null} header @param {Array<Record<string, any>>} tree @param {Function} createBlank @returns {Record<string, any>} */
        function buildCreateItemForm(header, tree, createBlank) {
            let nextOrder = (tree || []).length + 1;
            let defColor = 'brand';
            if (header) {
                const grp = (tree || []).find((g) => Number(g.header.id) === Number(header.id));
                nextOrder = (grp && grp.items ? grp.items.length : 0) + 1;
                defColor = header.color || 'brand';
            }
            const nextForm = createBlank(nextOrder);
            nextForm.parent_id = header ? String(header.id) : '';
            nextForm.default_color = defColor;
            return nextForm;
        }

        /** Executes active/passive row toggle with busy lock and rollback on error. @param {Record<string, any>} ctx @param {Record<string, any>} item @param {Record<string, string>} L @param {Record<string, any>} H @returns {Promise<void>} */
        async function runToggleStatus(ctx, item, L, H) {
            if (!ctx.canAction || !item || !item.id || ctx.togglingIds[item.id]) {
                return;
            }
            const prevActive = Number(item.is_active);
            ctx.togglingIds = { ...ctx.togglingIds, [item.id]: true };
            try {
                const data = await ctx.requestJson(`${ctx.urls.active}${item.id}`, {});
                if (data.redirected) {
                    return;
                }
                if (data.success) {
                    item.is_active = data.is_active;
                    if (data.updated_at) {
                        item.updated_at = data.updated_at;
                    }
                    if (Number(ctx.activeForm.id) === Number(item.id)) {
                        ctx.activeForm.is_active = data.is_active;
                        if (data.updated_at) {
                            ctx.activeForm.updated_at = data.updated_at;
                        }
                        ctx.savedFormSnapshot = H.serializeForm(ctx.activeForm);
                    }
                    ctx.applyServerTreePayload(data);
                    ctx.addToast('success', L.toastStatus || 'Status', data.message || L.statusUpdated);
                    window.dispatchEvent(new CustomEvent('menu-tree-updated'));
                } else {
                    item.is_active = prevActive;
                    ctx.addToast('error', L.toastError || 'Error', data.message || L.statusFailed);
                }
            } catch {
                item.is_active = prevActive;
                ctx.addToast('error', L.toastError || 'Error', L.connError);
            } finally {
                const next = { ...ctx.togglingIds };
                delete next[item.id];
                ctx.togglingIds = next;
            }
        }

        /** Executes save/update form request with busy lock. @param {Record<string, any>} ctx @param {Record<string, string>} L @param {Record<string, any>} H @returns {Promise<void>} */
        async function runSaveForm(ctx, L, H) {
            if (!ctx.canAction || ctx.saving) {
                return;
            }
            if (!ctx.activeForm.title.trim()) {
                ctx.showFeedback(L.titleRequired, 'error');
                return;
            }
            ctx.saving = true;
            ctx.feedbackMsg = '';
            const wasUpdate = Boolean(ctx.activeForm.id);
            const payload = H.buildSavePayload(ctx.activeForm);
            const targetUrl = ctx.activeForm.id ? `${ctx.urls.update}${ctx.activeForm.id}` : ctx.urls.save;
            try {
                const data = await ctx.requestJson(targetUrl, payload);
                if (data.redirected) {
                    return;
                }
                if (data.success) {
                    ctx.applyServerTreePayload(data);
                    ctx.applyResetForm();
                    ctx.showFeedback(data.message || (wasUpdate ? L.updated : (L.created || L.updated)), 'success');
                    window.dispatchEvent(new CustomEvent('menu-tree-updated'));
                } else {
                    ctx.showFeedback(data.message || L.saveError, 'error');
                    document.querySelector('main')?.scrollTo({ top: 0, behavior: 'smooth' });
                }
            } catch {
                ctx.showFeedback(L.connError, 'error');
                document.querySelector('main')?.scrollTo({ top: 0, behavior: 'smooth' });
            } finally {
                ctx.saving = false;
            }
        }

        /** Executes delete endpoint inside busy lock and resets editor if deleted item was active. @param {Record<string, any>} ctx @param {Record<string, string>} L @returns {Promise<void>} */
        async function runDeleteItem(ctx, L) {
            if (!ctx.canAction || !ctx.deleteTargetId || ctx.isDeleting) {
                return;
            }
            const id = ctx.deleteTargetId;
            ctx.isDeleting = true;
            try {
                const data = await ctx.requestJson(`${ctx.urls.delete}${id}`, {});
                if (data.redirected) {
                    return;
                }
                ctx.deleteModalOpen = false;
                if (data.success) {
                    ctx.applyServerTreePayload(data);
                    if (ctx.activeForm.id == id) {
                        ctx.applyResetForm();
                    }
                    ctx.addToast('success', L.toastDeleted || 'Deleted', data.message || L.deleted);
                    window.dispatchEvent(new CustomEvent('menu-tree-updated'));
                } else {
                    ctx.addToast('error', L.toastError || 'Error', data.message || L.deleteFailed);
                }
            } catch {
                ctx.deleteModalOpen = false;
                ctx.addToast('error', L.toastError || 'Error', L.deleteError);
            } finally {
                ctx.isDeleting = false;
            }
        }

        return {
            syncPrimaryTitle, syncLangTitle, syncParentChange, applyRouteSuggest,
            isRouteBroken, buildCollapseMap, reorderHeader, relocateSubItem,
            buildCreateItemForm, runToggleStatus, runSaveForm, runDeleteItem
        };
    })();
</script>
