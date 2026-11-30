/**
 * Office finance (Phase F4). Shapes come from the generated schema. Money is always an integer number of Syrian pounds.
 *
 * The ledger is append-only: there is no call here (or anywhere in the app) that edits or deletes an
 * entry. A correction is a new adjustment with the opposite sign.
 */
import { api, unwrap, type Schemas } from './client'
import { IDEMPOTENCY_HEADER } from './idempotency'

export type OfficeRow = Schemas['OfficeRow']
export type OfficePage = Schemas['OfficePage']
export type OfficeDetail = Schemas['OfficeDetail']
export type LedgerEntry = Schemas['LedgerEntry']
export type LedgerType = LedgerEntry['type']
export type LedgerPage = Schemas['Ledger']
export type PaymentResult = Schemas['PaymentResult']
export type AdjustmentResult = Schemas['AdjustmentResult']

export interface OfficeFilters {
  q?: string
  university_id?: number
  overdue?: boolean
  credit_owed?: boolean
}

export const financeKeys = {
  all: ['offices'] as const,
  list: (filters: OfficeFilters, page: number) => ['offices', 'list', filters, page] as const,
  ledger: (id: number, page: number) => ['offices', 'ledger', id, page] as const,
}

export async function listOffices(filters: OfficeFilters, page: number): Promise<OfficePage> {
  return unwrap(
    api.GET('/admin/offices', {
      params: {
        query: {
          ...(filters.q ? { q: filters.q } : {}),
          ...(filters.university_id ? { university_id: filters.university_id } : {}),
          ...(filters.overdue !== undefined ? { overdue: filters.overdue } : {}),
          ...(filters.credit_owed !== undefined ? { credit_owed: filters.credit_owed } : {}),
          page,
          page_size: 20,
        },
      },
    }),
  )
}

/** Statement: the office summary plus its entries, newest first. */
export async function getLedger(id: number, page: number): Promise<LedgerPage> {
  return unwrap(
    api.GET('/admin/offices/{office}/ledger', {
      params: { path: { office: id }, query: { page, page_size: 10 } },
    }),
  )
}

/**
 * Records cash collected from an office. `idempotencyKey`: one per form submission, reused on retries
 * and double clicks (the server replays its first answer instead of recording the payment twice).
 */
export async function recordPayment(
  id: number,
  body: { amount: number; receipt_no: string },
  idempotencyKey: string,
): Promise<PaymentResult> {
  return unwrap(
    api.POST('/admin/offices/{office}/payments', {
      params: { path: { office: id } },
      body,
      headers: { [IDEMPOTENCY_HEADER]: idempotencyKey },
    }),
  )
}

/** Posts a signed correction (+ the office owes more, − less). */
export async function postAdjustment(
  id: number,
  body: { amount: number; reason: string; ref: string | null },
): Promise<AdjustmentResult> {
  return unwrap(
    api.POST('/admin/offices/{office}/adjustments', {
      params: { path: { office: id } },
      body,
    }),
  )
}
