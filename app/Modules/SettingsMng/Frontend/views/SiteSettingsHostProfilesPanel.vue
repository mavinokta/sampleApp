<script setup>
/**
 * SiteSettingsHostProfilesPanel.vue — Subdomain & Multi-Host Profile Manager
 *
 * Dual-Engine Parity -> `app/Modules/SettingsMng/Views/settings/host_profiles_tab.php`.
 */
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useI18n } from '@/composables/useI18n'
import { useToast } from '@/composables/useToast'
import settingsHttp from '../utils/settingsHttp'
import { SETTINGS_API } from '../utils/settingsApi'
import SiteSettingsHostProfileModals from './SiteSettingsHostProfileModals.vue'
import {
  extractProfileHosts,
  parseHostTokens,
  isHostCoveredByProfiles,
  buildQuickPresetHosts,
  createHostDraft,
  buildEditHostDraft,
  buildHostEntryFromDraft,
  serializeProfilesPayload
} from '../utils/settingsHelpers'

const { t } = useI18n()
const { showToast } = useToast()

const props = defineProps({
  profiles: {
    type: Array,
    default: () => []
  },
  hostProfilesHash: {
    type: String,
    default: ''
  },
  currentHost: {
    type: String,
    default: ''
  },
  landingOptions: {
    type: Array,
    default: () => []
  },
  colorThemes: {
    type: Array,
    default: () => []
  },
  optionalModules: {
    type: Array,
    default: () => []
  },
  canAction: {
    type: Boolean,
    default: false
  },
  isSuperadmin: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['update:profiles', 'saved'])
const canManageHosts = computed(() => props.canAction && props.isSuperadmin)

const isSaving = ref(false)
const successMsg = ref('')
const errorMsg = ref('')
const chipInput = ref('')
const sudoModalOpen = ref(false)
const sudoPassword = ref('')
const sudoError = ref('')
const pendingProfiles = ref(null)
const pendingContext = ref('modal')

const modal = ref({
  open: false,
  editIdx: -1,
  error: ''
})

const draft = ref(createHostDraft())
const deleteModal = ref({
  open: false,
  idx: -1,
  label: ''
})

const localProfiles = computed({
  get: () => props.profiles,
  set: (val) => emit('update:profiles', val)
})

const quickPresetHosts = computed(() => buildQuickPresetHosts(props.currentHost, draft.value.hosts))

/**
 * Resolves the human-readable landing theme label or global default label.
 *
 * @param {string} key Landing theme key
 * @returns {string}
 */
function getLandingLabel(key) {
  if (!key) {
    return t('Settings.hosts_inherit_default')
  }
  const found = props.landingOptions.find((o) => o.key === key)
  return found?.label || key
}

/**
 * Resolves the TailwindAdmin swatch CSS class for a color theme key.
 *
 * @param {string} key Color theme key
 * @returns {string}
 */
function getColorSwatchClass(key) {
  const found = props.colorThemes.find((c) => c.key === key)
  return found?.swatch || ''
}

/**
 * Opens the Add Modal pre-filled with the active main domain and its `www.` alias.
 *
 * @returns {void}
 */
function addMainDomainProfile() {
  if (!canManageHosts.value) {
    return
  }
  modal.value = { open: true, editIdx: -1, error: '' }
  chipInput.value = ''
  draft.value = createHostDraft(props.currentHost, true)
}

/**
 * Opens the Add Modal with blank values for a new subdomain profile.
 *
 * @returns {void}
 */
function openCreateModal() {
  if (!canManageHosts.value) {
    return
  }
  modal.value = { open: true, editIdx: -1, error: '' }
  chipInput.value = ''
  draft.value = createHostDraft()
}

/**
 * Opens the Edit Modal populated with the selected host profile row.
 *
 * @param {number} idx Zero-based profile index
 * @returns {void}
 */
function openEditModal(idx) {
  if (!canManageHosts.value) {
    return
  }
  const src = localProfiles.value[idx]
  if (!src) {
    return
  }
  modal.value = { open: true, editIdx: idx, error: '' }
  chipInput.value = ''
  draft.value = buildEditHostDraft(src, idx)
}

/**
 * Commits any text inside `chipInput` as normalized domain chips.
 *
 * @returns {void}
 */
function addDraftChip() {
  const parts = parseHostTokens(chipInput.value)
  parts.forEach((p) => {
    if (!draft.value.hosts.includes(p)) {
      draft.value.hosts.push(p)
    }
  })
  chipInput.value = ''
}

/**
 * Appends a quick-preset hostname suggestion into `draft.hosts`.
 *
 * @param {string} host Suggested hostname
 * @returns {void}
 */
function applyQuickPreset(host) {
  const norm = String(host || '').trim().toLowerCase()
  if (norm && !draft.value.hosts.includes(norm)) {
    draft.value.hosts.push(norm)
  }
}

/**
 * Removes a domain chip from `draft.hosts` by index.
 *
 * @param {number} chipIdx Chip array index
 * @returns {void}
 */
function removeDraftChip(chipIdx) {
  draft.value.hosts.splice(chipIdx, 1)
}

/**
 * Toggles wildcard all-optional-modules access on the modal draft.
 *
 * @returns {void}
 */
function toggleDraftAllModules() {
  draft.value.allModules = !draft.value.allModules
  draft.value.allowedModules = draft.value.allModules ? ['*'] : []
}

/**
 * Toggles an individual optional module key inside `draft.allowedModules`.
 *
 * @param {string} modKey Optional module key
 * @returns {void}
 */
function toggleDraftModule(modKey) {
  if (!Array.isArray(draft.value.allowedModules)) {
    draft.value.allowedModules = []
  }
  const idx = draft.value.allowedModules.indexOf(modKey)
  if (idx >= 0) {
    draft.value.allowedModules.splice(idx, 1)
  } else {
    draft.value.allowedModules.push(modKey)
  }
}

/**
 * Persists a candidate host profile array to `/settings/host-profiles` with Sudo & 409 lock handling.
 *
 * @param {Array<Record<string, any>>} candidateList Candidate profiles array
 * @param {string} [inlinePwd=''] Optional Sudo confirmation password
 * @param {'modal'|'delete'} [context='modal'] Invocation origin context
 * @returns {Promise<{ok: boolean, sudoRequired?: boolean, message: string}>}
 */
async function persistProfilesList(candidateList, inlinePwd = '', context = 'modal') {
  if (!canManageHosts.value || isSaving.value) {
    return { ok: false, message: t('Settings.conn_error') }
  }
  isSaving.value = true
  successMsg.value = ''
  errorMsg.value = ''
  sudoError.value = ''
  const reqBody = {
    profiles: serializeProfilesPayload(candidateList),
    expected_host_hash: props.hostProfilesHash || ''
  }
  if (inlinePwd) {
    reqBody.sudo_password = inlinePwd
  }
  try {
    const { data } = await settingsHttp.post(SETTINGS_API.saveHostProfiles, reqBody)
    if (data && data.success) {
      sudoModalOpen.value = false
      sudoPassword.value = ''
      pendingProfiles.value = null
      const msg = data.message || t('Settings.hosts_saved_msg')
      successMsg.value = msg
      showToast('success', '', msg)
      emit('saved', data)
      setTimeout(() => {
        successMsg.value = ''
      }, 4000)
      return { ok: true, message: msg }
    }
    return { ok: false, message: data?.message || t('Settings.conn_error') }
  } catch (err) {
    const status = err?.response?.status
    const resData = err?.response?.data || {}
    if (status === 428 || resData.sudoRequired) {
      pendingProfiles.value = candidateList
      pendingContext.value = context
      if (context === 'delete') {
        deleteModal.value.open = false
      }
      if (sudoModalOpen.value) {
        sudoError.value = resData.message || t('Settings.sec_policy.sudo_required')
      } else {
        sudoPassword.value = ''
        sudoModalOpen.value = true
      }
      return { ok: false, sudoRequired: true, message: resData.message || t('Settings.sec_policy.sudo_required') }
    }
    if (status === 409 && resData.hostProfiles) {
      emit('saved', resData)
    }
    return { ok: false, message: resData.message || t('Settings.conn_error') }
  } finally {
    isSaving.value = false
  }
}

/**
 * Validates and submits the Add/Edit Modal immediately to the server.
 *
 * @returns {Promise<void>}
 */
async function submitModal() {
  addDraftChip()
  modal.value.error = ''
  const entry = buildHostEntryFromDraft(draft.value)
  const nextList = [...localProfiles.value]
  if (modal.value.editIdx >= 0 && nextList[modal.value.editIdx]) {
    nextList[modal.value.editIdx] = entry
  } else {
    nextList.push(entry)
  }
  const res = await persistProfilesList(nextList, '', 'modal')
  if (res.ok) {
    modal.value.open = false
  } else if (!res.sudoRequired) {
    modal.value.error = res.message
  }
}

/**
 * Submits the Sudo password modal and retries the queued host profile operation.
 *
 * @returns {Promise<void>}
 */
async function handleSudoSubmit() {
  if (!sudoPassword.value.trim() || !pendingProfiles.value) {
    sudoError.value = t('Settings.sec_policy.sudo_required')
    return
  }
  const res = await persistProfilesList(pendingProfiles.value, sudoPassword.value, pendingContext.value)
  if (res.ok) {
    if (pendingContext.value === 'modal') {
      modal.value.open = false
    } else {
      deleteModal.value.open = false
    }
  } else if (!res.sudoRequired) {
    sudoModalOpen.value = false
    if (pendingContext.value === 'modal') {
      modal.value.error = res.message
    } else {
      errorMsg.value = res.message
      showToast('error', '', res.message)
    }
  }
}

/**
 * Opens the confirmation modal before deleting a profile row.
 *
 * @param {number} idx Zero-based profile index
 * @returns {void}
 */
function openDeleteModal(idx) {
  if (!canManageHosts.value) {
    return
  }
  const target = localProfiles.value[idx]
  if (!target) {
    return
  }
  deleteModal.value = {
    open: true,
    idx,
    label: target.label || extractProfileHosts(target).join(', ')
  }
}

/**
 * Confirms deletion of the selected host profile row and saves immediately.
 *
 * @returns {Promise<void>}
 */
async function confirmDeleteProfile() {
  const idx = deleteModal.value.idx
  if (idx < 0) {
    deleteModal.value.open = false
    return
  }
  const nextList = localProfiles.value.filter((_, i) => i !== idx)
  const res = await persistProfilesList(nextList, '', 'delete')
  if (res.ok) {
    deleteModal.value.open = false
  } else if (!res.sudoRequired) {
    deleteModal.value.open = false
    errorMsg.value = res.message
    showToast('error', '', res.message)
  }
}

/**
 * Closes open modals when Escape is pressed.
 *
 * @param {KeyboardEvent} e Keyboard event
 * @returns {void}
 */
function handleEscapeKey(e) {
  if (e.key !== 'Escape') {
    return
  }
  if (sudoModalOpen.value) {
    sudoModalOpen.value = false
    return
  }
  if (modal.value.open) {
    modal.value.open = false
  }
}

onMounted(() => window.addEventListener('keydown', handleEscapeKey))
onBeforeUnmount(() => window.removeEventListener('keydown', handleEscapeKey))
</script>

<template>
  <div class="space-y-6">
    <div class="card card-body p-6 space-y-5">
      <div class="page-header pb-4 border-b border-ld">
        <div class="flex items-center gap-3">
          <div class="section-icon-box"><i class="pi pi-sitemap text-base"></i></div>
          <div>
            <h2 class="text-sm font-bold text-ld">{{ t('Settings.hosts_title') }}</h2>
            <p class="text-xs text-muted mt-0.5">{{ t('Settings.hosts_subtitle') }}</p>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <span class="badge-neutral font-mono">
            <i class="pi pi-globe text-xs"></i>
            <span>{{ t('Settings.hosts_current_host') }}: <strong>{{ currentHost || '-' }}</strong></span>
          </span>
          <button
            v-if="canManageHosts && currentHost && !isHostCoveredByProfiles(currentHost, localProfiles)"
            type="button"
            @click="addMainDomainProfile"
            class="btn-outline-sm"
          >
            <i class="pi pi-home text-xs"></i>
            <span>{{ t('Settings.hosts_add_main_btn') }}</span>
          </button>
          <button v-if="canManageHosts" type="button" @click="openCreateModal" class="btn-sm">
            <i class="pi pi-plus text-xs"></i>
            <span>{{ t('Settings.hosts_add_btn') }}</span>
          </button>
        </div>
      </div>

      <div class="alert-info text-xs">
        <i class="pi pi-info-circle text-info shrink-0 mt-0.5"></i>
        <span>{{ t('Settings.hosts_cookie_hint') }}</span>
      </div>

      <div v-if="!canManageHosts" class="alert-warning text-xs font-medium">
        <i class="pi pi-info-circle"></i>
        <span>{{ t('Settings.hosts_superadmin_notice') }}</span>
      </div>

      <div v-if="successMsg" class="alert-success text-xs font-semibold">
        <i class="pi pi-check-circle text-success"></i>
        <span>{{ successMsg }}</span>
      </div>
      <div v-if="errorMsg" class="alert-error text-xs font-semibold">
        <i class="pi pi-exclamation-triangle text-error"></i>
        <span>{{ errorMsg }}</span>
      </div>

      <!-- Summary Table -->
      <div class="overflow-x-auto rounded-md border border-ld">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="table-header-row">
              <th class="px-4 py-3">{{ t('Settings.hosts_col_profile') }}</th>
              <th class="px-4 py-3">{{ t('Settings.hosts_col_domains') }}</th>
              <th class="px-4 py-3">{{ t('Settings.hosts_col_theme') }}</th>
              <th class="px-4 py-3 text-center">{{ t('Settings.hosts_col_admin') }}</th>
              <th class="px-4 py-3">{{ t('Settings.hosts_col_modules') }}</th>
              <th v-if="canManageHosts" class="px-4 py-3 text-right">{{ t('Settings.hosts_col_actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
            <tr class="table-row bg-lightgray/40 dark:bg-darkgray/30">
              <td class="px-4 py-3"><div class="font-semibold text-ld">{{ t('Settings.hosts_default_row_title') }}</div></td>
              <td class="px-4 py-3"><span class="badge-neutral font-mono">{{ t('Settings.hosts_default_row_domain') }}</span></td>
              <td class="px-4 py-3 text-muted">{{ t('Settings.hosts_inherit_default') }}</td>
              <td class="px-4 py-3 text-center"><span class="badge-success">{{ t('Settings.hosts_admin_open') }}</span></td>
              <td class="px-4 py-3"><span class="badge-primary">{{ t('Settings.hosts_all_modules') }}</span></td>
              <td v-if="canManageHosts" class="px-4 py-3 text-right text-muted font-mono">—</td>
            </tr>

            <tr v-for="(prof, idx) in localProfiles" :key="prof.id || idx" class="table-row">
              <td class="px-4 py-3">
                <div class="font-bold text-ld">{{ prof.label || extractProfileHosts(prof)[0] || '-' }}</div>
                <div v-if="prof.siteTitle" class="text-xs text-muted mt-0.5">{{ prof.siteTitle }}</div>
              </td>
              <td class="px-4 py-3">
                <div class="flex flex-wrap gap-1.5">
                  <span v-for="h in extractProfileHosts(prof)" :key="h" :class="h === currentHost ? 'badge-primary font-mono' : 'badge-neutral font-mono'">{{ h }}</span>
                </div>
              </td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                  <span v-if="prof.colorTheme" class="w-3 h-3 rounded-full shrink-0 border border-ld" :class="getColorSwatchClass(prof.colorTheme)"></span>
                  <span class="text-ld">{{ getLandingLabel(prof.landingTheme) }}</span>
                </div>
              </td>
              <td class="px-4 py-3 text-center">
                <span :class="prof.allowAdmin ? 'badge-success' : 'badge-neutral'">
                  {{ prof.allowAdmin ? t('Settings.hosts_admin_open') : t('Settings.hosts_admin_closed') }}
                </span>
              </td>
              <td class="px-4 py-3">
                <span v-if="prof.allModules" class="badge-primary">{{ t('Settings.hosts_all_modules') }}</span>
                <div v-else class="flex flex-wrap gap-1">
                  <span v-for="mKey in (prof.allowedModules || [])" :key="mKey" class="badge-neutral font-mono">{{ mKey }}</span>
                </div>
              </td>
              <td v-if="canManageHosts" class="px-4 py-3 text-right whitespace-nowrap">
                <div class="table-actions">
                  <button type="button" @click="openEditModal(idx)" class="btn-action-edit" :aria-label="t('App.edit')" :title="t('App.edit')">
                    <i class="pi pi-pencil text-xs"></i>
                  </button>
                  <button type="button" @click="openDeleteModal(idx)" class="btn-action-delete" :aria-label="t('Settings.hosts_delete_btn')" :title="t('Settings.hosts_delete_btn')">
                    <i class="pi pi-trash text-xs"></i>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <SiteSettingsHostProfileModals
      :modal="modal"
      :draft="draft"
      v-model:chip-input="chipInput"
      :quick-preset-hosts="quickPresetHosts"
      :landing-options="landingOptions"
      :color-themes="colorThemes"
      :optional-modules="optionalModules"
      v-model:sudo-modal-open="sudoModalOpen"
      v-model:sudo-password="sudoPassword"
      :sudo-error="sudoError"
      :delete-modal="deleteModal"
      :is-saving="isSaving"
      @close-modal="modal.open = false"
      @add-draft-chip="addDraftChip"
      @apply-quick-preset="applyQuickPreset"
      @remove-draft-chip="removeDraftChip"
      @toggle-draft-all-modules="toggleDraftAllModules"
      @toggle-draft-module="toggleDraftModule"
      @submit-modal="submitModal"
      @handle-sudo-submit="handleSudoSubmit"
      @confirm-delete-profile="confirmDeleteProfile"
      @close-delete-modal="deleteModal.open = Boolean($event)"
    />
  </div>
</template>
