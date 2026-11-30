/**
 * Turns the backend journey (7 steps computed server-side, PRD 05-UNI) into what the JourneyStepper shows: step states, the small line under each step
 * (Figma frames 01, 04, 08, 31) and the «الخطوة التالية» bar.
 */
import type { Journey, JourneyStepKey } from '@/api/catalog'
import type { JourneyStep } from '@/components/domain/JourneyStepper.vue'
import { t, te } from '@/i18n'
import { formatNumber } from './format'

export const JOURNEY_ORDER: JourneyStepKey[] = [
  'course',
  'tier',
  'office',
  'batch',
  'printed',
  'delivered',
  'activation',
]

export interface JourneyNext {
  key: JourneyStepKey
  title: string
  description?: string
  actionLabel?: string
}

function countLine(n: number, unitKey: string, noneKey: string): string {
  return n > 0 ? `${formatNumber(n)} ${t(unitKey)}` : t(noneKey)
}

/**
 * Step states and lines from the server journey: per-step counts, the codes of the batches waiting to be
 * printed / delivered and the activations all come from the API (backend fixes #9 and #31), so the
 * university page and the Home dashboard show the same thing.
 */
export function journeySteps(journey: Journey): JourneyStep[] {
  const byKey = new Map(journey.steps.map((s) => [s.key, s]))
  const done = (key: JourneyStepKey) => byKey.get(key)?.done ?? false
  const count = (key: JourneyStepKey) => byKey.get(key)?.count ?? 0
  const waiting = (key: JourneyStepKey) => byKey.get(key)?.waiting_batches ?? []
  const current = journey.next_step

  function waitingLine(key: 'printed' | 'delivered', msg: string): string | null {
    const codes = waiting(key)
    if (codes.length === 0) return null
    const code = codes.length > 1 ? `${codes[0]} +${formatNumber(codes.length - 1)}` : codes[0]
    return t(msg, { code })
  }

  const subtitle: Record<JourneyStepKey, string> = {
    course: countLine(count('course'), 'journey.units.course', 'journey.none.course'),
    tier: countLine(count('tier'), 'journey.units.tier', 'journey.none.tier'),
    office: countLine(count('office'), 'journey.units.office', 'journey.none.office'),
    batch: countLine(count('batch'), 'journey.units.batch', 'journey.none.batch'),
    printed:
      waitingLine('printed', 'journey.waitingF') ??
      (done('printed') ? t('journey.doneLine') : t('common.none')),
    delivered:
      waitingLine('delivered', 'journey.waitingM') ??
      (done('delivered') ? t('journey.doneLine') : t('common.none')),
    activation:
      journey.activations > 0
        ? `${formatNumber(journey.activations)} ${t('journey.units.activation')}`
        : done('activation')
          ? t('journey.doneLine')
          : t('journey.none.activation'),
  }

  return JOURNEY_ORDER.map((key) => ({
    key,
    title: t(`journey.steps.${key}`),
    subtitle: subtitle[key],
    state: done(key) ? 'done' : key === current ? 'current' : 'upcoming',
  }))
}

/** The next-step bar; null when every step is done (the green «تعمل بالكامل» bar is shown instead). */
export function journeyNext(journey: Journey): JourneyNext | null {
  const key = journey.next_step
  if (!key) return null
  const description = `journey.next.${key}.description`
  const action = `journey.next.${key}.action`
  return {
    key,
    title: t(`journey.steps.${key}`),
    description: te(description) ? t(description) : undefined,
    actionLabel: te(action) ? t(action) : undefined,
  }
}
