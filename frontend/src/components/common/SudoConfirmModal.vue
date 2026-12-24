<script setup>
/**
 * SudoConfirmModal.vue — Shared Sudo Mode Password Re-Confirmation Dialog
 *
 * Triggered when a protected server mutation responds with HTTP 428 (`SUDO_REQUIRED`).
 * Emits the entered password via `confirm` so the caller can replay the request with `sudo_password`.
 */
import { ref, watch, onMounted, onUnmounted } from 'vue'
import { useI18n } from '@/composables/useI18n'

const { t } = useI18n()

const props = defineProps({
  isOpen: {
    type: Boolean,
    default: false
  },
  loading: {
    type: Boolean,
    default: false
  },
  error: {
    type: String,
    default: ''
  },
  inputId: {
    type: String,
    default: 'vue-sudo-confirm-pwd'
  }
})

const emit = defineEmits(['update:isOpen', 'confirm', 'close'])

const password = ref('')
const localError = ref('')

watch(
  () => props.isOpen,
  (open) => {
    password.value = ''
    localError.value = ''
    if (!open) {
      return
    }
  }
)

/**
 * Closes the Sudo confirmation modal when no request is in flight.
 *
 * @returns {void}
 */
const closeModal = () => {
  if (props.loading) {
    return
  }
  password.value = ''
  localError.value = ''
  emit('update:isOpen', false)
  emit('close')
}

/**
 * Validates that a password was entered and emits `confirm` with the plaintext value.
 *
 * @returns {void}
 */
const handleSubmit = () => {
  if (props.loading) {
    return
  }
  if (!password.value.trim()) {
    localError.value = t('App.sudo.required')
    return
  }
  localError.value = ''
  emit('confirm', password.value)
}

/**
 * Closes the modal on Escape key press.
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
    <div
      v-if="isOpen"
      @click.self="closeModal"
      role="dialog"
      aria-modal="true"
      class="modal-backdrop"
    >
      <div class="modal-card max-w-md p-6 space-y-4">
        <div class="flex items-start justify-between gap-3">
          <div class="flex items-center gap-3">
            <div class="section-icon-box-warning"><i class="pi pi-lock text-base"></i></div>
            <div>
              <h3 class="text-base font-bold text-ld">{{ t('App.sudo.title') }}</h3>
              <p class="text-xs text-muted mt-0.5">{{ t('App.sudo.desc') }}</p>
            </div>
          </div>
          <button
            type="button"
            @click="closeModal"
            :aria-label="t('App.action.cancel')"
            class="text-muted hover:text-ld cursor-pointer"
          >
            <i class="pi pi-times text-base"></i>
          </button>
        </div>

        <form @submit.prevent="handleSubmit" class="space-y-4">
          <div>
            <label :for="inputId" class="form-label">{{ t('App.sudo.password_label') }}</label>
            <input
              :id="inputId"
              type="password"
              maxlength="72"
              v-model="password"
              autocomplete="current-password"
              class="form-control text-sm"
              required
            />
            <p v-if="localError || error" class="form-error mt-1">{{ localError || error }}</p>
          </div>

          <div class="form-actions">
            <button type="button" @click="closeModal" :disabled="loading" class="btn-outline">
              <span>{{ t('App.action.cancel') }}</span>
            </button>
            <button type="submit" :disabled="loading" class="btn">
              <i class="pi pi-check text-xs"></i>
              <span>{{ t('App.sudo.confirm_btn') }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </Teleport>
</template>
