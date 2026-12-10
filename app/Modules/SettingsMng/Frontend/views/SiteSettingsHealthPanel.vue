<script setup>
/**
 * SiteSettingsHealthPanel.vue (System Health & Cache Sub-Panel for SiteSettings)
 *
 * Dual-Engine Parity -> Tab 4 of `Modules\SettingsMng\Views\settings\index.php`.
 */
import { computed } from 'vue'
import { useI18n } from '@/composables/useI18n'

const props = defineProps({
  healthData: {
    type: Object,
    required: true
  },
  isClearingCache: {
    type: Boolean,
    default: false
  },
  canAction: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['clearCache'])
const { t } = useI18n()

const healthCheckList = computed(() => {
  const c = props.healthData?.checks || {}
  return [
    { key: 'gd_webp', label: t('Settings.chk_gd_webp'), ok: Boolean(c.gd_webp) },
    { key: 'extensions', label: t('Settings.chk_extensions'), ok: Boolean(c.extensions) },
    { key: 'writable_cache', label: t('Settings.chk_writable_cache'), ok: Boolean(c.writable_cache) },
    { key: 'writable_logs', label: t('Settings.chk_writable_logs'), ok: Boolean(c.writable_logs) },
    { key: 'writable_uploads', label: t('Settings.chk_writable_uploads'), ok: Boolean(c.writable_uploads) },
    { key: 'csrf', label: t('Settings.chk_csrf'), ok: Boolean(c.csrf) },
    { key: 'throttle', label: t('Settings.chk_throttle'), ok: Boolean(c.throttle) },
    { key: 'invalidchars', label: t('Settings.chk_invalidchars'), ok: Boolean(c.invalidchars) },
    { key: 'secureheaders', label: t('Settings.chk_secureheaders'), ok: Boolean(c.secureheaders) },
    { key: 'opcache', label: t('Settings.chk_opcache'), ok: Boolean(c.opcache) }
  ]
})
</script>

<template>
  <div class="space-y-6">
    <div class="card card-body p-6 space-y-6">
      <div class="page-header pb-4 border-b border-ld">
        <div class="flex items-center gap-3">
          <div class="section-icon-box-success">
            <i class="pi pi-heart-fill text-base"></i>
          </div>
          <div>
            <h2 class="text-sm font-bold text-ld">{{ t('Settings.health_title') }}</h2>
            <p class="text-xs text-muted mt-0.5">{{ t('Settings.health_subtitle') }}</p>
          </div>
        </div>

        <button
          v-if="canAction"
          type="button"
          @click="emit('clearCache')"
          :disabled="isClearingCache"
          class="btn bg-success hover:bg-successemphasis text-white text-xs font-semibold cursor-pointer disabled:opacity-50"
        >
          <i class="pi text-xs" :class="isClearingCache ? 'pi-spin pi-spinner' : 'pi-bolt'"></i>
          <span>{{ isClearingCache ? t('Settings.clearing_cache_btn') : t('Settings.clear_cache_btn') }}</span>
        </button>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
        <div class="surface-box space-y-1">
          <span class="text-muted block">{{ t('Settings.metric_php_ci') }}</span>
          <span class="font-mono font-bold text-ld text-sm block">
            PHP {{ healthData.phpVersion || '-' }} / CI {{ healthData.ciVersion || '-' }}
          </span>
        </div>

        <div class="surface-box space-y-1">
          <span class="text-muted block">{{ t('Settings.metric_env_mem') }}</span>
          <span class="font-mono font-bold text-ld text-sm block">
            {{ (healthData.environment || 'development').toUpperCase() }} / {{ healthData.memoryLimit || '-' }}
          </span>
        </div>

        <div class="surface-box space-y-1">
          <span class="text-muted block">{{ t('Settings.metric_db_tables') }}</span>
          <span class="font-mono font-bold text-ld text-sm block">
            {{ healthData.dbDriver || 'MySQLi' }} {{ healthData.dbVersion || '' }} ({{ healthData.tableCount || 0 }} {{ t('Settings.tables_unit') }})
          </span>
        </div>

        <div class="surface-box space-y-1">
          <span class="text-muted block">{{ t('Settings.metric_disk_cache') }}</span>
          <span class="font-mono font-bold text-ld text-sm block">
            {{ healthData.diskFreeGb || 0 }} GB / {{ healthData.diskTotalGb || 0 }} GB ({{ (healthData.cacheHandler || 'file').toUpperCase() }})
          </span>
          <span class="font-mono text-xs text-muted block">
            {{ t('Settings.cache_logs_footprint').replace('{0}', String(healthData.cacheSizeKb ?? 0)).replace('{1}', String(healthData.logsSizeKb ?? 0)) }}
          </span>
        </div>
      </div>

      <div class="space-y-3">
        <h3 class="text-xs font-bold uppercase tracking-wider text-muted">{{ t('Settings.health_checks_title') }}</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
          <div
            v-for="item in healthCheckList"
            :key="item.key"
            class="flex items-center justify-between gap-3 p-3.5 rounded-md border"
            :class="item.ok ? 'border-success/30 bg-lightsuccess dark:bg-darksuccess' : 'border-error/30 bg-lighterror dark:bg-darkerror'"
          >
            <span class="text-xs font-medium text-ld">{{ item.label }}</span>
            <span
              class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold shrink-0 bg-white/70 dark:bg-dark/60"
              :class="item.ok ? 'text-successemphasis dark:text-success' : 'text-erroremphasis dark:text-error'"
            >
              <i class="pi text-xs" :class="item.ok ? 'pi-check-circle' : 'pi-exclamation-triangle'"></i>
              <span>{{ item.ok ? t('Settings.status_ok') : t('Settings.status_warn') }}</span>
            </span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
