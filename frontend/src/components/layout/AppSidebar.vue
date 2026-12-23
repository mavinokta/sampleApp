<script setup>
/**
 * AppSidebar.vue (Database-Driven Collapsible Navigation Sidebar)
 *
 * Renders the user-authorized sidebar groups and child links hydrated via
 * `window.__MENU_GROUPS__` and refreshed dynamically via `/menumng/api`.
 */
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useSidebar } from '@/composables/useSidebar'
import { usePageRouter, navigateTo } from '@/composables/usePageRouter'
import { useI18n } from '@/composables/useI18n'
import httpClient from '@/utils/httpClient'
import { normalizeAppPathname, withAppBasePath } from '@/utils/globalCsrf'
import {
  mapToPrimeIcon,
  getGroupBtnClass,
  getGroupIconClass,
  getSubItemBtnClass,
  getSubItemIconClass
} from '@/utils/sidebarTheme'

const { t, currentLang } = useI18n()
const { isMobileOpen } = useSidebar()
const { currentPath: reactiveCurrentPath } = usePageRouter()

const openGroups = ref({})
const siteCfg = ref(typeof window !== 'undefined' ? (window.__SITE_SETTINGS__ || {}) : {})

/**
 * Checks whether a sidebar route path matches the best active path for the current location.
 *
 * @param {string} path Candidate menu path
 * @returns {boolean} True when the route is active
 */
const isActive = (path) => {
  if (path === null || path === undefined || path === '#') {
    return false
  }
  const checkPath = normalizeAppPathname(String(path)).replace(/\/$/, '')
  const matched = bestMatchedPath.value
  if (matched === null) {
    return false
  }
  if (checkPath === matched) {
    return true
  }
  return (matched === '' || matched === '/dashboard') && (checkPath === '' || checkPath === '/dashboard')
}

/**
 * Checks whether any item or root link inside a group matches the active path.
 *
 * @param {Record<string, any>} group Normalized menu group object
 * @returns {boolean} True when the group is active
 */
const isGroupActive = (group) => {
  if (group.items && group.items.length > 0) {
    return group.items.some((item) => isActive(item.path))
  }
  return isActive(group.route_path || '/')
}

/**
 * Resolves a localized label from a `title_lang` dictionary with trilingual fallback.
 *
 * @param {Record<string, string>|null|undefined} titleLang Localized titles map
 * @param {string} fallback Default title when translation is absent
 * @returns {string} Display label
 */
const resolveMenuLabel = (titleLang, fallback) => {
  const loc = String(currentLang.value || 'tr').toLowerCase()
  if (titleLang && typeof titleLang === 'object') {
    const candidates = [titleLang[loc], titleLang.tr, titleLang.en, titleLang.de]
    for (const candidate of candidates) {
      const val = String(candidate || '').trim()
      if (val !== '') {
        return val
      }
    }
  }
  return fallback
}

/**
 * Ensures sidebar navigation targets are safe internal paths (preventing `javascript:` or protocol-relative URLs).
 *
 * @param {string|null|undefined} rawPath Candidate route path
 * @param {string} [fallback='/'] Fallback path when empty or unsafe
 * @returns {string} Safe internal path starting with `/`
 */
const toSafeInternalPath = (rawPath, fallback = '/') => {
  const clean = String(rawPath || '').trim()
  if (!clean) {
    return fallback
  }
  return clean.startsWith('/') && !clean.startsWith('//') ? clean : fallback
}

/**
 * Normalizes raw menu groups into localized reactive sidebar descriptors.
 *
 * @param {Array<Record<string, any>>} groups Raw menu tree groups
 * @returns {Array<Record<string, any>>} Normalized sidebar groups
 */
