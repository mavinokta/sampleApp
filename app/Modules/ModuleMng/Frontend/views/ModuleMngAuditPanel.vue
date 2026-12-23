<script setup>
/**
 * ModuleMngAuditPanel.vue — Module Manager Audit Timeline Tab (`?tab=audit`)
 *
 * Dual-Engine Parity -> `Modules\ModuleMng\Views\modulemng\audit_tab.php`.
 */
import { useI18n } from '@/composables/useI18n'
import { navigateTo } from '@/composables/usePageRouter'
import { formatDateTR, auditBadgeClass } from '@/utils/formatters'
import { withAppBasePath } from '@/utils/globalCsrf'

defineProps({
  auditHistory: {
    type: Array,
    default: () => []
  },
  canAccessAuditMng: {
    type: Boolean,
    default: false
  }
})

const { t } = useI18n()
</script>

<template>
  <div class="space-y-6">
    <div class="card card-body p-6 space-y-5">
      <div class="page-header gap-2 pb-4 border-b border-ld">
        <div class="flex items-center gap-3">
          <div class="section-icon-box">
            <i class="pi pi-history text-base"></i>
          </div>
          <div>
            <h2 class="text-sm font-bold text-ld">{{ t('ModuleMng.audit_title') }}</h2>
            <p class="text-xs text-muted mt-0.5">{{ t('ModuleMng.audit_subtitle') }}</p>
          </div>
        </div>
        <a
          v-if="canAccessAuditMng"
          :href="withAppBasePath('/auditmng')"
          @click.prevent="navigateTo('/auditmng')"
          class="btn-outline-sm shrink-0"
        >
          <i class="pi pi-shield text-xs"></i>
          <span>{{ t('ModuleMng.open_audit_center') }}</span>
        </a>
      </div>

      <div v-if="!auditHistory || auditHistory.length === 0" class="empty-state">
        <i class="pi pi-history text-2xl text-muted mb-2"></i>
        <p class="text-xs text-muted">{{ t('ModuleMng.audit_empty') }}</p>
      </div>

      <div v-else class="timeline-list">
        <div
          v-for="log in auditHistory"
          :key="log.id || `${log.created_at}-${log.action}`"
          class="timeline-card"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2 flex-wrap">
              <span :class="auditBadgeClass(log.action)">{{ String(log.action || 'update').toUpperCase() }}</span>
              <span class="text-xs font-semibold text-ld">{{ log.username || t('ModuleMng.audit_system_user') }}</span>
              <span v-if="log.details?.name" class="text-xs text-muted">{{ log.details.name }}</span>
            </div>
            <span class="text-xs font-mono text-muted">{{ formatDateTR(log.created_at) }}</span>
          </div>

          <div
            v-if="log.details && (log.details.moduleKey || log.details.scope || log.details.tabKey)"
            class="flex flex-wrap items-center gap-2 pt-1 text-xs font-mono text-muted"
          >
            <span v-if="log.details.moduleKey" class="badge-neutral">{{ log.details.moduleKey }}</span>
            <span v-if="log.details.scope" class="badge-secondary">{{ log.details.scope }}</span>
            <span v-if="log.details.tabKey" class="badge-primary">{{ log.details.tabKey }}</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
