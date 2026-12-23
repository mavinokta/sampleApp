<script setup>
/**
 * Legal Pages, Consent Policies & Corporate Imprint Management View (`LegalMngList.vue`)
 *
 * Dual-Engine Parity -> `Modules\LegalMng\Views\legalmng\list\index.php`.
 */
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useI18n } from '@/composables/useI18n'
import { useToast } from '@/composables/useToast'
import { toSafeHref } from '@/utils/formatters'
import { withAppBasePath } from '@/utils/globalCsrf'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import LegalMngModals from './LegalMngModals.vue'
import { legalmngFetchJson, isLegalMngCancel } from '../utils/legalmngHttp'
import LEGALMNG_API, {
  legalmngStateCache,
  syncLegalmngCache,
  createEmptyImprint,
  createPageForm
} from '../utils/legalmngApi'

const { t } = useI18n()
const { showToast } = useToast()

const initState = (typeof window !== 'undefined' && window.__LEGALMNG_STATE__) ? window.__LEGALMNG_STATE__ : null
if (typeof window !== 'undefined' && window.__LEGALMNG_STATE__) {
  window.__LEGALMNG_STATE__ = null
}
const seed = initState || legalmngStateCache.data || {}
if (initState) {
  legalmngStateCache.data = initState
}

const legalPages = ref(Array.isArray(seed.legalPages) ? seed.legalPages : [])
const policySettings = ref(seed.policySettings || { requireRegisterConsent: true, showCookieBanner: true, showPanelFooter: true, showMarketingConsent: true })
const companyImprint = ref(seed.companyImprint || createEmptyImprint())
const imprintForm = ref({ ...companyImprint.value })
const canAction = ref(Boolean(seed.canAction ?? false))
const canView = ref(Boolean(seed.canView ?? canAction.value))
const canHostPreview = ref(Boolean(seed.canHostPreview))

const searchQuery = ref('')
const showModal = ref(false)
const showImprintModal = ref(false)
const sudoModalOpen = ref(false)
const sudoPassword = ref('')
const sudoError = ref('')
const sudoSubmitting = ref(false)
const deleteModalOpen = ref(false)
const itemToDelete = ref(null)
const saving = ref(false)
const busyAction = ref(false)

let pendingSudoRetry = null
let fetchController = null

const form = ref(createPageForm(null, 1))

/**
 * Filter legal pages by the search keyword across slug and bilingual titles/content.
 *
 * @returns {Array<Object>}
 */
const filteredPages = computed(() => {
  const q = (searchQuery.value || '').trim().toLocaleLowerCase('tr')
  return legalPages.value.filter((r) => {
    if (!q) {
      return true
    }
    const haystack = [
      r.slug || '',
      r.title_tr || '',
      r.content_tr || '',
      r.title_en || '',
      r.content_en || ''
    ]
      .join(' ')
      .toLocaleLowerCase('tr')
    return haystack.includes(q)
  })
})

/**
 * Extract a displayable error message from a failed JSON response payload.
 *
 * @param {Record<string, any>|null|undefined} data Parsed HTTP JSON response body
 * @returns {string}
 */
const extractErrorMessage = (data) => {
  if (data?.errors && typeof data.errors === 'object') {
    const joined = Object.values(data.errors).filter(Boolean).join(' ')
    if (joined) {
      return joined
    }
  }
  if (data?.message) {
    return String(data.message)
  }
  return t('LegalMng.msg_error')
}

/**
 * Fetch the latest legal management state while preserving any open dirty modals.
 *
 * @returns {Promise<void>}
 */
const fetchState = async () => {
  if (fetchController) {
    fetchController.abort()
  }
  fetchController = new AbortController()
  try {
    const { ok, data } = await legalmngFetchJson(LEGALMNG_API.state, { signal: fetchController.signal })
    if (ok && data?.success) {
      if (!showModal.value) {
        legalPages.value = Array.isArray(data.legalPages) ? data.legalPages : []
      }
      if (data.policySettings) {
        policySettings.value = data.policySettings
      }
      if (!showImprintModal.value && data.companyImprint) {
        companyImprint.value = data.companyImprint
      }
      canAction.value = Boolean(data.canAction ?? canAction.value)
      canView.value = Boolean(data.canView ?? canView.value)
      canHostPreview.value = Boolean(data.canHostPreview ?? canHostPreview.value)
      legalmngStateCache.data = data
    }
  } catch (err) {
    if (!isLegalMngCancel(err)) {
      // Preserve hydrated SSR/cache state on transient network failures
    }
  }
}

