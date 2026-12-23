<script setup>
/**
 * SiteSettingsHostProfileModals.vue — Host Profile Create/Edit, Sudo, and Delete Modals
 *
 * Companion to `SiteSettingsHostProfilesPanel.vue` for `< 700`-line readability.
 */
import ConfirmDeleteModal from '@/components/common/ConfirmDeleteModal.vue'
import { useI18n } from '@/composables/useI18n'

defineProps({
  modal: { type: Object, required: true },
  draft: { type: Object, required: true },
  chipInput: { type: String, default: '' },
  quickPresetHosts: { type: Array, default: () => [] },
  landingOptions: { type: Array, default: () => [] },
  colorThemes: { type: Array, default: () => [] },
  optionalModules: { type: Array, default: () => [] },
  sudoModalOpen: { type: Boolean, default: false },
  sudoPassword: { type: String, default: '' },
  sudoError: { type: String, default: '' },
  deleteModal: { type: Object, required: true },
  isSaving: { type: Boolean, default: false }
})

const emit = defineEmits([
  'update:chipInput',
  'update:sudoModalOpen',
  'update:sudoPassword',
  'closeModal',
  'addDraftChip',
  'applyQuickPreset',
  'removeDraftChip',
  'toggleDraftAllModules',
  'toggleDraftModule',
  'submitModal',
  'handleSudoSubmit',
  'confirmDeleteProfile',
  'closeDeleteModal'
])

const { t } = useI18n()
</script>

