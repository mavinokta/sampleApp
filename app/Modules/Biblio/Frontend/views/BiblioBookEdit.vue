<script setup>
/**
 * BiblioBookEdit.vue (Standalone Book Edit Vue 3 View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Backend API   : `BiblioBookApiController` (`edit`, `update`, `gallery/reorder`, `gallery/delete`, `gallery/set-cover`)
 * - SSR Hydration : `window.itemId`, `window.vueBook`, `window.vueCategories`, `window.vueAuthors`
 * - Concurrency   : 3-way merge on background refresh + `expected_updated_at` HTTP 409 conflict detection
 */
import { ref, computed, onMounted, onUnmounted } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { useI18n } from '@/composables/useI18n'
import biblioHttp from '../utils/biblioHttp'
import { BIBLIO_API } from '../utils/biblioApi'
import { biblioMemoryCache, getBiblioByIdMap } from '../utils/biblioCache'
import {
  useToast, getImageUrl, toBool, createMessageTimer, revokeBlobUrl,
  loadBiblioBookMeta, submitQuickBookEntity,
  auditActionLabel, auditDotClass, auditBadgeClass,
  inputFieldClass, selectFieldClass, textareaFieldClass
} from '../utils/biblioHelpers'
import {
  addSingingDayRange, appendPendingGalleryFiles, applyServerBookToEditState,
  executeSavedGalleryMutation, formatAuditDiffValue, mergeQuickPermissions,
  promotePendingGalleryToCover, removePendingGalleryItem, reorderPendingGalleryItem,
  resolveBookEditBootstrap, submitBookEditForm
} from '../utils/biblioViewUtils'

const { t } = useI18n()
const { showToast } = useToast()

const permissions = ref({
  canCreateAuthor: window.vuePermissions?.canCreateAuthor ?? false,
  canCreateCategory: window.vuePermissions?.canCreateCategory ?? false
})
if (window.vuePermissions !== undefined) {
  window.vuePermissions = null
}

const pathMatchId = window.location.pathname.match(/\/bibliobook\/edit\/(\d+)/i)
const itemId = Number((pathMatchId ? pathMatchId[1] : 0) || window.itemId || 0)
window.itemId = null
const boot = resolveBookEditBootstrap(itemId)
const initialBook = boot.initialBook
const serverSynced = ref(boot.serverSynced)
const loading = ref(initialBook === null)
const saving = ref(false)
const book = ref(boot.bookForm)
let formBase = boot.formBase
const expectedUpdatedAt = ref(boot.expectedUpdatedAt)
const isActive = computed(() => toBool(book.value.is_active))
/** Toggles book active state. @returns {void} */
const toggleActive = () => {
  book.value = { ...book.value, is_active: !isActive.value }
}

const selectedFile = ref(null)
const imagePreview = ref(boot.imagePreview)
const imageRemoved = ref(false)
const existingGallery = ref(boot.existingGallery)
const galleryInputRef = ref(null)
const galleryPreviews = ref([])
const lightboxImage = ref(null)

const initialHasDays = boot.initialHasDays
const singingDays = ref(boot.singingDays)
let singingDaysBase = boot.singingDaysBase
const singingStartDate = ref('')
const singingEndDate = ref('')
const activityLogs = ref(boot.activityLogs)

const categories = ref(biblioMemoryCache.metaCategories ? [...biblioMemoryCache.metaCategories] : [])
const authors = ref(biblioMemoryCache.metaAuthors ? [...biblioMemoryCache.metaAuthors] : [])

// Unified Quick-Create Author / Category Modal State ('author' | 'category' | null)
const quickModalType = ref(null)
const quickName = ref('')
const quickDesc = ref('')
const quickError = ref('')
const quickSaving = ref(false)

const errors = ref({})
const galleryBusy = ref(false)
const errorMsg = ref('')
const errorTimer = createMessageTimer(errorMsg, 3000)

/** Checks if blob URL is used by gallery. @param {string|null} url @returns {boolean} */
const isUrlUsedByGallery = (url) => galleryPreviews.value.some((item) => item.url === url)
/** Releases cover preview blob URL when unused. @returns {void} */
const releaseCoverPreview = () => {
  if (!isUrlUsedByGallery(imagePreview.value)) {
    revokeBlobUrl(imagePreview.value)
  }
}

