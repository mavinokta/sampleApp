<script setup>
/**
 * BiblioBookAdd.vue (Standalone Book Create Vue 3 View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Backend API   : `BiblioBookApiController` (`GET /bibliobook/api/add-data`, `POST /bibliobook/api/save`)
 * - Quick Create  : `POST /biblioauthor/api/save`, `POST /bibliocategory/api/save`
 * - SSR Hydration : `window.vueCategories`, `window.vueAuthors`
 * - MPA Cache     : `biblioMemoryCache.metaCategories`, `biblioMemoryCache.metaAuthors`
 */
import { ref, computed, onMounted, onUnmounted } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { useI18n } from '@/composables/useI18n'
import { navigateTo } from '@/composables/usePageRouter'
import biblioHttp from '../utils/biblioHttp'
import { BIBLIO_API } from '../utils/biblioApi'
import { biblioMemoryCache, hydrateBiblioBookMeta, invalidateBiblioCache } from '../utils/biblioCache'
import {
  useToast, getImageUrl, toBool,
  createMessageTimer, revokeBlobUrl, emptyBookForm, buildBookFormData,
  loadBiblioBookMeta, submitQuickBookEntity,
  inputFieldClass, selectFieldClass, textareaFieldClass
} from '../utils/biblioHelpers'
import {
  addSingingDayRange,
  appendPendingGalleryFiles,
  removePendingGalleryItem,
  reorderPendingGalleryItem,
  promotePendingGalleryToCover,
  mergeQuickPermissions
} from '../utils/biblioViewUtils'

const { t } = useI18n()
const { showToast } = useToast()

hydrateBiblioBookMeta()

const permissions = ref({
  canCreateAuthor: window.vuePermissions?.canCreateAuthor ?? false,
  canCreateCategory: window.vuePermissions?.canCreateCategory ?? false
})
if (window.vuePermissions !== undefined) {
  window.vuePermissions = null
}

const saving = ref(false)
const book = ref(emptyBookForm())
const isActive = computed(() => toBool(book.value.is_active))
/** Toggles book active status flag. @returns {void} */
const toggleActive = () => {
  book.value = { ...book.value, is_active: !isActive.value }
}

const selectedFile = ref(null)
const imagePreview = ref(null)
const galleryInputRef = ref(null)
const galleryPreviews = ref([])
const lightboxImage = ref(null)

const singingDays = ref([])
const singingStartDate = ref('')
const singingEndDate = ref('')

const categories = ref(biblioMemoryCache.metaCategories ? [...biblioMemoryCache.metaCategories] : [])
const authors = ref(biblioMemoryCache.metaAuthors ? [...biblioMemoryCache.metaAuthors] : [])

// Unified Quick-Create Author / Category Modal State ('author' | 'category' | null)
const quickModalType = ref(null)
const quickName = ref('')
const quickDesc = ref('')
const quickError = ref('')
const quickSaving = ref(false)

const errors = ref({})
const errorMsg = ref('')
const errorTimer = createMessageTimer(errorMsg, 3000)

/** Checks whether a blob URL is still referenced by pending gallery previews. @param {string|null} url @returns {boolean} */
const isUrlUsedByGallery = (url) => galleryPreviews.value.some((item) => item.url === url)
/** Revokes the cover preview blob URL if unused by gallery. @returns {void} */
const releaseCoverPreview = () => {
  if (!isUrlUsedByGallery(imagePreview.value)) {
    revokeBlobUrl(imagePreview.value)
  }
}

/**
 * Handles primary cover image file input selection.
 *
 * @param {Event} event
 * @returns {void}
 */
const handleFileChange = (event) => {
  const file = event.target.files && event.target.files[0]
  if (file) {
    releaseCoverPreview()
    selectedFile.value = file
    imagePreview.value = URL.createObjectURL(file)
  }
}

/** Opens the hidden cover file picker. @returns {void} */
const triggerFileSelect = () => document.getElementById('bookImageInput')?.click()

/** Clears the selected cover image and preview. @returns {void} */
const removeImage = () => {
  releaseCoverPreview()
  selectedFile.value = null
  imagePreview.value = null
  const input = document.getElementById('bookImageInput')
  if (input) input.value = ''
}

/** Opens the hidden gallery multi-file picker. @returns {void} */
const triggerGallerySelect = () => galleryInputRef.value?.click()

