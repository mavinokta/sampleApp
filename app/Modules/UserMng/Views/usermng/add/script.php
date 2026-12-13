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
                 * Prevents duplicate submissions and blocks submission when confirmation password mismatches.
                 *
                 * @param {SubmitEvent} event Form submit event
                 * @returns {void}
                 */
                handleFormSubmit(event) {
                    if (this.submitting || this.password !== this.passwordConfirm) {
                        if (event && typeof event.preventDefault === 'function') {
                            event.preventDefault();
                        }
                        return;
                    }
                    this.submitting = true;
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
