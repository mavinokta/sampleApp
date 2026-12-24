<script setup>
/**
 * BiblioCategoryEdit.vue (Standalone Category Edit Vue 3 View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Backend API    : `BiblioCategoryApiController` (`GET /bibliocategory/api/edit/{id}`, `POST /bibliocategory/api/update/{id}`)
 * - SSR Hydration  : `window.itemId`, `window.vueRecord`, `window.vueActivityLogs`
 * - Concurrency    : 3-way merge on background refresh + `expectedUpdatedAt` HTTP 409 conflict detection
 */
import { ref, computed, onMounted, onUnmounted } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { useI18n } from '@/composables/useI18n'
import { navigateTo } from '@/composables/usePageRouter'
import biblioHttp from '../utils/biblioHttp'
import { BIBLIO_API } from '../utils/biblioApi'
import { getBiblioByIdMap, invalidateBiblioCache } from '../utils/biblioCache'
import { useToast, auditActionLabel, auditDotClass, auditBadgeClass, formatAuditDiffValue } from '../utils/biblioHelpers'

const { t } = useI18n()
const { showToast } = useToast()

const canBookAccess = ref(window.vuePermissions?.canBookAccess ?? false)
if (window.vuePermissions !== undefined) {
  window.vuePermissions = null
}

const pathMatchId = window.location.pathname.match(/\/bibliocategory\/edit\/(\d+)/i)
const itemId = Number((pathMatchId ? pathMatchId[1] : 0) || window.itemId || 0)
window.itemId = null

// SSR Hydration + MPA Memory Cache for 0ms instant form display
const ssrRecord = window.vueRecord && typeof window.vueRecord === 'object' ? window.vueRecord : null
const ssrLogs = Array.isArray(window.vueActivityLogs) ? window.vueActivityLogs : null
if (ssrRecord !== null) {
  window.vueRecord = null
  window.vueActivityLogs = null
  if (ssrRecord.id !== undefined) {
    getBiblioByIdMap('categories')[Number(ssrRecord.id)] = { ...ssrRecord, activityLogs: ssrLogs || [] }
  }
}

const initialRecord = ssrRecord || (itemId ? getBiblioByIdMap('categories')[itemId] : null) || null
const loading = ref(initialRecord === null)
const saving = ref(false)
const record = ref({
  name: initialRecord?.name ?? '',
  description: initialRecord?.description ?? '',
  book_count: Number(initialRecord?.book_count || 0)
})

let formBase = {
  name: record.value.name,
  description: record.value.description
}
const expectedUpdatedAt = ref(initialRecord?.updated_at ? String(initialRecord.updated_at) : '')
const activityLogs = ref(ssrLogs || initialRecord?.activityLogs || [])
const errors = ref({})
const errorMsg = ref('')

const breadcrumbItems = computed(() => {
  const trail = [{ title: t('Book.home'), url: '/dashboard' }]
  if (canBookAccess.value) {
    trail.push({ title: t('Book.module_name'), url: '/bibliobook' })
  }
  trail.push({ title: t('Category.module_name'), url: '/bibliocategory' })
  trail.push({ title: record.value.name || t('Category.edit') })
  return trail
})

/**
 * Applies server category payload into reactive form state using 3-way merge.
 *
 * @param {Record<string, any>} rec
 * @param {Array<Record<string, any>>} logs
 * @param {{ force?: boolean }} [opts={}]
 * @returns {void}
 */
const applyServerRecord = (rec, logs, { force = false } = {}) => {
  const freshName = rec.name ?? ''
  const freshDesc = rec.description ?? ''
  if (force || record.value.name === formBase.name) {
    record.value.name = freshName
  }
  if (force || record.value.description === formBase.description) {
    record.value.description = freshDesc
  }
  record.value.book_count = Number(rec.book_count || 0)
  formBase = { name: freshName, description: freshDesc }
  expectedUpdatedAt.value = rec.updated_at ? String(rec.updated_at) : ''
  activityLogs.value = logs || []
}

let fetchSeq = 0

/**
 * Fetches the category record and audit history (`GET /bibliocategory/api/edit/{id}`).
 *
 * @param {{ force?: boolean }} [opts={}]
 * @returns {Promise<void>}
 */
