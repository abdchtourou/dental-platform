import { expect, type APIRequestContext } from '@playwright/test'
import { auth, defaultYear } from './f3-support'

/**
 * Setup helpers for the F4 tests: real admin API calls on the scratch backend (universities, courses,
 * tiers, offices, delivered batches). Card codes are never requested: export only marks the batch
 * printed here, the one-time CSV is not downloaded.
 */

/** Unique 2–4 letter prefix for this run (universities need one). */
export function prefixFor(lead: string, run: string): string {
  return lead + run.slice(-3).replace(/\d/g, (d) => 'ABCDEFGHIJ'[Number(d)]!)
}

async function post<T>(
  request: APIRequestContext,
  token: string,
  path: string,
  data: unknown,
  headers: Record<string, string> = {},
): Promise<T> {
  const res = await request.post(`/api${path}`, { headers: { ...auth(token), ...headers }, data })
  expect(res.ok(), `${path}: ${await res.text()}`).toBe(true)
  return (await res.json()) as T
}

export async function createUniversity(
  request: APIRequestContext,
  token: string,
  name: string,
  prefix: string,
) {
  return post<{ id: number; name: string }>(request, token, '/admin/universities', {
    name,
    city: 'دمشق',
    prefix,
  })
}

export async function createCourse(
  request: APIRequestContext,
  token: string,
  universityId: number,
  name: string,
  yearCode?: string,
) {
  const academic_year = yearCode ?? (await defaultYear(request)).code
  return post<{ id: number; name: string }>(
    request,
    token,
    `/admin/universities/${universityId}/courses`,
    { name, academic_year, tasks: [{ task_name: 'حشوة', patients_per_task: 2 }] },
  )
}

/** Tier: the office owes price − commission = 90,000 per card. */
export async function createTier(request: APIRequestContext, token: string, universityId: number) {
  return post<{ id: number }>(request, token, `/admin/universities/${universityId}/tiers`, {
    name: 'مقرر واحد',
    course_count: 1,
    price: 100_000,
    office_commission: 10_000,
    validity_days: 180,
  })
}

export async function createOffice(
  request: APIRequestContext,
  token: string,
  universityId: number,
  name: string,
  deal: 'prepaid' | 'consignment' = 'prepaid',
) {
  return post<{ id: number; name: string }>(
    request,
    token,
    `/admin/universities/${universityId}/offices`,
    { name, deal_type: deal },
  )
}

/** Creates, exports (marks printed) and delivers a batch: a prepaid office gets a delivery entry. */
export async function deliveredBatch(
  request: APIRequestContext,
  token: string,
  universityId: number,
  tierId: number,
  officeId: number,
  quantity: number,
) {
  const batch = await post<{ id: number; code: string }>(
    request,
    token,
    '/admin/batches',
    { university_id: universityId, tier_id: tierId, quantity },
    { 'Idempotency-Key': `e2e-f4-${Date.now()}-${officeId}` },
  )
  await post(request, token, `/admin/batches/${batch.id}/export`, { format: 'CSV' })
  await post(request, token, `/admin/batches/${batch.id}/deliver`, { office_id: officeId })
  return batch
}

export interface LedgerJson {
  office: { balance: number; overdue: boolean; credit_owed: boolean }
  data: {
    type: string
    amount: number
    receipt_no: string | null
    note: string | null
    ref: string | null
  }[]
  meta: { total: number }
}

export async function ledger(request: APIRequestContext, token: string, officeId: number) {
  const res = await request.get(`/api/admin/offices/${officeId}/ledger?page_size=100`, {
    headers: auth(token),
  })
  expect(res.ok()).toBe(true)
  return (await res.json()) as LedgerJson
}
