<script setup>
/**
 * ToastStack.vue — Global Top-Right Floating Toast Container
 *
 * Mounted once inside `AdminLayout.vue` and fed by `@/composables/useToast`.
 * Individual module views call `showToast(...)` without duplicating toast markup.
 */
import { useToast, toastCardClass, toastIconBoxClass, toastIconName } from '@/composables/useToast'
import { useI18n } from '@/composables/useI18n'

const { toasts, removeToast } = useToast()
const { t } = useI18n()
</script>

<template>
  <div
    aria-live="polite"
    aria-atomic="false"
    class="fixed top-5 right-5 z-9999 flex flex-col gap-2 max-w-sm w-[calc(100vw-2.5rem)] sm:w-auto pointer-events-none"
  >
    <div
      v-for="toast in toasts"
      :key="toast.id"
      :role="toast.type === 'error' ? 'alert' : 'status'"
      :class="toastCardClass(toast.type)"
    >
      <div :class="toastIconBoxClass(toast.type)">
        <i :class="toastIconName(toast.type)"></i>
      </div>
      <div class="flex-1 min-w-0 pr-2">
        <div v-if="toast.title" class="text-xs font-semibold text-ld">{{ toast.title }}</div>
        <div v-if="toast.message" class="text-xs text-muted mt-0.5 leading-snug">{{ toast.message }}</div>
      </div>
      <button
        type="button"
        @click="removeToast(toast.id)"
        class="text-muted hover:text-ld transition-colors p-1 cursor-pointer"
        :aria-label="t('App.header.close')"
      >
        <i class="pi pi-times text-xs"></i>
      </button>
    </div>
  </div>
</template>