/**
 * Appends selected files to the pending gallery preview list.
 *
 * @param {Event} event
 * @returns {void}
 */
const onGalleryFileChange = (event) => {
  galleryPreviews.value = appendPendingGalleryFiles(galleryPreviews.value, event.target.files)
  event.target.value = ''
}

/** Removes a pending gallery image by index. @param {number} idx @returns {void} */
const removePendingGallery = (idx) => {
  galleryPreviews.value = removePendingGalleryItem(galleryPreviews.value, idx, imagePreview.value)
}

/** Moves a pending gallery image left or right. @param {number} idx @param {'prev'|'next'} direction @returns {void} */
const movePendingGallery = (idx, direction) => {
  galleryPreviews.value = reorderPendingGalleryItem(galleryPreviews.value, idx, direction)
}

/**
 * Promotes a pending gallery upload to primary book cover.
 *
 * @param {number} idx
 * @returns {void}
 */
const setPendingAsCover = (idx) => {
  const promoted = promotePendingGalleryToCover(
    galleryPreviews.value,
    idx,
    selectedFile.value,
    imagePreview.value
  )
  if (!promoted) {
    return
  }
  galleryPreviews.value = promoted.gallery
  selectedFile.value = promoted.selectedFile
  imagePreview.value = promoted.imagePreview
  showToast('success', t('Book.cover_selected_title'), t('Book.cover_selected_msg'))
}

/**
 * Validates and appends a signing day date range (`DD.MM.YYYY - DD.MM.YYYY`).
 *
 * @returns {void}
 */
const addSingingDay = () => {
  const result = addSingingDayRange(singingDays.value, singingStartDate.value, singingEndDate.value, t)
  if (!result.ok) {
    errorTimer.show(result.error)
    return
  }
  singingDays.value = result.list
  singingStartDate.value = ''
  singingEndDate.value = ''
}

/** Removes a signing day range by index. @param {number} index @returns {void} */
const removeSingingDay = (index) => {
  singingDays.value = singingDays.value.filter((_, i) => i !== index)
}

/** Opens the quick-create Author or Category modal. @param {'author'|'category'} type @returns {void} */
const openQuickModal = (type) => {
  quickModalType.value = type
  quickName.value = ''
  quickDesc.value = ''
  quickError.value = ''
}
/** Closes the quick-create modal when idle. @returns {void} */
const closeQuickModal = () => {
  if (!quickSaving.value) {
    quickError.value = ''
    quickModalType.value = null
  }
}

/**
 * Submits quick-create Author or Category modal.
 *
 * @returns {Promise<void>}
 */
const saveQuickEntity = async () => {
  if (quickSaving.value) return
  quickSaving.value = true
  quickError.value = ''
  const res = await submitQuickBookEntity({
    type: quickModalType.value, name: quickName.value, desc: quickDesc.value,
    authorsRef: authors, categoriesRef: categories, bookRef: book, t, showToast
  })
  quickSaving.value = false
  if (res.ok) quickModalType.value = null
  else quickError.value = res.error
}

/**
 * Submits the new book form (`POST /bibliobook/api/save`).
 *
 * @returns {Promise<void>}
 */
const submitBookForm = async () => {
  if (saving.value) return
  saving.value = true
  errors.value = {}
  errorMsg.value = ''

  const formData = buildBookFormData({
    book: book.value, editMode: false, selectedFile: selectedFile.value,
    galleryPreviews: galleryPreviews.value, singingDays: singingDays.value
  })

  try {
    const res = await biblioHttp.post(BIBLIO_API.book.save, formData)
    if (res.data && res.data.success) {
      const msg = res.data.message || t('Book.created_success')
      const hasSkipped = Array.isArray(res.data.skippedFiles) && res.data.skippedFiles.length > 0
      showToast(hasSkipped ? 'warning' : 'success', t('Book.toast.success.title'), msg, { persist: true })
      invalidateBiblioCache({ books: true, authors: true, categories: true, authorsById: true, categoriesById: true })
      navigateTo(BIBLIO_API.book.page)
    } else {
      errors.value = res.data?.errors || {}
      errorMsg.value = res.data?.message || t('Book.create_error')
      showToast('error', t('Book.toast.error.title'), errorMsg.value)
    }
  } catch (err) {
    const data = err.response?.data
    errors.value = data?.errors || {}
    errorMsg.value = data?.message || (data?.errors ? t('Book.validation_error') : t('Book.create_error'))
    showToast('error', t('Book.toast.error.title'), errorMsg.value)
  } finally {
    saving.value = false
  }
}

