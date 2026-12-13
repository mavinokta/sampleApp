<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>
<?= $this->section('title') ?><?= esc(lang('Settings.title')) ?><?= $this->endSection() ?>
<?= $this->section('content') ?>

<?php
/**
 * SettingsMng — Dual-Engine View Template (`settings/index.php`)
 *
 * - Vue Mode  : Includes `settings/content.php`
 * - HTML Mode : Renders the HTML + Alpine.js view + sub-tabs + scripts
 *
 * - Called By : `Modules\SettingsMng\Controllers\SettingsController`
 *
 * @var \CodeIgniter\View\View      $this
 * @var string|null                   $frontendEngine
 * @var string                        $viewFolder
 * @var string                        $subViewFolder
 * @var array<string, mixed>|null     $settings
 * @var string|null                   $settingsHash
 * @var string|null                   $hostProfilesHash
 * @var list<array<string, mixed>>    $landingOptions
 * @var list<array<string, string>>   $availableLanguages
 * @var list<array<string, mixed>>    $auditHistory
 * @var array<string, mixed>|null     $healthData
 * @var bool|null                     $canViewDetails
 * @var bool|null                     $canAction
 * @var bool|null                     $isSuperadmin
 * @var bool|null                     $canAccessAuditMng
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
 <?= $this->include('Modules\SettingsMng\Views\settings\content'); ?>
<?php else: ?>
 <?php
  $jsonFlags       = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE;
  $firstLandingKey = (string) ($landingOptions[0]['key'] ?? 'login_only');
  $hasViewDetails  = ! empty($canViewDetails);
  $hasAction       = ! empty($canAction);
  $alpinePayload   = [
   'selectedLanding'     => (string) ($settings['defaultLandingTheme'] ?? $firstLandingKey),
   'selectedColorTheme'  => (string) ($settings['defaultColorTheme'] ?? 'Blue_Theme'),
   'defaultEngine'       => (string) old('defaultEngine', (string) ($settings['defaultEngine'] ?? 'html')),
   'defaultLanguage'     => (string) old('defaultLanguage', (string) ($settings['defaultLanguage'] ?? 'tr')),
   'supportedEngines'    => array_values((array) ($settings['supportedEngines'] ?? ['html', 'vue'])),
   'supportedLanguages'  => array_values((array) ($settings['supportedLanguages'] ?? ['tr', 'en'])),
   'langFlagSvgMap'      => array_column($availableLanguages ?? [], 'flagSvg', 'code'),
   'landingBadges'       => array_column($landingOptions ?? [], 'badge', 'key'),
   'landingLabels'       => array_column($landingOptions ?? [], 'label', 'key'),
   'allowEngineSwitch'   => ! empty($settings['allowEngineSwitch']),
   'allowLanguageSwitch' => ! empty($settings['allowLanguageSwitch']),
   'allowThemeSwitch'    => ! empty($settings['allowThemeSwitch']),
   'allowRegistration'   => ! empty($settings['allowRegistration']),
   'allowGoogleLogin'    => ! empty($settings['allowGoogleLogin']),
   'force2FA'            => ! empty($settings['force2FA']),
   'maintenanceMode'     => ! empty($settings['maintenanceMode']),
   'settingsHash'        => (string) ($settingsHash ?? ''),
   'hostProfilesHash'    => (string) ($hostProfilesHash ?? ''),
   'csrfHeader'          => csrf_header(),
   'csrfHash'            => csrf_hash(),
   'csrfUrl'             => site_url('/settings/csrf'),
   'setLandingUrl'       => site_url('/settings/set-landing'),
   'clearCacheUrl'         => site_url('/settings/clear-cache'),
   'saveHostProfilesUrl'   => site_url('/settings/host-profiles'),
   'saveSecurityPolicyUrl' => site_url('/settings/security-policy'),
   'saveTelegramUrl'       => site_url('/settings/telegram/save'),
   'testTelegramUrl'       => site_url('/settings/telegram/test'),
   'securityPolicy'        => $securityPolicy ?? [],
   'coreSecuritySummary'   => $coreSecuritySummary ?? [],
   'tgConfig'              => $tgConfig ?? [],
   'tgEventGroups'         => $tgEventGroups ?? [],
   'integrationStatus'     => $integrationStatus ?? [],
   'isSuperadmin'          => (bool) ($isSuperadmin ?? false),
   'canAction'             => $hasAction,
   'canViewDetails'        => $hasViewDetails,
   'hostProfiles'          => $hostProfiles ?? [],
   'currentHost'           => $currentHost ?? '',
   'optionalModules'       => $optionalModules ?? [],
  ];
  $colorThemes = [
   ['key' => 'Blue_Theme', 'label' => lang('Settings.color_theme_blue'), 'swatch' => 'theme-swatch-blue'],
   ['key' => 'Aqua_Theme', 'label' => lang('Settings.color_theme_aqua'), 'swatch' => 'theme-swatch-aqua'],
   ['key' => 'Purple_Theme', 'label' => lang('Settings.color_theme_purple'), 'swatch' => 'theme-swatch-purple'],
   ['key' => 'Green_Theme', 'label' => lang('Settings.color_theme_green'), 'swatch' => 'theme-swatch-green'],
   ['key' => 'Cyan_Theme', 'label' => lang('Settings.color_theme_cyan'), 'swatch' => 'theme-swatch-cyan'],
   ['key' => 'Orange_Theme', 'label' => lang('Settings.color_theme_orange'), 'swatch' => 'theme-swatch-orange'],
  ];
  $langOptions = ! empty($availableLanguages) && is_array($availableLanguages) ? $availableLanguages : [
   ['code' => 'tr', 'label' => 'Türkçe', 'flag' => '🇹🇷', 'flagSvg' => ''],
   ['code' => 'en', 'label' => 'English', 'flag' => '🇬🇧', 'flagSvg' => ''],
  ];
 ?>
 <?= $this->include('Modules\SettingsMng\Views\settings\host_security_script') ?>
 <?= $this->include('Modules\SettingsMng\Views\settings\script') ?>
 <!-- Pure HTML + Alpine.js Site Settings View -->
 <div
  class="py-4 space-y-6 font-sans text-ld select-text"
  data-payload="<?= esc((string) json_encode($alpinePayload, $jsonFlags), 'attr') ?>"
  x-data="siteSettingsPage('<?= esc($firstLandingKey, 'js') ?>')"
 >
  <!-- Page Header & Breadcrumb -->
  <div class="page-header">
   <div>
    <h1 class="page-title">
     <span class="section-icon-box"><i class="pi pi-sliders-h text-base"></i></span>
     <span><?= esc(lang('Settings.title')) ?></span>
    </h1>
    <nav class="mt-1">
     <ol class="breadcrumb">
      <li><a href="<?= site_url('/dashboard') ?>" class="breadcrumb-link"><?= esc(lang('Settings.breadcrumb_home')) ?></a></li>
      <li class="text-muted">/</li>
      <li><span class="text-muted"><?= esc(lang('Settings.breadcrumb_parent')) ?></span></li>
      <li class="text-muted">/</li>
      <li class="text-ld font-medium"><?= esc(lang('Settings.title')) ?></li>
     </ol>
    </nav>
   </div>
   <div class="flex items-center gap-2">
    <span x-show="!canAction" x-cloak class="badge-warning inline-flex items-center gap-1.5"><i class="pi pi-lock text-xs"></i><span><?= esc(lang('Settings.readonly_badge')) ?></span></span>
    <span class="badge-success rounded-full">
     <span class="w-2 h-2 rounded-full bg-success animate-pulse"></span>
     <?= esc(lang('Settings.core_active_badge')) ?>
    </span>
   </div>
  </div>

  <?php if (! $hasAction): ?>
   <div class="alert-info text-xs">
    <i class="pi pi-info-circle text-info text-base shrink-0 mt-0.5"></i>
    <div>
     <strong class="block font-semibold text-ld"><?= esc(lang('Settings.readonly_notice_title')) ?></strong>
     <span class="text-muted"><?= esc(lang('Settings.readonly_notice_desc')) ?></span>
    </div>
   </div>
  <?php endif; ?>

  <?php if (session()->getFlashdata('message')): ?>
   <div class="alert-success">
    <i class="pi pi-check-circle text-success text-base shrink-0 mt-0.5"></i>
    <span class="font-semibold"><?= esc(session()->getFlashdata('message')) ?></span>
   </div>
  <?php endif; ?>

  <?php if (session()->getFlashdata('error') || session()->getFlashdata('errors')): ?>
   <?php $flashErrors = session()->getFlashdata('errors'); ?>
   <div class="alert-error">
    <i class="pi pi-exclamation-circle text-error text-base shrink-0 mt-0.5"></i>
    <div class="space-y-1">
     <?php if (session()->getFlashdata('error')): ?>
      <div class="font-semibold"><?= esc((string) session()->getFlashdata('error')) ?></div>
     <?php endif; ?>
     <?php if (is_array($flashErrors) && $flashErrors !== []): ?>
      <ul class="list-disc list-inside space-y-0.5 text-xs">
       <?php foreach ($flashErrors as $errItem): ?>
        <li><?= esc((string) $errItem) ?></li>
       <?php endforeach; ?>
      </ul>
     <?php elseif (is_string($flashErrors) && $flashErrors !== ''): ?>
      <div class="text-xs"><?= esc($flashErrors) ?></div>
     <?php endif; ?>
    </div>
   </div>
  <?php endif; ?>

  <div x-show="actionToast !== ''" x-cloak :class="actionToastType === 'error' ? 'alert-error' : 'alert-success'" class="text-xs font-semibold">
   <i class="pi" :class="actionToastType === 'error' ? 'pi-exclamation-triangle text-error' : 'pi-check-circle text-success'"></i>
   <span x-text="actionToast"></span>
  </div>

  <!-- Navigation Tabs -->
  <nav class="tab-bar">
   <button type="button" @click="setTab('general')" :class="activeTab === 'general' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-globe text-xs"></i><span><?= esc(lang('Settings.tab_general')) ?></span></button>
   <button type="button" @click="setTab('appearance')" :class="activeTab === 'appearance' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-palette text-xs"></i><span><?= esc(lang('Settings.tab_appearance')) ?></span></button>
   <button type="button" @click="setTab('security')" :class="activeTab === 'security' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-shield text-xs"></i><span><?= esc(lang('Settings.tab_security')) ?></span></button>
   <?php if ($hasViewDetails): ?>
    <button type="button" @click="setTab('telegram')" :class="activeTab === 'telegram' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-send text-xs"></i><span><?= esc(lang('Settings.tab_telegram')) ?></span><span :class="tgConfig.enabled ? 'badge-success' : 'badge-neutral'" x-text="tgConfig.enabled ? '<?= esc(lang('Settings.telegram.badge_on'), 'js') ?>' : '<?= esc(lang('Settings.telegram.badge_off'), 'js') ?>'"></span></button>
    <button type="button" @click="setTab('health')" :class="activeTab === 'health' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-heart-fill text-xs"></i><span><?= esc(lang('Settings.tab_health')) ?></span></button>
    <button type="button" @click="setTab('hosts')" :class="activeTab === 'hosts' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-sitemap text-xs"></i><span><?= esc(lang('Settings.tab_hosts')) ?></span></button>
    <button type="button" @click="setTab('audit')" :class="activeTab === 'audit' ? 'tab-item-active' : ''" class="tab-item"><i class="pi pi-history text-xs"></i><span><?= esc(lang('Settings.tab_audit')) ?></span></button>
   <?php endif; ?>
  </nav>

  <!-- Core Settings Form -->
  <form x-ref="settingsForm" action="<?= site_url('/settings/save') ?>" method="post" @input="markDirty()" @change="markDirty()" @submit="handleFormSubmit($event)">
   <?= csrf_field() ?>
   <input type="hidden" name="active_tab" :value="activeTab">
   <input type="hidden" name="expected_snapshot_hash" :value="settingsHash">
   <input type="hidden" name="defaultColorTheme" :value="selectedColorTheme">
   <input type="hidden" name="allowEngineSwitch" :value="allowEngineSwitch ? 1 : 0">
   <input type="hidden" name="allowLanguageSwitch" :value="allowLanguageSwitch ? 1 : 0">
   <input type="hidden" name="allowThemeSwitch" :value="allowThemeSwitch ? 1 : 0">
   <input type="hidden" name="allowRegistration" :value="allowRegistration ? 1 : 0">
   <input type="hidden" name="allowGoogleLogin" :value="allowGoogleLogin ? 1 : 0">
   <input type="hidden" name="force2FA" :value="force2FA ? 1 : 0">
   <input type="hidden" name="maintenanceMode" :value="maintenanceMode ? 1 : 0">
   <input type="hidden" name="supportedEngines[]" :value="defaultEngine">
   <input type="hidden" name="supportedLanguages[]" :value="defaultLanguage">

   <!-- TAB 1: GENERAL INFORMATION -->
   <div x-show="activeTab === 'general'" x-cloak class="space-y-6">
    <div class="card card-body p-6 space-y-6">
     <div class="flex items-center gap-3 pb-4 border-b border-ld">
      <div class="section-icon-box"><i class="pi pi-building text-base"></i></div>
      <div>
       <h2 class="text-sm font-bold text-ld"><?= esc(lang('Settings.general_title')) ?></h2>
       <p class="text-xs text-muted mt-0.5"><?= esc(lang('Settings.general_subtitle')) ?></p>
      </div>
     </div>
     <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
      <div class="space-y-1.5">
       <label class="form-label mb-0"><?= esc(lang('Settings.lbl_site_title')) ?> <span class="text-error">*</span></label>
       <input type="text" name="siteTitle" :disabled="!canAction" value="<?= esc((string) old('siteTitle', (string) ($settings['siteTitle'] ?? lang('App.fallback_brand.title'))), 'attr') ?>" required maxlength="120" class="form-control text-xs disabled:opacity-70" placeholder="<?= esc(lang('App.fallback_brand.title'), 'attr') ?>">
      </div>
      <div class="space-y-1.5">
       <label class="form-label mb-0"><?= esc(lang('Settings.lbl_site_email')) ?></label>
       <input type="email" name="siteEmail" :disabled="!canAction" value="<?= esc((string) old('siteEmail', (string) ($settings['siteEmail'] ?? '')), 'attr') ?>" maxlength="150" class="form-control text-xs disabled:opacity-70" placeholder="<?= esc(lang('Settings.ph_site_email'), 'attr') ?>">
       <p class="text-xs text-muted"><?= esc(lang('Settings.hint_site_email')) ?></p>
      </div>
      <div class="space-y-1.5 md:col-span-2">
       <label class="form-label mb-0"><?= esc(lang('Settings.lbl_site_slogan')) ?></label>
       <input type="text" name="siteSlogan" :disabled="!canAction" value="<?= esc((string) old('siteSlogan', (string) ($settings['siteSlogan'] ?? '')), 'attr') ?>" maxlength="255" class="form-control text-xs disabled:opacity-70">
      </div>
      <div class="space-y-1.5">
       <label class="form-label mb-0"><?= esc(lang('Settings.lbl_site_phone')) ?></label>
       <input type="text" name="sitePhone" :disabled="!canAction" value="<?= esc((string) old('sitePhone', (string) ($settings['sitePhone'] ?? '')), 'attr') ?>" maxlength="40" class="form-control text-xs disabled:opacity-70" placeholder="<?= esc(lang('Settings.ph_site_phone'), 'attr') ?>">
      </div>
      <div class="space-y-1.5">
       <label class="form-label mb-0"><?= esc(lang('Settings.lbl_site_address')) ?></label>
       <input type="text" name="siteAddress" :disabled="!canAction" value="<?= esc((string) old('siteAddress', (string) ($settings['siteAddress'] ?? '')), 'attr') ?>" maxlength="255" class="form-control text-xs disabled:opacity-70">
      </div>
      <div class="space-y-1.5 md:col-span-2">
       <label class="form-label mb-0"><?= esc(lang('Settings.lbl_site_footer')) ?></label>
       <input type="text" name="siteFooter" :disabled="!canAction" value="<?= esc((string) old('siteFooter', (string) ($settings['siteFooter'] ?? '')), 'attr') ?>" maxlength="255" class="form-control text-xs disabled:opacity-70">
      </div>
     </div>
    </div>
    <?php if ($hasViewDetails): ?>
     <?= $this->include('Modules\SettingsMng\Views\settings\setup_guides_smtp'); ?>
    <?php endif; ?>
   </div>

   <!-- TAB 2: APPEARANCE & ENGINE -->
   <div x-show="activeTab === 'appearance'" x-cloak class="space-y-6">
    <div class="card overflow-hidden">
     <div class="p-5 border-b border-ld flex items-center justify-between">
      <div class="flex items-center gap-3">
       <div class="section-icon-box"><i class="pi pi-table text-base"></i></div>
       <div>
        <h3 class="text-sm font-bold text-ld"><?= esc(lang('Settings.appear_title')) ?></h3>
        <p class="text-xs text-muted"><?= esc(lang('Settings.appear_subtitle')) ?></p>
       </div>
      </div>
     </div>
     <div class="overflow-x-auto">
      <table class="w-full text-left border-collapse">
       <thead>
        <tr class="table-header-row">
         <th class="py-3.5 px-5"><?= esc(lang('Settings.col_setting')) ?></th>
         <th class="py-3.5 px-5 min-w-55"><?= esc(lang('Settings.col_default')) ?></th>
         <th class="py-3.5 px-5 text-center min-w-35"><?= esc(lang('Settings.col_user_perm')) ?></th>
         <th class="py-3.5 px-5 min-w-55"><?= esc(lang('Settings.col_available')) ?></th>
        </tr>
       </thead>
       <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
        <tr class="table-row">
         <td class="py-4 px-5 align-middle">
          <div class="flex items-center gap-3">
           <div class="section-icon-box"><i class="pi pi-desktop text-sm"></i></div>
           <div>
            <span class="font-bold text-ld block text-xs sm:text-sm"><?= esc(lang('Settings.engine_title')) ?></span>
            <span class="text-xs text-muted"><?= esc(lang('Settings.engine_desc')) ?></span>
           </div>
          </div>
         </td>
         <td class="py-4 px-5 align-middle">
          <select name="defaultEngine" x-model="defaultEngine" @change="ensureInvariants()" :disabled="!canAction" class="form-select text-xs cursor-pointer disabled:opacity-70">
           <option value="html" <?= ($settings['defaultEngine'] ?? 'html') === 'html' ? 'selected' : '' ?>><?= esc(lang('Settings.engine_opt_html')) ?></option>
           <option value="vue" <?= ($settings['defaultEngine'] ?? 'html') === 'vue' ? 'selected' : '' ?>><?= esc(lang('Settings.engine_opt_vue')) ?></option>
          </select>
         </td>
         <td class="py-4 px-5 align-middle text-center">
          <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (allowEngineSwitch = !allowEngineSwitch, markDirty())">
           <button type="button" :disabled="!canAction" aria-label="<?= esc(lang('Settings.engine_title'), 'attr') ?>" :class="allowEngineSwitch ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="allowEngineSwitch ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
           <span class="text-xs font-semibold w-12 text-left transition-colors" :class="allowEngineSwitch ? 'text-primary' : 'text-muted'" x-text="allowEngineSwitch ? '<?= esc(lang('Settings.yes'), 'js') ?>' : '<?= esc(lang('Settings.no'), 'js') ?>'"></span>
          </div>
         </td>
         <td class="py-4 px-5 align-middle">
          <div class="flex flex-wrap items-center gap-3">
           <label class="inline-flex items-center gap-2 text-xs font-medium text-ld cursor-pointer">
            <input type="checkbox" name="supportedEngines[]" value="html" x-model="supportedEngines" :disabled="!canAction || defaultEngine === 'html'" class="form-check-input cursor-pointer">
            <span><?= esc(lang('Settings.engine_opt_html')) ?></span>
           </label>
           <label class="inline-flex items-center gap-2 text-xs font-medium text-ld cursor-pointer">
            <input type="checkbox" name="supportedEngines[]" value="vue" x-model="supportedEngines" :disabled="!canAction || defaultEngine === 'vue'" class="form-check-input cursor-pointer">
            <span><?= esc(lang('Settings.engine_opt_vue')) ?></span>
           </label>
          </div>
         </td>
        </tr>
        <tr class="table-row">
         <td class="py-4 px-5 align-middle">
          <div class="flex items-center gap-3">
           <div class="section-icon-box-success"><i class="pi pi-language text-sm"></i></div>
           <div>
            <span class="font-bold text-ld block text-xs sm:text-sm"><?= esc(lang('Settings.lang_title')) ?></span>
            <span class="text-xs text-muted"><?= esc(lang('Settings.lang_desc')) ?></span>
           </div>
          </div>
         </td>
         <td class="py-4 px-5 align-middle">
          <div class="flex items-center gap-2">
           <span class="inline-flex items-center shrink-0" x-html="activeDefaultLangFlagSvg()"></span>
           <select name="defaultLanguage" x-model="defaultLanguage" @change="ensureInvariants()" :disabled="!canAction" class="form-select text-xs cursor-pointer disabled:opacity-70">
            <?php foreach ($langOptions as $lOpt):
                $lCode = (string) ($lOpt['code'] ?? '');
                $lText = trim((string) ($lOpt['label'] ?? '') . ' (' . strtoupper($lCode) . ')');
            ?>
             <option value="<?= esc($lCode, 'attr') ?>" <?= ($settings['defaultLanguage'] ?? 'tr') === $lCode ? 'selected' : '' ?>><?= esc($lText) ?></option>
            <?php endforeach; ?>
           </select>
          </div>
         </td>
         <td class="py-4 px-5 align-middle text-center">
          <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (allowLanguageSwitch = !allowLanguageSwitch, markDirty())">
           <button type="button" :disabled="!canAction" aria-label="<?= esc(lang('Settings.lang_title'), 'attr') ?>" :class="allowLanguageSwitch ? 'bg-success' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="allowLanguageSwitch ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
           <span class="text-xs font-semibold w-12 text-left transition-colors" :class="allowLanguageSwitch ? 'text-successemphasis dark:text-success' : 'text-muted'" x-text="allowLanguageSwitch ? '<?= esc(lang('Settings.yes'), 'js') ?>' : '<?= esc(lang('Settings.no'), 'js') ?>'"></span>
          </div>
         </td>
         <td class="py-4 px-5 align-middle">
          <div class="flex flex-wrap items-center gap-3">
           <?php foreach ($langOptions as $lOpt):
               $lCode = (string) ($lOpt['code'] ?? '');
               $lFlag = (string) ($lOpt['flagSvg'] ?? '');
           ?>
            <label class="inline-flex items-center gap-2 text-xs font-medium text-ld cursor-pointer">
             <input type="checkbox" name="supportedLanguages[]" value="<?= esc($lCode, 'attr') ?>" x-model="supportedLanguages" :disabled="!canAction || defaultLanguage === '<?= esc($lCode, 'js') ?>'" class="form-check-input cursor-pointer">
             <span class="inline-flex items-center shrink-0"><?= $lFlag ?></span>
             <span><?= esc((string) ($lOpt['label'] ?? '')) ?></span>
            </label>
           <?php endforeach; ?>
          </div>
         </td>
        </tr>
        <tr class="table-row">
         <td class="py-4 px-5 align-middle">
          <div class="flex items-center gap-3">
           <div class="section-icon-box-warning"><i class="pi pi-sun text-sm"></i></div>
           <div>
            <span class="font-bold text-ld block text-xs sm:text-sm"><?= esc(lang('Settings.theme_title')) ?></span>
            <span class="text-xs text-muted"><?= esc(lang('Settings.theme_desc')) ?></span>
           </div>
          </div>
         </td>
         <td class="py-4 px-5 align-middle">
          <select name="defaultTheme" :disabled="!canAction" class="form-select text-xs cursor-pointer disabled:opacity-70">
           <option value="light" <?= ($settings['defaultTheme'] ?? 'light') === 'light' ? 'selected' : '' ?>><?= esc(lang('Settings.theme_light_opt')) ?></option>
           <option value="dark" <?= ($settings['defaultTheme'] ?? 'light') === 'dark' ? 'selected' : '' ?>><?= esc(lang('Settings.theme_dark_opt')) ?></option>
           <option value="system" <?= ($settings['defaultTheme'] ?? 'light') === 'system' ? 'selected' : '' ?>><?= esc(lang('Settings.theme_system_opt')) ?></option>
          </select>
         </td>
         <td class="py-4 px-5 align-middle text-center">
          <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (allowThemeSwitch = !allowThemeSwitch, markDirty())">
           <button type="button" :disabled="!canAction" aria-label="<?= esc(lang('Settings.theme_title'), 'attr') ?>" :class="allowThemeSwitch ? 'bg-warning' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="allowThemeSwitch ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
           <span class="text-xs font-semibold w-12 text-left transition-colors" :class="allowThemeSwitch ? 'text-warningemphasis dark:text-warning' : 'text-muted'" x-text="allowThemeSwitch ? '<?= esc(lang('Settings.yes'), 'js') ?>' : '<?= esc(lang('Settings.no'), 'js') ?>'"></span>
          </div>
         </td>
         <td class="py-4 px-5 align-middle">
          <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-md bg-lightgray dark:bg-darkgray border border-ld text-ld">
           <i class="pi pi-palette text-warning text-xs"></i>
           <span class="text-xs font-medium"><?= esc(lang('Settings.theme_avail_badge')) ?></span>
          </div>
         </td>
        </tr>
        <tr class="table-row">
         <td class="py-4 px-5 align-middle">
          <div class="flex items-center gap-3">
           <div class="section-icon-box"><i class="pi pi-palette text-sm"></i></div>
           <div>
            <span class="font-bold text-ld block text-xs sm:text-sm"><?= esc(lang('Settings.color_theme_title')) ?></span>
            <span class="text-xs text-muted"><?= esc(lang('Settings.color_theme_desc')) ?></span>
           </div>
          </div>
         </td>
         <td class="py-4 px-5 align-middle">
          <div class="flex flex-wrap gap-1.5">
           <?php foreach ($colorThemes as $ct): ?>
            <button type="button" :disabled="!canAction" @click="previewColorTheme('<?= esc($ct['key'], 'js') ?>')" :class="selectedColorTheme === '<?= esc($ct['key'], 'js') ?>' ? 'theme-swatch-btn-active' : ''" class="theme-swatch-btn disabled:opacity-70">
             <span class="w-3.5 h-3.5 rounded-full shrink-0 <?= esc($ct['swatch'], 'attr') ?>"></span>
             <span><?= esc($ct['label']) ?></span>
            </button>
           <?php endforeach; ?>
          </div>
         </td>
         <td class="py-4 px-5 align-middle text-center">
          <span class="badge-neutral"><i class="pi pi-lock text-xs"></i><span><?= esc(lang('Settings.fixed_admin')) ?></span></span>
         </td>
         <td class="py-4 px-5 align-middle">
          <span class="badge-primary"><i class="pi pi-sparkles text-xs"></i><span><?= esc(lang('Settings.color_theme_avail_badge')) ?></span></span>
         </td>
        </tr>
        <tr class="table-row">
         <td class="py-4 px-5 align-middle">
          <div class="flex items-center gap-3">
           <div class="section-icon-box-secondary"><i class="pi pi-window-maximize text-sm"></i></div>
           <div>
            <span class="font-bold text-ld block text-xs sm:text-sm"><?= esc(lang('Settings.landing_title')) ?></span>
            <span class="text-xs text-muted"><?= esc(lang('Settings.landing_desc')) ?></span>
           </div>
          </div>
         </td>
         <td class="py-4 px-5 align-middle">
          <select name="defaultLandingTheme" x-model="selectedLanding" :disabled="!canAction || isSavingLanding" @change="saveLandingTheme(selectedLanding)" class="form-select text-xs cursor-pointer disabled:opacity-70">
           <?php foreach (($landingOptions ?? []) as $opt): ?>
            <option value="<?= esc($opt['key']) ?>" <?= ($settings['defaultLandingTheme'] ?? $firstLandingKey) === $opt['key'] ? 'selected' : '' ?>><?= esc($opt['label']) ?></option>
           <?php endforeach; ?>
          </select>
         </td>
         <td class="py-4 px-5 align-middle text-center">
          <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-lightgray dark:bg-darkgray text-xs font-semibold text-muted"><i class="pi pi-lock text-xs"></i><span><?= esc(lang('Settings.fixed_admin')) ?></span></span>
         </td>
         <td class="py-4 px-5 align-middle">
          <div class="flex items-center gap-2.5 flex-wrap">
           <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-md bg-lightsecondary border border-secondary/30 text-secondary">
            <i class="pi pi-sparkles text-secondary text-xs"></i>
            <span class="text-xs font-medium" x-text="landingBadges[selectedLanding] || '<?= esc(lang('Settings.landing_custom'), 'js') ?>'"></span>
           </div>
           <a x-show="selectedLanding !== 'login_only'" :href="'<?= site_url('/landing?theme=') ?>' + encodeURIComponent(selectedLanding)" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-primary hover:underline inline-flex items-center gap-1">
            <span><?= esc(lang('Settings.preview_btn')) ?></span>
            <i class="pi pi-external-link text-xs"></i>
           </a>
          </div>
         </td>
        </tr>
       </tbody>
      </table>
     </div>
    </div>
   </div>

   <!-- TAB 3: MEMBERSHIP & SECURITY -->
   <div x-show="activeTab === 'security'" x-cloak class="space-y-6">
    <div class="card card-body p-6 space-y-6">
     <div class="flex items-center gap-3 pb-4 border-b border-ld">
      <div class="section-icon-box-error"><i class="pi pi-shield text-base"></i></div>
      <div>
       <h2 class="text-sm font-bold text-ld"><?= esc(lang('Settings.sec_title')) ?></h2>
       <p class="text-xs text-muted mt-0.5"><?= esc(lang('Settings.sec_subtitle')) ?></p>
      </div>
     </div>
     <div class="space-y-4 divide-y divide-border dark:divide-darkborder">
      <div class="pt-4 first:pt-0 flex items-center justify-between gap-4">
       <div class="space-y-0.5" :class="canAction ? 'cursor-pointer' : 'cursor-default'" @click="canAction && (allowRegistration = !allowRegistration, markDirty())">
        <span class="text-xs font-bold text-ld block"><?= esc(lang('Settings.reg_title')) ?></span>
        <p class="text-xs text-muted"><?= esc(lang('Settings.reg_desc')) ?></p>
       </div>
       <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (allowRegistration = !allowRegistration, markDirty())">
        <button type="button" :disabled="!canAction" aria-label="<?= esc(lang('Settings.reg_title'), 'attr') ?>" :class="allowRegistration ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="allowRegistration ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
        <span class="text-xs font-semibold w-12 text-left transition-colors" :class="allowRegistration ? 'text-primary' : 'text-muted'" x-text="allowRegistration ? '<?= esc(lang('Settings.yes'), 'js') ?>' : '<?= esc(lang('Settings.no'), 'js') ?>'"></span>
       </div>
      </div>

      <div class="pt-4 first:pt-0 flex items-center justify-between gap-4">
       <div class="space-y-0.5" :class="canAction ? 'cursor-pointer' : 'cursor-default'" @click="canAction && (allowGoogleLogin = !allowGoogleLogin, markDirty())">
        <span class="text-xs font-bold text-ld block"><?= esc(lang('Settings.google_login_title')) ?></span>
        <p class="text-xs text-muted"><?= esc(lang('Settings.google_login_desc')) ?></p>
       </div>
       <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (allowGoogleLogin = !allowGoogleLogin, markDirty())">
        <button type="button" :disabled="!canAction" aria-label="<?= esc(lang('Settings.google_login_title'), 'attr') ?>" :class="allowGoogleLogin ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="allowGoogleLogin ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
        <span class="text-xs font-semibold w-12 text-left transition-colors" :class="allowGoogleLogin ? 'text-primary' : 'text-muted'" x-text="allowGoogleLogin ? '<?= esc(lang('Settings.yes'), 'js') ?>' : '<?= esc(lang('Settings.no'), 'js') ?>'"></span>
       </div>
      </div>
      <div class="pt-4 flex items-center justify-between gap-4">
       <div class="space-y-0.5" :class="canAction ? 'cursor-pointer' : 'cursor-default'" @click="canAction && (force2FA = !force2FA, markDirty())">
        <span class="text-xs font-bold text-ld block"><?= esc(lang('Settings.twofa_title')) ?></span>
        <p class="text-xs text-muted"><?= esc(lang('Settings.twofa_desc')) ?></p>
       </div>
       <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (force2FA = !force2FA, markDirty())">
        <button type="button" :disabled="!canAction" aria-label="<?= esc(lang('Settings.twofa_title'), 'attr') ?>" :class="force2FA ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="force2FA ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
        <span class="text-xs font-semibold w-12 text-left transition-colors" :class="force2FA ? 'text-primary' : 'text-muted'" x-text="force2FA ? '<?= esc(lang('Settings.yes'), 'js') ?>' : '<?= esc(lang('Settings.no'), 'js') ?>'"></span>
       </div>
      </div>
      <div class="pt-4 flex items-center justify-between gap-4">
       <div class="space-y-0.5" :class="canAction ? 'cursor-pointer' : 'cursor-default'" @click="canAction && (maintenanceMode = !maintenanceMode, markDirty())">
        <span class="text-xs font-bold text-ld block"><?= esc(lang('Settings.maint_title')) ?></span>
        <p class="text-xs text-muted"><?= esc(lang('Settings.maint_desc')) ?></p>
       </div>
       <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (maintenanceMode = !maintenanceMode, markDirty())">
        <button type="button" :disabled="!canAction" aria-label="<?= esc(lang('Settings.maint_title'), 'attr') ?>" :class="maintenanceMode ? 'bg-error' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="maintenanceMode ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
        <span class="text-xs font-semibold w-12 text-left transition-colors" :class="maintenanceMode ? 'text-erroremphasis dark:text-error' : 'text-muted'" x-text="maintenanceMode ? '<?= esc(lang('Settings.yes'), 'js') ?>' : '<?= esc(lang('Settings.no'), 'js') ?>'"></span>
       </div>
      </div>
     </div>
    </div>
    <?php if ($hasViewDetails): ?>
     <?= $this->include('Modules\SettingsMng\Views\settings\setup_guides_google'); ?>
    <?php endif; ?>
   </div>

   <?php if ($hasViewDetails): ?>
    <?= $this->include('Modules\SettingsMng\Views\settings\health_tab'); ?>
   <?php endif; ?>

   <!-- Action Bar -->
   <div x-show="canAction && ['general', 'appearance', 'security'].includes(activeTab)" class="form-actions pt-6">
    <button x-show="isDirty" x-cloak type="button" @click="resetFormChanges()" class="btn-outline text-xs font-semibold">
     <i class="pi pi-undo text-xs"></i>
     <span><?= esc(lang('Settings.btn_reset')) ?></span>
    </button>
    <a x-show="!isDirty" href="<?= site_url('/dashboard') ?>" class="btn-outline text-xs font-semibold">
     <i class="pi pi-arrow-left text-xs"></i>
     <span><?= esc(lang('Settings.cancel_btn')) ?></span>
    </a>
    <button type="submit" :disabled="isSubmitting" class="btn text-xs font-semibold cursor-pointer disabled:opacity-50">
     <i class="pi text-xs" :class="isSubmitting ? 'pi-spin pi-spinner' : 'pi-check'"></i>
     <span><?= esc(lang('Settings.save_btn')) ?></span>
    </button>
   </div>
  </form>

  <?php if ($hasViewDetails): ?>
   <?= $this->include('Modules\SettingsMng\Views\settings\security_policy_panel'); ?>
   <?= $this->include('Modules\SettingsMng\Views\settings\telegram_tab'); ?>
   <?= $this->include('Modules\SettingsMng\Views\settings\host_profiles_tab'); ?>
   <?= $this->include('Modules\SettingsMng\Views\settings\audit_history_tab'); ?>
  <?php endif; ?>
 </div>
<?php endif; ?>
<?= $this->endSection() ?>
