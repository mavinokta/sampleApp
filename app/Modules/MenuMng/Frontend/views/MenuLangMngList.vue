<script setup>
/**
 * MenuLangMngList.vue (MenuMng Multilingual Menu Titles & Language Options Editor)
 *
 * Provides a master-detail interface for managing active UI languages (`MenuMng.languages`)
 * and translating sidebar menu headers and items across all configured languages, with
 * `appMemoryCache` SWR hydration, `Site.defaultLanguage` lock protection, and snapshot concurrency.
 */
import { computed, onMounted, onUnmounted, ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { useI18n } from '@/composables/useI18n'
import { useToast } from '@/composables/useToast'
import { appMemoryCache, usePageRouter } from '@/composables/usePageRouter'
import {
  MENUMNG_API,
  buildLangMngSidebarGroups,
  normalizeMenuLanguageRows,
  readMenuMngInitState,
  resolveMenuLangLabel
} from '../utils/menumngApi'
import {
  collectAllLangMenuItems,
  isOppositeLangModeDirty,
  resolveInitialLangRows
} from '../utils/menumngTree'
import { isMenuMngCancel, menumngFetchJson, syncMenuMngCsrf } from '../utils/menumngHttp'

const { t, currentLang } = useI18n()
const { addToast: pushToast } = useToast()
const { navigateTo } = usePageRouter()

const CACHE_KEY = 'menulangmng:state'
const initData = readMenuMngInitState()
syncMenuMngCsrf(initData)
if (typeof window !== 'undefined') {
  window.vueData = null
}
const cached = appMemoryCache.get(CACHE_KEY) || {}

const DEFAULT_FALLBACK_LANGS = [
  { code: 'tr', name: { tr: 'Türkçe', en: 'Turkish', de: 'Türkisch' }, order: 1, status: 1 },
  { code: 'en', name: { tr: 'İngilizce', en: 'English', de: 'Englisch' }, order: 2, status: 1 },
  { code: 'de', name: { tr: 'Almanca', en: 'German', de: 'Deutsch' }, order: 3, status: 1 }
]

const canAction = ref(typeof initData.canAction === 'boolean' ? initData.canAction : Boolean(cached.canAction))
const defaultLanguage = ref(String(initData.defaultLanguage || cached.defaultLanguage || 'tr').toLowerCase())
const snapshotHash = ref(String(initData.snapshotHash || cached.snapshotHash || ''))
const menuTree = ref(Array.isArray(initData.menuTree) ? initData.menuTree : (cached.menuTree || []))
const allLanguages = ref(resolveInitialLangRows(initData, cached, DEFAULT_FALLBACK_LANGS, normalizeMenuLanguageRows))

const buildEditableSnapshot = () => JSON.stringify({ menuTree: menuTree.value, allLanguages: allLanguages.value })
const savedSnapshot = ref(buildEditableSnapshot())
const isDirty = computed(() => canAction.value && buildEditableSnapshot() !== savedSnapshot.value)
const activeLanguages = computed(() => allLanguages.value.filter((l) => Number(l.status) === 1 && l.code && l.code.trim() !== ''))

const groupSearch = ref('')
const activeGroupKey = ref('all')
const isSubmitting = ref(false)
const errorMsg = ref('')
const unsavedModalState = ref({ open: false, detail: '', callback: null })

/** Guards mode switches or navigation when dirty edits exist. @param {string} detail @param {Function} fn @returns {void} */
const guardUnsavedNav = (detail, fn) => {
  unsavedModalState.value = { open: true, detail, callback: fn }
}
const confirmDiscardChanges = () => {
  const cb = unsavedModalState.value.callback
  unsavedModalState.value = { open: false, detail: '', callback: null }
  if (typeof cb === 'function') {
    cb()
  }
}
const cancelDiscardChanges = () => {
  unsavedModalState.value = { open: false, detail: '', callback: null }
}

/** Checks whether a language row matches locked `Site.defaultLanguage`. @param {Record<string, any>} langRow @returns {boolean} */
const isDefaultLanguageRow = (langRow) => {
  const code = String(langRow?.code || '').trim().toLowerCase()
  return code !== '' && code === defaultLanguage.value
}

/** Saves active state snapshot into `appMemoryCache`. @returns {void} */
const saveToMemoryCache = () => {
  appMemoryCache.set(CACHE_KEY, {
    canAction: canAction.value,
    defaultLanguage: defaultLanguage.value,
    snapshotHash: snapshotHash.value,
    menuTree: JSON.parse(JSON.stringify(menuTree.value)),
    allLanguages: JSON.parse(JSON.stringify(allLanguages.value))
  })
}

if (menuTree.value.length || allLanguages.value.length) {
  saveToMemoryCache()
}

const getLangName = (lang) => resolveMenuLangLabel(lang, currentLang.value || 'tr')
const sidebarGroups = computed(() => buildLangMngSidebarGroups(menuTree.value, allLanguages.value, currentLang.value || 'tr', t))
const filteredSidebarGroups = computed(() => {
  const q = groupSearch.value.trim().toLocaleLowerCase('tr')
  if (!q) {
    return sidebarGroups.value
  }
  return sidebarGroups.value.filter((g) => g.title.toLocaleLowerCase('tr').includes(q) || g.subtitle.toLocaleLowerCase('tr').includes(q))
})
const activeGroupMeta = computed(() => sidebarGroups.value.find((g) => g.key === activeGroupKey.value) || sidebarGroups.value[0] || { title: '', subtitle: '', count: 0 })

const displayedMenuItems = computed(() => {
  const rows = []
  menuTree.value.forEach((g) => {
    if (!g.header) {
      return
    }
    if (activeGroupKey.value === 'all' || activeGroupKey.value === `group_${g.header.id}`) {
      if (!g.header.title_lang || typeof g.header.title_lang !== 'object') {
        g.header.title_lang = { tr: g.header.title || '' }
      }
      rows.push(g.header)
      ;(g.items || []).forEach((sub) => {
        if (!sub.title_lang || typeof sub.title_lang !== 'object') {
          sub.title_lang = { tr: sub.title || '' }
        }
        rows.push(sub)
      })
    }
  })
  return rows
})

/** Returns status switch lock tooltip avoiding nested ternaries. @param {Record<string, any>} langRow @returns {string} */
const languageStatusTooltip = (langRow) => {
  if (!canAction.value) {
    return t('MenuMng.readonly_reason')
  }
  return isDefaultLanguageRow(langRow) ? t('MenuMng.langmng_default_lang_locked').replace('{0}', defaultLanguage.value.toUpperCase()) : ''
}

/** Switches active sidebar filter group cleanly while guarding cross-mode dirty edits. @param {string} key @returns {void} */
const selectGroup = (key) => {
  const targetGroup = sidebarGroups.value.find((g) => g.key === key)
  const applySelect = () => {
    activeGroupKey.value = key
    errorMsg.value = ''
  }
  if (canAction.value && isOppositeLangModeDirty(savedSnapshot.value, menuTree.value, allLanguages.value, activeGroupKey.value, key)) {
    guardUnsavedNav(targetGroup?.title || '', applySelect)
    return
  }
  applySelect()
}

/** Navigates back to MenuMng hierarchy while guarding unsaved edits. @returns {void} */
const goBackToMenuMng = () => {
  if (isDirty.value) {
    guardUnsavedNav(t('MenuMng.menu_hierarchy_btn'), () => navigateTo('/menumng'))
    return
  }
  navigateTo('/menumng')
}

/** Syncs Turkish title updates back into item `title`. @param {Record<string, any>} item @param {string} code @returns {void} */
const onItemLangInput = (item, code) => {
  if (canAction.value && code === 'tr' && item.title_lang?.tr) {
    item.title = item.title_lang.tr
  }
}

/** Appends a blank language row. @returns {void} */
const addLanguageRow = () => {
  if (!canAction.value) {
    return
  }
  allLanguages.value.push({ code: '', name: { tr: '', en: '', de: '' }, order: allLanguages.value.length + 1, status: 1 })
}

/** Toggles language status when not locked as default site language. @param {Record<string, any>} langRow @returns {void} */
const toggleLanguageStatus = (langRow) => {
  if (!canAction.value || isDefaultLanguageRow(langRow)) {
    return
  }
  langRow.status = Number(langRow.status) === 1 ? 0 : 1
}

/** Toggles item status inline. @param {Record<string, any>} item @returns {void} */
const toggleItemStatus = (item) => {
  if (canAction.value) {
    item.is_active = Number(item.is_active) === 1 ? 0 : 1
  }
}

/** Removes a language row when editable and not locked. @param {number} idx @returns {void} */
const removeLanguageRow = (idx) => {
  const row = allLanguages.value[idx]
  if (!canAction.value || allLanguages.value.length <= 1 || isDefaultLanguageRow(row)) {
    return
  }
  allLanguages.value.splice(idx, 1)
}

/** Restores unsaved edits back to last saved snapshot. @returns {void} */
const resetChanges = () => {
  try {
    const parsed = JSON.parse(savedSnapshot.value)
    if (Array.isArray(parsed.menuTree)) {
      menuTree.value = parsed.menuTree
    }
    if (Array.isArray(parsed.allLanguages)) {
      allLanguages.value = parsed.allLanguages
    }
    errorMsg.value = ''
  } catch {
    fetchState(true)
  }
}

let fetchStateController = null

/** Refreshes state from server without clobbering active unsaved edits. @param {boolean} [force=false] @returns {Promise<void>} */
const fetchState = async (force = false) => {
  if (fetchStateController) {
    fetchStateController.abort()
  }
  fetchStateController = new AbortController()
  try {
    const { data } = await menumngFetchJson(MENUMNG_API.langState, { signal: fetchStateController.signal })
    if (data && data.success) {
      if (typeof data.canAction === 'boolean') {
        canAction.value = data.canAction
      }
      if (data.defaultLanguage) {
        defaultLanguage.value = String(data.defaultLanguage).toLowerCase()
      }
      if (data.snapshotHash) {
        snapshotHash.value = String(data.snapshotHash)
      }
      if (!isDirty.value || force) {
        if (Array.isArray(data.menuTree)) {
          menuTree.value = data.menuTree
        }
        if (Array.isArray(data.allLanguages) && data.allLanguages.length) {
          allLanguages.value = normalizeMenuLanguageRows(data.allLanguages)
        }
        savedSnapshot.value = buildEditableSnapshot()
        saveToMemoryCache()
      }
    }
  } catch (err) {
    if (!isMenuMngCancel(err)) {
      // Ignore background SWR refresh error
    }
  }
}

/** Saves either `languageOptions` or bulk `title_lang` translations via AJAX POST. @returns {Promise<void>} */
const handleSave = async () => {
  if (!canAction.value || isSubmitting.value) {
    return
  }
  isSubmitting.value = true
  errorMsg.value = ''
  const isLangOpt = activeGroupKey.value === 'languageOptions'
  const url = isLangOpt ? MENUMNG_API.langSaveOptions : MENUMNG_API.langSave
  const body = isLangOpt
    ? { languages: allLanguages.value }
    : {
        group_key: activeGroupKey.value,
        expected_snapshot_hash: snapshotHash.value,
        items: collectAllLangMenuItems(menuTree.value)
      }
  try {
    const { data } = await menumngFetchJson(url, { method: 'POST', body })
    if (data && data.success) {
      if (Array.isArray(data.menuTree)) {
        menuTree.value = data.menuTree
      }
      if (Array.isArray(data.allLanguages)) {
        allLanguages.value = normalizeMenuLanguageRows(data.allLanguages)
      }
      if (data.snapshotHash) {
        snapshotHash.value = String(data.snapshotHash)
      }
      savedSnapshot.value = buildEditableSnapshot()
      saveToMemoryCache()
      pushToast({ type: 'success', title: t('MenuMng.toast_success_title'), message: data.message || t(isLangOpt ? 'MenuMng.langmng_langs_saved_success' : 'MenuMng.langmng_saved_success') })
      if (isLangOpt) {
        window.dispatchEvent(new CustomEvent('menu-languages-updated', { detail: allLanguages.value }))
      }
      window.dispatchEvent(new CustomEvent('menu-tree-updated'))
    } else {
      errorMsg.value = (data && data.message) || t('MenuMng.save_error')
    }
  } catch {
    errorMsg.value = t('MenuMng.server_conn_error')
  } finally {
    isSubmitting.value = false
  }
}

const handleBeforeUnload = (event) => {
  if (isDirty.value) {
    event.preventDefault()
    event.returnValue = ''
  }
}

const handleEscapeKey = (event) => {
  if (event.key === 'Escape' && unsavedModalState.value.open) {
    cancelDiscardChanges()
  }
}

onMounted(() => {
  if (initData.flash?.error) {
    errorMsg.value = String(initData.flash.error)
    pushToast({ type: 'error', title: t('MenuMng.toast_error_title'), message: String(initData.flash.error) })
  } else if (initData.flash?.success) {
    pushToast({ type: 'success', title: t('MenuMng.toast_success_title'), message: String(initData.flash.success) })
  }
  fetchState()
  window.addEventListener('beforeunload', handleBeforeUnload)
  document.addEventListener('keydown', handleEscapeKey)
})
onUnmounted(() => {
  if (fetchStateController) {
    fetchStateController.abort()
  }
  window.removeEventListener('beforeunload', handleBeforeUnload)
  document.removeEventListener('keydown', handleEscapeKey)
})
</script>

<template>
  <div class="py-2 space-y-6 select-text">
    <PageBreadcrumb
      icon="pi pi-globe"
      :pageTitle="t('MenuMng.langmng_title')"
      :items="[{ title: t('App.home'), url: '/dashboard' }, { title: t('MenuMng.breadcrumb'), url: '/menumng' }, { title: t('MenuMng.langmng_breadcrumb') }]"
    >
      <template #actions>
        <div class="flex flex-wrap items-center gap-2.5">
          <span v-if="!canAction" class="badge-warning inline-flex items-center gap-1.5" :title="t('MenuMng.readonly_reason')">
            <i class="pi pi-lock text-xs"></i><span>{{ t('MenuMng.readonly_badge') }}</span>
          </span>
          <span v-if="canAction && isDirty" class="badge-warning animate-pulse">
            <span class="w-2 h-2 rounded-full bg-warning"></span><span>{{ t('MenuMng.langmng_unsaved_changes') }}</span>
          </span>
          <a href="/menumng" @click.prevent="goBackToMenuMng" class="btn-outline">
            <i class="pi pi-bars text-xs text-primary"></i><span>{{ t('MenuMng.menu_hierarchy_btn') }}</span>
          </a>
          <button v-if="canAction && isDirty" type="button" @click="resetChanges" class="btn-outline-sm">
            <i class="pi pi-refresh text-xs"></i><span>{{ t('MenuMng.btn_reset') }}</span>
          </button>
          <button v-if="canAction" type="button" :disabled="isSubmitting" @click="handleSave" class="btn">
            <i class="pi text-xs" :class="isSubmitting ? 'pi-spin pi-spinner' : 'pi-check'"></i>
            <span>{{ isSubmitting ? t('MenuMng.btn_saving') : t('MenuMng.langmng_save_btn') }}</span>
          </button>
        </div>
      </template>
    </PageBreadcrumb>

    <div v-if="!canAction" class="alert-info">
      <i class="pi pi-info-circle text-base shrink-0"></i><span>{{ t('MenuMng.readonly_reason') }}</span>
    </div>

    <div v-if="errorMsg" class="alert-error justify-between">
      <div class="flex items-center gap-2.5"><i class="pi pi-exclamation-triangle text-base shrink-0"></i><span>{{ errorMsg }}</span></div>
      <button type="button" @click="errorMsg = ''" :aria-label="t('MenuMng.btn_close')" class="opacity-70 hover:opacity-100 cursor-pointer"><i class="pi pi-times text-xs"></i></button>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
      <div class="lg:col-span-4 card card-body p-4 space-y-4">
        <div>
          <h3 class="text-sm font-bold text-ld mb-2 flex items-center gap-2"><i class="pi pi-globe text-primary"></i><span>{{ t('MenuMng.langmng_groups_title') }}</span></h3>
          <div class="relative">
            <i class="pi pi-search input-icon-left"></i>
            <input type="text" v-model="groupSearch" :placeholder="t('MenuMng.langmng_search_group')" :aria-label="t('MenuMng.langmng_search_group')" class="form-control pl-8 pr-8 py-2 text-xs" />
            <button v-if="groupSearch" type="button" @click="groupSearch = ''" :aria-label="t('App.reset')" class="input-icon-right hover:text-ld cursor-pointer"><i class="pi pi-times text-xs"></i></button>
          </div>
        </div>
        <div class="space-y-1.5 max-h-[calc(100vh-280px)] overflow-y-auto pr-1 custom-scrollbar">
          <button
            v-for="grp in filteredSidebarGroups"
            :key="grp.key"
            type="button"
            @click="selectGroup(grp.key)"
            :class="['w-full text-left p-3 rounded-md transition-all flex items-center justify-between border cursor-pointer', activeGroupKey === grp.key ? 'bg-lightprimary border-primary/30 text-primary font-semibold' : 'border-transparent text-ld hover:bg-lightgray/60 dark:hover:bg-darkgray/50']"
          >
            <div class="flex items-center gap-2.5 min-w-0 pr-2">
              <div :class="['w-8 h-8 rounded-md flex items-center justify-center shrink-0', grp.key === 'languageOptions' ? 'bg-lightsecondary text-secondary' : 'bg-lightprimary text-primary']"><i :class="grp.icon" class="text-xs"></i></div>
              <div class="min-w-0"><span class="block text-xs font-bold truncate">{{ grp.title }}</span><span class="block text-xs font-mono opacity-60 truncate">{{ grp.subtitle }}</span></div>
            </div>
            <span :class="activeGroupKey === grp.key ? 'badge-pill-primary' : 'badge-neutral'">{{ grp.count }}</span>
          </button>
          <div v-if="filteredSidebarGroups.length === 0" class="empty-state"><i class="pi pi-inbox text-2xl opacity-50"></i><p>{{ t('App.no_records') }}</p></div>
        </div>
      </div>

      <div class="lg:col-span-8 space-y-6">
        <div class="card card-body p-5 flex flex-wrap items-center justify-between gap-3">
          <div>
            <div class="flex items-center gap-2"><span class="badge-primary font-mono">{{ activeGroupMeta.subtitle }}</span><span v-if="isDirty" class="badge-warning">{{ t('MenuMng.editing_badge') }}</span></div>
            <h2 class="text-lg font-bold text-ld mt-1">{{ activeGroupMeta.title }}</h2>
          </div>
          <div class="flex items-center gap-2">
            <button v-if="canAction && activeGroupKey === 'languageOptions'" type="button" @click="addLanguageRow" class="btn-sm"><i class="pi pi-plus text-xs"></i><span>{{ t('MenuMng.langmng_add_lang_btn') }}</span></button>
            <span class="badge-neutral font-mono">{{ activeGroupMeta.count }}</span>
          </div>
        </div>

        <div v-if="activeGroupKey === 'languageOptions'" class="card overflow-hidden p-0">
          <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm text-ld">
              <thead>
                <tr class="table-header-row">
                  <th class="w-12 px-4 py-3.5 text-center">#</th>
                  <th class="w-36 px-4 py-3.5">{{ t('MenuMng.langmng_col_code') }}</th>
                  <th class="w-24 px-4 py-3.5 text-center">{{ t('MenuMng.langmng_col_order') }}</th>
                  <th class="w-28 px-4 py-3.5 text-center">{{ t('MenuMng.langmng_col_status') }}</th>
                  <th class="px-4 py-3.5">{{ t('MenuMng.langmng_col_translations') }}</th>
                  <th v-if="canAction" class="w-20 px-4 py-3.5 text-right">{{ t('MenuMng.langmng_col_action') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-border dark:divide-darkborder">
                <tr v-for="(langRow, idx) in allLanguages" :key="idx" class="table-row align-top">
                  <td class="px-4 py-4 text-center font-mono text-xs text-muted pt-5">{{ idx + 1 }}</td>
                  <td class="px-4 py-4 space-y-1.5">
                    <input type="text" v-model="langRow.code" :disabled="!canAction || isDefaultLanguageRow(langRow)" maxlength="5" :placeholder="t('MenuMng.langmng_placeholder_lang_code')" :aria-label="t('MenuMng.langmng_col_code')" :title="!canAction ? t('MenuMng.readonly_reason') : ''" class="form-control w-full font-mono lowercase text-xs" />
                    <span v-if="isDefaultLanguageRow(langRow)" class="badge-primary"><i class="pi pi-lock text-xs"></i><span>{{ t('MenuMng.langmng_default_badge') }}</span></span>
                  </td>
                  <td class="px-4 py-4 text-center"><input type="number" min="1" max="9999" v-model.number="langRow.order" :disabled="!canAction" :aria-label="t('MenuMng.langmng_col_order')" :title="!canAction ? t('MenuMng.readonly_reason') : ''" class="form-control w-16 text-center font-mono mx-auto text-xs" /></td>
                  <td class="px-4 py-4 text-center pt-4">
                    <button type="button" role="switch" :aria-checked="Number(langRow.status) === 1" :aria-label="`${langRow.code} — ${t('MenuMng.langmng_col_status')}`" :disabled="!canAction || isDefaultLanguageRow(langRow)" :title="languageStatusTooltip(langRow)" @click="toggleLanguageStatus(langRow)" :class="[Number(langRow.status) === 1 ? 'badge-success' : 'badge-neutral', canAction && !isDefaultLanguageRow(langRow) ? 'cursor-pointer' : 'cursor-not-allowed opacity-80']">
                      <span :class="Number(langRow.status) === 1 ? 'bg-success' : 'bg-darklink'" class="w-1.5 h-1.5 rounded-full"></span>
                      <span>{{ Number(langRow.status) === 1 ? t('App.active') : t('App.passive') }}</span>
                    </button>
                  </td>
                  <td class="px-4 py-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                      <div class="flex items-center gap-2"><span class="w-10 text-xs font-mono font-bold text-muted uppercase">TR:</span><input type="text" v-model="langRow.name.tr" :disabled="!canAction" maxlength="100" :placeholder="t('MenuMng.langmng_placeholder_lang_name')" class="form-control w-full text-xs" /></div>
                      <div class="flex items-center gap-2"><span class="w-10 text-xs font-mono font-bold text-muted uppercase">EN:</span><input type="text" v-model="langRow.name.en" :disabled="!canAction" maxlength="100" :placeholder="t('MenuMng.langmng_placeholder_lang_name')" class="form-control w-full text-xs" /></div>
                      <div class="flex items-center gap-2"><span class="w-10 text-xs font-mono font-bold text-muted uppercase">DE:</span><input type="text" v-model="langRow.name.de" :disabled="!canAction" maxlength="100" :placeholder="t('MenuMng.langmng_placeholder_lang_name')" class="form-control w-full text-xs" /></div>
                    </div>
                  </td>
                  <td v-if="canAction" class="px-4 py-4 text-right whitespace-nowrap">
                    <div class="table-actions">
                      <button v-if="allLanguages.length > 1 && !isDefaultLanguageRow(langRow)" type="button" @click="removeLanguageRow(idx)" class="btn-action-delete" :title="t('MenuMng.btn_delete')" :aria-label="`${t('MenuMng.btn_delete')}: ${langRow.code}`"><i class="pi pi-trash text-xs"></i></button>
                      <span v-else-if="isDefaultLanguageRow(langRow)" class="text-muted text-xs" :title="t('MenuMng.langmng_default_lang_locked').replace('{0}', defaultLanguage.toUpperCase())"><i class="pi pi-lock text-xs"></i></span>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="canAction" class="form-actions px-5 py-4 border-t border-ld bg-lightgray/50 dark:bg-darkgray/40">
            <button v-if="isDirty" type="button" @click="resetChanges" class="btn-outline-sm"><i class="pi pi-refresh text-xs"></i><span>{{ t('MenuMng.btn_reset') }}</span></button>
            <button type="button" :disabled="isSubmitting" @click="handleSave" class="btn"><i class="pi text-xs" :class="isSubmitting ? 'pi-spin pi-spinner' : 'pi-check'"></i><span>{{ isSubmitting ? t('MenuMng.btn_saving') : t('MenuMng.langmng_save_btn') }}</span></button>
          </div>
        </div>

        <div v-else class="card overflow-hidden p-0">
          <div class="overflow-x-auto">
            <table class="w-full border-collapse text-left text-sm text-ld">
              <thead>
                <tr class="table-header-row">
                  <th class="w-12 px-4 py-3.5 text-center">#</th>
                  <th class="w-64 px-4 py-3.5">{{ t('MenuMng.langmng_col_item') }}</th>
                  <th class="w-28 px-4 py-3.5 text-center">{{ t('MenuMng.langmng_col_type') }}</th>
                  <th class="w-24 px-4 py-3.5 text-center">{{ t('MenuMng.langmng_col_status') }}</th>
                  <th class="px-4 py-3.5">{{ t('MenuMng.langmng_col_titles') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-border dark:divide-darkborder">
                <tr v-if="displayedMenuItems.length === 0"><td colspan="5" class="px-4 py-12 text-center text-muted text-xs">{{ t('MenuMng.langmng_empty_group') }}</td></tr>
                <tr v-else v-for="(item, idx) in displayedMenuItems" :key="item.id" :class="['table-row align-top', Number(item.is_header) === 1 ? 'bg-lightprimary/30' : '']">
                  <td class="px-4 py-4 text-center font-mono text-xs text-muted pt-5">{{ idx + 1 }}</td>
                  <td class="px-4 py-4">
                    <div class="flex items-start gap-2.5" :class="{ 'pl-4': Number(item.is_header) === 0 }">
                      <div :class="['w-8 h-8 rounded-md flex items-center justify-center shrink-0 mt-0.5', Number(item.is_header) === 1 ? 'bg-lightprimary text-primary' : 'bg-lightgray dark:bg-darkgray text-muted']"><i :class="Number(item.is_header) === 1 ? 'pi pi-bars text-xs' : 'pi pi-link text-xs'"></i></div>
                      <div class="min-w-0">
                        <div class="font-bold text-xs text-ld truncate">{{ item.title_lang?.[String(currentLang || 'tr').toLowerCase()] || item.title_lang?.tr || item.title }}</div>
                        <div class="text-xs font-mono text-muted truncate mt-0.5">{{ item.route_path || `— (${t('MenuMng.level_main_header')})` }}</div>
                      </div>
                    </div>
                  </td>
                  <td class="px-4 py-4 text-center pt-5"><span :class="Number(item.is_header) === 1 ? 'badge-primary' : 'badge-neutral'">{{ Number(item.is_header) === 1 ? t('MenuMng.level_main_header') : t('MenuMng.level_sub_link') }}</span></td>
                  <td class="px-4 py-4 text-center pt-4">
                    <button type="button" role="switch" :aria-checked="Number(item.is_active) === 1" :aria-label="`${item.title} — ${t('MenuMng.langmng_col_status')}`" :disabled="!canAction" :title="!canAction ? t('MenuMng.readonly_reason') : ''" @click="toggleItemStatus(item)" :class="[Number(item.is_active) === 1 ? 'badge-success' : 'badge-neutral', canAction ? 'cursor-pointer' : 'cursor-default']">
                      <span :class="Number(item.is_active) === 1 ? 'bg-success' : 'bg-darklink'" class="w-1.5 h-1.5 rounded-full"></span>
                      <span>{{ Number(item.is_active) === 1 ? t('App.active') : t('App.passive') }}</span>
                    </button>
                  </td>
                  <td class="px-4 py-4">
                    <div class="space-y-2">
                      <div v-for="lang in activeLanguages" :key="lang.code" class="flex items-center gap-2">
                        <span class="w-14 px-2 py-1 rounded-md bg-lightgray dark:bg-darkgray text-xs font-mono font-bold text-center uppercase text-ld shrink-0">{{ lang.code }}</span>
                        <input type="text" v-model="item.title_lang[lang.code]" :disabled="!canAction" maxlength="255" @input="onItemLangInput(item, lang.code)" :placeholder="`${getLangName(lang)} (${lang.code.toUpperCase()})...`" class="form-control w-full text-xs" />
                      </div>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="canAction" class="form-actions px-5 py-4 border-t border-ld bg-lightgray/50 dark:bg-darkgray/40">
            <button v-if="isDirty" type="button" @click="resetChanges" class="btn-outline-sm"><i class="pi pi-refresh text-xs"></i><span>{{ t('MenuMng.btn_reset') }}</span></button>
            <button type="button" :disabled="isSubmitting" @click="handleSave" class="btn"><i class="pi text-xs" :class="isSubmitting ? 'pi-spin pi-spinner' : 'pi-check'"></i><span>{{ isSubmitting ? t('MenuMng.btn_saving') : t('MenuMng.langmng_save_btn') }}</span></button>
          </div>
        </div>
      </div>
    </div>

    <Teleport to="body">
      <div v-if="unsavedModalState.open" role="dialog" aria-modal="true" :aria-label="t('MenuMng.unsaved_changes_title')" @click.self="cancelDiscardChanges" class="modal-backdrop">
        <div class="modal-card max-w-md w-full p-6 space-y-5">
          <div class="flex items-start gap-4">
            <div class="section-icon-box-warning w-12 h-12 shrink-0"><i class="pi pi-exclamation-triangle text-xl"></i></div>
            <div class="flex-1 min-w-0">
              <h3 class="text-base font-bold text-ld">{{ t('MenuMng.unsaved_changes_title') }}</h3>
              <p class="mt-1.5 text-xs text-muted leading-relaxed">{{ t('MenuMng.unsaved_changes_desc') }}</p>
              <p v-if="unsavedModalState.detail" class="mt-2 font-mono text-xs text-primary font-semibold truncate">{{ unsavedModalState.detail }}</p>
            </div>
          </div>
          <div class="form-actions">
            <button type="button" @click="cancelDiscardChanges" class="btn-outline"><i class="pi pi-arrow-left text-xs"></i><span>{{ t('MenuMng.stay_on_form') }}</span></button>
            <button type="button" @click="confirmDiscardChanges" class="btn"><i class="pi pi-check text-xs"></i><span>{{ t('MenuMng.discard_and_continue') }}</span></button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>
