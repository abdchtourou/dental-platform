const ARABIC_INDIC = '٠١٢٣٤٥٦٧٨٩'
const EASTERN_ARABIC = '۰۱۲۳۴۵۶۷۸۹' // Persian/Urdu keyboards

/** Converts Arabic-Indic (and Persian) digits to Latin digits; other characters are kept. */
export function toLatinDigits(value: string): string {
  let out = ''
  for (const ch of value) {
    let idx = ARABIC_INDIC.indexOf(ch)
    if (idx === -1) idx = EASTERN_ARABIC.indexOf(ch)
    out += idx === -1 ? ch : String(idx)
  }
  return out
}

/** Converts Latin digits to Arabic-Indic digits (for display only). */
export function toArabicDigits(value: string | number): string {
  return String(value).replace(/[0-9]/g, (d) => ARABIC_INDIC[Number(d)] ?? d)
}

/**
 * Parses a whole number typed with Arabic-Indic or Latin digits, with or without group separators
 * (`,` `٬` `.` spaces). Returns null when the text has no digits or contains anything else.
 */
export function parseWholeNumber(value: string): number | null {
  const latin = toLatinDigits(value).replace(/[\s,٬'’]/g, '')
  if (!/^\d+$/.test(latin)) return null
  const n = Number(latin)
  return Number.isSafeInteger(n) ? n : null
}
