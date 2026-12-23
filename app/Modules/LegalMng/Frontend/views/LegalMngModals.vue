<script setup>
/**
 * LegalMngModals.vue — Legal Page Editor, Corporate Imprint, Sudo Verification & Delete Modals
 *
 * Extracted from `LegalMngList.vue` so each SFC remains concise and single-purpose.
 */
import { useI18n } from '@/composables/useI18n'
import ConfirmDeleteModal from '@/components/common/ConfirmDeleteModal.vue'

const { t } = useI18n()

defineProps({
  showModal: {
    type: Boolean,
    default: false
  },
  showImprintModal: {
    type: Boolean,
    default: false
  },
  sudoModalOpen: {
    type: Boolean,
    default: false
  },
  deleteModalOpen: {
    type: Boolean,
    default: false
  },
  saving: {
    type: Boolean,
    default: false
  },
  sudoSubmitting: {
    type: Boolean,
    default: false
  },
  form: {
    type: Object,
    required: true
  },
  imprintForm: {
    type: Object,
    required: true
  },
  sudoPassword: {
    type: String,
    default: ''
  },
  sudoError: {
    type: String,
    default: ''
  },
  itemToDelete: {
    type: Object,
    default: null
  }
})

const emit = defineEmits([
  'update:showModal',
  'update:showImprintModal',
  'update:sudoModalOpen',
  'update:deleteModalOpen',
  'update:sudoPassword',
  'save-page',
  'save-imprint',
  'confirm-sudo',
  'confirm-delete'
])
</script>

