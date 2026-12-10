<script setup>
/**
 * SampleView.vue (Standalone Vue 3 (MPA) Main View for the Sample Reference Module)
 * Path: app/Modules/Sample/Frontend/views/SampleView.vue
 *
 * Displays the live SQL "Hello World" record (`sample_items`), interactive status badge,
 * inline edit form, Profile/UserMng tab addon preview, architectural guide cards, and Audit Trail.
 */
import { ref, reactive, onMounted, onUnmounted } from 'vue'
import ToggleSwitch from 'primevue/toggleswitch'
import { navigateTo, appMemoryCache } from '@/composables/usePageRouter'
import { useI18n } from '@/composables/useI18n'
import { SAMPLE_API } from '../utils/sampleApi'
import { sampleFetchJson, syncCsrfToken } from '../utils/sampleHttp'

const CACHE_KEY = 'sample_state'
const { t } = useI18n()
let fetchController = null
let statusTimer = null
let errorTimer = null

const cached = appMemoryCache[CACHE_KEY] || null
const ssrData = window.vueModule === 'sample' && window.vueData?.item ? window.vueData : null
const ssrFlash = window.vueModule === 'sample' && window.vueFlash ? window.vueFlash : null
const initialSource = ssrData || cached || {}

const defaultItem = {
  id: 1,
  name: 'Hello World!',
  description: t('Sample.view.default_hello_desc'),
  is_active: 1,
  updated_at: ''
}

const item = reactive({
  ...defaultItem,
  ...(initialSource.item || {})
})

const profileAddon = reactive({
  signature: initialSource.profileAddon?.signature || 'Hello World!',
  note: initialSource.profileAddon?.note || ''
})

const currentUserId = ref(Number(initialSource.currentUserId || 0))
const canAction = ref(initialSource.canAction ?? true)
const canManageUsers = ref(Boolean(initialSource.canManageUsers))
const showDeveloperBanner = ref(initialSource.showDeveloperBanner ?? true)
const activityHistory = ref(
  Array.isArray(initialSource.activityHistory) ? [...initialSource.activityHistory] : []
)

const form = reactive({
  name: item.name || 'Hello World!',
  description: item.description || '',
  is_active: Number(item.is_active ?? 1)
})

const editing = ref(false)
const saving = ref(false)
const toggling = ref(false)
const statusMsg = ref(ssrFlash?.status === 'success' ? String(ssrFlash.message || '') : '')
const errorMsg = ref(ssrFlash?.status === 'error' ? String(ssrFlash.message || '') : '')

/**
 * Persists the current reactive Sample view state into `appMemoryCache`.
 *
 * @returns {void}
 */
const updateCache = () => {
  appMemoryCache[CACHE_KEY] = {
    item: { ...item },
    profileAddon: { ...profileAddon },
    currentUserId: currentUserId.value,
    canAction: canAction.value,
    canManageUsers: canManageUsers.value,
    showDeveloperBanner: showDeveloperBanner.value,
    activityHistory: [...activityHistory.value]
  }
}

/**
 * Displays a status or error toast notification for 4000ms.
 *
 * @param {'status'|'error'} type Notification kind
 * @param {string} message Display message
 * @returns {void}
 */
const showNotice = (type, message) => {
  if (type === 'error') {
    errorMsg.value = message
    if (errorTimer) {
      clearTimeout(errorTimer)
    }
    errorTimer = setTimeout(() => {
      errorMsg.value = ''
    }, 4000)
    return
  }

  statusMsg.value = message
  if (statusTimer) {
    clearTimeout(statusTimer)
  }
  statusTimer = setTimeout(() => {
    statusMsg.value = ''
  }, 4000)
}

/**
 * Synchronizes reactive `item` and `form` state from a server item payload.
 *
 * @param {Record<string, any>|null} data Normalized Sample item payload
 * @returns {void}
 */
const syncFromItem = (data) => {
  if (!data) {
    return
  }
  const normalized = {
    ...data,
    id: Number(data.id ?? 1),
    name: data.name || 'Hello World!',
    description: data.description ?? '',
    is_active: Number(data.is_active ?? 1),
    updated_at: data.updated_at || ''
  }
  Object.assign(item, normalized)
  form.name = normalized.name
  form.description = normalized.description
  form.is_active = normalized.is_active
  updateCache()
}

/**
 * Fetches the latest Sample state, profile addon, and audit trail from `/sample/api`.
 *
 * @returns {Promise<void>}
 */
