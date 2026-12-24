<script setup>
/**
 * BiblioAuthorEdit.vue (Standalone Author Edit Vue 3 View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Backend API    : `BiblioAuthorApiController` (`GET /biblioauthor/api/edit/{id}`, `POST /biblioauthor/api/update/{id}`)
 * - SSR Hydration  : `window.itemId`, `window.vueRecord`, `window.vueActivityLogs`
 * - Concurrency    : 3-way merge on background refresh + `expectedUpdatedAt` HTTP 409 conflict detection
 */
import { ref, computed, onMounted, onUnmounted } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { useI18n } from '@/composables/useI18n'
import { navigateTo } from '@/composables/usePageRouter'
import { auditBadgeClass, auditDotColor } from '@/utils/formatters'
import biblioHttp from '../utils/biblioHttp'
import { BIBLIO_API } from '../utils/biblioApi'
import { getBiblioByIdMap, invalidateBiblioCache } from '../utils/biblioCache'
import { useToast, auditActionLabel, formatAuditDiffValue } from '../utils/biblioHelpers'

const { t } = useI18n()
const { showToast } = useToast()

const canBookAccess = ref(window.vuePermissions?.canBookAccess ?? false)
if (window.vuePermissions !== undefined) {
  window.vuePermissions = null
}

const pathMatchId = window.location.pathname.match(/\/biblioauthor\/edit\/(\d+)/i)
const itemId = Number((pathMatchId ? pathMatchId[1] : 0) || window.itemId || 0)
window.itemId = null

// SSR Hydration + MPA Memory Cache for 0ms instant form display
const ssrRecord = window.vueRecord && typeof window.vueRecord === 'object' ? window.vueRecord : null
const ssrLogs = Array.isArray(window.vueActivityLogs) ? window.vueActivityLogs : null
if (ssrRecord !== null) {
  window.vueRecord = null
  window.vueActivityLogs = null
  if (ssrRecord.id !== undefined) {
    getBiblioByIdMap('authors')[Number(ssrRecord.id)] = { ...ssrRecord, activityLogs: ssrLogs || [] }
  }
}

const initialRecord = ssrRecord || (itemId ? getBiblioByIdMap('authors')[itemId] : null) || null
const loading = ref(initialRecord === null)
const saving = ref(false)
const record = ref({
  name: initialRecord?.name ?? '',
  biography: initialRecord?.biography ?? '',
  book_count: Number(initialRecord?.book_count || 0)
})

let formBase = {
  name: record.value.name,
  biography: record.value.biography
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
  trail.push({ title: t('Author.module_name'), url: '/biblioauthor' })
  trail.push({ title: record.value.name || t('Author.edit') })
  return trail
})

/**
 * Applies server author payload into reactive form state using 3-way merge.
 *
 * @param {Record<string, any>} rec
 * @param {Array<Record<string, any>>} logs
 * @param {{ force?: boolean }} [opts={}]
 * @returns {void}
 */
const applyServerRecord = (rec, logs, { force = false } = {}) => {
  const freshName = rec.name ?? ''
  const freshBio = rec.biography ?? ''
  if (force || record.value.name === formBase.name) {
    record.value.name = freshName
  }
  if (force || record.value.biography === formBase.biography) {
    record.value.biography = freshBio
  }
  record.value.book_count = Number(rec.book_count || 0)
  formBase = { name: freshName, biography: freshBio }
  expectedUpdatedAt.value = rec.updated_at ? String(rec.updated_at) : ''
  activityLogs.value = logs || []
}

let fetchSeq = 0

