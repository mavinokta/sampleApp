<script setup>
/**
 * App.vue — Root Vue 3 MPA Application Shell & Async Module View Dispatcher
 *
 * Dynamically discovers all module `Frontend/views` Vue components and falls
 * back to `<ZeroBuildHtmlFallback>` when an unbuilt module view is requested.
 */
import { computed, defineAsyncComponent, h, onMounted } from 'vue'
import ThemeProvider from './components/layout/ThemeProvider.vue'
import SidebarProvider from './components/layout/SidebarProvider.vue'
import AdminLayout from './components/layout/AdminLayout.vue'
import ZeroBuildHtmlFallback from './components/common/ZeroBuildHtmlFallback.vue'
import { initPageRouter, usePageRouter } from './composables/usePageRouter'

// Auto-discover all module views dynamically (100% Plug & Play, Zero Hardcoded Module Maps)
const viewModules = {
  ...import.meta.glob('../../app/Modules/*/Frontend/views/**/*.vue')
}

// Build a lowercase lookup map -> module loader function & cache async components
const viewLookup = {}
const asyncComponentCache = {}

Object.keys(viewModules).forEach((filePath) => {
  const fileName = filePath.split('/').pop().replace(/\.vue$/i, '')
  viewLookup[fileName.toLowerCase()] = {
    name: fileName,
    loader: viewModules[filePath]
  }
})

/**
 * Returns the compiled Vue 3 async component if present in the bundle (Vue 3 MPA view).
 * If an admin added a new module on the server WITHOUT running `npm run build`
 * (or the module only has HTML + Alpine.js views), automatically falls back to
 * `<ZeroBuildHtmlFallback>` which renders the module's HTML+Alpine view inside `<AdminLayout>`.
 *
 * @param {string} viewName Resolved PascalCase view component identifier
 * @returns {import('vue').Component} Async Vue component or fallback wrapper
 */
const getAsyncView = (viewName) => {
  const key = String(viewName || '').toLowerCase()
  const entry = viewLookup[key]

  if (!entry) {
    return {
      render() {
        return h(ZeroBuildHtmlFallback, { viewName: String(viewName || '') })
      }
    }
  }

  if (!asyncComponentCache[entry.name]) {
    asyncComponentCache[entry.name] = defineAsyncComponent({
      loader: entry.loader,
      errorComponent: {
        render() {
          return h(ZeroBuildHtmlFallback, { viewName: entry.name })
        }
      },
      timeout: 15000
    })
  }

  return asyncComponentCache[entry.name]
}

const {
  currentModule: module,
  currentPage: page,
  currentComponent: explicitComponent,
  routeKey
} = usePageRouter()

/**
 * Resolve the target Vue component name dynamically from server-declared `window.vueComponent`
 * or standard PascalCase module/page naming conventions (`{Mod}{Page}`, `{Mod}Form`, `{Mod}List`, `{Mod}View`, `{Mod}Panel`).
 *
 * @param {string} rawMod          Active module key
 * @param {string} rawPage         Active sub-page action
 * @param {string} rawExplicitComp Explicit `window.vueComponent` override
 * @returns {string} Matched Vue component basename
 */
const resolveViewName = (rawMod, rawPage, rawExplicitComp) => {
  if (rawExplicitComp) {
    return String(rawExplicitComp)
  }
  if (typeof window !== 'undefined' && window.vueComponent) {
    return String(window.vueComponent)
  }

  const mod = String(rawMod || 'dashboard').trim().toLowerCase()
  const pg = String(rawPage || 'list').trim().toLowerCase()

  const candidates = [
    `${mod}${pg}`,
    ...(pg === 'add' || pg === 'edit' ? [`${mod}form`] : []),
    `${mod}list`,
    `${mod}view`,
    `${mod}panel`,
    mod
  ]

  for (const candidate of candidates) {
    if (viewLookup[candidate]) {
      return viewLookup[candidate].name
    }
  }

  return `${mod}${pg}`
}

const activeViewComponent = computed(() => {
  return getAsyncView(resolveViewName(module.value, page.value, explicitComponent.value))
})

onMounted(() => {
  initPageRouter()
})
</script>

<template>
  <ThemeProvider>
    <SidebarProvider>
      <AdminLayout>
        <div :key="`${module}-${page}-${routeKey}`">
          <component :is="activeViewComponent" />
        </div>
      </AdminLayout>
    </SidebarProvider>
  </ThemeProvider>
</template>