const fetchRecord = async ({ force = false } = {}) => {
  if (!itemId) {
    loading.value = false
    return
  }
  if (ssrRecord !== null && !force) {
    loading.value = false
    return
  }
  const reqId = ++fetchSeq
  try {
    const res = await biblioHttp.get(BIBLIO_API.category.edit(itemId))
    if (reqId !== fetchSeq) {
      return
    }
    if (res.data && res.data.success && res.data.category) {
      if (res.data.permissions) {
        canBookAccess.value = res.data.permissions.canBookAccess ?? canBookAccess.value
      }
      const rec = res.data.category
      const logs = res.data.activityLogs || []
      getBiblioByIdMap('categories')[itemId] = { ...rec, activityLogs: logs }
      applyServerRecord(rec, logs, { force })
    } else if (initialRecord === null) {
      errorMsg.value = res.data?.message || t('Category.record_not_found')
    }
  } catch {
    if (reqId === fetchSeq && initialRecord === null) {
      errorMsg.value = t('Book.server_error')
    }
  } finally {
    if (reqId === fetchSeq) {
      loading.value = false
    }
  }
}

/**
 * Submits the category update form with optimistic concurrency (`expectedUpdatedAt`).
 *
 * @returns {Promise<void>}
 */
const handleSubmit = async () => {
  if (saving.value) {
    return
  }
  saving.value = true
  errors.value = {}
  errorMsg.value = ''

  const params = new URLSearchParams()
  params.append('name', record.value.name ?? '')
  params.append('description', record.value.description ?? '')
  if (expectedUpdatedAt.value) {
    params.append('expected_updated_at', expectedUpdatedAt.value)
  }

  try {
    const res = await biblioHttp.post(BIBLIO_API.category.update(itemId), params)
    if (res.data && res.data.success) {
      const msg = res.data.message || t('Category.updated_success')
      showToast('success', t('Category.toast.success.title'), msg, { persist: true })
      invalidateBiblioCache({
        categories: true,
        metaCategories: true,
        categoriesById: [itemId],
        books: true,
        booksById: true
      })
      navigateTo(BIBLIO_API.category.page)
    } else {
      errors.value = res.data?.errors || {}
      errorMsg.value = res.data?.message || t('Category.update_error')
      showToast('error', t('Category.toast.error.title'), errorMsg.value)
    }
  } catch (err) {
    const data = err.response?.data
    if (err.response?.status === 409 || data?.conflict) {
      errorMsg.value = data?.message || t('Category.conflict_error')
      showToast('error', t('Category.toast.error.title'), errorMsg.value)
      await fetchRecord({ force: true })
    } else if (data?.errors) {
      errors.value = data.errors
      errorMsg.value = data.message || t('Category.validation_error')
      showToast('error', t('Category.toast.error.title'), errorMsg.value)
    } else {
      errorMsg.value = data?.message || t('Category.update_error')
      showToast('error', t('Category.toast.error.title'), errorMsg.value)
    }
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  fetchRecord()
})

onUnmounted(() => {
  fetchSeq++
})
</script>

