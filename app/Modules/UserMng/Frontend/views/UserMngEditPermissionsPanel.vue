<script setup>
/**
 * UserMngEditPermissionsPanel.vue — Extracted Shield Roles & Direct Permissions Panel for UserMngEdit.
 *
 * Keeps UserMngEdit.vue compact (< 44,500 bytes) while maintaining 100% Dual-Engine parity
 * with `app/Modules/UserMng/Views/usermng/edit/index.php` Tab 5.
 */
import { ref, computed } from 'vue'
import { useI18n } from '@/composables/useI18n'
import {
  getGroupIcon, getCategoryIcon, formatCategoryName,
  computeGroupPermissionCount, computeInheritingGroups, buildDirectPermissionsList,
  getShieldGroupCardCls, getShieldCatBtnCls, getShieldPermLabelCls
} from '../utils/usermngApi'

const props = defineProps({
  username: { type: String, default: '' },
  shieldAllGroups: { type: Object, default: () => ({}) },
  userGroups: { type: Array, default: () => [] },
  shieldPermissionGroups: { type: Object, default: () => ({}) },
  userPermissions: { type: Array, default: () => [] },
  shieldMatrix: { type: Object, default: () => ({}) },
  shieldCategoryMeta: { type: Object, default: () => ({}) },
  selectedCategory: { type: String, default: '__direct__' },
  permissionsSaving: { type: Boolean, default: false },
  isDirty: { type: Boolean, default: false }
})

const emit = defineEmits(['update:userGroups', 'update:userPermissions', 'update:selectedCategory', 'save', 'reset'])

const { t } = useI18n()
const groupSearchQuery = ref('')
const permissionSearchQuery = ref('')

const allPermissionNames = computed(() => {
  const names = []
  Object.values(props.shieldPermissionGroups || {}).forEach((perms) => {
    ;(perms || []).forEach((p) => {
      if (p?.name) {
        names.push(p.name)
      }
    })
  })
  return names
})

const totalPermissionsCount = computed(() => allPermissionNames.value.length)

/**
 * Counts permissions granted by a Shield group key via the matrix.
 *
 * @param {string} groupKey Shield group slug
 * @returns {number}
 */
const getGroupPermissionCount = (groupKey) => computeGroupPermissionCount(groupKey, props.shieldMatrix, allPermissionNames.value)

/**
 * Returns assigned user group keys that inherit the given permission.
 *
 * @param {string} permissionName Permission key
 * @returns {string[]}
 */
const getInheritingGroups = (permissionName) => computeInheritingGroups(permissionName, props.userGroups, props.shieldMatrix)

const filteredShieldGroups = computed(() => {
  const q = groupSearchQuery.value.toLocaleLowerCase('tr').trim()
  const entries = Object.entries(props.shieldAllGroups || {}).map(([key, info]) => ({
    key,
    title: info?.title || key,
    description: info?.description || ''
  }))
  return !q ? entries : entries.filter((g) => `${g.title} ${g.key} ${g.description}`.toLocaleLowerCase('tr').includes(q))
})

/**
 * Toggles a Shield group key and emits updated group selections.
 *
 * @param {string} gKey Shield group slug
 * @returns {void}
 */
const toggleGroup = (gKey) => {
  const next = [...props.userGroups]
  const idx = next.indexOf(gKey)
  if (idx !== -1) {
    next.splice(idx, 1)
  } else {
    next.push(gKey)
  }
  emit('update:userGroups', next)
}

/**
 * Counts active permissions (inherited or direct) within a category.
 *
 * @param {string} catKey Permission category key
 * @returns {number}
 */
const getCategoryActiveCount = (catKey) =>
  (props.shieldPermissionGroups[catKey] || []).filter((p) => getInheritingGroups(p.name).length > 0 || props.userPermissions.includes(p.name)).length

/**
 * Counts directly assigned permissions within a category.
 *
 * @param {string} catKey Permission category key
 * @returns {number}
 */
const getCategoryDirectCount = (catKey) =>
  (props.shieldPermissionGroups[catKey] || []).filter((p) => props.userPermissions.includes(p.name)).length