const normalizeMenuGroups = (groups) => {
  if (!Array.isArray(groups)) {
    return []
  }
  return groups.map((group) => {
    if (group.items && group.items.length > 0) {
      return {
        title: resolveMenuLabel(group.title_lang, group.title),
        title_lang: group.title_lang || {},
        icon: group.icon,
        color: group.color || 'brand',
        route_path: group.route_path ? toSafeInternalPath(group.route_path, '') : '',
        section: group.section || t('App.header.admin_panel'),
        items: group.items.map((item) => ({
          name: resolveMenuLabel(item.title_lang, item.name),
          title_lang: item.title_lang || {},
          path: toSafeInternalPath(item.path, '/'),
          icon: item.icon || 'pi pi-circle',
          icon_color: item.icon_color || '',
          color: item.color || group.color || 'brand'
        }))
      }
    }
    return {
      title: resolveMenuLabel(group.title_lang, group.title),
      title_lang: group.title_lang || {},
      icon: group.icon,
      color: group.color || 'brand',
      route_path: toSafeInternalPath(group.route_path, '/'),
      section: group.section || t('App.header.admin_panel'),
      items: []
    }
  })
}

const rawMenuGroups = ref(normalizeMenuGroups(window.__MENU_GROUPS__ || []))
const formattedMenuGroups = computed(() => rawMenuGroups.value)

/**
 * Resolves the exact or longest segment-prefix matching menu path so module sub-routes
 * (e.g. `/medlax/sessions`, `/medlax/licenses`) keep their parent module menu item active.
 */
const bestMatchedPath = computed(() => {
  const currentPath = normalizeAppPathname(reactiveCurrentPath.value || window.location.pathname).replace(/\/$/, '')
  const candidates = []
  formattedMenuGroups.value.forEach((group) => {
    if (group.items && group.items.length > 0) {
      group.items.forEach((item) => {
        if (item.path && item.path !== '#') {
          candidates.push(normalizeAppPathname(String(item.path)).replace(/\/$/, ''))
        }
        if (item.subItems && item.subItems.length > 0) {
          item.subItems.forEach((sub) => {
            if (sub.path && sub.path !== '#') {
              candidates.push(normalizeAppPathname(String(sub.path)).replace(/\/$/, ''))
            }
          })
        }
      })
    } else if (group.route_path && group.route_path !== '#') {
      candidates.push(normalizeAppPathname(String(group.route_path)).replace(/\/$/, ''))
    }
  })

  let best = null
  for (const cand of candidates) {
    if (currentPath === cand
      || ((currentPath === '' || currentPath === '/dashboard') && (cand === '' || cand === '/dashboard'))
    ) {
      return cand
    }
    if (cand !== '' && currentPath.startsWith(cand + '/')) {
      if (best === null || cand.length > best.length) {
        best = cand
      }
    }
  }
  return best
})

/**
 * Expands the accordion group matching the currently active route.
 *
 * @returns {void}
 */
const initOpenAccordions = () => {
  let activeGroupIdx = -1

  formattedMenuGroups.value.forEach((group, gIdx) => {
    let groupHasActive = false
    if (group.items && group.items.length > 0) {
      group.items.forEach((item) => {
        if (isActive(item.path)) {
          groupHasActive = true
        }
        if (item.subItems && item.subItems.length > 0) {
          item.subItems.forEach((sub) => {
            if (isActive(sub.path)) {
              groupHasActive = true
            }
          })
        }
      })
    } else if (isActive(group.route_path || '/')) {
      groupHasActive = true
    }

    if (groupHasActive) {
      activeGroupIdx = gIdx
    }
  })

  const newOpenGroups = {}
  formattedMenuGroups.value.forEach((group, gIdx) => {
    if (group.items && group.items.length > 0) {
      newOpenGroups[gIdx] = gIdx === activeGroupIdx
    } else {
      newOpenGroups[gIdx] = false
    }
  })
  openGroups.value = newOpenGroups
}

watch(reactiveCurrentPath, () => {
  initOpenAccordions()
  isMobileOpen.value = false
})

/**
 * Toggles a single accordion group while collapsing sibling groups.
 *
 * @param {number} index Menu group index
 * @returns {void}
 */
