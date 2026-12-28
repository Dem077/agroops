export const roles = ['production', 'operations', 'sales']
export const departmentKeys = { production: 'warehouse', operations: 'operations', sales: 'sales' }
export const departmentTitles = { production: 'Production', operations: 'Operations', sales: 'Sales' }
export function collectionFor(base, role) {
  return `${base}_${role}`
}
export function canEdit(userId, role) {
  return userId === 'admin' || (roles.some((department) => department === role) && userId === role)
}
export function handoverOwner(row) {
  const name = String(row[0] ?? '').trim().toLowerCase()
  return name === 'warehouse' ? 'production' : roles.find((role) => role === name)
}
export function splitLegacyBoard(board) {
  const parts = {}
  for (const role of roles) {
    const key = departmentKeys[role]
    if (!board[key]) throw new Error(`Saved board is missing ${key}`)
    parts[role] = structuredClone(board[key])
    parts[role].handoverRows = (board.handovers?.rows ?? []).filter((row) => handoverOwner(row) === role)
  }
  for (const key of ['inventory', 'disposal', 'cleaning']) {
    if (!parts.operations.tables[key] && parts.production.tables[key]) parts.operations.tables[key] = parts.production.tables[key]
    delete parts.production.tables[key]
  }
  parts.operations.countedAt ??= parts.production.countedAt ?? ''
  parts.meta = { site: board.site ?? '', dutyLead: board.dutyLead ?? '', handoverRows: (board.handovers?.rows ?? []).filter((row) => !handoverOwner(row)) }
  return parts
}