<template>
  <!-- Add / Edit Host Profile Modal -->
  <Teleport to="body">
    <div v-if="modal.open" @click.self="emit('closeModal')" role="dialog" aria-modal="true" class="modal-backdrop">
      <div class="modal-card max-w-2xl w-full p-6 space-y-5">
        <div class="section-header">
          <h3 class="text-sm font-bold text-ld flex items-center gap-2">
            <i class="pi pi-sitemap text-primary"></i>
            <span>{{ modal.editIdx >= 0 ? t('Settings.hosts_modal_edit_title') : t('Settings.hosts_modal_add_title') }}</span>
          </h3>
          <button type="button" @click="emit('closeModal')" :aria-label="t('Settings.cancel_btn')" class="text-muted hover:text-ld cursor-pointer">
            <i class="pi pi-times text-base"></i>
          </button>
        </div>

        <div v-if="modal.error" class="alert-error text-xs font-semibold">
          <i class="pi pi-exclamation-triangle text-error"></i>
          <span>{{ modal.error }}</span>
        </div>

        <div class="max-h-[70vh] overflow-y-auto pr-1 space-y-4">
          <div class="space-y-2">
            <label class="form-label mb-0">{{ t('Settings.hosts_domains') }} <span class="text-error">*</span></label>
            <div v-if="draft.hosts.length > 0" class="flex flex-wrap gap-1.5">
              <span v-for="(chip, cIdx) in draft.hosts" :key="chip" class="badge-primary font-mono inline-flex items-center gap-1.5">
                <span>{{ chip }}</span>
                <button type="button" @click="emit('removeDraftChip', cIdx)" :aria-label="t('Settings.hosts_delete_btn')" class="hover:text-error cursor-pointer">
                  <i class="pi pi-times text-xs"></i>
                </button>
              </span>
            </div>
            <div class="flex items-center gap-2">
              <input
                type="text"
                :value="chipInput"
                @input="emit('update:chipInput', $event.target.value)"
                @keydown.enter.prevent="emit('addDraftChip')"
                class="form-control font-mono text-xs flex-1"
                :placeholder="t('Settings.hosts_domain_input_ph')"
              />
              <button type="button" @click="emit('addDraftChip')" class="btn-outline-sm shrink-0">
                <i class="pi pi-plus text-xs"></i>
                <span>{{ t('Settings.hosts_domain_add_chip') }}</span>
              </button>
            </div>
            <div v-if="quickPresetHosts.length > 0" class="flex flex-wrap items-center gap-1.5 text-xs text-muted">
              <span>{{ t('Settings.hosts_quick_presets') }}</span>
              <button v-for="preset in quickPresetHosts" :key="preset" type="button" @click="emit('applyQuickPreset', preset)" class="badge-neutral font-mono hover:border-primary hover:text-primary cursor-pointer transition">+ {{ preset }}</button>
            </div>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <label class="form-label mb-0">{{ t('Settings.hosts_label') }}</label>
              <input type="text" v-model="draft.label" maxlength="80" class="form-control text-xs" :placeholder="t('Settings.ph_host_site_title')" />
            </div>
            <div class="space-y-1.5">
              <label class="form-label mb-0">{{ t('Settings.hosts_site_title') }}</label>
              <input type="text" v-model="draft.siteTitle" maxlength="120" class="form-control text-xs" :placeholder="t('Settings.hosts_inherit_default')" />
            </div>
          </div>

          <div class="space-y-1.5">
            <label class="form-label mb-0">{{ t('Settings.hosts_landing') }}</label>
            <select v-model="draft.landingTheme" class="form-select text-xs">
              <option value="">{{ t('Settings.hosts_inherit_default') }}</option>
              <option v-for="opt in landingOptions" :key="opt.key" :value="opt.key">{{ opt.label || opt.key }}</option>
            </select>
          </div>

          <div class="space-y-2">
            <label class="form-label mb-0">{{ t('Settings.hosts_color') }}</label>
            <div class="flex flex-wrap gap-2">
              <button type="button" @click="draft.colorTheme = ''" :class="draft.colorTheme === '' ? 'theme-swatch-btn theme-swatch-btn-active' : 'theme-swatch-btn'">
                <i class="pi pi-globe text-xs"></i>
                <span>{{ t('Settings.hosts_inherit_default') }}</span>
              </button>
              <button v-for="ct in colorThemes" :key="ct.key" type="button" @click="draft.colorTheme = ct.key" :class="draft.colorTheme === ct.key ? 'theme-swatch-btn theme-swatch-btn-active' : 'theme-swatch-btn'">
                <span class="w-3.5 h-3.5 rounded-full shrink-0" :class="ct.swatch"></span>
                <span>{{ ct.label }}</span>
              </button>
            </div>
          </div>

          <div class="pt-3 border-t border-ld space-y-3">
            <div class="flex items-center justify-between gap-4">
              <span class="text-xs font-bold text-ld cursor-pointer" @click="draft.allowAdmin = !draft.allowAdmin">{{ t('Settings.hosts_allow_admin') }}</span>
              <button type="button" @click="draft.allowAdmin = !draft.allowAdmin" :aria-label="t('Settings.hosts_allow_admin')" :aria-pressed="draft.allowAdmin ? 'true' : 'false'" :class="draft.allowAdmin ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track shrink-0">
                <span :class="draft.allowAdmin ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span>
              </button>
            </div>

            <div class="space-y-2">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-bold text-ld">{{ t('Settings.hosts_allowed_modules') }}</span>
                <button type="button" @click="emit('toggleDraftAllModules')" :class="draft.allModules ? 'badge-primary cursor-pointer' : 'badge-neutral cursor-pointer'">
                  <i :class="draft.allModules ? 'pi pi-check-square text-xs' : 'pi pi-stop text-xs'"></i>
                  <span>{{ t('Settings.hosts_all_modules') }}</span>
                </button>
              </div>
              <div v-if="!draft.allModules" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 pt-1">
                <button
                  v-for="mod in optionalModules"
                  :key="mod.key"
                  type="button"
                  @click="emit('toggleDraftModule', mod.key)"
                  :class="draft.allowedModules.includes(mod.key) ? 'border-primary bg-lightprimary text-primary font-semibold' : 'border-ld bg-white dark:bg-dark text-ld'"
                  class="flex items-center gap-2 px-3 py-2 rounded-md border text-xs text-left transition cursor-pointer"
                >
                  <i :class="draft.allowedModules.includes(mod.key) ? 'pi pi-check-square text-primary' : 'pi pi-stop text-muted'"></i>
                  <i :class="(mod.icon || 'pi pi-box') + ' text-xs'"></i>
                  <span class="truncate">{{ mod.title }}</span>
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="form-actions">
          <button type="button" @click="emit('closeModal')" class="btn-outline">{{ t('Settings.cancel_btn') }}</button>
          <button type="button" @click="emit('submitModal')" :disabled="isSaving" class="btn disabled:opacity-50">
            <i :class="isSaving ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-check text-xs'"></i>
            <span>{{ isSaving ? t('Settings.hosts_saving_btn') : t('Settings.save_btn') }}</span>
          </button>
        </div>
      </div>
    </div>
  </Teleport>

  <!-- Sudo Mode Confirmation Modal for Host Profiles -->
  <Teleport to="body">
    <div v-if="sudoModalOpen" @click.self="emit('update:sudoModalOpen', false)" role="dialog" aria-modal="true" class="modal-backdrop">
      <div class="modal-card max-w-md p-6 space-y-4">
        <div class="flex items-start justify-between gap-3">
          <div class="flex items-center gap-3">
            <div class="section-icon-box-warning"><i class="pi pi-lock text-base"></i></div>
            <div>
              <h3 class="text-base font-bold text-ld">{{ t('Settings.hosts_sudo_title') }}</h3>
              <p class="text-xs text-muted mt-0.5">{{ t('Settings.hosts_sudo_desc') }}</p>
            </div>
          </div>
          <button type="button" @click="emit('update:sudoModalOpen', false)" :aria-label="t('Settings.cancel_btn')" class="text-muted hover:text-ld cursor-pointer">
            <i class="pi pi-times text-base"></i>
          </button>
        </div>
        <form @submit.prevent="emit('handleSudoSubmit')" class="space-y-4">
          <div>
            <label for="vue-settings-hosts-sudo-pwd" class="form-label">{{ t('Settings.sec_policy.sudo_password_label') }}</label>
            <input
              id="vue-settings-hosts-sudo-pwd"
              type="password"
              maxlength="72"
              :value="sudoPassword"
              @input="emit('update:sudoPassword', $event.target.value)"
              autocomplete="current-password"
              class="form-control text-sm"
              required
            />
            <p v-if="sudoError" class="form-error mt-1">{{ sudoError }}</p>
          </div>
          <div class="form-actions">
            <button type="button" @click="emit('update:sudoModalOpen', false)" class="btn-outline">{{ t('Settings.cancel_btn') }}</button>
            <button type="submit" :disabled="isSaving" class="btn">
              <i class="pi pi-check text-xs"></i>
              <span>{{ t('Settings.sec_policy.sudo_confirm_btn') }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </Teleport>

  <!-- Delete Host Profile Confirmation Modal -->
  <ConfirmDeleteModal
    :isOpen="deleteModal.open"
    :title="t('Settings.hosts_delete_title')"
    :description="t('Settings.hosts_delete_confirm')"
    :itemTitle="deleteModal.label"
    :isDeleting="isSaving"
    @update:isOpen="emit('closeDeleteModal', $event)"
    @confirm="emit('confirmDeleteProfile')"
  />
</template>
