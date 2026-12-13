<script setup>
/**
 * MenuMngModalsAndAudit.vue (Audit Timeline Tab, Icon Library Modal & Unsaved Changes Modal)
 *
 * Sibling view of `UserMngMenu.vue` rendering the HMAC-signed Audit History tab (`?tab=audit`),
 * the Level-2 categorized Visual Icon Picker modal (`sub-tab-bar`), and the dirty-form guard modal.
 */
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useI18n } from '@/composables/useI18n'
import { formatAuditDateTime, formatAuditDiffValue } from '../utils/menumngApi'
import { filterIconsByCategory, ICON_CATEGORIES, mapToPrimeIcon } from '../utils/menumngIcons'

const props = defineProps({
  showAuditPanel: { type: Boolean, default: false },
  auditLogs: { type: Array, default: () => [] },
  iconModalOpen: { type: Boolean, default: false },
  activeIcon: { type: String, default: '' },
  normalizedIcons: { type: Array, default: () => [] },
  unsavedModalOpen: { type: Boolean, default: false },
  unsavedDetail: { type: String, default: '' },
  deleteModalOpen: { type: Boolean, default: false }
})

const emit = defineEmits([
  'update:iconModalOpen',
  'select-icon',
  'confirm-discard',
  'cancel-discard'
])

const { t } = useI18n()

const iconSearchQuery = ref('')
const selectedIconCategory = ref('all')

const filteredIcons = computed(() =>
  filterIconsByCategory(props.normalizedIcons, selectedIconCategory.value, iconSearchQuery.value)
)

/**
 * Selects an icon class, closes the modal, and emits `select-icon`.
 *
 * @param {string} iconName PrimeIcons class identifier
 * @returns {void}
 */
const chooseIcon = (iconName) => {
  emit('select-icon', iconName)
  emit('update:iconModalOpen', false)
}

/**
 * Resolves the TailwindAdmin badge class for an audit log action type.
 *
 * @param {string} action Audit action name
 * @returns {string} Badge utility class
 */
const auditBadgeClass = (action) => {
  const map = {
    create: 'badge-success',
    update: 'badge-warning',
    status_change: 'badge-info',
    delete: 'badge-error'
  }
  return map[action] || 'badge-neutral'
}

/**
 * Resolves localized display label for a MenuMng audit action key.
 *
 * @param {string} action Audit action name
 * @returns {string} Localized label
 */
const formatAuditActionLabel = (action) => {
  const keyMap = {
    create: 'MenuMng.audit_action_create',
    update: 'MenuMng.audit_action_update',
    status_change: 'MenuMng.audit_action_status_change',
    delete: 'MenuMng.audit_action_delete'
  }
  if (keyMap[action]) {
    return t(keyMap[action])
  }
  return String(action || '-')
}

/**
 * Closes open modals on Escape key press.
 *
 * @param {KeyboardEvent} event DOM keyboard event
 * @returns {void}
 */
const handleEscapeKey = (event) => {
  if (event.key !== 'Escape' || props.deleteModalOpen) {
    return
  }
  if (props.unsavedModalOpen) {
    emit('cancel-discard')
    return
  }
  if (props.iconModalOpen) {
    emit('update:iconModalOpen', false)
  }
}

onMounted(() => {
  document.addEventListener('keydown', handleEscapeKey)
})

onUnmounted(() => {
  document.removeEventListener('keydown', handleEscapeKey)
})
</script>

