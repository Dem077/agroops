import test from 'node:test'
import assert from 'node:assert/strict'
import { forecastDates, scheduledDate } from '../frontend/src/forecast.ts'

test('forecast shows seven consecutive dates across month and year boundaries', () => {
  assert.deepEqual(forecastDates('2026-12-28'), ['2026-12-28','2026-12-29','2026-12-30','2026-12-31','2027-01-01','2027-01-02','2027-01-03'])
  assert.equal(forecastDates('2028-02-27')[2], '2028-02-29')
})
test('arrivals use arrival date, fall back to harvest date, and keep unscheduled entries', () => {
  assert.equal(scheduledDate(['Farmer','Crop','20','2026-12-28','2026-12-30T08:00']), '2026-12-30')
  assert.equal(scheduledDate(['Farmer','Crop','20','2026-12-28','']), '2026-12-28')
  assert.equal(scheduledDate(['Farmer','Crop','20','','']), '')
})