/**
 * Fetches the author record and audit history (`GET /biblioauthor/api/edit/{id}`).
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
    const res = await biblioHttp.get(BIBLIO_API.author.edit(itemId))
    if (reqId !== fetchSeq) {
      return
    }
    if (res.data && res.data.success && res.data.author) {
      if (res.data.permissions) {
        canBookAccess.value = res.data.permissions.canBookAccess ?? canBookAccess.value
      }
      const rec = res.data.author
      const logs = res.data.activityLogs || []
      getBiblioByIdMap('authors')[itemId] = { ...rec, activityLogs: logs }
      applyServerRecord(rec, logs, { force })
    } else if (initialRecord === null) {
      errorMsg.value = res.data?.message || t('Author.record_not_found')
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
 * Submits the author update form with optimistic concurrency (`expectedUpdatedAt`).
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
  params.append('biography', record.value.biography ?? '')
  if (expectedUpdatedAt.value) {
    params.append('expected_updated_at', expectedUpdatedAt.value)
  }

  try {
    const res = await biblioHttp.post(BIBLIO_API.author.update(itemId), params)
    if (res.data && res.data.success) {
      const msg = res.data.message || t('Author.updated_success')
      showToast('success', t('Author.toast.success.title'), msg, { persist: true })
      invalidateBiblioCache({
        authors: true,
        metaAuthors: true,
        authorsById: [itemId],
        books: true,
        booksById: true
      })
      navigateTo(BIBLIO_API.author.page)
    } else {
      errors.value = res.data?.errors || {}
      errorMsg.value = res.data?.message || t('Author.update_error')
      showToast('error', t('Author.toast.error.title'), errorMsg.value)
    }
  } catch (err) {
    const data = err.response?.data
    if (err.response?.status === 409 || data?.conflict) {
      errorMsg.value = data?.message || t('Author.conflict_error')
      showToast('error', t('Author.toast.error.title'), errorMsg.value)
      await fetchRecord({ force: true })
    } else if (data?.errors) {
      errors.value = data.errors
      errorMsg.value = data.message || t('Author.validation_error')
      showToast('error', t('Author.toast.error.title'), errorMsg.value)
    } else {
      errorMsg.value = data?.message || t('Author.update_error')
      showToast('error', t('Author.toast.error.title'), errorMsg.value)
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
      icon="pi pi-user-edit"
      :pageTitle="record.name ? `${t('Author.edit_title')}: ${record.name}` : t('Author.edit_title')"
      :items="breadcrumbItems"
    >
      <template #actions>
        <div class="flex flex-wrap items-center gap-2">
          <a
            v-if="canBookAccess"
            :href="`/bibliobook/authorId/${itemId}`"
            class="btn-light-primary"
            :title="t('Author.list_books_by_author')"
          >
            <i class="pi pi-book text-xs"></i>
            <span>{{ t('Author.view_books') }}</span>
            <span class="badge-pill-primary">
              {{ Number(record.book_count || 0) }}
            </span>
          </a>
          <a href="/biblioauthor" class="btn-outline">
            <i class="pi pi-arrow-left text-xs"></i>
            <span>{{ t('Author.back') }}</span>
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
        <!-- Author Name -->
        <div>
          <label for="name" class="form-label">
            {{ t('Author.author_name') }} <span class="text-error">*</span>
          </label>
          <input
            id="name"
            type="text"
            maxlength="255"
            v-model="record.name"
            :placeholder="t('Author.field.name.placeholder')"
            :class="['form-control', errors.name ? 'border-error' : '']"
          />
          <p v-if="errors.name" class="form-error">{{ errors.name }}</p>
        </div>

        <!-- Author Biography -->
        <div>
          <label for="biography" class="form-label">
            {{ t('Author.author_biography') }}
          </label>
          <textarea
            id="biography"
            maxlength="1000"
            v-model="record.biography"
            rows="8"
            :placeholder="t('Author.biography_help_text')"
            :class="['form-control', errors.biography ? 'border-error' : '']"
          ></textarea>
          <p v-if="errors.biography" class="form-error">{{ errors.biography }}</p>
        </div>

        <!-- Submit Buttons -->
        <div class="form-actions">
          <a href="/biblioauthor" class="btn-outline">
            {{ t('Author.cancel') }}
          </a>
          <button
            type="submit"
            :disabled="saving"
            class="btn"
          >
            <i :class="saving ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-check text-xs'"></i>
            <span>{{ t('Author.update') }}</span>
          </button>
        </div>
      </form>
    </div>

    <!-- Record-Level Audit Trail Timeline -->
    <div v-if="!loading" class="card card-body space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ld pb-3">
        <div class="flex items-center gap-2.5">
          <span class="section-icon-box">
            <i class="pi pi-history text-sm"></i>
          </span>
          <div>
            <h3 class="text-sm font-semibold text-ld">{{ t('BiblioSystem.audit.title') }}</h3>
            <p class="card-subtitle">{{ t('BiblioSystem.audit.subtitle') }}</p>
          </div>
        </div>
        <span class="badge-neutral">
          {{ t('BiblioSystem.audit.ops_count').replace('{0}', activityLogs.length) }}
        </span>
      </div>

      <div v-if="!activityLogs || activityLogs.length === 0" class="empty-state">
        <i class="pi pi-info-circle text-lg block"></i>
        <p>{{ t('BiblioSystem.audit.empty') }}</p>
      </div>

      <div v-else class="timeline-list custom-scrollbar">
        <div v-for="log in activityLogs" :key="log.id" class="timeline-card">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <span :class="['w-2.5 h-2.5 rounded-full shrink-0', auditDotColor(log.action)]"></span>
              <span :class="auditBadgeClass(log.action)">{{ auditActionLabel(log.action, t) }}</span>
              <span class="text-xs font-medium text-ld flex items-center gap-1">
                <i class="pi pi-user text-xs text-muted"></i>
                {{ log.username || t('BiblioSystem.logs.system') }}
              </span>
              <span v-if="log.ip_address" class="badge-neutral font-mono">
                <i class="pi pi-globe text-xs text-muted"></i>
                {{ log.ip_address }}
              </span>
            </div>
            <span class="text-xs font-mono text-muted">{{ log.created_at }}</span>
          </div>
          <p v-if="log.details?.message" class="diff-row text-ld">
            {{ log.details.message }}
          </p>
          <div v-if="log.details && log.details.changes" class="space-y-1.5 pt-1">
            <div
              v-for="(diff, field) in log.details.changes"
              :key="field"
              class="diff-row"
            >
              <span class="font-semibold text-ld">{{ field }}:</span>
              <span class="badge-error line-through font-mono break-all">
                {{ formatAuditDiffValue(diff, 'old', t) }}
              </span>
              <i class="pi pi-arrow-right text-xs text-muted"></i>
              <span class="badge-success font-mono break-all">
                {{ formatAuditDiffValue(diff, 'new', t) }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
