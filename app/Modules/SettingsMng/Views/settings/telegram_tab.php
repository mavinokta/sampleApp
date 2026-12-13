<?php
/**
 * SettingsMng — HTML + Alpine.js Telegram Security & Event Alerts Tab (`settings/telegram_tab.php`)
 *
 * - Included By : `Modules\SettingsMng\Views\settings\index`
 * - Uses parent `siteSettingsPage()` Alpine state (`tgConfig`, `tgEventGroups`, `saveTelegramConfig`, `sendTelegramTest`).
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<div x-show="activeTab === 'telegram'" x-cloak class="space-y-6">
 <div x-show="tgFeedback !== ''" x-cloak class="items-center text-xs sm:text-sm font-semibold" :class="tgFeedbackType === 'success' ? 'alert-success' : 'alert-error'">
  <i class="pi" :class="tgFeedbackType === 'success' ? 'pi-check-circle text-success' : 'pi-exclamation-triangle text-error'"></i>
  <span x-text="tgFeedback"></span>
 </div>

 <form @submit.prevent="saveTelegramConfig()" @input="canAction && (tgDirty = true)" @change="canAction && (tgDirty = true)" class="space-y-6">
  <div class="card">
   <div class="card-header">
    <div class="flex items-center gap-3">
     <div class="section-icon-box"><i class="pi pi-send text-base"></i></div>
     <div>
      <h2 class="section-title"><?= esc(lang('Settings.telegram.connection_title')) ?></h2>
      <p class="section-subtitle"><?= esc(lang('Settings.telegram.connection_desc')) ?></p>
     </div>
    </div>
    <span :class="tgConfig.botTokenConfigured ? 'badge-success' : 'badge-warning'">
     <i class="pi text-xs" :class="tgConfig.botTokenConfigured ? 'pi-check-circle' : 'pi-exclamation-triangle'"></i>
     <span x-text="tgConfig.botTokenConfigured ? '<?= esc(lang('Settings.telegram.token_configured'), 'js') ?>' : '<?= esc(lang('Settings.telegram.token_missing'), 'js') ?>'"></span>
    </span>
   </div>
   <div class="card-body space-y-5">
    <div class="surface-box p-4 flex items-center justify-between gap-4">
     <div>
      <div class="text-sm font-semibold text-ld"><?= esc(lang('Settings.telegram.master_enable_title')) ?></div>
      <p class="text-xs text-muted"><?= esc(lang('Settings.telegram.master_enable_desc')) ?></p>
     </div>
     <div class="inline-flex items-center gap-3 shrink-0">
      <span :class="tgConfig.enabled ? 'badge-success' : 'badge-neutral'" x-text="tgConfig.enabled ? '<?= esc(lang('Settings.telegram.badge_on'), 'js') ?>' : '<?= esc(lang('Settings.telegram.badge_off'), 'js') ?>'"></span>
      <button type="button" @click="canAction && (tgConfig.enabled = !tgConfig.enabled, tgDirty = true)" :disabled="!canAction" aria-label="<?= esc(lang('Settings.telegram.master_enable_title'), 'attr') ?>" :aria-pressed="tgConfig.enabled ? 'true' : 'false'" :class="tgConfig.enabled ? 'bg-success' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track shrink-0 cursor-pointer disabled:opacity-50">
       <span :class="tgConfig.enabled ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span>
      </button>
     </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
     <div>
      <label class="form-label"><?= esc(lang('Settings.telegram.field_chat_id')) ?></label>
      <input type="text" x-model="tgConfig.chatId" :disabled="!canAction" maxlength="64" class="form-control font-mono" placeholder="123456789">
      <p class="text-xs text-muted mt-1"><?= esc(lang('Settings.telegram.chat_id_hint')) ?></p>
     </div>
     <div>
      <label class="form-label"><?= esc(lang('Settings.telegram.field_cooldown')) ?></label>
      <input type="number" x-model.number="tgConfig.cooldownMinutes" :disabled="!canAction" min="1" max="1440" class="form-control">
     </div>
     <div>
      <label class="form-label"><?= esc(lang('Settings.telegram.field_fail_threshold')) ?></label>
      <input type="number" x-model.number="tgConfig.failedLoginThreshold" :disabled="!canAction" min="1" max="50" class="form-control">
     </div>
     <div>
      <label class="form-label"><?= esc(lang('Settings.telegram.field_login_mode')) ?></label>
      <select x-model="tgConfig.loginMode" :disabled="!canAction" class="form-select">
       <option value="off"><?= esc(lang('Settings.telegram.login_mode_off')) ?></option>
       <option value="admin_only"><?= esc(lang('Settings.telegram.login_mode_admin')) ?></option>
       <option value="all"><?= esc(lang('Settings.telegram.login_mode_all')) ?></option>
      </select>
     </div>
    </div>
   </div>
  </div>

  <div class="grid grid-cols-1 gap-6" :class="tgEventGroups.length ? 'lg:grid-cols-3' : 'lg:grid-cols-2'">
   <div class="card">
    <div class="card-header">
     <div class="flex items-center gap-3">
      <div class="section-icon-box-error"><i class="pi pi-shield text-base"></i></div>
      <div>
       <h2 class="section-title"><?= esc(lang('Settings.telegram.group_security_title')) ?></h2>
       <p class="section-subtitle"><?= esc(lang('Settings.telegram.group_security_desc')) ?></p>
      </div>
     </div>
    </div>
    <div class="card-body space-y-3">
     <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
      <span class="text-xs font-semibold text-ld"><?= esc(lang('Settings.telegram.ev_ip_ban')) ?></span>
      <input type="checkbox" x-model="tgConfig.events.ip_ban" :disabled="!canAction" class="form-check-input">
     </label>
     <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
      <span class="text-xs font-semibold text-ld"><?= esc(lang('Settings.telegram.ev_failed_login')) ?></span>
      <input type="checkbox" x-model="tgConfig.events.failed_login" :disabled="!canAction" class="form-check-input">
     </label>
     <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
      <span class="text-xs font-semibold text-ld"><?= esc(lang('Settings.telegram.ev_throttle')) ?></span>
      <input type="checkbox" x-model="tgConfig.events.throttle_429" :disabled="!canAction" class="form-check-input">
     </label>
     <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
      <span class="text-xs font-semibold text-ld"><?= esc(lang('Settings.telegram.ev_host_block')) ?></span>
      <input type="checkbox" x-model="tgConfig.events.host_block" :disabled="!canAction" class="form-check-input">
     </label>
    </div>
   </div>

   <div class="card">
    <div class="card-header">
     <div class="flex items-center gap-3">
      <div class="section-icon-box"><i class="pi pi-user-plus text-base"></i></div>
      <div>
       <h2 class="section-title"><?= esc(lang('Settings.telegram.group_account_title')) ?></h2>
       <p class="section-subtitle"><?= esc(lang('Settings.telegram.group_account_desc')) ?></p>
      </div>
     </div>
    </div>
    <div class="card-body space-y-3">
     <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
      <span class="text-xs font-semibold text-ld"><?= esc(lang('Settings.telegram.ev_user_register')) ?></span>
      <input type="checkbox" x-model="tgConfig.events.user_register" :disabled="!canAction" class="form-check-input">
     </label>
     <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
      <div class="space-y-0.5">
       <span class="text-xs font-semibold text-ld block"><?= esc(lang('Settings.telegram.ev_support_mail')) ?></span>
       <span x-show="tgConfig.imapMailbox" x-text="tgConfig.imapMailbox" class="text-xs font-mono text-muted block"></span>
      </div>
      <input type="checkbox" x-model="tgConfig.events.support_mail" :disabled="!canAction" class="form-check-input">
     </label>
     <div class="flex items-center justify-between gap-2 text-xs">
      <span :class="tgConfig.imapConfigured ? 'badge-success' : 'badge-warning'">
       <span x-text="tgConfig.imapConfigured ? '<?= esc(lang('Settings.telegram.imap_configured'), 'js') ?>' : '<?= esc(lang('Settings.telegram.imap_missing'), 'js') ?>'"></span>
      </span>
     </div>
     <div>
      <label class="form-label"><?= esc(lang('Settings.telegram.field_imap_interval')) ?></label>
      <select x-model.number="tgConfig.imapIntervalMinutes" :disabled="!canAction" class="form-select">
       <option value="15"><?= esc(lang('Settings.telegram.imap_interval_15')) ?></option>
       <option value="30"><?= esc(lang('Settings.telegram.imap_interval_30')) ?></option>
       <option value="60"><?= esc(lang('Settings.telegram.imap_interval_60')) ?></option>
       <option value="120"><?= esc(lang('Settings.telegram.imap_interval_120')) ?></option>
      </select>
     </div>
     <div class="surface-box p-3 text-xs text-muted leading-relaxed">
      <?= esc(lang('Settings.telegram.login_mode_note')) ?>
     </div>
    </div>
   </div>

   <template x-for="group in tgEventGroups" :key="group.id">
    <div class="card">
     <div class="card-header">
      <div class="flex items-center gap-3">
       <div :class="group.iconBoxClass || 'section-icon-box'"><i class="pi text-base" :class="group.icon || 'pi-bell'"></i></div>
       <div>
        <h2 class="section-title" x-text="group.title"></h2>
        <p class="section-subtitle" x-text="group.subtitle"></p>
       </div>
      </div>
     </div>
     <div class="card-body space-y-3">
      <template x-for="ev in (group.events || [])" :key="ev.key">
       <label class="surface-box p-3 flex items-center justify-between gap-3 cursor-pointer">
        <span class="text-xs font-semibold text-ld" x-text="ev.label"></span>
        <input type="checkbox" x-model="tgConfig.events[ev.key]" :disabled="!canAction" class="form-check-input">
       </label>
      </template>
     </div>
    </div>
   </template>
  </div>

  <div class="form-actions">
   <button type="button" @click="sendTelegramTest()" :disabled="!canAction || tgTesting" class="btn-outline text-xs font-semibold">
    <i class="pi text-xs" :class="tgTesting ? 'pi-spin pi-spinner' : 'pi-send'"></i>
    <span><?= esc(lang('Settings.telegram.test_btn')) ?></span>
   </button>
   <button type="submit" :disabled="!canAction || tgSaving" class="btn text-xs font-semibold">
    <i class="pi text-xs" :class="tgSaving ? 'pi-spin pi-spinner' : 'pi-save'"></i>
    <span><?= esc(lang('Settings.telegram.save_btn')) ?></span>
   </button>
  </div>
 </form>

 <?php
     $tgSteps = [
         ['title' => lang('Settings.guides.tg_step1_title'), 'desc' => lang('Settings.guides.tg_step1_desc')],
         ['title' => lang('Settings.guides.tg_step2_title'), 'desc' => lang('Settings.guides.tg_step2_desc')],
         ['title' => lang('Settings.guides.tg_step3_title'), 'desc' => lang('Settings.guides.tg_step3_desc')],
         ['title' => lang('Settings.guides.tg_step4_title'), 'desc' => lang('Settings.guides.tg_step4_desc')],
     ];
 ?>
 <div class="card card-body p-6 space-y-4">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
   <div class="flex items-center gap-3">
    <div class="section-icon-box-info"><i class="pi pi-book text-base"></i></div>
    <div>
     <h3 class="text-sm font-bold text-ld"><?= esc(lang('Settings.guides.tg_title')) ?></h3>
     <p class="text-xs text-muted mt-0.5"><?= esc(lang('Settings.guides.tg_subtitle')) ?></p>
    </div>
   </div>
   <button type="button" @click="tgGuideOpen = !tgGuideOpen" class="btn-outline-sm shrink-0">
    <i class="pi text-xs" :class="tgGuideOpen ? 'pi-chevron-up' : 'pi-chevron-down'"></i>
    <span x-text="tgGuideOpen ? '<?= esc(lang('Settings.guides.hide_guide'), 'js') ?>' : '<?= esc(lang('Settings.guides.show_guide'), 'js') ?>'"></span>
   </button>
  </div>
  <div x-show="tgGuideOpen" x-cloak class="pt-3 border-t border-ld grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
   <?php foreach ($tgSteps as $step): ?>
    <div class="surface-box p-3.5 space-y-1.5">
     <div class="font-bold text-ld"><?= esc($step['title']) ?></div>
     <p class="text-muted leading-relaxed"><?= esc($step['desc']) ?></p>
    </div>
   <?php endforeach; ?>
  </div>
 </div>
</div>
