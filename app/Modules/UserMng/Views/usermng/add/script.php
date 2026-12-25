<?php
/**
 * UserMng — User Add Form Alpine.js State Script (`usermng/add/script.php`)
 *
 * - Included By : `Modules\UserMng\Views\usermng\add\index`
 * - Provides    : `userMngAddApp` Alpine.js state factory for strong password
 *                 generation, visibility toggling, and clipboard copy.
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<script <?= csp_script_nonce() ?>>
    if (typeof window.userMngAddApp !== 'function') {
        /**
         * Alpine.js state factory for the UserMng add form (`usermng/add/index.php`).
         *
         * @param {boolean} initialActive Initial active account toggle state
         * @param {string}  initialGroup  Initial selected Shield group key
         * @returns {Record<string, any>} Alpine reactive component state
         */
        window.userMngAddApp = function (initialActive, initialGroup) {
            return {
                isActive: Boolean(initialActive),
                selectedGroup: String(initialGroup || 'user'),
                groupDescriptions: {},
                password: '',
                passwordConfirm: '',
                showPassword: false,
                passwordCopied: false,
                submitting: false,
                ajaxError: '',
                sudoModal: { open: false, password: '', error: '' },
                /**
                 * Hydrates role group descriptions from the root element dataset.
                 *
                 * @returns {void}
                 */
                init() {
                    try {
                        this.groupDescriptions = JSON.parse(this.$el.dataset.groupDescriptions || '{}');
                    } catch (_) {
                        this.groupDescriptions = {};
                    }
                },
                /**
                 * Validates password confirmation and submits the form via CSRF-protected AJAX POST with Sudo Mode (`428`) support.
                 *
                 * @param {string} [inlinePwd=''] Optional Sudo Mode confirmation password
                 * @returns {Promise<void>}
                 */
                async submitForm(inlinePwd = '') {
                    if (this.submitting || this.password !== this.passwordConfirm) {
                        return;
                    }
                    const formEl = this.$refs.userAddForm;
                    if (!formEl) {
                        return;
                    }
                    this.submitting = true;
                    this.ajaxError = '';
                    this.sudoModal.error = '';
                    try {
                        const fd = new FormData(formEl);
                        fd.set('active', this.isActive ? '1' : '0');
                        if (inlinePwd) {
                            fd.set('sudo_password', inlinePwd);
                        } else {
                            fd.delete('sudo_password');
                        }
                        const headerName = '<?= esc((string) ($csrfHeaderName ?? csrf_header()), 'js') ?>';
                        const meta = document.querySelector(`meta[name="${headerName}"]`);
                        const headers = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
                        if (meta && meta.getAttribute('content')) {
                            headers[headerName] = meta.getAttribute('content');
                        }
                        const res = await fetch(formEl.action, { method: 'POST', headers, body: fd });
                        if (res.status === 401 || (res.redirected && /\/(login|auth\/a\/)/i.test(res.url || ''))) {
                            window.location.assign(res.url || '<?= esc(site_url('/login'), 'js') ?>');
                            return;
                        }
                        const rotated = res.headers && (res.headers.get(headerName) || res.headers.get('x-csrf-token'));
                        if (rotated && typeof window.__syncCsrfTokenDom === 'function') {
                            window.__syncCsrfTokenDom(rotated);
                        }
                        const data = await res.json().catch(() => ({}));
                        if (res.status === 428 || (data && data.sudoRequired)) {
                            this.sudoModal = this.sudoModal.open
                                ? { open: true, password: '', error: (data && data.message) || <?= json_encode(lang('App.sudo.required'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?> }
                                : { open: true, password: '', error: '' };
                            return;
                        }
                        if (data && data.success) {
                            this.sudoModal = { open: false, password: '', error: '' };
                            window.location.assign('<?= esc(site_url('/usermng'), 'js') ?>');
                            return;
                        }
                        this.ajaxError = (data && data.message) || <?= json_encode(lang('UserMng.addmodul.create_error'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    } catch (_) {
                        this.ajaxError = <?= json_encode(lang('UserMng.addmodul.create_error'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                    } finally {
                        this.submitting = false;
                    }
                },
                /**
                 * Confirms Sudo Mode password in the modal and replays user creation.
                 *
                 * @returns {void}
                 */
                confirmAddSudo() {
                    if (!this.sudoModal.password || !this.sudoModal.password.trim()) {
                        this.sudoModal.error = <?= json_encode(lang('App.sudo.required'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                        return;
                    }
                    this.submitForm(this.sudoModal.password);
                },
                /**
                 * Generates a random 16-character password meeting Shield complexity rules.
                 *
                 * @returns {void}
                 */
                generatePassword() {
                    const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
                    const lower = 'abcdefghijkmnopqrstuvwxyz';
                    const digits = '23456789';
                    const symbols = '!@#$%&*?+-=';
                    const all = upper + lower + digits + symbols;
                    const randInt = (max) => {
                        if (window.crypto && window.crypto.getRandomValues) {
                            const buf = new Uint32Array(1);
                            window.crypto.getRandomValues(buf);
                            return buf[0] % max;
                        }
                        return Math.floor(Math.random() * max);
                    };
                    const pick = (pool) => pool[randInt(pool.length)];
                    const chars = [pick(upper), pick(upper), pick(lower), pick(lower), pick(digits), pick(digits), pick(symbols), pick(symbols)];
                    while (chars.length < 16) {
                        chars.push(pick(all));
                    }
                    for (let i = chars.length - 1; i > 0; i--) {
                        const j = randInt(i + 1);
                        const tmp = chars[i];
                        chars[i] = chars[j];
                        chars[j] = tmp;
                    }
                    const generated = chars.join('');
                    this.password = generated;
                    this.passwordConfirm = generated;
                    this.showPassword = true;
                    this.passwordCopied = false;
                },
                /**
                 * Copies the generated or typed password to the user's clipboard.
                 *
                 * @returns {void}
                 */
                copyPassword() {
                    if (!this.password || !navigator.clipboard || !navigator.clipboard.writeText) {
                        return;
                    }
                    navigator.clipboard.writeText(this.password).then(() => {
                        this.passwordCopied = true;
                        setTimeout(() => {
                            this.passwordCopied = false;
                        }, 2000);
                    }).catch(() => {});
                }
            };
        };
    }
</script>