/** Selects a new cover image file. @param {Event} event @returns {void} */
const handleFileChange = (event) => {
  const file = event.target.files && event.target.files[0]
  if (file) {
    releaseCoverPreview()
    selectedFile.value = file
    imageRemoved.value = false
    imagePreview.value = URL.createObjectURL(file)
  }
}

/** Opens cover image file dialog. @returns {void} */
const triggerFileSelect = () => document.getElementById('bookImageInput')?.click()

/** Marks cover image as removed. @returns {void} */
const removeImage = () => {
  releaseCoverPreview()
  selectedFile.value = null
  imagePreview.value = null
  imageRemoved.value = true
  const input = document.getElementById('bookImageInput')
  if (input) input.value = ''
}

/** Opens gallery multi-file dialog. @returns {void} */
const triggerGallerySelect = () => galleryInputRef.value?.click()

/** Appends selected files to pending gallery. @param {Event} event @returns {void} */
const onGalleryFileChange = (event) => {
  galleryPreviews.value = appendPendingGalleryFiles(galleryPreviews.value, event.target.files)
  event.target.value = ''
}

/** Removes a pending gallery upload. @param {number} idx @returns {void} */
const removePendingGallery = (idx) => {
  galleryPreviews.value = removePendingGalleryItem(galleryPreviews.value, idx, imagePreview.value)
}

/** Reorders a pending gallery upload. @param {number} idx @param {'prev'|'next'} direction @returns {void} */
const movePendingGallery = (idx, direction) => {
  galleryPreviews.value = reorderPendingGalleryItem(galleryPreviews.value, idx, direction)
}

/** Promotes a pending gallery upload to cover. @param {number} idx @returns {void} */
const setPendingAsCover = (idx) => {
  const promoted = promotePendingGalleryToCover(galleryPreviews.value, idx, selectedFile.value, imagePreview.value)
  if (!promoted) {
    return
  }
  galleryPreviews.value = promoted.gallery
  selectedFile.value = promoted.selectedFile
  imagePreview.value = promoted.imagePreview
  imageRemoved.value = false
  showToast('success', t('Book.cover_selected_title'), t('Book.cover_selected_msg'))
}

/** Validates and adds a signing day range. @returns {void} */
const addSingingDay = () => {
  const res = addSingingDayRange(singingDays.value, singingStartDate.value, singingEndDate.value, t)
  if (!res.ok) {
    errorTimer.show(res.error)
    return
  }
  singingDays.value = res.list
  singingStartDate.value = ''
  singingEndDate.value = ''
}

/** Removes a signing day range by index. @param {number} index @returns {void} */
const removeSingingDay = (index) => {
  singingDays.value = singingDays.value.filter((_, i) => i !== index)
}

/** Merges server book payload into local edit state. @param {Record<string, any>} b @param {{ force?: boolean }} [opts={}] @returns {void} */
const applyServerBook = (b, { force = false } = {}) => {
  const updated = applyServerBookToEditState(b, {
    book, formBase, expectedUpdatedAt, selectedFile, imageRemoved, imagePreview,
    galleryPreviews, existingGallery, singingDays, singingDaysBase, initialHasDays,
    activityLogs, serverSynced, releaseCoverPreview
  }, force)
  formBase = updated.formBase
  singingDaysBase = updated.singingDaysBase
}

let detailsRequestId = 0

/** Fetches book details and dropdown metadata. @param {{ force?: boolean }} [opts={}] @returns {Promise<void>} */
const fetchBookDetails = async ({ force = false } = {}) => {
  if (!itemId) {
    loading.value = false
    return
  }
  if (serverSynced.value && !force) {
    loading.value = false
    return
  }
  if (initialBook === null && !serverSynced.value) {
    loading.value = true
  }
  const requestId = ++detailsRequestId
  try {
    const [, res] = await Promise.all([
      loadBiblioBookMeta(categories, authors, (perms) => { permissions.value = mergeQuickPermissions(perms, permissions.value) }),
      biblioHttp.get(BIBLIO_API.book.edit(itemId))
    ])
    if (requestId !== detailsRequestId) {
      return
    }
    if (res.data && res.data.success && res.data.book) {
      const b = res.data.book
      getBiblioByIdMap('books')[itemId] = b
      permissions.value = mergeQuickPermissions(res.data.permissions, permissions.value)
      applyServerBook(b, { force })
    } else if (initialBook === null) {
      errorMsg.value = res.data?.message || t('Book.record_not_found')
    }
  } catch {
    if (requestId === detailsRequestId && initialBook === null) {
      errorMsg.value = t('Book.server_error')
    }
  } finally {
    if (requestId === detailsRequestId) {
      loading.value = false
    }
  }
}

