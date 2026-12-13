<script setup>
/**
 * SiteSettingsSetupGuideCard.vue — Reusable Collapsible Setup Guide Card (`smtp` | `google`).
 *
 * Dual-Engine Parity -> `setup_guides_smtp.php` & `setup_guides_google.php`.
 */
import { ref, computed } from 'vue'
import { useI18n } from '@/composables/useI18n'

const props = defineProps({
  mode: { type: String, required: true },
  status: { type: Object, default: () => ({}) }
})

const { t } = useI18n()
const guideOpen = ref(false)

const isGoogle = computed(() => props.mode === 'google')
const isReady = computed(() => (isGoogle.value ? Boolean(props.status?.googleConfigured) : Boolean(props.status?.smtpConfigured)))

const steps = computed(() => {
  const pfx = isGoogle.value ? 'google' : 'smtp'
  return [1, 2, 3, 4].map((num) => ({
    title: t(`Settings.guides.${pfx}_step${num}_title`),
    desc: t(`Settings.guides.${pfx}_step${num}_desc`)
  }))
})
</script>

<template>
  <div class="card card-body p-6 space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <div :class="isGoogle ? 'section-icon-box' : 'section-icon-box-info'">
          <i class="pi text-base" :class="isGoogle ? 'pi-google' : 'pi-envelope'"></i>
        </div>
        <div>
          <h3 class="text-sm font-bold text-ld">{{ t(`Settings.guides.${mode}_title`) }}</h3>
          <p class="text-xs text-muted mt-0.5">{{ t(`Settings.guides.${mode}_subtitle`) }}</p>
        </div>
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <span :class="isReady ? 'badge-success' : 'badge-warning'">
          <i class="pi text-xs" :class="isReady ? 'pi-check-circle' : 'pi-exclamation-triangle'"></i>
          <span>{{ isReady ? t(`Settings.guides.${mode}_ready`) : t(`Settings.guides.${mode}_missing`) }}</span>
        </span>
        <button type="button" @click="guideOpen = !guideOpen" class="btn-outline-sm">
          <i class="pi text-xs" :class="guideOpen ? 'pi-chevron-up' : 'pi-chevron-down'"></i>
          <span>{{ guideOpen ? t('Settings.guides.hide_guide') : t('Settings.guides.show_guide') }}</span>
        </button>
      </div>
    </div>

    <div v-if="guideOpen" class="pt-3 border-t border-ld space-y-4 text-xs">
      <div v-if="isGoogle" class="surface-box p-3.5 grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
          <span class="font-semibold text-ld block mb-1">{{ t('Settings.guides.google_origin_lbl') }}</span>
          <code class="text-primary font-mono break-all">{{ status?.originUrl || '' }}</code>
        </div>
        <div>
          <span class="font-semibold text-ld block mb-1">{{ t('Settings.guides.google_auth_cb_lbl') }}</span>
          <code class="text-primary font-mono break-all">{{ status?.googleAuthCallbackUrl || '' }}</code>
        </div>
        <div>
          <span class="font-semibold text-ld block mb-1">{{ t('Settings.guides.google_prof_cb_lbl') }}</span>
          <code class="text-primary font-mono break-all">{{ status?.googleProfileCallbackUrl || '' }}</code>
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div v-for="(item, idx) in steps" :key="idx" class="surface-box p-3.5 space-y-1.5">
          <div class="font-bold text-ld">{{ item.title }}</div>
          <p class="text-muted leading-relaxed">{{ item.desc }}</p>
        </div>
      </div>
    </div>
  </div>
</template>