<template>
  <!-- Level-1 Tab 2: HMAC-Chained Menu Change History -->
  <div v-if="showAuditPanel" class="card p-0 overflow-hidden">
    <div class="card-header">
      <div class="section-header">
        <div class="section-icon-box-secondary">
          <i class="pi pi-history text-base"></i>
        </div>
        <div>
          <h3 class="section-title">{{ t('MenuMng.audit_title') }}</h3>
          <p class="section-subtitle">{{ t('MenuMng.audit_subtitle') }}</p>
        </div>
      </div>
      <span class="badge-pill-primary">{{ (auditLogs || []).length }}</span>
    </div>

    <div class="p-5">
      <div v-if="!auditLogs || auditLogs.length === 0" class="empty-state">
        <i class="pi pi-history text-2xl opacity-50"></i>
        <p>{{ t('MenuMng.audit_empty') }}</p>
      </div>

      <div v-else class="timeline-list">
        <div v-for="entry in auditLogs" :key="entry.id" class="timeline-card">
          <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-ld">
            <div class="flex flex-wrap items-center gap-2">
              <span :class="auditBadgeClass(entry.action)">
                {{ formatAuditActionLabel(entry.action) }}
              </span>
              <span class="text-sm font-bold text-ld">
                {{ entry.details?.target || entry.details?.name || `#${entry.record_id || 0}` }}
              </span>
              <span v-if="entry.details?.group" class="badge-neutral font-mono">
                {{ entry.details.group }}
              </span>
            </div>
            <div class="flex items-center gap-3 text-xs text-muted">
              <span class="inline-flex items-center gap-1 font-medium">
                <i class="pi pi-user text-xs"></i>
                <span>{{ entry.username || t('App.system_user') }}</span>
              </span>
              <span class="font-mono">{{ formatAuditDateTime(entry.created_at) }}</span>
            </div>
          </div>

          <div
            v-if="entry.details?.changes && Object.keys(entry.details.changes).length > 0"
            class="mt-2.5 space-y-1.5"
          >
            <div
              v-for="(diff, fieldKey) in entry.details.changes"
              :key="fieldKey"
              class="diff-row"
            >
              <span class="font-mono font-semibold text-ld shrink-0">{{ fieldKey }}</span>
              <div class="flex flex-wrap items-center gap-2 min-w-0 font-mono text-xs">
                <span class="px-2 py-0.5 rounded bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error truncate max-w-xs">
                  {{ formatAuditDiffValue(diff, 'old') }}
                </span>
                <i class="pi pi-arrow-right text-xs text-muted shrink-0"></i>
                <span class="px-2 py-0.5 rounded bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success truncate max-w-xs">
                  {{ formatAuditDiffValue(diff, 'new') }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Visual Icon Library Modal (Level-2 Sub-Tab Bar + Design System Backdrop) -->
  <Teleport to="body">
    <div
      v-if="iconModalOpen"
      role="dialog"
      aria-modal="true"
      :aria-label="t('MenuMng.icon_modal_title')"
      @click.self="emit('update:iconModalOpen', false)"
      class="modal-backdrop"
    >
      <div class="modal-card max-w-2xl w-full p-6 space-y-4">
        <div class="flex items-center justify-between gap-3 pb-3 border-b border-ld">
          <div class="section-header">
            <div class="section-icon-box">
              <i class="pi pi-star text-base"></i>
            </div>
            <h3 class="section-title">{{ t('MenuMng.icon_modal_title') }}</h3>
          </div>
          <button
            type="button"
            @click="emit('update:iconModalOpen', false)"
            :aria-label="t('MenuMng.btn_close')"
            class="text-muted hover:text-ld cursor-pointer p-1"
          >
            <i class="pi pi-times text-lg"></i>
          </button>
        </div>

        <!-- Level-2 Category Navigation -->
        <nav role="tablist" class="sub-tab-bar overflow-x-auto">
          <button
            v-for="cat in ICON_CATEGORIES"
            :key="cat.key"
            type="button"
            role="tab"
            :aria-selected="selectedIconCategory === cat.key"
            @click="selectedIconCategory = cat.key"
            :class="['sub-tab-item shrink-0', { 'sub-tab-item-active': selectedIconCategory === cat.key }]"
          >
            <span>{{ t(cat.labelKey) }}</span>
          </button>
        </nav>

        <div class="flex flex-col sm:flex-row gap-3 items-center justify-between">
          <div class="relative w-full sm:w-72">
            <i class="pi pi-search input-icon-left"></i>
            <input
              type="text"
              v-model="iconSearchQuery"
              :placeholder="t('MenuMng.icon_search_placeholder')"
              :aria-label="t('MenuMng.icon_search_placeholder')"
              class="form-control text-xs pl-9 pr-8"
            />
            <button
              v-if="iconSearchQuery"
              type="button"
              @click="iconSearchQuery = ''"
              :aria-label="t('App.reset')"
              class="input-icon-right hover:text-ld cursor-pointer"
            >
              <i class="pi pi-times text-xs"></i>
            </button>
          </div>
          <span class="badge-primary font-semibold">
            PrimeIcons ({{ filteredIcons.length }}/{{ normalizedIcons.length }})
          </span>
        </div>

        <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 gap-3 max-h-72 overflow-y-auto pr-1 custom-scrollbar">
          <button
            v-for="iconItem in filteredIcons"
            :key="iconItem.name"
            type="button"
            @click="chooseIcon(iconItem.name)"
            :title="iconItem.label || iconItem.name"
            :class="[
              'p-3 rounded-md border cursor-pointer flex flex-col items-center justify-center gap-2 text-center transition-all hover:scale-105',
              activeIcon === iconItem.name
                ? 'border-primary bg-lightprimary text-primary font-bold ring-2 ring-primary/20'
                : 'border-ld hover:border-primary/40 bg-white dark:bg-dark text-ld'
            ]"
          >
            <i :class="mapToPrimeIcon(iconItem.name)" class="text-2xl text-primary"></i>
            <span class="text-xs truncate w-full">{{ iconItem.label || iconItem.name }}</span>
          </button>
          <div v-if="filteredIcons.length === 0" class="empty-state col-span-full">
            <i class="pi pi-inbox text-2xl opacity-50"></i>
            <p>{{ t('App.no_records') }}</p>
          </div>
        </div>

        <div class="form-actions">
          <button type="button" @click="emit('update:iconModalOpen', false)" class="btn-outline">
            <i class="pi pi-times text-xs"></i>
            <span>{{ t('MenuMng.btn_close') }}</span>
          </button>
        </div>
      </div>
    </div>
  </Teleport>

  <!-- Unsaved Editor Changes Guard Modal -->
  <Teleport to="body">
    <div
      v-if="unsavedModalOpen"
      role="dialog"
      aria-modal="true"
      :aria-label="t('MenuMng.unsaved_changes_title')"
      @click.self="emit('cancel-discard')"
      class="modal-backdrop"
    >
      <div class="modal-card max-w-md w-full p-6 space-y-5">
        <div class="flex items-start gap-4">
          <div class="section-icon-box-warning w-12 h-12 shrink-0">
            <i class="pi pi-exclamation-triangle text-xl"></i>
          </div>
          <div class="flex-1 min-w-0">
            <h3 class="text-base font-bold text-ld">{{ t('MenuMng.unsaved_changes_title') }}</h3>
            <p class="mt-1.5 text-xs text-muted leading-relaxed">{{ t('MenuMng.unsaved_changes_desc') }}</p>
            <p v-if="unsavedDetail" class="mt-2 font-mono text-xs text-primary font-semibold truncate">
              {{ unsavedDetail }}
            </p>
          </div>
        </div>
        <div class="form-actions">
          <button type="button" @click="emit('cancel-discard')" class="btn-outline">
            <i class="pi pi-arrow-left text-xs"></i>
            <span>{{ t('MenuMng.stay_on_form') }}</span>
          </button>
          <button type="button" @click="emit('confirm-discard')" class="btn">
            <i class="pi pi-check text-xs"></i>
            <span>{{ t('MenuMng.discard_and_continue') }}</span>
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
