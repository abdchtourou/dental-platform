import { shallowRef } from 'vue'
import type { Card, CheckedCard } from '@/api/student'

/**
 * The card between its check and the choice of its courses. In memory only: its code is a secret that
 * still opens courses, so it is never written to storage, the address or the browser history. A reload
 * asks for the card again.
 */
const scanned = shallowRef<{ card: Card; checked: CheckedCard; course: number | null } | null>(null)

export function useScannedCard() {
  return scanned
}
