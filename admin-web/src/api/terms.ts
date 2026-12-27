/**
 * Terms: when the free course of each student opens and ends. Days are YYYY-MM-DD in Asia/Damascus,
 * both included. Every role reads the list; POST / PATCH need `terms.manage`. There is no delete.
 */
import { api, unwrap, type Schemas } from './client'

export type Term = Schemas['Term']
export type TermCreate = Schemas['TermCreate']
export type TermUpdate = Schemas['TermUpdate']

export const termKeys = { all: ['terms'] as const }

export async function listTerms(): Promise<Term[]> {
  return (await unwrap(api.GET('/admin/terms'))).data
}

export async function createTerm(body: TermCreate): Promise<Term> {
  return unwrap(api.POST('/admin/terms', { body }))
}

export async function updateTerm(id: number, body: TermUpdate): Promise<Term> {
  return unwrap(api.PATCH('/admin/terms/{term}', { params: { path: { term: id } }, body }))
}

/** Only the fields that changed (PATCH). */
export function termPatch(term: Term, next: TermCreate): TermUpdate {
  const patch: TermUpdate = {}
  if (next.name_ar !== term.name_ar) patch.name_ar = next.name_ar
  if (next.starts_on !== term.starts_on) patch.starts_on = next.starts_on
  if (next.ends_on !== term.ends_on) patch.ends_on = next.ends_on
  return patch
}
