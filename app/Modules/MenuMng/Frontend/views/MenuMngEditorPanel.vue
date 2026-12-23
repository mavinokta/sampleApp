<script setup>
/**
 * MenuMngEditorPanel.vue (Sidebar Menu Item & Header Split-Pane Editor Card)
 *
 * Sibling component of `UserMngMenu.vue` containing the split-pane scrollable menu
 * creation/edit form with pinned header, pinned Save/Reset footer, multilingual title
 * matrix, route/controller suggestion picker, and live color preview.
 */
import { computed, ref } from 'vue'
import { useI18n } from '@/composables/useI18n'
import { usePageRouter } from '@/composables/usePageRouter'
import {
  MENU_COLOR_PALETTE,
  computeMenuSortOrderOptions,
  getColorDotClass,
  getPreviewMainBtnClasses,
  getPreviewMainIconClasses,
  getPreviewSubIconClasses,
  getPreviewSubLinkClasses,
  mapToPrimeIcon,
  resolveDefaultMenuColor,
  resolveEffectiveMenuColor,
  resolveMenuLangLabel,
  resolveParentHeaderMeta
} from '../utils/menumngApi'

const props = defineProps({
  activeForm: { type: Object, required: true },
  menuTree: { type: Array, default: () => [] },
  languages: { type: Array, default: () => [] },
  parentHeaderOptions: { type: Array, default: () => [] },
  allPermissions: { type: Array, default: () => [] },
  controllerNames: { type: Array, default: () => [] },
  availableRoutes: { type: Array, default: () => [] },
  selectedController: { type: [String, null], default: null },
  selectedRoute: { type: [String, null], default: null },
  saving: { type: Boolean, default: false },
  isDirty: { type: Boolean, default: false }
})

const emit = defineEmits([
  'update:selectedController',
  'update:selectedRoute',
  'submit',
  'reset',
  'open-icon-modal',
  'parent-change',
  'controller-change',
  'route-select',
  'primary-title-input',
  'lang-title-input'
])

const { t, currentLang } = useI18n()
const { navigateTo } = usePageRouter()

const showTitleLangs = ref(false)

const headerBehaviorOpts = computed(() => [
  { key: 'group', icon: 'pi pi-folder', label: t('MenuMng.header_type_group'), short: t('MenuMng.header_type_group_short') },
  { key: 'direct', icon: 'pi pi-link', label: t('MenuMng.header_type_direct'), short: t('MenuMng.header_type_direct_short') }
])

const editorCardTitle = computed(() => {
  if (props.activeForm?.id) {
    return t('MenuMng.form_edit')
  }
  return Number(props.activeForm?.is_header) === 1 ? t('MenuMng.new_main_header') : t('MenuMng.new_menu_item')
})
const filledLangCount = computed(() => {
  const map = props.activeForm?.title_lang || {}
  return (props.languages || []).filter((l) => map[l.code] && String(map[l.code]).trim() !== '').length
})

const sortOrderOptions = computed(() => computeMenuSortOrderOptions(props.activeForm, props.menuTree, t))
const parentMeta = computed(() => resolveParentHeaderMeta(props.activeForm, props.menuTree))
const isSubMenuForm = computed(() => Boolean(parentMeta.value))
const defaultColorKey = computed(() => resolveDefaultMenuColor(props.activeForm, props.menuTree))
const effectiveColorKey = computed(() => resolveEffectiveMenuColor(props.activeForm, props.menuTree))
const formattedPermissions = computed(() =>
  (props.allPermissions || []).map((p) => {
    const name = typeof p === 'string' ? p : (p?.name || '')
    const title = typeof p === 'string' ? '' : (p?.title || '')
    return { name, label: title ? `${name} (${title})` : name }
  })
)

/**
 * Resolves the localized language label.
 *
 * @param {Record<string, any>} lang Language descriptor
 * @returns {string} Localized language label
 */
const getLangLabel = (lang) => resolveMenuLangLabel(lang, currentLang.value || 'tr')

