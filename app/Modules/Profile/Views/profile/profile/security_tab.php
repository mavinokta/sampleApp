<?php
/**
 * ============================================================================
 * Profile — HTML Security, OAuth, Consent, Devices & Audit Tab (`security_tab.php`)
 * ============================================================================
 * - Included By : `Modules\Profile\Views\profile\profile\index`
 * - Parity With : `Frontend/views/UserProfileSecurityPanel.vue`
 *
 * @var \CodeIgniter\View\View     $this
 * @var array<string, mixed>       $googleData
 * @var bool|null                  $canAction
 * @var bool|null                  $canViewDetails
 * @var bool|null                  $isSuperAdmin
 * @var bool|null                  $isMagicLogin
 * @var bool|null                  $hasLocalPassword
 * @var bool|null                  $googleOAuthConfigured
 * @var list<array<string, mixed>> $loginHistory
 */
$canAct      = ! isset($canAction) || (bool) $canAction;
$canView     = ! isset($canViewDetails) || (bool) $canViewDetails;
$hasLocalPwd = ! isset($hasLocalPassword) || (bool) $hasLocalPassword;
$oauthReady  = ! isset($googleOAuthConfigured) || (bool) $googleOAuthConfigured;
?>
<div x-show="activeTab === 'security'" x-cloak>
 <div class="space-y-6">
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
   <!-- Left Column: Password Change Form -->
   <div class="card p-5 space-y-4">
    <div>
     <h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-lock text-primary text-sm"></i><span><?= esc(lang('Profile.profile_page.password_title')) ?></span></h4>
     <p class="text-xs text-muted mt-0.5"><?= esc(lang('Profile.profile_page.tab_security')) ?></p>
    </div>
    <?php if (! $hasLocalPwd): ?>
    <div class="alert-info items-center text-xs font-semibold">
     <i class="pi pi-info-circle text-sm shrink-0"></i>
     <span><?= esc(lang('Profile.profile_page.set_initial_password_hint')) ?></span>
    </div>
    <?php endif; ?>
    <form action="<?= esc(site_url('/profile/changePassword'), 'attr') ?>" method="post" @submit="if (passwordSubmitting) { $event.preventDefault(); return; } passwordSubmitting = true" class="space-y-4">
     <?= csrf_field(); ?>
     <?php
     $pwFields = [
         ['new_password', lang('Profile.profile_page.new_password'), 'showNewPassword', 'newPasswordInput', 8],
         ['new_password_confirm', lang('Profile.profile_page.new_password_confirm'), 'showConfirmPassword', 'confirmPasswordInput', 8],
     ];
     if (empty($isMagicLogin) && $hasLocalPwd) {
         array_unshift($pwFields, ['current_password', lang('Profile.profile_page.current_password'), 'showCurrentPassword', '', 1]);
     }
     foreach ($pwFields as [$pwKey, $pwLabel, $pwToggleVar, $pwModelVar, $pwMinLen]):
     ?>
     <div class="space-y-1">
      <label class="form-label text-xs"><?= esc($pwLabel) ?></label>
      <div class="relative">
       <input :type="<?= esc($pwToggleVar, 'attr') ?> ? 'text' : 'password'" name="<?= esc($pwKey, 'attr') ?>" <?= $pwMinLen > 1 ? 'minlength="' . $pwMinLen . '"' : '' ?> maxlength="255" <?= $pwModelVar !== '' ? 'x-model="' . esc($pwModelVar, 'attr') . '"' : '' ?> <?= $canAct ? '' : 'disabled' ?> class="form-control pr-10 disabled:opacity-60" required />
       <button type="button" @click="<?= esc($pwToggleVar, 'attr') ?> = !<?= esc($pwToggleVar, 'attr') ?>" class="input-icon-right cursor-pointer hover:text-primary" aria-label="Toggle password visibility">
        <i :class="<?= esc($pwToggleVar, 'attr') ?> ? 'pi pi-eye-slash' : 'pi pi-eye'"></i>
       </button>
      </div>
      <?php if ($pwKey === 'new_password'): ?>
      <p class="form-help"><?= esc(lang('App.password_requirements')) ?></p>
      <?php elseif ($pwKey === 'new_password_confirm'): ?>
      <p x-show="passwordsMismatch" x-cloak class="form-error"><?= esc(lang('Profile.profile_page.password_mismatch')) ?></p>
      <?php endif; ?>
     </div>
     <?php endforeach; ?>
     <div class="flex justify-end pt-2 border-t border-ld">
      <button type="submit" :disabled="<?= $canAct ? '(passwordsMismatch || passwordSubmitting)' : 'true' ?>" class="btn disabled:opacity-50"><i :class="passwordSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-lock'" class="text-xs"></i><span><?= esc(lang('Profile.profile_page.change_password')) ?></span></button>
     </div>
    </form>
   </div>

   <!-- Right Column: Google Account Link -->
   <div class="card p-5 space-y-4">
    <div>
     <h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-google text-primary text-sm"></i><span><?= esc(lang('Profile.profile_page.google_section_title')) ?></span></h4>
     <p class="text-xs text-muted mt-0.5"><?= esc(lang('Profile.profile_page.google_connect_desc')) ?></p>
    </div>
    <div class="card p-4 flex flex-col gap-4">
     <div class="flex items-center gap-3.5">
      <div class="w-10 h-10 rounded-md bg-lightgray dark:bg-darkgray/50 border border-ld flex items-center justify-center shadow-xs shrink-0"><i class="pi pi-google text-primary text-lg"></i></div>
      <div class="grow">
       <div class="flex items-center gap-2">
        <span class="text-sm font-bold text-ld">Google</span>
        <?php if (! empty($googleData['connected'])): ?>
        <span class="badge-success"><?= esc(lang('Profile.profile_page.google_connected')) ?></span>
        <?php else: ?>
        <span class="badge-neutral"><?= esc(lang('Profile.profile_page.google_not_connected')) ?></span>
        <?php endif; ?>
       </div>
       <p class="text-xs text-muted font-mono mt-0.5"><?= ! empty($googleData['connected']) ? esc((string) ($googleData['email'] ?? $googleData['name'])) : esc(lang('Profile.profile_page.google_connect_desc')) ?></p>
      </div>
     </div>
     <?php if ($canAct): ?>
     <div class="pt-2 border-t border-ld flex flex-col items-end gap-2">
      <?php if (! empty($googleData['connected'])): ?>
      <form action="<?= esc(site_url('/profile/google/disconnect'), 'attr') ?>" method="post" x-data="{ confirmUnlink: false }" @submit="if (googleUnlinking) { $event.preventDefault(); return; } googleUnlinking = true" class="flex items-center gap-2">
       <?= csrf_field() ?>
       <button type="button" x-show="!confirmUnlink" @click="confirmUnlink = true" class="btn-light-error shrink-0"><i class="pi pi-times-circle text-xs"></i><span><?= esc(lang('Profile.profile_page.unlink_google')) ?></span></button>
       <template x-if="confirmUnlink">
        <div class="flex items-center gap-1.5">
         <button type="button" @click="confirmUnlink = false" class="btn-outline text-xs"><?= esc(lang('App.action.cancel')) ?></button>
         <button type="submit" :disabled="googleUnlinking" class="btn-error text-xs disabled:opacity-50"><i :class="googleUnlinking ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc(lang('Profile.profile_page.unlink_google')) ?></span></button>
        </div>
       </template>
      </form>
      <?php elseif ($oauthReady): ?>
      <a href="<?= esc(site_url('/profile/google/connect'), 'attr') ?>" class="btn-outline text-xs font-bold"><i class="pi pi-google text-xs text-primary"></i><span><?= esc(lang('Profile.profile_page.connect_with_google')) ?></span></a>
      <?php else: ?>
      <button type="button" disabled class="btn-outline text-xs font-bold opacity-50 cursor-not-allowed"><i class="pi pi-google text-xs"></i><span><?= esc(lang('Profile.profile_page.connect_with_google')) ?></span></button>
      <p class="text-xs text-muted w-full text-right"><?= esc(lang('Profile.google_oauth_missing')) ?></p>
      <?php endif; ?>
     </div>
     <?php endif; ?>
    </div>
   </div>
  </div>

  <!-- Communication Preferences, Data Rights & Session Revocation Grid -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
   <div class="space-y-6">
    <div class="card p-5 space-y-4">
     <div class="flex items-start justify-between gap-3">
      <div>
       <h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-bell text-primary text-sm"></i><span><?= esc(lang('Profile.profile_page.etk_title')) ?></span></h4>
       <p class="text-xs text-muted mt-0.5"><?= esc(lang('Profile.profile_page.etk_subtitle')) ?></p>
      </div>
      <button type="button" @click="<?= $canAct ? 'toggleMarketingConsent()' : '' ?>" :disabled="<?= $canAct ? 'marketingSaving' : 'true' ?>" :class="marketingConsent ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray/50 text-muted border-transparent'" class="px-2.5 py-1 rounded-full text-xs font-bold border shrink-0 cursor-pointer disabled:opacity-60"><span x-text="marketingConsent ? '<?= esc(lang('Profile.profile_page.consent_active'), 'js') ?>' : '<?= esc(lang('Profile.profile_page.consent_passive'), 'js') ?>'"></span></button>
     </div>
     <div @click="<?= $canAct ? 'toggleMarketingConsent()' : '' ?>" class="card p-4 hover:border-primary/50 flex items-center justify-between gap-4 cursor-pointer">
      <span class="text-xs text-ld leading-relaxed"><?= esc(lang('Profile.profile_page.etk_label')) ?></span>
      <button type="button" @click.stop="<?= $canAct ? 'toggleMarketingConsent()' : '' ?>" :disabled="<?= $canAct ? 'marketingSaving' : 'true' ?>" :class="marketingConsent ? 'bg-success hover:bg-successemphasis text-white' : 'bg-lightgray dark:bg-darkgray/50 text-ld'" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-md text-xs font-bold cursor-pointer shrink-0 disabled:opacity-50"><i :class="marketingConsent ? 'pi pi-check' : 'pi pi-times'" class="text-xs"></i><span x-text="marketingConsent ? '<?= esc(lang('Profile.profile_page.consent_active'), 'js') ?>' : '<?= esc(lang('Profile.profile_page.consent_passive'), 'js') ?>'"></span></button>
     </div>
    </div>

    <!-- Data Portability & Account Closure -->
    <div class="card p-5 space-y-4">
     <div>
      <h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-shield text-primary text-sm"></i><span><?= esc(lang('Profile.profile_page.kvkk_rights_title')) ?></span></h4>
      <p class="text-xs text-muted mt-0.5"><?= esc(lang('Profile.profile_page.kvkk_rights_subtitle')) ?></p>
     </div>
     <?php if ($canView): ?>
     <div class="card p-4 flex items-center justify-between gap-3 flex-wrap">
      <div><div class="text-xs font-bold text-ld"><?= esc(lang('Profile.profile_page.export_data_title')) ?></div><p class="text-xs text-muted"><?= esc(lang('Profile.profile_page.export_data_desc')) ?></p></div>
      <a href="<?= esc(site_url('/profile/exportData'), 'attr') ?>" data-no-spa="true" class="btn text-xs font-bold shrink-0"><i class="pi pi-download text-xs"></i><span><?= esc(lang('Profile.profile_page.export_data_btn')) ?></span></a>
     </div>
     <?php else: ?>
     <div class="alert-info items-center text-xs font-semibold"><i class="pi pi-lock text-sm shrink-0"></i><span><?= esc(lang('Profile.view_restricted_notice')) ?></span></div>
     <?php endif; ?>
     <?php if ($canAct): ?>
     <div class="p-4 rounded-md border border-error/30 bg-lighterror/60 dark:bg-darkerror/60 space-y-3">
      <div><div class="text-xs font-bold text-erroremphasis dark:text-error flex items-center gap-1.5"><i class="pi pi-exclamation-triangle text-xs"></i><span><?= esc(lang('Profile.profile_page.delete_account_title')) ?></span></div><p class="text-xs text-muted"><?= esc(lang('Profile.profile_page.delete_account_desc')) ?></p></div>
      <?php if (! empty($isSuperAdmin)): ?>
      <div class="alert-warning p-2.5 text-xs font-semibold"><?= esc(lang('Profile.profile_page.superadmin_delete_blocked')) ?></div>
      <?php else: ?>
      <form action="<?= esc(site_url('/profile/deleteAccount'), 'attr') ?>" method="post" x-data="{ confirmDel: false }" @submit="if (deleteSubmitting) { $event.preventDefault(); return; } deleteSubmitting = true" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
       <?= csrf_field() ?>
       <?php if ($hasLocalPwd): ?>
       <input type="password" name="currentPassword" maxlength="255" required placeholder="<?= esc(lang('Profile.profile_page.delete_password_placeholder'), 'attr') ?>" class="form-control flex-1 text-xs border-error/40 focus:border-error" />
       <?php else: ?>
       <input type="text" name="confirmIdentity" maxlength="254" required placeholder="<?= esc(lang('Profile.profile_page.delete_identity_placeholder'), 'attr') ?>" class="form-control flex-1 text-xs border-error/40 focus:border-error" />
       <?php endif; ?>
       <button type="button" x-show="!confirmDel" @click="confirmDel = true" class="btn-error text-xs shrink-0"><i class="pi pi-trash text-xs"></i><span><?= esc(lang('Profile.profile_page.delete_account_btn')) ?></span></button>
       <template x-if="confirmDel">
        <div class="flex items-center gap-1.5 shrink-0">
         <button type="button" @click="confirmDel = false" class="btn-outline text-xs"><?= esc(lang('App.action.cancel')) ?></button>
         <button type="submit" :disabled="deleteSubmitting" class="btn-error text-xs disabled:opacity-50"><i :class="deleteSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc(lang('Profile.profile_page.delete_account_btn')) ?></span></button>
        </div>
       </template>
      </form>
      <?php endif; ?>
     </div>
     <?php endif; ?>
    </div>
   </div>

   <!-- Right: Active Sessions & Login History -->
   <div class="card p-5 space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
     <div>
      <h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-desktop text-primary text-sm"></i><span><?= esc(lang('Profile.profile_page.login_history_title')) ?></span></h4>
      <p class="text-xs text-muted mt-0.5"><?= esc(lang('Profile.profile_page.login_history_subtitle')) ?></p>
     </div>
     <?php if ($canAct): ?>
     <button type="button" @click="revokeOtherSessions()" :disabled="sessionsRevoking" class="btn-light-warning"><i class="pi pi-sign-out text-xs"></i><span><?= esc(lang('Profile.profile_page.revoke_sessions_btn')) ?> (<span x-text="rememberTokenCount"></span>)</span></button>
     <?php endif; ?>
    </div>
    <div class="space-y-2">
     <div class="text-xs font-bold uppercase tracking-wider text-muted"><?= esc(lang('Profile.profile_page.active_devices_title')) ?></div>
     <template x-for="dev in activeDevices" :key="dev.deviceId">
      <div class="card p-4 flex items-center justify-between gap-3 flex-wrap text-xs">
       <div class="flex items-start gap-3 min-w-0">
        <span :class="dev.isCurrent ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success' : 'bg-lightprimary text-primary'" class="w-9 h-9 rounded-md flex items-center justify-center shrink-0 mt-0.5"><i :class="'pi ' + (dev.deviceIcon || 'pi-desktop')" class="text-sm"></i></span>
        <div class="space-y-0.5 min-w-0">
         <div class="flex items-center gap-2 flex-wrap">
          <span class="font-bold text-ld" x-text="dev.deviceName"></span>
          <template x-if="dev.isCurrent"><span class="badge-success"><?= esc(lang('Profile.profile_page.current_device_badge')) ?></span></template>
         </div>
         <div class="text-xs font-mono text-muted flex items-center gap-2 flex-wrap"><span x-text="dev.ipAddress"></span><span>·</span><span x-text="dev.lastActiveAt"></span></div>
        </div>
       </div>
       <template x-if="canAction && !dev.isCurrent">
        <button type="button" @click="revokeSingleDevice(dev.deviceId)" :disabled="deviceRevokingId === dev.deviceId" class="btn-light-error shrink-0"><i class="pi pi-power-off text-xs"></i><span><?= esc(lang('Profile.profile_page.revoke_single_device_btn')) ?></span></button>
       </template>
      </div>
     </template>
    </div>
    <div class="pt-2 border-t border-ld">
     <div class="text-xs font-bold uppercase tracking-wider text-muted mb-2"><?= esc(lang('Profile.profile_page.login_logs_sub_header')) ?></div>
     <?php if (! $canView): ?>
     <div class="alert-info items-center text-xs font-semibold"><i class="pi pi-lock text-sm shrink-0"></i><span><?= esc(lang('Profile.view_restricted_notice')) ?></span></div>
     <?php elseif (empty($loginHistory)): ?>
     <div class="card p-4 text-xs text-muted text-center"><?= esc(lang('Profile.profile_page.login_history_empty')) ?></div>
     <?php else: ?>
     <div class="space-y-2 max-h-80 overflow-y-auto pr-1">
      <?php foreach ($loginHistory as $lRow): $isOk = ! empty($lRow['success']); ?>
      <div class="card p-4 flex items-center justify-between gap-2 flex-wrap text-xs">
       <div class="space-y-1 min-w-0">
        <div class="flex items-center gap-2">
         <span class="px-2 py-0.5 rounded-full text-xs font-bold <?= $isOk ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success' : 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error' ?>"><?= $isOk ? esc(lang('Profile.profile_page.login_success')) : esc(lang('Profile.profile_page.login_failed')) ?></span>
         <span class="font-mono font-semibold text-ld"><?= esc((string) ($lRow['ipAddress'] ?? '')) ?></span>
        </div>
        <p class="text-xs text-muted truncate" title="<?= esc((string) ($lRow['userAgent'] ?? ''), 'attr') ?>"><?= esc((string) ($lRow['userAgent'] ?? '')) ?></p>
       </div>
       <span class="text-xs font-mono text-muted shrink-0"><?= esc((string) ($lRow['date'] ?? '')) ?></span>
      </div>
      <?php endforeach; ?>
     </div>
     <?php endif; ?>
    </div>
   </div>
  </div>

  <!-- Reactive Audit Trail Card -->
  <div class="card p-5 space-y-4">
   <div>
    <h4 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-history text-primary text-sm"></i><span><?= esc(lang('Profile.profile_page.audit_title')) ?></span></h4>
    <p class="text-xs text-muted mt-0.5"><?= esc(lang('Profile.profile_page.audit_subtitle')) ?></p>
   </div>
   <?php if (! $canView): ?>
   <div class="alert-info items-center text-xs font-semibold"><i class="pi pi-lock text-sm shrink-0"></i><span><?= esc(lang('Profile.view_restricted_notice')) ?></span></div>
   <?php else: ?>
   <div x-show="!auditHistory || auditHistory.length === 0" class="card p-4 text-xs text-muted text-center"><?= esc(lang('Profile.profile_page.audit_empty')) ?></div>
   <div x-show="auditHistory && auditHistory.length > 0" class="space-y-2.5 max-h-72 overflow-y-auto pr-1">
    <template x-for="logItem in auditHistory" :key="logItem.id || logItem.created_at">
     <div class="card p-4 flex items-center justify-between gap-2 flex-wrap text-xs">
      <div class="flex items-center gap-2 flex-wrap">
       <span class="badge-primary uppercase" x-text="logItem.action || 'update'"></span>
       <template x-for="[field, diff] in Object.entries((logItem.details && logItem.details.changes) ? logItem.details.changes : {})" :key="field">
        <span class="font-mono text-xs text-ld">
         <b x-text="field + ':'"></b>
         <span class="text-erroremphasis dark:text-error line-through" x-text="diff.old || '—'"></span>
         →
         <span class="text-successemphasis dark:text-success font-semibold" x-text="diff.new || '—'"></span>
        </span>
       </template>
      </div>
      <div class="text-xs font-mono text-muted shrink-0 flex items-center gap-2">
       <span x-show="logItem.ip_address" x-text="logItem.ip_address"></span>
       <span x-text="logItem.created_at"></span>
      </div>
     </div>
    </template>
   </div>
   <?php endif; ?>
  </div>
 </div>
</div>
