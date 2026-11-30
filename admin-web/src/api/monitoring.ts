/**
 * Activation log and fraud alerts (Phase F3). Shapes are the backend's real ones
 * (Admin\MonitoringService). The activation log never carries a card code or hash, and nothing here
 * asks for one.
 */
import { api, unwrap, type Schemas } from './client'

export type ActivationFailure =
  | 'RATE_LIMITED'
  | 'NOT_VERIFIED'
  | 'MANUAL_ENTRY_BLOCKED'
  | 'CODE_INVALID'
  | 'BATCH_NOT_DELIVERED'
  | 'BATCH_DISABLED'
  | 'UNIVERSITY_WRONG'
  | 'PAUSED_UNIVERSITY'
  | 'EXPIRED'
  | 'USED_ALREADY'

export type ActivationAttempt = Schemas['ActivationAttempt']
export type ActivationAttemptList = Schemas['ActivationAttemptList']
export type Platform = NonNullable<ActivationAttempt['platform']>

export interface AttemptFilters {
  success?: boolean
  university_id?: number
  device_id?: string
  from?: string
  to?: string
  /** Serial search. */
  q?: string
}

export type FraudAlertType =
  | 'repeated_failures'
  | 'device_frozen'
  | 'device_many_failures'
  | 'card_manual_blocked'
  | 'same_card_multiple_accounts'

export type FraudAlert = Schemas['FraudAlert']

export type AlertStatusFilter = 'open' | 'reviewed' | 'all'

export type FraudAlertList = Schemas['FraudAlertList']

export const monitoringKeys = {
  attempts: (filters: AttemptFilters, page: number) =>
    ['activation-attempts', filters, page] as const,
  alertsAll: ['fraud-alerts'] as const,
  alerts: (status: AlertStatusFilter, page: number) => ['fraud-alerts', status, page] as const,
}

export async function listActivationAttempts(
  filters: AttemptFilters,
  page: number,
): Promise<ActivationAttemptList> {
  const query = { ...filters, page, page_size: 20 }
  return unwrap(api.GET('/admin/activation-attempts', { params: { query } }))
}

export async function listFraudAlerts(
  status: AlertStatusFilter,
  page: number,
): Promise<FraudAlertList> {
  return unwrap(
    api.GET('/admin/fraud-alerts', {
      params: {
        query: { page, page_size: 6, ...(status === 'all' ? {} : { status }) },
      },
    }),
  )
}

export async function reviewFraudAlert(
  id: number,
  note: string | null,
): Promise<Schemas['FraudAlertReviewed']> {
  return unwrap(
    api.POST('/admin/fraud-alerts/{alert}/review', {
      params: { path: { alert: id } },
      body: { note: note || null },
    }),
  )
}
