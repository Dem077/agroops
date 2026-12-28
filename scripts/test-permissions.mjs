// Integration test: creates only uniquely named disposable fixtures and removes them.
import assert from 'node:assert/strict'
import { Client, Databases, Permission, Role } from 'node-appwrite'
import { roles, collectionFor } from '../shared/access.mjs'
const endpoint = process.env.APPWRITE_ENDPOINT
const project = process.env.APPWRITE_PROJECT_ID
const databaseId = process.env.APPWRITE_DATABASE_ID || 'warehouse'
const base = process.env.APPWRITE_COLLECTION_ID || 'daily_boards'
const server = new Databases(new Client().setEndpoint(endpoint).setProject(project).setKey(process.env.APPWRITE_API_KEY))
const prefix = `ck-${Date.now().toString(36)}`
const fixtures = []
const logins = []
async function request(path, method, headers, body) {
  return fetch(endpoint + path, { method, headers, body: body ? JSON.stringify(body) : undefined })
}
const path = (collection, id) => `/databases/${databaseId}/collections/${collection}/documents/${id}`
try {
  for (const role of [...roles, 'meta', 'legacy']) {
    const collectionId = role === 'legacy' ? base : collectionFor(base, role)
    const documentId = `${prefix}-${role}`
    fixtures.push({ collectionId, documentId })
    // Deliberately broad document ACLs must have no effect because document security is off.
    await server.createDocument({ databaseId, collectionId, documentId, data: { payload: JSON.stringify({ test: true }) }, permissions: [Permission.read(Role.users()), Permission.update(Role.users()), Permission.delete(Role.users())] })
  }
  for (const user of ['admin', ...roles]) {
    const headers = { 'X-Appwrite-Project': project, 'Content-Type': 'application/json', Origin: 'http://localhost:8082' }
    const session = await request('/account/sessions/email', 'POST', headers, { email: `${user}@warehouse.local`, password: process.env[`${user.toUpperCase()}_PASSWORD`] })
    assert.equal(session.status, 201, `${user}: login`)
    headers.Cookie = session.headers.getSetCookie().map((cookie) => cookie.split(';')[0]).join('; ')
    logins.push(headers)
    for (const target of [...roles, 'meta', 'legacy']) {
      const collectionId = target === 'legacy' ? base : collectionFor(base, target)
      const fixtureId = `${prefix}-${target}`
      const readable = await request(path(collectionId, fixtureId), 'GET', headers)
      assert.equal(readable.status, 200, `${user}: can view ${target}`)
      const allowed = target !== 'legacy' && (user === 'admin' || user === target)
      const updated = await request(path(collectionId, fixtureId), 'PATCH', headers, { data: { payload: JSON.stringify({ test: true, updatedBy: user }) } })
      assert.equal(updated.status, allowed ? 200 : 401, `${user}: update ${target}`)
      const documentId = `${prefix}-${user}-${target}`
      fixtures.push({ collectionId, documentId })
      const created = await request(`/databases/${databaseId}/collections/${collectionId}/documents`, 'POST', headers, { documentId, data: { payload: '[]' }, permissions: [] })
      assert.equal(created.status, allowed ? 201 : 401, `${user}: create ${target}`)
      if (allowed) {
        const deleted = await request(path(collectionId, documentId), 'DELETE', headers)
        assert.equal(deleted.status, 204, `${user}: delete ${target}`)
      } else {
        const deleted = await request(path(collectionId, fixtureId), 'DELETE', headers)
        assert.equal(deleted.status, 401, `${user}: cannot delete ${target}`)
      }
    }
    console.log(`${user}: read-all, authorized writes, and cross-department create/update/delete denial passed`)
  }
  for (const fixture of fixtures.slice(0, 5)) {
    const response = await request(path(fixture.collectionId, fixture.documentId), 'GET', { 'X-Appwrite-Project': project })
    assert.ok([401, 403, 404].includes(response.status), `Unauthenticated read must be denied: ${response.status}`)
  }
  console.log('Anonymous reads denied; broad legacy/document ACLs cannot bypass collection restrictions.')
} finally {
  for (const headers of logins) await request('/account/sessions/current', 'DELETE', headers)
  for (const fixture of fixtures) {
    try { await server.deleteDocument({ databaseId, ...fixture }) }
    catch (error) { if (error.code !== 404) throw error }
  }
}
