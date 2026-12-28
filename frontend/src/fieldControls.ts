export type FieldControl = {
  type?: 'text' | 'number' | 'date' | 'time' | 'datetime-local'
  options?: { value: string; label: string }[]
  placeholder?: string
  min?: number
}
const options = (values: string[]) => values.map((value) => ({ value, label: value }))

export function fieldControl(header: string, tableLabel: string): FieldControl {
  if (header === 'Att.') return { options: [
    { value: 'P', label: 'P · Present' }, { value: 'L', label: 'L · Leave' },
    { value: 'S', label: 'S · Sick' }, { value: 'O', label: 'O · Off' },
    { value: 'A', label: 'A · Absent' },
  ] }
  if (header === 'Department') return { options: options(['Production', 'Operations', 'Sales']) }
  if (header === 'Payment status') return { options: options(['Pending', 'Part paid', 'Paid']) }
  if (header === 'Status') return { options: options(tableLabel === 'Purchase requests'
    ? ['Requested', 'Approved', 'Ordered', 'Received'] : ['To do', 'Doing', 'Done', 'Hold']) }
  if (header === 'Outcome') return { options: options(['Ordered', 'Follow-up', 'No answer', 'Lost']) }
  if (header === 'Harvest date' || header === 'Due date') return { type: 'date' }
  if (header === 'Arrival date + time') return { type: 'datetime-local' }
  if (['Time', 'Due time', 'Contact time'].includes(header)) return { type: 'time' }
  if (header === 'Qty' || header === 'kg' || /\bkg$/.test(header)) return {
    type: 'number', placeholder: '0', ...(header === 'Adjust ± kg' ? {} : { min: 0 }),
  }
  const placeholders: Record<string, string> = {
    'Staff name': 'Enter name', 'Confirmed by': 'Enter name', 'Assigned to': 'Enter name',
    'Approved by': 'Enter name', 'Requested by': 'Enter name', 'Owner': 'Enter name',
    'Responsible person': 'Enter name', 'Reason': 'Enter reason', 'Done / time': 'e.g. Done 14:00',
    'Task / job ref.': 'Enter task or reference', 'Crop': 'Enter crop', 'Area / task': 'Enter area or task',
  }
  return { type: 'text', placeholder: placeholders[header] ?? 'Enter details' }
}

// Keep older free-text entries visible until the user replaces or clears them.
export function compatibleInputType(type: FieldControl['type'], value: string) {
  if (!value) return type ?? 'text'
  if (type === 'number' && !/^-?(?:\d+\.?\d*|\.\d+)$/.test(value)) return 'text'
  if (type === 'date' && !/^\d{4}-\d{2}-\d{2}$/.test(value)) return 'text'
  if (type === 'time' && !/^\d{2}:\d{2}(?::\d{2})?$/.test(value)) return 'text'
  if (type === 'datetime-local' && !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?$/.test(value)) return 'text'
  return type ?? 'text'
}
