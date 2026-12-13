<?php
/**
 * ============================================================================
 * ModuleMng — Full-Width Module Edit Workspace (`modulemng/edit/index.php`)
 * ============================================================================
 * Included By: `Modules\ModuleMng\Views\modulemng\index`
 *
 * @var \CodeIgniter\View\View $this
 * @var bool|null              $canAction
 * @var bool|null              $canViewDetails
 * @var bool|null              $canAccessMenuMng
 * @var bool|null              $canAccessUserMng
 */
$canAction        = ! empty($canAction);
$canViewDetails   = ! empty($canViewDetails);
$canAccessMenuMng = ! empty($canAccessMenuMng);
$canAccessUserMng = ! empty($canAccessUserMng);
?>
<!-- FULL-WIDTH MODULE MANAGEMENT & EDIT WORKSPACE -->
<div x-show="activeTab === 'modules' && editModal.open" x-cloak class="space-y-6">
 <!-- Top Header & Quick Action Bar -->
 <div class="card card-body p-5 sm:p-6 space-y-5">
  <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
   <div class="flex items-start sm:items-center gap-4">
    <button type="button" @click="closeEditModal()" class="btn-outline-sm shrink-0"><i class="pi pi-arrow-left text-xs"></i><span><?= esc(lang('ModuleMng.back_to_list_btn')) ?></span></button>
    <div class="w-12 h-12 rounded-md bg-lightprimary text-primary flex items-center justify-center border border-primary/20 shrink-0"><i :class="editModal.icon || 'pi pi-box'" class="text-lg"></i></div>
    <div>
     <div class="flex items-center gap-2 flex-wrap">
      <h2 class="text-base font-bold text-ld" x-text="editModal.title || editModal.name"></h2>
      <span class="badge-neutral font-mono" x-text="'v' + editModal.version"></span>
      <span class="badge-primary font-mono" x-text="'app/Modules/' + editModal.name"></span>
      <template x-if="editModal.isCore">
       <span class="badge-warning"><i class="pi pi-lock text-xs mr-0.5"></i> <?= esc(lang('ModuleMng.core_badge')) ?></span>
      </template>
     </div>
     <p class="text-xs text-muted mt-1" x-text="editModal.description || '<?= esc(lang('ModuleMng.edit_modal_subtitle'), 'js') ?>'"></p>
    </div>
   </div>
   <div class="flex flex-wrap items-center gap-2.5">
    <template x-if="!editModal.isCore && canAction && (!editModal.enabled || canControlProtected(editModal.key))">
     <button type="button" @click="window.toggleModuleStatus(editModal.key, !editModal.enabled, $el)" :class="editModal.enabled ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'" class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-md border text-xs font-bold transition cursor-pointer"><span :class="editModal.enabled ? 'bg-success' : 'bg-darklink'" class="w-2 h-2 rounded-full"></span><span x-text="editModal.enabled ? '<?= esc(lang('ModuleMng.active_deactivate'), 'js') ?>' : '<?= esc(lang('ModuleMng.passive_activate'), 'js') ?>'"></span></button>
    </template>
    <template x-if="!editModal.isCore && (!canAction || (editModal.enabled && !canControlProtected(editModal.key)))">
     <span :class="editModal.enabled ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'" title="<?= esc(lang('ModuleMng.readonly_reason'), 'attr') ?>" class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-md border text-xs font-bold"><span :class="editModal.enabled ? 'bg-success' : 'bg-darklink'" class="w-2 h-2 rounded-full"></span><span x-text="editModal.enabled ? '<?= esc(lang('ModuleMng.active'), 'js') ?>' : '<?= esc(lang('ModuleMng.passive'), 'js') ?>'"></span></span>
    </template>
    <template x-if="canAction && !editModal.isCore && !editModal.enabled && canControlProtected(editModal.key)">
     <button type="button" @click="window.uninstallModuleSetup(editModal.key, $el, $data)" class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-md border border-error/30 bg-lighterror dark:bg-darkerror hover:bg-error text-erroremphasis dark:text-error hover:text-white text-xs font-bold transition cursor-pointer" title="<?= esc(lang('ModuleMng.uninstall_hint'), 'attr') ?>"><i class="pi pi-trash text-xs"></i><span><?= esc(lang('ModuleMng.uninstall_btn')) ?></span></button>
    </template>
    <template x-if="canAction && editModal.subTab === 'info'">
     <button type="button" :disabled="editModal.saving || !editModal.title.trim()" @click="window.saveModuleInfoModal($data)" class="btn-sm"><i :class="editModal.saving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc(lang('ModuleMng.save_info_btn')) ?></span></button>
    </template>
   </div>
  </div>
  <!-- Sub-Tabs Navigation -->
  <div class="pt-4 border-t border-ld">
   <nav class="sub-tab-bar" role="tablist">
    <button type="button" role="tab" :aria-selected="editModal.subTab === 'info'" @click="setEditSubTab('info')" :class="editModal.subTab === 'info' ? 'sub-tab-item-active' : ''" class="sub-tab-item"><i class="pi pi-id-card text-xs"></i><span>1. <?= esc(lang('ModuleMng.subtab_info_title')) ?></span></button>
    <button type="button" role="tab" :aria-selected="editModal.subTab === 'ui'" @click="setEditSubTab('ui')" :class="editModal.subTab === 'ui' ? 'sub-tab-item-active' : ''" class="sub-tab-item"><i class="pi pi-th-large text-xs"></i><span>2. <?= esc(lang('ModuleMng.coltab_ui')) ?></span><span class="badge-primary font-mono" x-text="((editModal.capabilities && editModal.capabilities.userPages) ? editModal.capabilities.userPages.length : 0) + ' <?= esc(lang('ModuleMng.page_unit'), 'js') ?>'"></span></button>
    <?php if ($canViewDetails): ?>
     <button type="button" role="tab" :aria-selected="editModal.subTab === 'system'" @click="setEditSubTab('system')" :class="editModal.subTab === 'system' ? 'sub-tab-item-active' : ''" class="sub-tab-item"><i class="pi pi-database text-xs"></i><span>3. <?= esc(lang('ModuleMng.coltab_sys')) ?> <?= esc(lang('ModuleMng.subtab_sys_suffix')) ?></span><span class="badge-secondary font-mono" x-text="((editModal.dbStatus && editModal.dbStatus.installedTables !== undefined) ? (editModal.dbStatus.installedTables + '/' + editModal.dbStatus.totalTables + ' <?= esc(lang('ModuleMng.table_unit'), 'js') ?>') : '0 <?= esc(lang('ModuleMng.table_unit'), 'js') ?>')"></span></button>
    <?php endif; ?>
   </nav>
  </div>
 </div>

 <!-- SUB-TAB 1: IDENTITY & TITLE INFORMATION (DB) -->
 <div x-show="editModal.subTab === 'info'" class="grid grid-cols-1 xl:grid-cols-12 gap-6">
  <div class="xl:col-span-8 space-y-6">
   <div class="card card-body p-6 space-y-5">
    <div class="page-header gap-2 pb-4 border-b border-ld">
     <div class="flex items-center gap-3">
      <div class="section-icon-box-secondary"><i class="pi pi-id-card text-sm"></i></div>
      <div>
       <h3 class="text-sm font-bold text-ld"><?= esc(lang('ModuleMng.identity_card_title')) ?></h3>
       <p class="text-xs text-muted"><?= esc(lang('ModuleMng.identity_card_desc')) ?></p>
      </div>
     </div>
     <button x-show="canAction && Object.keys(editModal.fileDefaults || {}).length > 0" type="button" @click="loadFactoryDefaults()" class="btn-outline-sm shrink-0"><i class="pi pi-history text-xs"></i><span><?= esc(lang('ModuleMng.load_defaults_btn')) ?></span></button>
    </div>
    <div class="space-y-5">
     <div class="space-y-2">
      <label class="form-label mb-0"><?= esc(lang('ModuleMng.field_module_title')) ?> <span class="text-error">*</span></label>
      <input type="text" x-model="editModal.title" minlength="2" maxlength="191" :disabled="!canAction" title="<?= ! $canAction ? esc(lang('ModuleMng.readonly_reason'), 'attr') : '' ?>" class="form-control px-4 py-3 text-sm font-medium disabled:opacity-75">
     </div>
     <div class="space-y-2">
      <label class="form-label mb-0"><?= esc(lang('ModuleMng.field_module_desc')) ?></label>
      <textarea rows="3" x-model="editModal.description" maxlength="1000" :disabled="!canAction" title="<?= ! $canAction ? esc(lang('ModuleMng.readonly_reason'), 'attr') : '' ?>" class="form-control px-4 py-3 text-sm leading-relaxed disabled:opacity-75"></textarea>
     </div>
     <!-- Visual Icon Picker -->
     <div class="space-y-3 pt-2 border-t border-ld">
      <div class="page-header gap-2">
       <label class="form-label mb-0"><?= esc(lang('ModuleMng.field_module_icon')) ?></label>
       <div class="flex items-center gap-2 w-full sm:w-64">
        <span class="section-icon-box"><i :class="editModal.icon || 'pi pi-box'" class="text-sm"></i></span>
        <input type="text" x-model="editModal.icon" maxlength="64" :disabled="!canAction" title="<?= ! $canAction ? esc(lang('ModuleMng.readonly_reason'), 'attr') : '' ?>" placeholder="pi pi-box" class="form-control px-3.5 py-2 text-xs font-mono disabled:opacity-75">
       </div>
      </div>
      <div class="grid grid-cols-4 sm:grid-cols-8 gap-2">
       <?php
       $presetIcons = ['pi pi-box', 'pi pi-book', 'pi pi-wifi', 'pi pi-server', 'pi pi-sliders-h', 'pi pi-users', 'pi pi-shield', 'pi pi-cog', 'pi pi-palette', 'pi pi-bars', 'pi pi-user', 'pi pi-star', 'pi pi-database', 'pi pi-globe', 'pi pi-briefcase', 'pi pi-chart-bar'];
       foreach ($presetIcons as $pIcon): ?>
        <button type="button" :disabled="!canAction" @click="editModal.icon = '<?= esc($pIcon, 'js') ?>'" :class="editModal.icon === '<?= esc($pIcon, 'js') ?>' ? 'border-primary bg-lightprimary text-primary ring-2 ring-primary/20' : 'border-ld bg-lightgray/60 dark:bg-darkgray/40 text-muted hover:border-primary/40'" class="flex flex-col items-center justify-center gap-1 py-2.5 px-2 rounded-md border transition cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed" title="<?= esc($pIcon, 'attr') ?>"><i class="<?= esc($pIcon, 'attr') ?> text-sm"></i><span class="text-xs font-mono truncate max-w-full"><?= esc(str_replace('pi pi-', '', $pIcon)) ?></span></button>
       <?php endforeach; ?>
      </div>
     </div>
     <!-- Visual Theme Color Picker -->
     <div class="space-y-3 pt-2 border-t border-ld">
      <label class="form-label mb-0"><?= esc(lang('ModuleMng.field_module_color')) ?></label>
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
       <?php
       $presetColors = [
        ['val' => 'brand',   'label' => lang('ModuleMng.color_brand'),   'dot' => 'bg-primary'],
        ['val' => 'sky',     'label' => lang('ModuleMng.color_sky'),     'dot' => 'bg-info'],
        ['val' => 'emerald', 'label' => lang('ModuleMng.color_emerald'), 'dot' => 'bg-success'],
        ['val' => 'teal',    'label' => lang('ModuleMng.color_teal'),    'dot' => 'theme-swatch-cyan'],
        ['val' => 'cyan',    'label' => lang('ModuleMng.color_cyan'),    'dot' => 'bg-info'],
        ['val' => 'indigo',  'label' => lang('ModuleMng.color_indigo'),  'dot' => 'bg-secondary'],
        ['val' => 'violet',  'label' => lang('ModuleMng.color_violet'),  'dot' => 'theme-swatch-purple'],
        ['val' => 'purple',  'label' => lang('ModuleMng.color_purple'),  'dot' => 'theme-swatch-purple'],
        ['val' => 'amber',   'label' => lang('ModuleMng.color_amber'),   'dot' => 'bg-warning'],
        ['val' => 'rose',    'label' => lang('ModuleMng.color_rose'),    'dot' => 'bg-error'],
       ];
       foreach ($presetColors as $cOpt): ?>
        <button type="button" :disabled="!canAction" @click="editModal.color = '<?= esc($cOpt['val'], 'js') ?>'" :class="editModal.color === '<?= esc($cOpt['val'], 'js') ?>' ? 'border-primary bg-lightprimary text-ld font-bold ring-2 ring-primary/20' : 'border-ld bg-lightgray/50 dark:bg-darkgray/40 text-muted hover:border-primary/40 font-medium'" class="flex items-center justify-between px-3.5 py-2.5 rounded-md border text-xs transition cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"><span class="flex items-center gap-2"><span class="w-3 h-3 rounded-full <?= esc($cOpt['dot'], 'attr') ?> shrink-0"></span><span><?= esc($cOpt['label']) ?></span></span><i x-show="editModal.color === '<?= esc($cOpt['val'], 'js') ?>'" class="pi pi-check text-xs text-primary"></i></button>
       <?php endforeach; ?>
      </div>
     </div>
    </div>
   </div>
   <!-- Card 2: Landing Page & Site Identity Information -->
   <div class="card card-body p-6 space-y-5">
    <div class="flex items-center gap-3 pb-4 border-b border-ld">
     <div class="section-icon-box-success"><i class="pi pi-desktop text-sm"></i></div>
     <div>
      <h3 class="text-sm font-bold text-ld"><?= esc(lang('ModuleMng.landing_card_title')) ?></h3>
      <p class="text-xs text-muted"><?= esc(lang('ModuleMng.landing_card_desc')) ?></p>
     </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
     <div class="space-y-2">
      <label class="form-label mb-0"><?= esc(lang('ModuleMng.field_site_title')) ?></label>
      <input type="text" x-model="editModal.siteTitle" maxlength="191" :disabled="!canAction" title="<?= ! $canAction ? esc(lang('ModuleMng.readonly_reason'), 'attr') : '' ?>" placeholder="<?= esc(lang('ModuleMng.site_title_placeholder'), 'attr') ?>" class="form-control px-4 py-3 text-sm disabled:opacity-75">
     </div>
     <div class="space-y-2">
      <label class="form-label mb-0"><?= esc(lang('ModuleMng.field_site_slogan')) ?></label>
      <input type="text" x-model="editModal.siteSlogan" maxlength="255" :disabled="!canAction" title="<?= ! $canAction ? esc(lang('ModuleMng.readonly_reason'), 'attr') : '' ?>" placeholder="<?= esc(lang('ModuleMng.site_slogan_placeholder'), 'attr') ?>" class="form-control px-4 py-3 text-sm disabled:opacity-75">
     </div>
    </div>
   </div>
  </div>
  <!-- Right Column (4/12): Live Preview & Technical Version Card -->
  <div class="xl:col-span-4 space-y-6">
   <div class="card card-body p-6 space-y-4">
    <div class="section-header">
     <span class="text-xs font-bold uppercase tracking-wider text-muted"><?= esc(lang('ModuleMng.live_preview_title')) ?></span>
     <span class="badge-success"><?= esc(lang('ModuleMng.live_badge')) ?></span>
    </div>
    <div class="surface-box space-y-4">
     <div class="flex items-start gap-3.5">
      <div class="w-11 h-11 rounded-md bg-primary text-white flex items-center justify-center shrink-0"><i :class="editModal.icon || 'pi pi-box'" class="text-base"></i></div>
      <div class="space-y-1 min-w-0 flex-1">
       <div class="flex items-center gap-1.5 flex-wrap">
        <h4 class="text-sm font-bold text-ld truncate" x-text="editModal.title || editModal.name"></h4>
        <span class="px-1.5 py-0.5 rounded text-xs font-mono bg-white dark:bg-dark text-ld border border-ld" x-text="'v' + editModal.version"></span>
       </div>
       <p class="text-xs text-muted leading-relaxed" x-text="editModal.description || '<?= esc(lang('ModuleMng.no_desc_entered'), 'js') ?>'"></p>
      </div>
     </div>
     <div class="pt-3 border-t border-ld space-y-1.5">
      <div class="text-xs font-bold uppercase tracking-wider text-muted"><?= esc(lang('ModuleMng.landing_identity_label')) ?></div>
      <div class="text-xs font-bold text-ld" x-text="editModal.siteTitle || editModal.title || editModal.name"></div>
      <div class="text-xs text-muted" x-text="editModal.siteSlogan || '—'"></div>
     </div>
    </div>
   </div>
   <div class="card card-body p-6 space-y-4">
    <h4 class="text-xs font-bold uppercase tracking-wider text-muted pb-3 border-b border-ld"><?= esc(lang('ModuleMng.db_version_status_title')) ?></h4>
    <div class="space-y-3 text-xs">
     <div class="flex items-center justify-between py-1.5 border-b border-ld"><span class="text-muted"><?= esc(lang('ModuleMng.meta_module_key')) ?></span><span class="font-mono font-bold text-ld" x-text="editModal.key"></span></div>
     <div class="flex items-center justify-between py-1.5 border-b border-ld"><span class="text-muted"><?= esc(lang('ModuleMng.meta_folder_path')) ?></span><span class="font-mono font-semibold text-muted" x-text="'app/Modules/' + editModal.name"></span></div>
     <div class="flex items-center justify-between py-1.5 border-b border-ld"><span class="text-muted"><?= esc(lang('ModuleMng.meta_db_version')) ?></span><span class="px-2 py-0.5 rounded font-mono font-bold bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success" x-text="'v' + editModal.version"></span></div>
     <div class="flex items-center justify-between py-1.5"><span class="text-muted"><?= esc(lang('ModuleMng.meta_file_version')) ?></span><span class="px-2 py-0.5 rounded font-mono font-bold bg-lightgray dark:bg-darkgray text-ld" x-text="'v' + editModal.fileVersion"></span></div>
    </div>
    <div class="pt-3 border-t border-ld flex flex-col gap-2.5">
     <template x-if="canAction">
      <button type="button" :disabled="editModal.saving || !editModal.title.trim()" @click="window.saveModuleInfoModal($data)" class="btn-sm w-full"><i :class="editModal.saving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc(lang('ModuleMng.save_info_btn')) ?></span></button>
     </template>
     <button type="button" @click="closeEditModal()" class="btn-outline-sm w-full"><i class="pi pi-arrow-left text-xs"></i><span><?= esc(lang('ModuleMng.return_to_list_btn')) ?></span></button>
    </div>
   </div>
  </div>
 </div>

 <!-- SUB-TAB 2: UI & ADDTABS (CONTAINER INTEGRATIONS & USER SCREENS) -->
 <div x-show="editModal.subTab === 'ui'" x-cloak class="space-y-6">
  <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
   <?php
   $previewBaseCls = 'px-2 py-1 rounded-md text-xs font-semibold bg-lightgray hover:bg-lightprimary dark:bg-darkgray text-ld hover:text-primary border border-ld transition';
   $previewLinks = [
    ['path' => '/landing?theme=',                      'label' => lang('ModuleMng.preview_landing'),  'cls' => $previewBaseCls],
    ['path' => '/preview-page/login?theme=',           'label' => lang('ModuleMng.preview_login'),    'cls' => $previewBaseCls],
    ['path' => '/preview-page/register?theme=',        'label' => lang('ModuleMng.preview_register'), 'cls' => $previewBaseCls],
    ['path' => '/preview-page/forgot-password?theme=', 'label' => lang('ModuleMng.preview_password'), 'cls' => $previewBaseCls],
    ['path' => '/preview-page/404?theme=',             'label' => lang('ModuleMng.preview_404'),      'cls' => 'px-2 py-1 rounded-md text-xs font-mono bg-lightwarning dark:bg-darkwarning hover:opacity-90 text-warningemphasis dark:text-warning border border-warning/30 transition'],
    ['path' => '/preview-page/400?theme=',             'label' => lang('ModuleMng.preview_400'),      'cls' => 'px-2 py-1 rounded-md text-xs font-mono bg-lightwarning dark:bg-darkwarning hover:opacity-90 text-warningemphasis dark:text-warning border border-warning/30 transition'],
    ['path' => '/preview-page/500?theme=',             'label' => lang('ModuleMng.preview_500'),      'cls' => 'px-2 py-1 rounded-md text-xs font-mono bg-lighterror dark:bg-darkerror hover:opacity-90 text-erroremphasis dark:text-error border border-error/30 transition'],
    ['path' => '/preview-page/maintenance?theme=',     'label' => lang('ModuleMng.preview_maint'),    'cls' => 'px-2 py-1 rounded-md text-xs font-mono bg-lightsecondary dark:bg-darksecondary hover:opacity-90 text-secondary border border-secondary/30 transition'],
   ];
   $addTabCards = [
    ['feature' => 'landing',   'capKey' => 'hasLanding',      'activeKey' => 'landingActive',   'titlesKey' => '',                   'firstKey' => '',                  'icon' => 'pi pi-desktop',   'iconBoxCls' => 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30', 'title' => lang('ModuleMng.col_landing'),       'desc' => lang('ModuleMng.ui_landing_desc'),   'targetLabel' => '',                                 'baseHref' => '',                     'tabHrefPfx' => '',                                 'canGo' => true,               'goLabel' => ''],
    ['feature' => 'dashboard', 'capKey' => 'hasDashboardTab', 'activeKey' => 'dashboardActive', 'titlesKey' => 'dashboardTabTitles', 'firstKey' => 'dashboardTabFirst', 'icon' => 'pi pi-th-large',  'iconBoxCls' => 'bg-lightprimary text-primary border-primary/20',                                               'title' => lang('ModuleMng.col_dashboard_tab'), 'desc' => lang('ModuleMng.ui_dashboard_desc'), 'targetLabel' => lang('ModuleMng.target_dashboard'), 'baseHref' => site_url('/dashboard'), 'tabHrefPfx' => site_url('/dashboard') . '?tab=', 'canGo' => true,               'goLabel' => lang('ModuleMng.go_to_dashboard')],
    ['feature' => 'profile',   'capKey' => 'hasProfileTab',   'activeKey' => 'profileActive',   'titlesKey' => 'profileTabTitles',   'firstKey' => 'profileTabFirst',   'icon' => 'pi pi-id-card',   'iconBoxCls' => 'bg-lightsecondary text-secondary border-secondary/30',                                         'title' => lang('ModuleMng.col_profile_tab'),   'desc' => lang('ModuleMng.ui_profile_desc'),   'targetLabel' => lang('ModuleMng.target_profile'),   'baseHref' => site_url('/profile'),   'tabHrefPfx' => site_url('/profile') . '?tab=',   'canGo' => true,               'goLabel' => lang('ModuleMng.go_to_profile')],
    ['feature' => 'usermng',   'capKey' => 'hasUsermngTab',   'activeKey' => 'usermngActive',   'titlesKey' => 'usermngTabTitles',   'firstKey' => 'usermngTabFirst',   'icon' => 'pi pi-user-edit', 'iconBoxCls' => 'bg-lightinfo dark:bg-darkinfo text-info border-info/30',                                       'title' => lang('ModuleMng.col_usermng_tab'),   'desc' => lang('ModuleMng.ui_usermng_desc'),   'targetLabel' => lang('ModuleMng.target_usermng'),   'baseHref' => site_url('/usermng'),   'tabHrefPfx' => '',                                 'canGo' => $canAccessUserMng,  'goLabel' => lang('ModuleMng.go_to_usermng')],
    ['feature' => 'usermenu',  'capKey' => 'hasUsermenuTab',  'activeKey' => 'usermenuActive',  'titlesKey' => 'usermenuTabTitles',  'firstKey' => '',                  'icon' => 'pi pi-bell',      'iconBoxCls' => 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border-error/30',           'title' => lang('ModuleMng.col_usermenu_tab'),  'desc' => lang('ModuleMng.ui_usermenu_desc'),  'targetLabel' => lang('ModuleMng.target_usermenu'),  'baseHref' => '',                     'tabHrefPfx' => '',                                 'canGo' => true,               'goLabel' => ''],
    ['feature' => 'settings',  'capKey' => 'hasSettingsTab',  'activeKey' => 'settingsActive',  'titlesKey' => 'settingsTabTitles',  'firstKey' => 'settingsTabFirst',  'icon' => 'pi pi-cog',       'iconBoxCls' => 'bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning border-warning/30', 'title' => lang('ModuleMng.col_settings_tab'),  'desc' => lang('ModuleMng.ui_settings_desc'),  'targetLabel' => lang('ModuleMng.target_modulemng'), 'baseHref' => '@settings',            'tabHrefPfx' => '',                                 'canGo' => true,               'goLabel' => lang('ModuleMng.open_settings_tab_btn')],
    ['feature' => 'menu',      'capKey' => 'hasMenu',         'activeKey' => 'menuActive',      'titlesKey' => '',                   'firstKey' => '',                  'icon' => 'pi pi-bars',      'iconBoxCls' => 'bg-lightsecondary text-secondary border-secondary/30',                                         'title' => lang('ModuleMng.col_sidebar_menu'), 'desc' => lang('ModuleMng.ui_menu_desc'),      'targetLabel' => '',                                 'baseHref' => site_url('/menumng'),   'tabHrefPfx' => '',                                 'canGo' => $canAccessMenuMng,  'goLabel' => lang('ModuleMng.go_to_menumng')],
   ];
   foreach ($addTabCards as $tCard): ?>
    <div class="card card-body p-5 flex flex-col justify-between gap-4">
     <div class="flex items-start justify-between gap-3">
      <div class="flex items-start gap-3">
       <div class="w-10 h-10 rounded-md <?= esc($tCard['iconBoxCls'], 'attr') ?> flex items-center justify-center border shrink-0"><i class="<?= esc($tCard['icon'], 'attr') ?> text-sm"></i></div>
       <div>
        <h4 class="text-sm font-bold text-ld"><?= esc($tCard['title']) ?></h4>
        <p class="text-xs text-muted mt-0.5"><?= esc($tCard['desc']) ?></p>
       </div>
      </div>
      <?php if ($tCard['feature'] === 'menu'): ?>
       <template x-if="editModal.isCore && editModal.capabilities && editModal.capabilities.<?= esc($tCard['capKey'], 'js') ?>">
        <span class="badge-primary shrink-0" title="<?= esc(lang('ModuleMng.core_menu_locked_hint'), 'attr') ?>"><i class="pi pi-lock text-xs"></i><span><?= esc(lang('ModuleMng.always_active')) ?></span></span>
       </template>
      <?php endif; ?>
      <template x-if="<?= $tCard['feature'] === 'menu' ? '!editModal.isCore && ' : '' ?>canAction && editModal.capabilities && editModal.capabilities.<?= esc($tCard['capKey'], 'js') ?>">
       <button type="button" @click="window.toggleModuleFeature(editModal.key, '<?= esc($tCard['feature'], 'js') ?>', !(editModal.features && editModal.features.<?= esc($tCard['activeKey'], 'js') ?> !== false), $el)" :class="(editModal.features && editModal.features.<?= esc($tCard['activeKey'], 'js') ?> !== false) ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border text-xs font-bold transition cursor-pointer shrink-0"><span :class="(editModal.features && editModal.features.<?= esc($tCard['activeKey'], 'js') ?> !== false) ? 'bg-success' : 'bg-darklink'" class="w-2 h-2 rounded-full"></span><span x-text="(editModal.features && editModal.features.<?= esc($tCard['activeKey'], 'js') ?> !== false) ? '<?= esc(lang('ModuleMng.open'), 'js') ?>' : '<?= esc(lang('ModuleMng.closed'), 'js') ?>'"></span></button>
      </template>
      <template x-if="<?= $tCard['feature'] === 'menu' ? '!editModal.isCore && ' : '' ?>!canAction && editModal.capabilities && editModal.capabilities.<?= esc($tCard['capKey'], 'js') ?>">
       <span :class="(editModal.features && editModal.features.<?= esc($tCard['activeKey'], 'js') ?> !== false) ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border text-xs font-bold shrink-0"><span :class="(editModal.features && editModal.features.<?= esc($tCard['activeKey'], 'js') ?> !== false) ? 'bg-success' : 'bg-darklink'" class="w-2 h-2 rounded-full"></span><span x-text="(editModal.features && editModal.features.<?= esc($tCard['activeKey'], 'js') ?> !== false) ? '<?= esc(lang('ModuleMng.open'), 'js') ?>' : '<?= esc(lang('ModuleMng.closed'), 'js') ?>'"></span></span>
      </template>
      <template x-if="!editModal.capabilities || !editModal.capabilities.<?= esc($tCard['capKey'], 'js') ?>">
       <span class="badge-neutral"><?= esc(lang('ModuleMng.none')) ?></span>
      </template>
     </div>
     <?php if ($tCard['feature'] === 'landing'): ?>
      <template x-if="editModal.capabilities && editModal.capabilities.hasLanding">
       <div class="pt-3 border-t border-ld space-y-2">
        <div class="text-xs font-bold uppercase tracking-wider text-muted"><?= esc(lang('ModuleMng.preview_header')) ?> <?= esc(lang('ModuleMng.new_tab_suffix')) ?></div>
        <div class="flex flex-wrap gap-1.5">
         <?php foreach ($previewLinks as $pLink): ?>
          <a :href="modulemngPathUrl('<?= esc($pLink['path'], 'js') ?>' + encodeURIComponent(editModal.capabilities.landingKey || editModal.key))" target="_blank" rel="noopener noreferrer" class="<?= esc($pLink['cls'], 'attr') ?>"><?= esc($pLink['label']) ?></a>
         <?php endforeach; ?>
        </div>
       </div>
      </template>
     <?php else: ?>
      <div class="pt-3 border-t border-ld flex items-center justify-between text-xs">
       <?php if ($tCard['feature'] === 'menu'): ?>
        <span class="text-muted" x-text="((editModal.capabilities && editModal.capabilities.menuCount) ? editModal.capabilities.menuCount : 0) + ' <?= esc(lang('ModuleMng.menu_unit'), 'js') ?>'"></span>
       <?php else: ?>
        <span class="text-muted truncate max-w-45" x-text="(editModal.capabilities && editModal.capabilities.<?= esc($tCard['titlesKey'], 'js') ?> && editModal.capabilities.<?= esc($tCard['titlesKey'], 'js') ?>.length) ? editModal.capabilities.<?= esc($tCard['titlesKey'], 'js') ?>.join(', ') : '<?= esc($tCard['targetLabel'], 'js') ?>'"></span>
       <?php endif; ?>
       <?php if ($tCard['baseHref'] === '@settings'): ?>
        <template x-if="editModal.capabilities && editModal.capabilities.settingsTabFirst">
         <button type="button" @click="setActiveTab(editModal.capabilities.settingsTabFirst)" class="font-semibold text-primary hover:underline inline-flex items-center gap-1 cursor-pointer shrink-0"><span><?= esc($tCard['goLabel']) ?></span><i class="pi pi-arrow-right text-xs"></i></button>
        </template>
       <?php elseif (! empty($tCard['canGo']) && $tCard['firstKey'] !== '' && $tCard['tabHrefPfx'] !== ''): ?>
        <a :href="editModal.capabilities && editModal.capabilities.<?= esc($tCard['firstKey'], 'js') ?> ? ('<?= esc($tCard['tabHrefPfx'], 'js') ?>' + encodeURIComponent(editModal.capabilities.<?= esc($tCard['firstKey'], 'js') ?>)) : '<?= esc($tCard['baseHref'], 'js') ?>'" class="font-semibold text-primary hover:underline inline-flex items-center gap-1 shrink-0"><span><?= esc($tCard['goLabel']) ?></span><i class="pi pi-arrow-right text-xs"></i></a>
       <?php elseif (! empty($tCard['canGo']) && $tCard['baseHref'] !== ''): ?>
        <a href="<?= esc($tCard['baseHref'], 'attr') ?>" class="font-semibold text-primary hover:underline inline-flex items-center gap-1 shrink-0"><span><?= esc($tCard['goLabel']) ?></span><i class="pi pi-arrow-right text-xs"></i></a>
       <?php endif; ?>
      </div>
     <?php endif; ?>
    </div>
   <?php endforeach; ?>
  </div>
  <!-- User Screens & Routes (Config/Routes.php) -->
  <div class="card card-body p-6 space-y-4">
   <div class="page-header gap-2 pb-4 border-b border-ld">
    <div class="flex items-center gap-3">
     <div class="section-icon-box"><i class="pi pi-compass text-sm"></i></div>
     <div>
      <h3 class="text-sm font-bold text-ld"><?= esc(lang('ModuleMng.col_user_pages')) ?> (Config/Routes.php)</h3>
      <p class="text-xs text-muted"><?= esc(lang('ModuleMng.ui_routes_desc')) ?></p>
     </div>
    </div>
    <span class="px-3 py-1 rounded-full text-xs font-bold bg-lightprimary text-primary" x-text="((editModal.capabilities && editModal.capabilities.userPages) ? editModal.capabilities.userPages.length : 0) + ' <?= esc(lang('ModuleMng.page_unit'), 'js') ?>'"></span>
   </div>
   <template x-if="editModal.capabilities && editModal.capabilities.userPages && editModal.capabilities.userPages.length > 0">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
     <template x-for="(pg, pIdx) in editModal.capabilities.userPages" :key="pIdx">
      <a :href="modulemngPathUrl(pg.path)" target="_blank" rel="noopener noreferrer" class="flex items-center justify-between gap-3 p-3.5 rounded-md border border-ld bg-lightgray/60 hover:bg-lightprimary dark:bg-darkgray/40 hover:border-primary/40 transition group">
       <div class="flex items-center gap-3 min-w-0">
        <span class="w-8 h-8 rounded-md bg-white dark:bg-dark border border-ld flex items-center justify-center text-muted group-hover:text-primary shrink-0"><i :class="pg.type === 'add' ? 'pi pi-plus-circle text-success' : 'pi pi-compass text-primary'" class="text-xs"></i></span>
        <div class="min-w-0">
         <div class="text-xs font-bold text-ld group-hover:text-primary truncate" x-text="pg.title"></div>
         <div class="text-xs font-mono text-muted truncate" x-text="pg.path"></div>
        </div>
       </div>
       <i class="pi pi-external-link text-xs text-muted group-hover:text-primary shrink-0"></i>
      </a>
     </template>
    </div>
   </template>
   <template x-if="!editModal.capabilities || !editModal.capabilities.userPages || editModal.capabilities.userPages.length === 0">
    <div class="text-xs text-muted py-4 text-center"><?= esc(lang('ModuleMng.ui_no_routes')) ?></div>
   </template>
  </div>
 </div>

 <?= $this->include('Modules\ModuleMng\Views\modulemng\perm_users_modal'); ?>
 <?= $this->include('Modules\ModuleMng\Views\modulemng\edit\script'); ?>
</div>
