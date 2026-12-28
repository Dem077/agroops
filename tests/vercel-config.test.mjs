import test from 'node:test'
import assert from 'node:assert/strict'
import { checkVercelConfig } from '../frontend/scripts/check-vercel-config.mjs'
const configured = { VERCEL: '1', VITE_APPWRITE_ENDPOINT: 'https://region.cloud.appwrite.io/v1', VITE_APPWRITE_PROJECT_ID: 'backup', VITE_APPWRITE_DATABASE_ID: 'warehouse', VITE_APPWRITE_COLLECTION_ID: 'daily_boards' }
test('Vercel configuration requires all public settings and a browser-reachable HTTPS API', () => {
  assert.doesNotThrow(() => checkVercelConfig({}))
  assert.doesNotThrow(() => checkVercelConfig(configured))
  assert.throws(() => checkVercelConfig({ ...configured, VITE_APPWRITE_PROJECT_ID: '' }))
  for (const url of ['http://localhost:8088/v1', 'https://192.168.1.1/v1', 'https://10.0.0.1/v1', 'https://172.16.0.1/v1', 'https://example.com']) assert.throws(() => checkVercelConfig({ ...configured, VITE_APPWRITE_ENDPOINT: url }))
  assert.throws(() => checkVercelConfig({ ...configured, VITE_APPWRITE_API_KEY: 'private-value' }))
})
