/**
 * usermngHelpers.js (Stateless Formatting, Shield Matrix, Filtering & CSS Helpers for UserMng)
 *
 * Extracted from `usermngApi.js` to keep both helper modules compact, readable,
 * and self-contained while preserving full JSDoc coverage.
 */
import { compareTR, auditBadgeClass, auditDotColor, resolveBcp47Locale } from '@/utils/formatters'
import { withAppBasePath } from '@/utils/globalCsrf'

/**
 * Resolves the TailwindAdmin semantic badge utility class for a Shield group item or key.
 *
 * @param {object|string} group Group entry object or slug string
 * @returns {string} Semantic badge class name
 */
export function resolveGroupBadgeClass(group) {
  if (group && typeof group === 'object' && group.badge_class) {
    return group.badge_class
  }
  const key = String(group?.key || group?.name || group || 'user').toLowerCase().trim()
  const map = {
    superadmin: 'badge-error',
    admin: 'badge-primary',
    developer: 'badge-secondary',
    beta: 'badge-warning',
    user: 'badge-neutral'
  }
  return map[key] || 'badge-info'
}

/**
 * Generates a cryptographically random password meeting Shield ComplexityValidator rules.
 * Guarantees at least 2 uppercase, 2 lowercase, 2 digits, and 2 symbol characters.
 *
 * @param {number} [length=16] Target password length (minimum 8)
 * @returns {string} Generated password string
 */
export function generateStrongPassword(length = 16) {
  const safeLen = Math.max(8, Number(length) || 16)
  const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ'
  const lower = 'abcdefghijkmnopqrstuvwxyz'
  const digits = '23456789'
  const symbols = '!@#$%&*?+-='
  const all = upper + lower + digits + symbols
  const cryptoObj = typeof window !== 'undefined' && window.crypto ? window.crypto : null

  /**
   * Returns a uniform random integer in `[0, max)`.
   *
   * @param {number} max Exclusive upper bound
   * @returns {number}
   */
  const randInt = (max) => {
    if (cryptoObj && cryptoObj.getRandomValues) {
      const buf = new Uint32Array(1)
      cryptoObj.getRandomValues(buf)
      return buf[0] % max
    }
    return Math.floor(Math.random() * max)
  }

  const pick = (pool) => pool[randInt(pool.length)]
  const chars = [
    pick(upper), pick(upper),
    pick(lower), pick(lower),
    pick(digits), pick(digits),
    pick(symbols), pick(symbols)
  ]
  while (chars.length < safeLen) {
    chars.push(pick(all))
  }
  for (let i = chars.length - 1; i > 0; i--) {
    const j = randInt(i + 1)
    const tmp = chars[i]
    chars[i] = chars[j]
    chars[j] = tmp
  }
  return chars.join('')
}

/**
 * Resolves the PrimeIcon class for a Shield group key.
 *
 * @param {string} gKey Shield group key
 * @returns {string} PrimeIcons CSS class
 */
export function getGroupIcon(gKey) {
  const key = String(gKey || '').toLocaleLowerCase('tr')
  if (key.includes('admin')) {
    return 'pi pi-shield'
  }
  if (key.includes('editor') || key.includes('write') || key.includes('developer')) {
    return 'pi pi-code'
  }
  if (key.includes('manager')) {
    return 'pi pi-briefcase'
  }
  if (key.includes('user') || key.includes('member')) {
    return 'pi pi-user'
  }
  return 'pi pi-users'
}

/**
 * Resolves the PrimeIcon class for a permission category.
 *
 * @param {string}              cat     Permission category key
 * @param {Record<string, any>} metaMap Optional category metadata map
 * @returns {string} PrimeIcons CSS class
 */
export function getCategoryIcon(cat, metaMap = {}) {
  if (metaMap?.[cat]?.icon) {
    return metaMap[cat].icon
  }
  const key = String(cat || '').toLocaleLowerCase('tr')
  if (key.includes('admin')) {
    return 'pi pi-shield'
  }
  if (key.includes('user')) {
    return 'pi pi-users'
  }
  if (key.includes('menu')) {
    return 'pi pi-bars'
  }
  if (key.includes('setting')) {
    return 'pi pi-sliders-h'
  }
  return 'pi pi-cog'
}

