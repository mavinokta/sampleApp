<script setup>
/**
 * SiteSettingsHostProfilesPanel.vue — Subdomain & Multi-Host Profile Manager
 *
 * Dual-Engine Parity -> `app/Modules/SettingsMng/Views/settings/host_profiles_tab.php`.
 */
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import ConfirmDeleteModal from '@/components/common/ConfirmDeleteModal.vue'
import { useI18n } from '@/composables/useI18n'
import { useToast } from '@/composables/useToast'
import settingsHttp from '../utils/settingsHttp'
import { SETTINGS_API } from '../utils/settingsApi'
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

    <!-- Add / Edit Host Profile Modal -->
    <Teleport to="body">
      <div v-if="modal.open" @click.self="modal.open = false" role="dialog" aria-modal="true" class="modal-backdrop">
        <div class="modal-card max-w-2xl w-full p-6 space-y-5">
          <div class="section-header">
            <h3 class="text-sm font-bold text-ld flex items-center gap-2">
              <i class="pi pi-sitemap text-primary"></i>
              <span>{{ modal.editIdx >= 0 ? t('Settings.hosts_modal_edit_title') : t('Settings.hosts_modal_add_title') }}</span>
            </h3>
            <button type="button" @click="modal.open = false" :aria-label="t('Settings.cancel_btn')" class="text-muted hover:text-ld cursor-pointer">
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
                  <button type="button" @click="removeDraftChip(cIdx)" :aria-label="t('Settings.hosts_delete_btn')" class="hover:text-error cursor-pointer">
                    <i class="pi pi-times text-xs"></i>
                  </button>
                </span>
              </div>
              <div class="flex items-center gap-2">
                <input type="text" v-model="chipInput" @keydown.enter.prevent="addDraftChip" class="form-control font-mono text-xs flex-1" :placeholder="t('Settings.hosts_domain_input_ph')" />
                <button type="button" @click="addDraftChip" class="btn-outline-sm shrink-0">
                  <i class="pi pi-plus text-xs"></i>
                  <span>{{ t('Settings.hosts_domain_add_chip') }}</span>
                </button>
              </div>
              <div v-if="quickPresetHosts.length > 0" class="flex flex-wrap items-center gap-1.5 text-xs text-muted">
                <span>{{ t('Settings.hosts_quick_presets') }}</span>
                <button v-for="preset in quickPresetHosts" :key="preset" type="button" @click="applyQuickPreset(preset)" class="badge-neutral font-mono hover:border-primary hover:text-primary cursor-pointer transition">+ {{ preset }}</button>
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
                <button type="button" @click="draft.allowAdmin = !draft.allowAdmin" :aria-label="t('Settings.hosts_allow_admin')" :class="draft.allowAdmin ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'" class="toggle-track shrink-0">
                  <span :class="draft.allowAdmin ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span>
                </button>
              </div>

              <div class="space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <span class="text-xs font-bold text-ld">{{ t('Settings.hosts_allowed_modules') }}</span>
                  <button type="button" @click="toggleDraftAllModules" :class="draft.allModules ? 'badge-primary cursor-pointer' : 'badge-neutral cursor-pointer'">
                    <i :class="draft.allModules ? 'pi pi-check-square text-xs' : 'pi pi-stop text-xs'"></i>
                    <span>{{ t('Settings.hosts_all_modules') }}</span>
                  </button>
                </div>
                <div v-if="!draft.allModules" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 pt-1">
                  <button
                    v-for="mod in optionalModules"
                    :key="mod.key"
                    type="button"
                    @click="toggleDraftModule(mod.key)"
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
            <button type="button" @click="modal.open = false" class="btn-outline">{{ t('Settings.cancel_btn') }}</button>
            <button type="button" @click="submitModal" :disabled="isSaving" class="btn disabled:opacity-50">
              <i :class="isSaving ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-check text-xs'"></i>
              <span>{{ isSaving ? t('Settings.hosts_saving_btn') : t('Settings.save_btn') }}</span>
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- Sudo Mode Confirmation Modal for Host Profiles -->
    <Teleport to="body">
      <div v-if="sudoModalOpen" @click.self="sudoModalOpen = false" role="dialog" aria-modal="true" class="modal-backdrop">
        <div class="modal-card max-w-md p-6 space-y-4">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <div class="section-icon-box-warning"><i class="pi pi-lock text-base"></i></div>
              <div>
                <h3 class="text-base font-bold text-ld">{{ t('Settings.hosts_sudo_title') }}</h3>
                <p class="text-xs text-muted mt-0.5">{{ t('Settings.hosts_sudo_desc') }}</p>
              </div>
            </div>
            <button type="button" @click="sudoModalOpen = false" :aria-label="t('Settings.cancel_btn')" class="text-muted hover:text-ld cursor-pointer">
              <i class="pi pi-times text-base"></i>
            </button>
          </div>
          <form @submit.prevent="handleSudoSubmit" class="space-y-4">
            <div>
              <label for="vue-settings-hosts-sudo-pwd" class="form-label">{{ t('Settings.sec_policy.sudo_password_label') }}</label>
              <input id="vue-settings-hosts-sudo-pwd" type="password" v-model="sudoPassword" autocomplete="current-password" class="form-control text-sm" required />
              <p v-if="sudoError" class="form-error mt-1">{{ sudoError }}</p>
            </div>
            <div class="form-actions">
              <button type="button" @click="sudoModalOpen = false" class="btn-outline">{{ t('Settings.cancel_btn') }}</button>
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
      v-model:isOpen="deleteModal.open"
      :title="t('Settings.hosts_delete_title')"
      :description="t('Settings.hosts_delete_confirm')"
      :itemTitle="deleteModal.label"
      :isDeleting="isSaving"
      @confirm="confirmDeleteProfile"
    />
  </div>
</template>
