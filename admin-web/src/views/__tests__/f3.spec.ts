import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { i18n } from '@/i18n'
import DocumentViewer from '@/components/domain/DocumentViewer.vue'
import { NAV_GROUPS } from '@/app/navigation'
import { toApiError } from '@/api/errors'
import { errorMessage } from '@/lib/errorMessage'
import { REJECTION_REASONS, detailQueryOptions } from '@/api/verifications'
import {
  initial,
  isDateRangeValid,
  nextPendingAfterConflict,
  secondsUntil,
  shortDevice,
} from '@/lib/verification'
import openapi from '../../../docs/openapi.json'

const global = { plugins: [i18n, createPinia()] }
const SIGNED = 'http://api.test/api/admin/verifications/7/document?admin=1&expires=1&signature=abc'

describe('verification helpers', () => {
  it('counts the seconds left on the signed link', () => {
    const now = Date.parse('2026-11-29T10:00:00Z')
    expect(secondsUntil('2026-11-29T10:05:00Z', now)).toBe(300)
    expect(secondsUntil('2026-11-29T09:59:00Z', now)).toBe(0)
    expect(secondsUntil('not a date', now)).toBe(0)
  })

  it('picks the next pending request after a 409, or null for the empty queue', () => {
    expect(nextPendingAfterConflict([4, 5, 6], 4)).toBe(5)
    expect(nextPendingAfterConflict([5, 6], 4)).toBe(5)
    expect(nextPendingAfterConflict([4], 4)).toBeNull()
    expect(nextPendingAfterConflict([], 4)).toBeNull()
  })

  it('formats the avatar letter, device ids and the date range', () => {
    expect(initial(' ريم قاسم')).toBe('ر')
    expect(initial('')).toBe('؟')
    expect(shortDevice('b9f2c1e0-installation-id-e7c2')).toBe('…-id-e7c2')
    expect(shortDevice('android-e7c2d4')).toBe('android-e7c2d4')
    expect(shortDevice('5f10')).toBe('5f10')
    expect(isDateRangeValid('2026-11-01', '2026-11-30')).toBe(true)
    expect(isDateRangeValid('2026-11-30', '2026-11-01')).toBe(false)
    expect(isDateRangeValid('', '2026-11-01')).toBe(true)
  })
})

describe('verification API contract', () => {
  it('uses the exact rejection reason keys of the API', () => {
    const keys =
      openapi.paths['/admin/verifications/{verification}/decision'].post.requestBody.content[
        'application/json'
      ].schema.properties.reason.enum
    expect([...REJECTION_REASONS]).toEqual(keys.filter((k) => k !== null))
  })

  it('never refetches the audited detail in the background', () => {
    expect(detailQueryOptions).toMatchObject({
      refetchOnWindowFocus: false,
      refetchOnReconnect: false,
      refetchInterval: false,
      retry: false,
      staleTime: Infinity,
      gcTime: 0,
    })
  })

  it('has an Arabic label for every reason', () => {
    for (const r of REJECTION_REASONS) {
      expect(i18n.global.te(`verifications.reason.options.${r}`)).toBe(true)
    }
  })

  it('translates the 409 codes of F3', () => {
    expect(
      errorMessage(toApiError(409, { code: 'verification_already_decided', message: 'x' })),
    ).toBe('قرّر مراجع آخر هذا الطلب قبلك.')
    expect(errorMessage(toApiError(409, { code: 'alert_already_reviewed', message: 'x' }))).toBe(
      'راجع مدير آخر هذا التنبيه قبلك.',
    )
  })
})

describe('navigation', () => {
  it('needs verifications.review for the verification item (hidden for support)', () => {
    const item = NAV_GROUPS.flatMap((g) => g.items).find((i) => i.routeName === 'verifications')
    expect(item?.permission).toBe('verifications.review')
    const log = NAV_GROUPS.flatMap((g) => g.items).find((i) => i.routeName === 'activation-log')
    expect(log?.permission).toBe('cards.lookup')
  })
})

describe('DocumentViewer', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.useFakeTimers()
    vi.setSystemTime(new Date('2026-11-29T10:00:00Z'))
  })
  afterEach(() => vi.useRealTimers())

  const props = {
    url: SIGNED,
    expiresAt: '2026-11-29T10:05:00Z',
    name: 'ريم قاسم',
    kind: 'image' as const,
  }

  it('shows the signed link with a plain <img> and no referrer, and the time left', async () => {
    const fetchSpy = vi.fn<typeof fetch>()
    vi.stubGlobal('fetch', fetchSpy)
    const w = mount(DocumentViewer, { global, props })
    const img = w.get('img')
    expect(img.attributes('src')).toBe(SIGNED)
    expect(img.attributes('referrerpolicy')).toBe('no-referrer')
    expect(w.text()).toContain('٥:٠٠')
    // The document is never fetched through JavaScript.
    expect(fetchSpy).not.toHaveBeenCalled()
    vi.unstubAllGlobals()
  })

  it('offers a download link (new tab, noopener) and a new link when the image fails', async () => {
    const w = mount(DocumentViewer, { global, props })
    await w.get('img').trigger('error')
    const a = w.get('a')
    expect(a.attributes('href')).toBe(SIGNED)
    expect(a.attributes('target')).toBe('_blank')
    expect(a.attributes('rel')).toBe('noopener noreferrer')
    const refresh = w.findAll('button').find((b) => b.text().includes('طلب رابط جديد'))
    await refresh!.trigger('click')
    expect(w.emitted('refresh')).toHaveLength(1)
  })

  it('a PDF never goes into an <img>: download link right away (document.kind)', () => {
    const w = mount(DocumentViewer, { global, props: { ...props, kind: 'pdf' as const } })
    expect(w.find('img').exists()).toBe(false)
    expect(w.get('[data-testid="document-not-image"]').text()).toContain('PDF')
    expect(w.get('a').attributes('rel')).toBe('noopener noreferrer')
  })

  it('switches to the expired state after 5 minutes and asks for a new link', async () => {
    const w = mount(DocumentViewer, { global, props })
    await w.get('img').trigger('load')
    expect(w.get('button[aria-label="تكبير الوثيقة"]').attributes('disabled')).toBeUndefined()
    vi.advanceTimersByTime(301_000)
    await nextTick()
    expect(w.text()).toContain('انتهت صلاحية رابط الوثيقة')
    expect(w.get('button[aria-label="تكبير الوثيقة"]').attributes('disabled')).toBeDefined()
    const refresh = w.findAll('button').find((b) => b.text().includes('طلب رابط جديد'))
    await refresh!.trigger('click')
    expect(w.emitted('refresh')).toHaveLength(1)
  })
})
