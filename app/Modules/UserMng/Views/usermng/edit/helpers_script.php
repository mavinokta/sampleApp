<?php
/**
 * UserMng — User Edit Stateless Alpine Helper Functions (`usermng/edit/helpers_script.php`)
 *
 * - Included By : `Modules\UserMng\Views\usermng\edit\index`
 * - Consumed By : `Modules\UserMng\Views\usermng\edit\script` (`userEditState`)
 *
 * Keeps `edit/script.php` compact and well below the 700-line budget while providing
 * password generation, Shield group/category icon/badge lookup, and matrix evaluation helpers.
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<script <?= csp_script_nonce() ?>>
    if (typeof window.userEditHelpers !== 'object' || window.userEditHelpers === null) {
        window.userEditHelpers = {
            /**
             * Generates a random 16-character password meeting Shield complexity rules.
             *
             * @returns {string}
             */
            generateStrongPassword() {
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
                return chars.join('');
            },

            /**
             * Resolves the TailwindAdmin badge utility class for a Shield group key.
             *
             * @param {string} gKey Shield group slug
             * @returns {string}
             */
            getGroupBadgeClass(gKey) {
                const map = {
                    superadmin: 'badge-error',
                    admin: 'badge-primary',
                    developer: 'badge-secondary',
                    beta: 'badge-warning',
                    user: 'badge-neutral'
                };
                return map[String(gKey || 'user').toLowerCase().trim()] || 'badge-info';
            },

            /**
             * Resolves the PrimeIcon class for a Shield group key.
             *
             * @param {string} gKey Role group key
             * @returns {string}
             */
            getGroupIcon(gKey) {
                const key = String(gKey || '').toLocaleLowerCase('tr');
                const rules = [
                    ['admin', 'pi pi-shield'], ['editor', 'pi pi-code'], ['write', 'pi pi-code'],
                    ['developer', 'pi pi-code'], ['manager', 'pi pi-briefcase'], ['user', 'pi pi-user'], ['member', 'pi pi-user']
                ];
                const found = rules.find(([needle]) => key.includes(needle));
                return found ? found[1] : 'pi pi-users';
            },

            /**
             * Resolves the PrimeIcon class for a permission category key.
             *
             * @param {string}              catKey       Permission category key
             * @param {Record<string, any>} categoryMeta Category metadata map
             * @returns {string}
             */
            getCategoryIcon(catKey, categoryMeta) {
                if (categoryMeta && categoryMeta[catKey] && categoryMeta[catKey].icon) {
                    return categoryMeta[catKey].icon;
                }
                const key = String(catKey || '').toLocaleLowerCase('tr');
                const rules = [
                    ['admin', 'pi pi-shield'],
                    ['user', 'pi pi-users'],
                    ['menu', 'pi pi-bars'],
                    ['setting', 'pi pi-sliders-h']
                ];
                const found = rules.find(([needle]) => key.includes(needle));
                return found ? found[1] : 'pi pi-cog';
            },

            /**
             * Formats a permission category header with its uppercase key code.
             *
             * @param {string}              catKey       Permission category key
             * @param {Record<string, any>} categoryMeta Category metadata map
             * @returns {string}
             */
            formatCategoryName(catKey, categoryMeta) {
                if (!catKey) {
                    return '';
                }
                const lbl = categoryMeta && categoryMeta[catKey] && categoryMeta[catKey].label;
                return lbl ? `${lbl} (${String(catKey).toUpperCase()})` : String(catKey).toUpperCase();
            },

            /**
             * Mirrors `CodeIgniter\Shield\Authorization\PermissionMatcher::matches()` for client-side preview badges.
             *
             * @param {string}   permission Requested permission name
             * @param {string[]} grants     Shield matrix grant rules
             * @returns {boolean} True when any grant matches the permission
             */
            matchesShieldPermission(permission, grants) {
                if (typeof permission !== 'string' || permission === '' || permission.startsWith('*')) {
                    return false;
                }
                const splitIfValid = (val) => {
                    if (typeof val !== 'string' || val === '' || val.startsWith('*')) {
                        return null;
                    }
                    const segs = val.split('.');
                    for (const s of segs) {
                        if (s === '' || (s !== '*' && s.includes('*'))) {
                            return null;
                        }
                    }
                    return segs;
                };
                const permSegs = splitIfValid(permission);
                if (!permSegs) {
                    return false;
                }
                for (const grant of (Array.isArray(grants) ? grants : [])) {
                    if (typeof grant !== 'string' || grant === '') {
                        continue;
                    }
                    if (grant === permission || grant === '*') {
                        return true;
                    }
                    if (!grant.includes('*')) {
                        continue;
                    }
                    const grantSegs = splitIfValid(grant);
                    if (!grantSegs) {
                        continue;
                    }
                    if (grantSegs[grantSegs.length - 1] === '*') {
                        const prefixLen = grantSegs.length - 1;
                        if (permSegs.length > prefixLen) {
                            let ok = true;
                            for (let i = 0; i < prefixLen; i++) {
                                if (grantSegs[i] !== '*' && grantSegs[i] !== permSegs[i]) {
                                    ok = false;
                                    break;
                                }
                            }
                            if (ok) {
                                return true;
                            }
                        }
                    } else if (permSegs.length === grantSegs.length) {
                        let ok = true;
                        for (let i = 0; i < grantSegs.length; i++) {
                            if (grantSegs[i] !== '*' && grantSegs[i] !== permSegs[i]) {
                                ok = false;
                                break;
                            }
                        }
                        if (ok) {
                            return true;
                        }
                    }
                }
                return false;
            },

            /**
             * Returns the list of group titles that grant the given permission.
             *
             * @param {string}              permName        Permission key
             * @param {string[]}            userGroups      Assigned Shield group keys
             * @param {Record<string, any>} allGroups       All translated groups
             * @param {Record<string, any>} shieldAllGroups Assignable groups map
             * @param {Record<string, any>} shieldMatrix    Shield group matrix map
             * @returns {string[]}
             */
            getInheritedGroups(permName, userGroups, allGroups, shieldAllGroups, shieldMatrix) {
                const groups = [];
                for (const gKey of (userGroups || [])) {
                    const gInfo = (allGroups && allGroups[gKey]) || (shieldAllGroups && shieldAllGroups[gKey]) || {};
                    const matrixPerms = (shieldMatrix && shieldMatrix[gKey]) || [];
                    if (this.matchesShieldPermission(permName, matrixPerms)) {
                        groups.push(gInfo.title || gKey);
                    }
                }
                return groups;
            },

            /**
             * Counts how many permissions a role group grants via the matrix.
             *
             * @param {string}              groupKey           Role group key
             * @param {Record<string, any>} shieldMatrix       Shield group matrix map
             * @param {string[]}            allPermissionNames Flat list of permission keys
             * @returns {number}
             */
            getGroupPermissionCount(groupKey, shieldMatrix, allPermissionNames) {
                const rules = (shieldMatrix && shieldMatrix[groupKey]) || [];
                if (!Array.isArray(rules) || rules.length === 0) {
                    return 0;
                }
                if (rules.includes('*')) {
                    return allPermissionNames.length;
                }
                let count = 0;
                allPermissionNames.forEach((pName) => {
                    if (this.matchesShieldPermission(pName, rules)) {
                        count++;
                    }
                });
                return count;
            },

            /**
             * Builds the list of permission objects assigned directly to this user across all categories.
             *
             * @param {string[]}            userPermissions  Directly assigned permission keys
             * @param {Record<string, any>} permissionGroups Grouped permission definitions
             * @returns {Array<Object>}
             */
            buildDirectPermissionsList(userPermissions, permissionGroups) {
                const directSet = new Set(userPermissions || []);
                const items = [];
                const seen = new Set();
                for (const [catKey, perms] of Object.entries(permissionGroups || {})) {
                    (perms || []).forEach((p) => {
                        if (p && p.name && directSet.has(p.name) && !seen.has(p.name)) {
                            seen.add(p.name);
                            items.push({ ...p, _category: catKey });
                        }
                    });
                }
                (userPermissions || []).forEach((pName) => {
                    if (pName && !seen.has(pName)) {
                        seen.add(pName);
                        items.push({
                            name: pName,
                            title: pName,
                            description: '',
                            _category: String(pName).split('.')[0] || 'custom'
                        });
                    }
                });
                return items;
            }
        };
    }
</script>
