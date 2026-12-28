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
      [
        Permission.read(Role.users()),
        Permission.create(Role.users()),
        Permission.update(Role.users()),
        Permission.delete(Role.users()),
      ],
      true,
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
    console.log(`Account already exists: ${id}`)
    return
  }
  await users.create({ userId: id, email, password, name })
  console.log(`Created account: ${id}`)
}

await ensureDatabase()
await ensureCollection()
for (const department of departments) await ensureUser(department)
console.log('Appwrite is ready for the warehouse board.')
