<?php
/**
 * ModuleMng — Direct Permission Users Inspection Modal (`modulemng/perm_users_modal.php`)
 *
 * Included By: `Modules\ModuleMng\Views\modulemng\edit\index`
 *
 * @var \CodeIgniter\View\View $this
 * @var bool|null              $canAccessUserMng
 */
$canAccessUserMng = ! empty($canAccessUserMng);
?>
<!-- DIRECT PERMISSION USERS MODAL (3-CHAR SEARCH + MAX 10 USERS PAGINATION + USER GROUPS) -->
<template x-teleport="body">
 <div x-show="permUsersModal.open" x-cloak @keydown.escape.window="permUsersModal.open = false" class="modal-backdrop" role="dialog" aria-modal="true">
  <div @click.outside="permUsersModal.open = false" class="modal-card w-full max-w-2xl overflow-hidden flex flex-col max-h-[85vh]">
   <div class="p-5 border-b border-ld flex items-start justify-between gap-4 bg-lightgray/60 dark:bg-darkgray/40">
    <div class="flex items-start gap-3 min-w-0">
     <div class="section-icon-box-success"><i class="pi pi-users text-base"></i></div>
     <div class="min-w-0">
      <div class="flex items-center gap-2 flex-wrap">
       <h3 class="text-sm font-bold text-ld"><?= esc(lang('ModuleMng.perm_users_title')) ?></h3>
       <span class="badge-warning font-mono" x-text="permUsersModal.permission"></span>
       <span class="badge-success" x-text="'<?= esc(lang('ModuleMng.total_label'), 'js') ?> ' + permUsersModal.overallTotal + ' <?= esc(lang('ModuleMng.member_unit'), 'js') ?>'"></span>
      </div>
      <p class="text-xs text-muted mt-1" x-text="permUsersModal.description"></p>
     </div>
    </div>
    <button type="button" @click="permUsersModal.open = false" aria-label="<?= esc(lang('ModuleMng.close_btn'), 'attr') ?>" class="w-8 h-8 rounded-md border border-ld bg-white dark:bg-dark text-muted hover:text-ld flex items-center justify-center transition cursor-pointer shrink-0"><i class="pi pi-times text-xs"></i></button>
   </div>
   <div class="px-5 py-3.5 border-b border-ld space-y-1.5">
    <div class="flex items-center gap-2.5 w-full rounded-md border border-ld bg-lightgray/70 dark:bg-darkgray/60 px-3.5 py-2 focus-within:border-primary focus-within:bg-white dark:focus-within:bg-dark transition">
     <i class="pi pi-search text-xs text-muted shrink-0"></i>
     <input type="text" x-model="permUsersModal.search" maxlength="120" @input.debounce.300ms="onPermUsersSearchInput()" placeholder="<?= esc(lang('ModuleMng.perm_users_search_ph'), 'attr') ?>" class="w-full bg-transparent border-0 p-0 text-xs text-ld placeholder:text-muted focus:outline-hidden focus:ring-0" />
     <template x-if="permUsersModal.search.length > 0">
      <button type="button" @click="permUsersModal.search = ''; fetchPermUsers(1)" aria-label="<?= esc(lang('ModuleMng.close_btn'), 'attr') ?>" class="text-muted hover:text-ld cursor-pointer shrink-0"><i class="pi pi-times-circle text-xs"></i></button>
     </template>
    </div>
    <div class="flex items-center justify-between text-xs text-muted px-0.5">
     <span x-show="permUsersModal.search.trim().length > 0 && permUsersModal.search.trim().length < 3" class="text-warningemphasis dark:text-warning font-medium"><?= esc(lang('ModuleMng.perm_users_min_chars')) ?></span>
     <span x-show="permUsersModal.search.trim().length === 0 || permUsersModal.search.trim().length >= 3"><?= esc(lang('ModuleMng.perm_users_per_page_hint')) ?></span>
     <span x-text="'<?= esc(lang('ModuleMng.matched_label'), 'js') ?>: ' + permUsersModal.total + ' / <?= esc(lang('ModuleMng.total_label'), 'js') ?>: ' + permUsersModal.overallTotal + ' <?= esc(lang('ModuleMng.member_unit'), 'js') ?>'"></span>
    </div>
   </div>
   <div class="p-5 overflow-y-auto space-y-2 flex-1">
    <template x-if="permUsersModal.loading">
     <div class="empty-state flex flex-col items-center gap-2"><i class="pi pi-spin pi-spinner text-lg text-primary"></i><span><?= esc(lang('ModuleMng.perm_users_loading')) ?></span></div>
    </template>
    <template x-if="!permUsersModal.loading && permUsersModal.users.length > 0">
     <div class="space-y-2">
      <template x-for="(uItem, uIdx) in permUsersModal.users" :key="uItem.userId || uIdx">
       <div class="page-header gap-2.5 p-3 rounded-md bg-lightgray/70 dark:bg-darkgray/50 border border-ld hover:border-success/40 transition">
        <div class="flex items-center gap-2.5 flex-wrap min-w-0">
         <div class="section-icon-box-success shrink-0"><i class="pi pi-user text-xs"></i></div>
         <div class="flex items-center gap-2 flex-wrap min-w-0" x-data="{ userBadgeCls: (g) => { if (g === 'superadmin') { return 'bg-lightsecondary text-secondary border-secondary/30'; } if (g === 'admin') { return 'bg-lightprimary text-primary border-primary/20'; } return 'bg-lightgray dark:bg-darkgray text-ld border-ld'; } }">
          <span class="text-xs font-bold text-ld" x-text="uItem.fullName"></span>
          <span class="text-xs font-mono text-muted" x-text="'@' + uItem.username"></span>
          <template x-for="(gName, gIdx) in (uItem.groups || [])" :key="gIdx">
           <span :class="userBadgeCls(gName)" class="px-2 py-0.5 rounded text-xs font-mono font-bold border" x-text="'@' + gName"></span>
          </template>
         </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
         <button x-show="canAction && uItem.canRevoke !== false" type="button" :disabled="permUsersModal.revokingUserId === uItem.userId" @click="revokePermFromUser(uItem)" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md bg-lighterror dark:bg-darkerror hover:opacity-90 border border-error/30 text-xs font-semibold text-erroremphasis dark:text-error transition cursor-pointer disabled:opacity-50" title="<?= esc(lang('ModuleMng.revoke_perm_hint'), 'attr') ?>"><i :class="permUsersModal.revokingUserId === uItem.userId ? 'pi pi-spin pi-spinner' : 'pi pi-trash'" class="text-xs"></i><span><?= esc(lang('ModuleMng.revoke_perm_btn')) ?></span></button>
         <a x-show="Boolean(uItem.editUrl)" :href="uItem.editUrl" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-md bg-white dark:bg-dark border border-ld text-xs font-semibold text-primary hover:bg-lightprimary transition shrink-0"><span><?= esc(lang('ModuleMng.user_perm_link')) ?></span><i class="pi pi-arrow-right text-xs"></i></a>
        </div>
       </div>
      </template>
     </div>
    </template>
    <template x-if="!permUsersModal.loading && permUsersModal.users.length === 0">
     <div class="empty-state"><?= esc(lang('ModuleMng.perm_users_empty')) ?></div>
    </template>
   </div>
   <div class="px-5 py-3.5 border-t border-ld bg-lightgray/60 dark:bg-darkgray/40 page-header">
    <div class="flex items-center gap-3 text-xs text-muted">
     <span x-text="'<?= esc(lang('ModuleMng.page_label'), 'js') ?> ' + permUsersModal.page + ' / ' + permUsersModal.totalPages"></span>
     <?php if ($canAccessUserMng): ?>
      <span>•</span>
      <a href="<?= esc(site_url('/usermng'), 'attr') ?>" class="font-semibold text-primary hover:underline"><?= esc(lang('ModuleMng.all_users_link')) ?> →</a>
     <?php endif; ?>
    </div>
    <div class="flex items-center gap-2">
     <template x-if="permUsersModal.totalPages > 1">
      <div class="flex items-center gap-1.5">
       <button type="button" :disabled="permUsersModal.page <= 1 || permUsersModal.loading" @click="fetchPermUsers(permUsersModal.page - 1)" class="px-3 py-1.5 rounded-md border border-ld bg-white dark:bg-dark text-xs font-semibold text-ld hover:bg-lightgray dark:hover:bg-darkgray disabled:opacity-40 cursor-pointer transition">&larr; <?= esc(lang('ModuleMng.prev_btn')) ?></button>
       <button type="button" :disabled="permUsersModal.page >= permUsersModal.totalPages || permUsersModal.loading" @click="fetchPermUsers(permUsersModal.page + 1)" class="px-3 py-1.5 rounded-md border border-ld bg-white dark:bg-dark text-xs font-semibold text-ld hover:bg-lightgray dark:hover:bg-darkgray disabled:opacity-40 cursor-pointer transition"><?= esc(lang('ModuleMng.next_btn')) ?> &rarr;</button>
      </div>
     </template>
     <button type="button" @click="permUsersModal.open = false" class="btn-outline-sm"><?= esc(lang('ModuleMng.close_btn')) ?></button>
    </div>
   </div>
  </div>
 </div>
</template>
