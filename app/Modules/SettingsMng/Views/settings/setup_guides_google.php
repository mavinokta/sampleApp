<?php
/**
 * SettingsMng — HTML + Alpine.js Google OAuth 2.0 Setup Guide Card (`settings/setup_guides_google.php`)
 *
 * - Included By : `Modules\SettingsMng\Views\settings\index` (Tab 3: Membership & Security)
 * - Uses parent `siteSettingsPage()` Alpine state (`googleGuideOpen`, `integrationStatus`).
 *
 * @var \CodeIgniter\View\View $this
 */
$googleItems = [
    ['title' => lang('Settings.guides.google_step1_title'), 'desc' => lang('Settings.guides.google_step1_desc')],
    ['title' => lang('Settings.guides.google_step2_title'), 'desc' => lang('Settings.guides.google_step2_desc')],
    ['title' => lang('Settings.guides.google_step3_title'), 'desc' => lang('Settings.guides.google_step3_desc')],
    ['title' => lang('Settings.guides.google_step4_title'), 'desc' => lang('Settings.guides.google_step4_desc')],
];
?>
<div class="card card-body p-6 space-y-4">
 <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
  <div class="flex items-center gap-3">
   <div class="section-icon-box"><i class="pi pi-google text-base"></i></div>
   <div>
    <h3 class="text-sm font-bold text-ld"><?= esc(lang('Settings.guides.google_title')) ?></h3>
    <p class="text-xs text-muted mt-0.5"><?= esc(lang('Settings.guides.google_subtitle')) ?></p>
   </div>
  </div>
  <div class="flex items-center gap-2 shrink-0">
   <span :class="integrationStatus.googleConfigured ? 'badge-success' : 'badge-warning'">
    <i class="pi text-xs" :class="integrationStatus.googleConfigured ? 'pi-check-circle' : 'pi-exclamation-triangle'"></i>
    <span x-text="integrationStatus.googleConfigured ? '<?= esc(lang('Settings.guides.google_ready'), 'js') ?>' : '<?= esc(lang('Settings.guides.google_missing'), 'js') ?>'"></span>
   </span>
   <button type="button" @click="googleGuideOpen = !googleGuideOpen" class="btn-outline-sm">
    <i class="pi text-xs" :class="googleGuideOpen ? 'pi-chevron-up' : 'pi-chevron-down'"></i>
    <span x-text="googleGuideOpen ? '<?= esc(lang('Settings.guides.hide_guide'), 'js') ?>' : '<?= esc(lang('Settings.guides.show_guide'), 'js') ?>'"></span>
   </button>
  </div>
 </div>

 <div x-show="googleGuideOpen" x-cloak class="pt-3 border-t border-ld space-y-4 text-xs">
  <div class="surface-box p-3.5 grid grid-cols-1 md:grid-cols-3 gap-3">
   <div>
    <span class="font-semibold text-ld block mb-1"><?= esc(lang('Settings.guides.google_origin_lbl')) ?></span>
    <code class="text-primary font-mono break-all" x-text="integrationStatus.originUrl || ''"></code>
   </div>
   <div>
    <span class="font-semibold text-ld block mb-1"><?= esc(lang('Settings.guides.google_auth_cb_lbl')) ?></span>
    <code class="text-primary font-mono break-all" x-text="integrationStatus.googleAuthCallbackUrl || ''"></code>
   </div>
   <div>
    <span class="font-semibold text-ld block mb-1"><?= esc(lang('Settings.guides.google_prof_cb_lbl')) ?></span>
    <code class="text-primary font-mono break-all" x-text="integrationStatus.googleProfileCallbackUrl || ''"></code>
   </div>
  </div>
  <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
   <?php foreach ($googleItems as $item): ?>
    <div class="surface-box p-3.5 space-y-1.5">
     <div class="font-bold text-ld"><?= esc($item['title']) ?></div>
     <p class="text-muted leading-relaxed"><?= esc($item['desc']) ?></p>
    </div>
   <?php endforeach; ?>
  </div>
 </div>
</div>
