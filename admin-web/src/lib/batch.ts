import type { BatchRow, BatchStage } from '@/api/catalog'
import type { Permission } from '@/stores/session'

/** BatchSteps position for a stage (frames 25–28): printed = 2 current, delivered = 4 current. */
export function batchStep(stage: BatchStage): 0 | 1 | 2 | 3 | 4 {
  switch (stage) {
    case 'generated':
      return 1
    case 'printed':
      return 2
    case 'delivered':
      return 4
    default:
      return 0
  }
}

export type BatchAction = 'approve' | 'export' | 'deliver' | 'generating' | 'details'

const NEEDS: Partial<Record<BatchAction, Permission>> = {
  approve: 'batches.approve',
  export: 'batches.create',
  deliver: 'batches.deliver',
}

/**
 * The «الخطوة التالية» button of a batch row: the backend's next_action when the role may do it,
 * otherwise «التفاصيل» (support and auditor only see what they can do).
 */
export function rowAction(
  row: Pick<BatchRow, 'next_action'>,
  can: (p: Permission) => boolean,
): BatchAction {
  const next = row.next_action
  if (next === 'wait_for_generation') return 'generating'
  if (next && NEEDS[next] && can(NEEDS[next]!)) return next
  return 'details'
}

/** Stages from which the backend allows disabling (Batch::TRANSITIONS). */
export function canDisableStage(stage: BatchStage): boolean {
  return (
    stage === 'pending_approval' ||
    stage === 'generated' ||
    stage === 'printed' ||
    stage === 'delivered'
  )
}
