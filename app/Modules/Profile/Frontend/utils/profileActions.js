/**
 * profileActions.js (Profile Module Account, Security, Email OTP & KVKK Action Controller)
 *
 * Extracted from `profileApi.js` to keep each file concise, readable, and strictly below size caps.
 */
import { resolveSafeSameOriginRedirect } from '@/utils/globalCsrf'
import { PROFILE_API, toProfileFormData, applyProfileApiData, buildProfileUpdateFormData } from './profileApi'

/**
 * Creates CRUD, security, email verification, consent and session actions controller for UserProfile.vue.
 *
 * @param {Record<string, any>}              refs        Reactive component refs
 * @param {import('axios').AxiosInstance}    profileHttp Configured Axios instance
 * @param {(err: unknown) => boolean}        isCancel    Cancel detector helper
 * @param {(key: string) => string}          t           i18n translator function
 * @param {(msg: string) => void}            showSuccess Success banner notifier
 * @param {(msg: string) => void}            showError   Error banner notifier
 * @param {() => void}                       syncCache   Memory cache synchronizer
 * @returns {Record<string, Function>} Profile action handlers
 */
export function createProfileActionsController(refs, profileHttp, isCancel, t, showSuccess, showError, syncCache) {
  let revalidateController = null

  const runAction = async (loadingRef, url, body, fallbackErr, onSuccess) => {
    if (refs.canAction && !refs.canAction.value) {
      return
    }
    if (loadingRef && loadingRef.value) {
      return
    }
    if (loadingRef) {
      loadingRef.value = true
    }
    try {
      const { data } = await profileHttp.post(url, body)
      if (data?.success) {
        if (Array.isArray(data.auditHistory)) {
          refs.auditHistory.value = data.auditHistory
        }
        syncCache()
        onSuccess(data)
      } else {
        showError(data?.message || fallbackErr)
      }
    } catch (err) {
      showError(err?.response?.data?.message || fallbackErr)
    } finally {
      if (loadingRef) {
        loadingRef.value = false
      }
    }
  }

  const revalidateProfileData = async () => {
    if (revalidateController) {
      revalidateController.abort()
    }
    revalidateController = new AbortController()
    try {
      const { data } = await profileHttp.get(PROFILE_API.data, { signal: revalidateController.signal })
      applyProfileApiData(refs.stateRefs, data, {
        isProfileDirty: Boolean(refs.isProfileDirty?.value),
        dirtyModuleTabKeys: refs.dirtyModuleTabKeys?.value
      })
    } catch (err) {
      if (!isCancel(err)) {
        // Keep SSR/cache state on transient network failure
      }
    }
  }

  const handleCountryChange = async () => {
    const code = refs.profile.value.country
    refs.profile.value.city = ''
    if (refs.isProfileDirty) {
      refs.isProfileDirty.value = true
    }
    if (!code) {
      refs.cities.value = []
      return
    }
    refs.citiesLoading.value = true
    try {
      const { data } = await profileHttp.get(PROFILE_API.states(code))
      refs.cities.value = data?.success && Array.isArray(data.states) ? data.states : []
    } catch {
      // Retain previous city list on failure
    } finally {
      refs.citiesLoading.value = false
    }
  }

  const submitProfile = async () => {
    if (refs.canAction && !refs.canAction.value) {
      return
    }
    if (refs.profileSaving.value) {
      return
    }
    refs.profileSaving.value = true
    try {
      const payload = buildProfileUpdateFormData(refs.profile.value, refs.expectedUpdatedAt.value)
      const { data } = await profileHttp.post(PROFILE_API.update, payload)
      if (data?.success) {
        if (data.profile) {
          refs.profile.value = {
            ...refs.profile.value,
            ...data.profile,
            country: data.profile.country || 'TR',
            phone_country_code: String(data.profile.phone_country_code ?? '').replace(/^\+/, '')
          }
          refs.expectedUpdatedAt.value = data.profile.updated_at || ''
        }
        if (refs.isProfileDirty) {
          refs.isProfileDirty.value = false
        }
        if (Array.isArray(data.auditHistory)) {
          refs.auditHistory.value = data.auditHistory
        }
        syncCache()
        showSuccess(data.message || t('Profile.profile_update_success'))
      } else {
        showError(data?.message || t('Profile.profile_update_error'))
      }
    } catch (err) {
      const resp = err?.response?.data
      if (err?.response?.status === 409 && resp?.profile) {
        refs.profile.value = { ...refs.profile.value, ...resp.profile }
        refs.expectedUpdatedAt.value = resp.profile.updated_at || ''
        if (refs.isProfileDirty) {
          refs.isProfileDirty.value = false
        }
        syncCache()
      }
      showError(resp?.message || t('Profile.profile_update_error'))
    } finally {
      refs.profileSaving.value = false
    }
  }

  const submitPassword = () => {
    refs.errorMsg.value = ''
    refs.successMsg.value = ''
    if (refs.passwordForm.value.newPassword !== refs.passwordForm.value.confirmPassword) {
      showError(t('Profile.profile_page.password_mismatch'))
      return
    }
    runAction(
      refs.passwordSaving,
      PROFILE_API.changePassword,
      toProfileFormData(refs.passwordForm.value),
      t('Profile.password_update_error'),
      (data) => {
        refs.passwordForm.value = { currentPassword: '', newPassword: '', confirmPassword: '' }
        if (refs.isMagicLogin) {
          refs.isMagicLogin.value = false
        }
        if (refs.hasLocalPassword) {
          refs.hasLocalPassword.value = data.hasLocalPassword !== undefined ? Boolean(data.hasLocalPassword) : true
        }
        syncCache()
        showSuccess(data.message || t('Profile.password_update_success'))
      }
    )
  }

  const executeDisconnectGoogle = () => {
    runAction(refs.googleDisconnecting, PROFILE_API.googleDisconnect, null, t('Profile.unexpected_error'), (data) => {
      refs.google.value = data.google || { connected: false }
      showSuccess(data.message || t('Profile.profile_page.google_unlink_success'))
    })
  }

  const disconnectGoogle = () => {
    if (refs.googleDisconnecting.value) {
      return
    }
    refs.confirmModalState.value = {
      isOpen: true,
      title: t('Profile.profile_page.unlink_google'),
      description: t('Profile.profile_page.google_unlink_confirm'),
      onConfirm: executeDisconnectGoogle
    }
  }

  const openEmailModal = () => {
    if (refs.canAction && !refs.canAction.value) {
      return
    }
    refs.isEmailModalOpen.value = true
    refs.emailStep.value = 1
    refs.newEmailInput.value = ''
    refs.verificationCodeInput.value = ''
    refs.emailError.value = ''
    refs.emailSuccess.value = ''
  }

  const sendEmailVerification = async (sudoPassword = '') => {
    if (!refs.newEmailInput.value || !refs.newEmailInput.value.includes('@')) {
      refs.emailError.value = t('Profile.invalid_email')
      return
    }
    refs.emailLoading.value = true
    refs.emailError.value = ''
    refs.emailSuccess.value = ''
    try {
      const reqFields = { new_email: refs.newEmailInput.value }
      if (sudoPassword) {
        reqFields.sudoPassword = sudoPassword
      }
      const { data } = await profileHttp.post(PROFILE_API.requestEmailChange, toProfileFormData(reqFields))
      if (data?.success) {
        refs.emailStep.value = 2
        refs.emailSuccess.value = data.message
        if (refs.sudoModalState) {
          refs.sudoModalState.value.isOpen = false
          refs.sudoModalState.value.password = ''
        }
      } else {
        refs.emailError.value = data?.message || t('Profile.unexpected_error')
      }
    } catch (err) {
      const respData = err?.response?.data
      if ((err?.response?.status === 428 || respData?.sudoRequired) && refs.sudoModalState) {
        refs.sudoModalState.value = {
          isOpen: true,
          password: '',
          submitting: false,
          error: sudoPassword ? (respData?.message || t('Profile.sudo_required_msg')) : '',
          onSubmit: (pwd) => sendEmailVerification(pwd)
        }
        return
      }
      refs.emailError.value = respData?.message || t('Profile.unexpected_error')
    } finally {
      refs.emailLoading.value = false
    }
  }

  const submitSudoConfirmation = async () => {
    if (!refs.sudoModalState) {
      return
    }
    const pwd = String(refs.sudoModalState.value.password || '')
    if (!pwd) {
      refs.sudoModalState.value.error = t('Profile.sudo_required_msg')
      return
    }
    refs.sudoModalState.value.submitting = true
    refs.sudoModalState.value.error = ''
    const retry = refs.sudoModalState.value.onSubmit
    if (typeof retry === 'function') {
      await retry(pwd)
    }
    refs.sudoModalState.value.submitting = false
  }

  const confirmEmailCode = async () => {
    if (!refs.verificationCodeInput.value) {
      refs.emailError.value = t('Profile.verification_code_required')
      return
    }
    refs.emailLoading.value = true
    refs.emailError.value = ''
    refs.emailSuccess.value = ''
    try {
      const { data } = await profileHttp.post(PROFILE_API.verifyEmail, toProfileFormData({ code: refs.verificationCodeInput.value }))
      if (data?.success) {
        refs.user.value.email = data.new_email
        refs.userEmail.value = data.new_email
        refs.emailSuccess.value = data.message
        if (Array.isArray(data.auditHistory)) {
          refs.auditHistory.value = data.auditHistory
        }
        syncCache()
        setTimeout(() => {
          refs.isEmailModalOpen.value = false
          showSuccess(data.message)
        }, 900)
      } else {
        refs.emailError.value = data?.message || t('Profile.profile_page.invalid_code')
      }
    } catch (err) {
      refs.emailError.value = err?.response?.data?.message || t('Profile.profile_page.invalid_code')
    } finally {
      refs.emailLoading.value = false
    }
  }

  const submitModuleTab = (tabObj) => {
    if (!tabObj) {
      return
    }
    runAction(
      refs.moduleTabSaving,
      PROFILE_API.moduleTab(tabObj.key),
      toProfileFormData(tabObj.values || {}),
      t('Profile.profile_update_error'),
      (data) => {
        if (data.values) {
          tabObj.values = { ...tabObj.values, ...data.values }
        }
        if (refs.dirtyModuleTabKeys?.value) {
          refs.dirtyModuleTabKeys.value.delete(tabObj.key)
        }
        showSuccess(data.message || `${tabObj.title} ${t('Profile.tab_updated_suffix')}`)
      }
    )
  }

  const toggleMarketingConsent = () => {
    runAction(refs.marketingSaving, PROFILE_API.toggleMarketingConsent, null, t('Profile.unexpected_error'), (data) => {
      refs.marketingConsent.value = data.marketingConsent !== undefined ? Boolean(data.marketingConsent) : !refs.marketingConsent.value
      showSuccess(data.message || t('Profile.profile_update_success'))
    })
  }

  const revokeSingleDevice = async (deviceId) => {
    if (!deviceId || refs.deviceRevokingId.value) {
      return
    }
    refs.deviceRevokingId.value = deviceId
    try {
      const { data } = await profileHttp.post(PROFILE_API.revokeDevice, toProfileFormData({ deviceId }))
      if (data?.success) {
        refs.activeDevices.value = Array.isArray(data.activeDevices) ? data.activeDevices : refs.activeDevices.value.filter((d) => d.deviceId !== deviceId)
        refs.rememberTokenCount.value = Number(data.rememberTokenCount ?? 0)
        if (Array.isArray(data.auditHistory)) {
          refs.auditHistory.value = data.auditHistory
        }
        syncCache()
        showSuccess(data.message || t('Profile.profile_page.device_revoked_success'))
      } else {
        showError(data?.message || t('Profile.unexpected_error'))
      }
    } catch (err) {
      showError(err?.response?.data?.message || t('Profile.unexpected_error'))
    } finally {
      refs.deviceRevokingId.value = ''
    }
  }

  const revokeOtherSessions = () => {
    runAction(refs.sessionsRevoking, PROFILE_API.revokeSessions, null, t('Profile.unexpected_error'), (data) => {
      refs.activeDevices.value = Array.isArray(data.activeDevices) ? data.activeDevices : refs.activeDevices.value.filter((d) => d.isCurrent)
      refs.rememberTokenCount.value = 0
      showSuccess(data.message || t('Profile.profile_page.sessions_revoked_success'))
    })
  }

  const executeDeleteMyAccount = () => {
    if (refs.isSuperAdmin.value) {
      return
    }
    const requiresPwd = !refs.hasLocalPassword || refs.hasLocalPassword.value
    const body = requiresPwd
      ? { currentPassword: refs.deletePasswordInput.value }
      : { confirmIdentity: refs.deleteIdentityInput.value }
    runAction(
      refs.accountDeleting,
      PROFILE_API.deleteAccount,
      toProfileFormData(body),
      t('Profile.unexpected_error'),
      (data) => {
        window.location.assign(resolveSafeSameOriginRedirect(data.redirectUrl, '/login'))
      }
    )
  }

  const deleteMyAccount = () => {
    if (refs.accountDeleting.value || refs.isSuperAdmin.value) {
      return
    }
    const requiresPwd = !refs.hasLocalPassword || refs.hasLocalPassword.value
    if (requiresPwd && !refs.deletePasswordInput.value) {
      showError(t('Profile.current_password_incorrect'))
      return
    }
    if (!requiresPwd && !String(refs.deleteIdentityInput?.value || '').trim()) {
      showError(t('Profile.validation.delete_identity_required'))
      return
    }
    refs.confirmModalState.value = {
      isOpen: true,
      title: t('Profile.profile_page.delete_account_title'),
      description: t('Profile.profile_page.delete_account_confirm'),
      onConfirm: executeDeleteMyAccount
    }
  }

  const confirmEmailToken = () => {
    const token = String(refs.pendingVerifyToken?.value || '').trim()
    if (!token) {
      return
    }
    runAction(
      refs.emailTokenConfirming,
      PROFILE_API.verifyEmailToken(token),
      null,
      t('Profile.profile_page.invalid_code'),
      (data) => {
        if (data.new_email) {
          refs.userEmail.value = data.new_email
          refs.user.value.email = data.new_email
        }
        if (refs.pendingVerifyToken) {
          refs.pendingVerifyToken.value = ''
        }
        if (typeof window !== 'undefined' && window.history?.replaceState) {
          const url = new URL(window.location.href)
          url.searchParams.delete('verify_token')
          window.history.replaceState({}, '', url.toString())
        }
        syncCache()
        showSuccess(data.message || t('Profile.profile_page.email_verified'))
      }
    )
  }

  const abortRevalidate = () => {
    if (revalidateController) {
      revalidateController.abort()
    }
  }

  return {
    revalidateProfileData,
    abortRevalidate,
    handleCountryChange,
    submitProfile,
    submitPassword,
    disconnectGoogle,
    openEmailModal,
    sendEmailVerification,
    confirmEmailCode,
    confirmEmailToken,
    submitModuleTab,
    submitSudoConfirmation,
    toggleMarketingConsent,
    revokeSingleDevice,
    revokeOtherSessions,
    deleteMyAccount
  }
}
