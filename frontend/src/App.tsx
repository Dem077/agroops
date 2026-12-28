import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react'
import {
  Account,
  AppwriteException,
  Client,
  Databases,
} from 'appwrite'
import './App.css'
import { forecastDates, scheduledDate } from './forecast'
import { canEdit, collectionFor, departmentKeys, departmentTitles, handoverOwner, roleFor, roles, type AccountRole } from './access'
import { includeStaff, parseStaff } from './staff'
import { compatibleInputType, fieldControl } from './fieldControls'

type Table = { headers: string[]; rows: string[][] }
type Department = { roster: Table; tables: Record<string, Table>; metrics?: string[]; countedAt?: string }
type Board = {
  date: string
  site: string
  dutyLead: string
  warehouse: Department
  operations: Department
  sales: Department
  handovers: Table
}
type Status = 'loading' | 'saved' | 'saving' | 'offline' | 'error'

const endpoint = import.meta.env.VITE_APPWRITE_ENDPOINT
const projectId = import.meta.env.VITE_APPWRITE_PROJECT_ID
const databaseId = import.meta.env.VITE_APPWRITE_DATABASE_ID
const collectionId = import.meta.env.VITE_APPWRITE_COLLECTION_ID
const appwriteReady = Boolean(endpoint && projectId && databaseId && collectionId)
const client = new Client()
if (appwriteReady) client.setEndpoint(endpoint).setProject(projectId)
const account = new Account(client)
const databases = new Databases(client)

const days = ['08–09', '09–10', '10–11', '11–12', '12–13', '13–14', '14–15']
const rosterHeaders = ['Staff name', 'Att.', ...days]
const localDate = () => {
  const now = new Date()
  return new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 10)
}
const emptyRows = (headers: string[], count: number): string[][] =>
  Array.from({ length: count }, () => headers.map(() => ''))
const table = (headers: string[], count: number): Table => ({
  headers,
  rows: emptyRows(headers, count),
})
const department = (
  tables: Record<string, Table>,
  rosterCount = 6,
  metrics?: string[],
): Department => ({ roster: table(rosterHeaders, rosterCount), tables, metrics })

function createBoard(date = localDate()): Board {
  return {
    date,
    site: '',
    dutyLead: '',
    warehouse: department({
      forecast: table(['Island / farmer', 'Crop', 'Est. kg', 'Harvest date', 'Arrival date + time', 'Confirmed by'], 4),
    }),
    operations: {
      ...department({
        inventory: table(['Crop', 'Opening kg', 'Received kg', 'Dispatched kg', 'Disposed kg', 'Adjust ± kg', 'Closing kg'], 4),
        disposal: table(['Crop / lot ref.', 'kg', 'Reason', 'Approved by'], 3),
        cleaning: table(['Area / task', 'Assigned to', 'Due time', 'Done / time'], 3),
        logistics: table(['Time', 'Task / job ref.', 'From → To', 'Lead / crew', 'Vessel / vehicle', 'Status'], 5),
        purchases: table(['PR no. / item', 'Qty', 'Needed by', 'Requested by', 'Status'], 4),
        payments: table(['Farmer / invoice ref.', 'Due date', 'Payment status', 'Finance confirmed by / ref.'], 4),
      }),
      countedAt: '',
    },
    sales: department({
      orders: table(['Customer / order ref.', 'Crop / qty (kg)', 'Dispatch by', 'Owner', 'Status'], 4),
      contacts: table(['Customer', 'Contact time', 'Outcome', 'Next action / loss reason', 'Owner', 'Due'], 5),
    }, 6, ['', '', '', '', '', '']),
    handovers: table(['Department', 'Unfinished item / next action', 'Responsible person', 'Due / next update', 'Status'], 2),
  }
}

const attendanceLabels = ['Present (P)', 'Leave (L)', 'Sick (S)', 'Off (O)', 'Absent (A)']
const departments = [
  { id: 'warehouse', number: '01', title: 'Production', strapline: 'Harvest · receive · forecast', color: 'warehouse' },
  { id: 'operations', number: '02', title: 'Operations', strapline: 'Stock · maintain · coordinate', color: 'operations' },
  { id: 'sales', number: '03', title: 'Sales', strapline: 'Sell · contact · retain', color: 'sales' },
] as const
type DepartmentId = (typeof departments)[number]['id']