/**
 * Switches the form between root header and sub-link level.
 *
 * @param {0|1} level Target `is_header` flag
 * @returns {void}
 */
const setItemLevel = (level) => {
  props.activeForm.is_header = level
  if (level === 1) {
    props.activeForm.parent_id = 0
  }
}

/**
 * Emits updated controller selection and triggers route suggestion refresh.
 *
 * @param {string|null} val Selected controller basename
 * @returns {void}
 */
const onControllerModelChange = (val) => {
  emit('update:selectedController', val)
  emit('controller-change')
}

/**
 * Emits updated route selection and triggers route metadata population.
 *
 * @param {string|null} val Selected route path
 * @returns {void}
 */
const onRouteModelChange = (val) => {
  emit('update:selectedRoute', val)
  emit('route-select')
}

/**
 * Updates header behavior mode and clears linked route fields when switching to collapsible group mode.
 *
 * @param {'group'|'direct'} key Selected header structure mode
 * @returns {void}
 */
const selectHeaderBehavior = (key) => {
  props.activeForm.header_type = key
  if (key === 'group') {
    props.activeForm.route_path = ''
    emit('update:selectedController', null)
    emit('update:selectedRoute', null)
  }
}
</script>

<template>
  <div id="menu-editor-card" class="card p-0 flex flex-col lg:h-full lg:min-h-0 overflow-hidden">
    <div class="card-header">
      <h3 class="text-base font-bold text-ld flex items-center gap-2">
        <i class="pi pi-file-edit text-primary"></i>
        <span>{{ editorCardTitle }}</span>
      </h3>
      <div class="flex items-center gap-2">
        <span v-if="isDirty" class="badge-warning">{{ t('MenuMng.editing_badge') }}</span>
        <button
          v-if="activeForm.id"
          type="button"
          @click="emit('reset')"
          class="text-xs font-semibold text-muted hover:text-ld underline cursor-pointer"
        >
          {{ t('App.reset') }}
        </button>
      </div>
    </div>

    <form @submit.prevent="emit('submit')" class="flex-1 flex flex-col min-h-0 overflow-hidden">
      <div id="menu-editor-scroll" class="flex-1 overflow-y-auto min-h-0 max-h-[70vh] lg:max-h-none p-5 space-y-4 custom-scrollbar">
        <!-- Item Level Selector -->
        <div class="surface-box flex items-center justify-between p-3">
          <div>
            <span class="block text-xs font-semibold text-ld">{{ t('MenuMng.item_level_label') }}</span>
            <span class="block text-xs text-muted">{{ t('MenuMng.item_level_desc') }}</span>
          </div>
          <div class="flex items-center gap-2">
            <button
              type="button"
              :aria-pressed="Number(activeForm.is_header) === 1"
              @click="setItemLevel(1)"
              :class="[
                'px-3 py-1.5 rounded-md text-xs transition-colors cursor-pointer',
                Number(activeForm.is_header) === 1 ? 'bg-primary text-white font-bold' : 'bg-lightgray dark:bg-darkgray text-ld'
              ]"
            >
              {{ t('MenuMng.level_main_header') }}
            </button>
            <button
              type="button"
              :aria-pressed="Number(activeForm.is_header) === 0"
              @click="setItemLevel(0)"
              :class="[
                'px-3 py-1.5 rounded-md text-xs transition-colors cursor-pointer',
                Number(activeForm.is_header) === 0 ? 'bg-primary text-white font-bold' : 'bg-lightgray dark:bg-darkgray text-ld'
              ]"
            >
              {{ t('MenuMng.level_sub_link') }}
            </button>
          </div>
        </div>

        <!-- Header Structure / Behavior -->
        <div v-if="Number(activeForm.is_header) === 1" class="space-y-1.5">
          <label class="block text-xs font-semibold text-ld">{{ t('MenuMng.header_behavior_label') }}</label>
          <div class="grid grid-cols-2 gap-2">
            <button
              v-for="hb in headerBehaviorOpts"
              :key="hb.key"
              type="button"
              :aria-pressed="activeForm.header_type === hb.key"
              @click="selectHeaderBehavior(hb.key)"
              :class="[
                'p-2.5 rounded-md text-left transition-all cursor-pointer space-y-0.5',
                activeForm.header_type === hb.key
                  ? 'bg-primary text-white font-bold shadow-xs'
                  : 'bg-white dark:bg-dark text-ld border border-ld'
              ]"
            >
              <div class="flex items-center gap-1.5 text-xs">
                <i :class="[hb.icon, 'text-xs']"></i>
                <span>{{ hb.label }}</span>
              </div>
              <span class="block text-xs opacity-80 leading-tight">{{ hb.short }}</span>
            </button>
          </div>
        </div>

        <!-- Parent Header Selector -->
        <div v-if="Number(activeForm.is_header) === 0" class="flex flex-col gap-1.5">
          <div class="flex items-center justify-between">
            <label class="form-label mb-0">{{ t('MenuMng.field_parent') }}</label>
            <span class="text-xs text-muted">{{ t('MenuMng.optional_badge') }}</span>
          </div>
          <select
            v-model.number="activeForm.parent_id"
            @change="emit('parent-change')"
            :aria-label="t('MenuMng.field_parent')"
            class="form-select text-sm"
          >
            <option v-for="opt in parentHeaderOptions" :key="opt.id" :value="opt.id">{{ opt.title }}</option>
          </select>
          <span class="form-help">{{ t('MenuMng.parent_none_hint') }}</span>
        </div>

        <!-- Menu Title Input + Multi-Language Matrix Toggle -->
        <div class="flex flex-col gap-2">
          <div class="flex items-center justify-between">
            <label class="form-label mb-0">{{ t('MenuMng.val_title') }} *</label>
            <a
              href="/menulangmng"
              @click.prevent="navigateTo('/menulangmng')"
              class="text-xs font-semibold text-primary hover:underline inline-flex items-center gap-1"
            >
              <i class="pi pi-globe text-xs"></i>
              <span>{{ t('MenuMng.menu_lang_mng_btn') }}</span>
            </a>
          </div>
          <div class="flex items-stretch gap-2">
            <input
              type="text"
              v-model="activeForm.title"
              @input="emit('primary-title-input')"
              :placeholder="t('MenuMng.title_placeholder')"
              maxlength="255"
              required
              class="form-control flex-1 text-sm"
            />
            <button
              type="button"
              @click="showTitleLangs = !showTitleLangs"
              :title="t('MenuMng.lang_toggle_tooltip')"
              :aria-label="t('MenuMng.lang_toggle_tooltip')"
              :aria-expanded="showTitleLangs"
              :class="[
                'inline-flex items-center justify-center gap-1.5 px-3 rounded-md border text-xs font-bold transition-all cursor-pointer shrink-0',
                showTitleLangs
                  ? 'bg-primary text-white border-primary'
                  : 'bg-lightgray dark:bg-darkgray text-ld border-ld hover:border-primary/40'
              ]"
            >
              <i class="pi pi-globe text-sm"></i>
              <span>{{ filledLangCount }}/{{ languages.length }}</span>
              <i :class="['pi pi-chevron-down text-xs transition-transform duration-200', { 'rotate-180': showTitleLangs }]"></i>
            </button>
          </div>
          <div v-if="showTitleLangs" class="p-3 rounded-md border border-primary/20 bg-lightprimary/60 space-y-2">
            <span class="text-xs font-bold text-primary flex items-center gap-1.5">
              <i class="pi pi-language text-xs"></i>
              <span>{{ t('MenuMng.lang_toggle_btn') }}</span>
            </span>
            <div v-for="lang in languages" :key="lang.code" class="flex items-center gap-2">
              <span class="w-12 px-2 py-1 rounded-md bg-white dark:bg-dark border border-ld text-xs font-mono font-bold text-center uppercase text-ld shrink-0">
                {{ lang.code }}
              </span>
              <input
                type="text"
                v-model="activeForm.title_lang[lang.code]"
                @input="emit('lang-title-input', lang.code)"
                :placeholder="`${getLangLabel(lang)} (${lang.code.toUpperCase()})...`"
                maxlength="255"
                class="form-control w-full text-xs"
              />
            </div>
            <p class="form-help leading-snug">{{ t('MenuMng.lang_inputs_hint') }}</p>
          </div>
        </div>

        <!-- Controller & Route Picker -->
        <div v-if="!activeForm.is_header || activeForm.header_type === 'direct'" class="surface-box space-y-3 p-3.5">
          <div class="flex flex-col gap-1">
            <div class="flex items-center justify-between">
              <label class="text-xs font-bold text-primary flex items-center gap-1.5">
                <i class="pi pi-cog text-xs"></i>
                <span>{{ t('MenuMng.select_controller_step') }}</span>
              </label>
              <span class="text-xs text-successemphasis dark:text-success font-medium flex items-center gap-1">
                <span class="w-1.5 h-1.5 rounded-full bg-success inline-block"></span>
                <span>{{ t('MenuMng.used_in_menu_legend') }}</span>
              </span>
            </div>
            <select
              :value="selectedController || ''"
              @change="onControllerModelChange($event.target.value || null)"
              :aria-label="t('MenuMng.select_controller_step')"
              class="form-select text-sm font-mono"
            >
              <option value="">{{ t('MenuMng.select_controller_placeholder') }}</option>
              <option v-for="ctrl in controllerNames" :key="ctrl.value" :value="ctrl.value">
                {{ ctrl.label }}{{ ctrl.isUsed ? ` (${t('MenuMng.in_menu_badge')})` : '' }}
              </option>
            </select>
          </div>

          <div v-if="selectedController && availableRoutes.length > 0" class="flex flex-col gap-1 pt-1">
            <label class="text-xs font-bold text-primary flex items-center gap-1.5">
              <i class="pi pi-link text-xs"></i>
              <span>{{ t('MenuMng.select_route_step') }}</span>
            </label>
            <select
              :value="selectedRoute || ''"
              @change="onRouteModelChange($event.target.value || null)"
              :aria-label="t('MenuMng.select_route_step')"
              class="form-select text-sm font-mono"
            >
              <option value="">{{ t('MenuMng.select_route_placeholder') }}</option>
              <option v-for="rt in availableRoutes" :key="rt.path" :value="rt.path">
                {{ rt.label }}{{ rt.isUsed ? ` (${t('MenuMng.in_menu_badge')})` : '' }}
              </option>
            </select>
          </div>
        </div>

        <!-- Route Path Input -->
        <div v-if="!activeForm.is_header || activeForm.header_type === 'direct'" class="flex flex-col gap-1.5">
          <label class="form-label mb-0">{{ t('MenuMng.field_route') }} *</label>
          <input
            type="text"
            v-model="activeForm.route_path"
            :placeholder="t('MenuMng.route_placeholder')"
            maxlength="255"
            required
            class="form-control w-full text-sm font-mono"
          />
          <span class="form-help">{{ t('MenuMng.route_helper_hint') }}</span>
        </div>

        <!-- Icon Picker Trigger -->
        <div class="flex flex-col gap-1.5">
          <label class="form-label mb-0">{{ t('MenuMng.field_icon') }}</label>
          <div class="surface-box flex items-center gap-3 p-2.5">
            <div class="w-10 h-10 rounded-md bg-white dark:bg-dark border border-ld flex items-center justify-center text-primary shrink-0 shadow-xs">
              <i :class="mapToPrimeIcon(activeForm.icon)" class="text-xl"></i>
            </div>
            <div class="min-w-0 flex-1">
              <div class="text-xs font-mono font-bold text-ld truncate">{{ activeForm.icon || t('MenuMng.no_icon_selected') }}</div>
              <div class="text-xs text-muted">{{ t('MenuMng.icon_picker_hint') }}</div>
            </div>
            <button
              type="button"
              @click="emit('open-icon-modal')"
              class="btn-outline-sm shrink-0"
            >
              <i class="pi pi-th-large text-xs text-primary"></i>
              <span>{{ t('MenuMng.icon_library_btn') }}</span>
            </button>
          </div>
        </div>

        <!-- Menu Color Selector & Live Sidebar Preview -->
        <div class="flex flex-col gap-2.5">
          <div class="flex items-center justify-between">
            <label class="form-label mb-0">{{ t('MenuMng.field_icon_color') }}</label>
            <span :class="activeForm.icon_color ? 'badge-primary' : 'badge-neutral'">
              {{ activeForm.icon_color ? t('MenuMng.color_custom_badge') : t('MenuMng.color_default_badge') }}
            </span>
          </div>

          <div class="flex flex-wrap gap-2">
            <button
              type="button"
              :aria-pressed="!activeForm.icon_color"
              @click="activeForm.icon_color = ''"
              :class="!activeForm.icon_color ? 'theme-swatch-btn theme-swatch-btn-active' : 'theme-swatch-btn'"
            >
              <span :class="['w-3 h-3 rounded-full shrink-0 ring-1 ring-black/10', getColorDotClass(defaultColorKey)]"></span>
              <span>{{ isSubMenuForm ? t('MenuMng.color_auto_parent') : t('MenuMng.color_auto_module') }}</span>
            </button>
            <button
              v-for="pal in MENU_COLOR_PALETTE"
              :key="pal.key"
              type="button"
              :aria-pressed="activeForm.icon_color === pal.key"
              @click="activeForm.icon_color = pal.key"
              :class="activeForm.icon_color === pal.key ? 'theme-swatch-btn theme-swatch-btn-active' : 'theme-swatch-btn'"
            >
              <span :class="['w-3 h-3 rounded-full shrink-0', pal.dotCls]"></span>
              <span>{{ t(pal.labelKey) }}</span>
            </button>
          </div>

          <div class="surface-box p-3 space-y-2.5">
            <div class="flex items-center justify-between text-xs font-semibold text-muted">
              <span class="flex items-center gap-1.5">
                <i class="pi pi-eye text-xs text-primary"></i>
                <span>{{ t('MenuMng.color_preview_title') }}</span>
              </span>
            </div>

            <div v-if="!isSubMenuForm" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
              <div class="space-y-1">
                <span class="block text-xs text-muted">{{ t('MenuMng.preview_main_unselected') }}</span>
                <div :class="['w-full flex items-center gap-2.5 px-3 py-2 rounded-md text-xs', getPreviewMainBtnClasses(effectiveColorKey, false)]">
                  <i :class="[mapToPrimeIcon(activeForm.icon), getPreviewMainIconClasses(effectiveColorKey, false), 'text-sm shrink-0']"></i>
                  <span class="truncate">{{ activeForm.title || t('MenuMng.level_main_header') }}</span>
                </div>
              </div>
              <div class="space-y-1">
                <span class="block text-xs text-muted">{{ t('MenuMng.preview_main_selected') }}</span>
                <div :class="['w-full flex items-center gap-2.5 px-3 py-2 rounded-md text-xs', getPreviewMainBtnClasses(effectiveColorKey, true)]">
                  <i :class="[mapToPrimeIcon(activeForm.icon), getPreviewMainIconClasses(effectiveColorKey, true), 'text-sm shrink-0']"></i>
                  <span class="truncate">{{ activeForm.title || t('MenuMng.level_main_header') }}</span>
                </div>
              </div>
            </div>

            <div v-else class="space-y-2">
              <div class="space-y-1">
                <span class="block text-xs text-muted">{{ t('MenuMng.preview_parent_header') }}</span>
                <div :class="['w-full flex items-center justify-between px-3 py-2 rounded-md text-xs', getPreviewMainBtnClasses(parentMeta.color, false)]">
                  <div class="flex items-center gap-2.5 min-w-0">
                    <i :class="[mapToPrimeIcon(parentMeta.icon), getPreviewMainIconClasses(parentMeta.color, false), 'text-sm shrink-0']"></i>
                    <span class="truncate font-semibold">{{ parentMeta.title }}</span>
                  </div>
                  <i class="pi pi-chevron-down text-xs text-muted shrink-0"></i>
                </div>
              </div>
              <div class="ml-3 pl-3 border-l border-ld grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div class="space-y-1">
                  <span class="block text-xs text-muted">{{ t('MenuMng.preview_sub_unselected') }}</span>
                  <div :class="['flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs', getPreviewSubLinkClasses(effectiveColorKey, false)]">
                    <i :class="[mapToPrimeIcon(activeForm.icon, 'pi pi-circle'), getPreviewSubIconClasses(effectiveColorKey, false), 'text-xs shrink-0']"></i>
                    <span class="truncate">{{ activeForm.title || t('MenuMng.level_sub_link') }}</span>
                  </div>
                </div>
                <div class="space-y-1">
                  <span class="block text-xs text-muted">{{ t('MenuMng.preview_sub_selected') }}</span>
                  <div :class="['flex items-center gap-2 px-2.5 py-1.5 rounded-md text-xs', getPreviewSubLinkClasses(effectiveColorKey, true)]">
                    <i :class="[mapToPrimeIcon(activeForm.icon, 'pi pi-circle'), getPreviewSubIconClasses(effectiveColorKey, true), 'text-xs shrink-0']"></i>
                    <span class="truncate">{{ activeForm.title || t('MenuMng.level_sub_link') }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Shield Permission Selection -->
        <div class="flex flex-col gap-1.5">
          <label class="form-label mb-0">{{ t('MenuMng.field_permission') }}</label>
          <select
            :value="activeForm.permission_name || ''"
            @change="activeForm.permission_name = $event.target.value || null"
            :aria-label="t('MenuMng.field_permission')"
            class="form-select text-sm font-mono"
          >
            <option value="">{{ t('MenuMng.permission_public_option') }}</option>
            <option v-for="perm in formattedPermissions" :key="perm.name" :value="perm.name">{{ perm.label }}</option>
          </select>
          <span class="form-help">{{ t('MenuMng.permission_public_hint') }}</span>
        </div>

        <!-- Sort Order & Active Status Row -->
        <div class="grid grid-cols-2 gap-3 pt-2">
          <div class="flex flex-col gap-1.5">
            <label class="form-label mb-0">{{ t('MenuMng.field_sort_order') }}</label>
            <select
              v-model.number="activeForm.sort_order"
              :aria-label="t('MenuMng.field_sort_order')"
              class="form-select text-sm font-mono"
            >
              <option v-for="opt in sortOrderOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
            </select>
          </div>
          <div class="flex flex-col gap-1.5 justify-end">
            <label class="surface-box flex items-center gap-2.5 p-2.5 cursor-pointer">
              <input
                type="checkbox"
                v-model="activeForm.is_active"
                :true-value="1"
                :false-value="0"
                class="form-check-input cursor-pointer"
              />
              <span class="text-xs font-semibold text-ld">{{ t('MenuMng.field_active') }}</span>
            </label>
          </div>
        </div>
      </div>

      <div class="px-5 py-3.5 border-t border-ld bg-lightgray/50 dark:bg-darkgray/30 flex items-center justify-between gap-2 shrink-0">
        <button type="button" @click="emit('reset')" class="btn-outline-sm">
          <i class="pi pi-refresh text-xs"></i>
          <span>{{ t('App.reset') }}</span>
        </button>
        <button type="submit" :disabled="saving" class="btn-sm">
          <i class="pi text-xs" :class="saving ? 'pi-spin pi-spinner' : 'pi-check'"></i>
          <span>{{ saving ? t('MenuMng.btn_saving') : t('MenuMng.btn_save') }}</span>
        </button>
      </div>
    </form>
  </div>
</template>