const fetchRecord = async () => {
  if (fetchController) {
    fetchController.abort()
  }
  fetchController = new AbortController()
  try {
    const { data } = await sampleFetchJson(SAMPLE_API.STATE, { signal: fetchController.signal })
    if (data?.success && data.item) {
      if (data.profileAddon) {
        Object.assign(profileAddon, data.profileAddon)
      }
      if (data.currentUserId) {
        currentUserId.value = Number(data.currentUserId)
      }
      if (typeof data.canAction === 'boolean') {
        canAction.value = data.canAction
      }
      if (typeof data.canManageUsers === 'boolean') {
        canManageUsers.value = data.canManageUsers
      }
      if (typeof data.showDeveloperBanner === 'boolean') {
        showDeveloperBanner.value = data.showDeveloperBanner
      }
      if (Array.isArray(data.activityHistory)) {
        activityHistory.value = data.activityHistory
      }
      syncFromItem(data.item)
    }
  } catch (e) {
    // Keep existing cached state on abort or background refresh error
  }
}

/**
 * Toggles the inline edit panel visibility and resets form fields when closing.
 *
 * @returns {void}
 */
const toggleEdit = () => {
  if (!canAction.value) {
    return
  }
  editing.value = !editing.value
  if (!editing.value) {
    form.name = item.name || 'Hello World!'
    form.description = item.description || ''
    form.is_active = Number(item.is_active ?? 1)
  }
}

/**
 * Sends a live AJAX toggle request to `POST /sample/active/{id}` and updates badge/logs.
 *
 * @returns {Promise<void>}
 */
const toggleActive = async () => {
  if (toggling.value || !canAction.value) {
    return
  }
  toggling.value = true
  errorMsg.value = ''
  try {
    const id = item.id || 1
    const { data } = await sampleFetchJson(SAMPLE_API.ACTIVE(id), { method: 'POST' })
    if (data?.success) {
      const nextStatus = Number(data.is_active ?? 0)
      item.is_active = nextStatus
      form.is_active = nextStatus
      if (data.updated_at) {
        item.updated_at = data.updated_at
      }
      if (Array.isArray(data.activityHistory)) {
        activityHistory.value = data.activityHistory
      }
      updateCache()
      showNotice('status', data.message || t('Sample.view.status_updated_msg'))
    } else if (data?.message) {
      showNotice('error', data.message)
    }
  } catch (e) {
    showNotice('error', t('Sample.conn_error'))
  } finally {
    toggling.value = false
  }
}

/**
 * Submits the inline SQL record edit form to `POST /sample/save` via CSRF-safe AJAX.
 *
 * @returns {Promise<void>}
 */
const saveRecord = async () => {
  if (saving.value || !canAction.value) {
    return
  }
  saving.value = true
  errorMsg.value = ''
  try {
    const payload = {
      name: String(form.name ?? '').trim(),
      description: form.description ?? '',
      is_active: Number(form.is_active ?? 1),
      expected_updated_at: item.updated_at || ''
    }
    const { status, data } = await sampleFetchJson(SAMPLE_API.SAVE, { method: 'POST', body: payload })
    if (data?.success && data.item) {
      if (Array.isArray(data.activityHistory)) {
        activityHistory.value = data.activityHistory
      }
      syncFromItem(data.item)
      editing.value = false
      showNotice('status', data.message || t('Sample.saved'))
    } else {
      if (status === 409 && data?.item) {
        if (Array.isArray(data.activityHistory)) {
          activityHistory.value = data.activityHistory
        }
        syncFromItem(data.item)
      }
      if (data?.message) {
        showNotice('error', data.message)
      }
    }
  } catch (e) {
    showNotice('error', t('Sample.conn_error'))
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  if (ssrData) {
    syncCsrfToken(ssrData)
    updateCache()
    window.vueData = null
  }
  if (ssrFlash) {
    window.vueFlash = null
    if (statusMsg.value) {
      showNotice('status', statusMsg.value)
    }
    if (errorMsg.value) {
      showNotice('error', errorMsg.value)
    }
  }
  fetchRecord()
})

onUnmounted(() => {
  if (fetchController) {
    fetchController.abort()
    fetchController = null
  }
  if (statusTimer) {
    clearTimeout(statusTimer)
  }
  if (errorTimer) {
    clearTimeout(errorTimer)
  }
})
</script>

