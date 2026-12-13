<?php
/**
 * ModuleMng — System & Data Edit Sub-Tab Cards (`modulemng/system_tab.php`)
 *
 * Included By: `Modules\ModuleMng\Views\modulemng\index`
 *
 * @var \CodeIgniter\View\View $this
 * @var bool|null              $canAction
 * @var bool|null              $canViewDetails
 * @var bool|null              $isSuperadmin
 * @var bool|null              $canAccessMenuMng
 * @var bool|null              $canAccessRoleMng
 * @var bool|null              $canAccessUserMng
 */
$canAction        = ! empty($canAction);
$canViewDetails   = ! empty($canViewDetails);
$isSuperadmin     = ! empty($isSuperadmin);
$canAccessMenuMng = ! empty($canAccessMenuMng);
$canAccessRoleMng = ! empty($canAccessRoleMng);
$canAccessUserMng = ! empty($canAccessUserMng);
?>
<?php if ($canViewDetails): ?>
 <!-- SUB-TAB 3: SYSTEM & DATA (SIDEBAR MENU, RBAC PERMISSIONS & SQL DATABASE TABLES) -->
 <div x-show="activeTab === 'modules' && editModal.open && editModal.subTab === 'system' && canViewDetails" x-cloak class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <!-- Card 1: Sidebar Menu Items -->
  <div class="card card-body p-6 flex flex-col justify-between gap-4">
   <div class="space-y-4">
    <div class="section-header">
     <div class="flex items-center gap-2.5">
      <div class="section-icon-box-secondary"><i class="pi pi-bars text-sm"></i></div>
      <div>
       <h3 class="text-sm font-bold text-ld"><?= esc(lang('ModuleMng.col_sidebar_menu')) ?></h3>
       <p class="text-xs text-muted"><?= esc(lang('ModuleMng.sys_menu_sub')) ?></p>
      </div>
     </div>
     <span class="badge-secondary" x-text="((editModal.capabilities && editModal.capabilities.menuItems) ? editModal.capabilities.menuItems.length : 0) + ' <?= esc(lang('ModuleMng.menu_unit'), 'js') ?>'"></span>
    </div>
    <template x-if="editModal.capabilities && editModal.capabilities.menuItems && editModal.capabilities.menuItems.length > 0">
     <div class="space-y-2 max-h-80 overflow-y-auto pr-1">
      <template x-for="(mItem, mIdx) in editModal.capabilities.menuItems" :key="mIdx">
       <div class="flex items-center justify-between gap-2 p-2.5 rounded-md border border-ld bg-lightgray/70 dark:bg-darkgray/40">
        <div class="flex items-center gap-2.5 min-w-0">
         <i :class="mItem.icon || 'pi pi-circle'" class="text-xs text-secondary shrink-0"></i>
         <div class="min-w-0">
          <div class="text-xs font-semibold text-ld truncate" x-text="mItem.title"></div>
          <div class="text-xs font-mono text-muted truncate" x-text="mItem.path"></div>
         </div>
        </div>
        <a :href="modulemngPathUrl(mItem.path)" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-primary hover:underline shrink-0"><?= esc(lang('ModuleMng.open_link')) ?></a>
       </div>
      </template>
     </div>
    </template>
    <template x-if="!editModal.capabilities || !editModal.capabilities.menuItems || editModal.capabilities.menuItems.length === 0">
     <div class="text-xs text-muted py-6 text-center"><?= esc(lang('ModuleMng.sys_no_menu')) ?></div>
    </template>
   </div>
   <div class="pt-3 border-t border-ld flex items-center justify-between gap-2">
    <?php if ($canAccessMenuMng): ?>
     <a href="<?= esc(site_url('/menumng'), 'attr') ?>" class="text-xs font-semibold text-primary hover:underline"><?= esc(lang('ModuleMng.go_to_menumng')) ?> →</a>
    <?php else: ?>
     <span class="text-xs text-muted"><?= esc(lang('ModuleMng.go_to_menumng')) ?></span>
    <?php endif; ?>
    <?php if ($canAction): ?>
     <button type="button" @click="window.syncModuleSetup(editModal.key, 'menu', $el)" title="<?= esc(lang('ModuleMng.repair_menu_hint'), 'attr') ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-secondary/30 bg-lightsecondary hover:opacity-90 text-secondary text-xs font-semibold transition cursor-pointer"><i class="pi pi-refresh text-xs"></i><span><?= esc(lang('ModuleMng.repair_menu_btn')) ?></span></button>
    <?php endif; ?>
   </div>
  </div>

  <!-- Card 2: RBAC Permission Definitions & Group Matrix -->
  <div class="card card-body p-6 flex flex-col justify-between gap-4">
   <div class="space-y-4">
    <div class="section-header">
     <div class="flex items-center gap-2.5">
      <div class="section-icon-box-warning"><i class="pi pi-shield text-sm"></i></div>
      <div>
       <h3 class="text-sm font-bold text-ld"><?= esc(lang('ModuleMng.col_rbac')) ?> <?= esc(lang('ModuleMng.sys_rbac_matrix_sfx')) ?></h3>
       <p class="text-xs text-muted"><?= esc(lang('ModuleMng.sys_rbac_sub')) ?></p>
      </div>
     </div>
     <span class="badge-warning" x-text="((editModal.capabilities && editModal.capabilities.permissionList) ? editModal.capabilities.permissionList.length : 0) + ' <?= esc(lang('ModuleMng.perm_unit'), 'js') ?>'"></span>
    </div>
    <template x-if="editModal.capabilities && editModal.capabilities.matrixList && editModal.capabilities.matrixList.length > 0">
     <div class="p-3 rounded-md bg-lightprimary/60 border border-primary/20 space-y-2">
      <div class="flex items-center justify-between">
       <span class="text-xs font-bold tracking-wide text-primary flex items-center gap-1.5"><i class="pi pi-users text-xs"></i><span><?= esc(lang('ModuleMng.preset_matrix_title')) ?></span></span>
       <span class="text-xs font-mono font-bold text-primary" x-text="editModal.capabilities.matrixList.length + ' <?= esc(lang('ModuleMng.role_group_unit'), 'js') ?>'"></span>
      </div>
      <div class="space-y-2">
       <template x-for="(mRow, mIdx) in editModal.capabilities.matrixList" :key="mIdx">
        <div class="p-2.5 rounded-md bg-white dark:bg-dark border border-ld flex items-start justify-between gap-3">
         <div class="flex flex-col items-start gap-1 min-w-0" x-data="{ badgeCls: (g) => { if (g === 'superadmin') { return 'bg-lightsecondary text-secondary border-secondary/30'; } if (g === 'admin') { return 'bg-lightprimary text-primary border-primary/20'; } return 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30'; } }">
          <span :class="badgeCls(mRow.group)" class="px-2 py-0.5 rounded text-xs font-mono font-bold border" x-text="'@' + mRow.group"></span>
          <span class="text-xs font-semibold text-ld" x-text="mRow.title"></span>
          <template x-if="mRow.isCustomGroup"><span class="badge-warning whitespace-nowrap"><?= esc(lang('ModuleMng.module_role_badge')) ?></span></template>
          <template x-if="mRow.isDbModified"><span class="badge-secondary whitespace-nowrap" title="<?= esc(lang('ModuleMng.db_custom_hint'), 'attr') ?>"><?= esc(lang('ModuleMng.db_custom_badge')) ?></span></template>
         </div>
         <div class="flex flex-col items-end gap-1 shrink-0">
          <template x-for="(rule, rIdx) in (mRow.rules || [])" :key="rIdx">
           <span class="badge-neutral font-mono" x-text="rule"></span>
          </template>
         </div>
        </div>
       </template>
      </div>
     </div>
    </template>
    <template x-if="editModal.capabilities && editModal.capabilities.permissionList && editModal.capabilities.permissionList.length > 0">
     <div class="space-y-2 max-h-72 overflow-y-auto pr-1">
      <div class="text-xs font-bold tracking-wide text-muted px-0.5"><?= esc(lang('ModuleMng.defined_perm_keys_title')) ?></div>
      <template x-for="(perm, permIdx) in editModal.capabilities.permissionList" :key="permIdx">
       <div class="p-2.5 rounded-md border border-ld bg-lightgray/70 dark:bg-darkgray/40 space-y-1.5">
        <div class="flex items-center justify-between gap-2 flex-wrap">
         <span class="text-xs font-mono font-bold text-warningemphasis dark:text-warning" x-text="perm.key"></span>
         <template x-if="(perm.directUserCount || (perm.directUsers && perm.directUsers.length) || 0) > 0">
          <button type="button" @click="openPermUsersModal(perm)" class="badge-success cursor-pointer hover:opacity-90 transition"><i class="pi pi-users text-xs"></i><span x-text="'<?= esc(lang('ModuleMng.direct_perm_prefix'), 'js') ?>: ' + (perm.directUserCount || perm.directUsers.length) + ' <?= esc(lang('ModuleMng.member_unit'), 'js') ?>'"></span><i class="pi pi-external-link text-xs"></i></button>
         </template>
         <template x-if="!((perm.directUserCount || (perm.directUsers && perm.directUsers.length) || 0) > 0)">
          <?php if ($canAccessUserMng): ?>
           <a href="<?= esc(site_url('/usermng'), 'attr') ?>" class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-white dark:bg-dark text-muted hover:text-primary border border-ld transition" title="<?= esc(lang('ModuleMng.assign_direct_perm_hint'), 'attr') ?>"><i class="pi pi-user text-xs"></i><span><?= esc(lang('ModuleMng.direct_perm_zero')) ?> →</span></a>
          <?php else: ?>
           <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-white dark:bg-dark text-muted border border-ld"><i class="pi pi-user text-xs"></i><span><?= esc(lang('ModuleMng.direct_perm_zero')) ?></span></span>
          <?php endif; ?>
         </template>
        </div>
        <div class="text-xs text-muted" x-text="perm.description"></div>
       </div>
      </template>
     </div>
    </template>
    <template x-if="!editModal.capabilities || !editModal.capabilities.permissionList || editModal.capabilities.permissionList.length === 0">
     <div class="text-xs text-muted py-6 text-center"><?= esc(lang('ModuleMng.sys_no_perms')) ?></div>
    </template>
   </div>
   <div class="pt-3 border-t border-ld flex items-center justify-between gap-2">
    <?php if ($canAccessRoleMng): ?>
     <a href="<?= esc(site_url('/rolemng'), 'attr') ?>" class="text-xs font-semibold text-primary hover:underline"><?= esc(lang('ModuleMng.go_to_rolemng')) ?> →</a>
    <?php else: ?>
     <span class="text-xs text-muted"><?= esc(lang('ModuleMng.go_to_rolemng')) ?></span>
    <?php endif; ?>
    <?php if ($canAction && $isSuperadmin): ?>
     <button type="button" @click="window.syncModuleSetup(editModal.key, 'rbac', $el)" title="<?= esc(lang('ModuleMng.repair_matrix_hint'), 'attr') ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-warning/30 bg-lightwarning dark:bg-darkwarning hover:opacity-90 text-warningemphasis dark:text-warning text-xs font-semibold transition cursor-pointer"><i class="pi pi-refresh text-xs"></i><span><?= esc(lang('ModuleMng.repair_matrix_btn')) ?></span></button>
    <?php endif; ?>
   </div>
  </div>

  <!-- Card 3: SQL Database Tables -->
  <div class="card card-body p-6 flex flex-col justify-between gap-4">
   <div class="space-y-4">
    <div class="section-header">
     <div class="flex items-center gap-2.5">
      <div class="section-icon-box-success"><i class="pi pi-database text-sm"></i></div>
      <div>
       <h3 class="text-sm font-bold text-ld"><?= esc(lang('ModuleMng.col_sql_table')) ?></h3>
       <p class="text-xs text-muted"><?= esc(lang('ModuleMng.sys_sql_sub')) ?></p>
      </div>
     </div>
     <span :class="(editModal.dbStatus && editModal.dbStatus.ready) ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success' : 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error'" class="px-2.5 py-0.5 rounded-full text-xs font-bold" x-text="((editModal.dbStatus && editModal.dbStatus.installedTables !== undefined) ? (editModal.dbStatus.installedTables + '/' + editModal.dbStatus.totalTables + ' <?= esc(lang('ModuleMng.table_unit'), 'js') ?>') : '0 <?= esc(lang('ModuleMng.table_unit'), 'js') ?>')"></span>
    </div>
    <template x-if="editModal.capabilities && editModal.capabilities.tableList && editModal.capabilities.tableList.length > 0">
     <div class="space-y-2 max-h-80 overflow-y-auto pr-1">
      <template x-for="(tItem, tIdx) in editModal.capabilities.tableList" :key="tIdx">
       <div class="flex items-center justify-between gap-2 p-2.5 rounded-md border border-ld bg-lightgray/70 dark:bg-darkgray/40">
        <span class="text-xs font-mono font-semibold text-ld" x-text="tItem.name"></span>
        <span :class="tItem.installed ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success' : 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error'" class="px-2 py-0.5 rounded text-xs font-bold" x-text="tItem.installed ? '✔ <?= esc(lang('ModuleMng.table_installed'), 'js') ?>' : '✖ <?= esc(lang('ModuleMng.table_missing_short'), 'js') ?>'"></span>
       </div>
      </template>
     </div>
    </template>
    <template x-if="!editModal.capabilities || !editModal.capabilities.tableList || editModal.capabilities.tableList.length === 0">
     <div class="text-xs text-muted py-6 text-center"><?= esc(lang('ModuleMng.sys_no_tables')) ?></div>
    </template>
   </div>
   <div class="pt-3 border-t border-ld flex items-center justify-between gap-2">
    <?php if ($canAction): ?>
     <template x-if="editModal.dbStatus && editModal.dbStatus.hasSchemaFile && !editModal.dbStatus.ready">
      <button type="button" @click="window.syncModuleSetup(editModal.key, 'sql', $el)" class="w-full inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-md border border-warning/30 bg-lightwarning dark:bg-darkwarning hover:opacity-90 text-warningemphasis dark:text-warning text-xs font-bold transition cursor-pointer"><i class="pi pi-database text-xs"></i><span><?= esc(lang('ModuleMng.create_missing_tables_btn')) ?></span></button>
     </template>
     <template x-if="!editModal.dbStatus || !editModal.dbStatus.hasSchemaFile || editModal.dbStatus.ready">
      <div class="w-full flex items-center justify-center gap-1.5 py-1.5 text-xs font-semibold text-successemphasis dark:text-success"><i class="pi pi-check-circle text-xs"></i><span><?= esc(lang('ModuleMng.all_tables_ready_msg')) ?></span></div>
     </template>
    <?php else: ?>
     <div class="w-full flex items-center justify-center gap-1.5 py-1.5 text-xs font-semibold" :class="(editModal.dbStatus && editModal.dbStatus.hasSchemaFile && !editModal.dbStatus.ready) ? 'text-warningemphasis dark:text-warning' : 'text-successemphasis dark:text-success'"><i :class="(editModal.dbStatus && editModal.dbStatus.hasSchemaFile && !editModal.dbStatus.ready) ? 'pi pi-exclamation-triangle' : 'pi pi-check-circle'" class="text-xs"></i><span x-text="(editModal.dbStatus && editModal.dbStatus.hasSchemaFile && !editModal.dbStatus.ready) ? '<?= esc(lang('ModuleMng.table_missing_short'), 'js') ?>' : '<?= esc(lang('ModuleMng.all_tables_ready_msg'), 'js') ?>'"></span></div>
    <?php endif; ?>
   </div>
  </div>
 </div>
<?php endif; ?>
