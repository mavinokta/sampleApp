<script setup>
/**
 * SiteSettingsAppearancePanel.vue — Appearance, Engine, Language & Landing Matrix (Tab 2 `?tab=appearance`)
 *
 * Dual-Engine Parity -> Tab 2 of `Modules\SettingsMng\Views\settings\index.php`.
 */
import { computed } from 'vue'
import { useI18n } from '@/composables/useI18n'
import { getLangFlagDataUri } from '@/utils/langFlags'
import { withAppBasePath } from '@/utils/globalCsrf'

const props = defineProps({
  form: {
    type: Object,
    required: true
  },
  availableLanguages: {
    type: Array,
    default: () => []
  },
  landingOptions: {
    type: Array,
    default: () => []
  },
  colorThemes: {
    type: Array,
    default: () => []
  },
  canAction: {
    type: Boolean,
    default: false
  },
  isSavingLanding: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['selectColorTheme', 'saveLandingTheme', 'ensureInvariants'])
const { t } = useI18n()

const activeLandingBadge = computed(() => {
  const found = props.landingOptions.find((o) => o.key === props.form.defaultLandingTheme)
  return found?.badge || t('Settings.landing_custom')
})

/**
 * Toggles an engine code inside `form.supportedEngines` unless it is locked as the active default.
 *
 * @param {string} engineKey Engine identifier (`html` | `vue`)
 * @returns {void}
 */
const toggleSupportedEngine = (engineKey) => {
  if (!props.canAction || props.form.defaultEngine === engineKey) {
    return
  }
  const list = Array.isArray(props.form.supportedEngines) ? [...props.form.supportedEngines] : []
  const idx = list.indexOf(engineKey)
  if (idx >= 0) {
    list.splice(idx, 1)
  } else {
    list.push(engineKey)
  }
  props.form.supportedEngines = list
}

/**
 * Toggles a language code inside `form.supportedLanguages` unless it is locked as the active default.
 *
 * @param {string} langCode Language code
 * @returns {void}
 */
const toggleSupportedLanguage = (langCode) => {
  if (!props.canAction || props.form.defaultLanguage === langCode) {
    return
  }
  const list = Array.isArray(props.form.supportedLanguages) ? [...props.form.supportedLanguages] : []
  const idx = list.indexOf(langCode)
  if (idx >= 0) {
    list.splice(idx, 1)
  } else {
    list.push(langCode)
  }
  props.form.supportedLanguages = list
}
</script>

<template>
  <div class="space-y-6">
    <div class="card overflow-hidden">
      <div class="p-5 border-b border-ld flex items-center justify-between">
        <div class="flex items-center gap-3">
          <div class="section-icon-box">
            <i class="pi pi-table text-base"></i>
          </div>
          <div>
            <h3 class="text-sm font-bold text-ld">{{ t('Settings.appear_title') }}</h3>
            <p class="text-xs text-muted">{{ t('Settings.appear_subtitle') }}</p>
          </div>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="table-header-row">
              <th class="py-3.5 px-5">{{ t('Settings.col_setting') }}</th>
              <th class="py-3.5 px-5 min-w-55">{{ t('Settings.col_default') }}</th>
              <th class="py-3.5 px-5 text-center min-w-35">{{ t('Settings.col_user_perm') }}</th>
              <th class="py-3.5 px-5 min-w-55">{{ t('Settings.col_available') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
            <!-- ROW 1: FRONTEND ENGINE -->
            <tr class="table-row">
              <td class="py-4 px-5 align-middle">
                <div class="flex items-center gap-3">
                  <div class="section-icon-box">
                    <i class="pi pi-desktop text-sm"></i>
                  </div>
                  <div>
                    <span class="font-bold text-ld block text-xs sm:text-sm">{{ t('Settings.engine_title') }}</span>
                    <span class="text-xs text-muted">{{ t('Settings.engine_desc') }}</span>
                  </div>
                </div>
              </td>

              <td class="py-4 px-5 align-middle">
                <select v-model="form.defaultEngine" :disabled="!canAction" @change="emit('ensureInvariants')" class="form-select text-xs cursor-pointer disabled:opacity-70">
                  <option value="html">{{ t('Settings.engine_opt_html') }}</option>
                  <option value="vue">{{ t('Settings.engine_opt_vue') }}</option>
                </select>
              </td>

              <td class="py-4 px-5 align-middle text-center">
                <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (form.allowEngineSwitch = !form.allowEngineSwitch)">
                  <button type="button" :disabled="!canAction" :aria-label="t('Settings.engine_title')" :aria-pressed="form.allowEngineSwitch ? 'true' : 'false'" :class="form.allowEngineSwitch ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track">
                    <span :class="form.allowEngineSwitch ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span>
                  </button>
                  <span class="text-xs font-semibold w-12 text-left transition-colors" :class="form.allowEngineSwitch ? 'text-primary' : 'text-muted'">{{ form.allowEngineSwitch ? t('Settings.yes') : t('Settings.no') }}</span>
                </div>
              </td>

              <td class="py-4 px-5 align-middle">
                <div class="flex flex-wrap items-center gap-3">
                  <label class="inline-flex items-center gap-2 text-xs font-medium text-ld cursor-pointer">
                    <input type="checkbox" :checked="form.supportedEngines.includes('html')" :disabled="!canAction || form.defaultEngine === 'html'" @change="toggleSupportedEngine('html')" class="form-check-input cursor-pointer" />
                    <span>{{ t('Settings.engine_opt_html') }}</span>
                  </label>
                  <label class="inline-flex items-center gap-2 text-xs font-medium text-ld cursor-pointer">
                    <input type="checkbox" :checked="form.supportedEngines.includes('vue')" :disabled="!canAction || form.defaultEngine === 'vue'" @change="toggleSupportedEngine('vue')" class="form-check-input cursor-pointer" />
                    <span>{{ t('Settings.engine_opt_vue') }}</span>
                  </label>
                </div>
              </td>
            </tr>

            <!-- ROW 2: SYSTEM LANGUAGE -->
            <tr class="table-row">
              <td class="py-4 px-5 align-middle">
                <div class="flex items-center gap-3">
                  <div class="section-icon-box-success">
                    <i class="pi pi-language text-sm"></i>
                  </div>
                  <div>
                    <span class="font-bold text-ld block text-xs sm:text-sm">{{ t('Settings.lang_title') }}</span>
                    <span class="text-xs text-muted">{{ t('Settings.lang_desc') }}</span>
                  </div>
                </div>
              </td>

              <td class="py-4 px-5 align-middle">
                <div class="flex items-center gap-2">
                  <img
                    v-if="getLangFlagDataUri(form.defaultLanguage)"
                    :src="getLangFlagDataUri(form.defaultLanguage)"
                    alt=""
                    class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0"
                  />
                  <i v-else class="pi pi-globe text-xs text-muted shrink-0"></i>
                  <select v-model="form.defaultLanguage" :disabled="!canAction" @change="emit('ensureInvariants')" class="form-select text-xs cursor-pointer disabled:opacity-70">
                    <option v-for="langOpt in availableLanguages" :key="langOpt.code" :value="langOpt.code">{{ langOpt.label }} ({{ String(langOpt.code || '').toUpperCase() }})</option>
                  </select>
                </div>
              </td>

              <td class="py-4 px-5 align-middle text-center">
                <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (form.allowLanguageSwitch = !form.allowLanguageSwitch)">
                  <button type="button" :disabled="!canAction" :aria-label="t('Settings.lang_title')" :aria-pressed="form.allowLanguageSwitch ? 'true' : 'false'" :class="form.allowLanguageSwitch ? 'bg-success' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track">
                    <span :class="form.allowLanguageSwitch ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span>
                  </button>
                  <span class="text-xs font-semibold w-12 text-left transition-colors" :class="form.allowLanguageSwitch ? 'text-successemphasis dark:text-success' : 'text-muted'">{{ form.allowLanguageSwitch ? t('Settings.yes') : t('Settings.no') }}</span>
                </div>
              </td>

              <td class="py-4 px-5 align-middle">
                <div class="flex flex-wrap items-center gap-3">
                  <label v-for="langOpt in availableLanguages" :key="langOpt.code" class="inline-flex items-center gap-2 text-xs font-medium text-ld cursor-pointer">
                    <input type="checkbox" :checked="form.supportedLanguages.includes(langOpt.code)" :disabled="!canAction || form.defaultLanguage === langOpt.code" @change="toggleSupportedLanguage(langOpt.code)" class="form-check-input cursor-pointer" />
                    <img
                      v-if="getLangFlagDataUri(langOpt.code)"
                      :src="getLangFlagDataUri(langOpt.code)"
                      alt=""
                      class="w-4 h-3 rounded-[2px] shadow-2xs shrink-0"
                    />
                    <i v-else class="pi pi-globe text-xs text-muted shrink-0"></i>
                    <span>{{ langOpt.label }}</span>
                  </label>
                </div>
              </td>
            </tr>

            <!-- ROW 3: DISPLAY MODE -->
            <tr class="table-row">
              <td class="py-4 px-5 align-middle">
                <div class="flex items-center gap-3">
                  <div class="section-icon-box-warning">
                    <i class="pi pi-sun text-sm"></i>
                  </div>
                  <div>
                    <span class="font-bold text-ld block text-xs sm:text-sm">{{ t('Settings.theme_title') }}</span>
                    <span class="text-xs text-muted">{{ t('Settings.theme_desc') }}</span>
                  </div>
                </div>
              </td>

              <td class="py-4 px-5 align-middle">
                <select v-model="form.defaultTheme" :disabled="!canAction" class="form-select text-xs cursor-pointer disabled:opacity-70">
                  <option value="light">{{ t('Settings.theme_light_opt') }}</option>
                  <option value="dark">{{ t('Settings.theme_dark_opt') }}</option>
                  <option value="system">{{ t('Settings.theme_system_opt') }}</option>
                </select>
              </td>

              <td class="py-4 px-5 align-middle text-center">
                <div class="inline-flex items-center gap-2.5" :class="canAction ? 'cursor-pointer' : 'opacity-70 cursor-default'" @click="canAction && (form.allowThemeSwitch = !form.allowThemeSwitch)">
                  <button type="button" :disabled="!canAction" :aria-label="t('Settings.theme_title')" :aria-pressed="form.allowThemeSwitch ? 'true' : 'false'" :class="form.allowThemeSwitch ? 'bg-warning' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track">
                    <span :class="form.allowThemeSwitch ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span>
                  </button>
                  <span class="text-xs font-semibold w-12 text-left transition-colors" :class="form.allowThemeSwitch ? 'text-warningemphasis dark:text-warning' : 'text-muted'">{{ form.allowThemeSwitch ? t('Settings.yes') : t('Settings.no') }}</span>
                </div>
              </td>

              <td class="py-4 px-5 align-middle">
                <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-md bg-lightgray dark:bg-darkgray border border-ld text-ld">
                  <i class="pi pi-palette text-warning text-xs"></i>
                  <span class="text-xs font-medium">{{ t('Settings.theme_avail_badge') }}</span>
                </div>
              </td>
            </tr>

            <!-- ROW 4: COLOR THEME PALETTE -->
            <tr class="table-row">
              <td class="py-4 px-5 align-middle">
                <div class="flex items-center gap-3">
                  <div class="section-icon-box">
                    <i class="pi pi-palette text-sm"></i>
                  </div>
                  <div>
                    <span class="font-bold text-ld block text-xs sm:text-sm">{{ t('Settings.color_theme_title') }}</span>
                    <span class="text-xs text-muted">{{ t('Settings.color_theme_desc') }}</span>
                  </div>
                </div>
              </td>

              <td class="py-4 px-5 align-middle">
                <div class="flex flex-wrap gap-1.5">
                  <button
                    v-for="ct in colorThemes"
                    :key="ct.key"
                    type="button"
                    :disabled="!canAction"
                    @click="emit('selectColorTheme', ct.key)"
                    :class="form.defaultColorTheme === ct.key ? 'theme-swatch-btn-active' : ''"
                    class="theme-swatch-btn disabled:opacity-70"
                  >
                    <span class="w-3.5 h-3.5 rounded-full shrink-0" :class="ct.swatch"></span>
                    <span>{{ ct.label }}</span>
                  </button>
                </div>
              </td>

              <td class="py-4 px-5 align-middle text-center">
                <span class="badge-neutral">
                  <i class="pi pi-lock text-xs"></i>
                  <span>{{ t('Settings.fixed_admin') }}</span>
                </span>
              </td>

              <td class="py-4 px-5 align-middle">
                <span class="badge-primary">
                  <i class="pi pi-sparkles text-xs"></i>
                  <span>{{ t('Settings.color_theme_avail_badge') }}</span>
                </span>
              </td>
            </tr>

            <!-- ROW 5: LANDING THEME -->
            <tr class="table-row">
              <td class="py-4 px-5 align-middle">
                <div class="flex items-center gap-3">
                  <div class="section-icon-box-secondary">
                    <i class="pi pi-window-maximize text-sm"></i>
                  </div>
                  <div>
                    <span class="font-bold text-ld block text-xs sm:text-sm">{{ t('Settings.landing_title') }}</span>
                    <span class="text-xs text-muted">{{ t('Settings.landing_desc') }}</span>
                  </div>
                </div>
              </td>

              <td class="py-4 px-5 align-middle">
                <select
                  :value="form.defaultLandingTheme"
                  :disabled="!canAction || isSavingLanding"
                  @change="emit('saveLandingTheme', $event.target.value)"
                  class="form-select text-xs cursor-pointer disabled:opacity-70"
                >
                  <option v-for="opt in landingOptions" :key="opt.key" :value="opt.key">
                    {{ opt.label }}
                  </option>
                </select>
              </td>

              <td class="py-4 px-5 align-middle text-center">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-lightgray dark:bg-darkgray text-xs font-semibold text-muted">
                  <i class="pi pi-lock text-xs"></i>
                  <span>{{ t('Settings.fixed_admin') }}</span>
                </span>
              </td>

              <td class="py-4 px-5 align-middle">
                <div class="flex items-center gap-2.5 flex-wrap">
                  <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-md bg-lightsecondary border border-secondary/30 text-secondary">
                    <i class="pi pi-sparkles text-secondary text-xs"></i>
                    <span class="text-xs font-medium">{{ activeLandingBadge }}</span>
                  </div>
                  <a
                    v-if="form.defaultLandingTheme !== 'login_only'"
                    :href="withAppBasePath(`/landing?theme=${encodeURIComponent(form.defaultLandingTheme)}`)"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="text-xs font-semibold text-primary hover:underline inline-flex items-center gap-1"
                  >
                    <span>{{ t('Settings.preview_btn') }}</span>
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
</template>