const modules: Record<DepartmentId, { id: string; title: string; note?: string }[]> = {
  warehouse: [
    { id: 'forecast', title: 'Seven-day harvest / arrivals schedule' },
  ],
  operations: [
    { id: 'inventory', title: 'Inventory update', note: 'Counted at' },
    { id: 'disposal', title: 'Daily crop disposal' },
    { id: 'cleaning', title: 'Warehouse cleaning duty' },
    { id: 'logistics', title: 'Loading / unloading / logistics' },
    { id: 'purchases', title: 'Purchase requests' },
    { id: 'payments', title: 'Farmer payment follow-up' },
  ],
  sales: [
    { id: 'metrics', title: "Today's sales summary" },
    { id: 'orders', title: 'Sales / order schedule' },
    { id: 'contacts', title: 'Customer contacts / lost customers' },
  ],
}

const moduleNotes: Record<string, string> = {
  inventory: 'Closing = Opening + Received − Dispatched − Disposed ± Adjustments',
  disposal: 'Count disposal once in stock. Record any adjustment against a reference.',
  purchases: 'PR: Requested / Approved / Ordered / Received.',
  payments: 'Payment: Pending / Part paid / Paid.',
  contacts: 'Outcome: Ordered / Follow-up / No answer / Lost. For Lost, write the reason.',
}

function attendanceCounts(roster: Table) {
  const counts = [0, 0, 0, 0, 0]
  let total = 0
  for (const row of roster.rows) {
    if (!row[0]?.trim()) continue
    total += 1
    const index = ['P', 'L', 'S', 'O', 'A'].indexOf(row[1]?.trim().toUpperCase())
    if (index >= 0) counts[index] += 1
  }
  return { total, counts }
}

function Login({ onLogin }: { onLogin: (username: string, password: string) => Promise<void> }) {
  const [username, setUsername] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')
    setBusy(true)
    try {
      await onLogin(username, password)
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Sign in failed. Check your details and try again.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <main className="login-shell">
      <section className="login-card">
        <Brand />
        <p className="eyebrow">DAILY OPERATIONS</p>
        <h1>Welcome back</h1>
        <p className="login-copy">Sign in with your admin or department account to update today’s whiteboard.</p>
        {!appwriteReady && (
          <div className="notice" role="alert">
            Appwrite is not configured. Set the VITE_APPWRITE endpoint, project, database, and collection values before signing in.
          </div>
        )}
        <form onSubmit={submit}>
          <label>
            Username
            <input autoComplete="username" value={username} onChange={(event) => setUsername(event.target.value)} placeholder="e.g. production" required />
          </label>
          <label>
            Password
            <span className="password-field">
              <input autoComplete="current-password" type={showPassword ? 'text' : 'password'} value={password} onChange={(event) => setPassword(event.target.value)} required />
              <button type="button" className="password-toggle" aria-label={showPassword ? 'Hide password' : 'Show password'} aria-pressed={showPassword} onClick={() => setShowPassword((visible) => !visible)}>
                {showPassword ? 'Hide' : 'Show'}
              </button>
            </span>
          </label>
          {error && <p className="form-error" role="alert">{error}</p>}
          <button className="primary-button" disabled={!appwriteReady || busy}>
            {busy ? 'Signing in…' : 'Sign in'}
          </button>
        </form>
        <p className="login-foot">Local company workspace <span>·</span> Appwrite secured</p>
      </section>
    </main>
  )
}

function Brand() {
  return (
    <div className="brand">
      <img className="brand-logo" src="/agro-logo.svg" alt="Agro National" />
    </div>
  )
}

