<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>
<?= $this->section('title') ?><?= esc(lang('MenuMng.title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>
<?= $this->section('content') ?>

<?php
/**
 * MenuMng — Dual-Engine View Template (`usermng/menu/index.php`)
 *
 * - Vue Mode  : Includes `usermng/menu/content.php`
 * - HTML Mode : Renders the HTML + Alpine.js view + `usermng/menu/script.php`
 *
 * - Called By : `Modules\MenuMng\Controllers\MenuMngController`
 *
 * @var \CodeIgniter\View\View           $this
 * @var string|null                      $frontendEngine
 * @var string                           $viewFolder
 * @var string                           $subViewFolder
 * @var string|null                      $siteTitle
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
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
 <?= $this->include("Modules\\MenuMng\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
 <!-- X-CSRF-TOKEN synchronized via usermng/menu/script -->
 <?= $this->include('Modules\MenuMng\Views\usermng\menu\script') ?>
 <div class="py-1 space-y-5 font-sans text-ld select-text" x-data="menuMngState">
  <!-- Page Header & Breadcrumb (100% Vue Parity) -->
  <div class="page-header">
   <div>
    <h1 class="page-title">
     <div class="section-icon-box"><i class="pi pi-bars text-base"></i></div>
     <span><?= esc(lang('MenuMng.title')) ?></span>
    </h1>
    <nav class="mt-1">
     <ol class="breadcrumb">
      <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link inline-flex items-center gap-1.5"><i class="pi pi-home text-xs"></i><span><?= esc(lang('App.home')) ?></span></a></li>
      <li class="text-muted">/</li>
      <li><span><?= esc(lang('MenuMng.manifest.menu_header')) ?></span></li>
      <li class="text-muted">/</li>
      <li class="text-ld font-medium"><?= esc(lang('MenuMng.breadcrumb')) ?></li>
     </ol>
    </nav>
   </div>
   <div class="flex items-center gap-2">
    <span x-show="!canAction" x-cloak class="badge-warning inline-flex items-center gap-1.5" title="<?= esc(lang('MenuMng.readonly_reason'), 'attr') ?>">
     <i class="pi pi-lock text-xs"></i>
     <span><?= esc(lang('MenuMng.readonly_badge')) ?></span>
    </span>
    <a href="<?= esc(site_url('/menulangmng'), 'attr') ?>" class="btn">
     <i class="pi pi-globe text-xs"></i>
     <span><?= esc(lang('MenuMng.menu_lang_mng_btn')) ?></span>
    </a>
   </div>
  </div>

  <!-- Read-Only Access Notice -->
  <div x-show="!canAction" x-cloak class="alert-info">
   <i class="pi pi-info-circle text-base shrink-0"></i>
   <span><?= esc(lang('MenuMng.readonly_reason')) ?></span>
  </div>

  <?php if (session()->getFlashdata('error')): ?>
   <div class="alert-error font-semibold">
    <i class="pi pi-exclamation-triangle text-base shrink-0"></i>
    <span><?= esc((string) session()->getFlashdata('error')) ?></span>
   </div>
  <?php endif; ?>
  <?php if (session()->getFlashdata('success')): ?>
   <div class="alert-success font-semibold">
    <i class="pi pi-check-circle text-base shrink-0"></i>
    <span><?= esc((string) session()->getFlashdata('success')) ?></span>
   </div>
  <?php endif; ?>

  <!-- Inline Feedback Banner -->
  <div x-show="feedbackMsg" x-cloak :class="feedbackType === 'success' ? 'alert-success' : 'alert-error'" class="items-center justify-between font-semibold">
   <div class="flex items-center gap-2.5">
    <i :class="feedbackType === 'success' ? 'pi pi-check-circle' : 'pi pi-exclamation-triangle'" class="text-base"></i>
    <span x-text="feedbackMsg"></span>
   </div>
   <button type="button" @click="feedbackMsg = ''" aria-label="<?= esc(lang('MenuMng.btn_close'), 'attr') ?>" class="opacity-70 hover:opacity-100 cursor-pointer">
    <i class="pi pi-times text-xs"></i>
   </button>
  </div>

  <!-- Level-1 Navigation Tabs -->
  <nav x-show="canViewDetails" x-cloak role="tablist" class="tab-bar">
   <button type="button" role="tab" :aria-selected="activeTab === 'tree'" @click="setActiveTab('tree')" :class="activeTab === 'tree' ? 'tab-item-active' : ''" class="tab-item">
    <i class="pi pi-sitemap text-xs"></i>
    <span><?= esc(lang('MenuMng.tab_tree')) ?></span>
   </button>
   <button type="button" role="tab" :aria-selected="activeTab === 'audit'" @click="setActiveTab('audit')" :class="activeTab === 'audit' ? 'tab-item-active' : ''" class="tab-item">
    <i class="pi pi-history text-xs"></i>
    <span><?= esc(lang('MenuMng.tab_audit')) ?></span>
    <span class="badge-pill-primary" x-text="(auditLogs || []).length"></span>
   </button>
  </nav>

  <!-- Tab 1: Split-Pane Tree & Pinned Editor -->
  <div x-show="activeTab === 'tree'" class="grid grid-cols-1 lg:grid-cols-3 gap-6 lg:h-[calc(100vh-14.5rem)] lg:min-h-[540px]">
   <div :class="canAction ? 'lg:col-span-2' : 'lg:col-span-3'" class="card p-0 flex flex-col lg:h-full lg:min-h-0 overflow-hidden">
    <div class="p-5 pb-3.5 border-b border-ld space-y-3 shrink-0">
     <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
       <h3 class="text-base font-bold text-ld flex items-center gap-2">
        <i class="pi pi-bars text-primary"></i>
        <span><?= esc(lang('MenuMng.tree_title')) ?></span>
       </h3>
       <p class="text-xs text-muted flex flex-wrap items-center gap-2 mt-0.5">
        <span><?= esc(lang('MenuMng.tree_desc')) ?></span>
        <span x-show="canAction && !isSearchingTree" class="badge-primary">
         <i class="pi pi-arrows-alt text-xs"></i>
         <span><?= esc(lang('MenuMng.drag_drop')) ?></span>
        </span>
        <span x-show="canAction && isSearchingTree" x-cloak class="badge-warning">
         <i class="pi pi-info-circle text-xs"></i>
         <span><?= esc(lang('MenuMng.reorder_disabled_while_searching')) ?></span>
        </span>
       </p>
      </div>
      <div x-show="canAction" class="flex items-center gap-2">
       <button type="button" @click="openCreateHeader()" class="btn-sm">
        <i class="pi pi-plus text-xs"></i>
        <span><?= esc(lang('MenuMng.new_main_header')) ?></span>
       </button>
       <button type="button" @click="openCreateItem(null)" class="btn-outline-sm">
        <i class="pi pi-plus text-xs text-primary"></i>
        <span><?= esc(lang('MenuMng.new_menu_item')) ?></span>
       </button>
      </div>
     </div>

     <!-- Quick Tree Search & Collapse/Expand All -->
     <div class="surface-box flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5 p-2.5">
      <div class="relative flex-1">
       <i class="pi pi-search input-icon-left"></i>
       <input type="text" x-model="treeSearchQuery" placeholder="<?= esc(lang('MenuMng.tree_search_placeholder'), 'attr') ?>" aria-label="<?= esc(lang('MenuMng.tree_search_placeholder'), 'attr') ?>" class="form-control pl-8 pr-8 py-1.5 text-xs" />
       <button x-show="treeSearchQuery" type="button" @click="treeSearchQuery = ''" aria-label="<?= esc(lang('App.reset'), 'attr') ?>" class="input-icon-right hover:text-ld cursor-pointer">
        <i class="pi pi-times text-xs"></i>
       </button>
      </div>
      <button type="button" @click="toggleCollapseAll()" class="btn-outline-sm font-semibold shrink-0">
       <i :class="areAllCollapsed ? 'pi pi-angle-double-down' : 'pi pi-angle-double-up'" class="text-xs text-primary"></i>
       <span x-text="areAllCollapsed ? '<?= esc(lang('MenuMng.expand_all'), 'js') ?>' : '<?= esc(lang('MenuMng.collapse_all'), 'js') ?>'"></span>
      </button>
     </div>
    </div>

    <div id="menu-tree-scroll" class="flex-1 overflow-y-auto min-h-0 max-h-[65vh] lg:max-h-none p-5 pt-4 space-y-4 custom-scrollbar">
     <template x-for="(group, gIndex) in menuTree" :key="group.header.id">
      <div
       x-show="isGroupVisible(group)"
       :draggable="canAction && !savingReorder && !isSearchingTree"
       @dragstart="onHeaderDragStart($event, gIndex)"
       @dragover.prevent="onHeaderDragOver($event, gIndex)"
       @dragleave="onHeaderDragLeave($event, gIndex)"
       @drop="onHeaderDrop($event, gIndex)"
       @dragend="onHeaderDragEnd()"
       :class="[
        'rounded-md border transition-all duration-200 overflow-hidden',
        activeForm.id == group.header.id ? 'ring-2 ring-primary border-primary bg-lightprimary/40' : '',
        draggedHeaderIndex === gIndex ? 'opacity-40 border-dashed border-primary bg-lightprimary/40' : 'border-ld bg-lightgray/50 dark:bg-darkgray/30',
        dragOverHeaderIndex === gIndex && draggedHeaderIndex !== gIndex ? 'ring-2 ring-primary border-primary bg-lightprimary/50' : ''
       ]"
      >
       <div class="p-3.5 bg-lightgray/80 dark:bg-darkgray/80 flex flex-wrap sm:flex-nowrap items-center justify-between gap-3 border-b border-ld">
        <div class="flex flex-wrap items-center gap-2 min-w-0">
         <div x-show="canAction && !isSearchingTree" class="cursor-grab active:cursor-grabbing text-muted hover:text-primary p-1 rounded hover:bg-lightgray dark:hover:bg-darkgray transition-colors shrink-0" title="<?= esc(lang('MenuMng.drag_header_tooltip'), 'attr') ?>">
          <i class="pi pi-bars text-sm"></i>
         </div>
         <template x-if="group.header.is_header == 1 && !group.header.route_path">
          <button
           type="button"
           @click.stop="toggleGroupCollapse(group.header.id)"
           class="w-6 h-6 rounded-md flex items-center justify-center text-muted hover:text-primary hover:bg-lightgray dark:hover:bg-darkgray transition cursor-pointer shrink-0"
           :title="isGroupCollapsed(group.header.id) ? '<?= esc(lang('MenuMng.expand_group'), 'js') ?>' : '<?= esc(lang('MenuMng.collapse_group'), 'js') ?>'"
           :aria-label="isGroupCollapsed(group.header.id) ? '<?= esc(lang('MenuMng.expand_group'), 'js') ?>' : '<?= esc(lang('MenuMng.collapse_group'), 'js') ?>'"
           :aria-expanded="!isGroupCollapsed(group.header.id)"
          >
           <i class="pi pi-chevron-down text-xs transition-transform duration-200" :class="isGroupCollapsed(group.header.id) ? '-rotate-90' : ''"></i>
          </button>
         </template>
         <div :class="['w-7 h-7 rounded-md flex items-center justify-center shrink-0', getTreeIconBoxClasses(group.header.color)]">
          <i :class="mapToPrimeIcon(group.header.icon)" class="text-sm"></i>
         </div>
         <span class="badge-neutral font-mono" x-text="'<?= esc(lang('MenuMng.order_prefix'), 'js') ?>: ' + group.header.sort_order"></span>
         <h4 class="font-bold text-sm text-ld uppercase tracking-wider truncate" x-text="group.header.title"></h4>
         <template x-if="group.header.is_header == 1 && !group.header.route_path">
          <span class="badge-neutral" x-text="(group.items || []).length + ' <?= esc(lang('MenuMng.sub_menus_count'), 'js') ?>'"></span>
         </template>
         <template x-if="group.header.is_header == 0">
          <span class="badge-warning"><?= esc(lang('MenuMng.standalone_item_badge')) ?></span>
         </template>
         <template x-if="group.header.route_path">
          <span class="badge-primary font-mono" title="<?= esc(lang('MenuMng.header_type_direct'), 'attr') ?>">
           <i class="pi pi-link text-xs mr-1"></i><span x-text="group.header.route_path"></span>
          </span>
         </template>
         <template x-if="group.header.permission_name">
          <span class="badge-warning font-mono"><i class="pi pi-lock text-xs"></i><span x-text="group.header.permission_name"></span></span>
         </template>
         <template x-if="isRouteBroken(group.header)">
          <span class="badge-warning" title="<?= esc(lang('MenuMng.broken_route_tooltip'), 'attr') ?>">
           <i class="pi pi-exclamation-triangle text-xs"></i>
           <span><?= esc(lang('MenuMng.broken_route_badge')) ?></span>
          </span>
         </template>
         <template x-if="activeForm.id == group.header.id">
          <span class="badge-pill-primary animate-pulse"><?= esc(lang('MenuMng.editing_badge')) ?></span>
         </template>
         <button
          type="button"
          role="switch"
          :aria-checked="group.header.is_active == 1"
          :aria-label="`${group.header.title} — <?= esc(lang('MenuMng.toggle_status_tooltip'), 'js') ?>`"
          :disabled="!canAction || Boolean(togglingIds[group.header.id])"
          @click.stop="toggleActiveStatus(group.header)"
          :class="[
           group.header.is_active == 1 ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border-error/30',
           canAction ? 'cursor-pointer hover:opacity-80' : 'cursor-default'
          ]"
          class="px-2.5 py-0.5 rounded-full text-xs font-bold border inline-flex items-center gap-1 transition"
          :title="canAction ? '<?= esc(lang('MenuMng.toggle_status_tooltip'), 'js') ?>' : readonlyReasonTooltip()"
         >
          <i x-show="togglingIds[group.header.id]" class="pi pi-spin pi-spinner text-xs" x-cloak></i>
          <span x-show="!togglingIds[group.header.id]" :class="group.header.is_active == 1 ? 'bg-success' : 'bg-error'" class="w-1.5 h-1.5 rounded-full"></span>
          <span x-text="group.header.is_active == 1 ? '<?= esc(lang('App.active'), 'js') ?>' : '<?= esc(lang('App.passive'), 'js') ?>'"></span>
         </button>
        </div>
        <div x-show="canAction" class="table-actions shrink-0">
         <template x-if="group.header.is_header == 1 && !group.header.route_path">
          <button type="button" @click="openCreateItem(group.header)" class="btn-outline-sm" title="<?= esc(lang('MenuMng.add_sub_menu_tooltip'), 'attr') ?>">
           <i class="pi pi-plus-circle text-xs text-primary"></i>
           <span><?= esc(lang('MenuMng.sub_item')) ?></span>
          </button>
         </template>
         <button type="button" @click="editItem(group.header)" class="btn-action-edit" title="<?= esc(lang('App.edit'), 'attr') ?>" :aria-label="`<?= esc(lang('App.edit'), 'js') ?>: ${group.header.title}`">
          <i class="pi pi-pencil text-xs"></i>
         </button>
         <button type="button" @click="deleteMenuItem(group.header.id, group.header.title)" class="btn-action-delete" :title="group.header.is_header == 1 ? '<?= esc(lang('MenuMng.delete_header_tooltip'), 'js') ?>' : '<?= esc(lang('MenuMng.delete_item_tooltip'), 'js') ?>'" :aria-label="`<?= esc(lang('MenuMng.btn_delete'), 'js') ?>: ${group.header.title}`">
          <i class="pi pi-trash text-xs"></i>
         </button>
        </div>
       </div>

       <template x-if="group.header.is_header == 1 && !group.header.route_path">
        <div x-show="!isGroupCollapsed(group.header.id)" class="p-3 space-y-2 min-h-[48px] bg-white dark:bg-dark" @dragover.prevent @drop.stop="onSubitemAreaDrop($event, gIndex)">
         <template x-if="!group.items || group.items.length === 0">
          <div class="text-center py-4 text-xs text-muted border border-dashed border-ld rounded-md">
           <?= esc(lang('MenuMng.no_sub_items')) ?>
          </div>
         </template>
         <template x-for="(subItem, iIndex) in getFilteredSubItems(group)" :key="subItem.id">
          <div
           :draggable="canAction && !savingReorder && !isSearchingTree"
           @dragstart.stop="onItemDragStart($event, gIndex, iIndex)"
           @dragover.prevent.stop="onItemDragOver($event, gIndex, iIndex)"
           @dragleave.stop="onItemDragLeave($event, gIndex, iIndex)"
           @drop.prevent.stop="onItemDrop($event, gIndex, iIndex)"
           @dragend.stop="onItemDragEnd()"
           :class="[
            'p-2.5 rounded-md border flex flex-wrap sm:flex-nowrap items-center justify-between gap-3 transition-all duration-200',
            activeForm.id == subItem.id ? 'ring-2 ring-primary border-primary bg-lightprimary/50' : '',
            (draggedSubItemInfo && draggedSubItemInfo.gIndex === gIndex && draggedSubItemInfo.iIndex === iIndex) ? 'opacity-40 border-dashed border-primary bg-lightprimary/40' : 'border-ld hover:border-primary/40 bg-white dark:bg-dark',
            (dragOverSubItemInfo && dragOverSubItemInfo.gIndex === gIndex && dragOverSubItemInfo.iIndex === iIndex) ? 'ring-2 ring-primary border-primary bg-lightprimary/50' : ''
           ]"
          >
           <div class="flex items-center gap-3 min-w-0">
            <div x-show="canAction && !isSearchingTree" class="cursor-grab active:cursor-grabbing text-muted hover:text-primary p-1 rounded hover:bg-lightgray dark:hover:bg-darkgray transition-colors shrink-0" title="<?= esc(lang('MenuMng.drag_subitem_tooltip'), 'attr') ?>">
             <i class="pi pi-bars text-xs"></i>
            </div>
            <div :class="['w-8 h-8 rounded-md flex items-center justify-center shrink-0', getTreeIconBoxClasses(subItem.color || group.header.color)]">
             <i :class="mapToPrimeIcon(subItem.icon)" class="text-sm"></i>
            </div>
            <div class="min-w-0">
             <div class="flex flex-wrap items-center gap-2">
              <span class="font-semibold text-sm text-ld truncate" x-text="subItem.title"></span>
              <template x-if="subItem.permission_name">
               <span class="badge-secondary font-mono" x-text="subItem.permission_name"></span>
              </template>
              <template x-if="isRouteBroken(subItem)">
               <span class="badge-warning" title="<?= esc(lang('MenuMng.broken_route_tooltip'), 'attr') ?>">
                <i class="pi pi-exclamation-triangle text-xs"></i>
                <span><?= esc(lang('MenuMng.broken_route_badge')) ?></span>
               </span>
              </template>
              <template x-if="activeForm.id == subItem.id">
               <span class="badge-pill-primary animate-pulse"><?= esc(lang('MenuMng.editing_badge')) ?></span>
              </template>
             </div>
             <div class="text-xs font-mono text-muted truncate mt-0.5" x-text="subItem.route_path || '-'"></div>
            </div>
           </div>
           <div class="flex items-center gap-2 shrink-0">
            <span class="text-xs font-mono text-muted px-1.5" x-text="'<?= esc(lang('MenuMng.order_prefix'), 'js') ?>: ' + subItem.sort_order"></span>
            <button
             type="button"
             role="switch"
             :aria-checked="subItem.is_active == 1"
             :aria-label="`${subItem.title} — <?= esc(lang('MenuMng.toggle_status_tooltip'), 'js') ?>`"
             :disabled="!canAction || Boolean(togglingIds[subItem.id])"
             @click.stop="toggleActiveStatus(subItem)"
             :class="[
              subItem.is_active == 1 ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border-error/30',
              canAction ? 'cursor-pointer hover:opacity-80' : 'cursor-default'
             ]"
             class="px-2.5 py-0.5 rounded-full text-xs font-bold border inline-flex items-center gap-1 transition"
             :title="canAction ? '<?= esc(lang('MenuMng.toggle_status_tooltip'), 'js') ?>' : readonlyReasonTooltip()"
            >
             <i x-show="togglingIds[subItem.id]" class="pi pi-spin pi-spinner text-xs" x-cloak></i>
             <span x-show="!togglingIds[subItem.id]" :class="subItem.is_active == 1 ? 'bg-success' : 'bg-error'" class="w-1.5 h-1.5 rounded-full"></span>
             <span x-text="subItem.is_active == 1 ? '<?= esc(lang('App.active'), 'js') ?>' : '<?= esc(lang('App.passive'), 'js') ?>'"></span>
            </button>
            <div x-show="canAction" class="table-actions">
             <button type="button" @click="editItem(subItem)" class="btn-action-edit" title="<?= esc(lang('App.edit'), 'attr') ?>" :aria-label="`<?= esc(lang('App.edit'), 'js') ?>: ${subItem.title}`">
              <i class="pi pi-pencil text-xs"></i>
             </button>
             <button type="button" @click="deleteMenuItem(subItem.id, subItem.title)" class="btn-action-delete" title="<?= esc(lang('MenuMng.btn_delete'), 'attr') ?>" :aria-label="`<?= esc(lang('MenuMng.btn_delete'), 'js') ?>: ${subItem.title}`">
              <i class="pi pi-trash text-xs"></i>
             </button>
            </div>
           </div>
          </div>
         </template>
        </div>
       </template>
      </div>
     </template>
     <div x-show="!hasVisibleMenuGroups" x-cloak class="empty-state">
      <i class="pi pi-inbox text-2xl opacity-50"></i>
      <p><?= esc(lang('App.no_records')) ?></p>
     </div>
    </div>
   </div>

   <?= $this->include('Modules\MenuMng\Views\usermng\menu\editor_panel') ?>
  </div>

  <?= $this->include('Modules\MenuMng\Views\usermng\menu\modals_and_audit') ?>
 </div>
<?php endif; ?>
<?= $this->endSection() ?>
