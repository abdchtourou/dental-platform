import { useQuery } from '@tanstack/vue-query'
import { fetchMedicalConditions } from '@/api/patient'

/** The conditions the admins defined. */
export function useMedicalConditions() {
  return useQuery({
    queryKey: ['patient', 'medical-conditions'],
    queryFn: fetchMedicalConditions,
    staleTime: Infinity,
  })
}