function EditableTable({
  value,
  onChange,
  label,
  className = '',
  staffNames,
  readOnly = false,
  fixedDepartment,
  onRemoveRow,
}: {
  value: Table
  onChange: (next: Table) => void
  label: string
  className?: string
  staffNames?: string[]
  readOnly?: boolean
  fixedDepartment?: string
  onRemoveRow?: (rowIndex: number) => void
}) {
  function updateCell(rowIndex: number, columnIndex: number, text: string) {
    if (readOnly || (fixedDepartment && value.headers[columnIndex] === 'Department')) return
    const rows = value.rows.map((row, index) =>
      index === rowIndex ? row.map((cell, col) => (col === columnIndex ? text : cell)) : row,
    )
    onChange({ ...value, rows })
  }

  return (
    <div className={`table-scroll ${className}`}>
      <table aria-label={label}>
        <thead><tr>{value.headers.map((header, index) => <th key={`${header}-${index}`}>{header}</th>)}{onRemoveRow && <th className="row-action-heading" aria-label="Remove arrival" />}</tr></thead>
        <tbody>
          {value.rows.map((row, rowIndex) => (
            <tr key={rowIndex}>
              {value.headers.map((header, columnIndex) => {
                const control = header === 'Staff name' && staffNames?.length
                  ? { options: staffNames.map((name) => ({ value: name, label: name })) }
                  : fieldControl(header, label)
                const text = row[columnIndex] ?? ''
                const accessibleLabel = `${label}, row ${rowIndex + 1}, ${header}`
                return (
                  <td key={`${header}-${columnIndex}`}>
                    {control.options ? (
                      <select disabled={readOnly || Boolean(fixedDepartment && header === 'Department')} aria-label={accessibleLabel} title={control.options.find((option) => option.value === text)?.label ?? (text || 'Select an option')} value={text} onChange={(event) => updateCell(rowIndex, columnIndex, event.target.value)}>
                        <option value="">{header === 'Att.' ? '—' : 'Select…'}</option>
                        {text && !control.options.some((option) => option.value === text) && <option value={text}>{text}</option>}
                        {control.options.map((option) => <option key={option.value} value={option.value}>{header === 'Att.' ? option.value : option.label}</option>)}
                      </select>
                    ) : (
                      <input readOnly={readOnly} aria-label={accessibleLabel} title={text || header}
                        type={compatibleInputType(control.type, text)}
                        inputMode={control.type === 'number' ? 'decimal' : undefined}
                        min={control.min} step={control.type === 'number' ? 'any' : undefined}
                        placeholder={control.placeholder} value={text}
                        onChange={(event) => updateCell(rowIndex, columnIndex, event.target.value)} spellCheck={false} />
                    )}
                  </td>
                )
              })}
              {onRemoveRow && <td className="row-action"><button type="button" aria-label={`Remove ${label}, row ${rowIndex + 1}`} onClick={() => onRemoveRow(rowIndex)}>×</button></td>}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

function ForecastSchedule({ date, value, onChange, readOnly }: { date: string; value: Table; onChange: (next: Table) => void; readOnly: boolean }) {
  const dates = forecastDates(date)
  const entered = value.rows.map((row, index) => ({ row, index })).filter(({ row }) => row.some((cell) => cell.trim()))
  const other = entered.filter(({ row }) => !dates.includes(scheduledDate(row)))
  function editRows(indices: number[], rows: string[][], day?: string) {
    if (readOnly) return
    const next = value.rows.map((row) => [...row])
    rows.forEach((row, index) => {
      const entry = [...row]
      if (day && !entry[4]) entry[4] = `${day}T08:00`
      if (indices[index] !== undefined) next[indices[index]] = entry
      else {
        const empty = next.findIndex((candidate) => candidate.every((cell) => !cell.trim()))
        if (empty >= 0) next[empty] = entry
        else next.push(entry)
      }
    })
    onChange({ ...value, rows: next })
  }
  return <section className="module forecast-schedule">
    <ModuleHeading title="Seven-day harvest / arrivals schedule" note={`${dates[0]} → ${dates[6]}`} />
    <div className="forecast-days">
      {dates.map((day) => {
        const matches = entered.filter(({ row }) => scheduledDate(row) === day)
        const total = matches.reduce((sum, { row }) => sum + (Number(row[2]) || 0), 0)
        const dayLabel = new Date(`${day}T12:00:00`).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' })
        return <div className="forecast-day" key={day}>
          <div className="forecast-day-heading"><strong>{dayLabel}</strong><span>{matches.length} arrivals · {total.toLocaleString()} kg</span>
            {!readOnly && <button type="button" className="forecast-add" aria-label={`Add arrival for ${day}`} onClick={() => editRows([], [value.headers.map((_, index) => index === 4 ? `${day}T08:00` : '')], day)}>+ Add arrival</button>}
          </div>
          {matches.length ? <EditableTable value={{ ...value, rows: matches.map(({ row }) => row) }} readOnly={readOnly} label={`Arrivals ${day}`} onRemoveRow={readOnly ? undefined : (rowIndex) => onChange({ ...value, rows: value.rows.filter((_, index) => index !== matches[rowIndex].index) })} onChange={(next) => editRows(matches.map(({ index }) => index), next.rows, day)} /> : <p className="forecast-empty">No arrivals scheduled</p>}
        </div>
      })}
    </div>
    {other.length > 0 && <div className="forecast-other"><ModuleHeading title="Unscheduled / outside these seven days" /><EditableTable value={{ ...value, rows: other.map(({ row }) => row) }} readOnly={readOnly} label="Unscheduled or other arrivals" onRemoveRow={readOnly ? undefined : (rowIndex) => onChange({ ...value, rows: value.rows.filter((_, index) => index !== other[rowIndex].index) })} onChange={(next) => editRows(other.map(({ index }) => index), next.rows)} /></div>}
    <p className="module-note">Seven days from the board date. Arrivals appear under their arrival date; harvest date is used when no arrival date is entered. Set the arrival date to move an entry.</p>
  </section>
}

function Module({
  id,
  title,
  note,
  value,
  onChange,
  noteValue,
  onNoteChange,
  departmentId,
  boardDate,
  readOnly = false,
}: {
  id: string
  title: string
  note?: string
  value: Table | undefined
  onChange: (next: Table) => void
  noteValue?: string
  onNoteChange?: (next: string) => void
  departmentId: DepartmentId
  boardDate: string
  readOnly?: boolean
}) {
  if (id === 'forecast' && value) return <ForecastSchedule date={boardDate} value={value} onChange={onChange} readOnly={readOnly} />
  if (id === 'metrics') {
    const sales = value
    return (
      <section className="module" id={`${departmentId}-${id}`}>
        <ModuleHeading title={title} />
        <div className="metrics-grid">
          {['Sales value · MVR', 'Quantity sold · kg', 'Buying customers', 'Orders', 'Customers contacted', 'Lost customers'].map((label, index) => (
            <label className="metric-card" key={label}>
              <span>{label}</span>
              {index === 2 || index === 4 || index === 5 ? <small>{index === 5 ? 'Record the reason below' : 'Unique customers today'}</small> : null}
              <input
                aria-label={label}
                readOnly={readOnly}
                type={compatibleInputType('number', sales?.rows[0]?.[index] ?? '')}
                inputMode="decimal" min="0" step={index < 2 ? 'any' : '1'} placeholder="0"
                value={sales?.rows[0]?.[index] ?? ''}
                onChange={(event) => {
                  const rows = sales?.rows ?? [[]]
                  const current = rows[0] ?? []
                  const next = [...current]
                  next[index] = event.target.value
                  onChange({ headers: sales?.headers ?? [], rows: [next] })
                }}
              />
            </label>
          ))}
        </div>
      </section>
    )
  }
  if (!value) return null
  return (
    <section className="module" id={`${departmentId}-${id}`}>
      {id === 'inventory' ? (
        <div className="module-heading">
          <h3>{title}</h3>
          <label className="counted-at">Counted at
            <input readOnly={readOnly} type={compatibleInputType('time', noteValue ?? '')} value={noteValue ?? ''} onChange={(event) => onNoteChange?.(event.target.value)} aria-label="Inventory counted at" />
          </label>
        </div>
      ) : <ModuleHeading title={title} note={note} />}
      <EditableTable value={value} onChange={onChange} label={title} readOnly={readOnly} />
      {moduleNotes[id] && <p className="module-note">{moduleNotes[id]}</p>}
    </section>
  )
}

function ModuleHeading({ title, note }: { title: string; note?: string }) {
  return <div className="module-heading"><h3>{title}</h3>{note && <span>{note}</span>}</div>
}

type StaffLists = Record<DepartmentId, string[]>
const emptyStaff = (): StaffLists => ({ warehouse: [], operations: [], sales: [] })
const staffDocumentId = 'staff'

function StaffEditor({ names, title, onSave }: { names: string[]; title: string; onSave: (names: string[]) => Promise<void> }) {
  const [text, setText] = useState(names.join('\n'))
  const [saving, setSaving] = useState(false)
  const [message, setMessage] = useState('')
  async function save() {
    setSaving(true)
    setMessage('')
    try { await onSave(parseStaff(text)); setMessage('Staff list saved') }
    catch (error) { setMessage(error instanceof Error ? error.message : 'Unable to save staff') }
    finally { setSaving(false) }
  }
  return <details className="staff-editor">
    <summary>Manage {title} staff</summary>
    <label>One staff name per line<textarea aria-label={`${title} staff list`} value={text} onChange={(event) => setText(event.target.value)} rows={5} placeholder="Enter staff names, one per line" /></label>
    <p>Saved names appear on daily attendance boards. Removing a name keeps existing daily entries.</p>
    <button type="button" className="logout-button" disabled={saving} onClick={save}>{saving ? 'Saving…' : 'Save staff'}</button>
    <span role="status">{message}</span>
  </details>
}

function Dashboard({
  user,
  onLogout,
}: {
  user: { $id: string; name: string; email: string }
  onLogout: () => Promise<void>
}) {
  const [tvMode, setTvMode] = useState(() => new URLSearchParams(window.location.search).get('tv') === '1')
  const [tvScale, setTvScale] = useState(1)
  const boardElement = useRef<HTMLElement>(null)

  useEffect(() => {
    if (!tvMode || !boardElement.current) return
    const element = boardElement.current
    const fit = () => setTvScale(Math.min(
      window.innerWidth / Math.max(1920, element.scrollWidth),
      window.innerHeight / Math.max(1, element.offsetHeight),
    ))
    const observer = new ResizeObserver(fit)
    observer.observe(element)
    window.addEventListener('resize', fit)
    fit()
    return () => { observer.disconnect(); window.removeEventListener('resize', fit) }
  }, [tvMode])

  const [staffLists, setStaffLists] = useState<StaffLists>(emptyStaff)
  const [staffReady, setStaffReady] = useState(false)
  const [staffError, setStaffError] = useState('')
  const staffRef = useRef<StaffLists>(emptyStaff())

  useEffect(() => {
    let active = true
    Promise.all(departments.map(async ({ id }) => {
      try {
        const document = await databases.getDocument(databaseId, collectionFor(collectionId, roleFor(id)), staffDocumentId)
        const names: unknown = JSON.parse(String(document.payload))
        if (!Array.isArray(names) || !names.every((name) => typeof name === 'string')) throw new Error('Invalid saved staff list')
        return [id, parseStaff(names.join('\n'))] as const
      } catch (error) {
        if (error instanceof AppwriteException && error.code === 404) return [id, []] as const
        throw error
      }
    })).then((entries) => {
      if (!active) return
      const lists = Object.fromEntries(entries) as StaffLists
      staffRef.current = lists
      setStaffLists(lists)
      setStaffReady(true)
    }).catch((error: unknown) => { if (active) setStaffError(error instanceof Error ? error.message : 'Could not load staff lists') })
    return () => { active = false }
  }, [])

  const [board, setBoard] = useState<Board>(() => createBoard())
  const currentBoard = useRef(board)
  useLayoutEffect(() => { currentBoard.current = board }, [board])
  const [loadedDate, setLoadedDate] = useState<string | null>(null)
  const [dirty, setDirty] = useState(false)
  const dirtyScopes = useRef(new Set<AccountRole | 'meta'>())
  const editRevision = useRef(0)
  const [status, setStatus] = useState<Status>('loading')
  const [saveError, setSaveError] = useState('')
  const [updatedAt, setUpdatedAt] = useState('')
  const [logoutError, setLogoutError] = useState('')
  const boardId = board.date

  useEffect(() => {
    if (!staffReady) return
    let active = true
    const requestedDate = boardId
    function withStaff(next: Board) {
      for (const { id } of departments) next[id] = { ...next[id], roster: { ...next[id].roster, rows: includeStaff(next[id].roster.rows, staffRef.current[id], next[id].roster.headers.length) } }
      return next
    }
    Promise.all([...roles, 'meta' as const].map(async (role) => {
      try {
        const document = await databases.getDocument(databaseId, collectionFor(collectionId, role), requestedDate)
        return { role, payload: JSON.parse(String(document.payload)), updatedAt: document.$updatedAt }
      } catch (error) {
        if (error instanceof AppwriteException && error.code === 404) return { role, payload: null, updatedAt: '' }
        throw error
      }
    })).then((documents) => {
      if (!active) return
      const next = createBoard(requestedDate)
      const handoverRows: string[][] = []
      for (const { role, payload } of documents) {
        if (!payload) continue
        if (role === 'meta') { next.site = payload.site ?? ''; next.dutyLead = payload.dutyLead ?? '' }
        else { const key = departmentKeys[role]; next[key] = { ...next[key], ...payload } }
        handoverRows.push(...(payload.handoverRows ?? []).map((row: string[]) => role === 'meta' ? row : [departmentTitles[role], ...row.slice(1)]))
      }
      next.handovers.rows = handoverRows.length ? handoverRows : next.handovers.rows
      setBoard(withStaff(next))
      dirtyScopes.current.clear()
      setDirty(false)
      setUpdatedAt(documents.map((document) => document.updatedAt).sort().at(-1) ?? '')
      setStatus('saved')
      setLoadedDate(requestedDate)
      setSaveError('')
    }).catch((cause: unknown) => {
      if (!active) return
      setStatus('error')
      setSaveError(cause instanceof Error ? cause.message : 'Could not load this day’s board.')
    })
    return () => { active = false }
  }, [boardId, staffReady])

  useEffect(() => {
    if (loadedDate !== boardId || !dirty) return
    const timer = window.setTimeout(async () => {
      const revision = editRevision.current
      try {
        for (const role of [...dirtyScopes.current]) {
          if (!canEdit(user.$id, role)) throw new Error('You can only update your own department.')
          const handoverRows = board.handovers.rows.filter((row) => role === 'meta' ? !handoverOwner(row) : handoverOwner(row) === role)
          const payload = JSON.stringify(role === 'meta'
            ? { site: board.site, dutyLead: board.dutyLead, handoverRows }
            : { ...board[departmentKeys[role]], handoverRows })
          const target = collectionFor(collectionId, role)
          let saved
          try { saved = await databases.updateDocument(databaseId, target, boardId, { payload }) }
          catch (cause) {
            if (!(cause instanceof AppwriteException) || cause.code !== 404) throw cause
            saved = await databases.createDocument(databaseId, target, boardId, { payload }, [])
          }
          setUpdatedAt(saved.$updatedAt)
        }
        if (editRevision.current === revision) { dirtyScopes.current.clear(); setDirty(false) }
        setStatus('saved')
        setSaveError('')
      } catch (cause) {
        setStatus('error')
        setSaveError(cause instanceof Error ? cause.message : 'Could not save changes.')
      }
    }, 600)
    return () => window.clearTimeout(timer)
  }, [board, boardId, dirty, loadedDate, user.$id])

  const updateBoard = useCallback((update: (current: Board) => Board) => {
    const current = currentBoard.current
    const next = update(current)
    const changed = new Set<AccountRole | 'meta'>()
    for (const role of roles) {
      const key = departmentKeys[role]
      if (next[key] !== current[key] || JSON.stringify(next.handovers.rows.filter((row) => handoverOwner(row) === role)) !== JSON.stringify(current.handovers.rows.filter((row) => handoverOwner(row) === role))) changed.add(role)
    }
    if (next.site !== current.site || next.dutyLead !== current.dutyLead || JSON.stringify(next.handovers.rows.filter((row) => !handoverOwner(row))) !== JSON.stringify(current.handovers.rows.filter((row) => !handoverOwner(row)))) changed.add('meta')
    if ([...changed].some((role) => !canEdit(user.$id, role))) return
    for (const role of changed) dirtyScopes.current.add(role)
    if (changed.size) { editRevision.current++; setDirty(true) }
    currentBoard.current = next
    setBoard(next)
  }, [user.$id])

  async function saveStaff(id: DepartmentId, names: string[]) {
    const role = roleFor(id)
    if (!canEdit(user.$id, role)) throw new Error('You can only manage your own department staff.')
    const target = collectionFor(collectionId, role)
    const payload = JSON.stringify(names)
    try {
      await databases.updateDocument(databaseId, target, staffDocumentId, { payload })
    } catch (error) {
      if (!(error instanceof AppwriteException) || error.code !== 404) throw error
      await databases.createDocument(databaseId, target, staffDocumentId, { payload }, [])
    }
    const lists = { ...staffRef.current, [id]: names }
    staffRef.current = lists
    setStaffLists(lists)
    updateBoard((current) => ({ ...current, [id]: { ...current[id], roster: { ...current[id].roster, rows: includeStaff(current[id].roster.rows, names, current[id].roster.headers.length) } } }))
  }

  async function logout() {
    try {
      await onLogout()
    } catch (cause) {
      setLogoutError(cause instanceof Error ? cause.message : 'Could not sign out.')
    }
  }

  const visibleStatus = loadedDate !== boardId ? 'loading' : dirty ? 'saving' : status

  return (
    <div className={tvMode ? "tv-stage" : undefined}>
    <main ref={boardElement} className={`app-shell${tvMode ? ' tv-board' : ''}`} style={tvMode ? { zoom: tvScale } : undefined}>
      <div className="top-line" />
      <header className="page-header">
        <div className="identity">
          <Brand />
          <div>
            <p className="eyebrow">AGRONAT · DAILY OPERATIONS</p>
            <h1>Daily activity whiteboard</h1>
            <p className="subtitle">Production <span>/</span> Operations <span>/</span> Sales</p>
          </div>
        </div>
        <div className="header-right">
          <div className="board-meta">
            <label>Date<input disabled={dirty} type="date" value={board.date} onChange={(event) => {
              const date = event.target.value
              if (date && !dirty) { setBoard((current) => ({ ...current, date })); setLoadedDate(null) }
            }} /></label>
            <label>Site<input readOnly={user.$id !== 'admin' || loadedDate !== boardId} value={board.site} onChange={(event) => updateBoard((current) => ({ ...current, site: event.target.value }))} placeholder="Enter site" /></label>
            <label>Duty lead<input readOnly={user.$id !== 'admin' || loadedDate !== boardId} value={board.dutyLead} onChange={(event) => updateBoard((current) => ({ ...current, dutyLead: event.target.value }))} placeholder="Name" /></label>
            <div className="updated-meta">
              <span>Updated at</span>
              <strong>{updatedAt ? new Date(updatedAt).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '—'}</strong>
            </div>
          </div>
          <div className="user-actions">
            <span className={`save-state ${visibleStatus}`} aria-live="polite">
              <i />{visibleStatus === 'loading' ? 'Loading' : visibleStatus === 'saving' ? 'Saving…' : visibleStatus === 'error' ? 'Save issue' : 'All changes saved'}
            </span>
            <button type="button" className="logout-button" aria-pressed={tvMode} onClick={() => setTvMode((current) => !current)}>{tvMode ? 'Exit TV view' : 'TV view'}</button>
            <span className="signed-in">{user.name || user.email.split('@')[0]}</span>
            <button type="button" className="logout-button" onClick={logout}>Sign out</button>
          </div>
        </div>
      </header>
      {saveError && <div className="error-banner" role="alert">{saveError}</div>}
      {staffError && <div className="error-banner" role="alert">Staff lists could not load: {staffError}. Refresh to try again.</div>}
      {logoutError && <div className="error-banner" role="alert">{logoutError}</div>}
      <nav className="dayline" aria-label="Daily check-in schedule">
        <div><strong>08:00</strong><span><b>Opening</b><small>Attendance · arrivals · assignments</small></span></div>
        <div><strong>11:00</strong><span><b>Progress check</b><small>Stock · logistics · sales follow-up</small></span></div>
        <div><strong>14:30</strong><span><b>Closing review</b><small>Stock count · waste · payment status</small></span></div>
        <div><strong>15:00</strong><span><b>Handover</b><small>Confirm owners for unfinished work</small></span></div>
      </nav>
      <div className="quick-nav" aria-label="Board sections">
        {departments.map((item) => <a key={item.id} href={`#${item.id}`} className={item.color}>{item.title}</a>)}
        <a href="#handover">Handover</a>
      </div>
      <div className="department-grid">
        {departments.map((item) => {
          const data = board[item.id]
          const counts = attendanceCounts(data.roster)
          const editable = canEdit(user.$id, roleFor(item.id)) && loadedDate === boardId
          return (
            <section className={`department ${item.color}`} id={item.id} key={item.id}>
              <div className="department-heading">
                <span className="department-number">{item.number}</span>
                <h2>{item.title}</h2>
                <span className="department-strapline">{editable ? item.strapline : 'View only'}</span>
              </div>
              <div className="attendance-summary">
                <div className="attendance-card total"><b>Total roster</b><strong>{counts.total}</strong></div>
                {attendanceLabels.map((label, index) => (
                  <div className="attendance-card" key={label}><b>{label}</b><strong>{counts.counts[index]}</strong></div>
                ))}
              </div>
              <div className="staff-management-slot">
              {staffReady && editable && <StaffEditor key={`${item.id}-${staffLists[item.id].join('|')}`} names={staffLists[item.id].length ? staffLists[item.id] : data.roster.rows.map((row) => row[0]).filter(Boolean)} title={item.title} onSave={(names) => saveStaff(item.id, names)} />}
              </div>
              <ModuleHeading title="Staff / hourly assignments" note="Task + location / job ref." />
              <EditableTable
                value={data.roster}
                onChange={(roster) => updateBoard((current) => ({ ...current, [item.id]: { ...current[item.id], roster } }))}
                label={`${item.title} staff and hourly assignments`}
                readOnly={!editable}
                staffNames={staffLists[item.id]}
                className="roster-table"
              />
              <div className="module-list">
                {modules[item.id].map((module) => (
                  <Module
                    key={module.id}
                    {...module}
                    departmentId={item.id}
                    boardDate={board.date}
                    readOnly={!editable}
                    value={module.id === 'metrics' ? { headers: [], rows: [data.metrics ?? []] } : data.tables[module.id]}
                    noteValue={module.id === 'inventory' ? data.countedAt : undefined}
                    onNoteChange={module.id === 'inventory' ? (countedAt) => updateBoard((current) => ({
                      ...current,
                      operations: { ...current.operations, countedAt },
                    })) : undefined}
                    onChange={(next) => updateBoard((current) => {
                      if (module.id === 'metrics') return { ...current, sales: { ...current.sales, metrics: next.rows[0] } }
                      return { ...current, [item.id]: { ...current[item.id], tables: { ...current[item.id].tables, [module.id]: next } } }
                    })}
                  />
                ))}
              </div>
            </section>
          )
        })}
      </div>
      <section className="handover-section" id="handover">
        <ModuleHeading title="Handover / blockers / next-day actions" note="Complete before 15:00" />
        {user.$id === 'admin' ? <EditableTable
          value={board.handovers}
          readOnly={loadedDate !== boardId}
          onChange={(handovers) => updateBoard((current) => ({ ...current, handovers }))}
          label="Handover, blockers, and next-day actions"
        /> : roles.includes(user.$id as AccountRole) ? (() => {
          const role = user.$id as AccountRole
          const ownRows = board.handovers.rows.filter((row) => handoverOwner(row) === role)
          const ownTable = { ...board.handovers, rows: ownRows.length ? ownRows : Array.from({ length: 2 }, () => board.handovers.headers.map((_, index) => index === 0 ? departmentTitles[role] : '')) }
          return <>
            <p className="handover-access">Update your department’s handover below. Other departments’ handovers are view only.</p>
            <EditableTable value={ownTable} fixedDepartment={departmentTitles[role]} readOnly={loadedDate !== boardId}
              onChange={(handovers) => updateBoard((current) => ({ ...current, handovers: { ...current.handovers, rows: [...current.handovers.rows.filter((row) => handoverOwner(row) !== role), ...handovers.rows] } }))}
              label={`${departmentTitles[role]} handover`} />
            {board.handovers.rows.some((row) => handoverOwner(row) !== role && row.some(Boolean)) && <EditableTable value={{ ...board.handovers, rows: board.handovers.rows.filter((row) => handoverOwner(row) !== role && row.some(Boolean)) }} onChange={() => {}} readOnly label="Other department handovers" />}
          </>
        })() : null}
      </section>
      <footer className="page-footer">
        <span><b>ATTENDANCE</b> P Present · L Leave · S Sick · O Off · A Absent</span>
        <span><b>TASKS</b> To do / Doing / Done / Hold <i /> LD Loading · UL Unloading · DLV Delivery</span>
        <span><b>08:00–15:00</b> · AgroNAT</span>
      </footer>
    </main>
    </div>
  )
}

export default function App() {
  const [user, setUser] = useState<{ $id: string; name: string; email: string } | null>(null)
  const [checkingSession, setCheckingSession] = useState(appwriteReady)

  useEffect(() => {
    if (!appwriteReady) return
    account.get()
      .then((sessionUser) => setUser(sessionUser))
      .catch((cause: unknown) => {
        if (!(cause instanceof AppwriteException) || cause.code !== 401) {
          console.error('Unable to restore Appwrite session', cause)
        }
      })
      .finally(() => setCheckingSession(false))
  }, [])

  async function login(username: string, password: string) {
    const normalized = username.trim().toLowerCase()
    if (!['admin', 'production', 'operations', 'sales'].includes(normalized)) {
      throw new Error('Use the username admin, production, operations, or sales.')
    }
    await account.createEmailPasswordSession(`${normalized}@warehouse.local`, password)
    setUser(await account.get())
  }

  async function logout() {
    await account.deleteSession('current')
    setUser(null)
  }

  if (checkingSession) return <main className="loading-screen"><span className="spinner" />Connecting to your local board…</main>
  return user ? <Dashboard user={user} onLogout={logout} /> : <Login onLogin={login} />
}
