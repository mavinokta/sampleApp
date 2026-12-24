<script setup>
/**
 * BiblioCategoryAdd.vue (Standalone Category Create Vue 3 View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Backend API : `BiblioCategoryApiController::save()` (`POST /bibliocategory/api/save`)
 */
import { ref, computed } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { useI18n } from '@/composables/useI18n'
import { navigateTo } from '@/composables/usePageRouter'
import biblioHttp from '../utils/biblioHttp'
import { BIBLIO_API } from '../utils/biblioApi'
import { invalidateBiblioCache } from '../utils/biblioCache'
import { useToast } from '../utils/biblioHelpers'

const { t } = useI18n()
const { showToast } = useToast()

const canBookAccess = ref(window.vuePermissions?.canBookAccess ?? false)
if (window.vuePermissions !== undefined) {
  window.vuePermissions = null
}

const breadcrumbItems = computed(() => {
  const trail = [{ title: t('Book.home'), url: '/dashboard' }]
  if (canBookAccess.value) {
    trail.push({ title: t('Book.module_name'), url: '/bibliobook' })
  }
  trail.push({ title: t('Category.module_name'), url: '/bibliocategory' })
  trail.push({ title: t('Category.add_new') })
  return trail
})

const saving = ref(false)
const record = ref({
  name: '',
  description: ''
})
const errors = ref({})
const errorMsg = ref('')

/**
 * Submits the new category form (`POST /bibliocategory/api/save`).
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

  try {
    const res = await biblioHttp.post(BIBLIO_API.category.save, params)
    if (res.data && res.data.success) {
      const msg = res.data.message || t('Category.created_success')
      showToast('success', t('Category.toast.success.title'), msg, { persist: true })
      invalidateBiblioCache({
        categories: true,
        metaCategories: true,
        books: true,
        booksById: true
      })
      navigateTo(BIBLIO_API.category.page)
    } else {
      errors.value = res.data?.errors || {}
      errorMsg.value = res.data?.message || t('Category.create_error')
      showToast('error', t('Category.toast.error.title'), errorMsg.value)
    }
  } catch (err) {
    const data = err.response?.data
    if (data?.errors) {
      errors.value = data.errors
      errorMsg.value = data.message || t('Category.validation_error')
    } else {
      errorMsg.value = data?.message || t('Category.create_error')
    }
    showToast('error', t('Category.toast.error.title'), errorMsg.value)
  } finally {
    saving.value = false
  }
}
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
      icon="pi pi-plus-circle"
      :pageTitle="t('Category.add_title')"
      :items="breadcrumbItems"
    >
      <template #actions>
        <div class="flex flex-wrap items-center gap-2">
          <a href="/bibliocategory" class="btn-outline">
            <i class="pi pi-arrow-left text-xs"></i>
            <span>{{ t('Category.back') }}</span>
          </a>
        </div>
      </template>
    </PageBreadcrumb>

    <!-- Form Card -->
    <div class="card card-body">
      <form @submit.prevent="handleSubmit" class="space-y-6">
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
            :class="[
              'form-control',
              errors.name ? 'border-error focus:border-error focus:ring-error/20' : ''
            ]"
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
            :class="[
              'form-control',
              errors.description ? 'border-error focus:border-error focus:ring-error/20' : ''
            ]"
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
            <span>{{ t('Category.button.save') }}</span>
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