<template>
  <div class="py-4 space-y-6">
    <!-- Reactive Alert Banner -->
    <div v-if="errorMsg" class="alert-error">
      <i class="pi pi-exclamation-triangle text-error text-base shrink-0 mt-0.5"></i>
      <p class="font-medium text-ld">{{ errorMsg }}</p>
    </div>

    <!-- Page Header & Breadcrumb -->
    <PageBreadcrumb
      icon="pi pi-tag"
      :pageTitle="record.name ? `${t('Category.edit_title')}: ${record.name}` : t('Category.edit_title')"
      :items="breadcrumbItems"
    >
      <template #actions>
        <div class="flex flex-wrap items-center gap-2">
          <a
            v-if="canBookAccess"
            :href="`/bibliobook/categoryId/${itemId}`"
            class="btn-light-primary"
            :title="t('Category.list_books_by_category')"
          >
            <i class="pi pi-book text-xs"></i>
            <span>{{ t('Category.view_books') }}</span>
            <span class="badge-pill-primary">
              {{ Number(record.book_count || 0) }}
            </span>
          </a>
          <a href="/bibliocategory" class="btn-outline">
            <i class="pi pi-arrow-left text-xs"></i>
            <span>{{ t('Category.back') }}</span>
          </a>
        </div>
      </template>
    </PageBreadcrumb>

    <!-- Form Card -->
    <div class="card card-body">
      <div v-if="loading" class="flex flex-col items-center justify-center py-12 text-muted">
        <i class="pi pi-spin pi-spinner text-3xl text-primary mb-2"></i>
        <span class="text-sm">{{ t('Book.loading') }}</span>
      </div>
      <form v-else @submit.prevent="handleSubmit" class="space-y-6">
        <!-- Category Name -->
        <div>
          <label for="name" class="form-label">
            {{ t('Category.category_name') }} <span class="text-error">*</span>
          </label>
          <input
            id="name"
            type="text"
            maxlength="255"
            v-model="record.name"
            :placeholder="t('Category.field.name.placeholder')"
            :class="['form-control', errors.name ? 'border-error focus:border-error focus:ring-error/20' : '']"
          />
          <p v-if="errors.name" class="mt-1.5 text-xs text-error">{{ errors.name }}</p>
        </div>

        <!-- Category Description -->
        <div>
          <label for="description" class="form-label">
            {{ t('Category.category_description') }}
          </label>
          <textarea
            id="description"
            maxlength="1000"
            v-model="record.description"
            rows="4"
            :placeholder="t('Category.description_help_text')"
            :class="['form-control', errors.description ? 'border-error focus:border-error focus:ring-error/20' : '']"
          ></textarea>
          <p v-if="errors.description" class="mt-1.5 text-xs text-error">{{ errors.description }}</p>
        </div>

        <!-- Submit Buttons -->
        <div class="form-actions">
          <a href="/bibliocategory" class="btn-outline">
            {{ t('Category.cancel') }}
          </a>
          <button
            type="submit"
            :disabled="saving"
            class="btn"
          >
            <i :class="saving ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-check text-xs'"></i>
            <span>{{ t('Category.update') }}</span>
          </button>
        </div>
      </form>
    </div>

    <!-- Record-Level Audit Trail Timeline -->
    <div v-if="!loading" class="card card-body space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ld pb-3">
        <div class="flex items-center gap-2.5">
          <span class="w-8 h-8 rounded-lg bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center shrink-0">
            <i class="pi pi-history text-sm"></i>
          </span>
          <div>
            <h3 class="text-sm font-semibold text-ld">{{ t('BiblioSystem.audit.title') }}</h3>
            <p class="text-xs text-muted">{{ t('BiblioSystem.audit.subtitle') }}</p>
          </div>
        </div>
        <span class="badge-neutral">
          {{ t('BiblioSystem.audit.ops_count').replace('{0}', activityLogs.length) }}
        </span>
      </div>

      <div v-if="!activityLogs || activityLogs.length === 0" class="py-8 text-center text-xs text-muted">
        <i class="pi pi-info-circle text-lg mb-1.5 block"></i>
        {{ t('BiblioSystem.audit.empty') }}
      </div>

      <div v-else class="relative pl-5 space-y-4 before:content-[''] before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-border dark:before:bg-darkborder max-h-80 overflow-y-auto custom-scrollbar pr-2">
        <div v-for="log in activityLogs" :key="log.id" class="relative group">
          <span :class="auditDotClass(log.action)"></span>
          <div class="rounded-lg border border-ld bg-lightgray dark:bg-darkgray p-3.5 space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <span :class="auditBadgeClass(log.action)">{{ auditActionLabel(log.action, t) }}</span>
                <span class="text-xs font-medium text-ld flex items-center gap-1">
                  <i class="pi pi-user text-xs text-muted"></i>
                  {{ log.username || t('BiblioSystem.logs.system') }}
                </span>
                <span v-if="log.ip_address" class="px-2 py-0.5 rounded bg-white dark:bg-dark font-mono text-xs text-muted flex items-center gap-1">
                  <i class="pi pi-globe text-xs text-muted"></i>
                  {{ log.ip_address }}
                </span>
              </div>
              <span class="text-xs font-mono text-muted">{{ log.created_at }}</span>
            </div>
            <p v-if="log.details?.message" class="text-xs text-ld bg-white dark:bg-dark px-2.5 py-1.5 rounded-lg border border-ld">
              {{ log.details.message }}
            </p>
            <div v-if="log.details && log.details.changes" class="space-y-1.5 pt-1">
              <div
                v-for="(diff, field) in log.details.changes"
                :key="field"
                class="flex flex-wrap items-center gap-1.5 text-xs bg-white dark:bg-dark px-2.5 py-1.5 rounded-lg border border-ld"
              >
                <span class="font-semibold text-ld">{{ field }}:</span>
                <span class="line-through text-error bg-lighterror dark:bg-darkerror px-1.5 py-0.5 rounded font-mono text-xs break-all">
                  {{ formatAuditDiffValue(diff, 'old', t) }}
                </span>
                <i class="pi pi-arrow-right text-xs text-muted"></i>
                <span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1.5 py-0.5 rounded font-mono text-xs font-medium break-all">
                  {{ formatAuditDiffValue(diff, 'new', t) }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
