/**
 * Pure UI helper functions shared by RoleMng Vue 3 views (`app/Modules/RoleMng/Frontend/utils/rolemngHelpers.js`).
 */

/**
 * Normalizes a requested URL tab query value into one of the three valid RoleMng tabs.
 *
 * @param {string|null|undefined} tab Raw `?tab=` parameter value
 * @returns {'matrix'|'direct'|'audit'}
 */
export const normalizeRoleMngTab = (tab) => {
  if (tab === 'direct') {
    return 'direct'
  }
  if (tab === 'audit') {
    return 'audit'
  }
  return 'matrix'
}

/**
 * Resolves a PrimeIcons v8 icon class for a Shield role group key.
 *
 * @param {string} name Shield group key
 * @returns {string}
 */
export const getGroupIcon = (name) => {
  const key = String(name || '').toLocaleLowerCase('tr')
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
 * Resolves a PrimeIcons v8 icon class for a permission category using manifest metadata first.
 *
 * @param {string}              category     Module permission scope prefix
 * @param {Record<string, any>} categoryMeta Server-resolved category icon/label metadata
 * @returns {string}
 */
export const getCategoryIcon = (category, categoryMeta) => {
  if (categoryMeta && categoryMeta[category] && categoryMeta[category].icon) {
    return categoryMeta[category].icon
  }
  const key = String(category || '').toLocaleLowerCase('tr')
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
 * Formats a permission category heading by combining its localized label and uppercase scope key.
 *
 * @param {string}              cat          Module permission scope prefix
 * @param {Record<string, any>} categoryMeta Server-resolved category icon/label metadata
 * @returns {string}
 */
export const formatCategoryName = (cat, categoryMeta) => {
  if (!cat) {
    return ''
  }
  if (categoryMeta && categoryMeta[cat] && categoryMeta[cat].label) {
    return `${categoryMeta[cat].label} (${String(cat).toUpperCase()})`
  }
  return String(cat).toUpperCase()
}

/**
 * Compares two string permission lists for order-independent set equality.
 *
 * @param {Array<string>} listA First permission key list
 * @param {Array<string>} listB Second permission key list
 * @returns {boolean}
 */
export const arePermissionSetsEqual = (listA, listB) => {
  const normA = Array.from(new Set(Array.isArray(listA) ? listA.map(String) : [])).sort()
  const normB = Array.from(new Set(Array.isArray(listB) ? listB.map(String) : [])).sort()
  if (normA.length !== normB.length) {
    return false
  }
  return normA.every((val, idx) => val === normB[idx])
}

/**
 * Filters Shield role group descriptors by search query using Turkish locale case folding.
 *
 * @param {Array<Record<string, any>>} groups List of Shield group descriptors
 * @param {string}                     query  Raw search filter text
 * @returns {Array<Record<string, any>>}
 */
export const filterRoleGroups = (groups, query) => {
  const list = Array.isArray(groups) ? groups : []
  const q = String(query || '').toLocaleLowerCase('tr').trim()
  if (!q) {
    return list
  }
  return list.filter(
    (g) =>
      (g.title && String(g.title).toLocaleLowerCase('tr').includes(q)) ||
      (g.name && String(g.name).toLocaleLowerCase('tr').includes(q)) ||
      (g.description && String(g.description).toLocaleLowerCase('tr').includes(q))
  )
}

/**
 * Filters the permission groups dictionary by matching permission title, key, description, or category.
 *
 * @param {Record<string, Array<Record<string, any>>>} permissionGroups Categorized permission descriptors
 * @param {string}                                     query            Raw search filter text
 * @returns {Record<string, Array<Record<string, any>>>}
 */
export const filterPermissionGroupsMap = (permissionGroups, query) => {
  const source = permissionGroups && typeof permissionGroups === 'object' ? permissionGroups : {}
  const q = String(query || '').toLocaleLowerCase('tr').trim()
  if (!q) {
    return source
  }
  const result = {}
  Object.entries(source).forEach(([cat, perms]) => {
    const matching = (perms || []).filter(
      (p) =>
        (p.title && String(p.title).toLocaleLowerCase('tr').includes(q)) ||
        (p.name && String(p.name).toLocaleLowerCase('tr').includes(q)) ||
        (p.description && String(p.description).toLocaleLowerCase('tr').includes(q)) ||
        String(cat).toLocaleLowerCase('tr').includes(q)
    )
    if (matching.length > 0) {
      result[cat] = matching
    }
  })
  return result
}

/**
 * Filters direct permission user entries by search query and redundancy filter mode.
 *
 * @param {Array<Record<string, any>>} users Direct permission user entries
 * @param {string}                     query Raw search filter text
 * @param {'all'|'extra'|'redundant'}  mode  Redundancy filter mode
 * @returns {Array<Record<string, any>>}
 */
export const filterDirectUsersList = (users, query, mode) => {
  const list = Array.isArray(users) ? users : []
  const q = String(query || '').toLocaleLowerCase('tr').trim()
  const activeMode = mode || 'all'

  return list
    .map((u) => {
      let perms = Array.isArray(u.permissions) ? u.permissions : []
      if (activeMode === 'extra') {
        perms = perms.filter((p) => !p.redundant)
      } else if (activeMode === 'redundant') {
        perms = perms.filter((p) => Boolean(p.redundant))
      }
      if (q) {
        const userMatch =
          (u.full_name && String(u.full_name).toLocaleLowerCase('tr').includes(q)) ||
          (u.username && String(u.username).toLocaleLowerCase('tr').includes(q)) ||
          (u.email && String(u.email).toLocaleLowerCase('tr').includes(q))
        if (!userMatch) {
          perms = perms.filter(
            (p) =>
              String(p.key).toLocaleLowerCase('tr').includes(q) ||
              (p.title && String(p.title).toLocaleLowerCase('tr').includes(q))
          )
        }
      }
      return perms.length > 0 ? { ...u, permissions: perms } : null
    })
    .filter(Boolean)
}

/**
 * Filters group member records inside the members modal by full name, username, or email.
 *
 * @param {Array<Record<string, any>>} members Group member descriptors
 * @param {string}                     query   Raw search filter text
 * @returns {Array<Record<string, any>>}
 */
export const filterGroupMembersList = (members, query) => {
  const list = Array.isArray(members) ? members : []
  const q = String(query || '').toLocaleLowerCase('tr').trim()
  if (!q) {
    return list
  }
  return list.filter(
    (m) =>
      (m.full_name && String(m.full_name).toLocaleLowerCase('tr').includes(q)) ||
      (m.username && String(m.username).toLocaleLowerCase('tr').includes(q)) ||
      (m.email && String(m.email).toLocaleLowerCase('tr').includes(q))
  )
}

/**
 * Counts how many permission entries within `perms` are currently included in `selected`.
 *
 * @param {Array<Record<string, any>>} perms    Category permission descriptors
 * @param {Array<string>}              selected Selected permission key list
 * @returns {number}
 */
export const countSelectedInCategory = (perms, selected) => {
  if (!Array.isArray(perms) || !Array.isArray(selected)) {
    return 0
  }
  return perms.filter((p) => selected.includes(p.name)).length
}

/**
 * Checks whether every permission entry in `perms` is present in `selected`.
 *
 * @param {Array<Record<string, any>>} perms    Category permission descriptors
 * @param {Array<string>}              selected Selected permission key list
 * @returns {boolean}
 */
export const areAllInCategorySelected = (perms, selected) => {
  return Array.isArray(perms) && perms.length > 0 && Array.isArray(selected) && perms.every((p) => selected.includes(p.name))
}

/**
 * Computes the next selected permissions array when toggling an entire category, preserving locked keys.
 *
 * @param {Array<Record<string, any>>} perms       Category permission descriptors
 * @param {Array<string>}              selected    Current selected permission keys
 * @param {Array<string>}              lockedPerms Mandatory locked permission keys
 * @returns {Array<string>}
 */
export const toggleCategorySelection = (perms, selected, lockedPerms = []) => {
  if (!Array.isArray(perms)) {
    return Array.isArray(selected) ? [...selected] : []
  }
  const current = Array.isArray(selected) ? selected : []
  const locked = Array.isArray(lockedPerms) ? lockedPerms : []
  const editableKeys = perms.filter((p) => !locked.includes(p.name)).map((p) => p.name)
  if (areAllInCategorySelected(perms, current)) {
    return current.filter((p) => !editableKeys.includes(p))
  }
  return Array.from(new Set([...current, ...perms.map((p) => p.name)]))
}

/**
 * Collects every permission key across all module categories.
 *
 * @param {Record<string, Array<Record<string, any>>>} permissionGroups Categorized permission descriptors
 * @returns {Array<string>}
 */
export const collectAllPermissionNames = (permissionGroups) => {
  const all = []
  Object.values(permissionGroups || {}).forEach((perms) => {
    ;(perms || []).forEach((p) => all.push(p.name))
  })
  return Array.from(new Set(all))
}