<template>
  <div class="py-4 space-y-6 select-text">
    <!-- Breadcrumb & Header -->
    <div class="page-header">
      <div>
        <h1 class="page-title">
          <div class="section-icon-box-warning">
            <i class="pi pi-sparkles text-base"></i>
          </div>
          <span>{{ t('Sample.view.page_heading') }}</span>
        </h1>
        <nav class="mt-1">
          <ol class="breadcrumb">
            <li><a :href="SAMPLE_API.DASHBOARD" @click.prevent="navigateTo(SAMPLE_API.DASHBOARD)" class="breadcrumb-link">{{ t('Sample.view.home') }}</a></li>
            <li class="text-muted">/</li>
            <li class="text-ld font-medium">{{ t('Sample.view.breadcrumb_title') }}</li>
          </ol>
        </nav>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <a
          :href="SAMPLE_API.LANDING"
          target="_blank"
          rel="noopener noreferrer"
          class="btn-outline"
        >
          <i class="pi pi-external-link text-xs"></i>
          <span>{{ t('Sample.view.preview_landing_btn') }}</span>
        </a>
        <button
          v-if="canAction"
          type="button"
          @click="toggleEdit"
          class="btn"
        >
          <i class="pi text-xs" :class="editing ? 'pi-times' : 'pi-pencil'"></i>
          <span>{{ editing ? t('Sample.view.close_edit_btn') : t('Sample.view.edit_record_btn') }}</span>
        </button>
      </div>
    </div>

    <!-- Floating Top-Right Toast Notifications (4000ms) -->
    <div v-if="statusMsg || errorMsg" class="fixed top-20 right-4 z-50 flex flex-col gap-2 max-w-md w-[calc(100%-2rem)]">
      <div
        v-if="statusMsg"
        class="p-4 rounded-md bg-lightsuccess dark:bg-darksuccess border border-success/30 text-successemphasis dark:text-success text-xs font-medium flex items-center justify-between gap-2.5 shadow-lg"
      >
        <div class="flex items-center gap-2.5">
          <i class="pi pi-check-circle text-base text-success shrink-0"></i>
          <span>{{ statusMsg }}</span>
        </div>
        <button type="button" @click="statusMsg = ''" class="text-successemphasis dark:text-success hover:opacity-75 cursor-pointer shrink-0">
          <i class="pi pi-times text-xs"></i>
        </button>
      </div>

      <div
        v-if="errorMsg"
        class="p-4 rounded-md bg-lighterror dark:bg-darkerror border border-error/30 text-erroremphasis dark:text-error text-xs font-medium flex items-center justify-between gap-2.5 shadow-lg"
      >
        <div class="flex items-center gap-2.5">
          <i class="pi pi-exclamation-triangle text-base text-error shrink-0"></i>
          <span>{{ errorMsg }}</span>
        </div>
        <button type="button" @click="errorMsg = ''" class="text-erroremphasis dark:text-error hover:opacity-75 cursor-pointer shrink-0">
          <i class="pi pi-times text-xs"></i>
        </button>
      </div>
    </div>

    <!-- Main Hello World SQL Card -->
    <div class="card p-6 sm:p-8 relative overflow-hidden">
      <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 pb-6 border-b border-ld">
        <div class="space-y-2">
          <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-lightwarning dark:bg-darkwarning border border-warning/30 text-xs font-bold text-warningemphasis dark:text-warning">
            <i class="pi pi-database text-xs"></i>
            <span>{{ t('Sample.view.mysql_table_badge') }} <code>sample_items</code> • {{ t('Sample.view.record_label') }} #{{ item.id || 1 }}</span>
          </div>
          <h2 class="text-3xl sm:text-4xl font-extrabold text-ld tracking-tight">
            {{ item.name || 'Hello World!' }}
          </h2>
        </div>

        <!-- Interactive Live Active/Passive Status Badge -->
        <div class="flex items-center gap-2 shrink-0">
          <button
            v-if="canAction"
            type="button"
            @click="toggleActive"
            :disabled="toggling"
            :class="[
              Number(item.is_active) === 1
                ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30'
                : 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border-error/30',
              'inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-bold border transition cursor-pointer'
            ]"
            :title="t('Sample.view.toggle_status_title')"
          >
            <span class="w-2 h-2 rounded-full" :class="Number(item.is_active) === 1 ? 'bg-success' : 'bg-error'"></span>
            <span>{{ Number(item.is_active) === 1 ? t('Sample.view.active') : t('Sample.view.passive') }}</span>
          </button>
          <span
            v-else
            :class="Number(item.is_active) === 1 ? 'badge-success' : 'badge-neutral'"
          >
            {{ Number(item.is_active) === 1 ? t('Sample.view.active') : t('Sample.view.passive') }}
          </span>
        </div>
      </div>

      <div class="mt-6 space-y-4">
        <p class="text-sm sm:text-base text-ld leading-relaxed whitespace-pre-line">
          {{ item.description }}
        </p>

        <div class="pt-4 flex flex-wrap items-center justify-between gap-3 text-xs text-muted">
          <span>{{ t('Sample.view.module_dir_label') }} <code class="text-ld font-mono">app/Modules/Sample/</code></span>
          <span>{{ t('Sample.view.last_sql_update') }} <strong class="text-ld">{{ item.updated_at || '-' }}</strong></span>
        </div>
      </div>

      <!-- Edit SQL Record Form -->
      <div v-if="editing && canAction" class="mt-6 pt-6 border-t border-ld">
        <form @submit.prevent="saveRecord" class="space-y-4">
          <div class="grid grid-cols-1 gap-4">
            <div>
              <label class="form-label uppercase tracking-wider">
                {{ t('Sample.view.field_title_label') }} (<code>sample_items.name</code>)
              </label>
              <input
                v-model="form.name"
                type="text"
                maxlength="191"
                required
                class="form-control"
              >
            </div>
            <div>
              <label class="form-label uppercase tracking-wider">
                {{ t('Sample.view.field_desc_label') }} (<code>sample_items.description</code>)
              </label>
              <textarea
                v-model="form.description"
                maxlength="5000"
                rows="3"
                class="form-control"
              ></textarea>
            </div>
            <div class="surface-box flex items-center justify-between gap-4 cursor-pointer" @click="form.is_active = form.is_active ? 0 : 1">
              <span class="text-xs font-bold text-ld">{{ t('Sample.view.field_active_label') }}</span>
              <div @click.stop>
                <ToggleSwitch :modelValue="Boolean(form.is_active)" @update:modelValue="(v) => form.is_active = v ? 1 : 0" />
              </div>
            </div>

            <div class="form-actions">
              <button
                type="button"
                @click="toggleEdit"
                class="btn-outline"
              >
                <i class="pi pi-times text-xs"></i>
                <span>{{ t('Sample.view.close_edit_btn') }}</span>
              </button>
              <button
                type="submit"
                :disabled="saving"
                class="btn"
              >
                <i class="pi text-xs" :class="saving ? 'pi-spin pi-spinner' : 'pi-check'"></i>
                <span>{{ t('Sample.view.save_sql_btn') }}</span>
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>

    <!-- Profile & User Management (UserMng) Tab Addon Info and Link Card -->
    <div class="rounded-md border border-secondary/30 bg-lightsecondary dark:bg-darksecondary/30 p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
      <div class="flex items-start gap-4">
        <div class="w-11 h-11 rounded-md bg-secondary text-white flex items-center justify-center shrink-0">
          <i class="pi pi-id-card text-lg"></i>
        </div>
        <div class="space-y-1.5">
          <div class="flex items-center gap-2 flex-wrap">
            <h3 class="text-sm font-bold text-ld">{{ t('Sample.view.profile_addon_title') }}</h3>
            <span class="px-2 py-0.5 rounded-md text-xs font-bold bg-white/80 dark:bg-dark/60 text-secondary border border-secondary/30">
              {{ t('Sample.view.profile_addon_badge') }}
            </span>
          </div>
          <p class="text-xs text-muted leading-relaxed">
            {{ t('Sample.view.profile_addon_desc') }}
          </p>
          <div class="flex flex-wrap items-center gap-3 pt-1 text-xs text-ld">
            <span class="inline-flex items-center gap-1">
              <i class="pi pi-sparkles text-warning text-xs"></i>
              <span>{{ t('Sample.view.saved_signature_lbl') }} <strong class="font-mono text-ld">{{ profileAddon.signature || 'Hello World!' }}</strong></span>
            </span>
            <span v-if="profileAddon.note" class="inline-flex items-center gap-1">
              <i class="pi pi-comment text-secondary text-xs"></i>
              <span>{{ t('Sample.view.your_note_lbl') }} <strong>{{ profileAddon.note }}</strong></span>
            </span>
          </div>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2 self-start lg:self-center shrink-0">
        <a
          :href="SAMPLE_API.PROFILE_TAB"
          @click.prevent="navigateTo(SAMPLE_API.PROFILE_TAB)"
          class="btn-secondary text-xs gap-1.5"
        >
          <i class="pi pi-user text-xs"></i>
          <span>{{ t('Sample.view.view_in_profile_btn') }}</span>
          <i class="pi pi-arrow-right text-xs"></i>
        </a>
        <a
          v-if="currentUserId > 0 && canManageUsers"
          :href="SAMPLE_API.USERMNG_TAB(currentUserId)"
          @click.prevent="navigateTo(SAMPLE_API.USERMNG_TAB(currentUserId))"
          class="btn-outline text-xs gap-1.5"
        >
          <i class="pi pi-users text-xs"></i>
          <span>{{ t('Sample.view.view_in_usermng_btn') }}</span>
        </a>
      </div>
    </div>

    <!-- Covered Architectural Components Summary -->
    <div v-if="showDeveloperBanner" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="card p-4 space-y-1.5">
        <div class="flex items-center gap-2 text-xs font-bold text-ld">
          <i class="pi pi-database text-warning"></i>
          <span>{{ t('Sample.view.arch1_title') }}</span>
        </div>
        <p class="text-xs text-muted">{{ t('Sample.view.arch1_desc') }}</p>
      </div>

      <div class="card p-4 space-y-1.5">
        <div class="flex items-center gap-2 text-xs font-bold text-ld">
          <i class="pi pi-id-card text-secondary"></i>
          <span>{{ t('Sample.view.arch2_title') }}</span>
        </div>
        <p class="text-xs text-muted">{{ t('Sample.view.arch2_desc') }}</p>
      </div>

      <div class="card p-4 space-y-1.5">
        <div class="flex items-center gap-2 text-xs font-bold text-ld">
          <i class="pi pi-shield text-primary"></i>
          <span>{{ t('Sample.view.arch3_title') }}</span>
        </div>
        <p class="text-xs text-muted">{{ t('Sample.view.arch3_desc') }}</p>
      </div>

      <div class="card p-4 space-y-1.5">
        <div class="flex items-center gap-2 text-xs font-bold text-ld">
          <i class="pi pi-window-maximize text-success"></i>
          <span>{{ t('Sample.view.arch4_title') }}</span>
        </div>
        <p class="text-xs text-muted">{{ t('Sample.view.arch4_desc') }}</p>
      </div>
    </div>

    <!-- Sample Audit Trail / Activity History -->
    <div class="card p-5 sm:p-6 space-y-4">
      <div class="flex items-center justify-between gap-2 pb-3 border-b border-ld">
        <div class="flex items-center gap-2">
          <i class="pi pi-history text-primary text-sm"></i>
          <h3 class="text-xs font-bold uppercase tracking-wider text-ld">
            {{ t('Sample.view.audit_title') }} (<code>activity_logs</code>)
          </h3>
        </div>
        <span class="badge-neutral">
          {{ activityHistory.length }} {{ t('Sample.view.records_count_unit') }}
        </span>
      </div>

      <p v-if="activityHistory.length === 0" class="text-xs text-muted py-2">
        {{ t('Sample.view.empty_audit_msg') }}
      </p>

      <div v-else class="space-y-2.5 max-h-72 overflow-y-auto pr-1">
        <div
          v-for="log in activityHistory"
          :key="log.id"
          class="p-3 rounded-md border border-ld bg-lightgray/60 dark:bg-darkgray/50 text-xs space-y-1.5"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <span class="badge-md text-xs uppercase">
                {{ log.action || 'update' }}
              </span>
              <strong class="text-ld">{{ log.username || t('Sample.view.system_user') }}</strong>
            </div>
            <span class="text-xs font-mono text-muted">{{ log.created_at }}</span>
          </div>

          <div
            v-if="log.details && log.details.changes && Object.keys(log.details.changes).length > 0"
            class="flex flex-wrap gap-2 pt-1"
          >
            <span
              v-for="(diff, field) in log.details.changes"
              :key="field"
              class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white dark:bg-dark border border-ld text-xs"
            >
              <code class="font-bold text-ld">{{ field }}:</code>
              <span class="line-through text-error">{{ diff.old }}</span>
              <span>→</span>
              <span class="font-semibold text-successemphasis dark:text-success">{{ diff.new }}</span>
            </span>
          </div>
          <div
            v-else-if="log.details && log.details.new && Object.keys(log.details.new).length > 0"
            class="flex flex-wrap gap-2 pt-1"
          >
            <span
              v-for="(val, field) in log.details.new"
              :key="field"
              class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white dark:bg-dark border border-ld text-xs"
            >
              <code class="font-bold text-ld">{{ field }}:</code>
              <span class="font-semibold text-successemphasis dark:text-success">{{ val }}</span>
            </span>
          </div>
          <div
            v-else-if="log.details && log.details.name"
            class="flex flex-wrap gap-2 pt-1"
          >
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white dark:bg-dark border border-ld text-xs">
              <span class="line-through text-error">{{ log.details.name }}</span>
            </span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
