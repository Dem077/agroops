export function forecastDates(date: string): string[] {
  return Array.from({ length: 7 }, (_, index) => {
    const day = new Date(`${date}T12:00:00`)
    day.setDate(day.getDate() + index)
    return `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}-${String(day.getDate()).padStart(2, '0')}`
  })
}
export function scheduledDate(row: string[]): string {
  return (row[4] || row[3] || '').slice(0, 10)
}
