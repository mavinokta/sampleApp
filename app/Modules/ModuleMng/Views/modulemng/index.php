<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('ModuleMng.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
/**
 * ============================================================================
 * ModuleMng — Dual-Engine View Template (`modulemng/index.php`)
 * ============================================================================
 * Called By: `Modules\ModuleMng\Controllers\ModuleMngController::index()`
 *
 * - Vue Mode  : Includes `modulemng/content.php`
 * - HTML Mode : Renders the HTML + Alpine.js workspace (`edit`, `system_tab`, `audit_tab`, `script`)
 *
 * @var \CodeIgniter\View\View           $this
 * @var string|null                      $frontendEngine
 * @var array<int|string, mixed>         $installedModules
 * @var array<int, array<string, mixed>> $moduleSettingsTabs
 * @var list<array<string, mixed>>|null  $auditHistory
 * @var int                              $coreCount
 * @var int                              $activeCount
 * @var int                              $passiveCount
 * @var int                              $uninstalledCount
 * @var bool|null                        $canAction
 * @var bool|null                        $canViewDetails
 * @var bool|null                        $isSuperadmin
 * @var bool|null                        $canAccessAuditMng
 */
$currentEngine     = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
$canAction         = ! empty($canAction);
$canViewDetails    = ! isset($canViewDetails) || ! empty($canViewDetails);
$isSuperadmin      = ! empty($isSuperadmin);
$canAccessAuditMng = ! empty($canAccessAuditMng);
$auditHistory      = is_array($auditHistory ?? null) ? $auditHistory : [];
?>
<?php if ($currentEngine === 'vue'): ?>
 <?= $this->include('Modules\ModuleMng\Views\modulemng\content'); ?>
<?php else: ?>
 <!-- Pure HTML + Alpine.js Module Management View -->
 <?php
 $coreCount        = (int) ($coreCount ?? 0);
 $activeCount      = (int) ($activeCount ?? 0);
 $passiveCount     = (int) ($passiveCount ?? 0);
 $uninstalledCount = (int) ($uninstalledCount ?? 0);
 $statusSubTabs    = [
  ['key' => 'core',        'label' => lang('ModuleMng.subtab_core'),        'count' => $coreCount,        'badgeCls' => 'bg-lightprimary text-primary',                                           'iconHtml' => '<i class="pi pi-lock text-xs"></i>'],
  ['key' => 'active',      'label' => lang('ModuleMng.subtab_active'),      'count' => $activeCount,      'badgeCls' => 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success', 'iconHtml' => '<span class="w-2 h-2 rounded-full bg-success"></span>'],
  ['key' => 'passive',     'label' => lang('ModuleMng.subtab_passive'),     'count' => $passiveCount,     'badgeCls' => 'bg-lightgray dark:bg-darkgray text-ld',                                  'iconHtml' => '<span class="w-2 h-2 rounded-full bg-darklink"></span>'],
  ['key' => 'uninstalled', 'label' => lang('ModuleMng.subtab_uninstalled'), 'count' => $uninstalledCount, 'badgeCls' => 'bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning', 'iconHtml' => '<i class="pi pi-download text-xs text-warning"></i>'],
 ];
 ?>
 <div class="py-4 space-y-6 font-sans text-ld" x-data="window.modulemngCreateAlpineState()">
  <!-- Page Header & Breadcrumb -->
  <div class="page-header">
   <div>
    <h1 class="page-title">
     <div class="section-icon-box"><i class="pi pi-box text-lg"></i></div>
     <span><?= esc(lang('ModuleMng.title')) ?></span>
    </h1>
    <nav class="mt-1">
     <ol class="breadcrumb">
      <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('ModuleMng.breadcrumb_home')) ?></a></li>
      <li class="text-muted">/</li>
      <li><span class="text-muted"><?= esc(lang('ModuleMng.breadcrumb_parent')) ?></span></li>
      <li class="text-muted">/</li>
      <li class="text-ld font-medium"><?= esc(lang('ModuleMng.title')) ?></li>
     </ol>
    </nav>
   </div>
   <div class="flex items-center gap-2">
    <?php if (! $canAction): ?>
     <span class="badge-warning"><i class="pi pi-eye text-xs"></i> <?= esc(lang('ModuleMng.readonly_badge')) ?></span>
    <?php endif; ?>
    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border border-success/30"><span class="w-2 h-2 rounded-full bg-success animate-pulse"></span><?= esc(lang('ModuleMng.core_active_badge')) ?></span>
   </div>
  </div>

  <?php if (session()->getFlashdata('message')): ?>
   <div class="alert-success text-xs sm:text-sm"><i class="pi pi-check-circle text-success text-base shrink-0"></i><span class="font-semibold"><?= esc((string) session()->getFlashdata('message')) ?></span></div>
  <?php endif; ?>
  <?php if (session()->getFlashdata('error')): ?>
   <div class="alert-error text-xs sm:text-sm"><i class="pi pi-exclamation-triangle text-error text-base shrink-0"></i><span class="font-semibold"><?= esc((string) session()->getFlashdata('error')) ?></span></div>
  <?php endif; ?>
  <div x-show="actionBanner.text !== ''" x-cloak :class="actionBanner.type === 'error' ? 'alert-error' : 'alert-success'" class="justify-between text-xs sm:text-sm">
   <div class="flex items-center gap-2.5">
    <i :class="actionBanner.type === 'error' ? 'pi pi-exclamation-triangle text-error' : 'pi pi-check-circle text-success'" class="text-base shrink-0"></i>
    <span class="font-semibold" x-text="actionBanner.text"></span>
   </div>
   <button type="button" @click="actionBanner.text = ''" class="hover:opacity-75 cursor-pointer"><i class="pi pi-times text-xs"></i></button>
  </div>

  <!-- TailwindAdmin Navigation Tabs -->
  <nav class="tab-bar">
   <button type="button" @click="setActiveTab('modules')" :class="activeTab === 'modules' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-box text-xs"></i><span><?= esc(lang('ModuleMng.tab_installed')) ?></span></button>
   <?php foreach (($moduleSettingsTabs ?? []) as $modTab):
    $tabShowByDefault = (! isset($modTab['moduleEnabled']) || $modTab['moduleEnabled']) && (! isset($modTab['settingsActive']) || $modTab['settingsActive']);
   ?>
    <button type="button" x-show="<?= $tabShowByDefault ? 'true' : "activeTab === '" . esc($modTab['key'], 'js') . "'" ?>" @click="setActiveTab('<?= esc($modTab['key'], 'js') ?>')" :class="activeTab === '<?= esc($modTab['key'], 'js') ?>' ? 'tab-item-active' : ''" class="tab-item"><i class="<?= esc($modTab['icon'] ?? 'pi pi-cog', 'attr') ?> text-xs"></i><span><?= esc($modTab['title']) ?></span></button>
   <?php endforeach; ?>
   <?php if ($canViewDetails): ?>
    <button type="button" @click="setActiveTab('audit')" :class="activeTab === 'audit' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-history text-xs"></i><span><?= esc(lang('ModuleMng.tab_audit')) ?></span></button>
   <?php endif; ?>
  </nav>

  <!-- TAB: MODULES LIST -->
  <div x-show="activeTab === 'modules' && !editModal.open" x-cloak class="space-y-6">
   <div class="card card-body p-6 space-y-5">
    <div class="page-header gap-2 pb-4 border-b border-ld">
     <div class="flex items-center gap-3">
      <div class="section-icon-box-success"><i class="pi pi-box text-base"></i></div>
      <div>
       <h3 class="text-sm font-bold text-ld"><?= esc(lang('ModuleMng.card_title')) ?></h3>
       <p class="text-xs text-muted mt-0.5"><?= esc(lang('ModuleMng.card_subtitle')) ?></p>
      </div>
     </div>
     <span class="badge-success self-start sm:self-auto" x-text="allModules.length + ' <?= esc(lang('ModuleMng.discovered_count'), 'js') ?>'"><?= count($installedModules ?? []) ?> <?= esc(lang('ModuleMng.discovered_count')) ?></span>
    </div>

    <nav class="sub-tab-bar">
     <?php foreach ($statusSubTabs as $stTab): ?>
      <button type="button" @click="moduleSubTab = '<?= esc($stTab['key'], 'js') ?>'; try { sessionStorage.setItem('modulemng_subtab', '<?= esc($stTab['key'], 'js') ?>'); } catch(e){}" :class="moduleSubTab === '<?= esc($stTab['key'], 'js') ?>' ? 'sub-tab-item-active' : ''" class="sub-tab-item"><?= $stTab['iconHtml'] ?><span><?= esc($stTab['label']) ?></span><span class="px-1.5 py-0.5 rounded-full text-xs font-bold <?= esc($stTab['badgeCls'], 'attr') ?>" x-text="getSubTabCount('<?= esc($stTab['key'], 'js') ?>')"><?= (int) $stTab['count'] ?></span></button>
     <?php endforeach; ?>
    </nav>

    <div class="overflow-x-auto rounded-md border border-ld">
     <table class="w-full text-left border-collapse">
      <thead>
       <tr class="table-header-row">
        <th class="py-3.5 px-4 min-w-70"><?= esc(lang('ModuleMng.col_module')) ?></th>
        <th class="py-3.5 px-4 min-w-65"><?= esc(lang('ModuleMng.col_scope_summary')) ?></th>
        <th class="py-3.5 px-4 text-center whitespace-nowrap w-44"><?= esc(lang('ModuleMng.col_sql_table')) ?></th>
        <th class="py-3.5 px-4 text-right whitespace-nowrap w-64"><?= esc(lang('ModuleMng.col_status_actions')) ?></th>
       </tr>
      </thead>
      <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
       <tr x-show="getSubTabCount(moduleSubTab) === 0" x-cloak>
        <td colspan="4" class="empty-state"><?= esc(lang('ModuleMng.empty_tab')) ?></td>
       </tr>
       <?php foreach (($installedModules ?? []) as $mod):
        $modKey        = (string) ($mod['key'] ?? '');
        $isCore        = ! empty($mod['isCore']);
        $isEnabled     = ! empty($mod['enabled']);
        $fileVersion   = (string) ($mod['fileVersion'] ?? ($mod['version'] ?? '1.0.0'));
        $dbReady       = ! empty($mod['dbStatus']['ready']);
        $totalTbls     = (int) ($mod['dbStatus']['totalTables'] ?? 0);
        $installedTbls = (int) ($mod['dbStatus']['installedTables'] ?? 0);
        $caps          = is_array($mod['capabilities'] ?? null) ? $mod['capabilities'] : [];
        $feats         = is_array($mod['features'] ?? null) ? $mod['features'] : [];
        $landingActive = ($feats['landingActive'] ?? true) !== false;
        $addTabCount   = (! empty($caps['hasDashboardTab']) ? 1 : 0) + (! empty($caps['hasProfileTab']) ? 1 : 0) + (! empty($caps['hasUsermngTab']) ? 1 : 0) + (! empty($caps['hasUsermenuTab']) ? 1 : 0) + (! empty($caps['hasSettingsTab']) ? 1 : 0);
        $rowBadges     = [];
        if (! empty($caps['hasLanding'])) {
            $rowBadges[] = ['icon' => 'pi pi-desktop', 'text' => lang('ModuleMng.col_landing'), 'cls' => $landingActive ? 'bg-lightsecondary text-secondary border-secondary/30' : 'bg-lightgray text-muted border-ld dark:bg-darkgray'];
        }
        if (! empty($caps['hasUserPages'])) {
            $rowBadges[] = ['icon' => 'pi pi-compass', 'text' => ((int) ($caps['userPageCount'] ?? 0)) . ' ' . lang('ModuleMng.page_unit'), 'cls' => 'bg-lightprimary text-primary border-primary/20'];
        }
        if ($addTabCount > 0) {
            $rowBadges[] = ['icon' => 'pi pi-clone', 'text' => $addTabCount . ' AddTab', 'cls' => 'bg-lightsecondary text-secondary border-secondary/30'];
        }
        if (! empty($caps['hasMenu'])) {
            $rowBadges[] = ['icon' => 'pi pi-list', 'text' => ((int) ($caps['menuCount'] ?? 0)) . ' ' . lang('ModuleMng.menu_unit'), 'cls' => 'bg-lightinfo dark:bg-darkinfo text-info border-info/30'];
        }
        if (! empty($caps['hasPermissions'])) {
            $rowBadges[] = ['icon' => 'pi pi-shield', 'text' => ((int) ($caps['permissionCount'] ?? 0)) . ' ' . lang('ModuleMng.perm_unit'), 'cls' => 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30'];
        }
        foreach (['requires' => ['pi pi-link', lang('ModuleMng.requires_label'), 'bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning border-warning/30'], 'requiredBy' => ['pi pi-share-alt', lang('ModuleMng.required_by_label'), 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border-error/30']] as $depKey => $depMeta) {
            if (! empty($caps[$depKey]) && is_array($caps[$depKey])) {
                $depLabels = [];
                foreach ($caps[$depKey] as $depItem) {
                    $depLabel = is_array($depItem) ? trim((string) ($depItem['title'] ?? $depItem['name'] ?? $depItem['key'] ?? '')) : trim((string) $depItem);
                    if ($depLabel !== '') {
                        $depLabels[] = $depLabel;
                    }
                }
                if ($depLabels !== []) {
                    $rowBadges[] = ['icon' => $depMeta[0], 'text' => $depMeta[1] . ': ' . implode(', ', $depLabels), 'cls' => $depMeta[2]];
                }
            }
        }
       ?>
        <tr x-show="getModuleCategory('<?= esc($modKey, 'js') ?>') === moduleSubTab" :class="getModule('<?= esc($modKey, 'js') ?>').enabled ? 'table-row bg-white dark:bg-dark' : 'table-row opacity-75 bg-lightgray/30 dark:bg-dark/40'" class="table-row <?= ! $isEnabled ? 'opacity-75 bg-lightgray/30 dark:bg-dark/40' : 'bg-white dark:bg-dark' ?>">
         <td class="py-4 px-4 align-middle">
          <div class="flex items-start gap-3">
           <div class="section-icon-box mt-0.5"><i :class="(getModule('<?= esc($modKey, 'js') ?>').icon || 'pi pi-box') + ' text-sm'" class="<?= esc($mod['icon'] ?? 'pi pi-box', 'attr') ?> text-sm"></i></div>
           <div class="space-y-1 min-w-0">
            <div class="flex items-center gap-1.5 flex-wrap">
             <span class="font-bold text-ld text-xs sm:text-sm" x-text="getModule('<?= esc($modKey, 'js') ?>').title || getModule('<?= esc($modKey, 'js') ?>').name"><?= esc($mod['title'] ?? $mod['name']) ?></span>
             <span class="badge-neutral font-mono" x-text="'v' + (getModule('<?= esc($modKey, 'js') ?>').version || '1.0.0')">v<?= esc($mod['version'] ?? '1.0.0') ?></span>
             <?php if ($isCore): ?>
              <span class="badge-primary"><?= esc(lang('ModuleMng.core_badge')) ?></span>
             <?php else: ?>
              <span x-show="getModule('<?= esc($modKey, 'js') ?>').installed === false" x-cloak class="badge-warning"><?= esc(lang('ModuleMng.uninstalled_badge')) ?></span>
             <?php endif; ?>
             <span x-show="getModule('<?= esc($modKey, 'js') ?>').installed !== false && getModule('<?= esc($modKey, 'js') ?>').hasUpdate" x-cloak class="badge-warning"><?= esc(lang('ModuleMng.update_badge')) ?> (v<span x-text="getModule('<?= esc($modKey, 'js') ?>').fileVersion || getModule('<?= esc($modKey, 'js') ?>').version"><?= esc($fileVersion) ?></span>)</span>
            </div>
            <p class="text-xs text-muted leading-snug" x-text="getModule('<?= esc($modKey, 'js') ?>').description || ''"><?= esc($mod['description'] ?? '') ?></p>
            <div class="text-xs font-mono text-muted">app/Modules/<?= esc($mod['name'] ?? '') ?></div>
           </div>
          </div>
         </td>
         <td class="py-4 px-4 align-middle">
          <div class="flex items-center flex-wrap gap-1.5">
           <?php foreach ($rowBadges as $b): ?>
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-semibold border <?= esc($b['cls'], 'attr') ?>"><i class="<?= esc($b['icon'], 'attr') ?> text-xs"></i><span><?= esc($b['text']) ?></span></span>
           <?php endforeach; ?>
          </div>
         </td>
         <td class="py-4 px-4 text-center align-middle whitespace-nowrap">
          <span x-show="(getModule('<?= esc($modKey, 'js') ?>').dbStatus?.totalTables || 0) > 0" :class="getModule('<?= esc($modKey, 'js') ?>').dbStatus?.ready ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning border-warning/30'" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-bold border"><i :class="getModule('<?= esc($modKey, 'js') ?>').dbStatus?.ready ? 'pi pi-database text-xs' : 'pi pi-exclamation-triangle text-xs'"></i><span x-text="(getModule('<?= esc($modKey, 'js') ?>').dbStatus?.installedTables ?? <?= (int) $installedTbls ?>) + '/' + (getModule('<?= esc($modKey, 'js') ?>').dbStatus?.totalTables ?? <?= (int) $totalTbls ?>) + ' <?= esc(lang('ModuleMng.table_unit'), 'js') ?>'"></span></span>
          <span x-show="(getModule('<?= esc($modKey, 'js') ?>').dbStatus?.totalTables || 0) === 0" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-medium text-muted bg-lightgray/70 dark:bg-darkgray/50"><?= esc(lang('ModuleMng.no_tables')) ?></span>
         </td>
         <td class="py-4 px-4 text-right align-middle whitespace-nowrap">
          <div class="inline-flex items-center justify-end flex-wrap gap-2">
           <?php if (! $isCore): ?>
            <?php if ($canAction): ?>
             <button type="button" x-show="getModule('<?= esc($modKey, 'js') ?>').installed === false" x-cloak @click.stop="window.installModuleSetup('<?= esc($modKey, 'js') ?>', $el)" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-md text-xs font-bold bg-warning hover:bg-warningemphasis text-white transition cursor-pointer disabled:opacity-50" title="<?= esc(lang('ModuleMng.install_hint'), 'attr') ?>"><i class="pi pi-download text-xs"></i><span><?= esc(lang('ModuleMng.install_btn')) ?></span></button>
             <button type="button" x-show="getModule('<?= esc($modKey, 'js') ?>').installed !== false && (!getModule('<?= esc($modKey, 'js') ?>').enabled || canControlProtected('<?= esc($modKey, 'js') ?>'))" @click.stop="window.toggleModuleStatus('<?= esc($modKey, 'js') ?>', !Boolean(getModule('<?= esc($modKey, 'js') ?>').enabled), $el)" :class="getModule('<?= esc($modKey, 'js') ?>').enabled ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30 hover:bg-lighterror dark:hover:bg-darkerror hover:text-erroremphasis dark:hover:text-error hover:border-error/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld hover:bg-lightsuccess dark:hover:bg-darksuccess hover:text-successemphasis dark:hover:text-success'" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold border transition cursor-pointer disabled:opacity-50" :title="getModule('<?= esc($modKey, 'js') ?>').enabled ? '<?= esc(lang('ModuleMng.click_deactivate'), 'js') ?>' : '<?= esc(lang('ModuleMng.click_activate'), 'js') ?>'"><span class="w-1.5 h-1.5 rounded-full" :class="getModule('<?= esc($modKey, 'js') ?>').enabled ? 'bg-success' : 'bg-darklink'"></span><span x-text="getModule('<?= esc($modKey, 'js') ?>').enabled ? '<?= esc(lang('ModuleMng.active'), 'js') ?>' : '<?= esc(lang('ModuleMng.passive'), 'js') ?>'"></span></button>
             <span x-show="getModule('<?= esc($modKey, 'js') ?>').installed !== false && getModule('<?= esc($modKey, 'js') ?>').enabled && !canControlProtected('<?= esc($modKey, 'js') ?>')" x-cloak class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold border bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30"><span class="w-1.5 h-1.5 rounded-full bg-success"></span><span><?= esc(lang('ModuleMng.active')) ?></span></span>
            <?php else: ?>
             <span x-show="getModule('<?= esc($modKey, 'js') ?>').installed === false" x-cloak class="badge-warning"><?= esc(lang('ModuleMng.uninstalled_badge')) ?></span>
             <span x-show="getModule('<?= esc($modKey, 'js') ?>').installed !== false" :class="getModule('<?= esc($modKey, 'js') ?>').enabled ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold border"><span class="w-1.5 h-1.5 rounded-full" :class="getModule('<?= esc($modKey, 'js') ?>').enabled ? 'bg-success' : 'bg-darklink'"></span><span x-text="getModule('<?= esc($modKey, 'js') ?>').enabled ? '<?= esc(lang('ModuleMng.active'), 'js') ?>' : '<?= esc(lang('ModuleMng.passive'), 'js') ?>'"></span></span>
            <?php endif; ?>
           <?php else: ?>
            <span class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md text-xs font-bold bg-lightprimary text-primary border border-primary/20" title="<?= esc(lang('ModuleMng.core_locked_hint'), 'attr') ?>"><i class="pi pi-lock text-xs"></i><span><?= esc(lang('ModuleMng.always_active')) ?></span></span>
           <?php endif; ?>
           <?php if ($canAction): ?>
            <button type="button" x-show="getModule('<?= esc($modKey, 'js') ?>').installed !== false && getModule('<?= esc($modKey, 'js') ?>').hasUpdate" x-cloak @click.stop="window.updateModuleSetup('<?= esc($modKey, 'js') ?>', $el)" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-md text-xs font-bold bg-warning hover:bg-warningemphasis text-white transition cursor-pointer disabled:opacity-50" title="<?= esc(lang('ModuleMng.update_hint'), 'attr') ?>"><i class="pi pi-arrow-circle-up text-xs"></i><span><?= esc(lang('ModuleMng.update_btn')) ?></span></button>
           <?php endif; ?>
           <button type="button" x-show="getModule('<?= esc($modKey, 'js') ?>').installed !== false" @click.stop="openEditModal(getModule('<?= esc($modKey, 'js') ?>'), 'info')" class="btn-light-primary inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-md text-xs font-bold transition cursor-pointer" title="<?= esc(lang('ModuleMng.edit_info_hint'), 'attr') ?>"><i class="pi pi-sliders-h text-xs"></i><span><?= esc(lang('ModuleMng.manage_edit_btn')) ?></span></button>
           <?php if (! $isCore && $canAction): ?>
            <button type="button" x-show="getModule('<?= esc($modKey, 'js') ?>').installed !== false && !getModule('<?= esc($modKey, 'js') ?>').enabled && canControlProtected('<?= esc($modKey, 'js') ?>')" x-cloak @click.stop="window.uninstallModuleSetup('<?= esc($modKey, 'js') ?>', $el)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold bg-lighterror dark:bg-darkerror hover:bg-error text-erroremphasis dark:text-error hover:text-white border border-error/30 transition cursor-pointer disabled:opacity-50" title="<?= esc(lang('ModuleMng.uninstall_hint'), 'attr') ?>"><i class="pi pi-trash text-xs"></i><span><?= esc(lang('ModuleMng.uninstall_btn')) ?></span></button>
           <?php endif; ?>
          </div>
         </td>
        </tr>
       <?php endforeach; ?>
      </tbody>
     </table>
    </div>
   </div>
  </div>

  <?= $this->include('Modules\ModuleMng\Views\modulemng\edit\index'); ?>
  <?= $this->include('Modules\ModuleMng\Views\modulemng\system_tab'); ?>
  <?= $this->include('Modules\ModuleMng\Views\modulemng\audit_tab'); ?>

  <!-- Dynamic Module-Contributed Settings Tabs -->
  <?php foreach (($moduleSettingsTabs ?? []) as $modTab):
   $tabKey     = (string) ($modTab['key'] ?? '');
   $tabCanSave = $canAction && (! array_key_exists('canSave', $modTab) || ! empty($modTab['canSave']));
  ?>
   <form x-show="activeTab === '<?= esc($tabKey, 'js') ?>'" x-cloak action="<?= esc(site_url('/modulemng/save-module-tab/' . urlencode($tabKey)), 'attr') ?>" method="post" @submit.prevent="saveModuleTabAjax($event, '<?= esc($tabKey, 'js') ?>')" class="space-y-6">
    <?= csrf_field() ?>
    <input type="hidden" name="expectedTabHash" :value="getTabHash('<?= esc($tabKey, 'js') ?>', '<?= esc((string) ($modTab['valuesHash'] ?? ''), 'js') ?>')">
    <div class="card card-body p-6 space-y-6">
     <div class="section-header">
      <div class="flex items-center gap-3">
       <div class="section-icon-box"><i class="<?= esc($modTab['icon'] ?? 'pi pi-cog', 'attr') ?> text-base"></i></div>
       <div>
        <h2 class="text-sm font-bold text-ld"><?= esc($modTab['title']) ?></h2>
        <p class="text-xs text-muted mt-0.5"><?= esc($modTab['subtitle'] ?? '') ?></p>
       </div>
      </div>
      <span class="badge-primary"><?= esc($modTab['badge'] ?? $modTab['moduleTitle']) ?></span>
     </div>
     <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
      <?php foreach (($modTab['fields'] ?? []) as $field): ?>
       <?php if (($field['type'] ?? 'text') === 'switch' || ($field['type'] ?? 'text') === 'boolean'): ?>
        <div class="md:col-span-2 pt-2 flex items-center justify-between gap-4 border-t border-ld" x-data="{ swVal: <?= ! empty($field['value']) ? 'true' : 'false' ?> }">
         <input type="hidden" name="<?= esc($field['name'], 'attr') ?>" :value="swVal ? 1 : 0">
         <div class="space-y-0.5 <?= $tabCanSave ? 'cursor-pointer' : '' ?>" @click="<?= $tabCanSave ? 'swVal = !swVal' : '' ?>">
          <span class="text-xs font-bold text-ld block"><?= esc($field['label']) ?></span>
          <?php if (! empty($field['description'])): ?><p class="text-xs text-muted"><?= esc($field['description']) ?></p><?php endif; ?>
         </div>
         <div class="inline-flex items-center gap-2.5 <?= $tabCanSave ? 'cursor-pointer' : 'opacity-70' ?>" @click="<?= $tabCanSave ? 'swVal = !swVal' : '' ?>">
          <button type="button" <?= ! $tabCanSave ? 'disabled' : '' ?> :class="swVal ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="swVal ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
          <span class="text-xs font-semibold w-12 text-left transition-colors" :class="swVal ? 'text-primary' : 'text-muted'" x-text="swVal ? '<?= esc(lang('ModuleMng.active'), 'js') ?>' : '<?= esc(lang('ModuleMng.passive'), 'js') ?>'"></span>
         </div>
        </div>
       <?php elseif (($field['type'] ?? 'text') === 'select'): ?>
        <div class="space-y-1.5">
         <label class="form-label mb-0"><?= esc($field['label']) ?></label>
         <select name="<?= esc($field['name'], 'attr') ?>" <?= ! $tabCanSave ? 'disabled' : '' ?> class="form-select <?= $tabCanSave ? 'cursor-pointer' : 'opacity-70 cursor-not-allowed' ?>">
          <?php foreach (($field['options'] ?? []) as $opt): ?>
           <option value="<?= esc($opt['value'], 'attr') ?>" <?= ((string) ($field['value'] ?? '')) === ((string) $opt['value']) ? 'selected' : '' ?>><?= esc($opt['label']) ?></option>
          <?php endforeach; ?>
         </select>
        </div>
       <?php else: ?>
        <div class="space-y-1.5 <?= ((int) ($field['colSpan'] ?? 1)) === 2 ? 'md:col-span-2' : '' ?>">
         <label class="form-label mb-0"><?= esc($field['label']) ?></label>
         <input type="text" name="<?= esc($field['name'], 'attr') ?>" <?= ! $tabCanSave ? 'disabled' : '' ?> value="<?= esc((string) ($field['value'] ?? ''), 'attr') ?>" placeholder="<?= esc($field['placeholder'] ?? '', 'attr') ?>" class="form-control text-xs<?= ! $tabCanSave ? ' opacity-75' : '' ?>">
        </div>
       <?php endif; ?>
      <?php endforeach; ?>
     </div>
    </div>
    <?php if ($tabCanSave): ?>
     <div class="flex items-center justify-end gap-3">
      <button type="submit" class="btn-sm"><i class="pi pi-check text-xs"></i><span><?= esc($modTab['title']) ?> <?= esc(lang('ModuleMng.save_tab_btn')) ?></span></button>
     </div>
    <?php endif; ?>
   </form>
  <?php endforeach; ?>

  <!-- Uninstall Confirmation Modal (100% Vue Parity) -->
  <template x-teleport="body">
   <div x-show="uninstallModal.open" x-cloak @keydown.escape.window="uninstallModal.open = false" class="modal-backdrop" @click.self="uninstallModal.open = false">
    <div class="modal-card max-w-md w-full p-6 space-y-5">
     <div class="flex items-start gap-4">
      <div class="section-icon-box-error w-12 h-12 text-xl shrink-0"><i class="pi pi-exclamation-triangle"></i></div>
      <div class="space-y-1">
       <h3 class="text-sm font-bold text-ld"><?= esc(lang('ModuleMng.uninstall_confirm_title')) ?> (<span class="font-mono" x-text="uninstallModal.key"></span>)</h3>
       <p class="text-xs text-muted leading-relaxed"><?= esc(lang('ModuleMng.uninstall_confirm_desc')) ?></p>
      </div>
     </div>
     <?php if ($isSuperadmin): ?>
      <label class="flex items-start gap-2.5 p-3 rounded-md border border-error/30 bg-lighterror/60 dark:bg-darkerror/60 cursor-pointer">
       <input type="checkbox" x-model="uninstallModal.purge" class="mt-0.5 rounded border-ld text-error focus:ring-error" />
       <span class="space-y-0.5 text-xs">
        <span class="font-bold text-erroremphasis dark:text-error block"><?= esc(lang('ModuleMng.purge_tables_label')) ?></span>
        <span class="text-muted block"><?= esc(lang('ModuleMng.purge_tables_hint')) ?></span>
       </span>
      </label>
     <?php endif; ?>
     <div class="form-actions">
      <button type="button" @click="uninstallModal.open = false" class="btn-outline"><?= esc(lang('ModuleMng.cancel_btn')) ?></button>
      <button type="button" @click="confirmUninstallModal()" class="btn-error"><i class="pi pi-trash text-xs"></i><span><?= esc(lang('ModuleMng.uninstall_btn')) ?></span></button>
     </div>
    </div>
   </div>
  </template>

  <!-- Sudo Password Verification Modal (100% Vue Parity) -->
  <template x-teleport="body">
   <div x-show="sudoModal.open" x-cloak @keydown.escape.window="sudoModal.open = false" class="modal-backdrop" @click.self="sudoModal.open = false">
    <form @submit.prevent="submitSudoConfirmation()" class="modal-card max-w-md w-full p-6 space-y-4">
     <div class="flex items-start gap-3">
      <div class="section-icon-box-warning"><i class="pi pi-lock text-base"></i></div>
      <div>
       <h3 class="text-sm font-bold text-ld"><?= esc(lang('ModuleMng.sudo_modal_title')) ?></h3>
       <p class="text-xs text-muted mt-1"><?= esc(lang('ModuleMng.sudo_modal_desc')) ?></p>
      </div>
     </div>
     <div x-show="sudoModal.error !== ''" class="alert-error text-xs" x-text="sudoModal.error"></div>
     <div class="space-y-1.5">
      <label class="form-label mb-0"><?= esc(lang('ModuleMng.sudo_password_label')) ?></label>
      <input type="password" x-model="sudoModal.password" placeholder="<?= esc(lang('ModuleMng.sudo_password_ph'), 'attr') ?>" autocomplete="current-password" required class="form-control px-3.5 py-2.5 text-xs" />
     </div>
     <div class="form-actions">
      <button type="button" @click="sudoModal.open = false" class="btn-outline"><?= esc(lang('ModuleMng.cancel_btn')) ?></button>
      <button type="submit" :disabled="sudoModal.submitting" class="btn-sm"><i :class="sudoModal.submitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc(lang('ModuleMng.sudo_confirm_btn')) ?></span></button>
     </div>
    </form>
   </div>
  </template>

  <?= $this->include('Modules\ModuleMng\Views\modulemng\script'); ?>
 </div>
<?php endif; ?>
<?= $this->endSection() ?>