/** Closes active lightbox or quick modal on Escape key. @param {KeyboardEvent} e @returns {void} */
const onKeydown = (e) => {
  if (e.key !== 'Escape') {
    return
  }
  if (lightboxImage.value) {
    lightboxImage.value = null
    return
  }
  if (quickModalType.value) {
    closeQuickModal()
  }
}

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  loadBiblioBookMeta(categories, authors, (perms) => {
    permissions.value = mergeQuickPermissions(perms, permissions.value)
  })
})

onUnmounted(() => {
  window.removeEventListener('keydown', onKeydown)
  errorTimer.clear()
  revokeBlobUrl(imagePreview.value)
  galleryPreviews.value.forEach((item) => revokeBlobUrl(item.url))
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
    <PageBreadcrumb icon="pi pi-plus-circle" :pageTitle="t('Book.add_title')" :items="[{ title: t('Book.home'), url: '/dashboard' }, { title: t('Book.module_name'), url: '/bibliobook' }, { title: t('Book.add_title') }]">
      <template #actions>
        <a href="/bibliobook" class="btn-outline"><i class="pi pi-arrow-left text-xs"></i><span>{{ t('Book.back') }}</span></a>
      </template>
    </PageBreadcrumb>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- Left side: Image upload, Gallery & Status Card -->
      <div class="lg:col-span-1 space-y-6">
        <div class="card card-body text-center space-y-4">
          <label class="form-label block">{{ t('Book.book_image') }}</label>
          <input type="file" id="bookImageInput" class="hidden" accept="image/*" @change="handleFileChange" />

          <div @click="triggerFileSelect" class="relative w-full aspect-3/4 bg-lightgray dark:bg-darkgray/50 border-2 border-dashed border-ld rounded-lg flex flex-col items-center justify-center cursor-pointer overflow-hidden group hover:border-primary transition-colors">
            <div v-if="imagePreview" class="w-full h-full">
              <img :src="getImageUrl(imagePreview)" :alt="book.name || t('Book.book_image')" loading="lazy" decoding="async" class="w-full h-full object-cover" />
              <button type="button" @click.stop="lightboxImage = getImageUrl(imagePreview)" class="absolute top-2.5 right-2.5 z-10 w-8 h-8 rounded-lg bg-white/90 text-dark hover:bg-primary hover:text-white flex items-center justify-center shadow-xs transition cursor-pointer" :title="t('Book.zoom_image')"><i class="pi pi-search-plus text-xs"></i></button>
              <div class="absolute inset-0 flex items-end justify-center pb-3 bg-linear-to-t from-dark/70 to-transparent text-white text-xs font-medium transition-opacity opacity-100 sm:items-center sm:pb-0 sm:bg-none sm:bg-dark/60 sm:opacity-0 sm:group-hover:opacity-100">{{ t('Book.click_to_change_image') }}</div>
            </div>
            <div v-else class="text-muted p-4 flex flex-col items-center gap-2">
              <i class="pi pi-image text-3xl"></i>
              <p class="text-xs font-medium">{{ t('Book.click_to_select_image') }}</p>
              <p class="text-xs text-muted">{{ t('Book.image_formats_hint') }}</p>
            </div>
          </div>

          <div v-if="imagePreview" class="pt-2">
            <button type="button" @click="removeImage" class="text-xs text-error hover:text-erroremphasis font-medium inline-flex items-center gap-1 cursor-pointer">
              <i class="pi pi-trash text-xs"></i><span>{{ t('Book.remove_image') }}</span>
            </button>
          </div>
          <p v-if="errors.image" class="text-error font-medium block text-xs">{{ errors.image }}</p>
        </div>

        <!-- Multi-Image Gallery Card -->
        <div class="card card-body space-y-4">
          <div class="flex items-center justify-between">
            <div>
              <label class="text-sm font-medium text-ld block">{{ t('Book.gallery_title') }}</label>
              <span class="text-xs text-muted">{{ t('Book.gallery_subtitle_add') }}</span>
            </div>
            <button type="button" @click="triggerGallerySelect" class="btn-light-primary px-3 py-1.5 text-xs">
              <i class="pi pi-plus text-xs"></i><span>{{ t('Book.gallery_add_multi') }}</span>
            </button>
          </div>

          <input ref="galleryInputRef" type="file" class="hidden" accept="image/*" multiple @change="onGalleryFileChange" />

          <div v-if="galleryPreviews.length === 0" @click="triggerGallerySelect" class="py-6 px-4 border border-dashed border-ld rounded-lg text-center cursor-pointer hover:border-primary transition-colors">
            <i class="pi pi-images text-xl text-muted mb-1.5 block"></i>
            <p class="text-xs text-muted">{{ t('Book.gallery_empty_click') }}</p>
          </div>

          <div v-else class="grid grid-cols-3 gap-2.5">
            <div v-for="(gImg, gIdx) in galleryPreviews" :key="gImg.uid || gIdx" class="relative group aspect-square rounded-lg overflow-hidden border border-ld bg-lightgray dark:bg-darkgray">
              <img :src="gImg.url" :alt="gImg.name || t('Book.gallery_title')" decoding="async" class="w-full h-full object-cover cursor-pointer" @click="lightboxImage = gImg.url" />
              <div class="absolute inset-0 bg-dark/50 sm:bg-dark/70 opacity-100 sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100 transition-opacity flex flex-col items-center justify-center gap-1.5 p-1">
                <div class="flex items-center justify-center gap-1">
                  <button type="button" @click="lightboxImage = gImg.url" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/30 text-white flex items-center justify-center cursor-pointer" :title="t('Book.gallery_zoom')"><i class="pi pi-search-plus text-xs"></i></button>
                  <button type="button" @click="setPendingAsCover(gIdx)" class="w-6 h-6 rounded-md text-white flex items-center justify-center cursor-pointer bg-warning hover:bg-warningemphasis shadow-xs" :title="t('Book.gallery_set_cover')"><i class="pi pi-star-fill text-xs"></i></button>
                  <button type="button" @click="removePendingGallery(gIdx)" class="w-6 h-6 rounded-md text-white flex items-center justify-center cursor-pointer bg-error hover:bg-erroremphasis shadow-xs" :title="t('Book.remove_image')"><i class="pi pi-trash text-xs"></i></button>
                </div>
                <div v-if="galleryPreviews.length > 1" class="flex items-center justify-center gap-1">
                  <button type="button" :disabled="gIdx === 0" @click="movePendingGallery(gIdx, 'prev')" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/35 disabled:opacity-30 disabled:cursor-not-allowed text-white flex items-center justify-center cursor-pointer" :title="t('Book.gallery_move_left')"><i class="pi pi-chevron-left text-xs"></i></button>
                  <button type="button" :disabled="gIdx === galleryPreviews.length - 1" @click="movePendingGallery(gIdx, 'next')" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/35 disabled:opacity-30 disabled:cursor-not-allowed text-white flex items-center justify-center cursor-pointer" :title="t('Book.gallery_move_right')"><i class="pi pi-chevron-right text-xs"></i></button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Status Card -->
        <div class="card card-body">
          <div class="flex items-center justify-between cursor-pointer" @click="toggleActive">
            <div class="flex-1 pr-3">
              <span class="text-sm font-medium text-ld block">{{ t('Book.book_active') }}</span>
              <span class="text-xs font-semibold transition-colors" :class="isActive ? 'text-success' : 'text-muted'">{{ isActive ? t('Book.field.active') : t('Book.field.inactive') }}</span>
            </div>
            <button type="button" role="switch" :aria-checked="isActive ? 'true' : 'false'" :aria-label="t('Book.book_active')" class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full p-0.5 transition-colors duration-200 ease-in-out focus:outline-hidden" :class="isActive ? 'bg-primary' : 'bg-border dark:bg-darkborder'">
              <span class="pointer-events-none inline-block h-5 w-5 rounded-full bg-white shadow-sm ring-0 transition-all duration-200 ease-in-out" :class="isActive ? 'ml-5' : 'ml-0'" />
            </button>
          </div>
        </div>
      </div>

      <!-- Right side: Form Fields -->
      <div class="lg:col-span-2 space-y-6">
        <div class="card">
          <div class="px-6 py-5 border-b border-ld">
            <h3 class="card-title">{{ t('Book.add_title') }}</h3>
          </div>
          <div class="card-body">
            <form @submit.prevent="submitBookForm" class="space-y-6">
              <div>
                <label for="name" class="form-label">{{ t('Book.book_name') }} <span class="text-error">*</span></label>
                <input id="name" type="text" maxlength="255" v-model="book.name" :placeholder="t('Book.book_name')" :class="inputFieldClass(errors.name)" />
                <p v-if="errors.name" class="mt-1.5 text-xs text-error">{{ errors.name }}</p>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                  <div class="mb-2 flex items-center justify-between">
                    <label for="author_id" class="block text-sm font-semibold text-ld">{{ t('Book.book_author_id') }} <span class="text-error">*</span></label>
                    <button v-if="permissions.canCreateAuthor" type="button" @click="openQuickModal('author')" class="text-xs font-medium text-primary hover:text-primaryemphasis flex items-center gap-1 cursor-pointer"><i class="pi pi-plus text-xs"></i> {{ t('Book.quick_add_author') }}</button>
                  </div>
                  <div class="relative z-20 bg-transparent">
                    <select id="author_id" v-model="book.author_id" :class="selectFieldClass(errors.author_id, book.author_id)">
                      <option :value="null" disabled>{{ t('Book.field.author.select') }}</option>
                      <option v-for="a in authors" :key="a.id" :value="a.id" class="text-ld dark:bg-dark">{{ a.name }}</option>
                    </select>
                    <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted"><i class="pi pi-chevron-down text-xs"></i></span>
                  </div>
                  <p v-if="errors.author_id" class="mt-1.5 text-xs text-error">{{ errors.author_id }}</p>
                </div>

                <div>
                  <div class="mb-2 flex items-center justify-between">
                    <label for="category_id" class="block text-sm font-semibold text-ld">{{ t('Book.book_category_id') }} <span class="text-error">*</span></label>
                    <button v-if="permissions.canCreateCategory" type="button" @click="openQuickModal('category')" class="text-xs font-medium text-primary hover:text-primaryemphasis flex items-center gap-1 cursor-pointer"><i class="pi pi-plus text-xs"></i> {{ t('Book.quick_add_category') }}</button>
                  </div>
                  <div class="relative z-20 bg-transparent">
                    <select id="category_id" v-model="book.category_id" :class="selectFieldClass(errors.category_id, book.category_id)">
                      <option :value="null" disabled>{{ t('Book.field.category.select') }}</option>
                      <option v-for="c in categories" :key="c.id" :value="c.id" class="text-ld dark:bg-dark">{{ c.name }}</option>
                    </select>
                    <span class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted"><i class="pi pi-chevron-down text-xs"></i></span>
                  </div>
                  <p v-if="errors.category_id" class="mt-1.5 text-xs text-error">{{ errors.category_id }}</p>
                </div>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                  <label for="isbn" class="form-label">{{ t('Book.book_isbn') }}</label>
                  <input id="isbn" type="text" maxlength="20" v-model="book.isbn" :placeholder="t('Book.book_isbn')" :class="inputFieldClass(errors.isbn)" />
                  <p v-if="errors.isbn" class="mt-1.5 text-xs text-error">{{ errors.isbn }}</p>
                </div>
                <div>
                  <label for="publish_date" class="form-label">{{ t('Book.book_publish_date') }}</label>
                  <input id="publish_date" type="date" v-model="book.publish_date" @click="(e) => e.target.showPicker && e.target.showPicker()" :class="[inputFieldClass(errors.publish_date), 'cursor-pointer']" />
                  <p v-if="errors.publish_date" class="mt-1.5 text-xs text-error">{{ errors.publish_date }}</p>
                </div>
                <div>
                  <label for="editor" class="form-label">{{ t('Book.book_editor') }}</label>
                  <input id="editor" type="text" maxlength="255" v-model="book.editor" :placeholder="t('Book.book_editor')" :class="inputFieldClass(errors.editor)" />
                  <p v-if="errors.editor" class="mt-1.5 text-xs text-error">{{ errors.editor }}</p>
                </div>
              </div>

              <div>
                <label for="description" class="form-label">{{ t('Book.book_description') }}</label>
                <textarea id="description" maxlength="5000" v-model="book.description" rows="4" :placeholder="t('Book.description_help_text')" :class="textareaFieldClass(errors.description)"></textarea>
                <p v-if="errors.description" class="mt-1.5 text-xs text-error">{{ errors.description }}</p>
              </div>

              <!-- Singing Days Section -->
              <div class="border-t border-ld pt-6 space-y-3">
                <label class="form-label block">{{ t('Book.singing_days') }}</label>
                <div class="grid grid-cols-1 sm:grid-cols-5 gap-2.5 items-center">
                  <div class="sm:col-span-2 relative"><input type="date" v-model="singingStartDate" @click="(e) => e.target.showPicker && e.target.showPicker()" class="form-control h-10 text-xs font-medium cursor-pointer" /></div>
                  <div class="sm:col-span-2 relative"><input type="date" v-model="singingEndDate" @click="(e) => e.target.showPicker && e.target.showPicker()" class="form-control h-10 text-xs font-medium cursor-pointer" /></div>
                  <div class="sm:col-span-1">
                    <button type="button" @click="addSingingDay" class="btn-outline h-10 text-xs font-medium w-full cursor-pointer">
                      <i class="pi pi-plus text-xs"></i><span>{{ t('Book.add') }}</span>
                    </button>
                  </div>
                </div>

                <div v-if="singingDays.length > 0" class="mt-4 space-y-2">
                  <div v-for="(day, index) in singingDays" :key="day" class="flex items-center justify-between bg-lightgray dark:bg-darkgray/60 border border-ld px-3.5 py-2.5 rounded-lg text-xs">
                    <div class="flex items-center gap-2"><i class="pi pi-calendar text-primary text-xs"></i><span class="font-mono text-ld">{{ day }}</span></div>
                    <button type="button" @click="removeSingingDay(index)" class="text-error hover:text-erroremphasis p-1 cursor-pointer"><i class="pi pi-trash text-xs"></i></button>
                  </div>
                </div>
                <div v-else class="text-xs text-muted mt-2">{{ t('Book.no_singing_days') }}</div>
              </div>

              <div class="form-actions">
                <a href="/bibliobook" class="btn-outline">{{ t('Book.cancel') }}</a>
                <button type="submit" :disabled="saving" class="btn">
                  <i :class="saving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('Book.save') }}</span>
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>

    <!-- Unified Quick-Create Author / Category Modal -->
    <div v-if="quickModalType" class="modal-backdrop" @click.self="closeQuickModal">
      <div class="modal-card max-w-md p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-ld pb-3">
          <h3 class="text-sm font-bold text-ld flex items-center gap-2">
            <i :class="quickModalType === 'author' ? 'pi pi-user-plus text-primary' : 'pi pi-tag text-primary'"></i>
            {{ quickModalType === 'author' ? t('Book.quick_add_author_title') : t('Book.quick_add_category_title') }}
          </h3>
          <button type="button" @click="closeQuickModal" class="text-muted hover:text-ld cursor-pointer"><i class="pi pi-times text-xs"></i></button>
        </div>
        <div class="space-y-3">
          <div>
            <label class="form-label">{{ quickModalType === 'author' ? t('Author.author_name') : t('Category.category_name') }} *</label>
            <input type="text" maxlength="255" v-model="quickName" @keyup.enter="saveQuickEntity" :placeholder="quickModalType === 'author' ? t('Author.field.name.placeholder') : t('Category.field.name.placeholder')" :class="inputFieldClass(quickError)" />
          </div>
          <div>
            <label class="form-label">{{ quickModalType === 'author' ? t('Author.author_biography') : t('Category.category_description') }}</label>
            <textarea v-model="quickDesc" maxlength="1000" rows="3" :placeholder="quickModalType === 'author' ? t('Author.field.biography.placeholder') : t('Category.field.description.placeholder')" :class="textareaFieldClass(false)"></textarea>
          </div>
          <p v-if="quickError" class="text-error text-xs block">{{ quickError }}</p>
        </div>
        <div class="form-actions">
          <button type="button" @click="closeQuickModal" class="btn-outline">{{ t('Book.cancel') }}</button>
          <button type="button" :disabled="quickSaving" @click="saveQuickEntity" class="btn">
            <i :class="quickSaving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('Book.save_and_select') }}</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Fullscreen Image Lightbox Modal -->
    <div v-if="lightboxImage" class="modal-backdrop z-9999 bg-dark/80 backdrop-blur-md" @click.self="lightboxImage = null">
      <div class="relative max-w-3xl w-full flex flex-col items-center">
        <button type="button" @click="lightboxImage = null" class="absolute -top-10 right-0 w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer"><i class="pi pi-times text-sm"></i></button>
        <img :src="lightboxImage" :alt="book.name || t('Book.book_image')" class="max-h-[80vh] w-auto rounded-xl shadow-xl border border-white/10 object-contain" />
      </div>
    </div>
  </div>
</template>
