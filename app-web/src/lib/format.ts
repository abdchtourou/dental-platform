/**
 * Display formatting. Numbers use Arabic-Indic digits (locale ar-EG) as in the Figma frames,
 * money is whole Syrian pounds («ل.س»), and timestamps (UTC from the API) are shown in Asia/Damascus.
 */
export const LOCALE = 'ar-EG'
export const TIME_ZONE = 'Asia/Damascus'
export const CURRENCY = 'ل.س'

const integerFormat = new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 0 })
const oneDecimalFormat = new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 1 })
const percentFormat = new Intl.NumberFormat(LOCALE, { style: 'percent', maximumFractionDigits: 0 })

export function formatNumber(value: number | null | undefined): string {
  if (value === null || value === undefined || Number.isNaN(value)) return '—'
  return integerFormat.format(value)
}

/** «٣٠٠٬٠٠٠ ل.س» */
export function formatMoney(value: number | null | undefined): string {
  if (value === null || value === undefined || Number.isNaN(value)) return '—'
  return `${integerFormat.format(value)} ${CURRENCY}`
}

/** «٣١٫١» (millions, one decimal) used by the home stat card «مليون ل.س». */
export function formatMillions(value: number | null | undefined): string {
  if (value === null || value === undefined || Number.isNaN(value)) return '—'
  return oneDecimalFormat.format(value / 1_000_000)
}

/** «١٫٢ م.ب» (frame 03); small files in «ك.ب». */
export function formatFileSize(bytes: number): string {
  if (bytes < 1024 * 1024) return `${integerFormat.format(Math.max(1, bytes / 1024))} ك.ب`
  return `${oneDecimalFormat.format(bytes / 1024 / 1024)} م.ب`
}

/** «٥٠٪». Accepts a ratio (0–1). */
export function formatPercent(ratio: number | null | undefined): string {
  if (ratio === null || ratio === undefined || Number.isNaN(ratio)) return '—'
  return percentFormat.format(ratio)
}

const dateTimeFormat = new Intl.DateTimeFormat(LOCALE, {
  timeZone: TIME_ZONE,
  year: 'numeric',
  month: 'short',
  day: 'numeric',
  hour: 'numeric',
  minute: '2-digit',
})
const dateFormat = new Intl.DateTimeFormat(LOCALE, {
  timeZone: TIME_ZONE,
  year: 'numeric',
  month: 'short',
  day: 'numeric',
})

const timeFormat = new Intl.DateTimeFormat(LOCALE, {
  timeZone: TIME_ZONE,
  hour: 'numeric',
  minute: '2-digit',
})

function toDate(value: string | Date | null | undefined): Date | null {
  if (!value) return null
  const d = value instanceof Date ? value : new Date(value)
  return Number.isNaN(d.getTime()) ? null : d
}

export function formatDateTime(value: string | Date | null | undefined): string {
  const d = toDate(value)
  return d ? dateTimeFormat.format(d) : '—'
}

/** «١٠:٤٤ م» in Damascus time. */
export function formatTime(value: string | Date | null | undefined): string {
  const d = toDate(value)
  return d ? timeFormat.format(d) : '—'
}

export function formatDate(value: string | Date | null | undefined): string {
  const d = toDate(value)
  return d ? dateFormat.format(d) : '—'
}

const relativeFormat = new Intl.RelativeTimeFormat(LOCALE, { numeric: 'auto' })

/** «منذ ٥ ساعات». `now` is injectable for tests. */
export function formatRelative(
  value: string | Date | null | undefined,
  now: Date = new Date(),
): string {
  const d = toDate(value)
  if (!d) return '—'
  const seconds = Math.round((d.getTime() - now.getTime()) / 1000)
  const abs = Math.abs(seconds)
  if (abs < 60) return relativeFormat.format(seconds, 'second')
  if (abs < 3600) return relativeFormat.format(Math.round(seconds / 60), 'minute')
  if (abs < 86400) return relativeFormat.format(Math.round(seconds / 3600), 'hour')
  if (abs < 86400 * 30) return relativeFormat.format(Math.round(seconds / 86400), 'day')
  return formatDate(d)
}

const dayPartsFormat = new Intl.DateTimeFormat('en-CA', {
  timeZone: TIME_ZONE,
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
})

/** Calendar day in Damascus as YYYY-MM-DD (Latin digits, for comparisons). */
export function damascusDay(value: string | Date | null | undefined): string | null {
  const d = toDate(value)
  return d ? dayPartsFormat.format(d) : null
}

/** «٢٠٢٦/٠٩/٢٧» (frames 37–40), in Damascus time. */
export function formatNumericDate(value: string | Date | null | undefined): string {
  const d = toDate(value)
  if (!d) return '—'
  const [y, m, day] = dayPartsFormat.format(d).split('-')
  return integerFormatNoGroup(`${y}/${m}/${day}`)
}

function integerFormatNoGroup(text: string): string {
  return text.replace(/[0-9]/g, (c) => '٠١٢٣٤٥٦٧٨٩'[Number(c)]!)
}

/** Whole calendar days (Damascus) between `value` and `now`; null when invalid. */
export function daysSince(
  value: string | Date | null | undefined,
  now: Date = new Date(),
): number | null {
  const d = toDate(value)
  if (!d) return null
  const a = Date.parse(`${damascusDay(d)}T00:00:00Z`)
  const b = Date.parse(`${damascusDay(now)}T00:00:00Z`)
  return Math.max(0, Math.round((b - a) / 86_400_000))
}

const pluralRules = new Intl.PluralRules('ar')

/** Arabic plural category of n (zero, one, two, few, many, other) for i18n keys. */
export function arabicPlural(n: number): Intl.LDMLPluralRule {
  return pluralRules.select(n)
}
