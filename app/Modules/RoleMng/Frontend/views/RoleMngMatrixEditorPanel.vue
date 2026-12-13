<script setup>
/**
 * RoleMngMatrixEditorPanel.vue — Tab 1 Role Groups Grid & Permission Matrix Editor (Vue 3 Parity)
 *
 * Dual-Engine Parity -> `Modules\RoleMng\Views\usermng\groups\index.php`.
 */
import { computed } from 'vue'
import { useI18n } from '@/composables/useI18n'
import {
  getGroupIcon,
  getCategoryIcon,
  formatCategoryName,
  countSelectedInCategory,
  areAllInCategorySelected
} from '../utils/rolemngHelpers'

const props = defineProps({
  activeTab: {
    type: String,
    default: 'matrix'
  },
  filteredGroups: {
    type: Array,
    default: () => []
  },
  groupMatrix: {
    type: Object,
    default: () => ({})
  },
  selectedGroup: {
    type: Object,
    default: null
  },
  selectedPermissions: {
    type: Array,
    default: () => []
  },
  permissionGroups: {
    type: Object,
    default: () => ({})
  },
  categoryMeta: {
    type: Object,
    default: () => ({})
  },
  selectedCategory: {
    type: String,
    default: 'usermng'
  },
  displayedPermissions: {
    type: Array,
    default: () => []
  },
  totalPermissionsCount: {
    type: Number,
    default: 0
  },
  groupSearchQuery: {
    type: String,
    default: ''
  },
  permissionSearchQuery: {
    type: String,
    default: ''
  },
  canEditSelectedGroup: {
    type: Boolean,
    default: false
  },
  canViewDetails: {
    type: Boolean,
    default: false
  },
  isSuperAdmin: {
    type: Boolean,
    default: false
  },
  isMatrixDirty: {
    type: Boolean,
    default: false
  },
  saving: {
    type: Boolean,
    default: false
  },
  lockedPermissions: {
    type: Array,
    default: () => []
  }
})

const emit = defineEmits([
  'update:groupSearchQuery',
  'update:permissionSearchQuery',
  'update:selectedCategory',
  'update:selectedPermissions',
  'select-group',
  'open-members',
  'reset-permissions',
  'select-all',
  'clear-all',
  'save-group',
  'toggle-category'
])

const { t } = useI18n()

/** Checks whether a permission key is mandatory-locked on the active group. @param {string} permName @returns {boolean} */
const isPermissionLocked = (permName) => props.lockedPermissions.includes(permName)

/** Checks whether the current admin holds permission scope to toggle `perm`. @param {Record<string, any>} perm @returns {boolean} */
const isPermissionInActorScope = (perm) => Boolean(props.isSuperAdmin || !perm || perm.actor_can !== false)

/**
 * Toggles a single permission checkbox if editable and within actor scope.
 *
 * @param {Record<string, any>} perm  Permission descriptor object
 * @param {boolean}             check Target checked state
 * @returns {void}
 */
const togglePermissionCheckbox = (perm, check) => {
  if (!props.canEditSelectedGroup || isPermissionLocked(perm.name) || !isPermissionInActorScope(perm)) {
    return
  }
  const current = Array.isArray(props.selectedPermissions) ? [...props.selectedPermissions] : []
  if (check) {
    if (!current.includes(perm.name)) {
      current.push(perm.name)
    }
    emit('update:selectedPermissions', current)
    return
  }
  emit('update:selectedPermissions', current.filter((item) => item !== perm.name))
}

const activeCategoryPermissions = computed(() => props.permissionGroups[props.selectedCategory] || [])
</script>