const totalActiveCount = computed(() => Object.keys(props.shieldPermissionGroups || {}).reduce((acc, cat) => acc + getCategoryActiveCount(cat), 0))
const directPermissionsList = computed(() => buildDirectPermissionsList(props.shieldPermissionGroups, props.userPermissions))
const activeCategoryPermissions = computed(() =>
  props.selectedCategory === '__direct__' ? directPermissionsList.value : props.shieldPermissionGroups[props.selectedCategory] || []
)

const displayedPermissions = computed(() => {
  const q = permissionSearchQuery.value.toLocaleLowerCase('tr').trim()
  if (!q) {
    return activeCategoryPermissions.value
  }
  const matches = []
  Object.entries(props.shieldPermissionGroups || {}).forEach(([cat, perms]) => {
    ;(perms || []).forEach((p) => {
      if (`${p.title || ''} ${p.name || ''} ${p.description || ''} ${cat}`.toLocaleLowerCase('tr').includes(q)) {
        matches.push(p)
      }
    })
  })
  return matches
})

/**
 * Toggles a single direct permission if not inherited from a group.
 *
 * @param {string} permName Permission key
 * @returns {void}
 */
const toggleDirectPermission = (permName) => {
  if (getInheritingGroups(permName).length > 0) {
    return
  }
  const next = [...props.userPermissions]
  const idx = next.indexOf(permName)
  if (idx !== -1) {
    next.splice(idx, 1)
  } else {
    next.push(permName)
  }
  emit('update:userPermissions', next)
}

const isCategoryFullySelected = computed(
  () => activeCategoryPermissions.value.length > 0 && activeCategoryPermissions.value.every((p) => getInheritingGroups(p.name).length > 0 || props.userPermissions.includes(p.name))
)

/**
 * Toggles all non-inherited permissions within the active category.
 *
 * @returns {void}
 */
const toggleCategoryPermissions = () => {
  const toggleable = activeCategoryPermissions.value.map((p) => p.name).filter((name) => getInheritingGroups(name).length === 0)
  if (toggleable.length === 0) {
    return
  }
  if (toggleable.every((p) => props.userPermissions.includes(p))) {
    emit('update:userPermissions', props.userPermissions.filter((p) => !toggleable.includes(p)))
  } else {
    const next = [...props.userPermissions]
    toggleable.forEach((p) => {
      if (!next.includes(p)) {
        next.push(p)
      }
    })
    emit('update:userPermissions', next)
  }
}

/**
 * Selects all non-inherited permissions across all categories.
 *
 * @returns {void}
 */
const selectAllDirectPermissions = () => {
  const all = []
  Object.values(props.shieldPermissionGroups || {}).forEach((perms) => {
    ;(perms || []).forEach((p) => {
      if (p?.name && getInheritingGroups(p.name).length === 0) {
        all.push(p.name)
      }
    })
  })
  emit('update:userPermissions', Array.from(new Set([...props.userPermissions, ...all])))
}

/**
 * Clears all directly assigned user permissions.
 *
 * @returns {void}
 */
const clearAllDirectPermissions = () => emit('update:userPermissions', [])
</script>

