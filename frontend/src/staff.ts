export function parseStaff(text: string): string[] {
  const seen = new Set<string>()
  return text.split('\n').map((name) => name.trim()).filter((name) => {
    const key = name.toLowerCase()
    if (!name || seen.has(key)) return false
    seen.add(key)
    return true
  })
}

export function includeStaff(rows: string[][], names: string[], columns: number): string[][] {
  const result = rows.map((row) => [...row])
  for (const name of names) {
    if (result.some((row) => row[0]?.trim().toLowerCase() === name.toLowerCase())) continue
    const empty = result.findIndex((row) => row.every((cell) => !cell.trim()))
    const row = Array.from({ length: columns }, (_, index) => index === 0 ? name : '')
    if (empty >= 0) result[empty] = row
    else result.push(row)
  }
  return result
}
