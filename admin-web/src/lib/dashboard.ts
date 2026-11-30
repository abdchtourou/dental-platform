/** Pure helpers for the F5 screens (unit-tested in src/lib/__tests__/dashboard.spec.ts). */
import type { RouteLocationRaw } from 'vue-router'
import type { Permission } from '@/stores/session'
import type { AdminPatch, AdminRow, NeedsActionItem, NeedsActionKey } from '@/api/admins'
import { PASSWORD_MIN } from '@/api/admins'
import type { JourneyStepKey } from '@/api/catalog'
import { formatMillions, formatMoney, formatNumber, formatPercent, formatRelative } from './format'
import { t, te } from '@/i18n'

export interface NeedsActionTarget {
  /** Page the button opens (the API's `target` is an API path, not a page). */
  to: RouteLocationRaw
  /** Permission needed to open that page; without it the item shows no button. */
  permission: Permission
}

export const NEEDS_ACTION_TARGETS: Record<NeedsActionKey, NeedsActionTarget> = {
  pending_verifications: { to: { name: 'verifications' }, permission: 'verifications.review' },
  batches_to_export: {
    to: { name: 'batches', query: { filter: 'awaiting_print' } },
    permission: 'read',
  },
  batches_to_deliver: {
    to: { name: 'batches', query: { filter: 'awaiting_delivery' } },
    permission: 'read',
  },
  open_reports: { to: { name: 'patients', query: { reports: 'open' } }, permission: 'read' },
  open_fraud_alerts: { to: { name: 'activation-log' }, permission: 'cards.lookup' },
  overdue_offices: { to: { name: 'offices', query: { filter: 'overdue' } }, permission: 'read' },
}

export function isKnownNeedsAction(key: string): key is NeedsActionKey {
  return key in NEEDS_ACTION_TARGETS
}

/** Visible items: known keys with a count, in the server's order (it already omits zeros). */
export function visibleNeedsAction<T extends { key: string; count: number }>(items: T[]): T[] {
  return items.filter((i) => i.count > 0 && isKnownNeedsAction(i.key))
}

export interface NeedsActionRow {
  /** Unique within the list (`key` or `key:id`). */
  id: string
  key: NeedsActionKey
  title: string
  hint: string
  actionLabel: string
  /** null when the role can't open that page (the row shows no button). */
  to: RouteLocationRaw | null
}

/** Item keys the frames draw one row per item for (01/02); the others stay one counted row. */
const PER_ITEM: NeedsActionKey[] = [
  'batches_to_export',
  'batches_to_deliver',
  'open_reports',
  'overdue_offices',
]

function itemRow(
  key: NeedsActionKey,
  item: NeedsActionItem['items'][number],
): Omit<NeedsActionRow, 'to' | 'actionLabel'> & { to: RouteLocationRaw } {
  const base = `home.needs.items.${key}`
  switch (key) {
    case 'batches_to_export':
    case 'batches_to_deliver':
      return {
        id: `${key}:${item.id}`,
        key,
        title: t(`${base}.row`, { code: item.code ?? '' }),
        hint: t('home.needs.batchHint', {
          university: item.university?.name ?? '',
          count: formatNumber(item.quantity ?? 0),
        }),
        to: { name: 'batches', params: { id: item.id } },
      }
    case 'open_reports': {
      const typeKey = `reports.types.${item.type}`
      return {
        id: `${key}:${item.id}`,
        key,
        title: t(`${base}.row`, {
          type: te(typeKey) ? t(typeKey) : t('reports.types.unknown', { type: item.type ?? '' }),
        }),
        hint: t('home.needs.reportHint', {
          patient: item.patient?.full_name ?? '',
          student: item.student?.full_name ?? '',
          when: formatRelative(item.created_at),
        }),
        to: { name: 'patients', params: { reportId: item.id } },
      }
    }
    default:
      return {
        id: `${key}:${item.id}`,
        key,
        title: t(`${base}.row`, { name: item.name ?? '' }),
        hint: t('home.needs.officeHint', {
          university: item.university?.name ?? '',
          amount: formatMoney(item.balance ?? 0),
        }),
        to: { name: 'offices', params: { id: item.id } },
      }
  }
}

/**
 * The «يحتاج إجراء» rows (frames 01/02): batches, reports and offices one row per item (the API sends
 * the first few, backend fix #26), with a «N أخرى» row to the full list when there are more;
 * verifications and fraud alerts one counted row with the API's Arabic label. Buttons only for roles
 * that can open the page.
 */
