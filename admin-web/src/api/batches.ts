/**
 * Batches and card lookup (Phase F2). Shapes come from the generated schema. Card codes never appear in any of them, and nothing here logs
 * or keeps the one-time export link: the caller holds it in component state only.
 */
import { api, unwrap, type Schemas } from './client'
import { IDEMPOTENCY_HEADER } from './idempotency'
import type { BatchFilter, BatchList } from './catalog'

export type BatchDetail = Schemas['BatchDetail']
export type BatchInput = Schemas['BatchRequest']
export type BatchPreview = Schemas['BatchPreview']
export type PreviewWarning = BatchPreview['warnings'][number]['code']
/** `download_url` is a one-time signed link valid 15 minutes. Open it directly; never fetch, store or log it. */
export type ExportResult = Schemas['BatchExport']
export type DisableResult = Schemas['BatchDisabled']
export type CardLookup = Schemas['CardLookup']
export type CardStatus = CardLookup['status']

export const batchKeys = {
  list: (filter: BatchFilter, page: number) => ['batches', 'list', filter, page] as const,
  detail: (id: number) => ['batches', 'detail', id] as const,
  card: (serial: string) => ['cards', serial] as const,
}

const batchPath = (id: number) => ({ params: { path: { batch: id } } })

export async function listBatches(filter: BatchFilter, page: number): Promise<BatchList> {
  return unwrap(api.GET('/admin/batches', { params: { query: { filter, page, page_size: 20 } } }))
}

export async function getBatch(id: number): Promise<BatchDetail> {
  return unwrap(api.GET('/admin/batches/{batch}', batchPath(id)))
}

export async function previewBatch(body: BatchInput): Promise<BatchPreview> {
  return unwrap(api.POST('/admin/batches/preview', { body }))
}

/** `idempotencyKey`: one per form submission, reused on retries (see createIdempotencyKey). */
export async function createBatch(body: BatchInput, idempotencyKey: string): Promise<BatchDetail> {
  return unwrap(
    api.POST('/admin/batches', {
      body,
      headers: { [IDEMPOTENCY_HEADER]: idempotencyKey },
    }),
  )
}

export async function approveBatch(id: number): Promise<BatchDetail> {
  return unwrap(api.POST('/admin/batches/{batch}/approve', batchPath(id)))
}

export async function retryGeneration(id: number): Promise<BatchDetail> {
  return unwrap(api.POST('/admin/batches/{batch}/retry-generation', batchPath(id)))
}

export async function exportBatch(
  id: number,
  format: ExportResult['format'] = 'CSV',
): Promise<ExportResult> {
  return unwrap(api.POST('/admin/batches/{batch}/export', { ...batchPath(id), body: { format } }))
}

export async function deliverBatch(id: number, officeId: number): Promise<BatchDetail> {
  return unwrap(
    api.POST('/admin/batches/{batch}/deliver', { ...batchPath(id), body: { office_id: officeId } }),
  )
}

export async function disableBatch(id: number, reason?: string): Promise<DisableResult> {
  return unwrap(
    api.POST('/admin/batches/{batch}/disable', {
      ...batchPath(id),
      body: { confirm: true, ...(reason ? { reason } : {}) },
    }),
  )
}

export async function lookupCard(serial: string): Promise<CardLookup> {
  return unwrap(api.GET('/admin/cards/{serial}', { params: { path: { serial } } }))
}
