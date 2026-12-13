<script setup>
/**
 * ============================================================================
 * ModuleMng — Module Edit Workspace (`ModuleMngEditPanel.vue`)
 * ============================================================================
 * Sibling sub-panel rendered inside `ModuleMngView.vue` with clean TailwindAdmin parity.
 */
import { useI18n } from '@/composables/useI18n'
import { navigateTo } from '@/composables/usePageRouter'
import {
  PRESET_ICONS,
  PRESET_COLORS,
  PREVIEW_LINKS,
  ADDTAB_CARDS,
  buildAppUrl,
  buildVersionMetaRows,
  applyFactoryDefaultsToEditModal
} from '../utils/modulemngApi'
import ModuleMngEditSystemPanel from './ModuleMngEditSystemPanel.vue'

const { t } = useI18n()

const props = defineProps({
  editModal: {
    type: Object,
    required: true
  },
  permUsersModal: {
    type: Object,
    required: true
  },
  busyKey: {
    type: String,
    default: ''
  },
  canAction: {
    type: Boolean,
    default: false
  },
  canViewDetails: {
    type: Boolean,
    default: false
  },
  isSuperadmin: {
    type: Boolean,
    default: false
  },
  baseUrl: {
    type: String,
    default: ''
  },
  canAccessMenuMng: {
    type: Boolean,
    default: false
  },
  canAccessRoleMng: {
    type: Boolean,
    default: false
  },
  canAccessUserMng: {
    type: Boolean,
    default: false
  }
})

/**
 * Checks whether the current operator can disable or uninstall protected modules.
 *
 * @param {string} modKey Target module key
 * @returns {boolean} True when action is permitted
 */
function canControlProtected(modKey) {
  if (!props.canAction) {
    return false
  }
  if (props.isSuperadmin) {
    return true
  }
  const norm = String(modKey || '').toLowerCase()
  return norm !== 'auditmng' && norm !== 'taskqueuemng'
}

const emit = defineEmits([
  'close',
  'set-subtab',
  'toggle-status',
  'open-uninstall',
  'save-info',
  'toggle-feature',
  'sync-module',
  'open-settings-tab',
  'open-perm-users',
  'close-perm-users',
  'search-perm-users',
  'fetch-perm-users',
  'revoke-perm-user'
])

/**
 * Resolves display subtitle text for an AddTab integration card.
 *
 * @param {Record<string, any>} tCard AddTab card descriptor
 * @param {Record<string, any>} editModal Edit workspace state
 * @returns {string} Subtitle string
 */
function resolveAddTabTargetText(tCard, editModal) {
  if (tCard.titlesKey && editModal.capabilities?.[tCard.titlesKey]?.length) {
    return editModal.capabilities[tCard.titlesKey].join(', ')
  }
  if (tCard.targetKey) {
    return t(tCard.targetKey)
  }
  return ''
}

/**
 * Resolves the target URL for an AddTab integration card navigation link.
 *
 * @param {Record<string, any>} tCard AddTab card descriptor
 * @param {Record<string, any>} editModal Edit workspace state
 * @returns {string} Target route path
 */
function resolveAddTabHref(tCard, editModal) {
  const firstTab = (tCard.tabHrefPfx && tCard.firstKey) ? editModal.capabilities?.[tCard.firstKey] : ''
  if (firstTab) {
    return tCard.tabHrefPfx + encodeURIComponent(firstTab)
  }
  return tCard.baseHref
}

/**
 * Checks whether the current operator can navigate to a sibling target module from an AddTab card.
 *
 * @param {Record<string, any>} tCard AddTab card descriptor
 * @returns {boolean} True when allowed
 */
function canNavigateAddTab(tCard) {
  if (tCard.feature === 'usermng') {
    return props.canAccessUserMng
  }
  if (tCard.feature === 'menu') {
    return props.canAccessMenuMng
  }
  return true
}
</script>

