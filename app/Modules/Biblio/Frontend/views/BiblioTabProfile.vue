<script setup>
/**
 * BiblioTabProfile.vue (Standalone Profile & UserMng AddTab Vue 3 View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Manages the user's digital library membership card, favorite category/author
 *   preferences, annual reading goal, and recent Biblio audit trail activity.
 * - Backend API : `POST /profile/module-tab/biblio_reader` or `POST /usermng/module-tab/{userId}/biblio_reader`
 */
import { reactive, ref, computed } from 'vue'
import { useI18n } from '@/composables/useI18n'
import biblioHttp from '../utils/biblioHttp'
import { BIBLIO_API } from '../utils/biblioApi'
import { invalidateBiblioCache } from '../utils/biblioCache'
import { compareTR } from '../utils/biblioHelpers'

const { t } = useI18n()

const props = defineProps({
  tab: { type: Object, required: true },
  user: { type: Object, default: () => ({}) },
  // Declared so Vue 3 does not bind host `:profile` prop as a fallthrough attribute on `<form>`
  profile: { type: Object, default: () => ({}) },
  scope: { type: String, default: 'profile' }
})

const emit = defineEmits(['saved', 'error'])

const initialValues = props.tab?.data?.values || props.tab?.values || {}
const categories = computed(() => [...(props.tab?.data?.categories || [])].sort((a, b) => compareTR(a.name, b.name)))
const authors = computed(() => [...(props.tab?.data?.authors || [])].sort((a, b) => compareTR(a.name, b.name)))
const recentLogs = ref(props.tab?.data?.recentLogs || [])
const stats = ref(props.tab?.data?.stats || {})
const canViewLogs = computed(() => props.tab?.data?.canViewLogs ?? false)
const canAccessBooks = computed(() => Boolean(props.tab?.data?.canAccessBooks ?? false))

/**
 * Resolves a valid string select ID only when the entity exists in the active dropdown options.
 *
 * @param {string|number|null|undefined} rawId Candidate favorite ID
 * @param {Array<{ id: string|number }>} options Active option list
 * @returns {string}
 */
const normalizeSelectId = (rawId, options) => {
  if (rawId === null || rawId === undefined || rawId === '') {
    return ''
  }
  const strId = String(rawId)
  return options.some((item) => String(item.id) === strId) ? strId : ''
}

const form = reactive({
  member_card_no: initialValues.member_card_no || '',
  favorite_category_id: normalizeSelectId(initialValues.favorite_category_id, categories.value),
  favorite_author_id: normalizeSelectId(initialValues.favorite_author_id, authors.value),
  reading_goal_annual: initialValues.reading_goal_annual || '12',
  curator_notes: initialValues.curator_notes || '',
  updated_at: initialValues.updated_at || ''
})

/**
 * Synchronizes reactive form fields from server response while normalizing select IDs to strings.
 *
 * @param {Record<string, any>} vals Returned profile values
 * @returns {void}
 */
const syncProfileFormValues = (vals) => {
  if (!vals || typeof vals !== 'object') {
    return
  }
  if (vals.member_card_no !== undefined) {
    form.member_card_no = vals.member_card_no || ''
  }
  if (vals.favorite_category_id !== undefined) {
    form.favorite_category_id = normalizeSelectId(vals.favorite_category_id, categories.value)
  }
  if (vals.favorite_author_id !== undefined) {
    form.favorite_author_id = normalizeSelectId(vals.favorite_author_id, authors.value)
  }
  if (vals.reading_goal_annual !== undefined) {
    form.reading_goal_annual = vals.reading_goal_annual || '12'
  }
  if (vals.curator_notes !== undefined) {
    form.curator_notes = vals.curator_notes || ''
  }
  if (vals.updated_at !== undefined) {
    form.updated_at = vals.updated_at || ''
  }
}

const saving = ref(false)

const selectedCategoryName = computed(() => {
  const fallback = t('BiblioAddTabs.profile_tab.not_selected')
  if (!form.favorite_category_id) {
    return fallback
  }
  const c = categories.value.find((i) => String(i.id) === String(form.favorite_category_id))
  return c ? c.name : fallback
})

const selectedAuthorName = computed(() => {
  const fallback = t('BiblioAddTabs.profile_tab.not_selected')
  if (!form.favorite_author_id) {
    return fallback
  }
  const a = authors.value.find((i) => String(i.id) === String(form.favorite_author_id))
  return a ? a.name : fallback
})

/**
 * Generates a formatted digital library membership card number (`BIB-YYYY-NNNN`).
 *
 * @returns {void}
 */
const generateCardNo = () => {
  const yr = new Date().getFullYear()
  const rnd = Math.floor(1000 + Math.random() * 9000)
  form.member_card_no = `BIB-${yr}-${rnd}`
}

