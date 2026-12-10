<script setup>
/**
 * BiblioTabDashboard.vue (Standalone Dashboard AddTab Vue 3 (MPA) View)
 *
 * Self-contained single-file screen (`<script setup>` + `<template>`).
 * - Displays live Biblio summary metrics (books, authors, categories, trash bin)
 *   and the 5 most recently added books inside the `/dashboard` screen.
 */
import { computed } from 'vue'
import { useI18n } from '@/composables/useI18n'

const { t, locale } = useI18n()

const props = defineProps({
  tab: { type: Object, required: true }
})

const tabData = computed(() => props.tab?.data || {})
const recentBooks = computed(() => Array.isArray(tabData.value.recentBooks) ? tabData.value.recentBooks : [])
const perms = computed(() => tabData.value.permissions || {})
const numberLocale = computed(() => (locale.value === 'tr' ? 'tr-TR' : 'en-US'))
</script>

<template>
  <div class="space-y-6">
    <!-- Header Banner -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-md border border-primary/25 bg-lightprimary dark:bg-darkprimary p-5">
      <div class="flex items-start gap-3.5">
        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md bg-primary text-white shadow-sm">
          <i class="pi pi-book text-lg"></i>
        </div>
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h3 class="text-base font-bold text-ld">{{ tab?.title || t('BiblioAddTabs.dashboard_tab.title') }}</h3>
            <span class="badge-md text-xs font-bold">
              <i class="pi pi-bolt text-xs"></i> {{ t('BiblioAddTabs.dashboard_tab.badge') }}
            </span>
          </div>
          <p class="mt-1 text-xs text-muted">{{ tab?.subtitle || t('BiblioAddTabs.dashboard_tab.subtitle') }}</p>
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a v-if="perms.bookAccess !== false" href="/bibliobook" class="btn text-xs gap-1.5">
          <i class="pi pi-book text-xs"></i> {{ t('BiblioAddTabs.dashboard_tab.list_btn') }}
        </a>
        <a v-if="perms.bookAction !== false" href="/bibliobook/add" class="btn-outline text-xs gap-1.5">
          <i class="pi pi-plus text-xs"></i> {{ t('BiblioAddTabs.dashboard_tab.add_btn') }}
        </a>
      </div>
    </div>

    <!-- KPI Cards Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="card card-body p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase tracking-wider text-muted">{{ t('BiblioAddTabs.dashboard_tab.kpi_books') }}</span>
          <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightprimary dark:bg-darkprimary text-primary">
            <i class="pi pi-book"></i>
          </span>
        </div>
        <div class="mt-3 text-2xl font-extrabold text-ld">{{ Number(tabData.booksCount || 0).toLocaleString(numberLocale) }}</div>
        <p v-if="perms.bookAccess !== false" class="mt-1 text-xs text-muted"><a href="/bibliobook" class="text-primary hover:underline">/bibliobook →</a></p>
      </div>

      <div class="card card-body p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase tracking-wider text-muted">{{ t('BiblioAddTabs.dashboard_tab.kpi_authors') }}</span>
          <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success">
            <i class="pi pi-user-edit"></i>
          </span>
        </div>
        <div class="mt-3 text-2xl font-extrabold text-ld">{{ Number(tabData.authorsCount || 0).toLocaleString(numberLocale) }}</div>
        <p v-if="perms.authorAccess !== false" class="mt-1 text-xs text-muted"><a href="/biblioauthor" class="text-successemphasis dark:text-success hover:underline">/biblioauthor →</a></p>
      </div>

      <div class="card card-body p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase tracking-wider text-muted">{{ t('BiblioAddTabs.dashboard_tab.kpi_categories') }}</span>
          <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightsecondary dark:bg-darkinfo text-secondary dark:text-info">
            <i class="pi pi-tags"></i>
          </span>
        </div>
        <div class="mt-3 text-2xl font-extrabold text-ld">{{ Number(tabData.categoriesCount || 0).toLocaleString(numberLocale) }}</div>
        <p v-if="perms.categoryAccess !== false" class="mt-1 text-xs text-muted"><a href="/bibliocategory" class="text-secondary dark:text-info hover:underline">/bibliocategory →</a></p>
      </div>

      <div class="card card-body p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase tracking-wider text-muted">{{ t('BiblioAddTabs.dashboard_tab.kpi_trash') }}</span>
          <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning">
            <i class="pi pi-trash"></i>
          </span>
        </div>
        <div class="mt-3 text-2xl font-extrabold text-ld">{{ Number(tabData.trashedCount || 0).toLocaleString(numberLocale) }}</div>
        <p v-if="perms.adminAccess" class="mt-1 text-xs text-muted"><a href="/bibliosystem/trash" class="text-warningemphasis dark:text-warning hover:underline">/bibliosystem/trash →</a></p>
      </div>
    </div>

    <!-- Recent Books Table Card -->
    <div class="card overflow-hidden">
      <div class="flex items-center justify-between border-b border-ld px-5 py-4">
        <div>
          <h4 class="text-sm font-bold text-ld">{{ t('BiblioAddTabs.dashboard_tab.recent_title') }}</h4>
          <p class="text-xs text-muted">{{ t('BiblioAddTabs.dashboard_tab.recent_subtitle') }}</p>
        </div>
        <a v-if="perms.bookAccess !== false" href="/bibliobook" class="text-xs font-semibold text-primary hover:underline">
          {{ t('BiblioAddTabs.dashboard_tab.view_all') }} →
        </a>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="table-header-row">
              <th class="py-3 px-4">{{ t('BiblioAddTabs.dashboard_tab.col_id') }}</th>
              <th class="py-3 px-4">{{ t('BiblioAddTabs.dashboard_tab.col_title') }}</th>
              <th class="py-3 px-4">{{ t('BiblioAddTabs.dashboard_tab.col_isbn') }}</th>
              <th class="py-3 px-4">{{ t('BiblioAddTabs.dashboard_tab.col_status') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
            <tr v-if="!recentBooks.length">
              <td colspan="4" class="py-6 text-center text-muted">{{ t('BiblioAddTabs.dashboard_tab.empty_records') }}</td>
            </tr>
            <tr v-for="item in recentBooks" :key="item.id" class="light-dark-hoverbg transition">
              <td class="py-3 px-4 font-mono text-muted">#{{ item.id }}</td>
              <td class="py-3 px-4 font-semibold text-ld">
                <a v-if="perms.bookView !== false" :href="`/bibliobook/show/${item.id}`" class="hover:text-primary hover:underline transition">
                  {{ item.name }}
                </a>
                <span v-else>{{ item.name }}</span>
              </td>
              <td class="py-3 px-4 font-mono text-muted">{{ item.isbn || '-' }}</td>
              <td class="py-3 px-4">
                <span
                  v-if="Number(item.is_active) === 1"
                  class="inline-flex items-center gap-1 rounded-full bg-lightsuccess dark:bg-darksuccess px-2.5 py-0.5 text-xs font-semibold text-successemphasis dark:text-success"
                >
                  <span class="h-1.5 w-1.5 rounded-full bg-success"></span> {{ t('BiblioAddTabs.dashboard_tab.active_lbl') }}
                </span>
                <span
                  v-else
                  class="inline-flex items-center gap-1 rounded-full bg-lightgray dark:bg-darkgray/30 px-2.5 py-0.5 text-xs font-semibold text-muted"
                >
                  <span class="h-1.5 w-1.5 rounded-full bg-bodytext dark:bg-darklink"></span> {{ t('BiblioAddTabs.dashboard_tab.passive_lbl') }}
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