/** Executes a server gallery mutation and syncs state. @param {string} url @param {URLSearchParams|undefined} params @param {string} successTitle @param {string} successFallback @param {string} errorFallback @param {((data: Record<string, any>) => void)|undefined} [onSuccess] @returns {Promise<void>} */
const runGalleryMutation = (url, params, successTitle, successFallback, errorFallback, onSuccess) =>
  executeSavedGalleryMutation({
    itemId, url, params, successTitle, successFallback, errorFallback, onSuccess,
    galleryBusy, existingGallery, expectedUpdatedAt, activityLogs, showToast, t
  })

/** Reorders a saved gallery image. @param {number} imageId @param {'prev'|'next'} direction @returns {Promise<void>} */
const reorderExistingGallery = (imageId, direction) => {
  const params = new URLSearchParams()
  params.append('direction', direction)
  return runGalleryMutation(BIBLIO_API.book.galleryReorder(imageId), params, t('Book.reorder_success_title'), t('Book.reorder_success_msg'), t('Book.update_error'))
}

/** Deletes a saved gallery image. @param {number} imageId @returns {Promise<void>} */
const deleteExistingGallery = (imageId) =>
  runGalleryMutation(BIBLIO_API.book.galleryDelete(imageId), undefined, t('Book.toast.delete.title'), t('Book.toast.delete.message'), t('Book.delete_error'))

/** Promotes a saved gallery image to primary cover. @param {number} imageId @returns {Promise<void>} */
const setExistingAsCover = (imageId) =>
  runGalleryMutation(BIBLIO_API.book.gallerySetCover(imageId), undefined, t('Book.cover_selected_title'), t('Book.cover_selected_msg'), t('Book.update_error'), (data) => {
    releaseCoverPreview()
    selectedFile.value = null
    imageRemoved.value = false
    imagePreview.value = data.new_cover_url
  })

/** Opens quick-create modal. @param {'author'|'category'} type @returns {void} */
const openQuickModal = (type) => {
  quickModalType.value = type
  quickName.value = ''
  quickDesc.value = ''
  quickError.value = ''
}
/** Closes quick-create modal when idle. @returns {void} */
const closeQuickModal = () => {
  if (!quickSaving.value) {
    quickError.value = ''
    quickModalType.value = null
  }
}

/** Saves quick-created Author or Category. @returns {Promise<void>} */
const saveQuickEntity = async () => {
  if (quickSaving.value) {
    return
  }
  quickSaving.value = true
  quickError.value = ''
  const res = await submitQuickBookEntity({
    type: quickModalType.value, name: quickName.value, desc: quickDesc.value,
    authorsRef: authors, categoriesRef: categories, bookRef: book, t, showToast
  })
  quickSaving.value = false
  if (res.ok) {
    quickModalType.value = null
  } else {
    quickError.value = res.error
  }
}

/** Submits updated book form with optimistic concurrency check. @returns {Promise<void>} */
const submitBookForm = () => submitBookEditForm({
  itemId, saving, errors, errorMsg, serverSynced, fetchBookDetails,
  book, expectedUpdatedAt, selectedFile, imageRemoved, galleryPreviews, singingDays,
  showToast, t
})

