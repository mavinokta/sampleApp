<script setup>
/**
 * PageBreadcrumb.vue — Shared Page Header & Breadcrumb Trail
 *
 * Renders page heading, optional subtitle, home-rooted breadcrumb navigation,
 * and an optional `#actions` slot for primary action buttons.
 */
import { computed } from 'vue'
import { useI18n } from '@/composables/useI18n'
import { toSafeHref } from '@/utils/formatters'
import { normalizeAppPathname, withAppBasePath } from '@/utils/globalCsrf'

const { t } = useI18n()

const props = defineProps({
  pageTitle: {
    type: String,
    required: true
  },
  subtitle: {
    type: String,
    default: ''
  },
  icon: {
    type: String,
    default: ''
  },
  iconBoxClass: {
    type: String,
    default: 'section-icon-box'
  },
  items: {
    type: Array,
    default: () => []
  }
})

/** @type {import('vue').ComputedRef<boolean>} Whether the first breadcrumb item already points to home/dashboard */
const hasLeadingHomeItem = computed(() => {
  if (!Array.isArray(props.items) || props.items.length === 0) {
    return false
  }
  const firstUrl = String(props.items[0]?.url || '').trim()
  if (!firstUrl) {
    return false
  }
  try {
    const origin = typeof window !== 'undefined' && window.location ? window.location.origin : 'http://localhost'
    const parsed = new URL(firstUrl, origin)
    if (parsed.origin !== origin) {
      return false
    }
    const normalized = normalizeAppPathname(parsed.pathname).replace(/\/+$/, '') || '/'
    return normalized === '/' || normalized === '/dashboard'
  } catch {
    const normalized = normalizeAppPathname(firstUrl).replace(/\/+$/, '') || '/'
    return normalized === '/' || normalized === '/dashboard'
  }
})

/** @type {import('vue').ComputedRef<string>} Sanitized home breadcrumb target URL */
const homeUrl = computed(() => (hasLeadingHomeItem.value ? toSafeHref(props.items[0].url, false) : withAppBasePath('/dashboard')))

/** @type {import('vue').ComputedRef<string>} Localized label for the root home breadcrumb link */
const homeLabel = computed(() => (hasLeadingHomeItem.value && props.items[0]?.title ? props.items[0].title : t('App.home')))

/** @type {import('vue').ComputedRef<Array<Record<string, any>>>} Non-root breadcrumb items following the home entry */
const filteredItems = computed(() => {
  if (!Array.isArray(props.items)) {
    return []
  }
  return hasLeadingHomeItem.value ? props.items.slice(1) : props.items
})
</script>

<template>
  <div class="page-header">
    <div>
      <h1 class="page-title">
        <div v-if="icon" :class="iconBoxClass">
          <i :class="[icon, 'text-base']"></i>
        </div>
        <span>{{ pageTitle }}</span>
      </h1>
      <p v-if="subtitle" class="page-subtitle">
        {{ subtitle }}
      </p>
      <nav class="mt-1" aria-label="Breadcrumb">
        <ol class="breadcrumb">
          <!-- Home Link -->
          <li>
            <a :href="homeUrl" class="breadcrumb-link inline-flex items-center gap-1.5">
              <i class="pi pi-home text-xs"></i>
              <span>{{ homeLabel }}</span>
            </a>
          </li>

          <!-- Dynamic Items -->
          <template v-for="(item, index) in filteredItems" :key="index">
            <li class="text-muted">/</li>
            <li>
              <a
                v-if="item.url && index < filteredItems.length - 1"
                :href="toSafeHref(item.url, false)"
                class="breadcrumb-link"
              >
                {{ item.title }}
              </a>
              <span v-else aria-current="page" class="text-ld font-medium">
                {{ item.title }}
              </span>
            </li>
          </template>

          <!-- Fallback if no items array passed -->
          <template v-if="filteredItems.length === 0">
            <li class="text-muted">/</li>
            <li>
              <span aria-current="page" class="text-ld font-medium">
                {{ pageTitle }}
              </span>
            </li>
          </template>
        </ol>
      </nav>
    </div>

    <!-- Actions Slot -->
    <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
      <slot name="actions"></slot>
    </div>
  </div>
</template>
