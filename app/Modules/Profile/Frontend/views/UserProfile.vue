<script setup>
/**
 * UserProfile.vue (Standalone Profile Module Primary SPA View)
 *
 * Dual-Engine Parity -> `Modules\Profile\Views\profile\profile\index.php`.
 */
import { ref, computed, onMounted, onUnmounted, nextTick, defineAsyncComponent } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import ZeroBuildHtmlFallback from '@/components/common/ZeroBuildHtmlFallback.vue'
import { useI18n } from '@/composables/useI18n'
import { useToast } from '@/composables/useToast'
import { resolveBcp47Locale } from '@/utils/formatters'
import profileHttp, { isProfileCancel } from '../utils/profileHttp'
import {
  profileStateCache,
  syncProfileMemoryCache,
  applyProfilePhotoSaved,
  applyProfileModuleTabSaved,
  resolveProfileGenderLabel,
  resolveValidProfileTab,
  createProfileCameraController,
  createProfileActionsController
} from '../utils/profileApi'
import UserProfileSecurityPanel from './UserProfileSecurityPanel.vue'
import UserProfileModals from './UserProfileModals.vue'

const moduleProfileTabModules = import.meta.glob(['../../../../Modules/*/Frontend/views/*Tab*.vue'])
const moduleProfileTabMap = {}
for (const path in moduleProfileTabModules) {
  moduleProfileTabMap[path.split('/').pop().replace(/\.vue$/, '')] = defineAsyncComponent(moduleProfileTabModules[path])
}

const { t, currentLang } = useI18n()
const { showToast } = useToast()
const src = profileStateCache.data || (typeof window !== 'undefined' ? window.vueData : {}) || {}
const initialFlash = src.flash || null
if (typeof window !== 'undefined' && window.vueData) {
  window.vueData = null
}

const profile = ref({
  ...(src.profile || {}),
  country: src.profile?.country || 'TR',
  phone_country_code: String(src.profile?.phone_country_code ?? '').replace(/^\+/, '')
})
const expectedUpdatedAt = ref(src.profile?.updated_at || '')
const allCountries = ref(src.allCountries || [])
const cities = ref(src.cities || [])
const phoneCodes = ref(src.phoneCodes || [])
const citiesLoading = ref(false)
const genderOptions = ref(src.genderOptions || [])
const auditHistory = ref(src.auditHistory || [])
const loginHistory = ref(src.loginHistory || [])
const activeDevices = ref(src.activeDevices || [])
const rememberTokenCount = ref(Number(src.rememberTokenCount || 0))
const marketingConsent = ref(Boolean(src.marketingConsent))
const canAction = ref(Boolean(src.canAction))
const canViewDetails = ref(Boolean(src.canViewDetails))
const isSuperAdmin = ref(Boolean(src.isSuperAdmin))
const isMagicLogin = ref(Boolean(src.isMagicLogin))
const hasLocalPassword = ref(src.hasLocalPassword !== undefined ? Boolean(src.hasLocalPassword) : true)
const googleOAuthConfigured = ref(Boolean(src.googleOAuthConfigured))
const pendingVerifyToken = ref(
  src.pendingVerifyToken
  || (typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('verify_token') || '') : '')
)
const emailTokenConfirming = ref(false)
const deletePasswordInput = ref('')
const deleteIdentityInput = ref('')
const marketingSaving = ref(false)
const sessionsRevoking = ref(false)
const deviceRevokingId = ref('')
const accountDeleting = ref(false)
const isProfileDirty = ref(false)
const dirtyModuleTabKeys = ref(new Set())

const rawUser = src.user || {}
const userEmail = ref(src.userEmail || rawUser?.email || '')
const user = ref({ ...rawUser, email: src.userEmail || rawUser?.email || '' })
const userEmailDisplay = computed(() => user.value.email || userEmail.value || '')
const google = ref(src.google || { connected: false })
const moduleProfileTabs = ref((src.moduleProfileTabs || []).map((tab) => ({ ...tab, values: { ...(tab.values || {}) } })))

const initialUrlTab = typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('tab') || 'profile') : 'profile'
const activeTab = ref(resolveValidProfileTab(initialUrlTab, moduleProfileTabs.value))

