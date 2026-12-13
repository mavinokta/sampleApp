<script setup>
/**
 * ============================================================================
 * ModuleMng — Modules Table & Sub-Tab Panel (`ModuleMngTablePanel.vue`)
 * ============================================================================
 * Sibling sub-panel rendered inside `ModuleMngView.vue` with clean TailwindAdmin parity.
 */
import { useI18n } from '@/composables/useI18n'
import { buildModuleScopeBadges } from '../utils/modulemngApi'

const { t } = useI18n()

const props = defineProps({
  modulesList: {
    type: Array,
    required: true
  },
  filteredModules: {
    type: Array,
    required: true
  },
  subTabs: {
    type: Array,
    required: true
  },
  moduleSubTab: {
    type: String,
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
  isSuperadmin: {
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
  'set-subtab',
  'install',
  'toggle-status',
  'update',
  'open-edit',
  'open-uninstall'
])
</script>

<template>
  <div class="space-y-6">
    <div class="card card-body p-6 space-y-5">
      <div class="page-header gap-2 pb-4 border-b border-ld">
        <div class="flex items-center gap-3">
          <div class="section-icon-box-success"><i class="pi pi-box text-base"></i></div>
          <div>
            <h3 class="text-sm font-bold text-ld">{{ t('ModuleMng.card_title') }}</h3>
            <p class="text-xs text-muted mt-0.5">{{ t('ModuleMng.card_subtitle') }}</p>
          </div>
        </div>
        <span class="badge-success self-start sm:self-auto">{{ modulesList.length }} {{ t('ModuleMng.discovered_count') }}</span>
      </div>

      <nav class="sub-tab-bar" role="tablist">
        <button
          v-for="st in subTabs"
          :key="st.id"
          type="button"
          role="tab"
          :aria-selected="moduleSubTab === st.id"
          @click="emit('set-subtab', st.id)"
          :class="moduleSubTab === st.id ? 'sub-tab-item-active' : ''"
          class="sub-tab-item"
        >
          <i v-if="st.icon" :class="st.icon"></i>
          <span v-if="st.dotCls" :class="st.dotCls"></span>
          <span>{{ st.label }}</span>
          <span class="px-1.5 py-0.5 rounded-full text-xs font-bold" :class="st.badgeCls">{{ st.count }}</span>
        </button>
      </nav>

      <div class="overflow-x-auto rounded-md border border-ld">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="table-header-row">
              <th class="py-3.5 px-4 min-w-70">{{ t('ModuleMng.col_module') }}</th>
              <th class="py-3.5 px-4 min-w-65">{{ t('ModuleMng.col_scope_summary') }}</th>
              <th class="py-3.5 px-4 text-center whitespace-nowrap w-44">{{ t('ModuleMng.col_sql_table') }}</th>
              <th class="py-3.5 px-4 text-right whitespace-nowrap w-64">{{ t('ModuleMng.col_status_actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
            <tr v-if="filteredModules.length === 0">
              <td colspan="4" class="empty-state">{{ t('ModuleMng.empty_tab') }}</td>
            </tr>
            <tr
              v-for="mod in filteredModules"
              :key="mod.key"
              :class="!mod.enabled ? 'table-row opacity-75 bg-lightgray/30 dark:bg-dark/40' : 'table-row bg-white dark:bg-dark'"
            >
              <td class="py-4 px-4 align-middle">
                <div class="flex items-start gap-3">
                  <div class="section-icon-box mt-0.5">
                    <i :class="(mod.icon || 'pi pi-box') + ' text-sm'"></i>
                  </div>
                  <div class="space-y-1 min-w-0">
                    <div class="flex items-center gap-1.5 flex-wrap">
                      <span class="font-bold text-ld text-xs sm:text-sm">{{ mod.title || mod.name }}</span>
                      <span class="badge-neutral font-mono">v{{ mod.version || '1.0.0' }}</span>
                      <span v-if="mod.isCore" class="badge-primary">{{ t('ModuleMng.core_badge') }}</span>
                      <span v-else-if="mod.installed === false" class="badge-warning">{{ t('ModuleMng.uninstalled_badge') }}</span>
                      <span v-if="mod.installed !== false && mod.hasUpdate" class="badge-warning">{{ t('ModuleMng.update_badge') }} (v{{ mod.fileVersion || mod.version }})</span>
                    </div>
                    <p class="text-xs text-muted leading-snug">{{ mod.description }}</p>
                    <div class="text-xs font-mono text-muted">app/Modules/{{ mod.name }}</div>
                  </div>
                </div>
              </td>
              <td class="py-4 px-4 align-middle">
                <div class="flex items-center flex-wrap gap-1.5">
                  <span v-for="b in buildModuleScopeBadges(mod, t)" :key="b.key" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-semibold border" :class="b.cls">
                    <i :class="b.icon + ' text-xs'"></i>
                    <span>{{ b.text }}</span>
                  </span>
                </div>
              </td>
              <td class="py-4 px-4 text-center align-middle whitespace-nowrap">
                <span
                  v-if="(mod.dbStatus?.totalTables || 0) > 0"
                  :class="mod.dbStatus?.ready ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning border-warning/30'"
                  class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-bold border"
                >
                  <i :class="(mod.dbStatus?.ready ? 'pi pi-database' : 'pi pi-exclamation-triangle') + ' text-xs'"></i>
                  <span>{{ mod.dbStatus.installedTables }}/{{ mod.dbStatus.totalTables }} {{ t('ModuleMng.table_unit') }}</span>
                </span>
                <span v-else class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-medium text-muted bg-lightgray/70 dark:bg-darkgray/50">{{ t('ModuleMng.no_tables') }}</span>
              </td>
              <td class="py-4 px-4 text-right align-middle whitespace-nowrap">
                <div class="inline-flex items-center justify-end flex-wrap gap-2">
                  <button
                    v-if="mod.installed === false && canAction"
                    type="button"
                    :disabled="busyKey === 'install:' + mod.key"
                    @click.stop="emit('install', mod.key)"
                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-md text-xs font-bold bg-warning hover:bg-warningemphasis text-white transition cursor-pointer disabled:opacity-50"
                    :title="t('ModuleMng.install_hint')"
                  >
                    <i :class="busyKey === 'install:' + mod.key ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-download text-xs'"></i>
                    <span>{{ t('ModuleMng.install_btn') }}</span>
                  </button>
                  <span v-else-if="mod.installed === false" class="badge-warning">{{ t('ModuleMng.uninstalled_badge') }}</span>
                  <template v-else>
                    <button
                      v-if="!mod.isCore && canAction && (!mod.enabled || canControlProtected(mod.key))"
                      type="button"
                      :disabled="busyKey === 'toggle:' + mod.key"
                      @click.stop="emit('toggle-status', mod.key, !mod.enabled)"
                      :class="mod.enabled ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30 hover:bg-lighterror dark:hover:bg-darkerror hover:text-erroremphasis dark:hover:text-error hover:border-error/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld hover:bg-lightsuccess dark:hover:bg-darksuccess hover:text-successemphasis dark:hover:text-success'"
                      class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold border transition cursor-pointer disabled:opacity-50"
                      :title="mod.enabled ? t('ModuleMng.click_deactivate') : t('ModuleMng.click_activate')"
                    >
                      <span class="w-1.5 h-1.5 rounded-full" :class="mod.enabled ? 'bg-success' : 'bg-darklink'"></span>
                      <span>{{ mod.enabled ? t('ModuleMng.active') : t('ModuleMng.passive') }}</span>
                    </button>
                    <span
                      v-else-if="!mod.isCore"
                      :class="mod.enabled ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'"
                      :title="t('ModuleMng.readonly_reason')"
                      class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold border"
                    >
                      <span class="w-1.5 h-1.5 rounded-full" :class="mod.enabled ? 'bg-success' : 'bg-darklink'"></span>
                      <span>{{ mod.enabled ? t('ModuleMng.active') : t('ModuleMng.passive') }}</span>
                    </span>
                    <span v-else class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md text-xs font-bold bg-lightprimary text-primary border border-primary/20" :title="t('ModuleMng.core_locked_hint')">
                      <i class="pi pi-lock text-xs"></i>
                      <span>{{ t('ModuleMng.always_active') }}</span>
                    </span>
                    <button
                      v-if="canAction && mod.hasUpdate"
                      type="button"
                      :disabled="busyKey === 'update:' + mod.key"
                      @click.stop="emit('update', mod.key)"
                      class="inline-flex items-center gap-1 px-3 py-1.5 rounded-md text-xs font-bold bg-warning hover:bg-warningemphasis text-white transition cursor-pointer disabled:opacity-50"
                      :title="t('ModuleMng.update_hint')"
                    >
                      <i :class="busyKey === 'update:' + mod.key ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-arrow-circle-up text-xs'"></i>
                      <span>{{ t('ModuleMng.update_btn') }}</span>
                    </button>
                    <button
                      type="button"
                      @click.stop="emit('open-edit', mod, 'info')"
                      class="bg-lightprimary text-primary border border-primary/20 hover:bg-primary hover:text-white inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-md text-xs font-bold transition cursor-pointer"
                      :title="t('ModuleMng.edit_info_hint')"
                    >
                      <i class="pi pi-sliders-h text-xs"></i>
                      <span>{{ t('ModuleMng.manage_edit_btn') }}</span>
                    </button>
                    <button
                      v-if="canAction && !mod.isCore && !mod.enabled && canControlProtected(mod.key)"
                      type="button"
                      :disabled="busyKey === 'uninstall:' + mod.key"
                      @click.stop="emit('open-uninstall', mod.key)"
                      class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold bg-lighterror dark:bg-darkerror hover:bg-error text-erroremphasis dark:text-error hover:text-white border border-error/30 transition cursor-pointer disabled:opacity-50"
                      :title="t('ModuleMng.uninstall_hint')"
                    >
                      <i class="pi pi-trash text-xs"></i>
                      <span>{{ t('ModuleMng.uninstall_btn') }}</span>
                    </button>
                  </template>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
