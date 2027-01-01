import { canonicalSerial } from './serial'

/** One card of the export file (docs/card_qr_format.md): the codes exist nowhere else. */
export interface PrintedCard {
  serial: string
  activationCode: string
  backupCode: string
}

const HEADER = 'serial,activation_code,backup_code'

/** Reads the CSV of «تصدير للطبع». Null when it is any other file, or one of its lines is damaged. */
export function parseCardFile(text: string): PrintedCard[] | null {
  const [header, ...lines] = text
    .replace(/^\uFEFF/, '')
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean)
  if (header !== HEADER || lines.length === 0) return null

  const cards: PrintedCard[] = []
  for (const line of lines) {
    const [serial = '', activationCode = '', backupCode = '', ...rest] = line.split(',')
    const valid =
      rest.length === 0 &&
      canonicalSerial(serial) === serial &&
      /^[A-Z0-9]+$/.test(activationCode) &&
      /^[A-Z0-9-]+$/.test(backupCode)
    if (!valid) return null
    cards.push({ serial, activationCode, backupCode })
  }
  return cards
}

/** What the QR under the scratch layer holds; the student app accepts nothing else. */
export function activationQrText(card: PrintedCard): string {
  return `v1:${card.serial}:${card.activationCode}`
}
