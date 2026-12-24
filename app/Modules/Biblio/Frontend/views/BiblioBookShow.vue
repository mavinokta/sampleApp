<script setup>
/**
 * BiblioBookShow.vue (Standalone Book Detail Vue 3 View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Backend API   : `BiblioBookApiController::show()` (`GET /bibliobook/api/show/{id}`)
 * - SSR Hydration : `window.itemId`, `window.vueBook`
 * - MPA Cache     : `getBiblioByIdMap('books')[itemId]` (0ms instant navigation)
 */
import { ref, onMounted, onUnmounted } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { useI18n } from '@/composables/useI18n'
import biblioHttp from '../utils/biblioHttp'
import { BIBLIO_API } from '../utils/biblioApi'
import { getBiblioByIdMap } from '../utils/biblioCache'
import {
  getImageUrl,
  formatDateTR,
  auditActionLabel,
  auditDotClass,
  auditBadgeClass,
  formatAuditDiffValue
} from '../utils/biblioHelpers'

const { t } = useI18n()

const pathMatchId = window.location.pathname.match(/\/bibliobook\/show\/(\d+)/i)
const itemId = Number((pathMatchId ? pathMatchId[1] : 0) || window.itemId || 0)
window.itemId = null

// SSR Hydration + MPA Memory Cache for 0ms instant detail display
const ssrBook = window.vueBook && typeof window.vueBook === 'object' ? window.vueBook : null
if (ssrBook !== null) {
  window.vueBook = null
  if (ssrBook.id) {
    getBiblioByIdMap('books')[Number(ssrBook.id)] = ssrBook
  }
}

const initialBook = ssrBook || (itemId ? getBiblioByIdMap('books')[itemId] : null) || null
const loading = ref(initialBook === null)
const book = ref(initialBook ? { ...initialBook } : {})
const canAction = ref(window.vuePermissions?.canAction ?? false)
if (window.vuePermissions !== undefined) {
  window.vuePermissions = null
}
const errorMsg = ref('')
const lightboxImage = ref(null)

let showSeq = 0

/**
 * Fetches full book details, gallery images, singing days, and audit history (`GET /bibliobook/api/show/{id}`).
 *
 * @returns {Promise<void>}
 */
const fetchBookDetails = async () => {
  if (!itemId) {
    loading.value = false
    errorMsg.value = t('Book.record_not_found')
    return
  }
  const reqId = ++showSeq
  try {
    const res = await biblioHttp.get(BIBLIO_API.book.show(itemId))
    if (reqId !== showSeq) {
      return
    }
    if (res.data && res.data.success) {
      book.value = res.data.book
      if (res.data.permissions) {
        canAction.value = res.data.permissions.canAction ?? false
      }
      getBiblioByIdMap('books')[itemId] = res.data.book
    } else if (!initialBook) {
      errorMsg.value = res.data?.message || t('Book.record_not_found')
    }
  } catch {
    if (reqId === showSeq && !initialBook) {
      errorMsg.value = t('Book.server_error')
    }
  } finally {
    if (reqId === showSeq) {
      loading.value = false
    }
  }
}

/**
 * Closes the fullscreen image lightbox on Escape key press.
 *
 * @param {KeyboardEvent} e
 * @returns {void}
 */
const onKeydown = (e) => {
  if (e.key === 'Escape' && lightboxImage.value) {
    e.stopImmediatePropagation()
    lightboxImage.value = null
  }
}

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  if (ssrBook === null) {
    fetchBookDetails()
  }
})

onUnmounted(() => {
  window.removeEventListener('keydown', onKeydown)
  showSeq++
})
</script>

