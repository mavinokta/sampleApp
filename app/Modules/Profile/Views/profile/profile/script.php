<?php
/**
 * ============================================================================
 * Profile — HTML + Alpine.js Engine Script (`profile/profile/script.php`)
 * ============================================================================
 * - Included By : `Modules\Profile\Views\profile\profile\index`
 * - Provides    : `userProfilePageState` Alpine.js state factory (tab validation,
 *                 `popstate`/`beforeunload` dirty guard, city loader, marketing consent,
 *                 session revocation, Sudo 428 confirmation, email OTP, webcam modal).
 *
 * @var \CodeIgniter\View\View      $this
 * @var string|null                 $userEmail
 * @var object|array<string, mixed> $user
 * @var list<array<string, mixed>>  $moduleProfileTabs
 * @var list<array<string, mixed>>  $activeDevices
 * @var list<array<string, mixed>>  $auditHistory
 * @var bool|null                   $canAction
 * @var bool|null                   $canViewDetails
 * @var bool|null                   $marketingConsent
 * @var int|null                    $rememberTokenCount
 */
$uEmailInit = ! empty($userEmail) ? $userEmail : (is_object($user ?? null) ? ($user->getEmail() ?? ($user->email ?? '')) : ($user['email'] ?? ''));
$validTabIds = ['profile', 'security'];
foreach (($moduleProfileTabs ?? []) as $mTabRow) {
    if (! empty($mTabRow['key'])) {
        $validTabIds[] = (string) $mTabRow['key'];
    }
}
$alpineInitPayload = [
    'currentEmail'       => (string) $uEmailInit,
    'requestEmailUrl'    => site_url('/profile/requestEmailChange'),
    'verifyEmailUrl'     => site_url('/profile/verifyEmail'),
    'toggleMarketingUrl' => site_url('/profile/toggleMarketingConsent'),
    'revokeSessionsUrl'  => site_url('/profile/revokeSessions'),
    'revokeDeviceUrl'    => site_url('/profile/revokeDevice'),
    'loginUrl'           => site_url('/login'),
    'validTabs'          => array_values(array_unique($validTabIds)),
    'activeDevices'      => $activeDevices ?? [],
    'auditHistory'       => $auditHistory ?? [],
    'marketingConsent'   => ! empty($marketingConsent),
    'rememberTokenCount' => (int) ($rememberTokenCount ?? 0),
    'canAction'          => ! isset($canAction) || (bool) $canAction,
    'canViewDetails'     => ! isset($canViewDetails) || (bool) $canViewDetails,
    'csrfUrl'            => site_url('/profile/csrf'),
    'csrfTokenName'      => csrf_token(),
    'csrfHeader'         => csrf_header(),
    'csrfHash'           => csrf_hash(),
];
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<script>
window.__PROFILE_INIT_PAYLOAD__ = <?= json_encode($alpineInitPayload, $jsonFlags) ?>;
document.addEventListener('alpine:init', () => {
    Alpine.data('userProfilePageState', () => ({
        initData: {},
        validTabs: ['profile', 'security'],
        activeTab: 'profile',
        canAction: true,
        canViewDetails: true,
        isDirty: false,
        isCameraModalOpen: false,
        cameraMode: 'camera',
        cameraStream: null,
        capturedPhoto: null,
        useWebcam: true,
        isEmailModalOpen: false,
        emailStep: 1,
        currentEmail: '',
        newEmailInput: '',
        verificationCodeInput: '',
        emailError: '',
        emailSuccess: '',
        emailLoading: false,
        isSudoModalOpen: false,
        sudoPasswordInput: '',
        sudoError: '',
        sudoSubmitting: false,
        pendingSudoFn: null,
        marketingConsent: false,
        marketingSaving: false,
        activeDevices: [],
        auditHistory: [],
        rememberTokenCount: 0,
        sessionsRevoking: false,
        deviceRevokingId: '',
        liveToastMsg: '',
        csrfTokenName: 'csrf_test_name',
        csrfHeader: 'X-CSRF-TOKEN',
        csrfHash: '',
        citiesLoading: false,
        showCurrentPassword: false,
        showNewPassword: false,
        showConfirmPassword: false,
        newPasswordInput: '',
        confirmPasswordInput: '',

        /**
         * Returns true when a confirmation password is entered and differs from the new password.
         *
         * @returns {boolean}
         */
        get passwordsMismatch() {
            return this.confirmPasswordInput !== '' && this.newPasswordInput !== this.confirmPasswordInput;
        },

        /**
         * Marks profile or settings forms as modified so `beforeunload` warns before navigation.
         *
         * @returns {void}
         */
        markDirty() {
            this.isDirty = true;
        },

        /**
         * Clears the dirty state before an intentional form submission.
         *
         * @returns {void}
         */
        clearDirty() {
            this.isDirty = false;
        },

        /**
         * Resolves a candidate tab identifier against the server-discovered valid tab keys.
         *
         * @param {string} tab Candidate tab key
         * @returns {string} Validated tab key
         */
        resolveSafeTab(tab) {
            return this.validTabs.includes(tab) ? tab : 'profile';
        },

        /**
         * Switches the active profile tab and synchronizes the `?tab=` URL query parameter.
         *
         * @param {string} tab Target tab key
         * @returns {void}
         */
        setActiveTab(tab) {
            const safeTab = this.resolveSafeTab(tab);
            this.activeTab = safeTab;
            if (typeof window !== 'undefined' && window.history && typeof window.history.replaceState === 'function') {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', safeTab);
                window.history.replaceState({}, '', url.toString());
            }
        },

        /**
         * Fetches city options for the selected country code and populates `#city`.
         *
         * @param {string} countryCode ISO country code (e.g., `TR`, `US`)
         * @returns {Promise<void>}
         */
        async loadCitiesForCountry(countryCode) {
            const select = this.$refs.profileCitySelect;
            if (!select) {
                return;
            }
            const placeholder = <?= json_encode(lang('Profile.profile_page.select_city'), $jsonFlags) ?>;
            const fillOptions = (states) => {
                select.replaceChildren();
                const empty = document.createElement('option');
                empty.value = '';
                empty.textContent = placeholder;
                select.appendChild(empty);
                states.forEach((st) => {
                    const opt = document.createElement('option');
                    opt.value = st.id;
                    opt.textContent = st.name || st.text || '';
                    select.appendChild(opt);
                });
                select.value = '';
            };

            if (!countryCode) {
                fillOptions([]);
                return;
            }

            this.citiesLoading = true;
            try {
                const res = await fetch('<?= esc(site_url('profile/states'), 'js') ?>/' + encodeURIComponent(countryCode), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json().catch(() => ({}));
                fillOptions(data && data.success && Array.isArray(data.states) ? data.states : []);
            } catch (e) {
                // Keep existing list on transient error
            } finally {
                this.citiesLoading = false;
            }
        },

        /**
         * Hydrates initial Alpine state from `window.__PROFILE_INIT_PAYLOAD__` and registers navigation guards.
         *
         * @returns {void}
         */
        init() {
            try {
                this.initData = window.__PROFILE_INIT_PAYLOAD__ || JSON.parse(this.$el.dataset.payload || '{}');
                this.validTabs = Array.isArray(this.initData.validTabs) && this.initData.validTabs.length ? this.initData.validTabs : ['profile', 'security'];
                const reqTab = (new URLSearchParams(window.location.search)).get('tab') || 'profile';
                this.activeTab = this.resolveSafeTab(reqTab);
                this.canAction = this.initData.canAction !== undefined ? !!this.initData.canAction : true;
                this.canViewDetails = this.initData.canViewDetails !== undefined ? !!this.initData.canViewDetails : true;
                this.currentEmail = this.initData.currentEmail || '';
                this.marketingConsent = !!this.initData.marketingConsent;
                this.activeDevices = Array.isArray(this.initData.activeDevices) ? this.initData.activeDevices : [];
                this.auditHistory = Array.isArray(this.initData.auditHistory) ? this.initData.auditHistory : [];
                this.rememberTokenCount = Number(this.initData.rememberTokenCount || 0);
                this.csrfTokenName = this.initData.csrfTokenName || 'csrf_test_name';
                this.csrfHeader = this.initData.csrfHeader || 'X-CSRF-TOKEN';
                const meta = document.querySelector(`meta[name="${this.csrfHeader}"]`);
                this.csrfHash = (meta && meta.getAttribute('content')) || this.initData.csrfHash || '';
            } catch (e) {
                // Fallback to empty defaults when SSR payload is unavailable
            }

            window.addEventListener('popstate', () => {
                const urlTab = (new URLSearchParams(window.location.search)).get('tab') || 'profile';
                this.activeTab = this.resolveSafeTab(urlTab);
            });
            window.addEventListener('beforeunload', (ev) => {
                if (this.isDirty) {
                    ev.preventDefault();
                    ev.returnValue = '';
                }
            });
        },

        /**
         * Synchronizes rotated CSRF hashes into state, meta tag, hidden form inputs, and core DOM helper.
         *
         * @param {Record<string, any>} data Response envelope containing `csrfHash`
         * @returns {void}
         */
        syncCsrfFromResponse(data) {
            if (!data || !data.csrfHash) {
                return;
            }
            const hash = String(data.csrfHash);
            this.csrfHash = hash;
            const meta = document.querySelector(`meta[name="${this.csrfHeader}"]`);
            if (meta) {
                meta.setAttribute('content', hash);
            }
            document.querySelectorAll(`input[name="${this.csrfTokenName}"]`).forEach((inp) => {
                inp.value = hash;
            });
            if (typeof window.__syncCsrfTokenDom === 'function') {
                window.__syncCsrfTokenDom(hash);
            }
        },

        /**
         * Displays a transient status toast for 3.5 seconds.
         *
         * @param {string} msg Notification message
         * @returns {void}
         */
        showToast(msg) {
            if (!msg) {
                return;
            }
            this.liveToastMsg = msg;
            setTimeout(() => {
                if (this.liveToastMsg === msg) {
                    this.liveToastMsg = '';
                }
            }, 3500);
        },

        /**
         * Toggles marketing communication consent via AJAX POST.
         *
         * @returns {Promise<void>}
         */
        async toggleMarketingConsent() {
            if (!this.canAction || this.marketingSaving) {
                return;
            }
            this.marketingSaving = true;
            try {
                const res = await this.postWithCsrf(this.initData.toggleMarketingUrl, new FormData());
                const data = await res.json().catch(() => ({}));
                this.syncCsrfFromResponse(data);
                if (data && data.success) {
                    this.marketingConsent = Boolean(data.marketingConsent);
                    if (Array.isArray(data.auditHistory)) {
                        this.auditHistory = data.auditHistory;
                    }
                    this.showToast(data.message);
                }
            } catch (e) {
                // Ignore transient errors
            } finally {
                this.marketingSaving = false;
            }
        },

        /**
         * Revokes a single remembered/device session by device ID.
         *
         * @param {string} deviceId Target device identifier
         * @returns {Promise<void>}
         */
        async revokeSingleDevice(deviceId) {
            if (!this.canAction || !deviceId || this.deviceRevokingId) {
                return;
            }
            this.deviceRevokingId = deviceId;
            try {
                const fd = new FormData();
                fd.append('deviceId', deviceId);
                const res = await this.postWithCsrf(this.initData.revokeDeviceUrl, fd);
                const data = await res.json().catch(() => ({}));
                this.syncCsrfFromResponse(data);
                if (data && data.success) {
                    this.activeDevices = Array.isArray(data.activeDevices)
                        ? data.activeDevices
                        : this.activeDevices.filter(d => d.deviceId !== deviceId);
                    this.rememberTokenCount = Number(data.rememberTokenCount ?? 0);
                    if (Array.isArray(data.auditHistory)) {
                        this.auditHistory = data.auditHistory;
                    }
                    this.showToast(data.message);
                }
            } catch (e) {
                // Ignore transient errors
            } finally {
                this.deviceRevokingId = '';
            }
        },

        /**
         * Revokes all other active device sessions and remember-me tokens.
         *
         * @returns {Promise<void>}
         */
        async revokeOtherSessions() {
            if (!this.canAction || this.sessionsRevoking) {
                return;
            }
            this.sessionsRevoking = true;
            try {
                const res = await this.postWithCsrf(this.initData.revokeSessionsUrl, new FormData());
                const data = await res.json().catch(() => ({}));
                this.syncCsrfFromResponse(data);
                if (data && data.success) {
                    this.activeDevices = Array.isArray(data.activeDevices)
                        ? data.activeDevices
                        : this.activeDevices.filter(d => d.isCurrent);
                    this.rememberTokenCount = 0;
                    if (Array.isArray(data.auditHistory)) {
                        this.auditHistory = data.auditHistory;
                    }
                    this.showToast(data.message);
                }
            } catch (e) {
                // Ignore transient errors
            } finally {
                this.sessionsRevoking = false;
            }
        },

        /**
         * Requests a fresh CSRF token from `/profile/csrf`.
         *
         * @returns {Promise<void>}
         */
        async refreshCsrf() {
            try {
                const r = await fetch(this.initData.csrfUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const d = await r.json().catch(() => ({}));
                if (d && d.hash) {
                    this.csrfHeader = d.headerName || 'X-CSRF-TOKEN';
                    this.csrfTokenName = d.tokenName || this.csrfTokenName;
                    this.syncCsrfFromResponse({ csrfHash: d.hash });
                }
            } catch (e) {
                // Ignore refresh failure
            }
        },

        /**
         * Sends an AJAX POST request with CSRF protection, handling `401`, RBAC vs CSRF `403`, and header rotation.
         *
         * @param {string}   url      Endpoint URL
         * @param {FormData} formData Payload body
         * @returns {Promise<Response>}
         */
        async postWithCsrf(url, formData) {
            let res = await fetch(url, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest', [this.csrfHeader]: this.csrfHash }
            });
            if (res.status === 401) {
                window.location.assign(this.initData.loginUrl || '/login');
                return res;
            }
            if (res.status === 403) {
                const body = await res.clone().json().catch(() => null);
                const isRbacRefusal = body && (body.error_code === 'FORBIDDEN' || body.success === false || body.status === 'error');
                if (!isRbacRefusal) {
                    const prevHash = this.csrfHash;
                    await this.refreshCsrf();
                    if (this.csrfHash && this.csrfHash !== prevHash) {
                        res = await fetch(url, {
                            method: 'POST',
                            body: formData,
                            headers: { 'X-Requested-With': 'XMLHttpRequest', [this.csrfHeader]: this.csrfHash }
                        });
                    }
                }
            }
            const rotated = res.headers && (res.headers.get(this.csrfHeader) || res.headers.get('x-csrf-token'));
            if (rotated) {
                this.syncCsrfFromResponse({ csrfHash: rotated });
            }
            return res;
        },

        /**
         * Opens the email change modal when mutations are permitted.
         *
         * @returns {void}
         */
        openEmailModal() {
            if (!this.canAction) {
                return;
            }
            this.isEmailModalOpen = true;
            this.emailStep = 1;
            this.emailError = '';
            this.emailSuccess = '';
            this.newEmailInput = '';
            this.verificationCodeInput = '';
        },

        /**
         * Requests an email verification code, prompting Sudo Mode confirmation if HTTP 428 is returned.
         *
         * @param {string} [sudoPassword=''] Optional inline Sudo password confirmation
         * @returns {Promise<void>}
         */
        async sendEmailVerification(sudoPassword = '') {
            if (!this.newEmailInput || !this.newEmailInput.includes('@')) {
                this.emailError = <?= json_encode(lang('Profile.invalid_email'), $jsonFlags) ?>;
                return;
            }
            this.emailLoading = true;
            this.emailError = '';
            this.emailSuccess = '';
            try {
                const formData = new FormData();
                formData.append('new_email', this.newEmailInput);
                if (sudoPassword) {
                    formData.append('sudoPassword', sudoPassword);
                }
                const res = await this.postWithCsrf(this.initData.requestEmailUrl, formData);
                const data = await res.json().catch(() => ({}));
                this.syncCsrfFromResponse(data);
                if (res.status === 428 || data.sudoRequired) {
                    this.isSudoModalOpen = true;
                    this.sudoPasswordInput = '';
                    this.sudoError = sudoPassword ? (data.message || <?= json_encode(lang('Profile.sudo_required_msg'), $jsonFlags) ?>) : '';
                    this.pendingSudoFn = (pwd) => this.sendEmailVerification(pwd);
                    return;
                }
                if (data.success) {
                    this.isSudoModalOpen = false;
                    this.sudoPasswordInput = '';
                    this.emailStep = 2;
                    this.emailSuccess = data.message;
                } else {
                    this.emailError = data.message || <?= json_encode(lang('Profile.unexpected_error'), $jsonFlags) ?>;
                }
            } catch (e) {
                this.emailError = <?= json_encode(lang('Profile.unexpected_error'), $jsonFlags) ?>;
            } finally {
                this.emailLoading = false;
            }
        },

        /**
         * Submits the Sudo Mode password confirmation modal and retries the blocked action.
         *
         * @returns {Promise<void>}
         */
        async submitSudoConfirmation() {
            if (!this.sudoPasswordInput) {
                this.sudoError = <?= json_encode(lang('Profile.sudo_required_msg'), $jsonFlags) ?>;
                return;
            }
            this.sudoSubmitting = true;
            this.sudoError = '';
            try {
                if (typeof this.pendingSudoFn === 'function') {
                    await this.pendingSudoFn(this.sudoPasswordInput);
                }
            } finally {
                this.sudoSubmitting = false;
            }
        },

        /**
         * Submits the 6-digit email verification code and updates email/audit state without reloading.
         *
         * @returns {Promise<void>}
         */
        async confirmEmailCode() {
            if (!this.verificationCodeInput) {
                this.emailError = <?= json_encode(lang('Profile.verification_code_required'), $jsonFlags) ?>;
                return;
            }
            this.emailLoading = true;
            this.emailError = '';
            this.emailSuccess = '';
            try {
                const formData = new FormData();
                formData.append('code', this.verificationCodeInput);
                const res = await this.postWithCsrf(this.initData.verifyEmailUrl, formData);
                const data = await res.json().catch(() => ({}));
                this.syncCsrfFromResponse(data);
                if (data.success) {
                    this.currentEmail = data.new_email;
                    this.emailSuccess = data.message;
                    if (Array.isArray(data.auditHistory)) {
                        this.auditHistory = data.auditHistory;
                    }
                    setTimeout(() => {
                        this.isEmailModalOpen = false;
                        this.emailStep = 1;
                        this.newEmailInput = '';
                        this.verificationCodeInput = '';
                        this.showToast(data.message);
                    }, 900);
                } else {
                    this.emailError = data.message || <?= json_encode(lang('Profile.profile_page.invalid_code'), $jsonFlags) ?>;
                }
            } catch (e) {
                this.emailError = <?= json_encode(lang('Profile.profile_page.invalid_code'), $jsonFlags) ?>;
            } finally {
                this.emailLoading = false;
            }
        },

        /**
         * Opens the camera/upload modal when edits are permitted.
         *
         * @returns {Promise<void>}
         */
        async openCameraModal() {
            if (!this.canAction) {
                return;
            }
            this.isCameraModalOpen = true;
            this.cameraMode = 'camera';
            this.capturedPhoto = null;
            await this.startWebcamIfAllowed();
        },

        /**
         * Switches between camera capture and file upload tabs inside the avatar modal.
         *
         * @param {'camera'|'upload'} mode Target sub-tab key
         * @returns {Promise<void>}
         */
        async switchCameraTab(mode) {
            this.cameraMode = mode;
            if (mode === 'camera') {
                await this.startWebcamIfAllowed();
            } else {
                this.stopWebcamTracks();
            }
        },

        /**
         * Starts browser webcam streaming when hardware access is granted.
         *
         * @returns {Promise<void>}
         */
        async startWebcamIfAllowed() {
            if (this.cameraStream) {
                return;
            }
            if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
                try {
                    this.useWebcam = true;
                    this.cameraStream = await navigator.mediaDevices.getUserMedia({ video: { width: 640, height: 480 } });
                    if (this.$refs.webcamVideo) {
                        this.$refs.webcamVideo.srcObject = this.cameraStream;
                    }
                } catch (e) {
                    this.useWebcam = false;
                }
            } else {
                this.useWebcam = false;
            }
        },

        /**
         * Stops all active webcam media stream tracks cleanly.
         *
         * @returns {void}
         */
        stopWebcamTracks() {
            if (this.cameraStream) {
                this.cameraStream.getTracks().forEach(track => track.stop());
                this.cameraStream = null;
            }
        },

        /**
         * Closes the camera modal and stops all active media stream tracks.
         *
         * @returns {void}
         */
        closeCameraModal() {
            this.isCameraModalOpen = false;
            this.stopWebcamTracks();
        },

        /**
         * Captures a JPEG data URL frame from the webcam preview video.
         *
         * @returns {void}
         */
        takeSnapshot() {
            const video = this.$refs.webcamVideo;
            if (!video) {
                return;
            }
            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth || 640;
            canvas.height = video.videoHeight || 480;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
            this.capturedPhoto = canvas.toDataURL('image/jpeg', 0.92);
        }
    }));
});
</script>