/**
 * Submits the user's library membership preferences via `biblioHttp`.
 *
 * @returns {Promise<void>}
 */
const handleSubmit = async () => {
  if (saving.value) {
    return
  }
  saving.value = true
  try {
    const formData = new FormData()
    Object.entries(form).forEach(([k, v]) => {
      if (k === 'updated_at') {
        formData.append('expected_updated_at', v ?? '')
      } else {
        formData.append(k, v ?? '')
      }
    })

    const endpoint = BIBLIO_API.tabProfile(props.scope, props.user.id, props.tab.key)
    const res = await biblioHttp.post(endpoint, formData)
    const data = res.data || {}

    if (data.success) {
      if (data.values) {
        syncProfileFormValues(data.values)
      }
      if (data.data?.recentLogs) {
        recentLogs.value = data.data.recentLogs
      }
      if (data.data?.stats) {
        stats.value = data.data.stats
      }
      invalidateBiblioCache({ logs: true })
      emit('saved', {
        tabKey: props.tab.key,
        message: data.message || t('BiblioAddTabs.profile_tab.saved_msg'),
        values: data.values || { ...form }
      })
    } else {
      if ((res.status === 409 || data.conflict) && data.values) {
        syncProfileFormValues(data.values)
      }
      emit('error', data.message || t('BiblioAddTabs.profile_tab.save_failed_err'))
    }
  } catch (err) {
    const respData = err.response?.data || {}
    if ((err.response?.status === 409 || respData.conflict) && respData.values) {
      syncProfileFormValues(respData.values)
    }
    emit('error', respData.message || t('BiblioAddTabs.profile_tab.conn_error'))
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <form @submit.prevent="handleSubmit" class="space-y-6">
    <!-- Top Summary Banner: Digital Library Member Card -->
    <div class="rounded-md border border-primary/25 bg-lightprimary dark:bg-darkprimary p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
      <div class="flex items-start gap-4">
        <div class="w-12 h-12 rounded-md bg-primary text-white flex items-center justify-center shadow-sm shrink-0">
          <i class="pi pi-book text-xl"></i>
        </div>
        <div class="space-y-1">
          <div class="flex items-center gap-2 flex-wrap">
            <h3 class="text-sm font-bold text-ld">{{ t('BiblioAddTabs.profile_tab.card_title') }}</h3>
            <span class="px-2 py-0.5 rounded-md text-xs font-mono font-bold bg-white/80 dark:bg-dark/60 text-primary border border-primary/30">
              {{ form.member_card_no || t('BiblioAddTabs.profile_tab.card_unassigned') }}
            </span>
          </div>
          <p class="text-xs text-muted">
            {{ t('BiblioAddTabs.profile_tab.card_desc') }}
          </p>
          <div class="flex flex-wrap items-center gap-3 pt-1 text-xs text-link dark:text-darklink">
            <span class="inline-flex items-center gap-1">
              <i class="pi pi-tag text-primary text-xs"></i>
              <span>{{ t('BiblioAddTabs.profile_tab.fav_category_lbl') }} <strong>{{ selectedCategoryName }}</strong></span>
            </span>
            <span class="inline-flex items-center gap-1">
              <i class="pi pi-pencil text-primary text-xs"></i>
              <span>{{ t('BiblioAddTabs.profile_tab.fav_author_lbl') }} <strong>{{ selectedAuthorName }}</strong></span>
            </span>
            <span class="inline-flex items-center gap-1">
              <i class="pi pi-flag text-success text-xs"></i>
              <span>{{ t('BiblioAddTabs.profile_tab.annual_goal_lbl') }} <strong>{{ form.reading_goal_annual || 0 }} {{ t('BiblioAddTabs.profile_tab.book_unit') }}</strong></span>
            </span>
          </div>
        </div>
      </div>

      <div v-if="canAccessBooks" class="flex items-center gap-2 self-start lg:self-center shrink-0">
        <a
          href="/bibliobook"
          class="btn-outline text-xs gap-1.5"
        >
          <i class="pi pi-external-link text-xs"></i>
          <span>{{ t('BiblioAddTabs.profile_tab.catalog_btn') }} ({{ stats.totalBooks || 0 }} {{ t('BiblioAddTabs.profile_tab.work_unit') }})</span>
        </a>
      </div>
    </div>

    <!-- Main Form Card -->
    <div class="card card-body space-y-5">
      <div class="pb-3 border-b border-ld flex items-center justify-between">
        <div>
          <h4 class="text-xs font-bold uppercase tracking-wider text-ld">{{ t('BiblioAddTabs.profile_tab.prefs_title') }}</h4>
          <p class="text-xs text-muted mt-0.5">{{ t('BiblioAddTabs.profile_tab.prefs_subtitle') }}</p>
        </div>
        <span class="badge-md text-xs font-bold">
          {{ t('BiblioAddTabs.profile_tab.total_lbl') }} {{ stats.userActionCount || 0 }} {{ t('BiblioAddTabs.profile_tab.actions_unit') }}
        </span>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
        <!-- Member Card No -->
        <div>
          <div class="flex items-center justify-between mb-1.5">
            <label class="form-label mb-0">{{ t('BiblioAddTabs.profile_tab.member_card_label') }}</label>
            <button
              type="button"
              @click="generateCardNo"
              class="text-xs font-bold text-primary hover:underline cursor-pointer"
            >
              {{ t('BiblioAddTabs.profile_tab.generate_card_btn') }}
            </button>
          </div>
          <input
            v-model="form.member_card_no"
            type="text"
            maxlength="64"
            :placeholder="t('BiblioAddTabs.profile_tab.member_card_ph')"
            class="form-control font-mono"
          />
        </div>

        <!-- Annual Reading Goal -->
        <div>
          <label class="form-label text-xs">{{ t('BiblioAddTabs.profile_tab.reading_goal_label') }}</label>
          <input
            v-model="form.reading_goal_annual"
            type="number"
            min="0"
            max="1000"
            :placeholder="t('BiblioAddTabs.profile_tab.reading_goal_ph')"
            class="form-control"
          />
        </div>

        <!-- Favorite Category -->
        <div>
          <label class="form-label text-xs">{{ t('BiblioAddTabs.profile_tab.fav_cat_select_lbl') }}</label>
          <select v-model="form.favorite_category_id" class="form-select">
            <option value="">{{ t('BiblioAddTabs.profile_tab.select_category_opt') }}</option>
            <option v-for="cat in categories" :key="cat.id" :value="String(cat.id)">
              {{ cat.name }}
            </option>
          </select>
        </div>

        <!-- Favorite Author -->
        <div>
          <label class="form-label text-xs">{{ t('BiblioAddTabs.profile_tab.fav_aut_select_lbl') }}</label>
          <select v-model="form.favorite_author_id" class="form-select">
            <option value="">{{ t('BiblioAddTabs.profile_tab.select_author_opt') }}</option>
            <option v-for="aut in authors" :key="aut.id" :value="String(aut.id)">
              {{ aut.name }}
            </option>
          </select>
        </div>

        <!-- Curator / Reader Notes -->
        <div class="sm:col-span-2">
          <label class="form-label text-xs">{{ t('BiblioAddTabs.profile_tab.curator_notes_label') }}</label>
          <textarea
            v-model="form.curator_notes"
            rows="3"
            maxlength="2000"
            :placeholder="t('BiblioAddTabs.profile_tab.curator_notes_ph')"
            class="form-control"
          ></textarea>
        </div>
      </div>

      <div class="pt-3 border-t border-ld flex items-center justify-between">
        <div class="text-xs text-muted">
          <span v-if="form.updated_at">{{ t('BiblioAddTabs.profile_tab.last_updated') }} <span class="font-mono">{{ form.updated_at }}</span></span>
        </div>
        <button
          type="submit"
          :disabled="saving"
          class="btn px-5 py-2.5 text-xs font-semibold disabled:opacity-50"
        >
          <i :class="saving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i>
          <span>{{ saving ? t('BiblioAddTabs.profile_tab.saving_btn') : t('BiblioAddTabs.profile_tab.save_btn') }}</span>
        </button>
      </div>
    </div>

    <!-- Recent Biblio Audit Trail Activity Card -->
    <div class="card card-body space-y-4">
      <div class="flex items-center justify-between pb-3 border-b border-ld">
        <div class="flex items-center gap-2.5">
          <i class="pi pi-history text-info text-sm"></i>
          <h4 class="text-xs font-bold uppercase tracking-wider text-ld">{{ t('BiblioAddTabs.profile_tab.audit_title') }}</h4>
        </div>
        <a v-if="canViewLogs" href="/bibliosystem/logs" class="text-xs font-semibold text-primary hover:underline">{{ t('BiblioAddTabs.profile_tab.all_logs_link') }} &rarr;</a>
      </div>

      <div v-if="recentLogs.length > 0" class="divide-y divide-border dark:divide-darkborder text-xs">
        <div
          v-for="log in recentLogs"
          :key="log.id"
          class="py-2.5 flex items-center justify-between gap-3"
        >
          <div class="flex items-center gap-2.5">
            <span class="badge-info text-xs uppercase border border-info/20">
              {{ log.module }} / {{ log.action }}
            </span>
            <span class="font-semibold text-ld">{{ log.recordName }}</span>
          </div>
          <span class="text-xs font-mono text-muted">{{ log.createdAt }}</span>
        </div>
      </div>
      <p v-else class="text-xs text-muted italic py-2">
        {{ t('BiblioAddTabs.profile_tab.empty_logs') }}
      </p>
    </div>
  </form>
</template>