const toggleGroup = (index) => {
  const isCurrentlyOpen = openGroups.value[index] === true
  const newOpenGroups = {}
  formattedMenuGroups.value.forEach((_, gIdx) => {
    newOpenGroups[gIdx] = gIdx === index ? !isCurrentlyOpen : false
  })
  openGroups.value = newOpenGroups
}

/**
 * Fetches updated authorized menu items from `/menumng/api` and refreshes accordion state.
 *
 * @returns {Promise<void>}
 */
const loadDynamicMenu = async () => {
  try {
    const { data } = await httpClient.get(withAppBasePath('/menumng/api'))
    if (data?.success && Array.isArray(data.menuGroups)) {
      rawMenuGroups.value = normalizeMenuGroups(data.menuGroups)
      window.__MENU_GROUPS__ = data.menuGroups
    }
  } catch {
    // Ignore background sidebar refresh error
  } finally {
    initOpenAccordions()
  }
}

/**
 * Synchronizes reactive sidebar brand title and icon when `site-settings-updated` fires.
 *
 * @param {CustomEvent} event Browser custom event carrying updated site settings
 * @returns {void}
 */
const handleSiteSettingsUpdated = (event) => {
  if (event?.detail && typeof event.detail === 'object') {
    siteCfg.value = { ...siteCfg.value, ...event.detail }
  }
}

/**
 * Resolves the active landing or host-profile site title from global layout settings.
 *
 * @returns {string} Active project title
 */
const sidebarSiteTitle = computed(() => {
  const cfgTitle = String(siteCfg.value?.siteTitle || '').trim()
  return cfgTitle !== '' ? cfgTitle : t('App.fallback_brand.title')
})

/**
 * Resolves the normalized PrimeIcons class for the active landing or host-profile brand.
 *
 * @returns {string} PrimeIcons class string
 */
const sidebarBrandIcon = computed(() => {
  const rawIcon = siteCfg.value?.brandIcon || ''
  return mapToPrimeIcon(rawIcon, 'pi pi-th-large')
})

onMounted(() => {
  initOpenAccordions()
  if (rawMenuGroups.value.length === 0) {
    loadDynamicMenu()
  }
  window.addEventListener('menu-tree-updated', loadDynamicMenu)
  window.addEventListener('site-settings-updated', handleSiteSettingsUpdated)
})

onUnmounted(() => {
  window.removeEventListener('menu-tree-updated', loadDynamicMenu)
  window.removeEventListener('site-settings-updated', handleSiteSettingsUpdated)
})
</script>