/**
 * Switches active profile tab and updates `?tab=` query parameter without reloading.
 *
 * @param {string} tab Target tab key
 * @returns {void}
 */
const setActiveTab = (tab) => {
  const safeTab = resolveValidProfileTab(tab, moduleProfileTabs.value)
  activeTab.value = safeTab
  if (typeof window !== 'undefined' && window.history && typeof window.history.replaceState === 'function') {
    const url = new URL(window.location.href)
    url.searchParams.set('tab', safeTab)
    window.history.replaceState({}, '', url.toString())
  }
}

const isCameraModalOpen = ref(false)
const profileSaving = ref(false)
const passwordSaving = ref(false)
const googleDisconnecting = ref(false)
const moduleTabSaving = ref(false)
const passwordForm = ref({ currentPassword: '', newPassword: '', confirmPassword: '' })
const passwordVisible = ref({ currentPassword: false, newPassword: false, confirmPassword: false })
const togglePasswordVisibility = (key) => {
  passwordVisible.value[key] = !passwordVisible.value[key]
}
const passwordsMismatch = computed(() => Boolean(passwordForm.value.confirmPassword) && passwordForm.value.newPassword !== passwordForm.value.confirmPassword)
const passwordFields = computed(() => {
  const fields = [
    { key: 'newPassword', label: t('Profile.profile_page.new_password') },
    { key: 'confirmPassword', label: t('Profile.profile_page.new_password_confirm') }
  ]
  if (!isMagicLogin.value && hasLocalPassword.value) {
    fields.unshift({ key: 'currentPassword', label: t('Profile.profile_page.current_password') })
  }
  return fields
})
const cameraModes = computed(() => [
  { key: 'camera', icon: 'pi pi-video', label: t('Profile.camera_modal.tab_camera') },
  { key: 'upload', icon: 'pi pi-upload', label: t('Profile.camera_modal.tab_upload') }
])

const isEmailModalOpen = ref(false)
const emailStep = ref(1)
const newEmailInput = ref('')
const verificationCodeInput = ref('')
const emailError = ref('')
const emailSuccess = ref('')
const emailLoading = ref(false)
const sudoModalState = ref({ isOpen: false, password: '', submitting: false, error: '', onSubmit: null })
const confirmModalState = ref({ isOpen: false, title: '', description: '', onConfirm: null })

const avatarDisplayUrl = computed(() => profile.value.profileThumbUrl || profile.value.profileImageUrl || (profile.value.image ? `/uploads/profile/${profile.value.image}` : null))
const userInitials = computed(() => {
  const base = profile.value.first_name || user.value.username || user.value.email || 'P'
  return base.charAt(0).toLocaleUpperCase(resolveBcp47Locale(currentLang.value))
})
const displayName = computed(() => `${profile.value.first_name || ''} ${profile.value.last_name || ''}`.trim() || user.value.username || t('Profile.user_fallback'))
const getGenderLabel = (opt) => resolveProfileGenderLabel(opt, currentLang.value || 'tr')

const tabs = computed(() => {
  const baseTabs = [{ id: 'profile', name: t('Profile.profile_page.tab_profile'), icon: 'pi pi-user' }]
  moduleProfileTabs.value.forEach((mTab) => {
    baseTabs.push({ id: mTab.key, name: mTab.title, icon: mTab.icon || 'pi pi-box', badge: mTab.badge || '' })
  })
  baseTabs.push({ id: 'security', name: t('Profile.profile_page.tab_security'), icon: 'pi pi-lock' })
  return baseTabs
})
const activeModuleTab = computed(() => moduleProfileTabs.value.find((tab) => tab.key === activeTab.value) || null)
const resolveProfileTabComponent = (name) => (name ? (moduleProfileTabMap[name] || null) : null)

const showSuccess = (msg) => {
  if (msg) {
    showToast('success', '', msg)
  }
}
const showError = (msg) => {
  if (msg) {
    showToast('error', '', msg)
  }
}

