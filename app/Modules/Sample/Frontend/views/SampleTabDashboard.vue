<script setup>
/**
 * SampleTabDashboard.vue (Vue 3 (MPA) Dashboard AddTab Component)
 * Path: app/Modules/Sample/Frontend/views/SampleTabDashboard.vue
 *
 * Displays live Sample summary metrics (`totalItems`, `activeItems`, `trashedItems`, `profileCount`)
 * and the 5 most recently updated `sample_items` records inside `/dashboard`.
 */
import { computed } from 'vue'
import { navigateTo } from '@/composables/usePageRouter'
import { useI18n } from '@/composables/useI18n'
import { SAMPLE_API } from '../utils/sampleApi'

const { t, locale } = useI18n()

const props = defineProps({
  tab: { type: Object, required: true }
})

const tabData = computed(() => props.tab?.data || {})
const canAccessSample = computed(() => Boolean(tabData.value.canAccessSample ?? false))
const recentItems = computed(() => Array.isArray(tabData.value.recentItems) ? tabData.value.recentItems : [])
const numberLocale = computed(() => {
  if (locale.value === 'tr') {
    return 'tr-TR'
  }
  if (locale.value === 'de') {
    return 'de-DE'
  }
  return 'en-US'
})
</script>

<template>
  <div class="space-y-6">
    <!-- Top Info & Quick Action Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 rounded-md border border-primary/20 bg-lightprimary dark:bg-darkprimary p-5">
      <div class="flex items-start gap-3.5">
        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md bg-primary text-white">
          <i class="pi pi-sparkles text-lg"></i>
        </div>
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h3 class="text-base font-bold text-ld">{{ tab?.title || t('SampleAddTabs.dashboard_tab.title') }}</h3>
            <span class="inline-flex items-center gap-1 rounded-full bg-white/80 dark:bg-dark/60 px-2.5 py-0.5 text-xs font-bold text-primary">
              <i class="pi pi-bolt text-xs"></i> {{ t('SampleAddTabs.dashboard_tab.badge') }}
            </span>
          </div>
          <p class="mt-1 text-xs text-muted">
            {{ tab?.subtitle || t('SampleAddTabs.dashboard_tab.subtitle') }}
          </p>
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a
          v-if="canAccessSample"
          :href="SAMPLE_API.PAGE"
          @click.prevent="navigateTo(SAMPLE_API.PAGE)"
          class="btn text-xs gap-1.5"
        >
          <i class="pi pi-list text-xs"></i> {{ t('SampleAddTabs.dashboard_tab.list_btn') }}
        </a>
        <a
          :href="SAMPLE_API.LANDING"
          target="_blank"
          rel="noopener noreferrer"
          class="btn-outline text-xs gap-1.5"
        >
          <i class="pi pi-external-link text-xs"></i> {{ t('SampleAddTabs.dashboard_tab.preview_landing_btn') }}
        </a>
      </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="card p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase tracking-wider text-muted">{{ t('SampleAddTabs.dashboard_tab.kpi_total_title') }}</span>
          <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightprimary dark:bg-darkprimary text-primary">
            <i class="pi pi-box"></i>
          </span>
        </div>
        <div class="mt-3 text-2xl font-extrabold text-ld">{{ Number(tabData.totalItems || 0).toLocaleString(numberLocale) }}</div>
        <p class="mt-1 text-xs text-muted">{{ t('SampleAddTabs.dashboard_tab.kpi_source_model') }}</p>
      </div>

      <div class="card p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase tracking-wider text-muted">{{ t('SampleAddTabs.dashboard_tab.kpi_active_title') }}</span>
          <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success">
            <i class="pi pi-check-circle"></i>
          </span>
        </div>
        <div class="mt-3 text-2xl font-extrabold text-successemphasis dark:text-success">{{ Number(tabData.activeItems || 0).toLocaleString(numberLocale) }}</div>
        <p class="mt-1 text-xs text-muted">{{ t('SampleAddTabs.dashboard_tab.kpi_active_sub') }}</p>
      </div>

      <div class="card p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase tracking-wider text-muted">{{ t('SampleAddTabs.dashboard_tab.kpi_trash_title') }}</span>
          <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning">
            <i class="pi pi-trash"></i>
          </span>
        </div>
        <div class="mt-3 text-2xl font-extrabold text-ld">{{ Number(tabData.trashedItems || 0).toLocaleString(numberLocale) }}</div>
        <p class="mt-1 text-xs text-muted">{{ t('SampleAddTabs.dashboard_tab.kpi_trash_sub') }}</p>
      </div>

      <div class="card p-5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase tracking-wider text-muted">{{ t('SampleAddTabs.dashboard_tab.kpi_prof_title') }}</span>
          <span class="flex h-9 w-9 items-center justify-center rounded-md bg-lightsecondary dark:bg-darksecondary/30 text-secondary">
            <i class="pi pi-users"></i>
          </span>
        </div>
        <div class="mt-3 text-2xl font-extrabold text-ld">{{ Number(tabData.profileCount || 0).toLocaleString(numberLocale) }}</div>
        <p class="mt-1 text-xs text-muted">{{ t('SampleAddTabs.dashboard_tab.kpi_prof_sub') }}</p>
      </div>
    </div>

    <!-- Recent Sample Records Table -->
    <div class="card overflow-hidden">
      <div class="flex items-center justify-between border-b border-ld px-5 py-4">
        <div>
          <h4 class="text-sm font-bold text-ld">{{ t('SampleAddTabs.dashboard_tab.recent_title') }}</h4>
          <p class="text-xs text-muted">{{ t('SampleAddTabs.dashboard_tab.recent_subtitle') }}</p>
        </div>
        <a v-if="canAccessSample" :href="SAMPLE_API.PAGE" @click.prevent="navigateTo(SAMPLE_API.PAGE)" class="text-xs font-semibold text-primary hover:underline">
          {{ t('SampleAddTabs.dashboard_tab.view_all_link') }} →
        </a>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="table-header-row">
              <th class="py-3 px-4">{{ t('SampleAddTabs.dashboard_tab.col_id') }}</th>
              <th class="py-3 px-4">{{ t('SampleAddTabs.dashboard_tab.col_title') }}</th>
              <th class="py-3 px-4">{{ t('SampleAddTabs.dashboard_tab.field_desc_label') }}</th>
              <th class="py-3 px-4">{{ t('SampleAddTabs.dashboard_tab.last_sql_update') }}</th>
              <th class="py-3 px-4">{{ t('SampleAddTabs.dashboard_tab.col_status') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
            <tr v-if="!recentItems.length">
              <td colspan="5" class="py-6 text-center text-muted">{{ t('SampleAddTabs.dashboard_tab.empty_records') }}</td>
            </tr>
            <tr
              v-for="item in recentItems"
              :key="item.id"
              class="table-row"
            >
              <td class="py-3 px-4 font-mono text-muted">#{{ item.id }}</td>
              <td class="py-3 px-4 font-semibold text-ld">{{ item.name }}</td>
              <td class="py-3 px-4 text-muted max-w-md truncate">{{ item.description || '-' }}</td>
              <td class="py-3 px-4 font-mono text-muted">{{ item.updated_at || '-' }}</td>
              <td class="py-3 px-4">
                <span
                  v-if="Number(item.is_active) === 1"
                  class="badge-success rounded-full"
                >
                  {{ t('SampleAddTabs.dashboard_tab.active') }}
                </span>
                <span
                  v-else
                  class="badge-neutral rounded-full"
                >
                  {{ t('SampleAddTabs.dashboard_tab.passive') }}
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