/**
 * Formats a permission category key using optional metadata labels.
 *
 * @param {string}              cat     Permission category key
 * @param {Record<string, any>} metaMap Optional category metadata map
 * @returns {string}
 */
export function formatCategoryName(cat, metaMap = {}) {
  if (!cat) {
    return ''
  }
  return metaMap?.[cat]?.label ? `${metaMap[cat].label} (${String(cat).toUpperCase()})` : String(cat).toUpperCase()
}

/**
 * Splits a dot-delimited permission string into validated segments, mirroring
 * `CodeIgniter\Shield\Authorization\PermissionMatcher::splitIfValid()`.
 *
 * @param {string} permission Permission or grant string
 * @returns {string[]|null} Validated segments or null when malformed
 */
function splitPermissionIfValid(permission) {
  const raw = String(permission || '')
  if (raw === '' || raw.startsWith('*')) {
    return null
  }
  const segments = raw.split('.')
  for (const seg of segments) {
    if (seg === '' || (seg !== '*' && seg.includes('*'))) {
      return null
    }
  }
  return segments
}

/**
 * Checks whether a single Shield matrix grant matches a requested permission name,
 * mirroring `CodeIgniter\Shield\Authorization\PermissionMatcher::matches()` plus superadmin `'*'`.
 *
 * @param {string} permission Requested permission key
 * @param {string} grant      Matrix grant rule
 * @returns {boolean} True when the grant authorizes the permission
 */
export function shieldGrantMatchesPermission(permission, grant) {
  const perm = String(permission || '')
  const rule = String(grant || '')
  if (perm === '' || rule === '') {
    return false
  }
  if (rule === '*' || rule === perm) {
    return true
  }
  const permSegments = splitPermissionIfValid(perm)
  if (!permSegments) {
    return false
  }
  const wildcardPos = rule.indexOf('*')
  if (wildcardPos === -1) {
    return false
  }
  if (wildcardPos > 0 && wildcardPos === rule.length - 1 && rule[wildcardPos - 1] === '.') {
    const prefix = rule.slice(0, wildcardPos - 1)
    if (prefix !== '' && !prefix.includes('*') && !prefix.includes('..') && !prefix.startsWith('.') && !prefix.endsWith('.')) {
      return perm.startsWith(`${prefix}.`)
    }
    return false
  }
  const grantSegments = splitPermissionIfValid(rule)
  if (!grantSegments) {
    return false
  }
  let grantCount = grantSegments.length
  const permCount = permSegments.length
  const trailingWildcard = grantSegments[grantCount - 1] === '*'
  if (trailingWildcard) {
    grantCount -= 1
    if (permCount <= grantCount) {
      return false
    }
  } else if (permCount !== grantCount) {
    return false
  }
  for (let i = 0; i < grantCount; i++) {
    if (grantSegments[i] !== '*' && grantSegments[i] !== permSegments[i]) {
      return false
    }
  }
  return true
}

/**
 * Counts how many permissions from `allPermissionNames` are matched by a Shield group's matrix rules.
 *
 * @param {string}               groupKey           Role group key
 * @param {Record<string, any>}  shieldMatrix       Permission matrix map
 * @param {string[]}             allPermissionNames Flat list of permission keys
 * @returns {number}
 */
export function computeGroupPermissionCount(groupKey, shieldMatrix, allPermissionNames) {
  const rules = shieldMatrix?.[groupKey] || []
  if (!Array.isArray(rules) || rules.length === 0) {
    return 0
  }
  if (rules.includes('*')) {
    return allPermissionNames.length
  }
  const matched = new Set()
  allPermissionNames.forEach((pName) => {
    for (const rule of rules) {
      if (shieldGrantMatchesPermission(pName, rule)) {
        matched.add(pName)
        break
      }
    }
  })
  return matched.size
}

/**
 * Returns the deduplicated list of user groups that grant `permissionName` via `shieldMatrix`.
 *
 * @param {string}              permissionName Target permission key
 * @param {string[]}            userGroups     Assigned group keys
 * @param {Record<string, any>} shieldMatrix   Permission matrix map
 * @returns {string[]}
 */