const stateRefs = {
  profile, expectedUpdatedAt, user, userEmail, google, allCountries, cities, phoneCodes,
  genderOptions, moduleProfileTabs, auditHistory, loginHistory, activeDevices,
  rememberTokenCount, marketingConsent, canAction, canViewDetails, isSuperAdmin, isMagicLogin,
  hasLocalPassword, googleOAuthConfigured, pendingVerifyToken
}
const syncCache = () => syncProfileMemoryCache(stateRefs)
const onModuleTabSaved = (payload) => {
  applyProfileModuleTabSaved(stateRefs, payload)
  showSuccess(payload.message || t('Profile.profile_update_success'))
}
const onModuleTabError = (msg) => showError(msg || t('Profile.profile_update_error'))
const handlePhotoSaved = (data) => {
  if (applyProfilePhotoSaved(stateRefs, data)) {
    showSuccess(data.message || t('Profile.profile_page.photo_updated'))
  }
}

const markProfileDirty = () => {
  isProfileDirty.value = true
}
const markModuleTabDirty = (tabKey) => {
  if (tabKey) {
    dirtyModuleTabKeys.value.add(tabKey)
  }
}

const {
  revalidateProfileData, abortRevalidate, handleCountryChange, submitProfile, submitPassword,
  disconnectGoogle, openEmailModal, sendEmailVerification, confirmEmailCode, confirmEmailToken, submitModuleTab,
  submitSudoConfirmation, toggleMarketingConsent, revokeSingleDevice, revokeOtherSessions, deleteMyAccount
} = createProfileActionsController(
  {
    stateRefs, profile, expectedUpdatedAt, cities, citiesLoading, auditHistory, profileSaving,
    passwordSaving, passwordForm, googleDisconnecting, google, confirmModalState, sudoModalState, isEmailModalOpen,
    emailStep, newEmailInput, verificationCodeInput, emailError, emailSuccess, emailLoading, user,
    userEmail, moduleTabSaving, marketingSaving, marketingConsent, deviceRevokingId, activeDevices,
    rememberTokenCount, sessionsRevoking, canAction, canViewDetails, isSuperAdmin, isMagicLogin,
    hasLocalPassword, googleOAuthConfigured, pendingVerifyToken, emailTokenConfirming, accountDeleting,
    deletePasswordInput, deleteIdentityInput, isProfileDirty, dirtyModuleTabKeys
  },
  profileHttp, isProfileCancel, t, showSuccess, showError, syncCache
)

const cameraActiveMode = ref('camera')
const videoRef = ref(null)
const overlayCanvasRef = ref(null)
const fileInputRef = ref(null)
const isCameraActive = ref(false)
const isLoadingModel = ref(false)
const faceDetected = ref(false)
const faceCount = ref(0)
const capturedImage = ref(null)
const capturedBlob = ref(null)
const cameraErrorMsg = ref('')
const cameraSubmitting = ref(false)
const uploadedPreview = ref(null)
const selectedFile = ref(null)
const uploadedFaceDetected = ref(false)
const isCheckingFile = ref(false)

const {
  stopCamera, openCameraModal, closeCameraModal, takeSnapshot, retakeSnapshot,
  triggerFileSelect, handleFileSelected, switchCameraMode, uploadCameraOrFileImage
} = createProfileCameraController(
  {
    isCameraModalOpen, cameraActiveMode, videoRef, overlayCanvasRef, fileInputRef,
    isCameraActive, isLoadingModel, faceDetected, faceCount, capturedImage, capturedBlob,
    cameraErrorMsg, cameraSubmitting, uploadedPreview, selectedFile, uploadedFaceDetected, isCheckingFile
  },
  nextTick, profileHttp, t, handlePhotoSaved
)

const onPopState = () => {
  const urlTab = new URLSearchParams(window.location.search).get('tab') || 'profile'
  activeTab.value = resolveValidProfileTab(urlTab, moduleProfileTabs.value)
}

const onBeforeUnload = (event) => {
  if (isProfileDirty.value || dirtyModuleTabKeys.value.size > 0) {
    event.preventDefault()
    event.returnValue = ''
  }
}

