import { shallowRef, toValue, type MaybeRefOrGetter } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import type { LocationQuery } from 'vue-router'
import { fetchDoctor } from '@/api/patient'

export function useDoctor(id: MaybeRefOrGetter<number>) {
  return useQuery({
    queryKey: ['patient', 'doctor', () => toValue(id)],
    queryFn: () => fetchDoctor(toValue(id)),
  })
}

/** The filters in use, so that going back from a doctor returns to the same results. */
export const lastSearch = shallowRef<LocationQuery>({})
