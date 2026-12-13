<?php
/**
 * SettingsMng — HTML + Alpine.js Email (SMTP) Setup Guide Card (`settings/setup_guides_smtp.php`)
 *
 * - Included By : `Modules\SettingsMng\Views\settings\index` (Tab 1: General Information)
 * - Uses parent `siteSettingsPage()` Alpine state (`smtpGuideOpen`, `integrationStatus`).
 *
 * @var \CodeIgniter\View\View $this
 */
$smtpItems = [
    ['title' => lang('Settings.guides.smtp_step1_title'), 'desc' => lang('Settings.guides.smtp_step1_desc')],
    ['title' => lang('Settings.guides.smtp_step2_title'), 'desc' => lang('Settings.guides.smtp_step2_desc')],
    ['title' => lang('Settings.guides.smtp_step3_title'), 'desc' => lang('Settings.guides.smtp_step3_desc')],
    ['title' => lang('Settings.guides.smtp_step4_title'), 'desc' => lang('Settings.guides.smtp_step4_desc')],
];
?>
<div class="card card-body p-6 space-y-4">
 <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
  <div class="flex items-center gap-3">
   <div class="section-icon-box-info"><i class="pi pi-envelope text-base"></i></div>
   <div>
    <h3 class="text-sm font-bold text-ld"><?= esc(lang('Settings.guides.smtp_title')) ?></h3>
    <p class="text-xs text-muted mt-0.5"><?= esc(lang('Settings.guides.smtp_subtitle')) ?></p>
   </div>
  </div>
  <div class="flex items-center gap-2 shrink-0">
   <span :class="integrationStatus.smtpConfigured ? 'badge-success' : 'badge-warning'">
    <i class="pi text-xs" :class="integrationStatus.smtpConfigured ? 'pi-check-circle' : 'pi-exclamation-triangle'"></i>
    <span x-text="integrationStatus.smtpConfigured ? '<?= esc(lang('Settings.guides.smtp_ready'), 'js') ?>' : '<?= esc(lang('Settings.guides.smtp_missing'), 'js') ?>'"></span>
   </span>
   <button type="button" @click="smtpGuideOpen = !smtpGuideOpen" class="btn-outline-sm">
    <i class="pi text-xs" :class="smtpGuideOpen ? 'pi-chevron-up' : 'pi-chevron-down'"></i>
    <span x-text="smtpGuideOpen ? '<?= esc(lang('Settings.guides.hide_guide'), 'js') ?>' : '<?= esc(lang('Settings.guides.show_guide'), 'js') ?>'"></span>
   </button>
  </div>
 </div>

 <div x-show="smtpGuideOpen" x-cloak class="pt-3 border-t border-ld grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
  <?php foreach ($smtpItems as $item): ?>
   <div class="surface-box p-3.5 space-y-1.5">
    <div class="font-bold text-ld"><?= esc($item['title']) ?></div>
    <p class="text-muted leading-relaxed"><?= esc($item['desc']) ?></p>
   </div>
  <?php endforeach; ?>
 </div>
</div>