/**
 * Open the create or edit legal document modal.
 *
 * @param {Object|null} [row=null] Existing row to edit or null for a new page
 * @returns {void}
 */
const openModal = (row = null) => {
  if (!canAction.value || (row && !canView.value)) {
    return
  }
  form.value = createPageForm(row, legalPages.value.length + 1)
  showModal.value = true
}

/**
 * Open the corporate imprint modal with an isolated editable draft copy.
 *
 * @returns {void}
 */
const openImprintModal = () => {
  if (!canAction.value || !canView.value) {
    return
  }
  imprintForm.value = { ...createEmptyImprint(), ...companyImprint.value }
  showImprintModal.value = true
}

/**
 * Create a new legal page or update an existing page with optimistic concurrency checking.
 * Keeps the editor modal open on 409 Conflict so the user never loses drafted legal text.
 *
 * @returns {Promise<void>}
 */
const handleSave = async () => {
  if (!canAction.value || saving.value) {
    return
  }
  saving.value = true
  try {
    const isEdit = Number(form.value.id) > 0
    const url = isEdit ? LEGALMNG_API.update(form.value.id) : LEGALMNG_API.save
    const body = isEdit
      ? { ...form.value, expected_updated_at: form.value.updated_at || '' }
      : { ...form.value }

    const { ok, status, data } = await legalmngFetchJson(url, { method: 'POST', body })
    if (ok && data?.success) {
      legalPages.value = Array.isArray(data.legalPages) ? data.legalPages : []
      syncLegalmngCache({ legalPages: legalPages.value })
      showToast('success', t('App.status.success'), data.message || t('LegalMng.msg_saved'))
      showModal.value = false
      return
    }
    if (status === 409 && Array.isArray(data?.legalPages)) {
      legalPages.value = data.legalPages
      syncLegalmngCache({ legalPages: legalPages.value })
      const latest = data.legalPages.find((p) => Number(p.id) === Number(form.value.id))
      if (latest?.updated_at) {
        form.value.updated_at = latest.updated_at
      }
      showToast('warning', t('App.status.warning'), extractErrorMessage(data))
      return
    }
    showToast('error', t('App.status.error'), extractErrorMessage(data))
  } finally {
    saving.value = false
  }
}

/**
 * Toggle the active status of a legal page inline.
 *
 * @param {Object} row Target legal page row
 * @returns {Promise<void>}
 */
const handleToggleActive = async (row) => {
  if (!canAction.value || busyAction.value) {
    return
  }
  busyAction.value = true
  try {
    const { ok, data } = await legalmngFetchJson(LEGALMNG_API.active(row.id), { method: 'POST' })
    if (ok && data?.success) {
      legalPages.value = Array.isArray(data.legalPages) ? data.legalPages : []
      syncLegalmngCache({ legalPages: legalPages.value })
      showToast('success', t('App.status.success'), data.message || t('LegalMng.msg_status_updated'))
      return
    }
    showToast('error', t('App.status.error'), extractErrorMessage(data))
  } finally {
    busyAction.value = false
  }
}

/**
 * Atomically swap a legal page up or down in display sort order.
 *
 * @param {Object} row Target legal page row
 * @param {'up'|'down'} direction Swap direction
 * @returns {Promise<void>}
 */
const handleReorder = async (row, direction) => {
  if (!canAction.value || busyAction.value) {
    return
  }
  busyAction.value = true
  try {
    const { ok, data } = await legalmngFetchJson(LEGALMNG_API.reorder(row.id), {
      method: 'POST',
      body: { direction }
    })
    if (ok && data?.success) {
      legalPages.value = Array.isArray(data.legalPages) ? data.legalPages : []
      syncLegalmngCache({ legalPages: legalPages.value })
      return
    }
    showToast('error', t('App.status.error'), extractErrorMessage(data))
  } finally {
    busyAction.value = false
  }
}

/**
 * Open the delete confirmation modal for a legal page row.
 *
 * @param {Object} row Target legal page row
 * @returns {void}
 */
const confirmDelete = (row) => {
  if (!canAction.value || busyAction.value) {
    return
  }
  itemToDelete.value = row
  deleteModalOpen.value = true
}

