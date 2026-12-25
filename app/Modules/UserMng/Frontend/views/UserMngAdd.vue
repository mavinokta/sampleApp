<script setup>
/**
 * UserMngAdd.vue (Standalone User Management Creation Form View)
 *
 * Dual-Engine Parity -> `Modules\UserMng\Views\usermng\add\index.php`.
 */
import { ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import SudoConfirmModal from '@/components/common/SudoConfirmModal.vue'
import { useI18n } from '@/composables/useI18n'
import { useToast } from '@/composables/useToast'
import { navigateTo } from '@/composables/usePageRouter'
import usermngHttp from '../utils/usermngHttp'
import { USERMNG_API, usermngMemoryCache, generateStrongPassword } from '../utils/usermngApi'

const { t } = useI18n()
const { addToast } = useToast()

const successMsg = ref((typeof window !== 'undefined' && window.vueFlash?.success) || '')
const errorMsg = ref((typeof window !== 'undefined' && window.vueFlash?.error) || '')
const submitting = ref(false)
const showPassword = ref(false)
const passwordCopied = ref(false)
const sudoModalOpen = ref(false)
const sudoModalError = ref('')

const oldSource = (typeof window !== 'undefined' && window.vueOld) || {}
if (typeof window !== 'undefined' && window.vueOld) {
  window.vueOld = null
}
const groups = ref(
  typeof window !== 'undefined' && window.vueGroups && Object.keys(window.vueGroups).length > 0
    ? window.vueGroups
    : {
        user: { title: t('UserMng.groups.user.title') }
      }
)
const defaultGroupKey = Object.keys(groups.value)[0] || 'user'
const form = ref({
  first_name: oldSource.first_name || '',
  last_name: oldSource.last_name || '',
  username: oldSource.username || '',
  email: oldSource.email || '',
  group: oldSource.group && groups.value[oldSource.group] ? oldSource.group : defaultGroupKey,
  active: oldSource.active === '0' ? false : true,
  password: '',
  password_confirm: ''
})

/**
 * Generates a strong Shield-compliant password and fills both password inputs.
 *
 * @returns {void}
 */
const handleGeneratePassword = () => {
  const generated = generateStrongPassword(16)
  form.value.password = generated
  form.value.password_confirm = generated
  showPassword.value = true
  passwordCopied.value = false
}

/**
 * Copies the current password input to clipboard with temporary visual confirmation.
 *
 * @returns {void}
 */
const handleCopyPassword = () => {
  if (!form.value.password || typeof navigator === 'undefined' || !navigator.clipboard?.writeText) {
    return
  }
  navigator.clipboard.writeText(form.value.password).then(() => {
    passwordCopied.value = true
    setTimeout(() => {
      passwordCopied.value = false
    }, 2000)
  }).catch(() => {})
}

/**
 * Validates passwords and submits the new user form via CSRF-protected POST with Sudo Mode support.
 *
 * @param {string} [inlinePwd=''] Optional Sudo Mode confirmation password
 * @returns {Promise<void>}
 */
const handleSubmit = async (inlinePwd = '') => {
  errorMsg.value = ''
  successMsg.value = ''
  sudoModalError.value = ''

  if (form.value.password !== form.value.password_confirm) {
    errorMsg.value = t('UserMng.addmodul.password_confirm_matches')
    window.scrollTo({ top: 0, behavior: 'smooth' })
    return
  }

  submitting.value = true

  try {
    const formData = new FormData()
    formData.append('first_name', form.value.first_name)
    formData.append('last_name', form.value.last_name)
    formData.append('username', form.value.username)
    formData.append('email', form.value.email)
    formData.append('password', form.value.password)
    formData.append('password_confirm', form.value.password_confirm)
    formData.append('group', form.value.group || defaultGroupKey)
    formData.append('active', form.value.active ? '1' : '0')
    if (typeof inlinePwd === 'string' && inlinePwd) {
      formData.append('sudo_password', inlinePwd)
    }

    const res = await usermngHttp.post(USERMNG_API.addSave, formData)
    const data = res.data

    if (data && data.success) {
      sudoModalOpen.value = false
      usermngMemoryCache.users = null
      usermngMemoryCache.summary = null
      addToast({
        type: 'success',
        message: data.message || t('UserMng.form.success_text'),
        persist: true
      })
      navigateTo(USERMNG_API.listPage)
    } else {
      errorMsg.value = (data && data.message) || t('UserMng.addmodul.create_error')
      window.scrollTo({ top: 0, behavior: 'smooth' })
    }
  } catch (err) {
    const status = err?.response?.status
    const resp = err && err.response ? err.response.data : null
    if (status === 428 || resp?.sudoRequired) {
      sudoModalError.value = sudoModalOpen.value ? ((resp && resp.message) || t('App.sudo.required')) : ''
      sudoModalOpen.value = true
      return
    }
    errorMsg.value = (resp && resp.message) || t('UserMng.addmodul.create_error')
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="py-4 space-y-6 select-text">
    <!-- Messages -->
    <div v-if="successMsg" class="alert-success justify-between shadow-xs">
      <div class="flex items-center gap-3">
        <i class="pi pi-check-circle text-success"></i>
        <span class="text-xs font-semibold">{{ successMsg }}</span>
      </div>
      <button type="button" @click="successMsg = ''" class="text-muted hover:text-ld cursor-pointer" :aria-label="t('UserMng.camera.close')"><i class="pi pi-times text-xs"></i></button>
    </div>
    <div v-if="errorMsg" class="alert-error justify-between shadow-xs">
      <div class="flex items-center gap-3">
        <i class="pi pi-exclamation-triangle text-error"></i>
        <span class="text-xs font-semibold">{{ errorMsg }}</span>
      </div>
      <button type="button" @click="errorMsg = ''" class="text-muted hover:text-ld cursor-pointer" :aria-label="t('UserMng.camera.close')"><i class="pi pi-times text-xs"></i></button>
    </div>

    <!-- Page Header & Breadcrumb -->
    <PageBreadcrumb
      icon="pi pi-user-plus"
      :pageTitle="t('UserMng.new_user')"
      :items="[{ title: t('App.home'), url: '/dashboard' }, { title: t('UserMng.module_name'), url: '/usermng' }, { title: t('UserMng.new_user') }]"
    >
      <template #actions>
        <a href="/usermng" @click.prevent="navigateTo('/usermng')" class="btn-outline">
          <i class="pi pi-arrow-left text-xs"></i>
          <span>{{ t('App.action.back') }}</span>
        </a>
      </template>
    </PageBreadcrumb>

    <!-- Form Container Card -->
    <div class="card card-body">
      <form @submit.prevent="handleSubmit()" class="space-y-6">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
          <!-- Column 1: Account Info -->
          <div class="space-y-4">
            <h3 class="text-sm font-bold text-ld border-b border-ld pb-2 flex items-center gap-2">
              <i class="pi pi-user text-primary text-xs"></i>
              <span>{{ t('UserMng.basic_info_title') }}</span>
            </h3>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div class="space-y-1">
                <label class="form-label text-xs">{{ t('UserMng.name') }} <span class="text-error">*</span></label>
                <input type="text" name="first_name" v-model="form.first_name" minlength="2" maxlength="50" class="form-control" :placeholder="t('UserMng.name')" required />
              </div>
              <div class="space-y-1">
                <label class="form-label text-xs">{{ t('UserMng.lastName') }} <span class="text-error">*</span></label>
                <input type="text" name="last_name" v-model="form.last_name" minlength="2" maxlength="50" class="form-control" :placeholder="t('UserMng.lastName')" required />
              </div>
            </div>

            <div class="space-y-1">
              <label class="form-label text-xs">{{ t('UserMng.username') }} <span class="text-error">*</span></label>
              <input type="text" name="username" v-model="form.username" minlength="3" maxlength="30" pattern="[a-zA-Z0-9\.]+" class="form-control" :placeholder="t('UserMng.auth_page.username_placeholder')" required />
            </div>

            <div class="space-y-1">
              <label class="form-label text-xs">{{ t('UserMng.email') }} <span class="text-error">*</span></label>
              <input type="email" name="email" v-model="form.email" maxlength="254" class="form-control" :placeholder="t('UserMng.email')" required />
            </div>

            <div class="space-y-2">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs text-muted">{{ t('UserMng.min_8_chars_placeholder') }}</span>
                <div class="flex items-center gap-1.5">
                  <button type="button" @click="handleGeneratePassword" class="btn-outline-sm text-xs">
                    <i class="pi pi-key text-xs"></i>
                    <span>{{ t('UserMng.generate_password_btn') }}</span>
                  </button>
                  <button v-if="form.password" type="button" @click="handleCopyPassword" class="btn-outline-sm text-xs">
                    <i :class="passwordCopied ? 'pi pi-check text-success' : 'pi pi-copy'" class="text-xs"></i>
                    <span>{{ passwordCopied ? t('UserMng.password_copied') : t('UserMng.copy_password_btn') }}</span>
                  </button>
                </div>
              </div>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                  <label class="form-label text-xs">{{ t('UserMng.password') }} <span class="text-error">*</span></label>
                  <div class="relative">
                    <input :type="showPassword ? 'text' : 'password'" name="password" v-model="form.password" minlength="8" maxlength="72" class="form-control pr-9" placeholder="••••••••" required />
                    <button type="button" @click="showPassword = !showPassword" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld cursor-pointer p-1" :title="showPassword ? t('UserMng.hide_password') : t('UserMng.show_password')" :aria-label="showPassword ? t('UserMng.hide_password') : t('UserMng.show_password')">
                      <i :class="showPassword ? 'pi pi-eye-slash' : 'pi pi-eye'" class="text-xs"></i>
                    </button>
                  </div>
                </div>
                <div class="space-y-1">
                  <label class="form-label text-xs">{{ t('UserMng.password_confirm') }} <span class="text-error">*</span></label>
                  <div class="relative">
                    <input :type="showPassword ? 'text' : 'password'" name="password_confirm" v-model="form.password_confirm" minlength="8" maxlength="72" class="form-control pr-9" placeholder="••••••••" required />
                    <button type="button" @click="showPassword = !showPassword" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ld cursor-pointer p-1" :title="showPassword ? t('UserMng.hide_password') : t('UserMng.show_password')" :aria-label="showPassword ? t('UserMng.hide_password') : t('UserMng.show_password')">
                      <i :class="showPassword ? 'pi pi-eye-slash' : 'pi pi-eye'" class="text-xs"></i>
                    </button>
                  </div>
                </div>
              </div>
              <p v-if="form.password_confirm !== '' && form.password !== form.password_confirm" class="text-xs font-medium text-error">{{ t('UserMng.addmodul.password_confirm_matches') }}</p>
              <p class="text-xs text-muted leading-relaxed">{{ t('App.password_requirements') }}</p>
            </div>
          </div>

          <!-- Column 2: Account Settings & Group -->
          <div class="space-y-4">
            <h3 class="text-sm font-bold text-ld border-b border-ld pb-2 flex items-center gap-2">
              <i class="pi pi-shield text-primary text-xs"></i>
              <span>{{ t('UserMng.account_settings') }}</span>
            </h3>

            <div class="space-y-1">
              <label class="form-label text-xs">{{ t('UserMng.user_group') }}</label>
              <select name="group" v-model="form.group" class="form-select">
                <option v-for="(gInfo, gKey) in groups" :key="gKey" :value="gKey">
                  {{ gInfo.title || gKey }} ({{ gKey }})
                </option>
              </select>
              <p v-if="groups[form.group]?.description" class="text-xs text-muted leading-relaxed pt-0.5">{{ groups[form.group].description }}</p>
            </div>

            <!-- Rule 9: Interactive Clickable Active/Passive Switch Area -->
            <div @click="form.active = !form.active" class="flex items-center justify-between surface-box cursor-pointer hover:border-primary/40 transition-colors">
              <div>
                <span class="text-xs font-bold text-ld block">
                  {{ t('UserMng.user_account_active') }}
                </span>
                <span class="text-xs text-muted">
                  {{ form.active ? t('UserMng.user_can_login') : t('UserMng.user_account_passive') }}
                </span>
              </div>
              <button
                type="button"
                role="switch"
                :aria-checked="String(form.active)"
                :aria-label="t('UserMng.user_account_active')"
                :class="form.active ? 'bg-primary' : 'bg-bodytext/40 dark:bg-darkgray'"
                class="toggle-track"
              >
                <span
                  :class="form.active ? 'ml-5' : 'ml-0'"
                  class="toggle-thumb"
                ></span>
              </button>
            </div>
          </div>
        </div>

        <!-- Submit & Actions -->
        <div class="form-actions">
          <a href="/usermng" @click.prevent="navigateTo('/usermng')" class="btn-outline">{{ t('App.action.cancel') }}</a>
          <button type="submit" :disabled="submitting || (form.password_confirm !== '' && form.password !== form.password_confirm)" class="btn">
            <i :class="submitting ? 'pi pi-spin pi-spinner' : 'pi pi-user-plus'" class="text-xs"></i>
            <span>{{ t('UserMng.addmodul.create_user') }}</span>
          </button>
        </div>
      </form>
    </div>

    <SudoConfirmModal v-model:is-open="sudoModalOpen" :loading="submitting" :error="sudoModalError" input-id="vue-usermng-add-sudo-pwd" @confirm="handleSubmit" />
  </div>
</template>
