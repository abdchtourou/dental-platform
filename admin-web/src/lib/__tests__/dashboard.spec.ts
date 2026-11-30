import { describe, expect, it } from 'vitest'
import {
  activationRateLabel,
  adminPatch,
  editConfirmations,
  journeyTarget,
  owedDisplay,
  passwordProblem,
  visibleNeedsAction,
  needsActionRows,
  NEEDS_ACTION_TARGETS,
} from '../dashboard'
import type { AdminRow } from '@/api/admins'
import { createQueryClient } from '@/app/queryClient'

const admin: AdminRow = {
  id: 7,
  full_name: 'مدير اختبار',
  email: 'test.admin@example.test',
  role: 'auditor',
  role_label: 'مدقق',
  role_description: 'رقابة',
  is_active: true,
  mfa_enabled: false,
  last_login_at: null,
  created_at: '2026-11-01T00:00:00Z',
}

describe('dashboard stats', () => {
  it('shows «—» for the activation rate when no card reached an office', () => {
    expect(activationRateLabel({ rate: 0, delivered_cards: 0 })).toBe('—')
    // Intl adds an invisible Arabic letter mark (U+061C) after «٪».
    expect(activationRateLabel({ rate: 0.5, delivered_cards: 10 })).toMatch(/^٥٠٪\u061c?$/)
    expect(activationRateLabel({ rate: 0, delivered_cards: 10 })).toMatch(/^٠٪\u061c?$/)
  })

  it('shows millions from one million up and the full amount below', () => {
    expect(owedDisplay(31_100_000)).toEqual({ value: '٣١٫١', unit: 'مليون ل.س' })
    expect(owedDisplay(450_000)).toEqual({ value: '٤٥٠٬٠٠٠', unit: 'ل.س' })
    expect(owedDisplay(0)).toEqual({ value: '٠', unit: 'ل.س' })
  })
})

describe('needs action', () => {
  it('keeps known keys with a count, in the server order', () => {
    const items = [
      { key: 'open_reports', count: 2 },
      { key: 'something_new', count: 3 },
      { key: 'pending_verifications', count: 0 },
      { key: 'overdue_offices', count: 1 },
    ]
    expect(visibleNeedsAction(items).map((i) => i.key)).toEqual(['open_reports', 'overdue_offices'])
  })

  it('maps every item to a page and the permission that page needs', () => {
    expect(NEEDS_ACTION_TARGETS.pending_verifications.permission).toBe('verifications.review')
    expect(NEEDS_ACTION_TARGETS.open_fraud_alerts.to).toEqual({ name: 'activation-log' })
    expect(NEEDS_ACTION_TARGETS.overdue_offices.to).toEqual({
      name: 'offices',
      query: { filter: 'overdue' },
    })
  })

  it('sends each journey step where F1 does, with the right permission', () => {
    expect(journeyTarget('course', 3)).toEqual({
      to: { name: 'university', params: { id: 3, tab: 'courses' } },
      permission: 'catalog.manage',
    })
    expect(journeyTarget('batch', 3)?.to).toEqual({
      name: 'batches',
      query: { new: '1', university_id: '3' },
    })
    expect(journeyTarget('delivered', 3)?.permission).toBe('batches.deliver')
    expect(journeyTarget('activation', 3)).toBeNull()
  })
})

describe('passwords and panel-user edits', () => {
  it('checks the password like the API (12+, not the email) plus the confirmation', () => {
    expect(passwordProblem('')).toBe('required')
    expect(passwordProblem('short-pass1')).toBe('tooShort')
    expect(passwordProblem('Test.Admin@Example.test', { email: 'test.admin@example.test' })).toBe(
      'sameAsEmail',
    )
    expect(passwordProblem('a-long-enough-pass', { confirm: 'different-pass!!' })).toBe('mismatch')
    expect(passwordProblem('a-long-enough-pass', { confirm: 'a-long-enough-pass' })).toBeNull()
  })

  it('sends only the changed fields', () => {
    expect(
      adminPatch(admin, { full_name: ' مدير اختبار ', role: 'auditor', is_active: true }),
    ).toEqual({})
    expect(adminPatch(admin, { full_name: 'اسم جديد', role: 'support', is_active: false })).toEqual(
      {
        full_name: 'اسم جديد',
        role: 'support',
        is_active: false,
      },
    )
  })

  it('asks for confirmation on a role change or a deactivation, not on a rename', () => {
    expect(editConfirmations(admin, { full_name: 'x' })).toEqual([])
    expect(editConfirmations(admin, { role: 'support' })).toEqual(['role'])
    expect(editConfirmations(admin, { is_active: false })).toEqual(['deactivate'])
    expect(editConfirmations({ ...admin, is_active: false }, { is_active: true })).toEqual([])
  })
})

describe('query client', () => {
  it('marks the dashboard and the nav badges stale after any successful mutation', async () => {
    const client = createQueryClient()
    client.setQueryData(['dashboard', null], { ok: true })
    client.setQueryData(['nav-badges'], { ok: true })
    client.setQueryData(['offices', 'list'], { ok: true })
    await client
      .getMutationCache()
      .build(client, { mutationFn: async () => 'done' })
      .execute(undefined)
    expect(client.getQueryState(['dashboard', null])?.isInvalidated).toBe(true)
    expect(client.getQueryState(['nav-badges'])?.isInvalidated).toBe(true)
    expect(client.getQueryState(['offices', 'list'])?.isInvalidated).toBe(false)
  })
})

describe('needs action rows (frame 01)', () => {
  const items = [
    {
      key: 'pending_verifications' as const,
      label: 'طلبات توثيق بانتظار المراجعة',
      count: 5,
      target: '/api/admin/verifications?status=pending',
      items: [{ id: 1 }],
    },
    {
      key: 'batches_to_export' as const,
      label: 'دفعات مولّدة لم تُصدَّر للطباعة',
      count: 2,
      target: '/api/admin/batches?filter=awaiting_print',
      items: [{ id: 9, code: 'B-1045', university: { id: 1, name: 'جامعة حلب' }, quantity: 500 }],
    },
  ]

  it('one row per batch, a «more» row, and a counted row with the API label', () => {
    const rows = needsActionRows(items, () => true)
    expect(rows.map((r) => r.id)).toEqual([
      'pending_verifications',
      'batches_to_export:9',
      'batches_to_export:more',
    ])
    expect(rows[0]!.title).toBe('٥ طلبات توثيق بانتظار المراجعة')
    expect(rows[1]!.title).toBe('مولّدة ولم تُصدَّر للطبع B-1045')
    expect(rows[1]!.hint).toBe('جامعة حلب · ٥٠٠ بطاقة')
    expect(rows[1]!.to).toEqual({ name: 'batches', params: { id: 9 } })
    expect(rows[2]!.title).toContain('و١ أخرى')
  })

  it('no button where the role cannot open the page', () => {
    const rows = needsActionRows(items, (p) => p !== 'verifications.review')
    expect(rows[0]!.to).toBeNull()
    expect(rows[1]!.to).not.toBeNull()
  })
})