export function computeInheritingGroups(permissionName, userGroups, shieldMatrix) {
  const inheriting = []
  if (!Array.isArray(userGroups) || !shieldMatrix) {
    return inheriting
  }
  userGroups.forEach((groupName) => {
    const rules = shieldMatrix[groupName] || []
    if (rules.some((rule) => shieldGrantMatchesPermission(permissionName, rule)) && !inheriting.includes(groupName)) {
      inheriting.push(groupName)
    }
  })
  return inheriting
}

/**
 * Resolves enriched permission items for all directly assigned Shield permissions across categories.
 *
 * @param {Record<string, any[]>} shieldPermissionGroups Grouped permission definitions
 * @param {string[]}              userPermissions        Directly assigned permission keys
 * @returns {Array<Record<string, any>>}
 */
export function buildDirectPermissionsList(shieldPermissionGroups, userPermissions) {
  const directList = Array.isArray(userPermissions) ? userPermissions : []
  const directSet = new Set(directList)
  const items = []
  const seen = new Set()

  Object.entries(shieldPermissionGroups || {}).forEach(([catKey, perms]) => {
    ;(perms || []).forEach((p) => {
      if (p?.name && directSet.has(p.name) && !seen.has(p.name)) {
        seen.add(p.name)
        items.push({ ...p, _category: catKey })
      }
    })
  })

  directList.forEach((pName) => {
    if (pName && !seen.has(pName)) {
      seen.add(pName)
      items.push({ name: pName, title: pName, description: '', _category: String(pName).split('.')[0] || 'custom' })
    }
  })

  return items
}

/**
 * Resolves the localized gender option label.
 *
 * @param {Record<string, any>|null} opt        Gender option item
 * @param {string}                   localeCode Active locale code
 * @returns {string}
 */
export function resolveUserMngGenderLabel(opt, localeCode = 'tr') {
  if (!opt) {
    return ''
  }
  if (typeof opt.name === 'object' && opt.name !== null) {
    return opt.name[localeCode] || opt.name.tr || opt.name.en || opt.name.de || opt.code
  }
  return opt.name || opt.code
}

/**
 * Resolves timeline dot class for an audit action.
 *
 * @param {string} act Audit action name
 * @returns {string}
 */
export const getAuditDotCls = (act) => auditDotColor(act)

/**
 * Resolves timeline badge class for an audit action.
 *
 * @param {string} act Audit action name
 * @returns {string}
 */
export const getAuditBadgeCls = (act) => auditBadgeClass(act)

/**
 * Formats a display full name from a user list row or returns `'-'`.
 *
 * @param {Record<string, any>|null} user User list row object
 * @returns {string}
 */
export function resolveUserListFullName(user) {
  if (!user) {
    return '-'
  }
  if (user.full_name) {
    return user.full_name
  }
  if (user.fullName) {
    return user.fullName
  }
  if (user.first_name || user.last_name) {
    return `${user.first_name || ''} ${user.last_name || ''}`.trim()
  }
  return '-'
}

/**
 * Resolves thumbnail or full profile image URL for a user list row.
 *
 * @param {Record<string, any>|null} user User list row object
 * @returns {string|null}
 */
export function resolveUserListAvatar(user) {
  if (!user) {
    return null
  }
  if (user.profileThumbUrl) {
    return user.profileThumbUrl
  }
  if (user.profileImageUrl) {
    return user.profileImageUrl
  }
  if (user.image) {
    return `/uploads/profile/${user.image}`
  }
  return null
}

/**
 * Filters and sorts user list rows with Turkish locale collation.
 *
 * @param {Array<Record<string, any>>} rows Source user rows
 * @param {Record<string, any>}        opts Filter and sort options
 * @returns {Array<Record<string, any>>}
 */