/**
 * Prompt the Sudo password modal and store a retry closure on HTTP 428 responses.
 *
 * @param {(pwd: string) => Promise<void>} retryFn Retry callback accepting the sudo password
 * @param {string} [errMsg=''] Optional feedback message from an incorrect attempt
 * @returns {void}
 */
const openSudoPrompt = (retryFn, errMsg = '') => {
  pendingSudoRetry = retryFn
  sudoPassword.value = ''
  sudoError.value = errMsg
  sudoModalOpen.value = true
}

/**
 * Submit the inline Sudo password and re-run the pending critical mutation.
 *
 * @returns {Promise<void>}
 */
const confirmSudoAction = async () => {
  if (!pendingSudoRetry || sudoSubmitting.value || !sudoPassword.value) {
    return
  }
  const pwd = sudoPassword.value
  const fn = pendingSudoRetry
  sudoSubmitting.value = true
  sudoError.value = ''
  try {
    sudoModalOpen.value = false
    sudoPassword.value = ''
    pendingSudoRetry = null
    await fn(pwd)
  } finally {
    sudoSubmitting.value = false
  }
}

/**
 * Execute permanent deletion of the selected legal page (supports Sudo Mode 428 challenge).
 *
 * @param {string} [pwd=''] Optional inline administrator Sudo password
 * @param {Object|null} [explicitTarget=null] Preserved row target during Sudo retry
 * @returns {Promise<void>}
 */
const executeDelete = async (pwd = '', explicitTarget = null) => {
  const target = explicitTarget || itemToDelete.value
  deleteModalOpen.value = false
  itemToDelete.value = null
  if (!canAction.value || busyAction.value || !target?.id) {
    return
  }

  busyAction.value = true
  try {
    const body = pwd ? { sudoPassword: pwd } : {}
    const { ok, status, data } = await legalmngFetchJson(LEGALMNG_API.delete(target.id), { method: 'POST', body })
    if (ok && data?.success) {
      legalPages.value = Array.isArray(data.legalPages) ? data.legalPages : []
      syncLegalmngCache({ legalPages: legalPages.value })
      showToast('success', t('App.status.success'), data.message || t('LegalMng.msg_deleted'))
      return
    }
    if (status === 428 || data?.sudoRequired) {
      openSudoPrompt(
        (confirmedPwd) => executeDelete(confirmedPwd, target),
        pwd ? extractErrorMessage(data) : ''
      )
      return
    }
    showToast('error', t('App.status.error'), extractErrorMessage(data))
  } finally {
    busyAction.value = false
  }
}

/**
 * Toggle a global legal policy switch (supports Sudo Mode 428 when disabling registration consent).
 *
 * @param {string} settingKey Policy setting identifier
 * @param {string} [pwd=''] Optional inline administrator Sudo password
 * @returns {Promise<void>}
 */
const handleTogglePolicy = async (settingKey, pwd = '') => {
  if (!canAction.value || busyAction.value) {
    return
  }
  busyAction.value = true
  try {
    const body = pwd ? { settingKey, sudoPassword: pwd } : { settingKey }
    const { ok, status, data } = await legalmngFetchJson(LEGALMNG_API.toggleSetting, { method: 'POST', body })
    if (ok && data?.success) {
      if (data.policySettings) {
        policySettings.value = data.policySettings
        syncLegalmngCache({ policySettings: data.policySettings })
      }
      showToast('success', t('App.status.success'), data.message || t('LegalMng.msg_policy_updated'))
      return
    }
    if (status === 428 || data?.sudoRequired) {
      openSudoPrompt(
        (confirmedPwd) => handleTogglePolicy(settingKey, confirmedPwd),
        pwd ? extractErrorMessage(data) : ''
      )
      return
    }
    showToast('error', t('App.status.error'), extractErrorMessage(data))
  } finally {
    busyAction.value = false
  }
}

/**
 * Save corporate imprint & data controller details from the isolated modal draft.
 *
 * @returns {Promise<void>}
 */
const handleSaveImprint = async () => {
  if (!canAction.value || saving.value) {
    return
  }
  saving.value = true
  try {
    const { ok, data } = await legalmngFetchJson(LEGALMNG_API.saveImprint, {
      method: 'POST',
      body: imprintForm.value
    })
    if (ok && data?.success) {
      if (data.companyImprint) {
        companyImprint.value = data.companyImprint
        syncLegalmngCache({ companyImprint: data.companyImprint })
      }
      showToast('success', t('App.status.success'), data.message || t('LegalMng.msg_imprint_saved'))
      showImprintModal.value = false
      return
    }
    showToast('error', t('App.status.error'), extractErrorMessage(data))
  } finally {
    saving.value = false
  }
}