<template>
  <div class="space-y-6">
    <div v-if="isDirty" class="alert-warning justify-between gap-3 text-xs font-semibold">
      <div class="flex items-center gap-2">
        <i class="pi pi-exclamation-circle text-base shrink-0"></i>
        <span>{{ t('UserMng.unsaved_perms_warning') }}</span>
      </div>
      <button type="button" @click="emit('reset')" class="btn-outline-sm shrink-0">
        <i class="pi pi-undo text-xs"></i>
        <span>{{ t('UserMng.perm_panel.reset_changes_btn') }}</span>
      </button>
    </div>

    <div class="card card-body space-y-4">
      <div class="page-header border-b border-ld pb-3">
        <div class="flex items-center gap-2 flex-wrap">
          <i class="pi pi-shield text-primary text-base"></i>
          <h3 class="text-base font-bold text-ld">{{ t('UserMng.shield_groups_heading') }}</h3>
          <span class="badge-md text-xs font-mono">{{ userGroups.length }} / {{ Object.keys(shieldAllGroups).length }} {{ t('UserMng.perm_panel.group_sfx') }}</span>
        </div>
        <div class="relative w-full sm:w-64">
          <i class="pi pi-search input-icon-left z-10"></i>
          <input v-model="groupSearchQuery" type="text" :placeholder="t('UserMng.perm_panel.search_group_placeholder')" class="form-control pl-9 pr-4 py-2 text-xs" />
        </div>
      </div>
      <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
        <div v-for="group in filteredShieldGroups" :key="group.key" @click="toggleGroup(group.key)" :class="getShieldGroupCardCls(userGroups.includes(group.key))">
          <div v-if="userGroups.includes(group.key)" class="absolute -top-1 -right-1 w-5 h-5 rounded-full bg-primary text-white flex items-center justify-center text-xs shadow z-10"><i class="pi pi-check"></i></div>
          <div :class="[userGroups.includes(group.key) ? 'bg-primary text-white' : 'bg-lightprimary text-primary border border-primary/25', 'w-10 h-10 rounded-xl flex items-center justify-center text-base shrink-0 transition-colors mt-1']"><i :class="getGroupIcon(group.key)"></i></div>
          <span class="text-xs font-bold leading-tight truncate max-w-full">{{ group.title || group.key }}</span>
          <span class="font-mono text-xs text-muted truncate max-w-full">@{{ group.key }}</span>
          <span class="badge-secondary font-mono">{{ getGroupPermissionCount(group.key) }} {{ t('UserMng.perm_panel.permission_sfx') }}</span>
        </div>
      </div>
    </div>

    <div class="card card-body space-y-6">
      <div class="surface-box flex flex-col xl:flex-row xl:items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
          <div class="section-icon-box text-base"><i class="pi pi-key"></i></div>
          <div class="min-w-0">
            <div class="flex items-center gap-2 flex-wrap">
              <h4 class="text-sm font-bold text-ld shrink-0">{{ t('UserMng.perm_panel.permission_matrix_heading') }}</h4>
              <span class="badge-md font-mono text-xs shrink-0">@{{ username }}</span>
              <span class="badge-success font-mono shrink-0">{{ totalActiveCount }} / {{ totalPermissionsCount }} {{ t('UserMng.perm_panel.selected_sfx') }}</span>
              <button v-if="userPermissions.length > 0" type="button" @click="emit('update:selectedCategory', '__direct__')" class="badge-warning font-mono shrink-0 cursor-pointer hover:opacity-85 transition-opacity">
                <i class="pi pi-key text-xs"></i>
                <span>+{{ userPermissions.length }} {{ t('UserMng.direct_perms_sfx') }}</span>
              </button>
            </div>
            <p class="text-xs text-muted mt-0.5 truncate">{{ t('UserMng.permissions_list.assign_direct') }}</p>
          </div>
        </div>
        <div class="flex flex-col sm:flex-row items-center gap-2.5 shrink-0">
          <div class="relative w-full sm:w-64">
            <i class="pi pi-filter input-icon-left z-10"></i>
            <input v-model="permissionSearchQuery" type="text" :placeholder="t('UserMng.perm_panel.search_perm_placeholder')" class="form-control pl-9 pr-7 py-2 text-xs" />
            <button v-if="permissionSearchQuery" type="button" @click="permissionSearchQuery = ''" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld p-0.5 text-xs cursor-pointer"><i class="pi pi-times"></i></button>
          </div>
          <div class="flex items-center gap-2 w-full sm:w-auto">
            <button type="button" @click="selectAllDirectPermissions" class="btn-light-primary shrink-0"><i class="pi pi-check-square text-xs"></i><span>{{ t('UserMng.perm_panel.select_all') }}</span></button>
            <button type="button" @click="clearAllDirectPermissions" class="btn-outline text-xs shrink-0"><i class="pi pi-minus-circle text-xs"></i><span>{{ t('UserMng.perm_panel.clear_all') }}</span></button>
            <button type="button" :disabled="permissionsSaving" @click="emit('save')" class="btn text-xs font-bold shrink-0">
              <i :class="permissionsSaving ? 'pi pi-spin pi-spinner' : 'pi pi-save'" class="text-xs"></i>
              <span>{{ permissionsSaving ? t('UserMng.perm_panel.saving') : t('UserMng.update_roles_and_perms_btn') }}</span>
            </button>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <div class="lg:col-span-4 surface-box p-3 space-y-1.5">
          <h5 class="text-xs font-bold text-muted uppercase tracking-wider px-2.5 py-1 flex items-center justify-between">
            <span>{{ t('UserMng.module_categories_heading') }}</span>
            <span class="text-xs font-mono font-semibold text-primary">{{ Object.keys(shieldPermissionGroups).length }} {{ t('UserMng.perm_panel.category_sfx') }}</span>
          </h5>
          <button type="button" @click="emit('update:selectedCategory', '__direct__')" :class="selectedCategory === '__direct__' ? 'border-warning bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning font-bold shadow-xs ring-1 ring-warning/30' : 'border-transparent text-ld hover:bg-white dark:hover:bg-darkgray/50'" class="w-full p-2.5 rounded-xl border text-left text-xs transition-all flex items-center justify-between gap-2 cursor-pointer">
            <div class="flex items-center gap-2 min-w-0">
              <div :class="[selectedCategory === '__direct__' ? 'bg-warning text-white' : 'bg-lightwarning dark:bg-darkwarning text-warning', 'w-6 h-6 rounded-lg flex items-center justify-center text-xs shrink-0 transition-colors']"><i class="pi pi-key"></i></div>
              <span class="truncate uppercase tracking-wider font-semibold">{{ t('UserMng.direct_perms_category_title') }}</span>
            </div>
            <span :class="userPermissions.length > 0 ? 'badge-warning font-mono shrink-0' : 'badge-neutral font-mono shrink-0'">{{ userPermissions.length }}</span>
          </button>
          <button v-for="(perms, catKey) in shieldPermissionGroups" :key="catKey" type="button" @click="emit('update:selectedCategory', catKey)" :class="getShieldCatBtnCls(selectedCategory === catKey)">
            <div class="flex items-center gap-2 min-w-0">
              <div :class="[selectedCategory === catKey ? 'bg-primary text-white' : 'bg-lightgray dark:bg-darkgray text-muted', 'w-6 h-6 rounded-lg flex items-center justify-center text-xs shrink-0 transition-colors']"><i :class="getCategoryIcon(catKey, shieldCategoryMeta)"></i></div>
              <span class="truncate uppercase tracking-wider font-semibold">{{ formatCategoryName(catKey, shieldCategoryMeta) }}</span>
            </div>
            <div class="flex items-center gap-1 shrink-0">
              <span v-if="getCategoryDirectCount(catKey) > 0" class="badge-warning font-mono shrink-0" :title="t('UserMng.direct_perms_category_title')"><i class="pi pi-key text-xs"></i><span>{{ getCategoryDirectCount(catKey) }}</span></span>
              <span :class="getCategoryActiveCount(catKey) > 0 ? 'badge-success font-mono shrink-0' : 'badge-neutral font-mono shrink-0'">{{ getCategoryActiveCount(catKey) }} / {{ perms.length }}</span>
            </div>
          </button>
        </div>

        <div class="lg:col-span-8 space-y-4">
          <div v-if="selectedCategory === '__direct__' || (selectedCategory && shieldPermissionGroups[selectedCategory])" class="card p-4 space-y-3">
            <div class="page-header gap-2 border-b border-ld pb-3">
              <div class="flex items-center gap-2">
                <div :class="selectedCategory === '__direct__' ? 'bg-lightwarning dark:bg-darkwarning text-warning border-warning/30' : 'bg-lightprimary text-primary border-primary/25'" class="w-8 h-8 rounded-xl border flex items-center justify-center text-sm font-bold">
                  <i :class="selectedCategory === '__direct__' ? 'pi pi-key' : getCategoryIcon(selectedCategory, shieldCategoryMeta)"></i>
                </div>
                <div>
                  <h4 class="text-xs font-bold text-ld uppercase tracking-wider">{{ selectedCategory === '__direct__' ? t('UserMng.direct_perms_category_title') : `${formatCategoryName(selectedCategory, shieldCategoryMeta)} ${t('UserMng.perm_panel.module_permissions_sfx')}` }}</h4>
                  <p class="text-xs text-muted">{{ selectedCategory === '__direct__' ? t('UserMng.direct_perms_category_hint') : t('UserMng.perm_panel.manifest_permissions_hint') }}</p>
                </div>
              </div>
              <button v-if="selectedCategory !== '__direct__'" type="button" @click="toggleCategoryPermissions" class="btn-light-primary shrink-0">
                <i :class="isCategoryFullySelected ? 'pi pi-times-circle' : 'pi pi-check-circle'" class="text-xs"></i>
                <span>{{ isCategoryFullySelected ? t('UserMng.perm_panel.deselect_all_in_category') : t('UserMng.perm_panel.select_all_in_category') }}</span>
              </button>
              <button v-else-if="userPermissions.length > 0" type="button" @click="clearAllDirectPermissions" class="btn-outline text-xs shrink-0">
                <i class="pi pi-minus-circle text-xs"></i>
                <span>{{ t('UserMng.perm_panel.clear_all') }}</span>
              </button>
            </div>
            <div v-if="selectedCategory === '__direct__' && displayedPermissions.length === 0" class="empty-state">
              <i class="pi pi-key text-lg mb-1.5 block text-warning"></i>
              <span>{{ t('UserMng.direct_perms_empty') }}</span>
            </div>
            <div v-if="displayedPermissions.length > 0" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              <label v-for="p in displayedPermissions" :key="p.name" :class="getShieldPermLabelCls(getInheritingGroups(p.name).length > 0 || userPermissions.includes(p.name), getInheritingGroups(p.name).length > 0)">
                <input type="checkbox" :disabled="getInheritingGroups(p.name).length > 0" :checked="getInheritingGroups(p.name).length > 0 || userPermissions.includes(p.name)" @change="toggleDirectPermission(p.name)" class="form-check-input mt-0.5 shrink-0 disabled:opacity-60 disabled:cursor-not-allowed" />
                <div class="min-w-0 flex-1">
                  <div class="flex items-center justify-between gap-1.5 flex-wrap">
                    <div class="text-xs font-bold text-ld truncate">{{ p.title || p.name }}</div>
                    <div class="flex items-center gap-1 shrink-0">
                      <span v-if="selectedCategory === '__direct__' && p._category" class="badge-neutral shrink-0">{{ formatCategoryName(p._category, shieldCategoryMeta) }}</span>
                      <span v-if="getInheritingGroups(p.name).length > 0" class="badge-warning flex items-center gap-1 shrink-0"><i class="pi pi-users text-xs"></i>{{ t('UserMng.inherited_prefix') }}: {{ getInheritingGroups(p.name).map((g) => shieldAllGroups[g]?.title || g).join(', ') }}</span>
                      <span v-else-if="userPermissions.includes(p.name)" class="badge-success flex items-center gap-1 shrink-0"><i class="pi pi-check-circle text-xs"></i>{{ t('UserMng.direct_badge') }}</span>
                    </div>
                  </div>
                  <div class="text-xs font-mono text-primary mt-0.5 truncate">{{ p.name }}</div>
                  <p v-if="p.description" class="text-xs text-muted mt-1 line-clamp-1">{{ p.description }}</p>
                </div>
              </label>
            </div>
          </div>
        </div>
      </div>

      <div class="form-actions">
        <button v-if="isDirty" type="button" @click="emit('reset')" class="btn-outline text-xs">
          <i class="pi pi-undo text-xs"></i>
          <span>{{ t('UserMng.perm_panel.reset_changes_btn') }}</span>
        </button>
        <button type="button" :disabled="permissionsSaving" @click="emit('save')" class="btn px-6 py-2.5 text-xs font-bold">
          <i :class="permissionsSaving ? 'pi pi-spin pi-spinner' : 'pi pi-save'" class="text-xs"></i>
          <span>{{ permissionsSaving ? t('UserMng.perm_panel.saving') : t('UserMng.update_roles_and_perms_btn') }}</span>
        </button>
      </div>
    </div>
  </div>
</template>