export function filterAndSortUserList(rows, opts) {
  let list = [...(rows || [])]
  if (opts.searchUsername) {
    const q = String(opts.searchUsername).toLocaleLowerCase('tr')
    list = list.filter((u) => {
      const uName = (u.username || '').toLocaleLowerCase('tr')
      const fName = resolveUserListFullName(u).toLocaleLowerCase('tr')
      return uName.includes(q) || fName.includes(q)
    })
  }
  if (opts.searchEmail) {
    const q = String(opts.searchEmail).toLocaleLowerCase('tr')
    list = list.filter((u) => (u.email || '').toLocaleLowerCase('tr').includes(q))
  }
  if (opts.selectedGroup) {
    list = list.filter((u) => {
      if (Array.isArray(u.groups)) {
        return u.groups.some((g) => g.key === opts.selectedGroup || g.name === opts.selectedGroup || g === opts.selectedGroup)
      }
      return u.group === opts.selectedGroup
    })
  }
  if (opts.selectedStatus !== '') {
    const wantActive = Number(opts.selectedStatus)
    list = list.filter((u) => (Number(u.active) ? 1 : 0) === wantActive)
  }
  if (opts.onlyDirectPerms) {
    list = list.filter((u) => Number(u.direct_permission_count || 0) > 0 || (Array.isArray(u.direct_permissions) && u.direct_permissions.length > 0))
  }
  if (opts.sortField) {
    list.sort((a, b) => {
      let valA = a[opts.sortField] ?? ''
      let valB = b[opts.sortField] ?? ''
      if (opts.sortField === 'fullName') {
        valA = resolveUserListFullName(a)
        valB = resolveUserListFullName(b)
      } else if (opts.sortField === 'id' || opts.sortField === 'active') {
        valA = Number(valA) || 0
        valB = Number(valB) || 0
        return opts.sortOrder === 'ASC' ? valA - valB : valB - valA
      } else if (opts.sortField === 'last_active') {
        valA = valA ? Date.parse(String(valA).replace(' ', 'T')) || 0 : 0
        valB = valB ? Date.parse(String(valB).replace(' ', 'T')) || 0 : 0
        return opts.sortOrder === 'ASC' ? valA - valB : valB - valA
      }
      const comp = compareTR(valA, valB)
      return opts.sortOrder === 'ASC' ? comp : -comp
    })
  }
  return list
}

/**
 * Builds a synchronized CSV export URL reflecting active Vue filters and column sorting.
 *
 * @param {string}              exportPath Base export route URL
 * @param {Record<string, any>} opts       Active filter and sort parameters
 * @returns {string}
 */
export function buildUserListExportUrl(exportPath, opts) {
  const params = new URLSearchParams()
  if (opts.searchUsername) {
    params.append('q', opts.searchUsername)
  }
  if (opts.searchEmail) {
    params.append('email', opts.searchEmail)
  }
  if (opts.selectedGroup) {
    params.append('group', opts.selectedGroup)
  }
  if (opts.selectedStatus === '0' || opts.selectedStatus === '1') {
    params.append('active', opts.selectedStatus)
  }
  if (opts.onlyDirectPerms) {
    params.append('has_direct_perms', '1')
  }
  if (!params.toString()) {
    params.append('export_all', '1')
  }
  if (opts.sortField) {
    params.append('orderBy', `${opts.sortField} ${opts.sortOrder}`)
  }
  const qs = params.toString()
  const resolvedPath = withAppBasePath(exportPath)
  return qs ? `${resolvedPath}?${qs}` : resolvedPath
}

/**
 * Computes locale-aware 1-2 character avatar initials from a user's first name, last name, or username.
 *
 * @param {string} [firstName=''] First name
 * @param {string} [lastName='']  Last name
 * @param {string} [username='']  Fallback username
 * @param {string} [localeCode='tr'] Active locale code (`tr`, `en`, or `de`)
 * @returns {string} Uppercase avatar initials
 */
export function resolveUserInitials(firstName = '', lastName = '', username = '', localeCode = 'tr') {
  const cleanFirst = String(firstName || '').trim()
  const cleanLast = String(lastName || '').trim()
  const cleanUser = String(username || '').trim()
  const baseFirst = cleanFirst || cleanUser || 'U'
  const raw = baseFirst.charAt(0) + cleanLast.charAt(0)
  return raw.toLocaleUpperCase(resolveBcp47Locale(localeCode))
}

/**
 * Resolves the localized tooltip for an interactive or locked status toggle button in the user list.
 *
 * @param {Record<string, any>|null} user      User list row
 * @param {boolean}                  canManage Whether the actor can manage this row
 * @param {Function}                 t         Translator helper
 * @returns {string}
 */
export function resolveStatusToggleTitle(user, canManage, t) {
  if (user?.is_self) {
    return t('UserMng.self_status_locked_hint')
  }
  if (!canManage) {
    return t('UserMng.protected_account_hint')
  }
  return Number(user?.active) ? t('UserMng.inactive') : t('UserMng.active')
}

