<?php
/**
 * UserMng — User Security, Password Reset & Audit Trail View (`usermng/edit/security_panel.php`)
 *
 * Dual-Engine Parity -> `Modules\UserMng\Frontend\views\UserMngEditSecurityPanel.vue`.
 * - Included By : `Modules\UserMng\Views\usermng\edit\index` (Tab 4)
 * - State Owner : `userEditState` Alpine.js component (`Modules\UserMng\Views\usermng\edit\script`)
 *
 * @var \CodeIgniter\View\View          $this
 * @var int                             $uId          Target Shield user ID
 * @var string                          $uName        Target username
 * @var string                          $uEmail       Target primary email address
 * @var bool                            $uIsSelf      Whether the acting user is editing their own record
 * @var bool                            $isReadOnly   Whether the edit screen is read-only
 * @var list<array<string, mixed>>|null $auditHistory Merged user and profile audit log entries
 */
$logsList = is_array($auditHistory ?? null) ? $auditHistory : [];
?>
<!-- 4. TAB: SECURITY & PASSWORD + AUDIT TRAIL -->
<div x-show="activeTab === 'security'" x-cloak>
 <div class="space-y-8">
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
   <div class="<?= $isReadOnly ? 'lg:col-span-3' : 'lg:col-span-2' ?> space-y-5">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
     <div class="space-y-1">
      <label class="form-label text-xs"><?= esc(lang('UserMng.username_readonly')) ?></label>
      <input type="text" value="<?= esc($uName, 'attr') ?>" class="form-control bg-lightgray dark:bg-darkgray/60 text-muted text-xs font-medium cursor-not-allowed" disabled readonly />
     </div>
     <div class="space-y-1">
      <label class="form-label text-xs"><?= esc(lang('UserMng.registered_email_readonly')) ?></label>
      <input type="email" value="<?= esc($uEmail ?: lang('UserMng.no_email_address'), 'attr') ?>" class="form-control bg-lightgray dark:bg-darkgray/60 text-muted text-xs font-medium cursor-not-allowed" disabled readonly />
     </div>
    </div>

    <!-- Audit Trail Timeline -->
    <div class="card card-body space-y-4">
     <div class="section-header">
      <div class="flex items-center gap-2.5">
       <span class="w-8 h-8 rounded-xl bg-lightprimary text-primary flex items-center justify-center"><i class="pi pi-history text-sm"></i></span>
       <div>
        <h3 class="text-sm font-semibold text-ld"><?= esc(lang('UserMng.audit_trail_title')) ?></h3>
        <p class="text-xs text-muted"><?= esc(lang('UserMng.audit_trail_subtitle')) ?></p>
       </div>
      </div>
      <span class="badge-neutral">
       <?= count($logsList) ?> <?= esc(lang('UserMng.audit_action_sfx')) ?>
      </span>
     </div>

     <?php if (empty($logsList)): ?>
      <div class="empty-state">
       <i class="pi pi-info-circle text-lg mb-1.5 block"></i>
       <?= esc(lang('UserMng.audit_empty')) ?>
      </div>
     <?php else: ?>
      <div class="relative pl-5 space-y-4 before:content-[''] before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-border dark:before:bg-darkborder max-h-72 overflow-y-auto pr-2">
       <?php foreach ($logsList as $log):
        $act = strtolower((string) ($log['action'] ?? 'update'));
        [$dotClass, $badgeClass, $actLabelKey] = match ($act) {
            'create', 'restore' => [
                'bg-success ring-lightsuccess dark:ring-darksuccess',
                'badge-success',
                $act === 'restore' ? 'App.audit.act_restore' : 'App.audit.act_create',
            ],
            'delete', 'purge' => [
                'bg-error ring-lighterror dark:ring-darkerror',
                'badge-error',
                $act === 'purge' ? 'App.audit.act_purge' : 'App.audit.act_delete',
            ],
            default => [
                'bg-warning ring-lightwarning dark:ring-darkwarning',
                'badge-warning',
                'App.audit.act_update',
            ],
        };
       ?>
        <div class="relative group">
         <span class="absolute -left-4.25 top-1.5 w-3 h-3 rounded-full ring-4 <?= esc($dotClass, 'attr') ?>"></span>
         <div class="timeline-card">
          <div class="flex flex-wrap items-center justify-between gap-2">
           <div class="flex items-center gap-2">
            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold uppercase <?= esc($badgeClass, 'attr') ?>"><?= esc(lang($actLabelKey)) ?></span>
            <span class="text-xs font-medium text-ld flex items-center gap-1"><i class="pi pi-user text-xs text-muted"></i><?= esc($log['username'] ?? lang('UserMng.system_actor')) ?></span>
            <?php if (! empty($log['ip_address'])): ?>
             <span class="px-2 py-0.5 rounded bg-white dark:bg-dark border border-ld font-mono text-xs text-muted flex items-center gap-1"><i class="pi pi-globe text-xs"></i><?= esc($log['ip_address']) ?></span>
            <?php endif; ?>
           </div>
           <span class="text-xs font-mono text-muted"><?= esc($log['created_at'] ?? '') ?></span>
          </div>
          <?php if (! empty($log['details']['changes']) && is_array($log['details']['changes'])): ?>
           <div class="space-y-1.5 pt-1">
            <?php foreach ($log['details']['changes'] as $field => $diff):
             $oldStr = ($diff['old'] ?? '') === '' ? '—' : (string) $diff['old'];
             $newStr = ($diff['new'] ?? '') === '' ? '—' : (string) $diff['new'];
            ?>
             <div class="diff-row">
              <span class="font-semibold text-ld"><?= esc((string) $field) ?>:</span>
              <span class="line-through text-erroremphasis dark:text-error bg-lighterror dark:bg-darkerror px-1.5 py-0.5 rounded font-mono text-xs"><?= esc($oldStr) ?></span>
              <i class="pi pi-arrow-right text-xs text-muted"></i>
              <span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1.5 py-0.5 rounded font-mono text-xs font-semibold"><?= esc($newStr) ?></span>
             </div>
            <?php endforeach; ?>
           </div>
          <?php endif; ?>
         </div>
        </div>
       <?php endforeach; ?>
      </div>
     <?php endif; ?>
    </div>
   </div>

   <?php if (! $isReadOnly): ?>
    <form x-ref="securityForm" action="<?= esc(site_url('usermng/changepassword/' . (int) $uId), 'attr') ?>" method="post" @submit.prevent="if (newPassword === confirmPassword) submitSudoProtectedForm('securityForm', 'securitySubmitting')" class="space-y-4 surface-box self-start">
     <?= csrf_field() ?>
     <h4 class="text-xs font-bold text-ld uppercase tracking-wider flex items-center gap-2 border-b border-ld pb-3">
      <i class="pi pi-key text-primary"></i> <?= esc(lang('UserMng.security.change_password')) ?>
     </h4>
     <p class="text-xs text-muted leading-relaxed"><?= esc($uIsSelf ? lang('UserMng.security_tab.password_change_info') : lang('UserMng.security_tab.admin_password_change_info')) ?></p>
     <?php if ($uIsSelf): ?>
      <div class="space-y-1">
       <label class="form-label text-xs"><?= esc(lang('UserMng.security.current_password')) ?> <span class="text-error">*</span></label>
       <div class="relative">
        <input :type="showCurrentPassword ? 'text' : 'password'" name="currentPassword" autocomplete="current-password" required placeholder="••••••••" class="form-control pr-9 text-xs" />
        <button
         type="button"
         @click="showCurrentPassword = !showCurrentPassword"
         class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld cursor-pointer p-1"
         :title="showCurrentPassword ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'"
         :aria-label="showCurrentPassword ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'"
        >
         <i :class="showCurrentPassword ? 'pi pi-eye-slash' : 'pi pi-eye'" class="text-xs"></i>
        </button>
       </div>
      </div>
     <?php endif; ?>
     <div class="flex flex-wrap items-center gap-1.5">
      <button type="button" @click="generatePassword()" class="btn-outline-sm text-xs">
       <i class="pi pi-key text-xs"></i>
       <span><?= esc(lang('UserMng.generate_password_btn')) ?></span>
      </button>
      <button type="button" x-show="newPassword !== ''" x-cloak @click="copyPassword()" class="btn-outline-sm text-xs">
       <i :class="passwordCopied ? 'pi pi-check text-success' : 'pi pi-copy'" class="text-xs"></i>
       <span x-text="passwordCopied ? '<?= esc(lang('UserMng.password_copied'), 'js') ?>' : '<?= esc(lang('UserMng.copy_password_btn'), 'js') ?>'"></span>
      </button>
     </div>
     <div class="space-y-1">
      <label class="form-label text-xs"><?= esc(lang('UserMng.security.new_password')) ?></label>
      <div class="relative">
       <input :type="showNewPassword ? 'text' : 'password'" name="newPassword" x-model="newPassword" required minlength="8" maxlength="72" autocomplete="new-password" placeholder="<?= esc(lang('UserMng.min_8_chars_placeholder'), 'attr') ?>" class="form-control pr-9 text-xs" />
       <button
        type="button"
        @click="showNewPassword = !showNewPassword"
        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld cursor-pointer p-1"
        :title="showNewPassword ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'"
        :aria-label="showNewPassword ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'"
       >
        <i :class="showNewPassword ? 'pi pi-eye-slash' : 'pi pi-eye'" class="text-xs"></i>
       </button>
      </div>
     </div>
     <div class="space-y-1">
      <label class="form-label text-xs"><?= esc(lang('UserMng.security.confirm_password')) ?></label>
      <div class="relative">
       <input :type="showConfirmPassword ? 'text' : 'password'" name="confirmPassword" x-model="confirmPassword" required minlength="8" maxlength="72" autocomplete="new-password" placeholder="<?= esc(lang('UserMng.repeat_password_placeholder'), 'attr') ?>" class="form-control pr-9 text-xs" />
       <button
        type="button"
        @click="showConfirmPassword = !showConfirmPassword"
        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld cursor-pointer p-1"
        :title="showConfirmPassword ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'"
        :aria-label="showConfirmPassword ? '<?= esc(lang('UserMng.hide_password'), 'js') ?>' : '<?= esc(lang('UserMng.show_password'), 'js') ?>'"
       >
        <i :class="showConfirmPassword ? 'pi pi-eye-slash' : 'pi pi-eye'" class="text-xs"></i>
       </button>
      </div>
      <p x-show="confirmPassword !== '' && newPassword !== confirmPassword" x-cloak class="text-xs font-medium text-error"><?= esc(lang('UserMng.security_tab.passwords_not_match')) ?></p>
     </div>
     <p class="text-xs text-muted leading-relaxed"><?= esc(lang('App.password_requirements')) ?></p>
     <button type="submit" :disabled="securitySubmitting || (confirmPassword !== '' && newPassword !== confirmPassword)" class="btn w-full justify-center text-xs font-bold mt-2">
      <i :class="securitySubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-lock'" class="text-xs"></i>
      <span><?= esc(lang('UserMng.security.update')) ?></span>
     </button>
    </form>
   <?php endif; ?>
  </div>
 </div>
</div>