/** Closes lightbox or quick modal on Escape. @param {KeyboardEvent} e @returns {void} */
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
  fetchBookDetails()
})
onUnmounted(() => {
  window.removeEventListener('keydown', onKeydown)
  errorTimer.clear()
  detailsRequestId++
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
    <PageBreadcrumb icon="pi pi-file-edit" :pageTitle="book.name ? `${t('Book.edit_title')}: ${book.name}` : t('Book.edit_title')" :items="[{ title: t('Book.home'), url: '/dashboard' }, { title: t('Book.module_name'), url: '/bibliobook' }, { title: book.name || t('Book.edit') }]">
      <template #actions>
        <a href="/bibliobook" class="btn-outline"><i class="pi pi-arrow-left text-xs"></i><span>{{ t('Book.back') }}</span></a>
      </template>
    </PageBreadcrumb>

    <div v-if="loading" class="card p-12 text-center">
      <div class="flex flex-col items-center justify-center gap-3 text-muted">
        <i class="pi pi-spin pi-spinner text-3xl text-primary"></i><span class="text-sm">{{ t('Book.loading') }}</span>
      </div>
    </div>

    <div v-else class="grid grid-cols-1 lg:grid-cols-3 gap-6">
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
              <i class="pi pi-image text-3xl"></i><p class="text-xs font-medium">{{ t('Book.click_to_select_image') }}</p><p class="text-xs text-muted">{{ t('Book.image_formats_hint') }}</p>
            </div>
          </div>

          <div v-if="imagePreview" class="pt-2">
            <button type="button" @click="removeImage" class="text-xs text-error hover:text-erroremphasis font-medium inline-flex items-center gap-1 cursor-pointer"><i class="pi pi-trash text-xs"></i><span>{{ t('Book.remove_image') }}</span></button>
          </div>
          <p v-if="errors.image" class="text-error font-medium block text-xs">{{ errors.image }}</p>
        </div>

        <!-- Multi-Image Gallery Card (Existing + Pending) -->
        <div class="card card-body space-y-4">
          <div class="flex items-center justify-between">
            <div>
              <label class="text-sm font-medium text-ld block">{{ t('Book.gallery_title') }}</label>
              <span class="text-xs text-muted">{{ t('Book.gallery_subtitle_edit') }}</span>
            </div>
            <button type="button" @click="triggerGallerySelect" class="btn-light-primary px-3 py-1.5 text-xs"><i class="pi pi-plus text-xs"></i><span>{{ t('Book.gallery_add_multi') }}</span></button>
          </div>

          <input ref="galleryInputRef" type="file" class="hidden" accept="image/*" multiple @change="onGalleryFileChange" />

          <div v-if="existingGallery.length === 0 && galleryPreviews.length === 0" @click="triggerGallerySelect" class="py-6 px-4 border border-dashed border-ld rounded-lg text-center cursor-pointer hover:border-primary transition-colors">
            <i class="pi pi-images text-xl text-muted mb-1.5 block"></i><p class="text-xs text-muted">{{ t('Book.gallery_empty_edit') }}</p>
          </div>

          <div v-if="existingGallery.length > 0" class="space-y-2">
            <span class="text-xs font-semibold uppercase tracking-wider text-muted block">{{ t('Book.gallery_saved_images') }} ({{ existingGallery.length }})</span>
            <div class="grid grid-cols-3 gap-2.5">
              <div v-for="(img, imgIdx) in existingGallery" :key="img.id" class="relative group aspect-square rounded-lg overflow-hidden border border-ld bg-lightgray dark:bg-darkgray">
                <img :src="img.image_thumb_url || img.image_url" :alt="`${t('Book.gallery_title')} #${imgIdx + 1}`" loading="lazy" decoding="async" class="w-full h-full object-cover cursor-pointer" @click="lightboxImage = img.image_url" />
                <div class="absolute inset-0 bg-dark/60 opacity-100 sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100 transition-opacity flex flex-col items-center justify-center gap-1.5 p-1">
                  <div class="flex items-center justify-center gap-1">
                    <button type="button" @click="lightboxImage = img.image_url" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/30 text-white flex items-center justify-center cursor-pointer" :title="t('Book.gallery_zoom')"><i class="pi pi-search-plus text-xs"></i></button>
                    <button type="button" :disabled="galleryBusy" @click="setExistingAsCover(img.id)" class="w-6 h-6 rounded-md text-white flex items-center justify-center cursor-pointer bg-warning hover:bg-warningemphasis disabled:opacity-40 shadow-xs" :title="t('Book.gallery_set_cover')"><i class="pi pi-star-fill text-xs"></i></button>
                    <button type="button" :disabled="galleryBusy" @click="deleteExistingGallery(img.id)" class="w-6 h-6 rounded-md text-white flex items-center justify-center cursor-pointer bg-error hover:bg-erroremphasis disabled:opacity-40 shadow-xs" :title="t('Book.delete')"><i class="pi pi-trash text-xs"></i></button>
                  </div>
                  <div v-if="existingGallery.length > 1" class="flex items-center justify-center gap-1">
                    <button type="button" :disabled="galleryBusy || imgIdx === 0" @click="reorderExistingGallery(img.id, 'prev')" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/35 disabled:opacity-30 text-white flex items-center justify-center cursor-pointer" :title="t('Book.gallery_move_left')"><i class="pi pi-chevron-left text-xs"></i></button>
                    <button type="button" :disabled="galleryBusy || imgIdx === existingGallery.length - 1" @click="reorderExistingGallery(img.id, 'next')" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/35 disabled:opacity-30 text-white flex items-center justify-center cursor-pointer" :title="t('Book.gallery_move_right')"><i class="pi pi-chevron-right text-xs"></i></button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div v-if="galleryPreviews.length > 0" :class="existingGallery.length > 0 ? 'space-y-2 pt-2 border-t border-ld' : ''">
            <span class="text-xs font-semibold uppercase tracking-wider text-primary block">{{ t('Book.gallery_new_uploads') }} ({{ galleryPreviews.length }})</span>
            <div class="grid grid-cols-3 gap-2.5">
              <div v-for="(gImg, gIdx) in galleryPreviews" :key="gImg.uid || gIdx" class="relative group aspect-square rounded-lg overflow-hidden bg-lightgray dark:bg-darkgray border-2 border-primary/70">
                <img :src="gImg.url" :alt="gImg.name || t('Book.gallery_title')" decoding="async" class="w-full h-full object-cover cursor-pointer" @click="lightboxImage = gImg.url" />
                <div class="absolute inset-0 bg-dark/60 opacity-100 sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100 transition-opacity flex flex-col items-center justify-center gap-1.5 p-1">
                  <div class="flex items-center justify-center gap-1">
                    <button type="button" @click="lightboxImage = gImg.url" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/30 text-white flex items-center justify-center cursor-pointer" :title="t('Book.gallery_zoom')"><i class="pi pi-search-plus text-xs"></i></button>
                    <button type="button" @click="setPendingAsCover(gIdx)" class="w-6 h-6 rounded-md text-white flex items-center justify-center cursor-pointer bg-warning hover:bg-warningemphasis shadow-xs" :title="t('Book.gallery_set_cover')"><i class="pi pi-star-fill text-xs"></i></button>
                    <button type="button" @click="removePendingGallery(gIdx)" class="w-6 h-6 rounded-md text-white flex items-center justify-center cursor-pointer bg-error hover:bg-erroremphasis shadow-xs" :title="t('Book.remove_image')"><i class="pi pi-trash text-xs"></i></button>
                  </div>
                  <div v-if="galleryPreviews.length > 1" class="flex items-center justify-center gap-1">
                    <button type="button" :disabled="gIdx === 0" @click="movePendingGallery(gIdx, 'prev')" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/35 disabled:opacity-30 text-white flex items-center justify-center cursor-pointer" :title="t('Book.gallery_move_left')"><i class="pi pi-chevron-left text-xs"></i></button>
                    <button type="button" :disabled="gIdx === galleryPreviews.length - 1" @click="movePendingGallery(gIdx, 'next')" class="w-6 h-6 rounded-md bg-white/20 hover:bg-white/35 disabled:opacity-30 text-white flex items-center justify-center cursor-pointer" :title="t('Book.gallery_move_right')"><i class="pi pi-chevron-right text-xs"></i></button>
                  </div>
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

      <!-- Right side: Form Fields & Audit History -->
      <div class="lg:col-span-2 space-y-6">
        <div class="card">
          <div class="px-6 py-5 border-b border-ld">
            <h3 class="card-title">{{ t('Book.edit_title') }}</h3>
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
                  <div class="sm:col-span-1"><button type="button" @click="addSingingDay" class="btn-outline h-10 text-xs font-medium w-full cursor-pointer"><i class="pi pi-plus text-xs"></i><span>{{ t('Book.add') }}</span></button></div>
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
                <button type="submit" :disabled="saving" class="btn"><i :class="saving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('Book.update') }}</span></button>
              </div>
            </form>
          </div>
        </div>

        <!-- Record-Level Audit Trail Timeline -->
        <div class="card card-body space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ld pb-3">
            <div class="flex items-center gap-2.5">
              <span class="w-8 h-8 rounded-lg bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center shrink-0"><i class="pi pi-history text-sm"></i></span>
              <div><h3 class="text-sm font-semibold text-ld">{{ t('BiblioSystem.audit.title') }}</h3><p class="text-xs text-muted">{{ t('BiblioSystem.audit.subtitle') }}</p></div>
            </div>
            <span class="badge-neutral">{{ t('BiblioSystem.audit.ops_count').replace('{0}', activityLogs.length) }}</span>
          </div>

          <div v-if="!activityLogs || activityLogs.length === 0" class="py-8 text-center text-xs text-muted"><i class="pi pi-info-circle text-lg mb-1.5 block"></i>{{ t('BiblioSystem.audit.empty') }}</div>

          <div v-else class="relative pl-5 space-y-4 before:content-[''] before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-border dark:before:bg-darkborder max-h-80 overflow-y-auto custom-scrollbar pr-2">
            <div v-for="log in activityLogs" :key="log.id" class="relative group">
              <span :class="auditDotClass(log.action)"></span>
              <div class="rounded-lg border border-ld bg-lightgray dark:bg-darkgray p-3.5 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <div class="flex items-center gap-2">
                    <span :class="auditBadgeClass(log.action)">{{ auditActionLabel(log.action, t) }}</span>
                    <span class="text-xs font-medium text-ld flex items-center gap-1"><i class="pi pi-user text-xs text-muted"></i>{{ log.username || t('BiblioSystem.logs.system') }}</span>
                    <span v-if="log.ip_address" class="px-2 py-0.5 rounded bg-white dark:bg-dark font-mono text-xs text-muted flex items-center gap-1"><i class="pi pi-globe text-xs text-muted"></i>{{ log.ip_address }}</span>
                  </div>
                  <span class="text-xs font-mono text-muted">{{ log.created_at }}</span>
                </div>
                <p v-if="log.details?.message" class="text-xs text-ld bg-white dark:bg-dark px-2.5 py-1.5 rounded-lg border border-ld">{{ log.details.message }}</p>
                <div v-if="log.details && log.details.changes" class="space-y-1.5 pt-1">
                  <div v-for="(diff, field) in log.details.changes" :key="field" class="flex flex-wrap items-center gap-1.5 text-xs bg-white dark:bg-dark px-2.5 py-1.5 rounded-lg border border-ld">
                    <span class="font-semibold text-ld">{{ field }}:</span>
                    <span class="line-through text-error bg-lighterror dark:bg-darkerror px-1.5 py-0.5 rounded font-mono text-xs break-all">{{ formatAuditDiffValue(diff, 'old', t) }}</span>
                    <i class="pi pi-arrow-right text-xs text-muted"></i>
                    <span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1.5 py-0.5 rounded font-mono text-xs font-medium break-all">{{ formatAuditDiffValue(diff, 'new', t) }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Unified Quick-Create Author / Category Modal -->
    <div v-if="quickModalType" class="modal-backdrop" @click.self="closeQuickModal">
      <div class="modal-card max-w-md p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-ld pb-3">
          <h3 class="text-sm font-bold text-ld flex items-center gap-2"><i :class="quickModalType === 'author' ? 'pi pi-user-plus text-primary' : 'pi pi-tag text-primary'"></i>{{ quickModalType === 'author' ? t('Book.quick_add_author_title') : t('Book.quick_add_category_title') }}</h3>
          <button type="button" @click="closeQuickModal" class="text-muted hover:text-ld transition-colors p-1 cursor-pointer"><i class="pi pi-times text-xs"></i></button>
        </div>
        <div class="space-y-3">
          <div>
            <label class="form-label">{{ quickModalType === 'author' ? t('Author.author_name') : t('Category.category_name') }} *</label>
            <input type="text" maxlength="255" v-model="quickName" @keyup.enter="saveQuickEntity" :placeholder="quickModalType === 'author' ? t('Author.field.name.placeholder') : t('Category.field.name.placeholder')" :class="inputFieldClass(quickError)" />
          </div>
          <div>
            <label class="form-label">{{ quickModalType === 'author' ? t('Author.author_biography') : t('Category.category_description') }}</label>
            <textarea maxlength="1000" v-model="quickDesc" rows="3" :placeholder="quickModalType === 'author' ? t('Author.field.biography.placeholder') : t('Category.field.description.placeholder')" :class="textareaFieldClass(false)"></textarea>
          </div>
          <p v-if="quickError" class="text-error text-xs block">{{ quickError }}</p>
        </div>
        <div class="form-actions">
          <button type="button" @click="closeQuickModal" class="btn-outline">{{ t('Book.cancel') }}</button>
          <button type="button" :disabled="quickSaving" @click="saveQuickEntity" class="btn"><i :class="quickSaving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('Book.save_and_select') }}</span></button>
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