<template>
  <div class="py-4 space-y-6">
    <!-- Error Alert -->
    <div v-if="errorMsg" class="alert-error">
      <i class="pi pi-exclamation-triangle text-error text-base shrink-0 mt-0.5"></i>
      <p class="font-medium text-ld">{{ errorMsg }}</p>
    </div>

    <!-- Page Header & Breadcrumb -->
    <PageBreadcrumb
      icon="pi pi-book"
      :pageTitle="book.name || t('Book.show_title')"
      :items="[ { title: t('Book.home'), url: '/dashboard' }, { title: t('Book.module_name'), url: '/bibliobook' }, { title: book.name || t('Book.show_title') } ]"
    >
      <template #actions>
        <div class="flex flex-wrap items-center gap-2">
          <a href="/bibliobook" class="btn-outline">
            <i class="pi pi-arrow-left text-xs"></i>
            <span>{{ t('Book.back') }}</span>
          </a>
          <a v-if="canAction && book.id" :href="`/bibliobook/edit/${book.id}`" class="btn">
            <i class="pi pi-pencil text-xs"></i>
            <span>{{ t('Book.edit') }}</span>
          </a>
        </div>
      </template>
    </PageBreadcrumb>

    <!-- Loading State -->
    <div v-if="loading" class="card p-12 text-center">
      <div class="flex flex-col items-center justify-center gap-3 text-muted">
        <i class="pi pi-spin pi-spinner text-3xl text-primary"></i>
        <span class="text-sm">{{ t('Book.loading') }}</span>
      </div>
    </div>

    <div v-else class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- Left side: Cover Image & Status -->
      <div class="lg:col-span-1 space-y-6">
        <div class="card card-body text-center space-y-4">
          <div class="relative w-full aspect-3/4 bg-lightgray dark:bg-darkgray/50 border border-ld rounded-lg flex items-center justify-center overflow-hidden">
            <img
              v-if="book.image"
              :src="getImageUrl(book.image)"
              :alt="book.name"
              decoding="async"
              @click="lightboxImage = getImageUrl(book.image)"
              class="w-full h-full object-cover cursor-pointer hover:scale-105 transition-transform duration-200"
              :title="t('Book.zoom_image')"
            />
            <div v-else class="text-muted flex flex-col items-center gap-2">
              <i class="pi pi-book text-4xl"></i>
              <span class="text-xs">{{ t('Book.no_cover_image') }}</span>
            </div>
          </div>

          <div class="pt-3 flex items-center justify-between border-t border-ld">
            <span class="text-xs text-muted font-medium">{{ t('Book.is_active_label') }}</span>
            <span v-if="book.is_active" class="badge-success">
              <span class="w-1.5 h-1.5 rounded-full bg-success"></span>
              <span>{{ t('Book.field.active') }}</span>
            </span>
            <span v-else class="badge-neutral">
              <span class="w-1.5 h-1.5 rounded-full bg-bodytext"></span>
              <span>{{ t('Book.field.inactive') }}</span>
            </span>
          </div>
        </div>

        <!-- Gallery Card -->
        <div v-if="book.gallery_images && book.gallery_images.length > 0" class="card card-body space-y-4">
          <div class="flex items-center justify-between">
            <h3 class="text-sm font-semibold text-ld flex items-center gap-2">
              <i class="pi pi-images text-primary"></i>
              <span>{{ t('Book.gallery_title') }}</span>
            </h3>
            <span class="badge-neutral">
              {{ book.gallery_images.length }}
            </span>
          </div>

          <div class="grid grid-cols-3 gap-2.5">
            <button
              v-for="img in book.gallery_images"
              :key="img.id"
              type="button"
              @click="lightboxImage = img.image_url"
              class="aspect-square rounded-lg overflow-hidden border border-ld bg-lightgray dark:bg-darkgray group cursor-pointer"
            >
              <img :src="img.image_thumb_url || img.image_url" :alt="t('Book.gallery_image_alt')" loading="lazy" decoding="async" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-200" />
            </button>
          </div>
        </div>
      </div>

      <!-- Right side: Book Information & Audit Trail -->
      <div class="lg:col-span-2 space-y-6">
        <div class="card card-body space-y-6">
          <div class="border-b border-ld pb-4">
            <div class="flex flex-wrap items-center gap-2 mb-2">
              <a
                v-if="book.category_id"
                :href="`/bibliobook/categoryId/${book.category_id}`"
                class="badge-md hover:bg-primary/20 transition-colors"
                :title="t('Book.filter_by_category_title')"
              >
                <span class="w-1.5 h-1.5 rounded-full bg-primary"></span>
                <span>{{ book.category_name || '-' }}</span>
              </a>
              <span v-else class="badge-md">
                <span class="w-1.5 h-1.5 rounded-full bg-primary"></span>
                <span>{{ book.category_name || '-' }}</span>
              </span>
              <span class="font-mono text-xs text-muted">#{{ book.id }}</span>
            </div>
            <h2 class="text-xl font-bold text-ld">{{ book.name }}</h2>
            <p class="text-sm text-muted mt-1 flex items-center gap-2">
              <i class="pi pi-user text-xs text-primary"></i>
              <a
                v-if="book.author_id"
                :href="`/bibliobook/authorId/${book.author_id}`"
                class="hover:text-primary hover:underline transition-colors"
                :title="t('Book.filter_by_author_title')"
              >
                {{ book.author_name || '-' }}
              </a>
              <span v-else>{{ book.author_name || '-' }}</span>
            </p>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="p-3.5 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld">
              <span class="text-xs text-muted block mb-1">{{ t('Book.book_isbn') }}</span>
              <span class="font-mono text-sm font-semibold text-ld">{{ book.isbn || '-' }}</span>
            </div>
            <div class="p-3.5 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld">
              <span class="text-xs text-muted block mb-1">{{ t('Book.book_publish_date') }}</span>
              <span class="text-sm font-semibold text-ld">{{ formatDateTR(book.publish_date) }}</span>
            </div>
            <div class="p-3.5 rounded-lg bg-lightgray dark:bg-darkgray/60 border border-ld">
              <span class="text-xs text-muted block mb-1">{{ t('Book.book_editor') }}</span>
              <span class="text-sm font-semibold text-ld">{{ book.editor || '-' }}</span>
            </div>
          </div>

          <div class="space-y-2">
            <h4 class="text-xs font-semibold uppercase tracking-wider text-muted">{{ t('Book.book_description') }}</h4>
            <div class="p-4 rounded-lg bg-lightgray dark:bg-darkgray/40 border border-ld text-sm text-ld leading-relaxed whitespace-pre-line">
              {{ book.description || '-' }}
            </div>
          </div>

          <!-- Singing Days -->
          <div class="border-t border-ld pt-5 space-y-3">
            <h4 class="text-xs font-semibold uppercase tracking-wider text-muted flex items-center gap-1.5">
              <i class="pi pi-calendar text-primary"></i>
              <span>{{ t('Book.singing_days') }}</span>
            </h4>
            <div v-if="book.singing_days && book.singing_days.length > 0" class="flex flex-wrap gap-2">
              <span
                v-for="sd in book.singing_days"
                :key="sd.id || sd.range"
                class="badge-md font-mono font-medium border border-primary/25"
              >
                {{ sd.range }}
              </span>
            </div>
            <p v-else class="text-xs text-muted">{{ t('Book.no_singing_days') }}</p>
          </div>
        </div>

        <!-- Record-Level Audit Trail Timeline -->
        <div class="card card-body space-y-4">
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
              {{ t('BiblioSystem.audit.ops_count').replace('{0}', (book.activity_logs || []).length) }}
            </span>
          </div>

          <div v-if="!book.activity_logs || book.activity_logs.length === 0" class="py-8 text-center text-xs text-muted">
            <i class="pi pi-info-circle text-lg mb-1.5 block"></i>
            {{ t('BiblioSystem.audit.empty') }}
          </div>

          <div v-else class="relative pl-5 space-y-4 before:content-[''] before:absolute before:left-2 before:top-2 before:bottom-2 before:w-0.5 before:bg-border dark:before:bg-darkborder max-h-80 overflow-y-auto custom-scrollbar pr-2">
            <div v-for="log in book.activity_logs" :key="log.id" class="relative group">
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
    </div>

    <!-- Fullscreen Image Lightbox Modal -->
    <div v-if="lightboxImage" class="modal-backdrop z-9999 bg-dark/80 backdrop-blur-md" @click.self="lightboxImage = null">
      <div class="relative max-w-3xl w-full flex flex-col items-center">
        <button type="button" @click="lightboxImage = null" class="absolute -top-10 right-0 w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer">
          <i class="pi pi-times text-sm"></i>
        </button>
        <img :src="lightboxImage" :alt="book.name || t('Book.book_image')" class="max-h-[80vh] w-auto rounded-xl shadow-xl border border-white/10 object-contain" />
      </div>
    </div>
  </div>
</template>
