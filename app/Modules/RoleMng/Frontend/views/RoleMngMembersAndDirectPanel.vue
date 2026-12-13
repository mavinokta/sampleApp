<script setup>
/**
 * RoleMngMembersAndDirectPanel.vue — Direct Permissions Tab, Audit Trail Tab, Group Members Modal & Confirm Modal (Vue 3 Parity)
 *
 * Dual-Engine Parity -> `Modules\RoleMng\Views\usermng\groups\direct_and_modal.php`.
 */
import { computed, onMounted, onBeforeUnmount } from 'vue'
import { useI18n } from '@/composables/useI18n'
import { navigateTo } from '@/composables/usePageRouter'
import { auditBadgeClass, formatAuditDiff, formatDateTR } from '@/utils/formatters'
import { ROLEMNG_API } from '../utils/rolemngApi'
import { filterDirectUsersList, filterGroupMembersList } from '../utils/rolemngHelpers'

const props = defineProps({
  activeTab: {
    type: String,
    default: 'matrix'
  },
  directPermissions: {
    type: Object,
    default: () => ({ users: [], summary: { user_count: 0, assignment_count: 0, redundant_count: 0 } })
  },
  auditHistory: {
    type: Array,
    default: () => []
  },
  canViewDetails: {
    type: Boolean,
    default: false
  },
  directSearchQuery: {
    type: String,
    default: ''
  },
  directFilterMode: {
    type: String,
    default: 'all'
  },
  membersModal: {
    type: Object,
    default: () => ({ open: false, loading: false, group: null, members: [], search: '' })
  },
  confirmModal: {
    type: Object,
    default: () => ({ open: false, busy: false, action: '', title: '', desc: '', detail: '', confirmLabel: '', payload: null })
  }
})

const emit = defineEmits([
  'update:directSearchQuery',
  'update:directFilterMode',
  'update:membersSearch',
  'close-members-modal',
  'request-remove-member',
  'request-revoke-permission',
  'close-confirm-modal',
  'execute-confirm'
])

const { t } = useI18n()

const filteredDirectUsers = computed(() => filterDirectUsersList(props.directPermissions?.users, props.directSearchQuery, props.directFilterMode))
const filteredMembers = computed(() => filterGroupMembersList(props.membersModal?.members, props.membersModal?.search))

/**
 * Closes open confirmation or group-members modal when pressing Escape (unless busy).
 *
 * @param {KeyboardEvent} event Keyboard event instance
 * @returns {void}
 */
const handleEscapeKey = (event) => {
  if (event.key !== 'Escape') {
    return
  }
  if (props.confirmModal?.open) {
    if (!props.confirmModal.busy) {
      emit('close-confirm-modal')
    }
    return
  }
  if (props.membersModal?.open) {
    emit('close-members-modal')
  }
}

onMounted(() => {
  if (typeof window !== 'undefined') {
    window.addEventListener('keydown', handleEscapeKey)
  }
})

onBeforeUnmount(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('keydown', handleEscapeKey)
  }
})
</script>