<template>
  <div class="space-y-6">
    <!-- Top Header & Quick Action Bar -->
    <div class="card card-body p-5 sm:p-6 space-y-5">
      <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div class="flex items-start sm:items-center gap-4">
          <button type="button" @click="emit('close')" class="btn-outline-sm shrink-0">
            <i class="pi pi-arrow-left text-xs"></i>
            <span>{{ t('ModuleMng.back_to_list_btn') }}</span>
          </button>
          <div class="w-12 h-12 rounded-md bg-lightprimary text-primary flex items-center justify-center border border-primary/20 shrink-0">
            <i :class="(editModal.icon || 'pi pi-box') + ' text-lg'"></i>
          </div>
          <div>
            <div class="flex items-center gap-2 flex-wrap">
              <h2 class="text-base font-bold text-ld">{{ editModal.title || editModal.name }}</h2>
              <span class="badge-neutral font-mono">v{{ editModal.version }}</span>
              <span class="badge-primary font-mono">app/Modules/{{ editModal.name }}</span>
              <span v-if="editModal.isCore" class="badge-warning">
                <i class="pi pi-lock text-xs mr-0.5"></i> {{ t('ModuleMng.core_badge') }}
              </span>
            </div>
            <p class="text-xs text-muted mt-1">{{ editModal.description || t('ModuleMng.edit_modal_subtitle') }}</p>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
          <button
            v-if="!editModal.isCore && canAction && (!editModal.enabled || canControlProtected(editModal.key))"
            type="button"
            @click="emit('toggle-status', editModal.key, !editModal.enabled)"
            :class="editModal.enabled ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'"
            class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-md border text-xs font-bold transition cursor-pointer"
          >
            <span :class="editModal.enabled ? 'bg-success' : 'bg-darklink'" class="w-2 h-2 rounded-full"></span>
            <span>{{ editModal.enabled ? t('ModuleMng.active_deactivate') : t('ModuleMng.passive_activate') }}</span>
          </button>
          <span
            v-else-if="!editModal.isCore"
            :class="editModal.enabled ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'"
            :title="t('ModuleMng.readonly_reason')"
            class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-md border text-xs font-bold"
          >
            <span :class="editModal.enabled ? 'bg-success' : 'bg-darklink'" class="w-2 h-2 rounded-full"></span>
            <span>{{ editModal.enabled ? t('ModuleMng.active') : t('ModuleMng.passive') }}</span>
          </span>
          <button
            v-if="canAction && !editModal.isCore && !editModal.enabled && canControlProtected(editModal.key)"
            type="button"
            @click="emit('open-uninstall', editModal.key)"
            class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-md border border-error/30 bg-lighterror dark:bg-darkerror hover:bg-error text-erroremphasis dark:text-error hover:text-white text-xs font-bold transition cursor-pointer"
            :title="t('ModuleMng.uninstall_hint')"
          >
            <i class="pi pi-trash text-xs"></i>
            <span>{{ t('ModuleMng.uninstall_btn') }}</span>
          </button>
          <button
            v-if="canAction && editModal.subTab === 'info'"
            type="button"
            :disabled="editModal.saving || !(editModal.title || '').trim()"
            @click="emit('save-info')"
            class="btn-sm"
          >
            <i :class="(editModal.saving ? 'pi pi-spin pi-spinner' : 'pi pi-check') + ' text-xs'"></i>
            <span>{{ t('ModuleMng.save_info_btn') }}</span>
          </button>
        </div>
      </div>

      <div class="pt-4 border-t border-ld">
        <nav class="sub-tab-bar" role="tablist">
          <button
            type="button"
            role="tab"
            :aria-selected="editModal.subTab === 'info'"
            @click="emit('set-subtab', 'info')"
            :class="editModal.subTab === 'info' ? 'sub-tab-item-active' : ''"
            class="sub-tab-item"
          >
            <i class="pi pi-id-card text-xs"></i>
            <span>1. {{ t('ModuleMng.subtab_info_title') }}</span>
          </button>
          <button
            type="button"
            role="tab"
            :aria-selected="editModal.subTab === 'ui'"
            @click="emit('set-subtab', 'ui')"
            :class="editModal.subTab === 'ui' ? 'sub-tab-item-active' : ''"
            class="sub-tab-item"
          >
            <i class="pi pi-th-large text-xs"></i>
            <span>2. {{ t('ModuleMng.coltab_ui') }}</span>
            <span class="badge-primary font-mono">
              {{ (editModal.capabilities?.userPages?.length || 0) }} {{ t('ModuleMng.page_unit') }}
            </span>
          </button>
          <button
            v-if="canViewDetails"
            type="button"
            role="tab"
            :aria-selected="editModal.subTab === 'system'"
            @click="emit('set-subtab', 'system')"
            :class="editModal.subTab === 'system' ? 'sub-tab-item-active' : ''"
            class="sub-tab-item"
          >
            <i class="pi pi-database text-xs"></i>
            <span>3. {{ t('ModuleMng.coltab_sys') }} {{ t('ModuleMng.subtab_sys_suffix') }}</span>
            <span class="badge-secondary font-mono">
              {{ editModal.dbStatus?.installedTables !== undefined ? (editModal.dbStatus.installedTables + '/' + editModal.dbStatus.totalTables + ' ' + t('ModuleMng.table_unit')) : ('0 ' + t('ModuleMng.table_unit')) }}
            </span>
          </button>
        </nav>
      </div>
    </div>

    <!-- SUB-TAB 1: IDENTITY & TITLE INFORMATION (DB) -->
    <div v-show="editModal.subTab === 'info'" class="grid grid-cols-1 xl:grid-cols-12 gap-6">
      <div class="xl:col-span-8 space-y-6">
        <div class="card card-body p-6 space-y-5">
          <div class="page-header gap-2 pb-4 border-b border-ld">
            <div class="flex items-center gap-3">
              <div class="section-icon-box-secondary">
                <i class="pi pi-id-card text-sm"></i>
              </div>
              <div>
                <h3 class="text-sm font-bold text-ld">{{ t('ModuleMng.identity_card_title') }}</h3>
                <p class="text-xs text-muted">{{ t('ModuleMng.identity_card_desc') }}</p>
              </div>
            </div>
            <button
              v-if="canAction && Object.keys(editModal.fileDefaults || {}).length > 0"
              type="button"
              @click="applyFactoryDefaultsToEditModal(editModal)"
              class="btn-outline-sm shrink-0"
            >
              <i class="pi pi-history text-xs"></i>
              <span>{{ t('ModuleMng.load_defaults_btn') }}</span>
            </button>
          </div>
          <div class="space-y-5">
            <div class="space-y-2">
              <label class="form-label mb-0">{{ t('ModuleMng.field_module_title') }} <span class="text-error">*</span></label>
              <input type="text" v-model="editModal.title" minlength="2" maxlength="191" :disabled="!canAction" :title="!canAction ? t('ModuleMng.readonly_reason') : ''" class="form-control px-4 py-3 text-sm font-medium disabled:opacity-75">
            </div>
            <div class="space-y-2">
              <label class="form-label mb-0">{{ t('ModuleMng.field_module_desc') }}</label>
              <textarea rows="3" v-model="editModal.description" maxlength="1000" :disabled="!canAction" :title="!canAction ? t('ModuleMng.readonly_reason') : ''" class="form-control px-4 py-3 text-sm leading-relaxed disabled:opacity-75"></textarea>
            </div>
            <div class="space-y-3 pt-2 border-t border-ld">
              <div class="page-header gap-2">
                <label class="form-label mb-0">{{ t('ModuleMng.field_module_icon') }}</label>
                <div class="flex items-center gap-2 w-full sm:w-64">
                  <span class="section-icon-box">
                    <i :class="(editModal.icon || 'pi pi-box') + ' text-sm'"></i>
                  </span>
                  <input type="text" v-model="editModal.icon" maxlength="64" :disabled="!canAction" :title="!canAction ? t('ModuleMng.readonly_reason') : ''" placeholder="pi pi-box" class="form-control px-3.5 py-2.5 text-xs font-mono disabled:opacity-75">
                </div>
              </div>
              <div class="grid grid-cols-4 sm:grid-cols-8 gap-2">
                <button
                  v-for="pIcon in PRESET_ICONS"
                  :key="pIcon"
                  type="button"
                  :disabled="!canAction"
                  @click="editModal.icon = pIcon"
                  :class="editModal.icon === pIcon ? 'border-primary bg-lightprimary text-primary ring-2 ring-primary/20' : 'border-ld bg-lightgray/60 dark:bg-darkgray/40 text-muted hover:border-primary/40'"
                  class="flex flex-col items-center justify-center gap-1 py-2.5 px-2 rounded-md border transition cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                  :title="pIcon"
                >
                  <i :class="pIcon + ' text-sm'"></i>
                  <span class="text-xs font-mono truncate max-w-full">{{ pIcon.replace('pi pi-', '') }}</span>
                </button>
              </div>
            </div>
            <div class="space-y-3 pt-2 border-t border-ld">
              <label class="form-label mb-0">{{ t('ModuleMng.field_module_color') }}</label>
              <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                <button
                  v-for="cOpt in PRESET_COLORS"
                  :key="cOpt.val"
                  type="button"
                  :disabled="!canAction"
                  @click="editModal.color = cOpt.val"
                  :class="editModal.color === cOpt.val ? 'border-primary bg-lightprimary text-ld font-bold ring-2 ring-primary/20' : 'border-ld bg-lightgray/50 dark:bg-darkgray/40 text-muted hover:border-primary/40 font-medium'"
                  class="flex items-center justify-between px-3.5 py-2.5 rounded-md border text-xs transition cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                >
                  <span class="flex items-center gap-2">
                    <span class="w-3 h-3 rounded-full shrink-0" :class="cOpt.dot"></span>
                    <span>{{ t(cOpt.labelKey) }}</span>
                  </span>
                  <i v-show="editModal.color === cOpt.val" class="pi pi-check text-xs text-primary"></i>
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="card card-body p-6 space-y-5">
          <div class="flex items-center gap-3 pb-4 border-b border-ld">
            <div class="section-icon-box-success">
              <i class="pi pi-desktop text-sm"></i>
            </div>
            <div>
              <h3 class="text-sm font-bold text-ld">{{ t('ModuleMng.landing_card_title') }}</h3>
              <p class="text-xs text-muted">{{ t('ModuleMng.landing_card_desc') }}</p>
            </div>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="space-y-2">
              <label class="form-label mb-0">{{ t('ModuleMng.field_site_title') }}</label>
              <input type="text" v-model="editModal.siteTitle" maxlength="191" :disabled="!canAction" :title="!canAction ? t('ModuleMng.readonly_reason') : ''" :placeholder="t('ModuleMng.site_title_placeholder')" class="form-control px-4 py-3 text-sm font-medium disabled:opacity-75">
            </div>
            <div class="space-y-2">
              <label class="form-label mb-0">{{ t('ModuleMng.field_site_slogan') }}</label>
              <input type="text" v-model="editModal.siteSlogan" maxlength="255" :disabled="!canAction" :title="!canAction ? t('ModuleMng.readonly_reason') : ''" :placeholder="t('ModuleMng.site_slogan_placeholder')" class="form-control px-4 py-3 text-sm font-medium disabled:opacity-75">
            </div>
          </div>
        </div>
      </div>

      <div class="xl:col-span-4 space-y-6">
        <div class="card card-body p-6 space-y-4">
          <div class="section-header">
            <span class="text-xs font-bold uppercase tracking-wider text-muted">{{ t('ModuleMng.live_preview_title') }}</span>
            <span class="badge-success">{{ t('ModuleMng.live_badge') }}</span>
          </div>
          <div class="surface-box space-y-4">
            <div class="flex items-start gap-3.5">
              <div class="w-11 h-11 rounded-md bg-primary text-white flex items-center justify-center shrink-0">
                <i :class="(editModal.icon || 'pi pi-box') + ' text-base'"></i>
              </div>
              <div class="space-y-1 min-w-0 flex-1">
                <div class="flex items-center gap-1.5 flex-wrap">
                  <h4 class="text-sm font-bold text-ld truncate">{{ editModal.title || editModal.name }}</h4>
                  <span class="badge-neutral font-mono">v{{ editModal.version }}</span>
                </div>
                <p class="text-xs text-muted leading-relaxed">{{ editModal.description || t('ModuleMng.no_desc_entered') }}</p>
              </div>
            </div>
            <div class="pt-3 border-t border-ld space-y-1.5">
              <div class="text-xs font-bold uppercase tracking-wider text-muted">{{ t('ModuleMng.landing_identity_label') }}</div>
              <div class="text-xs font-bold text-ld">{{ editModal.siteTitle || editModal.title || editModal.name }}</div>
              <div class="text-xs text-muted">{{ editModal.siteSlogan || '—' }}</div>
            </div>
          </div>
        </div>

        <div class="card card-body p-6 space-y-4">
          <h4 class="text-xs font-bold uppercase tracking-wider text-muted pb-3 border-b border-ld">{{ t('ModuleMng.db_version_status_title') }}</h4>
          <div class="space-y-3 text-xs">
            <div v-for="mRow in buildVersionMetaRows(editModal, t)" :key="mRow.label" :class="mRow.rowCls">
              <span class="text-muted">{{ mRow.label }}</span>
              <span :class="mRow.valCls">{{ mRow.value }}</span>
            </div>
          </div>
          <div class="pt-3 border-t border-ld flex flex-col gap-2.5">
            <button
              v-if="canAction"
              type="button"
              :disabled="editModal.saving || !(editModal.title || '').trim()"
              @click="emit('save-info')"
              class="btn-sm w-full"
            >
              <i :class="(editModal.saving ? 'pi pi-spin pi-spinner' : 'pi pi-check') + ' text-xs'"></i>
              <span>{{ t('ModuleMng.save_info_btn') }}</span>
            </button>
            <button type="button" @click="emit('close')" class="btn-outline-sm w-full">
              <i class="pi pi-arrow-left text-xs"></i>
              <span>{{ t('ModuleMng.return_to_list_btn') }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- SUB-TAB 2: UI & ADDTABS -->
    <div v-show="editModal.subTab === 'ui'" class="space-y-6">
      <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
        <div v-for="tCard in ADDTAB_CARDS" :key="tCard.feature" class="card card-body p-5 flex flex-col justify-between gap-4">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-start gap-3">
              <div class="w-10 h-10 rounded-md flex items-center justify-center border shrink-0" :class="tCard.iconBoxCls">
                <i :class="tCard.icon + ' text-sm'"></i>
              </div>
              <div>
                <h4 class="text-sm font-bold text-ld">{{ t(tCard.titleKey) }}</h4>
                <p class="text-xs text-muted mt-0.5">{{ t(tCard.descKey) }}</p>
              </div>
            </div>
            <span
              v-if="editModal.isCore && tCard.feature === 'menu' && editModal.capabilities?.[tCard.capKey]"
              class="badge-primary shrink-0"
              :title="t('ModuleMng.core_menu_locked_hint')"
            >
              <i class="pi pi-lock text-xs"></i>
              <span>{{ t('ModuleMng.always_active') }}</span>
            </span>
            <button
              v-else-if="canAction && editModal.capabilities?.[tCard.capKey]"
              type="button"
              @click="emit('toggle-feature', editModal.key, tCard.feature, editModal.features?.[tCard.activeKey] === false)"
              :class="editModal.features?.[tCard.activeKey] !== false ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border text-xs font-bold transition cursor-pointer shrink-0"
            >
              <span class="w-2 h-2 rounded-full" :class="editModal.features?.[tCard.activeKey] !== false ? 'bg-success' : 'bg-darklink'"></span>
              <span>{{ editModal.features?.[tCard.activeKey] !== false ? t('ModuleMng.open') : t('ModuleMng.closed') }}</span>
            </button>
            <span
              v-else-if="editModal.capabilities?.[tCard.capKey]"
              :class="editModal.features?.[tCard.activeKey] !== false ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border text-xs font-bold shrink-0"
            >
              <span class="w-2 h-2 rounded-full" :class="editModal.features?.[tCard.activeKey] !== false ? 'bg-success' : 'bg-darklink'"></span>
              <span>{{ editModal.features?.[tCard.activeKey] !== false ? t('ModuleMng.open') : t('ModuleMng.closed') }}</span>
            </span>
            <span v-else class="badge-neutral">{{ t('ModuleMng.none') }}</span>
          </div>

          <div v-if="tCard.feature === 'landing' && editModal.capabilities?.hasLanding" class="pt-3 border-t border-ld space-y-2">
            <div class="text-xs font-bold uppercase tracking-wider text-muted">{{ t('ModuleMng.preview_header') }} {{ t('ModuleMng.new_tab_suffix') }}</div>
            <div class="flex flex-wrap gap-1.5">
              <a
                v-for="pLink in PREVIEW_LINKS"
                :key="pLink.path"
                :href="buildAppUrl(pLink.path + encodeURIComponent(editModal.capabilities.landingKey || editModal.key), baseUrl)"
                target="_blank"
                rel="noopener noreferrer"
                :class="pLink.cls"
              >{{ t(pLink.labelKey) }}</a>
            </div>
          </div>
          <div v-else-if="tCard.feature !== 'landing'" class="pt-3 border-t border-ld flex items-center justify-between text-xs">
            <span v-if="tCard.feature === 'menu'" class="text-muted">{{ (editModal.capabilities?.menuCount || 0) }} {{ t('ModuleMng.menu_unit') }}</span>
            <span v-else class="text-muted truncate max-w-45">{{ resolveAddTabTargetText(tCard, editModal) }}</span>
            <button
              v-if="tCard.baseHref === '@settings' && editModal.capabilities?.settingsTabFirst"
              type="button"
              @click="emit('open-settings-tab', editModal.capabilities.settingsTabFirst)"
              class="font-semibold text-primary hover:underline inline-flex items-center gap-1 shrink-0 cursor-pointer"
            >
              <span>{{ t(tCard.goKey) }}</span>
              <i class="pi pi-arrow-right text-xs"></i>
            </button>
            <a
              v-else-if="tCard.baseHref && tCard.baseHref !== '@settings' && canNavigateAddTab(tCard)"
              :href="buildAppUrl(resolveAddTabHref(tCard, editModal), baseUrl)"
              @click.prevent="navigateTo(resolveAddTabHref(tCard, editModal))"
              class="font-semibold text-primary hover:underline inline-flex items-center gap-1 shrink-0"
            >
              <span>{{ t(tCard.goKey) }}</span>
              <i class="pi pi-arrow-right text-xs"></i>
            </a>
          </div>
        </div>
      </div>

      <div class="card card-body p-6 space-y-4">
        <div class="page-header gap-2 pb-4 border-b border-ld">
          <div class="flex items-center gap-3">
            <div class="section-icon-box">
              <i class="pi pi-compass text-sm"></i>
            </div>
            <div>
              <h3 class="text-sm font-bold text-ld">{{ t('ModuleMng.col_user_pages') }} (Config/Routes.php)</h3>
              <p class="text-xs text-muted">{{ t('ModuleMng.ui_routes_desc') }}</p>
            </div>
          </div>
          <span class="px-3 py-1 rounded-full text-xs font-bold bg-lightprimary text-primary">{{ (editModal.capabilities?.userPages?.length || 0) }} {{ t('ModuleMng.page_unit') }}</span>
        </div>
        <div v-if="editModal.capabilities?.userPages?.length" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
          <a
            v-for="(pg, pIdx) in editModal.capabilities.userPages"
            :key="pIdx"
            :href="buildAppUrl(pg.path, baseUrl)"
            target="_blank"
            rel="noopener noreferrer"
            class="flex items-center justify-between gap-3 p-3.5 rounded-md border border-ld bg-lightgray/60 hover:bg-lightprimary dark:bg-darkgray/40 hover:border-primary/40 transition group"
          >
            <div class="flex items-center gap-3 min-w-0">
              <span class="w-8 h-8 rounded-md bg-white dark:bg-dark border border-ld flex items-center justify-center text-muted group-hover:text-primary shrink-0">
                <i :class="(pg.type === 'add' ? 'pi pi-plus-circle text-success' : 'pi pi-compass text-primary') + ' text-xs'"></i>
              </span>
              <div class="min-w-0">
                <div class="text-xs font-bold text-ld group-hover:text-primary truncate">{{ pg.title }}</div>
                <div class="text-xs font-mono text-muted truncate">{{ pg.path }}</div>
              </div>
            </div>
            <i class="pi pi-external-link text-xs text-muted group-hover:text-primary shrink-0"></i>
          </a>
        </div>
        <div v-else class="text-xs text-muted py-4 text-center">{{ t('ModuleMng.ui_no_routes') }}</div>
      </div>
    </div>

    <!-- SUB-TAB 3: SYSTEM & DATA -->
    <ModuleMngEditSystemPanel
      v-if="canViewDetails"
      v-show="editModal.subTab === 'system'"
      :editModal="editModal"
      :permUsersModal="permUsersModal"
      :busyKey="busyKey"
      :canAction="canAction"
      :isSuperadmin="isSuperadmin"
      :baseUrl="baseUrl"
      :canAccessMenuMng="canAccessMenuMng"
      :canAccessRoleMng="canAccessRoleMng"
      :canAccessUserMng="canAccessUserMng"
      @sync-module="(k, s) => emit('sync-module', k, s)"
      @open-perm-users="(pm) => emit('open-perm-users', pm)"
      @close-perm-users="emit('close-perm-users')"
      @search-perm-users="emit('search-perm-users')"
      @fetch-perm-users="(p) => emit('fetch-perm-users', p)"
      @revoke-perm-user="(u) => emit('revoke-perm-user', u)"
    />
  </div>
</template>
