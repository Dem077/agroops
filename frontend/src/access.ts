export const roles = ['production', 'operations', 'sales'] as const
export type AccountRole = (typeof roles)[number]
export const departmentKeys = { production: 'warehouse', operations: 'operations', sales: 'sales' } as const
export const departmentTitles = { production: 'Production', operations: 'Operations', sales: 'Sales' } as const
export const roleFor = (id: 'warehouse' | 'operations' | 'sales'): AccountRole => id === 'warehouse' ? 'production' : id
export const collectionFor = (base: string, role: AccountRole | 'meta') => `${base}_${role}`
export const canEdit = (userId: string, role: AccountRole | 'meta') => userId === 'admin' || (roles.some((department) => department === role) && userId === role)
export function handoverOwner(row: string[]): AccountRole | undefined {
  const name = (row[0] ?? '').trim().toLowerCase()
  return name === 'warehouse' ? 'production' : roles.find((role) => role === name)
}
