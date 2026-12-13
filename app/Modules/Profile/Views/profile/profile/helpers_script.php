<?php
/**
 * ============================================================================
 * Profile — HTML + Alpine.js UI Helpers (`profile/profile/helpers_script.php`)
 * ============================================================================
 * - Included By : `Modules\Profile\Views\profile\profile\index`
 * - Purpose     : Encapsulates CSRF DOM sync, CSRF-safe fetch wrapper, 2 MB
 *                 avatar upload validation/preview, and webcam stream helpers so
 *                 `script.php` stays concise and well below the 700-line ceiling.
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<script <?= csp_script_nonce() ?>>
window.__profileUiHelpers = {
    /**
     * Synchronizes rotated CSRF tokens across hidden inputs, meta tags, and global helper.
     *
     * @param {Record<string, any>} state Alpine component state object
     * @param {Record<string, any>} data  Response envelope containing `csrfHash`
     * @returns {void}
     */
    syncCsrfDom(state, data) {
        if (!data || !data.csrfHash) {
            return;
        }
        const hash = String(data.csrfHash);
        state.csrfHash = hash;
        const meta = document.querySelector(`meta[name="${state.csrfHeader}"]`);
        if (meta) {
            meta.setAttribute('content', hash);
        }
        document.querySelectorAll(`input[name="${state.csrfTokenName}"]`).forEach((inp) => {
            inp.value = hash;
        });
        if (typeof window.__syncCsrfTokenDom === 'function') {
            window.__syncCsrfTokenDom(hash);
        }
    },

    /**
     * Requests a fresh CSRF token from `/profile/csrf`.
     *
     * @param {Record<string, any>} state Alpine component state object
     * @returns {Promise<void>}
     */
    async refreshCsrf(state) {
        try {
            const res = await fetch(state.initData.csrfUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const payload = await res.json().catch(() => ({}));
            if (payload && payload.hash) {
                state.csrfHeader = payload.headerName || 'X-CSRF-TOKEN';
                state.csrfTokenName = payload.tokenName || state.csrfTokenName;
                this.syncCsrfDom(state, { csrfHash: payload.hash });
            }
        } catch (e) {
            // Keep existing token on transient refresh error
        }
    },

    /**
     * Sends an AJAX POST request with CSRF protection, 401 redirect, and RBAC vs CSRF 403 retry.
     *
     * @param {Record<string, any>} state    Alpine component state object
     * @param {string}              url      Target endpoint URL
     * @param {FormData}            formData Submitted FormData payload
     * @returns {Promise<Response>}
     */
    async postWithCsrf(state, url, formData) {
        let res = await fetch(url, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest', [state.csrfHeader]: state.csrfHash }
        });
        if (res.status === 401) {
            window.location.assign(state.initData.loginUrl || '/login');
            return res;
        }
        if (res.status === 403) {
            const body = await res.clone().json().catch(() => null);
            const isRbacRefusal = body && (body.error_code === 'FORBIDDEN' || body.success === false || body.status === 'error');
            if (!isRbacRefusal) {
                const prevHash = state.csrfHash;
                await this.refreshCsrf(state);
                if (state.csrfHash && state.csrfHash !== prevHash) {
                    res = await fetch(url, {
                        method: 'POST',
                        body: formData,
                        headers: { 'X-Requested-With': 'XMLHttpRequest', [state.csrfHeader]: state.csrfHash }
                    });
                }
            }
        }
        const rotated = res.headers && (res.headers.get(state.csrfHeader) || res.headers.get('x-csrf-token'));
        if (rotated) {
            this.syncCsrfDom(state, { csrfHash: rotated });
        }
        return res;
    },

    /**
     * Validates an uploaded avatar image (<= 2 MB) and updates its preview object URL.
     *
     * @param {Event}               ev       File input `change` event
     * @param {Record<string, any>} state    Alpine component state object
     * @param {string}              sizeErr  Localized max-size error message
     * @returns {void}
     */
    validateAndPreviewAvatarFile(ev, state, sizeErr) {
        if (state.uploadPreviewUrl) {
            URL.revokeObjectURL(state.uploadPreviewUrl);
            state.uploadPreviewUrl = '';
        }
        state.uploadFileError = '';
        const input = ev && ev.target;
        const file = input && input.files ? input.files[0] : null;
        if (!file) {
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            state.uploadFileError = sizeErr;
            return;
        }
        state.uploadPreviewUrl = URL.createObjectURL(file);
    },

    /**
     * Starts browser webcam streaming into `webcamVideo` ref when permissions allow.
     *
     * @param {Record<string, any>} state Alpine component state object
     * @returns {Promise<void>}
     */
    async startWebcamStream(state) {
        if (state.cameraStream) {
            return;
        }
        if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
            try {
                state.useWebcam = true;
                state.cameraStream = await navigator.mediaDevices.getUserMedia({ video: { width: 640, height: 480 } });
                if (state.$refs && state.$refs.webcamVideo) {
                    state.$refs.webcamVideo.srcObject = state.cameraStream;
                }
            } catch (e) {
                state.useWebcam = false;
            }
        } else {
            state.useWebcam = false;
        }
    },

    /**
     * Stops all active webcam media stream tracks cleanly.
     *
     * @param {Record<string, any>} state Alpine component state object
     * @returns {void}
     */
    stopWebcamStream(state) {
        if (state.cameraStream) {
            state.cameraStream.getTracks().forEach((track) => track.stop());
            state.cameraStream = null;
        }
    },

    /**
     * Captures a JPEG data URL frame from the webcam preview video element.
     *
     * @param {HTMLVideoElement|undefined} video Active webcam video element
     * @returns {string|null} JPEG data URL or null
     */
    captureVideoFrame(video) {
        if (!video) {
            return null;
        }
        const canvas = document.createElement('canvas');
        canvas.width = video.videoWidth || 640;
        canvas.height = video.videoHeight || 480;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        return canvas.toDataURL('image/jpeg', 0.92);
    }
};
</script>
