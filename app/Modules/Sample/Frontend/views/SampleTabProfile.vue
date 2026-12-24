<script setup>
/**
 * SampleTabProfile.vue (Vue 3 (MPA) Profile & UserMng AddTab Component)
 * Path: app/Modules/Sample/Frontend/views/SampleTabProfile.vue
 *
 * Manages the user's personal greeting signature (`signature`) and sample note (`note`)
 * inside `/profile` and `/usermng/edit/{id}`.
 */
import { reactive, ref, computed } from 'vue'
import { navigateTo } from '@/composables/usePageRouter'
import { useI18n } from '@/composables/useI18n'
import { SAMPLE_API } from '../utils/sampleApi'
import { sampleFetchJson } from '../utils/sampleHttp'

const { t } = useI18n()

const props = defineProps({
  tab: { type: Object, required: true },
  user: { type: Object, default: () => ({}) },
  profile: { type: Object, default: () => ({}) },
  scope: { type: String, default: 'profile' }
})

const emit = defineEmits(['saved', 'error'])

const initialValues = props.tab?.data?.values || props.tab?.values || {}
const sampleItem = computed(() => props.tab?.data?.sampleItem || null)
const canAccessSample = computed(() => Boolean(props.tab?.data?.canAccessSample ?? false))

const form = reactive({
  signature: initialValues.signature || 'Hello World!',
  note: initialValues.note || '',
  updated_at: initialValues.updated_at || ''
})

const saving = ref(false)

/**
 * Validates and submits the user's Sample profile tab fields via CSRF-safe AJAX POST.
 *
 * @returns {Promise<void>}
 */
const handleSubmit = async () => {
  if (saving.value) {
    return
  }
  saving.value = true
  try {
    const formData = new FormData()
    formData.append('signature', String(form.signature ?? '').trim())
    formData.append('note', form.note || '')
    formData.append('expected_updated_at', form.updated_at || '')

    const endpoint = SAMPLE_API.TAB_PROFILE(props.scope, props.user?.id || 0, props.tab.key)

    const { status, data } = await sampleFetchJson(endpoint, {
      method: 'POST',
      body: formData
    })

    if (data?.success) {
      if (data.values) {
        Object.assign(form, data.values)
      }
      emit('saved', {
        tabKey: props.tab.key,
        message: data.message || t('SampleAddTabs.profile_tab.saved_msg'),
        values: data.values || { ...form }
      })
    } else {
      if ((status === 409 || data?.conflict) && data?.values) {
        Object.assign(form, data.values)
      }
      emit('error', data?.message || t('SampleAddTabs.profile_tab.save_failed_err'))
    }
  } catch (err) {
    emit('error', t('SampleAddTabs.profile_tab.conn_error'))
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <form @submit.prevent="handleSubmit" class="space-y-6 select-text">
    <!-- Top Starter Template Banner -->
    <div class="rounded-md border border-warning/30 bg-lightwarning dark:bg-darkwarning p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
      <div class="flex items-start gap-4">
        <div class="w-12 h-12 rounded-md bg-warning text-white flex items-center justify-center shrink-0">
          <i class="pi pi-sparkles text-xl"></i>
        </div>
        <div class="space-y-1">
          <div class="flex items-center gap-2 flex-wrap">
            <h3 class="text-sm font-bold text-ld">{{ t('SampleAddTabs.profile_tab.banner_title') }}</h3>
            <span class="px-2 py-0.5 rounded-md text-xs font-mono font-bold bg-white/80 dark:bg-dark/60 text-warningemphasis dark:text-warning border border-warning/30">
              {{ form.signature || 'Hello World!' }}
            </span>
          </div>
          <p class="text-xs text-muted">
            {{ t('SampleAddTabs.profile_tab.banner_desc') }}
          </p>
          <div v-if="sampleItem" class="pt-1 text-xs text-ld flex items-center gap-2">
            <i class="pi pi-database text-warning text-xs"></i>
            <span>{{ t('SampleAddTabs.profile_tab.active_record_lbl') }} <strong>{{ sampleItem.name }}</strong></span>
          </div>
        </div>
      </div>

      <div v-if="canAccessSample" class="flex items-center gap-2 self-start lg:self-center shrink-0">
        <a
          :href="SAMPLE_API.PAGE"
          @click.prevent="navigateTo(SAMPLE_API.PAGE)"
          class="btn-outline text-xs gap-1.5"
        >
          <i class="pi pi-external-link text-xs"></i>
          <span>{{ t('SampleAddTabs.profile_tab.open_sample_btn') }}</span>
        </a>
      </div>
    </div>

    <!-- Form Card -->
    <div class="card p-6 space-y-5">
      <div class="pb-3 border-b border-ld">
        <h4 class="text-xs font-bold uppercase tracking-wider text-ld">{{ t('SampleAddTabs.profile_tab.card_title') }}</h4>
        <p class="text-xs text-muted mt-0.5">{{ t('SampleAddTabs.profile_tab.card_subtitle') }}</p>
      </div>

      <div class="grid grid-cols-1 gap-5">
        <div>
          <label class="form-label">{{ t('SampleAddTabs.profile_tab.signature_label') }}</label>
          <input
            v-model="form.signature"
            type="text"
            maxlength="191"
            required
            :placeholder="t('SampleAddTabs.profile_tab.signature_ph')"
            class="form-control"
          />
        </div>

        <div>
          <label class="form-label">{{ t('SampleAddTabs.profile_tab.note_label') }}</label>
          <textarea
            v-model="form.note"
            rows="3"
            maxlength="5000"
            :placeholder="t('SampleAddTabs.profile_tab.note_ph')"
            class="form-control"
          ></textarea>
        </div>
      </div>

      <div class="pt-3 border-t border-ld flex items-center justify-between">
        <div class="text-xs text-muted">
          <span v-if="form.updated_at">{{ t('SampleAddTabs.profile_tab.last_updated') }} <span class="font-mono">{{ form.updated_at }}</span></span>
        </div>
        <button
          type="submit"
          :disabled="saving"
          class="btn text-xs gap-2 cursor-pointer disabled:opacity-50"
        >
          <i :class="saving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i>
          <span>{{ saving ? t('SampleAddTabs.profile_tab.saving_btn') : t('SampleAddTabs.profile_tab.save_btn') }}</span>
        </button>
      </div>
    </div>
  </form>
</template>
