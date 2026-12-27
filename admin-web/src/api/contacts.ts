/**
 * «بحاجة تواصل»: whom the team writes to on WhatsApp. «تم التواصل» closes the line and, for an offered seat,
 * starts the patient's 24 hours. Names and phones are sensitive: never logged, never in the page URL.
 */
import { api, unwrap, type Schemas } from './client'

export type Contact = Schemas['Contact']
export type ContactList = Schemas['ContactList']
export type ContactStatus = Contact['status']
export type ContactKind = Contact['kind']

export const CONTACT_KINDS: ContactKind[] = ['seat_offered', 'new_booking', 'booking_answered']

export const contactKeys = {
  all: ['contacts'] as const,
  list: (status: ContactStatus, kind: ContactKind | 'all', page: number) =>
    ['contacts', 'list', status, kind, page] as const,
}

export async function listContacts(
  status: ContactStatus,
  kind: ContactKind | 'all',
  page: number,
): Promise<ContactList> {
  return unwrap(
    api.GET('/admin/contacts', {
      params: { query: { status, ...(kind === 'all' ? {} : { kind }), page, page_size: 20 } },
    }),
  )
}

export async function markContacted(id: number): Promise<Contact> {
  return unwrap(api.POST('/admin/contacts/{contact}/done', { params: { path: { contact: id } } }))
}
