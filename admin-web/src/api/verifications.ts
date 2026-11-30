/**
 * Student verification review (Phase F3). Shapes are the backend's real ones
 * (Admin\VerificationService::list, show, decide).
 *
 * Privacy rules enforced by the callers:
 * - Every GET /admin/verifications/{id} writes an audit entry («document viewed»). It is requested only
 *   when the reviewer opens a request: no prefetch, no polling, no refetch on focus (see
 *   `detailQueryOptions`).
 * - `document.url` is a signed link valid 5 minutes that needs no token. It is shown with a plain
 *   <img> or opened by the browser; it is never fetched through this client, logged, stored, or put in
 *   the app URL.
 */
import { api, unwrap, type Schemas } from './client'

export type VerificationStatus = Schemas['VerificationRow']['status']

/** Fixed list from the API (openapi `verification.decision` → `reason` enum). */
export const REJECTION_REASONS = [
  'image_unclear',
  'name_mismatch',
  'university_mismatch',
  'document_expired',
] as const satisfies readonly NonNullable<Schemas['VerificationDetail']['reason']>[]
export type RejectionReason = (typeof REJECTION_REASONS)[number]

export type VerificationRow = Schemas['VerificationRow']
export type VerificationList = Schemas['VerificationList']
export type VerificationDetail = Schemas['VerificationDetail']
export type DocumentType = VerificationDetail['document']['type']
export type DocumentKind = VerificationDetail['document']['kind']
export type DecisionResult = Schemas['VerificationDecision']

export type DecisionInput =
  { decision: 'approved'; reason?: null } | { decision: 'rejected'; reason: RejectionReason }

export const verificationKeys = {
  all: ['verifications'] as const,
  queue: (page: number) => ['verifications', 'queue', page] as const,
  detail: (id: number) => ['verifications', 'detail', id] as const,
}

/** Pending queue, oldest first (the server's order), with the total pending count. */
export async function listPendingVerifications(page: number): Promise<VerificationList> {
  return unwrap(
    api.GET('/admin/verifications', {
      params: { query: { status: 'pending', page, page_size: 20 } },
    }),
  )
}

/** Audited read: call only when the reviewer opens this request. */
export async function getVerification(id: number): Promise<VerificationDetail> {
  return unwrap(
    api.GET('/admin/verifications/{verification}', {
      params: { path: { verification: id } },
    }),
  )
}

export async function decideVerification(id: number, body: DecisionInput): Promise<DecisionResult> {
  return unwrap(
    api.POST('/admin/verifications/{verification}/decision', {
      params: { path: { verification: id } },
      body: { decision: body.decision, reason: body.decision === 'rejected' ? body.reason : null },
    }),
  )
}

/**
 * Query options for the audited detail: fetched once per opening. Nothing triggers a background
 * refetch (each one would add an audit entry), and the answer (which holds the signed link) is
 * dropped from the cache as soon as the review panel closes. Re-requesting is an explicit user action.
 */
export const detailQueryOptions = {
  staleTime: Infinity,
  gcTime: 0,
  retry: false,
  refetchOnWindowFocus: false,
  refetchOnReconnect: false,
  refetchInterval: false,
} as const
