<script setup>
/**
 * ============================================================================
 * ModuleMng — Edit Sub-Tab 3 (System & Data) & Direct Permission Modal
 * (`ModuleMngEditSystemPanel.vue`)
 * ============================================================================
 * Extracted from `ModuleMngEditPanel.vue` to keep components modular and well below
 * file-size limits while maintaining 100% HTML parity with `system_tab.php`.
 */
import { useI18n } from '@/composables/useI18n'
import { navigateTo } from '@/composables/usePageRouter'
import { buildAppUrl, groupBadgeCls } from '../utils/modulemngApi'

const { t } = useI18n()

defineProps({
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

const emit = defineEmits([
  'sync-module',
  'open-perm-users',
  'close-perm-users',
  'search-perm-users',
  'fetch-perm-users',
  'revoke-perm-user'
])
</script>

<template>
  <div class="space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- Sidebar Menu Card -->
      <div class="card card-body p-6 flex flex-col justify-between gap-4">
        <div class="space-y-4">
          <div class="section-header">
            <div class="flex items-center gap-2.5">
              <div class="section-icon-box-secondary"><i class="pi pi-bars text-sm"></i></div>
              <div>
                <h3 class="text-sm font-bold text-ld">{{ t('ModuleMng.col_sidebar_menu') }}</h3>
                <p class="text-xs text-muted">{{ t('ModuleMng.sys_menu_sub') }}</p>
              </div>
            </div>
            <span class="badge-secondary">{{ (editModal.capabilities?.menuItems?.length || 0) }} {{ t('ModuleMng.menu_unit') }}</span>
          </div>
          <div v-if="editModal.capabilities?.menuItems?.length" class="space-y-2 max-h-80 overflow-y-auto pr-1">
            <div
              v-for="(mItem, mIdx) in editModal.capabilities.menuItems"
              :key="mIdx"
              class="flex items-center justify-between gap-2 p-2.5 rounded-md border border-ld bg-lightgray/70 dark:bg-darkgray/40"
            >
              <div class="flex items-center gap-2.5 min-w-0">
                <i :class="(mItem.icon || 'pi pi-circle') + ' text-xs text-secondary shrink-0'"></i>
                <div class="min-w-0">
                  <div class="text-xs font-semibold text-ld truncate">{{ mItem.title }}</div>
                  <div class="text-xs font-mono text-muted truncate">{{ mItem.path }}</div>
                </div>
              </div>
              <a :href="buildAppUrl(mItem.path, baseUrl)" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-primary hover:underline shrink-0">{{ t('ModuleMng.open_link') }}</a>
            </div>
          </div>
          <div v-else class="text-xs text-muted py-6 text-center">{{ t('ModuleMng.sys_no_menu') }}</div>
        </div>
        <div class="pt-3 border-t border-ld flex items-center justify-between gap-2">
          <a v-if="canAccessMenuMng" :href="buildAppUrl('/menumng', baseUrl)" @click.prevent="navigateTo('/menumng')" class="text-xs font-semibold text-primary hover:underline">{{ t('ModuleMng.go_to_menumng') }} →</a>
          <span v-else class="text-xs text-muted">{{ t('ModuleMng.go_to_menumng') }}</span>
          <button
            v-if="canAction"
            type="button"
            :disabled="busyKey === 'sync:' + editModal.key + ':menu'"
            @click="emit('sync-module', editModal.key, 'menu')"
            :title="t('ModuleMng.repair_menu_hint')"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-secondary/30 bg-lightsecondary hover:opacity-90 text-secondary text-xs font-semibold transition cursor-pointer disabled:opacity-50"
          >
            <i :class="(busyKey === 'sync:' + editModal.key + ':menu' ? 'pi pi-spin pi-spinner' : 'pi pi-refresh') + ' text-xs'"></i>
            <span>{{ t('ModuleMng.repair_menu_btn') }}</span>
          </button>
        </div>
      </div>

      <!-- RBAC Card -->
      <div class="card card-body p-6 flex flex-col justify-between gap-4">
        <div class="space-y-4">
          <div class="section-header">
            <div class="flex items-center gap-2.5">
              <div class="section-icon-box-warning"><i class="pi pi-shield text-sm"></i></div>
              <div>
                <h3 class="text-sm font-bold text-ld">{{ t('ModuleMng.col_rbac') }} {{ t('ModuleMng.sys_rbac_matrix_sfx') }}</h3>
                <p class="text-xs text-muted">{{ t('ModuleMng.sys_rbac_sub') }}</p>
              </div>
            </div>
            <span class="badge-warning">{{ (editModal.capabilities?.permissionList?.length || 0) }} {{ t('ModuleMng.perm_unit') }}</span>
          </div>
          <div v-if="editModal.capabilities?.matrixList?.length" class="p-3 rounded-md bg-lightprimary/60 border border-primary/20 space-y-2">
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold tracking-wide text-primary flex items-center gap-1.5">
                <i class="pi pi-users text-xs"></i>
                <span>{{ t('ModuleMng.preset_matrix_title') }}</span>
              </span>
              <span class="text-xs font-mono font-bold text-primary">{{ editModal.capabilities.matrixList.length }} {{ t('ModuleMng.role_group_unit') }}</span>
            </div>
            <div class="space-y-2">
              <div
                v-for="(mRow, mIdx) in editModal.capabilities.matrixList"
                :key="mIdx"
                class="p-2.5 rounded-md bg-white dark:bg-dark border border-ld flex items-start justify-between gap-3"
              >
                <div class="flex flex-col items-start gap-1 min-w-0">
                  <span :class="groupBadgeCls(mRow.group, true)">@{{ mRow.group }}</span>
                  <span class="text-xs font-semibold text-ld">{{ mRow.title }}</span>
                  <span v-if="mRow.isCustomGroup" class="badge-warning whitespace-nowrap">{{ t('ModuleMng.module_role_badge') }}</span>
                  <span v-if="mRow.isDbModified" class="badge-secondary whitespace-nowrap" :title="t('ModuleMng.db_custom_hint')">{{ t('ModuleMng.db_custom_badge') }}</span>
                </div>
                <div class="flex flex-col items-end gap-1 shrink-0">
                  <span v-for="(rule, rIdx) in (mRow.rules || [])" :key="rIdx" class="badge-neutral font-mono">{{ rule }}</span>
                </div>
              </div>
            </div>
          </div>
          <div v-if="editModal.capabilities?.permissionList?.length" class="space-y-2 max-h-72 overflow-y-auto pr-1">
            <div class="text-xs font-bold tracking-wide text-muted px-0.5">{{ t('ModuleMng.defined_perm_keys_title') }}</div>
            <div
              v-for="(perm, permIdx) in editModal.capabilities.permissionList"
              :key="permIdx"
              class="p-2.5 rounded-md border border-ld bg-lightgray/70 dark:bg-darkgray/40 space-y-1.5"
            >
              <div class="flex items-center justify-between gap-2 flex-wrap">
                <span class="text-xs font-mono font-bold text-warningemphasis dark:text-warning">{{ perm.key }}</span>
                <button
                  v-if="(perm.directUserCount || perm.directUsers?.length || 0) > 0"
                  type="button"
                  @click="emit('open-perm-users', perm)"
                  class="badge-success cursor-pointer hover:opacity-90 transition"
                >
                  <i class="pi pi-users text-xs"></i>
                  <span>{{ t('ModuleMng.direct_perm_prefix') }}: {{ perm.directUserCount || perm.directUsers.length }} {{ t('ModuleMng.member_unit') }}</span>
                  <i class="pi pi-external-link text-xs"></i>
                </button>
                <a
                  v-else-if="canAccessUserMng"
                  :href="buildAppUrl('/usermng', baseUrl)"
                  @click.prevent="navigateTo('/usermng')"
                  class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-white dark:bg-dark text-muted hover:text-primary border border-ld transition"
                  :title="t('ModuleMng.assign_direct_perm_hint')"
                >
                  <i class="pi pi-user text-xs"></i>
                  <span>{{ t('ModuleMng.direct_perm_zero') }} →</span>
                </a>
                <span v-else class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-white dark:bg-dark text-muted border border-ld">
                  <i class="pi pi-user text-xs"></i>
                  <span>{{ t('ModuleMng.direct_perm_zero') }}</span>
                </span>
              </div>
              <div class="text-xs text-muted">{{ perm.description }}</div>
            </div>
          </div>
          <div v-else class="text-xs text-muted py-6 text-center">{{ t('ModuleMng.sys_no_perms') }}</div>
        </div>
        <div class="pt-3 border-t border-ld flex items-center justify-between gap-2">
          <a v-if="canAccessRoleMng" :href="buildAppUrl('/rolemng', baseUrl)" @click.prevent="navigateTo('/rolemng')" class="text-xs font-semibold text-primary hover:underline">{{ t('ModuleMng.go_to_rolemng') }} →</a>
          <span v-else class="text-xs text-muted">{{ t('ModuleMng.go_to_rolemng') }}</span>
          <button
            v-if="canAction && isSuperadmin"
            type="button"
            :disabled="busyKey === 'sync:' + editModal.key + ':rbac'"
            @click="emit('sync-module', editModal.key, 'rbac')"
            :title="t('ModuleMng.repair_matrix_hint')"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-warning/30 bg-lightwarning dark:bg-darkwarning hover:opacity-90 text-warningemphasis dark:text-warning text-xs font-semibold transition cursor-pointer disabled:opacity-50"
          >
            <i :class="(busyKey === 'sync:' + editModal.key + ':rbac' ? 'pi pi-spin pi-spinner' : 'pi pi-refresh') + ' text-xs'"></i>
            <span>{{ t('ModuleMng.repair_matrix_btn') }}</span>
          </button>
        </div>
      </div>

      <!-- SQL Tables Card -->
      <div class="card card-body p-6 flex flex-col justify-between gap-4">
        <div class="space-y-4">
          <div class="section-header">
            <div class="flex items-center gap-2.5">
              <div class="section-icon-box-success"><i class="pi pi-database text-sm"></i></div>
              <div>
                <h3 class="text-sm font-bold text-ld">{{ t('ModuleMng.col_sql_table') }}</h3>
                <p class="text-xs text-muted">{{ t('ModuleMng.sys_sql_sub') }}</p>
              </div>
            </div>
            <span
              :class="editModal.dbStatus?.ready ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success' : 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error'"
              class="px-2.5 py-0.5 rounded-full text-xs font-bold"
            >
              {{ editModal.dbStatus?.installedTables !== undefined ? (editModal.dbStatus.installedTables + '/' + editModal.dbStatus.totalTables + ' ' + t('ModuleMng.table_unit')) : ('0 ' + t('ModuleMng.table_unit')) }}
            </span>
          </div>
          <div v-if="editModal.capabilities?.tableList?.length" class="space-y-2 max-h-80 overflow-y-auto pr-1">
            <div
              v-for="(tItem, tIdx) in editModal.capabilities.tableList"
              :key="tIdx"
              class="flex items-center justify-between gap-2 p-2.5 rounded-md border border-ld bg-lightgray/70 dark:bg-darkgray/40"
            >
              <span class="text-xs font-mono font-semibold text-ld">{{ tItem.name }}</span>
              <span
                :class="tItem.installed ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success' : 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error'"
                class="px-2 py-0.5 rounded text-xs font-bold"
              >
                {{ tItem.installed ? ('✔ ' + t('ModuleMng.table_installed')) : ('✖ ' + t('ModuleMng.table_missing_short')) }}
              </span>
            </div>
          </div>
          <div v-else class="text-xs text-muted py-6 text-center">{{ t('ModuleMng.sys_no_tables') }}</div>
        </div>
        <div class="pt-3 border-t border-ld flex items-center justify-between gap-2">
          <button
            v-if="canAction && editModal.dbStatus?.hasSchemaFile && !editModal.dbStatus?.ready"
            type="button"
            :disabled="busyKey === 'sync:' + editModal.key + ':sql'"
            @click="emit('sync-module', editModal.key, 'sql')"
            class="w-full inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-md border border-warning/30 bg-lightwarning dark:bg-darkwarning hover:opacity-90 text-warningemphasis dark:text-warning text-xs font-bold transition cursor-pointer disabled:opacity-50"
          >
            <i :class="(busyKey === 'sync:' + editModal.key + ':sql' ? 'pi pi-spin pi-spinner' : 'pi pi-database') + ' text-xs'"></i>
            <span>{{ t('ModuleMng.create_missing_tables_btn') }}</span>
          </button>
          <div
            v-else
            class="w-full flex items-center justify-center gap-1.5 py-1.5 text-xs font-semibold"
            :class="(editModal.dbStatus?.hasSchemaFile && !editModal.dbStatus?.ready) ? 'text-warningemphasis dark:text-warning' : 'text-successemphasis dark:text-success'"
          >
            <i :class="(editModal.dbStatus?.hasSchemaFile && !editModal.dbStatus?.ready) ? 'pi pi-exclamation-triangle' : 'pi pi-check-circle'" class="text-xs"></i>
            <span>{{ (editModal.dbStatus?.hasSchemaFile && !editModal.dbStatus?.ready) ? t('ModuleMng.table_missing_short') : t('ModuleMng.all_tables_ready_msg') }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- DIRECT PERMISSION USERS MODAL -->
    <Teleport to="body">
      <div v-if="permUsersModal.open" class="modal-backdrop" role="dialog" aria-modal="true" @click.self="emit('close-perm-users')">
        <div class="modal-card w-full max-w-2xl p-0 overflow-hidden flex flex-col max-h-[85vh]">
          <div class="p-5 border-b border-ld flex items-start justify-between gap-4 bg-lightgray/60 dark:bg-darkgray/40">
            <div class="flex items-start gap-3 min-w-0">
              <div class="section-icon-box-success"><i class="pi pi-users text-base"></i></div>
              <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                  <h3 class="text-sm font-bold text-ld">{{ t('ModuleMng.perm_users_title') }}</h3>
                  <span class="badge-warning font-mono">{{ permUsersModal.permission }}</span>
                  <span class="badge-success">{{ t('ModuleMng.total_label') }} {{ permUsersModal.overallTotal }} {{ t('ModuleMng.member_unit') }}</span>
                </div>
                <p class="text-xs text-muted mt-1">{{ permUsersModal.description }}</p>
              </div>
            </div>
            <button type="button" @click="emit('close-perm-users')" :aria-label="t('ModuleMng.close_btn')" class="w-8 h-8 rounded-md border border-ld bg-white dark:bg-dark text-muted hover:text-ld flex items-center justify-center transition cursor-pointer shrink-0">
              <i class="pi pi-times text-xs"></i>
            </button>
          </div>
          <div class="px-5 py-3.5 border-b border-ld space-y-1.5">
            <div class="flex items-center gap-2.5 w-full rounded-md border border-ld bg-lightgray/70 dark:bg-darkgray/60 px-3.5 py-2 focus-within:border-primary focus-within:bg-white dark:focus-within:bg-dark transition">
              <i class="pi pi-search text-xs text-muted shrink-0"></i>
              <input
                type="text"
                v-model="permUsersModal.search"
                maxlength="120"
                @input="emit('search-perm-users')"
                :placeholder="t('ModuleMng.perm_users_search_ph')"
                class="w-full bg-transparent border-0 p-0 text-xs text-ld placeholder:text-muted focus:outline-hidden focus:ring-0"
              />
              <button v-if="permUsersModal.search.length > 0" type="button" @click="permUsersModal.search = ''; emit('fetch-perm-users', 1)" :aria-label="t('ModuleMng.close_btn')" class="text-muted hover:text-ld cursor-pointer shrink-0">
                <i class="pi pi-times-circle text-xs"></i>
              </button>
            </div>
            <div class="flex items-center justify-between text-xs text-muted px-0.5">
              <span v-show="permUsersModal.search.trim().length > 0 && permUsersModal.search.trim().length < 3" class="text-warningemphasis dark:text-warning font-medium">{{ t('ModuleMng.perm_users_min_chars') }}</span>
              <span v-show="permUsersModal.search.trim().length === 0 || permUsersModal.search.trim().length >= 3">{{ t('ModuleMng.perm_users_per_page_hint') }}</span>
              <span>{{ t('ModuleMng.matched_label') }}: {{ permUsersModal.total }} / {{ t('ModuleMng.total_label') }}: {{ permUsersModal.overallTotal }} {{ t('ModuleMng.member_unit') }}</span>
            </div>
          </div>
          <div class="p-5 overflow-y-auto space-y-2 flex-1">
            <div v-if="permUsersModal.loading" class="empty-state flex flex-col items-center gap-2">
              <i class="pi pi-spin pi-spinner text-lg text-primary"></i>
              <span>{{ t('ModuleMng.perm_users_loading') }}</span>
            </div>
            <div v-else-if="permUsersModal.users.length > 0" class="space-y-2">
              <div
                v-for="(uItem, uIdx) in permUsersModal.users"
                :key="uItem.userId || uIdx"
                class="page-header gap-2.5 p-3 rounded-md bg-lightgray/70 dark:bg-darkgray/50 border border-ld hover:border-success/40 transition"
              >
                <div class="flex items-center gap-2.5 flex-wrap min-w-0">
                  <div class="section-icon-box-success"><i class="pi pi-user text-xs"></i></div>
                  <div class="flex items-center gap-2 flex-wrap min-w-0">
                    <span class="text-xs font-bold text-ld">{{ uItem.fullName }}</span>
                    <span class="text-xs font-mono text-muted">@{{ uItem.username }}</span>
                    <span v-for="(gName, gIdx) in (uItem.groups || [])" :key="gIdx" :class="groupBadgeCls(gName, false)">@{{ gName }}</span>
                  </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                  <button
                    v-if="canAction && uItem.canRevoke !== false"
                    type="button"
                    :disabled="permUsersModal.revokingUserId === uItem.userId"
                    @click="emit('revoke-perm-user', uItem)"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md bg-lighterror dark:bg-darkerror hover:opacity-90 border border-error/30 text-xs font-semibold text-erroremphasis dark:text-error transition cursor-pointer disabled:opacity-50"
                    :title="t('ModuleMng.revoke_perm_hint')"
                  >
                    <i :class="(permUsersModal.revokingUserId === uItem.userId ? 'pi pi-spin pi-spinner' : 'pi pi-trash') + ' text-xs'"></i>
                    <span>{{ t('ModuleMng.revoke_perm_btn') }}</span>
                  </button>
                  <a
                    v-if="uItem.editUrl"
                    :href="uItem.editUrl"
                    @click.prevent="emit('close-perm-users'); navigateTo(uItem.editUrl)"
                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-md bg-white dark:bg-dark border border-ld text-xs font-semibold text-primary hover:bg-lightprimary transition shrink-0"
                  >
                    <span>{{ t('ModuleMng.user_perm_link') }}</span>
                    <i class="pi pi-arrow-right text-xs"></i>
                  </a>
                </div>
              </div>
            </div>
            <div v-else class="empty-state">{{ t('ModuleMng.perm_users_empty') }}</div>
          </div>
          <div class="px-5 py-3.5 border-t border-ld bg-lightgray/60 dark:bg-darkgray/40 page-header">
            <div class="flex items-center gap-3 text-xs text-muted">
              <span>{{ t('ModuleMng.page_label') }} {{ permUsersModal.page }} / {{ permUsersModal.totalPages }}</span>
              <template v-if="canAccessUserMng">
                <span>•</span>
                <a :href="buildAppUrl('/usermng', baseUrl)" @click.prevent="emit('close-perm-users'); navigateTo('/usermng')" class="font-semibold text-primary hover:underline">{{ t('ModuleMng.all_users_link') }} →</a>
              </template>
            </div>
            <div class="flex items-center gap-2">
              <div v-if="permUsersModal.totalPages > 1" class="flex items-center gap-1.5">
                <button type="button" :disabled="permUsersModal.page <= 1 || permUsersModal.loading" @click="emit('fetch-perm-users', permUsersModal.page - 1)" class="px-3 py-1.5 rounded-md border border-ld bg-white dark:bg-dark text-xs font-semibold text-ld hover:bg-lightgray dark:hover:bg-darkgray disabled:opacity-40 cursor-pointer transition">&larr; {{ t('ModuleMng.prev_btn') }}</button>
                <button type="button" :disabled="permUsersModal.page >= permUsersModal.totalPages || permUsersModal.loading" @click="emit('fetch-perm-users', permUsersModal.page + 1)" class="px-3 py-1.5 rounded-md border border-ld bg-white dark:bg-dark text-xs font-semibold text-ld hover:bg-lightgray dark:hover:bg-darkgray disabled:opacity-40 cursor-pointer transition">{{ t('ModuleMng.next_btn') }} &rarr;</button>
              </div>
              <button type="button" @click="emit('close-perm-users')" class="btn-outline-sm">{{ t('ModuleMng.close_btn') }}</button>
            </div>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>
