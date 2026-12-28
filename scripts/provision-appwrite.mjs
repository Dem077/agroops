import { collectionFor, roles, splitLegacyBoard } from '../shared/access.mjs'
import {
  AppwriteException,
  Client,
  Databases,
  Permission,
  Query,
  Role,
  Users,
} from 'node-appwrite'

const endpoint = process.env.APPWRITE_ENDPOINT
const projectId = process.env.APPWRITE_PROJECT_ID
const apiKey = process.env.APPWRITE_API_KEY
const databaseId = process.env.APPWRITE_DATABASE_ID || 'warehouse'
const collectionId = process.env.APPWRITE_COLLECTION_ID || 'daily_boards'

if (!endpoint || !projectId || !apiKey) {
  throw new Error('Set APPWRITE_ENDPOINT, APPWRITE_PROJECT_ID, and APPWRITE_API_KEY in .env.')
}

if (collectionFor(collectionId, 'production').length > 36) throw new Error('APPWRITE_COLLECTION_ID must be at most 25 characters for department suffixes.')

const departments = [
  { id: 'admin', name: 'Administrator', password: process.env.ADMIN_PASSWORD },
  { id: 'production', name: 'Production', password: process.env.PRODUCTION_PASSWORD },
  { id: 'operations', name: 'Operations', password: process.env.OPERATIONS_PASSWORD },
  { id: 'sales', name: 'Sales', password: process.env.SALES_PASSWORD },
]
for (const department of departments) {
  if (!department.password || department.password.length < 8) {
    throw new Error(`${department.id.toUpperCase()}_PASSWORD must be at least 8 characters.`)
  }
}

const client = new Client().setEndpoint(endpoint).setProject(projectId).setKey(apiKey)
const users = new Users(client)
const databases = new Databases(client)

async function ensureDatabase() {
  try {
    await databases.get(databaseId)
  } catch (error) {
    if (!(error instanceof AppwriteException) || error.code !== 404) throw error
    await databases.create(databaseId, 'Warehouse daily boards')
  }
}

async function ensureCollection() {
  try {
    await databases.getCollection(databaseId, collectionId)
  } catch (error) {
    if (!(error instanceof AppwriteException) || error.code !== 404) throw error
    await databases.createCollection(
      databaseId,
      collectionId,
      'Daily activity boards',
      [Permission.read(Role.users())],
      false,
    )
  }

  try {
    await databases.getAttribute(databaseId, collectionId, 'payload')
  } catch (error) {
    if (!(error instanceof AppwriteException) || error.code !== 404) throw error
    await databases.createTextAttribute(databaseId, collectionId, 'payload', true)
  }

  for (let attempt = 0; attempt < 30; attempt += 1) {
    const attribute = await databases.getAttribute(databaseId, collectionId, 'payload')
    if (attribute.status === 'available') return
    if (attribute.status === 'failed') throw new Error('Appwrite could not create the payload attribute.')
    await new Promise((resolve) => setTimeout(resolve, 1000))
  }
  throw new Error('Timed out waiting for the Appwrite payload attribute to become available.')
}

async function ensureUser({ id, name, password }) {
  const email = `${id}@warehouse.local`
  const existing = await users.list([Query.equal('email', [email]), Query.limit(1)])
  if (existing.users.length > 0) {
    if (existing.users[0].$id !== id) throw new Error(`Existing ${id} account has an unexpected user ID; resolve it before provisioning permissions.`)
    console.log(`Account already exists: ${id}`)
    return
  }
  await users.create({ userId: id, email, password, name })
  console.log(`Created account: ${id}`)
}

await ensureDatabase()
await ensureCollection()
for (const department of departments) await ensureUser(department)

// Disable document-level grants too: legacy documents may grant writes to all users.
await databases.updateCollection({ databaseId, collectionId, name: 'Legacy daily activity boards', permissions: [Permission.read(Role.user('admin')), ...roles.map((id) => Permission.read(Role.user(id)))], documentSecurity: false })

async function secureCollection(role) {
  const id = collectionFor(collectionId, role)
  if (id.length > 36) throw new Error('APPWRITE_COLLECTION_ID is too long for department collection suffixes.')
  const owners = role === 'meta' ? ['admin'] : ['admin', role]
  const permissions = [
    ...['admin', ...roles].map((user) => Permission.read(Role.user(user))),
    ...owners.flatMap((user) => [Permission.create(Role.user(user)), Permission.update(Role.user(user)), Permission.delete(Role.user(user))]),
  ]
  try { await databases.getCollection({ databaseId, collectionId: id }) }
  catch (error) {
    if (!(error instanceof AppwriteException) || error.code !== 404) throw error
    await databases.createCollection({ databaseId, collectionId: id, name: `Daily board: ${role}`, permissions, documentSecurity: false })
  }
  await databases.updateCollection({ databaseId, collectionId: id, name: `Daily board: ${role}`, permissions, documentSecurity: false })
  try { await databases.getAttribute({ databaseId, collectionId: id, key: 'payload' }) }
  catch (error) {
    if (!(error instanceof AppwriteException) || error.code !== 404) throw error
    await databases.createTextAttribute({ databaseId, collectionId: id, key: 'payload', required: true })
  }
  for (let attempt = 0; attempt < 30; attempt++) {
    const attribute = await databases.getAttribute({ databaseId, collectionId: id, key: 'payload' })
    if (attribute.status === 'available') return
    if (attribute.status === 'failed') throw new Error(`Could not create payload in ${id}`)
    await new Promise((resolve) => setTimeout(resolve, 1000))
  }
  throw new Error(`Timed out creating ${id}`)
}
for (const role of [...roles, 'meta']) await secureCollection(role)

async function migrateIfMissing(role, documentId, value) {
  const target = collectionFor(collectionId, role)
  try { await databases.getDocument({ databaseId, collectionId: target, documentId }); return }
  catch (error) { if (!(error instanceof AppwriteException) || error.code !== 404) throw error }
  await databases.createDocument({ databaseId, collectionId: target, documentId, data: { payload: JSON.stringify(value) }, permissions: [] })
}
let cursor
for (;;) {
  const queries = [Query.limit(100), Query.orderAsc('$id')]
  if (cursor) queries.push(Query.cursorAfter(cursor))
  const page = await databases.listDocuments({ databaseId, collectionId, queries })
  for (const document of page.documents) {
    const payload = JSON.parse(String(document.payload))
    if (document.$id.startsWith('staff-')) {
      const role = document.$id.slice(6)
      if (roles.includes(role)) await migrateIfMissing(role, 'staff', payload)
    } else if (/^\d{4}-\d{2}-\d{2}$/.test(document.$id)) {
      const parts = splitLegacyBoard(payload)
      for (const role of [...roles, 'meta']) await migrateIfMissing(role, document.$id, parts[role])
    }
  }
  if (page.documents.length < 100) break
  cursor = page.documents.at(-1).$id
}
console.log('Department permissions are enforced. Legacy data retained read-only; migration complete.')
