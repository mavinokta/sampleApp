<?php
/**
 * Site Settings — System Health & Cache Tab (`settings/health_tab.php`)
 *
 * - Included By : `app/Modules/SettingsMng/Views/settings/index.php` (HTML + Alpine.js mode)
 * - Purpose     : Displays runtime KPI metrics, directory permission status, and OPcache / cache reset controls.
 *
 * @var \CodeIgniter\View\View      $this
 * @var array<string, mixed>|null     $healthData
 */
$h          = $healthData ?? [];
$checks     = $h['checks'] ?? [];
$checkItems = [
    'gd_webp'          => lang('Settings.chk_gd_webp'),
    'extensions'       => lang('Settings.chk_extensions'),
    'writable_cache'   => lang('Settings.chk_writable_cache'),
    'writable_logs'    => lang('Settings.chk_writable_logs'),
    'writable_uploads' => lang('Settings.chk_writable_uploads'),
    'csrf'             => lang('Settings.chk_csrf'),
    'throttle'         => lang('Settings.chk_throttle'),
    'invalidchars'     => lang('Settings.chk_invalidchars'),
    'secureheaders'    => lang('Settings.chk_secureheaders'),
    'opcache'          => lang('Settings.chk_opcache'),
];
?>
<!-- TAB 4: SYSTEM HEALTH & CACHE -->
<div x-show="activeTab === 'health'" x-cloak class="space-y-6">
 <div class="card card-body p-6 space-y-6">
  <div class="page-header pb-4 border-b border-ld">
   <div class="flex items-center gap-3">
    <div class="section-icon-box-success">
     <i class="pi pi-heart-fill text-base"></i>
    </div>
    <div>
     <h2 class="text-sm font-bold text-ld"><?= esc(lang('Settings.health_title')) ?></h2>
     <p class="text-xs text-muted mt-0.5"><?= esc(lang('Settings.health_subtitle')) ?></p>
    </div>
   </div>
   <button
    x-show="canAction"
    type="button"
    @click="clearSystemCache()"
    :disabled="isClearingCache"
    class="btn bg-success hover:bg-successemphasis text-white text-xs font-semibold cursor-pointer disabled:opacity-50"
   >
    <i class="pi text-xs" :class="isClearingCache ? 'pi-spin pi-spinner' : 'pi-bolt'"></i>
    <span x-text="isClearingCache ? '<?= esc(lang('Settings.clearing_cache_btn'), 'js') ?>' : '<?= esc(lang('Settings.clear_cache_btn'), 'js') ?>'"><?= esc(lang('Settings.clear_cache_btn')) ?></span>
   </button>
  </div>
  <div x-show="cacheToast" x-cloak :class="cacheToastType === 'error' ? 'alert-error' : 'alert-success'" class="text-xs font-semibold">
   <i class="pi" :class="cacheToastType === 'error' ? 'pi-exclamation-triangle text-error' : 'pi-check-circle text-success'"></i>
   <span x-text="cacheToast"></span>
  </div>

  <!-- Runtime KPI Metrics -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
   <div class="surface-box space-y-1">
    <span class="text-muted block"><?= esc(lang('Settings.metric_php_ci')) ?></span>
    <span class="font-mono font-bold text-ld text-sm block">
     PHP <?= esc((string) ($h['phpVersion'] ?? PHP_VERSION)) ?> / CI <?= esc((string) ($h['ciVersion'] ?? '')) ?>
    </span>
   </div>
   <div class="surface-box space-y-1">
    <span class="text-muted block"><?= esc(lang('Settings.metric_env_mem')) ?></span>
    <span class="font-mono font-bold text-ld text-sm block">
     <?= esc(strtoupper((string) ($h['environment'] ?? ENVIRONMENT))) ?> / <?= esc((string) ($h['memoryLimit'] ?? '-')) ?>
    </span>
   </div>
   <div class="surface-box space-y-1">
    <span class="text-muted block"><?= esc(lang('Settings.metric_db_tables')) ?></span>
    <span class="font-mono font-bold text-ld text-sm block">
     <?= esc((string) ($h['dbDriver'] ?? 'MySQLi')) ?> <?= esc((string) ($h['dbVersion'] ?? '')) ?> (<?= (int) ($h['tableCount'] ?? 0) ?> <?= esc(lang('Settings.tables_unit')) ?>)
    </span>
   </div>
   <div class="surface-box space-y-1">
    <span class="text-muted block"><?= esc(lang('Settings.metric_disk_cache')) ?></span>
    <span class="font-mono font-bold text-ld text-sm block">
     <?= esc((string) ($h['diskFreeGb'] ?? 0)) ?> GB / <?= esc((string) ($h['diskTotalGb'] ?? 0)) ?> GB (<?= esc(strtoupper((string) ($h['cacheHandler'] ?? 'file'))) ?>)
    </span>
    <span class="font-mono text-xs text-muted block">
     <?= esc(lang('Settings.cache_logs_footprint', [(string) ($h['cacheSizeKb'] ?? 0), (string) ($h['logsSizeKb'] ?? 0)])) ?>
    </span>
   </div>
  </div>

  <!-- Health & Security Shield Checklist -->
  <div class="space-y-3">
   <h3 class="text-xs font-bold uppercase tracking-wider text-muted"><?= esc(lang('Settings.health_checks_title')) ?></h3>
   <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
    <?php foreach ($checkItems as $chkKey => $chkLabel): ?>
     <?php $ok = ! empty($checks[$chkKey]); ?>
     <div class="flex items-center justify-between gap-3 p-3.5 rounded-md border <?= $ok ? 'border-success/30 bg-lightsuccess dark:bg-darksuccess' : 'border-error/30 bg-lighterror dark:bg-darkerror' ?>">
      <span class="text-xs font-medium text-ld"><?= esc($chkLabel) ?></span>
      <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold shrink-0 bg-white/70 dark:bg-dark/60 <?= $ok ? 'text-successemphasis dark:text-success' : 'text-erroremphasis dark:text-error' ?>">
       <i class="pi <?= $ok ? 'pi-check-circle' : 'pi-exclamation-triangle' ?> text-xs"></i>
       <span><?= esc($ok ? lang('Settings.status_ok') : lang('Settings.status_warn')) ?></span>
      </span>
     </div>
    <?php endforeach; ?>
   </div>
  </div>
 </div>
</div>
