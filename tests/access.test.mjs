import test from 'node:test'
import assert from 'node:assert/strict'
import { canEdit as frontendCanEdit, collectionFor as frontendCollectionFor } from '../frontend/src/access.ts'
import { canEdit, roles, splitLegacyBoard, handoverOwner, collectionFor } from '../shared/access.mjs'

test('departments can edit only themselves; admin can edit every scope', () => {
  for (const user of [...roles, 'admin', 'unknown']) {
    for (const scope of [...roles, 'meta']) {
      const expected = user === 'admin' || (roles.includes(scope) && user === scope)
      assert.equal(canEdit(user, scope), expected)
      assert.equal(frontendCanEdit(user, scope), expected)
      assert.equal(frontendCollectionFor('daily_boards', scope), collectionFor('daily_boards', scope))
    }
  }
})
test('legacy migration keeps tables, attendance, staff assignments, and handover ownership', () => {
  const board = { site: 'Main', dutyLead: 'Lead', warehouse: { roster: { rows: [['Ali', 'P', 'Harvest']] }, tables: { forecast: { rows: [['Farmer', 'Crop', '10', '2026-12-28', '2026-12-29T08:00', 'Ali']] }, inventory: { rows: [['Crop', '7']] } }, countedAt: '09:00' }, operations: { roster: { rows: [['Sara', 'L']] }, tables: {} }, sales: { roster: { rows: [['Hana', 'P']] }, tables: {}, metrics: ['100'] }, handovers: { rows: [['Warehouse', 'Harvest tomorrow'], ['Sales', 'Call customer'], ['', 'Shared note']] } }
  const original = structuredClone(board)
  const parts = splitLegacyBoard(board)
  assert.deepEqual(parts.production.roster, board.warehouse.roster)
  assert.deepEqual(parts.production.tables.forecast, board.warehouse.tables.forecast)
  assert.deepEqual(parts.operations.tables.inventory, board.warehouse.tables.inventory)
  assert.equal(parts.operations.countedAt, '09:00')
  assert.equal(parts.production.tables.inventory, undefined)
  assert.equal(handoverOwner(parts.production.handoverRows[0]), 'production')
  assert.deepEqual(parts.meta.handoverRows, [['', 'Shared note']])
  assert.deepEqual(board, original)
})
