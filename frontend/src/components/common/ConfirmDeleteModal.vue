<script setup>
/**
 * ConfirmDeleteModal.vue — Global Delete Confirmation Dialog
 *
 * Dual-Engine Parity -> `Modules\ThemeMng\Views\layout\global_delete_modal.php`.
 */
import { ref, watch, onMounted, onUnmounted } from 'vue'
import { useI18n } from '@/composables/useI18n'

const { t } = useI18n()

const props = defineProps({
  isOpen: {
    type: Boolean,
    default: false
  },
  title: {
    type: String,
    default: ''
  },
  message: {
    type: String,
    default: ''
  },
  description: {
    type: String,
    default: ''
  },
  itemTitle: {
    type: String,
    default: ''
  },
  confirmText: {
    type: String,
    default: ''
  },
  confirmLabel: {
    type: String,
    default: ''
  },
  cancelText: {
    type: String,
    default: ''
  },
  cancelLabel: {
    type: String,
    default: ''
  }
})

const emit = defineEmits(['update:isOpen', 'confirm', 'cancel', 'close'])
const submitting = ref(false)

watch(
  () => props.isOpen,
  (open) => {
    if (open) {
      submitting.value = false
    }
  }
)

/**
 * Closes the delete confirmation dialog and emits close/cancel events.
 *
 * @returns {void}
 */
const closeModal = () => {
  if (submitting.value) {
    return
  }
  emit('update:isOpen', false)
  emit('close')
  emit('cancel')
}

/**
 * Confirms deletion once (guarded against double-clicks), closes the dialog, and emits confirm.
 *
 * @returns {void}
 */
const onConfirm = () => {
  if (submitting.value) {
    return
  }
  submitting.value = true
  emit('update:isOpen', false)
  emit('confirm')
}

/**
 * Closes the modal when Escape is pressed while open.
 *
 * @param {KeyboardEvent} event DOM keyboard event
 * @returns {void}
 */
const handleEscapeKey = (event) => {
  if (props.isOpen && event.key === 'Escape') {
    closeModal()
  }
}

onMounted(() => {
  document.addEventListener('keydown', handleEscapeKey)
})

onUnmounted(() => {
  document.removeEventListener('keydown', handleEscapeKey)
})
</script>

<template>
  <Teleport to="body">
    <Transition
      enter-active-class="transition ease-out duration-200"
      enter-from-class="opacity-0 scale-95"
      enter-to-class="opacity-100 scale-100"
      leave-active-class="transition ease-in duration-150"
      leave-from-class="opacity-100 scale-100"
      leave-to-class="opacity-0 scale-95"
    >
      <div
        v-if="isOpen"
        class="modal-backdrop"
        @click.self="closeModal"
      >
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="vue-confirm-delete-title"
          aria-describedby="vue-confirm-delete-desc"
          class="modal-card max-w-md space-y-5 relative overflow-hidden transform transition-all"
          @click.stop
        >
          <!-- Top Danger Glow -->
          <div class="absolute -top-10 -left-10 w-32 h-32 bg-error/10 rounded-full blur-2xl pointer-events-none"></div>

          <div class="flex items-start gap-4">
            <div class="section-icon-box-error w-12 h-12 shrink-0">
              <i class="pi pi-exclamation-triangle text-xl"></i>
            </div>
            <div class="space-y-1">
              <h3 id="vue-confirm-delete-title" class="font-bold text-sm text-ld">
                {{ title || t('App.header.delete_title') }}
              </h3>
              <p id="vue-confirm-delete-desc" class="text-xs text-muted leading-relaxed">
                {{ description || message || t('App.header.delete_confirm') }}
              </p>
            </div>
          </div>

          <div v-if="itemTitle" class="p-3 rounded-md bg-lightgray dark:bg-darkgray/30 border border-ld font-mono text-xs font-semibold text-ld truncate">
            "{{ itemTitle }}"
          </div>

          <div class="pt-4 border-t border-ld flex flex-col-reverse sm:flex-row items-center justify-end gap-2.5">
            <button
              type="button"
              @click="closeModal"
              class="btn-outline w-full sm:w-auto"
            >
              {{ cancelLabel || cancelText || t('App.header.delete_cancel') }}
            </button>
            <button
              type="button"
              :disabled="submitting"
              @click="onConfirm"
              class="btn-error w-full sm:w-auto"
            >
              <i class="pi pi-trash text-xs"></i>
              <span>{{ confirmLabel || confirmText || t('App.header.delete_yes') }}</span>
            </button>
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>