/**
 * Seed missing default bilingual legal templates.
 *
 * @returns {Promise<void>}
 */
const handleSeedDefaults = async () => {
  if (!canAction.value || busyAction.value) {
    return
  }
  busyAction.value = true
  try {
    const { ok, data } = await legalmngFetchJson(LEGALMNG_API.seedDefaults, { method: 'POST' })
    if (ok && data?.success) {
      legalPages.value = Array.isArray(data.legalPages) ? data.legalPages : []
      syncLegalmngCache({ legalPages: legalPages.value })
      showToast('success', t('App.status.success'), data.message || t('LegalMng.msg_seeded'))
      return
    }
    showToast('error', t('App.status.error'), extractErrorMessage(data))
  } finally {
    busyAction.value = false
  }
}

/**
 * Close open modals when Escape is pressed (`ConfirmDeleteModal` manages itself).
 *
 * @param {KeyboardEvent} ev Keyboard event
 * @returns {void}
 */
const handleEscapeKeydown = (ev) => {
  if (ev.key !== 'Escape' || deleteModalOpen.value) {
    return
  }
  if (sudoModalOpen.value) {
    sudoModalOpen.value = false
  } else if (showModal.value) {
    showModal.value = false
  } else if (showImprintModal.value) {
    showImprintModal.value = false
  }
}

onMounted(() => {
  if (typeof window !== 'undefined') {
    window.addEventListener('keydown', handleEscapeKeydown)
  }
  searchQuery.value = ''
  fetchState()
})

onUnmounted(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('keydown', handleEscapeKeydown)
  }
  if (fetchController) {
    fetchController.abort()
  }
})
</script>