const onKeydown = (event) => {
  if (event.key !== 'Escape') {
    return
  }
  if (confirmModalState.value.isOpen) {
    confirmModalState.value.isOpen = false
    return
  }
  if (sudoModalState.value.isOpen) {
    sudoModalState.value.isOpen = false
    return
  }
  if (isEmailModalOpen.value) {
    isEmailModalOpen.value = false
    return
  }
  if (isCameraModalOpen.value) {
    closeCameraModal()
  }
}

onMounted(() => {
  syncCache()
  revalidateProfileData()
  if (initialFlash?.success) {
    showSuccess(initialFlash.success)
  }
  if (initialFlash?.error) {
    showError(initialFlash.error)
  }
  window.addEventListener('popstate', onPopState)
  window.addEventListener('beforeunload', onBeforeUnload)
  window.addEventListener('keydown', onKeydown)
})

onUnmounted(() => {
  abortRevalidate()
  stopCamera()
  window.removeEventListener('popstate', onPopState)
  window.removeEventListener('beforeunload', onBeforeUnload)
  window.removeEventListener('keydown', onKeydown)
})
</script>

<template>
  <div class="py-4 space-y-6 select-text">
    <div v-if="pendingVerifyToken" class="alert-info flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-2.5 text-xs font-semibold"><i class="pi pi-envelope text-base shrink-0"></i><span>{{ t('Profile.profile_page.confirm_email_link_prompt') }}</span></div>
      <button v-if="canAction" type="button" @click="confirmEmailToken" :disabled="emailTokenConfirming" class="btn-sm shrink-0"><i :class="emailTokenConfirming ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('Profile.profile_page.confirm_email_link_btn') }}</span></button>
    </div>

    <PageBreadcrumb icon="pi pi-user" :pageTitle="t('Profile.profile_page.title')" :items="[{ title: t('App.home'), url: '/dashboard' }, { title: t('Profile.profile_page.breadcrumb') }]">
      <template #actions>
        <span v-if="!canAction" class="badge-warning"><i class="pi pi-eye text-xs"></i> {{ t('Profile.readonly_badge') }}</span>
      </template>
    </PageBreadcrumb>

    <!-- Header Avatar Card -->
    <div class="card card-body flex flex-col sm:flex-row items-center gap-6">
      <div @click="canAction && openCameraModal()" :class="[canAction ? 'cursor-pointer group' : '', 'relative w-24 h-24 rounded-full overflow-hidden border-4 border-ld bg-lightprimary flex items-center justify-center text-primary font-bold text-3xl shrink-0 shadow-xs']" :title="canAction ? t('Profile.profile_page.change_photo') : ''">
        <img v-if="avatarDisplayUrl" :src="avatarDisplayUrl" alt="Avatar" class="w-full h-full object-cover" />
        <span v-else>{{ userInitials }}</span>
        <div v-if="canAction" class="absolute inset-0 bg-dark/50 backdrop-blur-xs flex flex-col items-center justify-center text-white opacity-0 group-hover:opacity-100 transition-opacity"><i class="pi pi-camera text-xl mb-0.5"></i><span class="text-xs font-semibold">{{ t('Profile.profile_page.change') }}</span></div>
      </div>
      <div class="space-y-1 text-center sm:text-left grow">
        <div class="flex items-center gap-2.5 flex-wrap justify-center sm:justify-start">
          <h3 class="text-xl font-bold text-ld">{{ displayName }}</h3>
          <template v-for="mTab in moduleProfileTabs" :key="`badge-${mTab.key}`">
            <span v-if="mTab.headerBadge || (mTab.headerBadgeField && mTab.values && mTab.values[mTab.headerBadgeField])" class="badge-primary"><i :class="[mTab.icon || 'pi pi-tag', 'text-xs']"></i><span>{{ mTab.headerBadge || mTab.values[mTab.headerBadgeField] }}</span></span>
          </template>
        </div>
        <p v-if="userEmailDisplay" class="text-xs text-muted font-mono">{{ userEmailDisplay }}</p>
        <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2.5 pt-2">
          <span class="badge-success">{{ t('Profile.profile_page.logged_in') }}</span>
          <button v-if="canAction" type="button" @click="openCameraModal" class="btn-light-primary"><i class="pi pi-camera text-xs"></i><span>{{ t('Profile.profile_page.change_photo_cam') }}</span></button>
        </div>
      </div>
    </div>

    <!-- Tabs Navigation -->
    <nav class="tab-bar">
      <button v-for="tab in tabs" :key="tab.id" type="button" @click="setActiveTab(tab.id)" :class="[activeTab === tab.id ? 'tab-item-active' : '', 'tab-item whitespace-nowrap']"><i :class="tab.icon" class="text-xs"></i><span>{{ tab.name }}</span></button>
    </nav>

    <div v-if="!canAction" class="alert-info items-center text-xs font-semibold">
      <i class="pi pi-info-circle text-base shrink-0"></i>
      <span>{{ t('Profile.readonly_notice') }}</span>
    </div>

    <!-- Form Cards -->
    <div class="card card-body">
      <form v-if="activeTab === 'profile'" @submit.prevent="submitProfile" @input="markProfileDirty" class="space-y-6">
        <div class="surface-box flex items-center justify-between gap-3 flex-wrap p-4 rounded-md border border-ld">
          <div class="flex items-center gap-3.5">
            <div class="section-icon-box"><i class="pi pi-envelope text-lg"></i></div>
            <div><label class="block text-xs font-semibold text-muted">{{ t('Profile.profile_page.email_label') }}</label><span class="text-sm font-bold text-ld font-mono">{{ userEmailDisplay || '—' }}</span></div>
          </div>
          <button v-if="canAction" type="button" @click="openEmailModal" class="btn-outline text-xs font-bold shrink-0"><i class="pi pi-pencil text-xs text-primary"></i><span>{{ t('Profile.profile_page.change_email') }}</span></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
          <div class="space-y-1"><label class="form-label text-xs">{{ t('Profile.profile_page.first_name') }} <span class="text-error">*</span></label><input type="text" name="first_name" v-model="profile.first_name" minlength="2" maxlength="50" :disabled="!canAction" class="form-control disabled:opacity-60" required /></div>
          <div class="space-y-1"><label class="form-label text-xs">{{ t('Profile.profile_page.last_name') }} <span class="text-error">*</span></label><input type="text" name="last_name" v-model="profile.last_name" minlength="2" maxlength="50" :disabled="!canAction" class="form-control disabled:opacity-60" required /></div>
          <div class="space-y-1"><label class="form-label text-xs">{{ t('Profile.profile_page.gender') }}</label><select name="gender" v-model="profile.gender" :disabled="!canAction" class="form-select disabled:opacity-60"><option value="">{{ t('Profile.profile_page.select_gender') }}</option><option v-for="opt in genderOptions" :key="opt.code" :value="opt.code">{{ getGenderLabel(opt) }}</option></select></div>
          <div class="space-y-1"><label class="form-label text-xs">{{ t('Profile.nationality') }}</label><select name="nationality" v-model="profile.nationality" :disabled="!canAction" class="form-select disabled:opacity-60"><option value="">{{ t('Profile.profile_page.select_country') }}</option><option v-for="c in allCountries" :key="'nat-' + c.id" :value="c.id">{{ c.text || c.id }}</option></select></div>
          <div class="space-y-1"><label class="form-label text-xs">{{ t('Profile.profile_page.country') }}</label><select name="country" v-model="profile.country" :disabled="!canAction" @change="handleCountryChange" class="form-select disabled:opacity-60"><option value="">{{ t('Profile.profile_page.select_country') }}</option><option v-for="c in allCountries" :key="c.id" :value="c.id">{{ c.text || c.id }}</option></select></div>
          <div class="space-y-1"><label class="form-label text-xs">{{ t('Profile.profile_page.city') }}</label><select name="city" v-model="profile.city" :disabled="!canAction || citiesLoading" class="form-select disabled:opacity-60"><option value="">{{ t('Profile.profile_page.select_city') }}</option><option v-for="city in cities" :key="city.id" :value="city.id">{{ city.name }}</option></select></div>
          <div class="space-y-1">
            <label class="form-label text-xs">{{ t('Profile.profile_page.phone') }}</label>
            <div class="flex gap-2">
              <select name="phone_country_code" v-model="profile.phone_country_code" :disabled="!canAction" class="form-select w-32 shrink-0 disabled:opacity-60"><option value="">{{ t('Profile.phone_code_short') }}</option><option v-for="pc in phoneCodes" :key="'pc-' + (pc.iso2 || pc.phonecode)" :value="pc.phonecode">+{{ pc.phonecode }} {{ pc.name }}</option></select>
              <input type="text" name="phone" v-model="profile.phone" maxlength="20" :disabled="!canAction" placeholder="05XXXXXXXXX" class="form-control grow disabled:opacity-60" />
            </div>
          </div>
          <div class="space-y-1"><label class="form-label text-xs">{{ t('Profile.profile_page.age') }}</label><input type="number" name="age" v-model="profile.age" min="1" max="149" :disabled="!canAction" placeholder="25" class="form-control disabled:opacity-60" /></div>
        </div>
        <div v-if="canAction" class="flex justify-end pt-4 border-t border-ld"><button type="submit" :disabled="profileSaving" class="btn"><i :class="profileSaving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('Profile.profile_page.update_profile') }}</span></button></div>
      </form>

      <!-- Dynamic Module Profile Tab -->
      <fieldset v-else-if="activeModuleTab && resolveProfileTabComponent(activeModuleTab.vueComponent)" :disabled="!canAction" class="border-0 p-0 m-0 min-w-0">
        <component :is="resolveProfileTabComponent(activeModuleTab.vueComponent)" :key="activeModuleTab.key" :tab="activeModuleTab" :user="user" :profile="profile" :readonly="!canAction" scope="profile" @saved="onModuleTabSaved" @error="onModuleTabError" />
      </fieldset>
      <ZeroBuildHtmlFallback v-else-if="activeModuleTab && activeModuleTab.fallbackHtml" :viewName="activeModuleTab.view || activeModuleTab.vueComponent || activeModuleTab.key" :html="activeModuleTab.fallbackHtml" />

      <form v-else-if="activeModuleTab" @submit.prevent="submitModuleTab(activeModuleTab)" @input="markModuleTabDirty(activeModuleTab.key)" class="space-y-6">
        <div class="surface-box flex items-center justify-between gap-3 flex-wrap p-4 rounded-md border border-ld">
          <div class="flex items-center gap-3.5">
            <div class="section-icon-box"><i :class="activeModuleTab.icon || 'pi pi-box'" class="text-lg"></i></div>
            <div><div class="flex items-center gap-2"><h4 class="text-sm font-bold text-ld">{{ activeModuleTab.title }}</h4><span v-if="activeModuleTab.badge" class="badge-md text-xs">{{ activeModuleTab.badge }}</span></div><p v-if="activeModuleTab.subtitle" class="text-xs text-muted mt-0.5">{{ activeModuleTab.subtitle }}</p></div>
          </div>
          <span class="text-xs font-mono text-muted shrink-0">{{ activeModuleTab.moduleTitle }}</span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
          <div v-for="field in activeModuleTab.fields" :key="field.name" :class="['space-y-1', field.colSpan === 2 ? 'md:col-span-2' : '']">
            <label class="form-label text-xs flex items-center justify-between gap-2"><span>{{ field.label }}</span><span v-if="field.readonly" class="px-1.5 py-0.5 rounded text-xs font-semibold bg-lightgray dark:bg-dark text-muted">{{ t('Profile.readonly_badge') }}</span></label>
            <select v-if="field.type === 'select'" v-model="activeModuleTab.values[field.name]" :disabled="!canAction || field.readonly" class="form-select disabled:opacity-60"><option v-for="opt in (field.options || [])" :key="opt.value" :value="opt.value">{{ opt.label }}</option></select>
            <textarea v-else-if="field.type === 'textarea'" v-model="activeModuleTab.values[field.name]" rows="3" :placeholder="field.placeholder || ''" :readonly="!canAction || field.readonly" :class="['form-control', (!canAction || field.readonly) ? 'bg-lightgray dark:bg-dark text-muted cursor-not-allowed' : '']"></textarea>
            <input v-else type="text" v-model="activeModuleTab.values[field.name]" :placeholder="field.placeholder || ''" :readonly="!canAction || field.readonly" :class="['form-control', (!canAction || field.readonly) ? 'bg-lightgray dark:bg-dark text-muted cursor-not-allowed font-mono' : '']" />
          </div>
        </div>
        <div v-if="canAction" class="flex justify-end pt-4 border-t border-ld"><button type="submit" :disabled="moduleTabSaving" class="btn"><i :class="moduleTabSaving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ activeModuleTab.title }} — {{ t('Profile.save_tab_btn') }}</span></button></div>
      </form>

      <UserProfileSecurityPanel
        v-else-if="activeTab === 'security'"
        :canAction="canAction"
        :canViewDetails="canViewDetails"
        :isSuperAdmin="isSuperAdmin"
        :hasLocalPassword="hasLocalPassword"
        :googleOAuthConfigured="googleOAuthConfigured"
        :passwordFields="passwordFields"
        :passwordForm="passwordForm"
        :passwordVisible="passwordVisible"
        :passwordsMismatch="passwordsMismatch"
        :passwordSaving="passwordSaving"
        :google="google"
        :googleDisconnecting="googleDisconnecting"
        :marketingConsent="marketingConsent"
        :marketingSaving="marketingSaving"
        :deletePasswordInput="deletePasswordInput"
        @update:deletePasswordInput="deletePasswordInput = $event"
        :deleteIdentityInput="deleteIdentityInput"
        @update:deleteIdentityInput="deleteIdentityInput = $event"
        :accountDeleting="accountDeleting"
        :activeDevices="activeDevices"
        :rememberTokenCount="rememberTokenCount"
        :sessionsRevoking="sessionsRevoking"
        :deviceRevokingId="deviceRevokingId"
        :loginHistory="loginHistory"
        :auditHistory="auditHistory"
        @submit-password="submitPassword"
        @toggle-password-visibility="togglePasswordVisibility"
        @disconnect-google="disconnectGoogle"
        @toggle-marketing-consent="toggleMarketingConsent"
        @delete-account="deleteMyAccount"
        @revoke-other-sessions="revokeOtherSessions"
        @revoke-single-device="revokeSingleDevice"
      />
    </div>

    <UserProfileModals
      :isEmailModalOpen="isEmailModalOpen"
      :emailStep="emailStep"
      @update:emailStep="emailStep = $event"
      :newEmailInput="newEmailInput"
      @update:newEmailInput="newEmailInput = $event"
      :verificationCodeInput="verificationCodeInput"
      @update:verificationCodeInput="verificationCodeInput = $event"
      :emailError="emailError"
      :emailSuccess="emailSuccess"
      :emailLoading="emailLoading"
      :sudoModalState="sudoModalState"
      :isCameraModalOpen="isCameraModalOpen"
      :cameraModes="cameraModes"
      :cameraActiveMode="cameraActiveMode"
      :cameraErrorMsg="cameraErrorMsg"
      :isLoadingModel="isLoadingModel"
      :isCameraActive="isCameraActive"
      :faceDetected="faceDetected"
      :faceCount="faceCount"
      :capturedImage="capturedImage"
      :uploadedPreview="uploadedPreview"
      :uploadedFaceDetected="uploadedFaceDetected"
      :isCheckingFile="isCheckingFile"
      :cameraSubmitting="cameraSubmitting"
      :confirmModalState="confirmModalState"
      :bindVideoRef="(el) => (videoRef = el)"
      :bindOverlayCanvasRef="(el) => (overlayCanvasRef = el)"
      :bindFileInputRef="(el) => (fileInputRef = el)"
      @close-email-modal="isEmailModalOpen = false"
      @clear-email-error="emailError = ''"
      @send-email-verification="sendEmailVerification()"
      @confirm-email-code="confirmEmailCode"
      @submit-sudo="submitSudoConfirmation"
      @close-sudo="sudoModalState.isOpen = false"
      @close-camera-modal="closeCameraModal"
      @switch-camera-mode="switchCameraMode"
      @take-snapshot="takeSnapshot"
      @retake-snapshot="retakeSnapshot"
      @trigger-file-select="triggerFileSelect"
      @file-selected="handleFileSelected"
      @upload-image="uploadCameraOrFileImage"
      @close-confirm="confirmModalState.isOpen = false"
    />
  </div>
</template>
