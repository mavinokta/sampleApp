<script setup>
/**
 * SiteSettingsAuditPanel.vue — Settings Audit Timeline & Diff Viewer (Tab 6 `?tab=audit`)
 *
 * Dual-Engine Parity -> `Modules\SettingsMng\Views\settings\audit_history_tab.php`.
 */
import { useI18n } from '@/composables/useI18n'
import { formatDateTR, auditBadgeClass, formatAuditDiff } from '@/utils/formatters'

defineProps({
  auditHistory: {
    type: Array,
    default: () => []
  }
})

const { t } = useI18n()
</script>

<template>
  <div class="space-y-6">
    <div class="card card-body p-6 space-y-5">
      <div class="flex items-center gap-3 pb-4 border-b border-ld">
        <div class="section-icon-box">
          <i class="pi pi-history text-base"></i>
        </div>
        <div>
          <h2 class="text-sm font-bold text-ld">{{ t('Settings.audit_title') }}</h2>
          <p class="text-xs text-muted mt-0.5">{{ t('Settings.audit_subtitle') }}</p>
        </div>
      </div>

      <div v-if="!auditHistory || auditHistory.length === 0" class="empty-state">
        <i class="pi pi-history text-2xl text-muted mb-2"></i>
        <p class="text-xs text-muted">{{ t('Settings.audit_empty') }}</p>
      </div>

      <div v-else class="timeline-list">
        <div v-for="log in auditHistory" :key="log.id || `${log.created_at}-${log.action}`" class="timeline-card">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <span :class="auditBadgeClass(log.action)">{{ String(log.action || 'update').toUpperCase() }}</span>
              <span class="text-xs font-semibold text-ld">{{ log.username || t('Settings.audit_system_user') }}</span>
            </div>
            <span class="text-xs font-mono text-muted">{{ formatDateTR(log.created_at) }}</span>
          </div>

          <div
            v-if="log.details && log.details.changes && Object.keys(log.details.changes).length > 0"
            class="space-y-1.5 pt-1"
          >
            <div v-for="(diff, field) in log.details.changes" :key="field" class="diff-row">
              <span class="font-semibold text-ld">{{ field }}:</span>
              <span class="line-through text-erroremphasis dark:text-error bg-lighterror dark:bg-darkerror px-1.5 py-0.5 rounded font-mono">{{ formatAuditDiff(diff, 'old') }}</span>
              <i class="pi pi-arrow-right text-xs text-muted"></i>
              <span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1.5 py-0.5 rounded font-mono font-semibold">{{ formatAuditDiff(diff, 'new') }}</span>
            </div>
          </div>

          <div v-else-if="log.details && log.details.action_type" class="text-xs text-muted font-mono">
            {{ log.details.action_type }}
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