<template>
  <!-- TAB 1: Fixed Shield Group Cards & Permission Matrix -->
  <div v-show="activeTab === 'matrix'" class="space-y-6">
    <div class="card card-body p-5 space-y-4">
      <div class="page-header border-b border-ld pb-3">
        <div class="flex items-center gap-2">
          <i class="pi pi-shield text-primary text-base"></i>
          <h3 class="text-base font-bold text-ld">{{ t('RoleMng.shield_groups_heading') }}</h3>
          <span class="badge-primary font-mono">{{ filteredGroups.length }} {{ t('RoleMng.group_sfx') }}</span>
        </div>
        <div class="relative w-full sm:w-64">
          <i class="pi pi-search input-icon-left"></i>
          <input
            :value="groupSearchQuery"
            @input="emit('update:groupSearchQuery', $event.target.value)"
            type="text"
            maxlength="100"
            :aria-label="t('RoleMng.search_group_placeholder')"
            :placeholder="t('RoleMng.search_group_placeholder')"
            class="form-control pl-9 pr-7 py-2 text-xs"
          />
          <button
            type="button"
            v-if="groupSearchQuery"
            @click="emit('update:groupSearchQuery', '')"
            :aria-label="t('RoleMng.clear_all')"
            class="input-icon-right hover:text-ld p-0.5 cursor-pointer"
          >
            <i class="pi pi-times"></i>
          </button>
        </div>
      </div>

      <div v-if="filteredGroups.length === 0" class="empty-state">{{ t('App.no_records') }}</div>
      <div v-else class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
        <div
          v-for="group in filteredGroups"
          :key="group.name"
          role="button"
          tabindex="0"
          @click="emit('select-group', group)"
          @keydown.enter.prevent="emit('select-group', group)"
          @keydown.space.prevent="emit('select-group', group)"
          :class="[selectedGroup?.name === group.name ? 'border-primary bg-lightprimary text-primary ring-2 ring-primary/30' : 'border-ld bg-white dark:bg-dark text-ld hover:border-primary/40', 'p-3.5 rounded-md border-2 text-center cursor-pointer transition-all flex flex-col items-center justify-center gap-1.5 relative overflow-hidden focus:outline-hidden focus-visible:ring-2 focus-visible:ring-primary/40']"
        >
          <div v-if="selectedGroup?.name === group.name" class="absolute -top-1 -right-1 w-5 h-5 rounded-full bg-primary text-white flex items-center justify-center text-xs shadow z-10"><i class="pi pi-check"></i></div>
          <div :class="[selectedGroup?.name === group.name ? 'bg-primary text-white' : 'bg-lightprimary text-primary border border-primary/20', 'w-10 h-10 rounded-md flex items-center justify-center text-base shrink-0 transition-colors mt-1']">
            <i :class="getGroupIcon(group.name)"></i>
          </div>
          <span class="text-xs font-bold leading-tight truncate max-w-full">{{ group.title || group.name }}</span>
          <span class="font-mono text-xs text-muted truncate max-w-full">@{{ group.name }}</span>
          <div class="flex items-center gap-1 mt-0.5">
            <button
              type="button"
              @click.stop="emit('open-members', group)"
              :disabled="!canViewDetails"
              :title="canViewDetails ? t('RoleMng.view_members_hint') : t('RoleMng.view_details_restricted')"
              class="badge-success font-mono hover:ring-1 hover:ring-success/50 transition-all cursor-pointer inline-flex items-center gap-1 disabled:opacity-60 disabled:cursor-not-allowed"
            >
              <span>{{ group.user_count || 0 }} {{ t('RoleMng.person_sfx') }}</span>
              <i class="pi pi-external-link text-xs"></i>
            </button>
            <span class="badge-secondary font-mono">{{ (groupMatrix[group.name] || []).length }} {{ t('RoleMng.permission_sfx') }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Bottom Container: Permission Matrix Editor -->
    <div v-if="selectedGroup" class="card card-body p-6 space-y-6">
      <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 bg-lightgray dark:bg-darkgray/50 p-4 rounded-md border border-ld">
        <div class="flex items-center gap-3 min-w-0">
          <div class="section-icon-box-secondary text-base"><i class="pi pi-key"></i></div>
          <div class="min-w-0">
            <div class="flex items-center gap-2 flex-wrap">
              <h4 class="text-sm font-bold text-ld shrink-0">{{ t('RoleMng.permission_matrix_heading') }}</h4>
              <span class="badge-primary font-mono shrink-0">{{ selectedGroup.title || selectedGroup.name }} (@{{ selectedGroup.name }})</span>
              <span class="badge-success font-mono shrink-0">{{ selectedPermissions.length }} / {{ totalPermissionsCount }} {{ t('RoleMng.selected_sfx') }}</span>
              <span v-if="isMatrixDirty && canEditSelectedGroup" class="badge-warning shrink-0">{{ t('RoleMng.unsaved_badge') }}</span>
              <span v-if="!canEditSelectedGroup" class="badge-neutral shrink-0"><i class="pi pi-lock text-xs"></i><span>{{ t('RoleMng.readonly_badge') }}</span></span>
            </div>
            <p class="text-xs text-muted mt-0.5 truncate">{{ selectedGroup.description || t('RoleMng.default_group_desc') }}</p>
          </div>
        </div>

        <div class="flex flex-col sm:flex-row items-center gap-2.5 shrink-0">
          <div class="relative w-full sm:w-64">
            <i class="pi pi-filter input-icon-left"></i>
            <input
              :value="permissionSearchQuery"
              @input="emit('update:permissionSearchQuery', $event.target.value)"
              type="text"
              maxlength="100"
              :aria-label="t('RoleMng.search_perm_placeholder')"
              :placeholder="t('RoleMng.search_perm_placeholder')"
              class="form-control pl-9 pr-7 py-2 text-xs"
            />
            <button
              type="button"
              v-if="permissionSearchQuery"
              @click="emit('update:permissionSearchQuery', '')"
              :aria-label="t('RoleMng.clear_all')"
              class="input-icon-right hover:text-ld p-0.5 cursor-pointer"
            ><i class="pi pi-times"></i></button>
          </div>

          <div class="flex items-center gap-2 w-full sm:w-auto flex-wrap">
            <button type="button" @click="emit('open-members', selectedGroup)" :disabled="!canViewDetails" :title="canViewDetails ? t('RoleMng.view_members_hint') : t('RoleMng.view_details_restricted')" class="btn-outline-sm shrink-0">
              <i class="pi pi-users text-xs"></i><span>{{ t('RoleMng.view_members_btn') }} ({{ selectedGroup.user_count || 0 }})</span>
            </button>
            <button v-if="canEditSelectedGroup && isMatrixDirty" type="button" @click="emit('reset-permissions')" class="btn-outline-sm shrink-0">
              <i class="pi pi-refresh text-xs"></i><span>{{ t('RoleMng.reset_changes') }}</span>
            </button>
            <button v-if="canEditSelectedGroup" type="button" @click="emit('select-all')" class="btn-outline-sm shrink-0">
              <i class="pi pi-check-square text-xs"></i><span>{{ t('RoleMng.select_all') }}</span>
            </button>
            <button v-if="canEditSelectedGroup" type="button" @click="emit('clear-all')" class="btn-outline-sm shrink-0">
              <i class="pi pi-minus-circle text-xs"></i><span>{{ t('RoleMng.clear_all') }}</span>
            </button>
            <button v-if="canEditSelectedGroup" type="button" @click="emit('save-group')" :disabled="saving" class="btn-sm font-bold gap-2 shrink-0">
              <i :class="saving ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-save text-xs'"></i><span>{{ saving ? t('RoleMng.saving') : t('RoleMng.save_matrix') }}</span>
            </button>
          </div>
        </div>
      </div>

      <div v-if="!canEditSelectedGroup && selectedGroup.readonly_reason" class="alert-info items-center text-xs">
        <i class="pi pi-info-circle text-sm shrink-0"></i>
        <span>{{ selectedGroup.readonly_reason }}</span>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <div class="lg:col-span-4 rounded-md border border-ld bg-lightgray/60 dark:bg-darkgray/40 p-3 space-y-1.5">
          <h5 class="text-xs font-bold text-muted uppercase tracking-wider px-2.5 py-1 flex items-center justify-between">
            <span>{{ t('RoleMng.module_categories_heading') }}</span>
            <span class="text-xs font-mono font-semibold text-primary">{{ Object.keys(permissionGroups).length }} {{ t('RoleMng.category_sfx') }}</span>
          </h5>
          <button
            v-for="(perms, catKey) in permissionGroups"
            :key="catKey"
            type="button"
            @click="emit('update:selectedCategory', catKey)"
            :class="[selectedCategory === catKey ? 'border-primary bg-lightprimary text-primary font-bold ring-1 ring-primary/30' : 'border-transparent text-ld hover:bg-white dark:hover:bg-dark', 'w-full p-2.5 rounded-md border text-left text-xs transition-all flex items-center justify-between gap-2 cursor-pointer']"
          >
            <div class="flex items-center gap-2 min-w-0">
              <div :class="selectedCategory === catKey ? 'bg-primary text-white' : 'bg-lightgray dark:bg-darkgray text-muted'" class="w-6 h-6 rounded-md flex items-center justify-center text-xs shrink-0 transition-colors">
                <i :class="getCategoryIcon(catKey, categoryMeta)"></i>
              </div>
              <span class="truncate uppercase tracking-wider font-semibold">{{ formatCategoryName(catKey, categoryMeta) }}</span>
            </div>
            <span :class="countSelectedInCategory(perms, selectedPermissions) > 0 ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld'" class="px-2 py-0.5 rounded-full text-xs font-mono font-bold border shrink-0">
              {{ countSelectedInCategory(perms, selectedPermissions) }} / {{ perms.length }}
            </span>
          </button>
        </div>

        <div class="lg:col-span-8 space-y-4">
          <div class="card card-body p-4 space-y-3">
            <div class="page-header gap-2 border-b border-ld pb-3">
              <div class="flex items-center gap-2">
                <div class="section-icon-box"><i :class="permissionSearchQuery.trim() !== '' ? 'pi pi-search' : getCategoryIcon(selectedCategory, categoryMeta)"></i></div>
                <div>
                  <h4 class="text-xs font-bold text-ld uppercase tracking-wider">
                    {{ permissionSearchQuery.trim() !== '' ? t('RoleMng.search_all_categories_heading') : `${formatCategoryName(selectedCategory, categoryMeta)} ${t('RoleMng.module_permissions_sfx')}` }}
                  </h4>
                  <p class="text-xs text-muted">{{ t('RoleMng.manifest_permissions_hint') }}</p>
                </div>
              </div>
              <div class="flex items-center gap-2 shrink-0">
                <span v-if="permissionSearchQuery.trim()" class="badge-primary font-mono">{{ displayedPermissions.length }} {{ t('RoleMng.permission_sfx') }}</span>
                <button v-else-if="canEditSelectedGroup && activeCategoryPermissions.length > 0" type="button" @click="emit('toggle-category', activeCategoryPermissions)" class="btn-outline-sm shrink-0">
                  <i :class="areAllInCategorySelected(activeCategoryPermissions, selectedPermissions) ? 'pi pi-times-circle' : 'pi pi-check-circle'" class="text-xs"></i>
                  <span>{{ areAllInCategorySelected(activeCategoryPermissions, selectedPermissions) ? t('RoleMng.deselect_all_in_category') : t('RoleMng.select_all_in_category') }}</span>
                </button>
              </div>
            </div>
            <div v-if="displayedPermissions.length === 0" class="empty-state">{{ t('App.no_records') }}</div>
            <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              <label
                v-for="p in displayedPermissions"
                :key="p.name"
                :class="[
                  selectedPermissions.includes(p.name) ? 'border-primary/80 bg-lightprimary ring-1 ring-primary/30' : 'border-ld bg-white dark:bg-dark hover:border-primary/40',
                  canEditSelectedGroup && !isPermissionLocked(p.name) && isPermissionInActorScope(p) ? 'cursor-pointer' : 'opacity-80 cursor-not-allowed',
                  'flex items-start gap-3 p-3 rounded-md border transition-all'
                ]"
              >
                <input
                  type="checkbox"
                  :checked="selectedPermissions.includes(p.name)"
                  :disabled="!canEditSelectedGroup || isPermissionLocked(p.name) || !isPermissionInActorScope(p)"
                  @change="togglePermissionCheckbox(p, $event.target.checked)"
                  class="form-check-input mt-0.5 shrink-0 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                />
                <div class="min-w-0 flex-1">
                  <div class="flex items-center justify-between gap-2">
                    <div class="text-xs font-bold text-ld truncate">{{ p.title || p.name }}</div>
                    <span v-if="isPermissionLocked(p.name)" class="badge-neutral font-mono shrink-0" :title="t('RoleMng.locked_perm_hint')">
                      <i class="pi pi-lock text-xs"></i><span>{{ t('RoleMng.locked_perm_badge') }}</span>
                    </span>
                    <span v-else-if="!isPermissionInActorScope(p)" class="badge-neutral font-mono shrink-0" :title="t('RoleMng.out_of_scope_perm_hint')">
                      <i class="pi pi-ban text-xs"></i><span>{{ t('RoleMng.out_of_scope_perm_badge') }}</span>
                    </span>
                  </div>
                  <div class="text-xs font-mono text-primary mt-0.5 truncate">{{ p.name }}</div>
                  <p v-if="p.description" class="text-xs text-muted mt-1 line-clamp-1">{{ p.description }}</p>
                </div>
              </label>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