export function needsActionRows(
  items: NeedsActionItem[],
  can: (p: Permission) => boolean,
): NeedsActionRow[] {
  const rows: NeedsActionRow[] = []
  for (const item of visibleNeedsAction(items)) {
    const key = item.key
    const target = NEEDS_ACTION_TARGETS[key]
    const allowed = can(target.permission)
    const base = `home.needs.items.${key}`
    if (PER_ITEM.includes(key) && item.items.length > 0) {
      for (const it of item.items) {
        const row = itemRow(key, it)
        rows.push({ ...row, actionLabel: t(`${base}.action`), to: allowed ? row.to : null })
      }
      const rest = item.count - item.items.length
      if (rest > 0) {
        rows.push({
          id: `${key}:more`,
          key,
          title: t('home.needs.more', { n: formatNumber(rest), label: item.label }),
          hint: t(`${base}.hint`),
          actionLabel: t('home.needs.showAll'),
          to: allowed ? target.to : null,
        })
      }
      continue
    }
    rows.push({
      id: key,
      key,
      title: `${formatNumber(item.count)} ${item.label}`,
      hint: t(`${base}.hint`),
      actionLabel: t(`${base}.action`),
      to: allowed ? target.to : null,
    })
  }
  return rows
}

/** «٥٠٪», or «—» when no card reached an office yet (no rate to speak of). */
export function activationRateLabel(rate: { rate: number; delivered_cards: number }): string {
  return rate.delivered_cards > 0 ? formatPercent(rate.rate) : '—'
}

/** Owed by offices: «٣١٫١ مليون ل.س» from one million up (frame 01), the full amount below. */
export function owedDisplay(amount: number): { value: string; unit: string } {
  if (Math.abs(amount) >= 1_000_000) return { value: formatMillions(amount), unit: 'مليون ل.س' }
  const [value, ...unit] = formatMoney(amount).split(' ')
  return { value: value ?? '', unit: unit.join(' ') }
}

export type PasswordProblem = 'required' | 'tooShort' | 'sameAsEmail' | 'mismatch'

/** Client-side checks mirroring the API (min 12, not the email); `confirm` only on the account page. */
export function passwordProblem(
  password: string,
  options: { email?: string; confirm?: string } = {},
): PasswordProblem | null {
  if (!password) return 'required'
  if (password.length < PASSWORD_MIN) return 'tooShort'
  if (options.email && password.trim().toLowerCase() === options.email.trim().toLowerCase()) {
    return 'sameAsEmail'
  }
  if (options.confirm !== undefined && options.confirm !== password) return 'mismatch'
  return null
}

/** What a panel-user edit changes that needs a confirmation (role change, deactivation). */
export function editConfirmations(before: AdminRow, patch: AdminPatch): ('role' | 'deactivate')[] {
  const out: ('role' | 'deactivate')[] = []
  if (patch.role !== undefined && patch.role !== before.role) out.push('role')
  if (patch.is_active === false && before.is_active) out.push('deactivate')
  return out
}

/** Only the fields that changed (PATCH sends nothing else). */
export function adminPatch(before: AdminRow, form: Required<AdminPatch>): AdminPatch {
  const patch: AdminPatch = {}
  if (form.full_name.trim() !== before.full_name) patch.full_name = form.full_name.trim()
  if (form.role !== before.role) patch.role = form.role
  if (form.is_active !== before.is_active) patch.is_active = form.is_active
  return patch
}

/**
 * Where the Home journey's next-step button goes (the same places as F1's university page): the
 * university tabs for setup steps, the batches page for batch work. `activation` has no button
 * (the simulator isn't built, F1 #25).
 */
export function journeyTarget(
  key: JourneyStepKey,
  universityId: number,
): { to: RouteLocationRaw; permission: Permission } | null {
  const tab = (name: 'courses' | 'tiers' | 'settings') => ({
    name: 'university',
    params: { id: universityId, tab: name },
  })
  switch (key) {
    case 'course':
      return { to: tab('courses'), permission: 'catalog.manage' }
    case 'tier':
      return { to: tab('tiers'), permission: 'catalog.manage' }
    case 'office':
      return { to: tab('settings'), permission: 'catalog.manage' }
    case 'batch':
      return {
        to: { name: 'batches', query: { new: '1', university_id: String(universityId) } },
        permission: 'batches.create',
      }
    case 'printed':
      return {
        to: { name: 'batches', query: { filter: 'awaiting_print' } },
        permission: 'batches.create',
      }
    case 'delivered':
      return {
        to: { name: 'batches', query: { filter: 'awaiting_delivery' } },
        permission: 'batches.deliver',
      }
    default:
      return null
  }
}