<template>
  <!-- TAB 2: Direct Per-User Permission Overrides -->
  <div v-show="activeTab === 'direct'" class="card card-body p-6 space-y-5">
    <div class="page-header border-b border-ld pb-4">
      <div class="flex items-center gap-3 min-w-0">
        <div class="section-icon-box-warning"><i class="pi pi-user-plus text-base"></i></div>
        <div class="min-w-0">
          <h2 class="section-title">{{ t('RoleMng.direct_heading') }}</h2>
          <p class="section-subtitle mt-0.5">{{ t('RoleMng.direct_subtitle') }}</p>
        </div>
      </div>

      <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 shrink-0">
        <div class="relative w-full sm:w-64">
          <i class="pi pi-search input-icon-left"></i>
          <input
            :value="directSearchQuery"
            @input="emit('update:directSearchQuery', $event.target.value)"
            type="text"
            maxlength="100"
            :aria-label="t('RoleMng.search_direct_placeholder')"
            :placeholder="t('RoleMng.search_direct_placeholder')"
            class="form-control pl-9 pr-7 py-2 text-xs"
          />
          <button
            v-if="directSearchQuery"
            type="button"
            @click="emit('update:directSearchQuery', '')"
            :aria-label="t('RoleMng.clear_all')"
            class="input-icon-right hover:text-ld p-0.5 cursor-pointer"
          >
            <i class="pi pi-times"></i>
          </button>
        </div>
        <nav class="sub-tab-bar" role="tablist">
          <button type="button" role="tab" :aria-selected="directFilterMode === 'all'" @click="emit('update:directFilterMode', 'all')" :class="{ 'sub-tab-item-active': directFilterMode === 'all' }" class="sub-tab-item">
            {{ t('RoleMng.filter_all') }}
          </button>
          <button type="button" role="tab" :aria-selected="directFilterMode === 'extra'" @click="emit('update:directFilterMode', 'extra')" :class="{ 'sub-tab-item-active': directFilterMode === 'extra' }" class="sub-tab-item">
            {{ t('RoleMng.filter_extra_only') }}
          </button>
          <button type="button" role="tab" :aria-selected="directFilterMode === 'redundant'" @click="emit('update:directFilterMode', 'redundant')" :class="{ 'sub-tab-item-active': directFilterMode === 'redundant' }" class="sub-tab-item">
            {{ t('RoleMng.filter_redundant_only') }}
          </button>
        </nav>
      </div>
    </div>

    <div v-if="!canViewDetails" class="alert-info items-center text-xs">
      <i class="pi pi-info-circle text-sm shrink-0"></i>
      <span>{{ t('RoleMng.view_details_restricted') }}</span>
    </div>

    <div v-else class="overflow-x-auto rounded-md border border-ld">
      <table class="w-full text-left border-collapse">
        <thead>
          <tr class="table-header-row">
            <th class="py-3.5 px-4">{{ t('RoleMng.col_user') }}</th>
            <th class="py-3.5 px-4">{{ t('RoleMng.col_roles') }}</th>
            <th class="py-3.5 px-4">{{ t('RoleMng.col_direct_perms') }}</th>
            <th class="py-3.5 px-4 text-right w-28">{{ t('RoleMng.col_actions') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
          <tr v-if="filteredDirectUsers.length === 0">
            <td colspan="4" class="empty-state">{{ t('RoleMng.direct_empty') }}</td>
          </tr>
          <tr v-for="dUser in filteredDirectUsers" :key="dUser.id" class="table-row bg-white dark:bg-dark">
            <td class="py-3.5 px-4 align-top">
              <div class="font-bold text-ld">{{ dUser.full_name || dUser.username }}</div>
              <div class="font-mono text-muted mt-0.5">@{{ dUser.username }}{{ dUser.email ? ' · ' + dUser.email : '' }}</div>
            </td>
            <td class="py-3.5 px-4 align-top">
              <div class="flex flex-wrap gap-1">
                <span v-for="gName in (dUser.groups || [])" :key="gName" class="badge-primary font-mono">@{{ gName }}</span>
              </div>
            </td>
            <td class="py-3.5 px-4 align-top">
              <div class="flex flex-wrap gap-1.5">
                <div
                  v-for="dPerm in (dUser.permissions || [])"
                  :key="dPerm.key"
                  :class="dPerm.redundant ? 'bg-lightwarning dark:bg-darkwarning border-warning/40 text-warningemphasis dark:text-warning' : 'bg-lightprimary border-primary/20 text-primary'"
                  class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border text-xs"
                >
                  <span class="font-mono font-bold">{{ dPerm.key }}</span>
                  <span :title="dPerm.redundant ? t('RoleMng.badge_redundant_hint') : ''" class="opacity-80">
                    ({{ dPerm.redundant ? t('RoleMng.badge_redundant') : t('RoleMng.badge_extra') }})
                  </span>
                  <button
                    v-if="dPerm.can_revoke"
                    type="button"
                    @click="emit('request-revoke-permission', dUser, dPerm.key)"
                    :title="t('RoleMng.revoke_perm_btn')"
                    :aria-label="t('RoleMng.revoke_perm_btn')"
                    class="ml-0.5 hover:text-error transition-colors cursor-pointer p-0.5"
                  >
                    <i class="pi pi-times text-xs"></i>
                  </button>
                </div>
              </div>
            </td>
            <td class="py-3.5 px-4 text-right align-top whitespace-nowrap">
              <div class="table-actions">
                <a
                  v-if="dUser.can_view_user"
                  :href="`${ROLEMNG_API.userEditBase}/${dUser.id}`"
                  @click.prevent="navigateTo(`${ROLEMNG_API.userEditBase}/${dUser.id}`)"
                  :title="t('RoleMng.go_to_user_btn')"
                  :aria-label="t('RoleMng.go_to_user_btn')"
                  class="btn-action-edit"
                >
                  <i class="pi pi-user-edit text-xs"></i>
                </a>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <!-- TAB 3: Role & Permission Audit Trail -->
  <div v-show="activeTab === 'audit'" class="card card-body p-6 space-y-5">
    <div class="page-header border-b border-ld pb-4">
      <div class="flex items-center gap-3 min-w-0">
        <div class="section-icon-box-secondary"><i class="pi pi-history text-base"></i></div>
        <div class="min-w-0">
          <h2 class="section-title">{{ t('RoleMng.audit_heading') }}</h2>
          <p class="section-subtitle mt-0.5">{{ t('RoleMng.audit_subtitle') }}</p>
        </div>
      </div>
    </div>

    <div v-if="!canViewDetails" class="alert-info items-center text-xs">
      <i class="pi pi-info-circle text-sm shrink-0"></i>
      <span>{{ t('RoleMng.view_details_restricted') }}</span>
    </div>
    <div v-else-if="auditHistory.length === 0" class="empty-state">
      {{ t('RoleMng.audit_empty') }}
    </div>
    <div v-else class="timeline-list">
      <div v-for="log in auditHistory" :key="log.id || log.created_at" class="timeline-card">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2 flex-wrap">
            <span :class="auditBadgeClass(log.action)">{{ log.action }}</span>
            <span class="text-xs font-mono font-semibold text-ld">@{{ log.username || t('RoleMng.audit_system_user') }}</span>
          </div>
          <span class="text-xs font-mono text-muted">{{ formatDateTR(log.created_at) }}</span>
        </div>
        <div v-for="(diff, field) in (log.details?.changes || {})" :key="field" class="diff-row">
          <span class="font-semibold text-ld">{{ field }}:</span>
          <span class="line-through text-erroremphasis dark:text-error bg-lighterror dark:bg-darkerror px-1.5 py-0.5 rounded font-mono">{{ formatAuditDiff(diff, 'old') }}</span>
          <i class="pi pi-arrow-right text-xs text-muted"></i>
          <span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1.5 py-0.5 rounded font-mono font-semibold">{{ formatAuditDiff(diff, 'new') }}</span>
        </div>
      </div>
    </div>
  </div>

  <!-- Group Members Modal -->
  <Teleport to="body">
    <div v-if="membersModal.open" role="dialog" aria-modal="true" @click.self="emit('close-members-modal')" class="modal-backdrop">
      <div class="modal-card max-w-3xl w-full p-6 space-y-4">
        <div class="page-header border-b border-ld pb-3">
          <div class="flex items-center gap-3 min-w-0">
            <div class="section-icon-box"><i class="pi pi-users text-base"></i></div>
            <div class="min-w-0">
              <h3 class="text-sm font-bold text-ld truncate">
                {{ (membersModal.group?.title || membersModal.group?.name || '') }} — {{ t('RoleMng.members_modal_title') }}
              </h3>
              <p class="text-xs font-mono text-muted" v-if="membersModal.group">
                @{{ membersModal.group.name }} · {{ filteredMembers.length }} {{ t('RoleMng.person_sfx') }}
              </p>
            </div>
          </div>
          <button type="button" @click="emit('close-members-modal')" :aria-label="t('RoleMng.cancel_btn')" class="text-muted hover:text-ld p-1.5 cursor-pointer">
            <i class="pi pi-times text-sm"></i>
          </button>
        </div>

        <div class="relative">
          <i class="pi pi-search input-icon-left"></i>
          <input
            :value="membersModal.search"
            @input="emit('update:membersSearch', $event.target.value)"
            type="text"
            maxlength="100"
            :aria-label="t('RoleMng.search_member_placeholder')"
            :placeholder="t('RoleMng.search_member_placeholder')"
            class="form-control pl-9 pr-7 py-2 text-xs"
          />
          <button
            v-if="membersModal.search"
            type="button"
            @click="emit('update:membersSearch', '')"
            :aria-label="t('RoleMng.clear_all')"
            class="input-icon-right hover:text-ld p-0.5 cursor-pointer"
          >
            <i class="pi pi-times"></i>
          </button>
        </div>

        <div v-if="membersModal.loading" class="py-8 text-center text-xs text-muted">
          <i class="pi pi-spin pi-spinner mr-1.5"></i>
          <span>{{ t('RoleMng.loading_members') }}</span>
        </div>

        <div v-else class="max-h-96 overflow-y-auto divide-y divide-border dark:divide-darkborder rounded-md border border-ld">
          <div v-if="filteredMembers.length === 0" class="empty-state">
            {{ t('RoleMng.members_modal_empty') }}
          </div>
          <div
            v-for="member in filteredMembers"
            :key="member.id"
            class="p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-dark"
          >
            <div class="min-w-0 space-y-1">
              <div class="flex items-center gap-2 flex-wrap">
                <span class="text-xs font-bold text-ld">{{ member.full_name || member.username }}</span>
                <span class="font-mono text-xs text-muted">@{{ member.username }}</span>
                <span :class="member.active ? 'badge-success' : 'badge-neutral'">
                  {{ member.active ? t('RoleMng.status_active') : t('RoleMng.status_passive') }}
                </span>
              </div>
              <div class="text-xs text-muted flex items-center gap-3 flex-wrap">
                <span v-if="member.email">{{ member.email }}</span>
                <span v-if="member.assigned_at">{{ t('RoleMng.assigned_at_col') }}: {{ String(member.assigned_at).slice(0, 10) }}</span>
              </div>
            </div>
            <div class="table-actions shrink-0">
              <a
                v-if="member.can_view_user"
                :href="`${ROLEMNG_API.userEditBase}/${member.id}`"
                @click.prevent="navigateTo(`${ROLEMNG_API.userEditBase}/${member.id}`)"
                :title="t('RoleMng.go_to_user_btn')"
                :aria-label="t('RoleMng.go_to_user_btn')"
                class="btn-action-edit"
              >
                <i class="pi pi-user-edit text-xs"></i>
              </a>
              <button
                v-if="member.can_remove"
                type="button"
                @click="emit('request-remove-member', member)"
                :title="t('RoleMng.remove_from_group_btn')"
                :aria-label="t('RoleMng.remove_from_group_btn')"
                class="btn-action-delete"
              >
                <i class="pi pi-user-minus text-xs"></i>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </Teleport>

  <!-- Confirmation Modal -->
  <Teleport to="body">
    <div v-if="confirmModal.open" role="dialog" aria-modal="true" @click.self="!confirmModal.busy && emit('close-confirm-modal')" class="modal-backdrop">
      <div class="modal-card max-w-md w-full p-6 space-y-4">
        <div class="flex items-start gap-3">
          <div class="section-icon-box-error shrink-0"><i class="pi pi-exclamation-triangle text-base"></i></div>
          <div class="space-y-1">
            <h3 class="text-sm font-bold text-ld">{{ confirmModal.title }}</h3>
            <p class="text-xs text-muted leading-relaxed">{{ confirmModal.desc }}</p>
            <div class="text-xs font-mono font-bold text-primary pt-1">{{ confirmModal.detail }}</div>
          </div>
        </div>
        <div class="form-actions">
          <button type="button" @click="emit('close-confirm-modal')" :disabled="confirmModal.busy" class="btn-outline">
            <span>{{ t('RoleMng.cancel_btn') }}</span>
          </button>
          <button type="button" @click="emit('execute-confirm')" :disabled="confirmModal.busy" class="btn-error">
            <i :class="confirmModal.busy ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-check text-xs'"></i>
            <span>{{ confirmModal.confirmLabel || t('RoleMng.confirm_btn') }}</span>
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