<template>
  <!-- Add / Edit Legal Page Modal -->
  <Teleport to="body">
    <div v-if="showModal" class="modal-backdrop" @click.self="emit('update:showModal', false)">
      <div role="dialog" aria-modal="true" class="modal-card max-w-3xl max-h-[90vh] overflow-y-auto">
        <div class="section-header">
          <h3 class="text-sm font-bold text-ld flex items-center gap-2">
            <i class="pi pi-shield text-primary"></i>
            <span>{{ form.id > 0 ? t('LegalMng.modal_edit_title') : t('LegalMng.modal_add_title') }}</span>
          </h3>
          <button type="button" @click="emit('update:showModal', false)" :aria-label="t('App.header.close')" class="text-muted hover:text-ld cursor-pointer">
            <i class="pi pi-times"></i>
          </button>
        </div>

        <div class="space-y-3.5">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="form-label text-xs">{{ t('LegalMng.field_slug') }} *</label>
              <input v-model="form.slug" type="text" maxlength="64" required placeholder="about, kvkk, terms, privacy" class="form-control text-xs font-mono" />
            </div>
            <div>
              <label class="form-label text-xs">{{ t('LegalMng.field_sort_order') }}</label>
              <input v-model.number="form.sort_order" type="number" min="1" max="999" class="form-control text-xs" />
            </div>
          </div>

          <div>
            <label class="form-label text-xs">{{ t('LegalMng.field_title_tr') }} *</label>
            <input v-model="form.title_tr" type="text" minlength="2" maxlength="255" required class="form-control text-xs" />
          </div>
          <div>
            <label class="form-label text-xs">{{ t('LegalMng.field_content_tr') }} *</label>
            <textarea v-model="form.content_tr" rows="5" minlength="10" required class="form-control text-xs"></textarea>
          </div>

          <div class="pt-2 border-t border-ld">
            <label class="form-label text-xs">{{ t('LegalMng.field_title_en') }}</label>
            <input v-model="form.title_en" type="text" maxlength="255" class="form-control text-xs" />
          </div>
          <div>
            <label class="form-label text-xs">{{ t('LegalMng.field_content_en') }}</label>
            <textarea v-model="form.content_en" rows="4" class="form-control text-xs"></textarea>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-ld">
            <label class="flex items-center gap-2 cursor-pointer">
              <input
                type="checkbox"
                :checked="Boolean(form.show_in_footer)"
                @change="form.show_in_footer = $event.target.checked ? 1 : 0"
                class="form-check-input"
              />
              <span class="text-xs font-semibold text-ld">{{ t('LegalMng.field_show_footer') }}</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
              <input
                type="checkbox"
                :checked="Boolean(form.show_in_register)"
                @change="form.show_in_register = $event.target.checked ? 1 : 0"
                class="form-check-input"
              />
              <span class="text-xs font-semibold text-ld">{{ t('LegalMng.field_show_register') }}</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
              <input
                type="checkbox"
                :checked="Boolean(form.is_active)"
                @change="form.is_active = $event.target.checked ? 1 : 0"
                class="form-check-input"
              />
              <span class="text-xs font-semibold text-ld">{{ t('LegalMng.field_active') }}</span>
            </label>
          </div>
        </div>

        <div class="form-actions">
          <button type="button" @click="emit('update:showModal', false)" class="btn-outline text-xs">{{ t('LegalMng.btn_cancel') }}</button>
          <button type="button" :disabled="saving" @click="emit('save-page')" class="btn text-xs">{{ t('LegalMng.btn_save') }}</button>
        </div>
      </div>
    </div>
  </Teleport>

  <!-- Corporate Imprint & Data Controller Modal -->
  <Teleport to="body">
    <div v-if="showImprintModal" class="modal-backdrop" @click.self="emit('update:showImprintModal', false)">
      <div role="dialog" aria-modal="true" class="modal-card max-w-2xl max-h-[90vh] overflow-y-auto">
        <div class="section-header">
          <div>
            <h3 class="text-sm font-bold text-ld flex items-center gap-2">
              <i class="pi pi-building text-primary"></i>
              <span>{{ t('LegalMng.imprint_modal_title') }}</span>
            </h3>
            <p class="text-xs text-muted mt-0.5">{{ t('LegalMng.imprint_modal_desc') }}</p>
          </div>
          <button type="button" @click="emit('update:showImprintModal', false)" :aria-label="t('App.header.close')" class="text-muted hover:text-ld cursor-pointer">
            <i class="pi pi-times"></i>
          </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
          <div class="sm:col-span-2">
            <label class="form-label text-xs">{{ t('LegalMng.field_company_name') }}</label>
            <input v-model="imprintForm.companyName" type="text" maxlength="255" class="form-control text-xs" />
          </div>
          <div class="sm:col-span-2">
            <label class="form-label text-xs">{{ t('LegalMng.field_company_address') }}</label>
            <input v-model="imprintForm.companyAddress" type="text" maxlength="255" class="form-control text-xs" />
          </div>
          <div>
            <label class="form-label text-xs">{{ t('LegalMng.field_company_email') }}</label>
            <input v-model="imprintForm.companyEmail" type="email" maxlength="190" class="form-control text-xs font-mono" />
          </div>
          <div>
            <label class="form-label text-xs">{{ t('LegalMng.field_company_phone') }}</label>
            <input v-model="imprintForm.companyPhone" type="text" maxlength="64" inputmode="tel" class="form-control text-xs font-mono" />
          </div>
          <div>
            <label class="form-label text-xs">{{ t('LegalMng.field_company_tax_no') }}</label>
            <input v-model="imprintForm.companyTaxNo" type="text" maxlength="120" class="form-control text-xs font-mono" />
          </div>
          <div>
            <label class="form-label text-xs">{{ t('LegalMng.field_company_kep') }}</label>
            <input v-model="imprintForm.companyKep" type="email" maxlength="190" class="form-control text-xs font-mono" />
          </div>
        </div>

        <div class="form-actions">
          <button type="button" @click="emit('update:showImprintModal', false)" class="btn-outline text-xs">{{ t('LegalMng.btn_cancel') }}</button>
          <button type="button" :disabled="saving" @click="emit('save-imprint')" class="btn text-xs">{{ t('LegalMng.btn_save') }}</button>
        </div>
      </div>
    </div>
  </Teleport>

  <!-- Sudo Mode Verification Modal -->
  <Teleport to="body">
    <div v-if="sudoModalOpen" class="modal-backdrop" @click.self="emit('update:sudoModalOpen', false)">
      <div role="dialog" aria-modal="true" class="modal-card max-w-md space-y-4">
        <div class="flex items-start gap-3">
          <div class="section-icon-box-warning w-10 h-10 shrink-0">
            <i class="pi pi-lock text-base"></i>
          </div>
          <div>
            <h3 class="text-sm font-bold text-ld">{{ t('LegalMng.sudo_title') }}</h3>
            <p class="text-xs text-muted mt-0.5">{{ t('LegalMng.sudo_desc') }}</p>
          </div>
        </div>

        <div v-if="sudoError" class="alert-error text-xs">
          <i class="pi pi-exclamation-triangle"></i>
          <span>{{ sudoError }}</span>
        </div>

        <div>
          <label class="form-label text-xs">{{ t('LegalMng.sudo_password_label') }}</label>
          <input
            :value="sudoPassword"
            @input="emit('update:sudoPassword', $event.target.value)"
            @keydown.enter.prevent="emit('confirm-sudo')"
            type="password"
            maxlength="72"
            autocomplete="current-password"
            :placeholder="t('LegalMng.sudo_password_placeholder')"
            class="form-control text-xs"
          />
        </div>

        <div class="form-actions">
          <button type="button" @click="emit('update:sudoModalOpen', false)" class="btn-outline text-xs">{{ t('LegalMng.btn_cancel') }}</button>
          <button type="button" :disabled="sudoSubmitting" @click="emit('confirm-sudo')" class="btn text-xs">
            <i class="pi pi-shield text-xs"></i>
            <span>{{ t('LegalMng.sudo_confirm_btn') }}</span>
          </button>
        </div>
      </div>
    </div>
  </Teleport>

  <ConfirmDeleteModal
    :isOpen="deleteModalOpen"
    @update:isOpen="emit('update:deleteModalOpen', $event)"
    :title="t('LegalMng.delete_confirm_title')"
    :description="t('LegalMng.delete_confirm_desc')"
    :itemTitle="itemToDelete ? (itemToDelete.title_tr || itemToDelete.slug) : ''"
    :cancelLabel="t('LegalMng.btn_cancel')"
    :confirmLabel="t('LegalMng.btn_delete')"
    @confirm="emit('confirm-delete')"
  />
</template>
