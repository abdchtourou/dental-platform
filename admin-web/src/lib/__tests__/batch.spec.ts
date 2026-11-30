import { describe, expect, it } from 'vitest'
import { batchStep, canDisableStage, rowAction } from '../batch'
import type { Permission } from '@/stores/session'
import { errorMessage } from '../errorMessage'
import { toApiError } from '@/api/errors'

const ROLE: Record<string, Permission[]> = {
  super_admin: ['read', 'batches.create', 'batches.approve', 'batches.deliver'],
  auditor: ['read', 'batches.approve'],
  support: ['read'],
}
const canFor = (role: string) => (p: Permission) => ROLE[role]!.includes(p)

describe('batchStep', () => {
  it('maps stages to the 4-stage indicator (frames 25–28)', () => {
    expect(batchStep('generated')).toBe(1)
    expect(batchStep('printed')).toBe(2)
    expect(batchStep('delivered')).toBe(4)
    expect(batchStep('pending_approval')).toBe(0)
    expect(batchStep('generating')).toBe(0)
    expect(batchStep('disabled')).toBe(0)
  })
})

describe('rowAction', () => {
  it('shows the next action only to roles allowed to do it', () => {
    expect(rowAction({ next_action: 'export' }, canFor('super_admin'))).toBe('export')
    expect(rowAction({ next_action: 'export' }, canFor('auditor'))).toBe('details')
    expect(rowAction({ next_action: 'deliver' }, canFor('super_admin'))).toBe('deliver')
    expect(rowAction({ next_action: 'deliver' }, canFor('support'))).toBe('details')
    expect(rowAction({ next_action: 'approve' }, canFor('auditor'))).toBe('approve')
    expect(rowAction({ next_action: 'approve' }, canFor('support'))).toBe('details')
    expect(rowAction({ next_action: 'wait_for_generation' }, canFor('support'))).toBe('generating')
    expect(rowAction({ next_action: null }, canFor('super_admin'))).toBe('details')
  })
})

describe('canDisableStage', () => {
  it('follows the backend transitions', () => {
    expect(canDisableStage('pending_approval')).toBe(true)
    expect(canDisableStage('generated')).toBe(true)
    expect(canDisableStage('printed')).toBe(true)
    expect(canDisableStage('delivered')).toBe(true)
    expect(canDisableStage('generating')).toBe(false)
    expect(canDisableStage('disabled')).toBe(false)
  })
})

describe('batch error codes', () => {
  it('show the server Arabic message', () => {
    const msg = 'يجب أن يعتمد الدفعة الكبيرة مستخدم غير الذي أنشأها.'
    expect(errorMessage(toApiError(403, { code: 'self_approval_forbidden', message: msg }))).toBe(
      msg,
    )
  })

  it('fall back by status when the body has no Arabic text (e.g. a proxy error)', () => {
    expect(
      errorMessage(toApiError(409, { code: 'batch_secrets_missing', message: 'x' })),
    ).toContain('تغيّرت البيانات')
  })
})
