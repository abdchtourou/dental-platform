import { describe, expect, it } from 'vitest'
import { journeyNext, journeySteps } from '../journey'
import type { Journey, JourneyStepKey } from '@/api/catalog'
import { errorMessage } from '../errorMessage'
import { toApiError } from '@/api/errors'

const KEYS: JourneyStepKey[] = [
  'course',
  'tier',
  'office',
  'batch',
  'printed',
  'delivered',
  'activation',
]

type Counts = { courses: number; tiers: number; offices: number; batches: number }

function journey(
  doneCount: number,
  counts: Counts = { courses: 0, tiers: 0, offices: 0, batches: 0 },
  extra: { activations?: number; waiting?: Partial<Record<JourneyStepKey, string[]>> } = {},
): Journey {
  const perStep: Record<JourneyStepKey, number> = {
    course: counts.courses,
    tier: counts.tiers,
    office: counts.offices,
    batch: counts.batches,
    printed: 0,
    delivered: 0,
    activation: extra.activations ?? 0,
  }
  return {
    progress: doneCount,
    total: 7,
    status: doneCount === 7 ? 'operating' : 'setup_in_progress',
    next_step: KEYS[doneCount] ?? null,
    activations: extra.activations ?? 0,
    steps: KEYS.map((key, i) => ({
      step: i + 1,
      key,
      done: i < doneCount,
      count: perStep[key],
      waiting_batches: extra.waiting?.[key] ?? [],
    })),
  }
}

describe('journeySteps', () => {
  it('new university: step 1 current, the rest upcoming with «لا …» lines (frame 08)', () => {
    const steps = journeySteps(journey(0))
    expect(steps.map((s) => s.state)).toEqual(['current', ...Array(6).fill('upcoming')])
    expect(steps.map((s) => s.subtitle)).toEqual([
      'لا مقررات',
      'لا فئات',
      'لا مكاتب',
      'لا دفعات',
      '—',
      '—',
      'لا تفعيلات',
    ])
    expect(steps[0]!.title).toBe('المقررات والمهام')
  })

  it('counts and waiting batches (frames 01 and 04)', () => {
    const j = journey(
      4,
      { courses: 3, tiers: 1, offices: 1, batches: 2 },
      { waiting: { printed: ['B-1045'], delivered: ['B-1044'] } },
    )
    const steps = journeySteps(j)
    expect(steps[0]!.subtitle).toBe('٣ مقرر')
    expect(steps[3]!.subtitle).toBe('٢ دفعة')
    expect(steps[4]!.subtitle).toBe('B-1045 بانتظارها')
    expect(steps[5]!.subtitle).toBe('B-1044 بانتظاره')
    expect(steps[4]!.state).toBe('current')
  })

  it('several waiting batches show the first code and how many more', () => {
    const j = journey(4, undefined, { waiting: { printed: ['B-1045', 'B-1046', 'B-1047'] } })
    expect(journeySteps(j)[4]!.subtitle).toBe('B-1045 +٢ بانتظارها')
  })

  it('operating university shows the server activations count (frame 04)', () => {
    const j = journey(7, { courses: 5, tiers: 4, offices: 3, batches: 5 }, { activations: 1031 })
    const steps = journeySteps(j)
    expect(steps.every((s) => s.state === 'done')).toBe(true)
    expect(steps[4]!.subtitle).toBe('تمت')
    expect(steps[6]!.subtitle).toBe('١٬٠٣١ تفعيل')
  })
})

describe('journeyNext', () => {
  it('gives the Figma copy and the PRD action label', () => {
    expect(journeyNext(journey(0))).toEqual({
      key: 'course',
      title: 'المقررات والمهام',
      description: 'الطالب يشترك بمقررات، ولكل مقرر مهام سريرية بسقف مرضى.',
      actionLabel: 'أضف أول مقرر',
    })
    expect(journeyNext(journey(1))).toEqual({
      key: 'tier',
      title: 'فئات البطاقات',
      description: undefined,
      actionLabel: 'أنشئ فئة',
    })
  })

  it('step 7 has no action (no simulator) and a complete journey has no bar', () => {
    expect(journeyNext(journey(6))?.actionLabel).toBeUndefined()
    expect(journeyNext(journey(7))).toBeNull()
  })
})

describe('server messages', () => {
  it('shows the Arabic message of the specific codes (backend fix #7)', () => {
    expect(
      errorMessage(
        toApiError(409, { code: 'task_in_use', message: 'لا يمكن حذف حالة استخدمها طالب.' }),
      ),
    ).toBe('لا يمكن حذف حالة استخدمها طالب.')
    expect(
      errorMessage(
        toApiError(409, {
          code: 'prefix_locked',
          message: 'لا يمكن تغيير البادئة بعد إنشاء أول دفعة.',
        }),
      ),
    ).toBe('لا يمكن تغيير البادئة بعد إنشاء أول دفعة.')
  })
})