/**
 * Resolves the localized subtitle hint for the account active toggle card on the edit screen.
 *
 * @param {boolean}  isSelf     Whether the edited account belongs to the current actor
 * @param {boolean}  isReadOnly Whether the edit view is read-only
 * @param {boolean}  isActive   Current active account flag
 * @param {Function} t          Translator helper
 * @returns {string}
 */
export function resolveEditStatusHint(isSelf, isReadOnly, isActive, t) {
  if (isSelf) {
    return t('UserMng.self_status_locked_hint')
  }
  if (isReadOnly) {
    return t('UserMng.readonly_badge')
  }
  return isActive ? t('UserMng.user_can_login') : t('UserMng.user_account_passive')
}

/**
 * Resolves group card classes in the Shield groups grid.
 *
 * @param {boolean} selected Selection flag
 * @returns {Array<string>}
 */
export const getShieldGroupCardCls = (selected) => [
  selected
    ? 'border-primary bg-lightprimary text-primary shadow-sm ring-2 ring-primary/30'
    : 'border-ld bg-white dark:bg-dark text-ld hover:border-primary/40',
  'p-3.5 rounded-xl border-2 text-center cursor-pointer transition-all flex flex-col items-center justify-center gap-1.5 relative overflow-hidden'
]

/**
 * Resolves category button classes in the Shield permissions sidebar.
 *
 * @param {boolean} selected Selection flag
 * @returns {Array<string>}
 */
export const getShieldCatBtnCls = (selected) => [
  selected
    ? 'border-primary bg-lightprimary text-primary font-bold shadow-xs ring-1 ring-primary/30'
    : 'border-transparent text-ld hover:bg-white dark:hover:bg-darkgray/50',
  'w-full p-2.5 rounded-xl border text-left text-xs transition-all flex items-center justify-between gap-2 cursor-pointer'
]

/**
 * Resolves localized `App.audit.*` translation key for an audit action.
 *
 * @param {string} act Audit action name
 * @returns {string}
 */
export function resolveAuditActionKey(act) {
  const key = String(act || 'update').toLowerCase()
  const map = {
    create: 'App.audit.act_create',
    update: 'App.audit.act_update',
    delete: 'App.audit.act_delete',
    restore: 'App.audit.act_restore',
    purge: 'App.audit.act_purge'
  }
  return map[key] || 'App.audit.act_update'
}

/**
 * Resolves the initial permission category tab for UserMngEdit from URL query and category map.
 *
 * @param {string}              urlCat     Raw `cat` URL parameter
 * @param {Record<string, any>} permGroups Grouped permission definitions
 * @returns {string}
 */
export function resolveInitialEditCategory(urlCat, permGroups) {
  const cleanCat = String(urlCat || '').trim()
  if (cleanCat === 'direct' || cleanCat === '__direct__') {
    return '__direct__'
  }
  if (cleanCat && permGroups && permGroups[cleanCat]) {
    return cleanCat
  }
  const keys = Object.keys(permGroups || {})
  return keys.length > 0 ? keys[0] : 'usermng'
}

/**
 * Extracts a readable error message from a UserMng API JSON payload.
 *
 * @param {Record<string, any>|null|undefined} payload         Parsed JSON response body
 * @param {string}                              fallbackMessage Localized fallback message
 * @returns {string}
 */
export function extractUserMngErrorMessage(payload, fallbackMessage) {
  if (payload && payload.errors && typeof payload.errors === 'object') {
    const joined = Object.values(payload.errors).filter(Boolean).join(' ')
    if (joined) {
      return joined
    }
  }
  if (payload && payload.message) {
    return String(payload.message)
  }
  return String(fallbackMessage || '')
}

/**
 * Resolves permission label classes in the Shield permissions grid.
 *
 * @param {boolean} isActive    Active permission state
 * @param {boolean} isInherited Inherited from group flag
 * @returns {Array<string>}
 */
export const getShieldPermLabelCls = (isActive, isInherited) => [
  isActive
    ? 'border-primary/70 bg-lightprimary/70 ring-1 ring-primary/30'
    : 'border-ld bg-white dark:bg-dark hover:border-primary/40',
  isInherited ? 'cursor-default' : 'cursor-pointer',
  'flex items-start gap-3 p-3 rounded-xl border transition-all'
]
