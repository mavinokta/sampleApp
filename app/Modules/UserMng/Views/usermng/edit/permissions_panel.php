<?php
/**
 * UserMng — User Roles & Direct Permissions Panel View (`usermng/edit/permissions_panel.php`)
 *
 * Dual-Engine Parity -> `Modules\UserMng\Frontend\views\UserMngEditPermissionsPanel.vue`.
 * - Included By : `Modules\UserMng\Views\usermng\edit\index` (Tab 5 when `$canManagePerms === true`)
 * - State Owner : `userEditState` Alpine.js component (`Modules\UserMng\Views\usermng\edit\script`)
 *
 * @var \CodeIgniter\View\View $this
 * @var int                    $uId   Target Shield user ID
 * @var string                 $uName Target username
 */
?>
<!-- 5. TAB: ROLES & PERMISSIONS -->
<div x-show="activeTab === 'permissions'" x-cloak>
 <div class="space-y-6">
  <div x-show="isPermissionsDirty" x-cloak class="alert-warning justify-between gap-3 text-xs font-semibold">
   <div class="flex items-center gap-2">
    <i class="pi pi-exclamation-circle text-base shrink-0"></i>
    <span><?= esc(lang('UserMng.unsaved_perms_warning')) ?></span>
   </div>
   <button type="button" @click="resetPermissions()" class="btn-outline-sm shrink-0">
    <i class="pi pi-undo text-xs"></i>
    <span><?= esc(lang('UserMng.perm_panel.reset_changes_btn')) ?></span>
   </button>
  </div>
  <form x-ref="permissionsForm" action="<?= esc(site_url('rolemng/updateuserpermissions/' . (int) $uId), 'attr') ?>" method="post" @submit.prevent="submitSudoProtectedForm('permissionsForm', 'permissionsSubmitting')" class="space-y-6">
   <?= csrf_field() ?>
   <div class="card card-body space-y-4">
    <div class="page-header border-b border-ld pb-3">
     <div class="flex items-center gap-2 flex-wrap">
      <i class="pi pi-shield text-primary text-base"></i>
      <h3 class="text-base font-bold text-ld"><?= esc(lang('UserMng.shield_groups_heading')) ?></h3>
      <span class="badge-md text-xs font-mono" x-text="`${userGroups.length} / ${Object.keys(shieldAllGroups).length} <?= esc(lang('UserMng.perm_panel.group_sfx'), 'js') ?>`"></span>
     </div>
     <div class="relative w-full sm:w-64">
      <i class="pi pi-search input-icon-left z-10"></i>
      <input x-model="groupSearchQuery" type="text" placeholder="<?= esc(lang('UserMng.perm_panel.search_group_placeholder'), 'attr') ?>" class="form-control pl-9 pr-4 py-2 text-xs" />
     </div>
    </div>
    <template x-for="gKey in userGroups" :key="'hidden-group-' + gKey"><input type="hidden" name="groups[]" :value="gKey" /></template>
    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
     <template x-for="group in filteredShieldGroups" :key="group.key">
      <div @click="toggleGroup(group.key)" :class="userGroups.includes(group.key) ? 'border-primary bg-lightprimary text-primary shadow-sm ring-2 ring-primary/30' : 'border-ld bg-white dark:bg-dark text-ld hover:border-primary/40'" class="p-3.5 rounded-xl border-2 text-center cursor-pointer transition-all flex flex-col items-center justify-center gap-1.5 relative overflow-hidden">
       <div x-show="userGroups.includes(group.key)" class="absolute -top-1 -right-1 w-5 h-5 rounded-full bg-primary text-white flex items-center justify-center text-xs shadow z-10"><i class="pi pi-check"></i></div>
       <div :class="userGroups.includes(group.key) ? 'bg-primary text-white' : 'bg-lightprimary text-primary border border-primary/25'" class="w-10 h-10 rounded-xl flex items-center justify-center text-base shrink-0 transition-colors mt-1"><i :class="getGroupIcon(group.key)"></i></div>
       <span class="text-xs font-bold leading-tight truncate max-w-full" x-text="group.title || group.key"></span>
       <span class="font-mono text-xs text-muted truncate max-w-full" x-text="'@' + group.key"></span>
       <span class="badge-secondary font-mono mt-0.5" x-text="`${getGroupPermissionCount(group.key)} <?= esc(lang('UserMng.perm_panel.permission_sfx'), 'js') ?>`"></span>
      </div>
     </template>
    </div>
   </div>

   <template x-for="pName in userPermissions" :key="'hidden-perm-' + pName"><input type="hidden" name="permissions[]" :value="pName" /></template>

   <div class="card card-body space-y-6">
    <div class="surface-box flex flex-col xl:flex-row xl:items-center justify-between gap-3">
     <div class="flex items-center gap-3 min-w-0">
      <div class="section-icon-box text-base"><i class="pi pi-key"></i></div>
      <div class="min-w-0">
       <div class="flex items-center gap-2 flex-wrap">
        <h4 class="text-sm font-bold text-ld shrink-0"><?= esc(lang('UserMng.perm_panel.permission_matrix_heading')) ?></h4>
        <span class="badge-md font-mono text-xs shrink-0">@<?= esc($uName) ?></span>
        <span class="badge-success font-mono shrink-0" x-text="`${totalActiveCount} / ${totalPermissionsCount} <?= esc(lang('UserMng.perm_panel.selected_sfx'), 'js') ?>`"></span>
        <button type="button" x-show="userPermissions.length > 0" x-cloak @click="activeCategory = '__direct__'" class="badge-warning font-mono shrink-0 cursor-pointer hover:opacity-85 transition-opacity"><i class="pi pi-key text-xs"></i><span x-text="`+${userPermissions.length} <?= esc(lang('UserMng.direct_perms_sfx'), 'js') ?>`"></span></button>
       </div>
       <p class="text-xs text-muted mt-0.5 truncate"><?= esc(lang('UserMng.permissions_list.assign_direct')) ?></p>
      </div>
     </div>
     <div class="flex flex-col sm:flex-row items-center gap-2.5 shrink-0">
      <div class="relative w-full sm:w-64">
       <i class="pi pi-filter input-icon-left z-10"></i>
       <input x-model="permissionSearchQuery" type="text" placeholder="<?= esc(lang('UserMng.perm_panel.search_perm_placeholder'), 'attr') ?>" class="form-control pl-9 pr-7 py-2 text-xs" />
       <button x-show="permissionSearchQuery" type="button" @click="permissionSearchQuery = ''" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld p-0.5 text-xs cursor-pointer"><i class="pi pi-times"></i></button>
      </div>
      <div class="flex items-center gap-2 w-full sm:w-auto flex-wrap">
       <button type="button" @click="selectAllDirectPermissions()" class="btn-light-primary shrink-0"><i class="pi pi-check-square text-xs"></i><span><?= esc(lang('UserMng.perm_panel.select_all')) ?></span></button>
       <button type="button" @click="clearAllDirectPermissions()" class="btn-outline text-xs shrink-0"><i class="pi pi-minus-circle text-xs"></i><span><?= esc(lang('UserMng.perm_panel.clear_all')) ?></span></button>
       <button type="submit" :disabled="permissionsSubmitting" class="btn text-xs font-bold shrink-0">
        <i :class="permissionsSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-save'" class="text-xs"></i>
        <span><?= esc(lang('UserMng.update_roles_and_perms_btn')) ?></span>
       </button>
      </div>
     </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
     <div class="lg:col-span-4 surface-box p-3 space-y-1.5">
      <h5 class="text-xs font-bold text-muted uppercase tracking-wider px-2.5 py-1 flex items-center justify-between">
       <span><?= esc(lang('UserMng.module_categories_heading')) ?></span>
       <span class="text-xs font-mono font-semibold text-primary" x-text="`${Object.keys(permissionGroups).length} <?= esc(lang('UserMng.perm_panel.category_sfx'), 'js') ?>`"></span>
      </h5>
      <button type="button" @click="activeCategory = '__direct__'" :class="activeCategory === '__direct__' ? 'border-warning bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning font-bold shadow-xs ring-1 ring-warning/30' : 'border-transparent text-ld hover:bg-white dark:hover:bg-darkgray/50'" class="w-full p-2.5 rounded-xl border text-left text-xs transition-all flex items-center justify-between gap-2 cursor-pointer">
       <div class="flex items-center gap-2 min-w-0">
        <div :class="activeCategory === '__direct__' ? 'bg-warning text-white' : 'bg-lightwarning dark:bg-darkwarning text-warning'" class="w-6 h-6 rounded-lg flex items-center justify-center text-xs shrink-0 transition-colors"><i class="pi pi-key"></i></div>
        <span class="truncate uppercase tracking-wider font-semibold"><?= esc(lang('UserMng.direct_perms_category_title')) ?></span>
       </div>
       <span :class="userPermissions.length > 0 ? 'badge-warning font-mono shrink-0' : 'badge-neutral font-mono shrink-0'" x-text="userPermissions.length"></span>
      </button>
      <template x-for="(perms, catKey) in permissionGroups" :key="catKey">
       <button type="button" @click="activeCategory = catKey" :class="activeCategory === catKey ? 'border-primary bg-lightprimary text-primary font-bold shadow-xs ring-1 ring-primary/30' : 'border-transparent text-ld hover:bg-white dark:hover:bg-darkgray/50'" class="w-full p-2.5 rounded-xl border text-left text-xs transition-all flex items-center justify-between gap-2 cursor-pointer">
        <div class="flex items-center gap-2 min-w-0">
         <div :class="activeCategory === catKey ? 'bg-primary text-white' : 'bg-lightgray dark:bg-darkgray text-muted'" class="w-6 h-6 rounded-lg flex items-center justify-center text-xs shrink-0 transition-colors"><i :class="getCategoryIcon(catKey)"></i></div>
         <span class="truncate uppercase tracking-wider font-semibold" x-text="formatCategoryName(catKey)"></span>
        </div>
        <div class="flex items-center gap-1 shrink-0">
         <span x-show="getCategoryDirectCount(catKey) > 0" class="badge-warning font-mono shrink-0" title="<?= esc(lang('UserMng.direct_perms_category_title'), 'attr') ?>"><i class="pi pi-key text-xs"></i><span x-text="getCategoryDirectCount(catKey)"></span></span>
         <span :class="getCategoryActiveCount(catKey) > 0 ? 'badge-success font-mono shrink-0' : 'badge-neutral font-mono shrink-0'" x-text="`${getCategoryActiveCount(catKey)} / ${perms.length}`"></span>
        </div>
       </button>
      </template>
     </div>

     <div class="lg:col-span-8 space-y-4">
      <div class="card p-4 space-y-3">
       <div class="page-header gap-2 border-b border-ld pb-3">
        <div class="flex items-center gap-2">
         <div :class="activeCategory === '__direct__' ? 'bg-lightwarning dark:bg-darkwarning text-warning border-warning/30' : 'bg-lightprimary text-primary border-primary/25'" class="w-8 h-8 rounded-xl border flex items-center justify-center text-sm font-bold"><i :class="activeCategory === '__direct__' ? 'pi pi-key' : getCategoryIcon(activeCategory)"></i></div>
         <div>
          <h4 class="text-xs font-bold text-ld uppercase tracking-wider" x-text="activeCategory === '__direct__' ? '<?= esc(lang('UserMng.direct_perms_category_title'), 'js') ?>' : `${formatCategoryName(activeCategory)} <?= esc(lang('UserMng.perm_panel.module_permissions_sfx'), 'js') ?>`"></h4>
          <p class="text-xs text-muted" x-text="activeCategory === '__direct__' ? '<?= esc(lang('UserMng.direct_perms_category_hint'), 'js') ?>' : '<?= esc(lang('UserMng.perm_panel.manifest_permissions_hint'), 'js') ?>'"></p>
         </div>
        </div>
        <button x-show="activeCategory !== '__direct__'" type="button" @click="toggleAllCategoryPerms(activeCategory)" class="btn-light-primary shrink-0"><i :class="isCategoryFullySelected(activeCategory) ? 'pi pi-times-circle' : 'pi pi-check-circle'" class="text-xs"></i><span x-text="isCategoryFullySelected(activeCategory) ? '<?= esc(lang('UserMng.perm_panel.deselect_all_in_category'), 'js') ?>' : '<?= esc(lang('UserMng.perm_panel.select_all_in_category'), 'js') ?>'"></span></button>
        <button x-show="activeCategory === '__direct__' && userPermissions.length > 0" type="button" @click="clearAllDirectPermissions()" class="btn-outline text-xs shrink-0"><i class="pi pi-minus-circle text-xs"></i><span><?= esc(lang('UserMng.perm_panel.clear_all')) ?></span></button>
       </div>

       <div x-show="activeCategory === '__direct__' && displayedPermissions.length === 0" class="empty-state">
        <i class="pi pi-key text-lg mb-1.5 block text-warning"></i>
        <span><?= esc(lang('UserMng.direct_perms_empty')) ?></span>
       </div>

       <div x-show="displayedPermissions.length > 0" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
        <template x-for="perm in displayedPermissions" :key="perm.name">
         <label :class="[isPermActive(perm.name) ? 'border-primary/70 bg-lightprimary/70 ring-1 ring-primary/30' : 'border-ld bg-white dark:bg-dark hover:border-primary/40', isInherited(perm.name) ? 'cursor-default' : 'cursor-pointer', 'flex items-start gap-3 p-3 rounded-xl border transition-all']">
          <input type="checkbox" :checked="isPermActive(perm.name)" :disabled="isInherited(perm.name)" @change="togglePerm(perm.name)" class="form-check-input mt-0.5 shrink-0 disabled:opacity-60 disabled:cursor-not-allowed" />
          <div class="min-w-0 flex-1">
           <div class="flex items-center justify-between gap-1.5 flex-wrap">
            <div class="text-xs font-bold text-ld truncate" x-text="perm.title || perm.name"></div>
            <div class="flex items-center gap-1 shrink-0">
             <span x-show="activeCategory === '__direct__' && perm._category" class="badge-neutral shrink-0" x-text="formatCategoryName(perm._category)"></span>
             <template x-if="isInherited(perm.name)">
              <span class="badge-warning flex items-center gap-1 shrink-0"><i class="pi pi-users text-xs"></i><span x-text="`<?= esc(lang('UserMng.inherited_prefix'), 'js') ?>: ${getInheritedGroups(perm.name).join(', ')}`"></span></span>
             </template>
             <template x-if="!isInherited(perm.name) && userPermissions.includes(perm.name)">
              <span class="badge-success flex items-center gap-1 shrink-0"><i class="pi pi-check-circle text-xs"></i><span><?= esc(lang('UserMng.direct_badge')) ?></span></span>
             </template>
            </div>
           </div>
           <div class="text-xs font-mono text-primary mt-0.5 truncate" x-text="perm.name"></div>
           <p class="text-xs text-muted mt-1 line-clamp-1" x-text="perm.description" x-show="perm.description"></p>
          </div>
         </label>
        </template>
       </div>
      </div>
     </div>
    </div>

    <div class="form-actions">
     <button x-show="isPermissionsDirty" x-cloak type="button" @click="resetPermissions()" class="btn-outline text-xs">
      <i class="pi pi-undo text-xs"></i>
      <span><?= esc(lang('UserMng.perm_panel.reset_changes_btn')) ?></span>
     </button>
     <button type="submit" :disabled="permissionsSubmitting" class="btn px-6 py-2.5 text-xs font-bold">
      <i :class="permissionsSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-save'" class="text-xs"></i>
      <span><?= esc(lang('UserMng.update_roles_and_perms_btn')) ?></span>
     </button>
    </div>
   </div>
  </form>
 </div>
</div>
