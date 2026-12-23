<script setup>
/**
 * ============================================================================
 * ModuleMng — Settings Tabs & Uninstall/Sudo Modals (`ModuleMngSettingsAndModals.vue`)
 * ============================================================================
 * Extracted from `ModuleMngView.vue` to keep the root screen concise while
 * preserving 100% TailwindAdmin & Dual-Engine parity.
 */
import { useI18n } from '@/composables/useI18n'

const { t } = useI18n()

defineProps({
  moduleSettingsTabs: {
    type: Array,
    required: true
  },
  activeTab: {
    type: String,
    required: true
  },
  tabFormValues: {
    type: Object,
    required: true
  },
  busyKey: {
    type: String,
    default: ''
  },
  canAction: {
    type: Boolean,
    default: false
  },
  isSuperadmin: {
    type: Boolean,
    default: false
  },
  uninstallModal: {
    type: Object,
    required: true
  },
  sudoModal: {
    type: Object,
    required: true
  }
})

const emit = defineEmits([
  'save-tab',
  'confirm-uninstall',
  'submit-sudo'
])
</script>

<template>
  <div>
    <!-- DYNAMIC MODULE-CONTRIBUTED SETTINGS TABS -->
    <form
      v-for="modTab in moduleSettingsTabs"
      :key="'form-' + modTab.key"
      v-show="activeTab === modTab.key"
      @submit.prevent="emit('save-tab', modTab)"
      class="space-y-6"
    >
      <div class="card card-body p-6 space-y-5">
        <div class="page-header gap-2 pb-4 border-b border-ld">
          <div class="flex items-center gap-3">
            <div class="section-icon-box"><i :class="(modTab.icon || 'pi pi-cog') + ' text-base'"></i></div>
            <div>
              <h2 class="text-sm font-bold text-ld">{{ modTab.title }}</h2>
              <p class="text-xs text-muted mt-0.5">{{ modTab.subtitle }}</p>
            </div>
          </div>
          <span class="badge-primary">{{ modTab.badge || modTab.moduleTitle }}</span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5" v-if="tabFormValues[modTab.key]">
          <template v-for="field in (modTab.fields || [])" :key="field.name || field.key">
            <div v-if="field.type === 'switch' || field.type === 'boolean'" :title="(!canAction || modTab.canSave === false) ? t('ModuleMng.readonly_reason') : ''" class="md:col-span-2 pt-2 flex items-center justify-between gap-4 border-t border-ld">
              <div class="space-y-0.5" :class="(canAction && modTab.canSave !== false) ? 'cursor-pointer' : ''" @click="(canAction && modTab.canSave !== false) && (tabFormValues[modTab.key][field.name || field.key] = !tabFormValues[modTab.key][field.name || field.key])">
                <span class="text-xs font-bold text-ld block">{{ field.label }}</span>
                <p v-if="field.description" class="text-xs text-muted">{{ field.description }}</p>
              </div>
              <div class="inline-flex items-center gap-2.5" :class="(canAction && modTab.canSave !== false) ? 'cursor-pointer' : 'opacity-70'" @click="(canAction && modTab.canSave !== false) && (tabFormValues[modTab.key][field.name || field.key] = !tabFormValues[modTab.key][field.name || field.key])">
                <button
                  type="button"
                  :disabled="!canAction || modTab.canSave === false"
                  :title="(!canAction || modTab.canSave === false) ? t('ModuleMng.readonly_reason') : ''"
                  :class="tabFormValues[modTab.key][field.name || field.key] ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'"
                  class="toggle-track"
                >
                  <span
                    :class="tabFormValues[modTab.key][field.name || field.key] ? 'ml-5' : 'ml-0'"
                    class="toggle-thumb"
                  ></span>
                </button>
                <span class="text-xs font-semibold w-12 text-left transition-colors" :class="tabFormValues[modTab.key][field.name || field.key] ? 'text-primary' : 'text-muted'">
                  {{ tabFormValues[modTab.key][field.name || field.key] ? t('ModuleMng.active') : t('ModuleMng.passive') }}
                </span>
              </div>
            </div>
            <div v-else-if="field.type === 'select'" class="space-y-1.5">
              <label class="form-label mb-0">{{ field.label }}</label>
              <select v-model="tabFormValues[modTab.key][field.name || field.key]" :disabled="!canAction || modTab.canSave === false" :title="(!canAction || modTab.canSave === false) ? t('ModuleMng.readonly_reason') : ''" class="form-select" :class="(canAction && modTab.canSave !== false) ? 'cursor-pointer' : 'opacity-70 cursor-not-allowed'">
                <option v-for="opt in (field.options || [])" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
              </select>
            </div>
            <div v-else class="space-y-1.5" :class="Number(field.colSpan || 1) === 2 ? 'md:col-span-2' : ''">
              <label class="form-label mb-0">{{ field.label }}</label>
              <input type="text" v-model="tabFormValues[modTab.key][field.name || field.key]" maxlength="500" :disabled="!canAction || modTab.canSave === false" :title="(!canAction || modTab.canSave === false) ? t('ModuleMng.readonly_reason') : ''" :placeholder="field.placeholder || ''" class="form-control px-3.5 py-2.5 text-xs disabled:opacity-75">
            </div>
          </template>
        </div>
      </div>
      <div v-if="canAction && modTab.canSave !== false" class="flex items-center justify-end gap-3">
        <button type="submit" :disabled="busyKey === 'tab:' + modTab.key" class="btn-sm">
          <i :class="(busyKey === 'tab:' + modTab.key ? 'pi pi-spin pi-spinner' : 'pi pi-check') + ' text-xs'"></i>
          <span>{{ modTab.title }} {{ t('ModuleMng.save_tab_btn') }}</span>
        </button>
      </div>
    </form>

    <!-- UNINSTALL CONFIRMATION MODAL -->
    <Teleport to="body">
      <div v-if="uninstallModal.open" class="modal-backdrop" role="dialog" aria-modal="true" @click.self="uninstallModal.open = false">
        <div class="modal-card w-full max-w-md p-6 space-y-4">
          <div class="flex items-start gap-3">
            <div class="section-icon-box-error"><i class="pi pi-exclamation-triangle text-base"></i></div>
            <div>
              <h3 class="text-sm font-bold text-ld">{{ t('ModuleMng.uninstall_confirm_title') }} ({{ uninstallModal.key }})</h3>
              <p class="text-xs text-muted mt-1">{{ t('ModuleMng.uninstall_confirm_desc') }}</p>
            </div>
          </div>
          <label v-if="isSuperadmin" class="flex items-start gap-2.5 p-3 rounded-md border border-error/30 bg-lighterror/60 dark:bg-darkerror/60 cursor-pointer">
            <input type="checkbox" v-model="uninstallModal.purge" class="mt-0.5 rounded border-ld text-error focus:ring-error" />
            <span class="space-y-0.5 text-xs">
              <span class="font-bold text-erroremphasis dark:text-error block">{{ t('ModuleMng.purge_tables_label') }}</span>
              <span class="text-muted block">{{ t('ModuleMng.purge_tables_hint') }}</span>
            </span>
          </label>
          <div class="form-actions">
            <button type="button" @click="uninstallModal.open = false" class="btn-outline">{{ t('ModuleMng.cancel_btn') }}</button>
            <button type="button" @click="emit('confirm-uninstall')" class="btn-error"><i class="pi pi-trash text-xs"></i><span>{{ t('ModuleMng.uninstall_btn') }}</span></button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- SUDO PASSWORD VERIFICATION MODAL -->
    <Teleport to="body">
      <div v-if="sudoModal.open" class="modal-backdrop" role="dialog" aria-modal="true" @click.self="sudoModal.open = false">
        <form @submit.prevent="emit('submit-sudo')" class="modal-card w-full max-w-md p-6 space-y-4">
          <div class="flex items-start gap-3">
            <div class="section-icon-box-warning"><i class="pi pi-lock text-base"></i></div>
            <div>
              <h3 class="text-sm font-bold text-ld">{{ t('ModuleMng.sudo_modal_title') }}</h3>
              <p class="text-xs text-muted mt-1">{{ t('ModuleMng.sudo_modal_desc') }}</p>
            </div>
          </div>
          <div v-if="sudoModal.error" class="alert-error text-xs">{{ sudoModal.error }}</div>
          <div class="space-y-1.5">
            <label class="form-label mb-0">{{ t('ModuleMng.sudo_password_label') }}</label>
            <input
              type="password"
              v-model="sudoModal.password"
              maxlength="72"
              :placeholder="t('ModuleMng.sudo_password_ph')"
              autocomplete="current-password"
              required
              class="form-control px-3.5 py-2.5 text-xs"
            />
          </div>
          <div class="form-actions">
            <button type="button" @click="sudoModal.open = false" class="btn-outline">{{ t('ModuleMng.cancel_btn') }}</button>
            <button type="submit" :disabled="sudoModal.submitting" class="btn-sm">
              <i :class="(sudoModal.submitting ? 'pi pi-spin pi-spinner' : 'pi pi-check') + ' text-xs'"></i>
              <span>{{ t('ModuleMng.sudo_confirm_btn') }}</span>
            </button>
          </div>
        </form>
      </div>
    </Teleport>
  </div>
</template>