<template>
  <div class="py-4 space-y-6 select-text">
    <PageBreadcrumb
      icon="pi pi-shield"
      :pageTitle="t('LegalMng.page_title')"
      :subtitle="t('LegalMng.page_subtitle')"
      :items="[{ title: t('LegalMng.page_title') }]"
    >
      <template #actions>
        <span v-if="!canAction" :title="t('LegalMng.readonly_tooltip')" class="badge-warning">
          <i class="pi pi-eye text-xs"></i> {{ t('LegalMng.readonly_badge') }}
        </span>

        <a v-if="canHostPreview" :href="withAppBasePath('/preview-page/register')" target="_blank" rel="noopener noreferrer" class="btn-outline">
          <i class="pi pi-external-link text-xs"></i>
          <span>{{ t('LegalMng.btn_preview_register') }}</span>
        </a>

        <button v-if="canAction && canView" type="button" @click="openImprintModal()" class="btn-outline">
          <i class="pi pi-building text-xs"></i>
          <span>{{ t('LegalMng.btn_company_imprint') }}</span>
        </button>

        <button v-if="canAction" type="button" :disabled="busyAction" @click="handleSeedDefaults" class="btn-outline disabled:opacity-50">
          <i class="pi pi-sync text-xs"></i>
          <span>{{ t('LegalMng.btn_seed_defaults') }}</span>
        </button>

        <button v-if="canAction" type="button" @click="openModal()" class="btn">
          <i class="pi pi-plus text-xs"></i>
          <span>{{ t('LegalMng.btn_new_page') }}</span>
        </button>
      </template>
    </PageBreadcrumb>

    <div v-if="!canView" class="alert-info text-xs">
      <i class="pi pi-lock"></i>
      <span>{{ t('LegalMng.view_masked_notice') }}</span>
    </div>

    <!-- Global Legal Policies & Search Bar -->
    <div class="card card-body space-y-4">
      <div class="space-y-3 pb-4 border-b border-ld">
        <div>
          <div class="text-xs font-bold text-ld flex items-center gap-1.5">
            <i class="pi pi-verified text-primary"></i>
            <span>{{ t('LegalMng.policy_bar_title') }}</span>
          </div>
          <p class="text-xs text-muted mt-0.5">{{ t('LegalMng.policy_bar_desc') }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-ld">
          <button
            v-for="pol in [
              { key: 'requireRegisterConsent', icon: 'pi-check-square', label: t('LegalMng.policy_register_consent') },
              { key: 'showPanelFooter', icon: 'pi-link', label: t('LegalMng.policy_panel_footer') },
              { key: 'showCookieBanner', icon: 'pi-shield', label: t('LegalMng.policy_cookie_banner') },
              { key: 'showMarketingConsent', icon: 'pi-bell', label: t('LegalMng.policy_marketing_consent') }
            ]"
            :key="pol.key"
            type="button"
            :disabled="!canAction || busyAction"
            :aria-pressed="policySettings[pol.key] ? 'true' : 'false'"
            :title="!canAction ? t('LegalMng.readonly_tooltip') : ''"
            @click="handleTogglePolicy(pol.key)"
            :class="[policySettings[pol.key] ? 'bg-lightsuccess dark:bg-darksuccess border-success/30 text-successemphasis dark:text-success' : 'bg-lightgray dark:bg-darkgray/50 border-ld text-muted', canAction ? 'cursor-pointer' : 'cursor-default opacity-85']"
            class="inline-flex items-center gap-2 px-3 py-1.5 rounded-md border text-xs font-semibold transition"
          >
            <i :class="['pi text-xs', pol.icon]"></i>
            <span>{{ pol.label }}</span>
            <span :class="policySettings[pol.key] ? 'bg-success text-white' : 'bg-bodytext/60 text-white'" class="px-1.5 py-0.5 rounded text-xs font-bold">
              {{ policySettings[pol.key] ? t('LegalMng.status_active') : t('LegalMng.status_passive') }}
            </span>
          </button>
        </div>
      </div>

      <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <span class="badge-md text-xs font-bold">
            <i class="pi pi-shield text-xs"></i>
            <span>{{ t('LegalMng.page_title') }}</span>
            <span class="px-1.5 py-0.5 rounded-full text-xs bg-primary text-white">{{ legalPages.length }}</span>
          </span>
        </div>

        <div class="relative w-full lg:w-72">
          <i class="pi pi-search input-icon-left"></i>
          <input v-model="searchQuery" type="text" :placeholder="t('LegalMng.search_placeholder')" class="form-control pl-9 pr-8 py-2 text-xs" />
          <button v-if="searchQuery" type="button" @click="searchQuery = ''" :aria-label="t('App.header.close')" class="input-icon-right hover:text-ld cursor-pointer">
            <i class="pi pi-times text-xs"></i>
          </button>
        </div>
      </div>
    </div>

    <!-- Legal Pages Table -->
    <div class="card overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="table-header-row">
              <th class="px-4 py-3 w-24 text-center">{{ t('LegalMng.col_order') }}</th>
              <th class="px-4 py-3 w-48">{{ t('LegalMng.col_scope_slug') }}</th>
              <th class="px-4 py-3">{{ t('LegalMng.col_content') }}</th>
              <th class="px-4 py-3 w-48">{{ t('LegalMng.col_visibility') }}</th>
              <th class="px-4 py-3 w-28 text-center">{{ t('LegalMng.col_status') }}</th>
              <th class="px-4 py-3 w-36 text-right">{{ t('LegalMng.col_actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
            <tr v-for="(row, idx) in filteredPages" :key="row.id" class="table-row">
              <td class="px-4 py-3 text-center">
                <div class="inline-flex items-center gap-1">
                  <span class="px-2 py-0.5 rounded-md bg-lightgray dark:bg-darkgray font-mono font-bold text-ld">{{ row.sort_order }}</span>
                  <div v-if="canAction" class="flex flex-col">
                    <button type="button" :disabled="busyAction || (!searchQuery && idx === 0)" @click="handleReorder(row, 'up')" :aria-label="t('LegalMng.reorder_up')" :title="t('LegalMng.reorder_up')" class="text-muted hover:text-primary cursor-pointer leading-none p-0.5 disabled:opacity-35 disabled:cursor-default"><i class="pi pi-chevron-up text-xs"></i></button>
                    <button type="button" :disabled="busyAction || (!searchQuery && idx === filteredPages.length - 1)" @click="handleReorder(row, 'down')" :aria-label="t('LegalMng.reorder_down')" :title="t('LegalMng.reorder_down')" class="text-muted hover:text-primary cursor-pointer leading-none p-0.5 disabled:opacity-35 disabled:cursor-default"><i class="pi pi-chevron-down text-xs"></i></button>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                  <span class="w-7 h-7 rounded-lg bg-lightprimary text-primary flex items-center justify-center shrink-0"><i class="pi pi-file-edit text-xs"></i></span>
                  <div>
                    <div class="font-bold text-ld font-mono">{{ row.slug }}</div>
                    <a :href="toSafeHref(row.publicUrl || `/legal/${row.slug}`, false)" target="_blank" rel="noopener noreferrer" class="text-xs text-primary hover:underline font-mono inline-flex items-center gap-1">
                      <span>/legal/{{ row.slug }}</span>
                      <i class="pi pi-external-link text-xs"></i>
                    </a>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3 space-y-1.5">
                <div class="font-bold text-ld flex items-start gap-2">
                  <span class="badge-info font-mono shrink-0">TR</span>
                  <span>{{ row.title_tr }}</span>
                </div>
                <div v-if="row.content_tr" class="text-muted pl-7 line-clamp-2 text-xs">{{ row.content_tr }}</div>
                <div v-if="row.title_en" class="pt-1 border-t border-dashed border-ld text-muted">
                  <div class="font-semibold flex items-start gap-2">
                    <span class="badge-primary font-mono shrink-0">EN</span>
                    <span>{{ row.title_en }}</span>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3">
                <div class="flex flex-col gap-1">
                  <span v-if="Number(row.show_in_footer) === 1" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-lightprimary text-primary text-xs font-semibold w-fit">
                    <i class="pi pi-link text-xs"></i>
                    <span>{{ t('LegalMng.badge_footer') }}</span>
                  </span>
                  <span v-if="Number(row.show_in_register) === 1" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning text-xs font-semibold w-fit">
                    <i class="pi pi-check-square text-xs"></i>
                    <span>{{ t('LegalMng.badge_register') }}</span>
                  </span>
                </div>
              </td>
              <td class="px-4 py-3 text-center">
                <button
                  type="button"
                  :disabled="!canAction || busyAction"
                  :aria-pressed="Number(row.is_active) === 1 ? 'true' : 'false'"
                  :title="!canAction ? t('LegalMng.readonly_tooltip') : ''"
                  @click="handleToggleActive(row)"
                  :class="[Number(row.is_active) === 1 ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld', canAction ? 'cursor-pointer' : 'cursor-default opacity-85']"
                  class="px-2.5 py-1 rounded-full text-xs font-semibold border transition"
                >
                  {{ Number(row.is_active) === 1 ? t('LegalMng.status_active') : t('LegalMng.status_passive') }}
                </button>
              </td>
              <td class="px-4 py-3 text-right whitespace-nowrap">
                <div class="table-actions">
                  <a
                    :href="toSafeHref(row.publicUrl || `/legal/${row.slug}`, false)"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="btn-action-view"
                    :title="t('LegalMng.btn_view_page')"
                    :aria-label="t('LegalMng.btn_view_page')"
                  >
                    <i class="pi pi-eye text-xs"></i>
                  </a>
                  <button v-if="canAction && canView" type="button" @click="openModal(row)" class="btn-action-edit" :title="t('App.action.edit')" :aria-label="t('App.action.edit')"><i class="pi pi-pencil text-xs"></i></button>
                  <button v-if="canAction" type="button" :disabled="busyAction" @click="confirmDelete(row)" class="btn-action-delete disabled:opacity-50" :title="t('LegalMng.btn_delete')" :aria-label="t('LegalMng.btn_delete')"><i class="pi pi-trash text-xs"></i></button>
                </div>
              </td>
            </tr>
            <tr v-if="!filteredPages.length">
              <td colspan="6" class="empty-state">{{ t('LegalMng.empty_list') }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <LegalMngModals
      v-model:showModal="showModal"
      v-model:showImprintModal="showImprintModal"
      v-model:sudoModalOpen="sudoModalOpen"
      v-model:deleteModalOpen="deleteModalOpen"
      v-model:sudoPassword="sudoPassword"
      :saving="saving"
      :sudoSubmitting="sudoSubmitting"
      :sudoError="sudoError"
      :form="form"
      :imprintForm="imprintForm"
      :itemToDelete="itemToDelete"
      @save-page="handleSave"
      @save-imprint="handleSaveImprint"
      @confirm-sudo="confirmSudoAction"
      @confirm-delete="executeDelete()"
    />
  </div>
</template>
