<?php
/**
 * Site Settings — Appearance, Engine, Language & Landing Matrix (`settings/appearance_tab.php`)
 *
 * - Included By : `app/Modules/SettingsMng/Views/settings/index.php` (HTML + Alpine.js mode, Tab 2 `appearance`)
 * - Dual-Engine Parity -> `Modules\SettingsMng\Frontend\views\SiteSettingsAppearancePanel.vue`
 *
 * @var \CodeIgniter\View\View      $this
 * @var array<string, mixed>|null     $settings
 * @var list<array<string, mixed>>    $landingOptions
 * @var list<array<string, string>>   $colorThemes
 * @var list<array<string, string>>   $langOptions
 * @var string                        $firstLandingKey
 * @var string                        $selectedThemeValue
 */
$tabSettings        = is_array($settings ?? null) ? $settings : [];
$tabLangOptions     = is_array($langOptions ?? null) && $langOptions !== []
    ? $langOptions
    : (is_array($availableLanguages ?? null) ? $availableLanguages : []);
$tabColorThemes     = is_array($colorThemes ?? null) ? $colorThemes : [];
$tabLandingOptions  = is_array($landingOptions ?? null) ? $landingOptions : [];
$tabFirstLandingKey = (string) ($firstLandingKey ?? 'login_only');
$tabThemeValue      = (string) ($selectedThemeValue ?? ($tabSettings['defaultTheme'] ?? 'light'));
?>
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
        <option value="html" <?= ($tabSettings['defaultEngine'] ?? 'html') === 'html' ? 'selected' : '' ?>><?= esc(lang('Settings.engine_opt_html')) ?></option>
        <option value="vue" <?= ($tabSettings['defaultEngine'] ?? 'html') === 'vue' ? 'selected' : '' ?>><?= esc(lang('Settings.engine_opt_vue')) ?></option>
       </select>
      </td>
      <td class="py-4 px-5 align-middle text-center">
       <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (allowEngineSwitch = !allowEngineSwitch, markDirty())">
        <button type="button" :disabled="!canAction" aria-label="<?= esc(lang('Settings.engine_title'), 'attr') ?>" :aria-pressed="allowEngineSwitch ? 'true' : 'false'" :class="allowEngineSwitch ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="allowEngineSwitch ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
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
        <img x-show="activeDefaultLangFlagUri()" :src="activeDefaultLangFlagUri()" alt="" class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0">
        <i x-show="!activeDefaultLangFlagUri()" class="pi pi-globe text-xs text-muted shrink-0"></i>
        <select name="defaultLanguage" x-model="defaultLanguage" @change="ensureInvariants()" :disabled="!canAction" class="form-select text-xs cursor-pointer disabled:opacity-70">
         <?php foreach ($tabLangOptions as $lOpt):
             $lCode = (string) ($lOpt['code'] ?? '');
             $lText = trim((string) ($lOpt['label'] ?? '') . ' (' . strtoupper($lCode) . ')');
         ?>
          <option value="<?= esc($lCode, 'attr') ?>" <?= ($tabSettings['defaultLanguage'] ?? 'tr') === $lCode ? 'selected' : '' ?>><?= esc($lText) ?></option>
         <?php endforeach; ?>
        </select>
       </div>
      </td>
      <td class="py-4 px-5 align-middle text-center">
       <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (allowLanguageSwitch = !allowLanguageSwitch, markDirty())">
        <button type="button" :disabled="!canAction" aria-label="<?= esc(lang('Settings.lang_title'), 'attr') ?>" :aria-pressed="allowLanguageSwitch ? 'true' : 'false'" :class="allowLanguageSwitch ? 'bg-success' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="allowLanguageSwitch ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
        <span class="text-xs font-semibold w-12 text-left transition-colors" :class="allowLanguageSwitch ? 'text-successemphasis dark:text-success' : 'text-muted'" x-text="allowLanguageSwitch ? '<?= esc(lang('Settings.yes'), 'js') ?>' : '<?= esc(lang('Settings.no'), 'js') ?>'"></span>
       </div>
      </td>
      <td class="py-4 px-5 align-middle">
       <div class="flex flex-wrap items-center gap-3">
        <?php foreach ($tabLangOptions as $lOpt):
            $lCode    = (string) ($lOpt['code'] ?? '');
            $lFlagUri = (string) ($lOpt['flagDataUri'] ?? '');
        ?>
         <label class="inline-flex items-center gap-2 text-xs font-medium text-ld cursor-pointer">
          <input type="checkbox" name="supportedLanguages[]" value="<?= esc($lCode, 'attr') ?>" x-model="supportedLanguages" :disabled="!canAction || defaultLanguage === '<?= esc($lCode, 'js') ?>'" class="form-check-input cursor-pointer">
          <?php if ($lFlagUri !== ''): ?>
           <img src="<?= esc($lFlagUri, 'attr') ?>" alt="" class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0">
          <?php else: ?>
           <i class="pi pi-globe text-xs text-muted shrink-0"></i>
          <?php endif; ?>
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
        <option value="light" <?= $tabThemeValue === 'light' ? 'selected' : '' ?>><?= esc(lang('Settings.theme_light_opt')) ?></option>
        <option value="dark" <?= $tabThemeValue === 'dark' ? 'selected' : '' ?>><?= esc(lang('Settings.theme_dark_opt')) ?></option>
        <option value="system" <?= $tabThemeValue === 'system' ? 'selected' : '' ?>><?= esc(lang('Settings.theme_system_opt')) ?></option>
       </select>
      </td>
      <td class="py-4 px-5 align-middle text-center">
       <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (allowThemeSwitch = !allowThemeSwitch, markDirty())">
        <button type="button" :disabled="!canAction" aria-label="<?= esc(lang('Settings.theme_title'), 'attr') ?>" :aria-pressed="allowThemeSwitch ? 'true' : 'false'" :class="allowThemeSwitch ? 'bg-warning' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track"><span :class="allowThemeSwitch ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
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
        <?php foreach ($tabColorThemes as $ct): ?>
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
        <?php foreach ($tabLandingOptions as $opt): ?>
         <option value="<?= esc((string) ($opt['key'] ?? ''), 'attr') ?>" <?= ($tabSettings['defaultLandingTheme'] ?? $tabFirstLandingKey) === ($opt['key'] ?? '') ? 'selected' : '' ?>><?= esc((string) ($opt['label'] ?? $opt['key'] ?? '')) ?></option>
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
        <a x-show="selectedLanding !== 'login_only'" :href="'<?= esc(site_url('/landing?theme='), 'js') ?>' + encodeURIComponent(selectedLanding)" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-primary hover:underline inline-flex items-center gap-1">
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