<template>
  <aside
    :class="[
      'fixed inset-y-0 left-0 z-30 w-64 bg-white dark:bg-dark border-r border-ld transform transition-transform duration-200 ease-in-out lg:static lg:inset-auto lg:h-full pt-16 lg:pt-0 flex flex-col font-sans shrink-0',
      {
        'translate-x-0': isMobileOpen,
        '-translate-x-full lg:translate-x-0': !isMobileOpen
      }
    ]"
  >
    <!-- Scrollable Navigation Area -->
    <div class="flex-1 overflow-y-auto overflow-x-hidden min-h-0 p-4 space-y-1 custom-scrollbar">
      <nav class="space-y-1">
        <template v-if="formattedMenuGroups.length > 0">
          <template v-for="(group, gIndex) in formattedMenuGroups" :key="gIndex">
            <div class="space-y-1">
              <!-- Collapsible Group Header Button -->
              <button
                v-if="group.items && group.items.length > 0"
                type="button"
                @click="toggleGroup(gIndex)"
                :aria-expanded="!!openGroups[gIndex]"
                :class="[
                  'group w-full flex items-center justify-between px-3 py-2.5 rounded-md text-sm font-medium transition-all duration-200 ease-in-out cursor-pointer',
                  getGroupBtnClass(group.color, isGroupActive(group))
                ]"
              >
                <div class="flex items-center gap-3 min-w-0">
                  <i :class="[mapToPrimeIcon(group.icon), getGroupIconClass(group.color, isGroupActive(group)), 'transition-colors duration-200']" class="text-sm shrink-0"></i>
                  <span class="truncate">{{ group.title }}</span>
                </div>
                <i
                  class="pi pi-chevron-down text-xs transition-all duration-200 shrink-0"
                  :class="[isGroupActive(group) ? 'text-white' : 'text-muted group-hover:text-primary', { 'rotate-180': !!openGroups[gIndex] }]"
                ></i>
              </button>

              <!-- Collapsible Submenu Child Items -->
              <div
                v-if="group.items && group.items.length > 0"
                v-show="!!openGroups[gIndex]"
                class="mt-1 space-y-1 ml-3.5 pl-3 border-l border-ld"
              >
                <a
                  v-for="(item, iIndex) in group.items"
                  :key="iIndex"
                  :href="withAppBasePath(item.path)"
                  :aria-current="isActive(item.path) ? 'page' : undefined"
                  :class="[
                    'group flex items-center gap-3 px-3 py-2 rounded-md text-sm transition-colors duration-200',
                    getSubItemBtnClass(item.color || group.color, isActive(item.path))
                  ]"
                >
                  <i
                    :class="[
                      mapToPrimeIcon(item.icon, 'pi pi-circle'),
                      getSubItemIconClass(item.color || group.color, isActive(item.path)),
                      'text-xs shrink-0 transition-colors duration-200'
                    ]"
                  ></i>
                  <span class="truncate">{{ item.name }}</span>
                </a>
              </div>

              <!-- Single Top-Level Route Link -->
              <a
                v-else
                :href="withAppBasePath(group.route_path || '/')"
                :aria-current="isActive(group.route_path || '/') ? 'page' : undefined"
                :class="[
                  'group flex items-center gap-3 px-3 py-2.5 rounded-md text-sm font-medium transition-all duration-200 ease-in-out',
                  getGroupBtnClass(group.color, isActive(group.route_path || '/'))
                ]"
              >
                <i :class="[mapToPrimeIcon(group.icon), getGroupIconClass(group.color, isActive(group.route_path || '/')), 'transition-colors duration-200']" class="text-sm shrink-0"></i>
                <span class="truncate">{{ group.title }}</span>
              </a>
            </div>
          </template>
        </template>
        <!-- Fallback Navigation if database menu is empty -->
        <div v-else>
          <a
            :href="withAppBasePath('/dashboard')"
            :aria-current="isActive('/dashboard') ? 'page' : undefined"
            @click.prevent="navigateTo('/dashboard')"
            :class="[
              'group flex items-center gap-3 px-3 py-2.5 rounded-md text-sm font-medium transition-all duration-200 ease-in-out',
              getGroupBtnClass('brand', isActive('/dashboard'))
            ]"
          >
            <i :class="['pi pi-th-large text-sm shrink-0 transition-colors duration-200', getGroupIconClass('brand', isActive('/dashboard'))]"></i>
            <span class="truncate">{{ t('App.dashboard') }}</span>
          </a>
        </div>
      </nav>
    </div>

    <!-- Bottom Brand Footer Bar -->
    <div class="p-3.5 border-t border-ld bg-lightgray dark:bg-darkgray/20 shrink-0">
      <a
        :href="withAppBasePath('/dashboard')"
        @click.prevent="navigateTo('/dashboard')"
        class="flex items-center gap-2.5 text-xs font-bold text-ld hover:text-primary transition-colors min-w-0"
      >
        <span class="w-6 h-6 rounded-md bg-lightprimary text-primary border border-primary/20 flex items-center justify-center shrink-0">
          <i :class="sidebarBrandIcon" class="text-xs"></i>
        </span>
        <span class="truncate">{{ sidebarSiteTitle }}</span>
      </a>
    </div>
  </aside>
</template>
