import { DOCUMENT_MAX_BYTES, DOCUMENT_MIME_TYPES } from '@/api/student'
import { t } from '@/i18n'

/** The Arabic reason a document can't be uploaded, or null when it is fine. */
export function documentError(file: File | null): string | null {
  if (!file) return t('document.required')
  if (!DOCUMENT_MIME_TYPES.includes(file.type)) return t('document.wrongType')
  if (file.size > DOCUMENT_MAX_BYTES) return t('document.tooBig')
  return null
}
