<script setup lang="ts">
/** No free seat for the chosen treatment (launch frame 09.1): take a turn, or a seat that is free now. */
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useQuery } from '@tanstack/vue-query'
import { fetchDoctors, type DoctorSearch } from '@/api/patient'
import { turnTitle } from '@/composables/useWaitlist'
import AppButton from '@/components/ui/AppButton.vue'
import ListRow from '@/components/ui/ListRow.vue'
import StateArt from '@/components/ui/StateArt.vue'
import WaitSheet from './WaitSheet.vue'
import ArtSearch from '@/assets/figma/art-search.svg?component'
import IconTooth from '@/assets/figma/tooth.svg?component'

/** `canWait`: no open booking or turn stands in the way. */
const props = defineProps<{ search: DoctorSearch & { treatment: string }; canWait: boolean }>()
const router = useRouter()

const what = computed(() =>
  turnTitle({ treatment: props.search.treatment, city: props.search.city ?? null }),
)
const asking = ref(false)
const opened = ref(0)
function ask() {
  opened.value++
  asking.value = true
}

// Free seats nearby in meaning: the same treatment elsewhere, then other treatments in the same city.
const ROWS_EACH = 2
const elsewhere = useQuery({
  queryKey: computed(() => ['patient', 'doctors', 'elsewhere', props.search.treatment]),
  queryFn: () => fetchDoctors({ treatment: props.search.treatment }, 1),
})
const nearby = useQuery({
  queryKey: computed(() => ['patient', 'doctors', 'nearby', props.search.city]),
  queryFn: () => fetchDoctors({ city: props.search.city }, 1),
  enabled: computed(() => !!props.search.city),
})
const others = computed(() => {
  const { treatment, city } = props.search
  const cities = new Set(elsewhere.data.value?.data.map((d) => d.university.city))
  const treatments = new Set(
    city ? nearby.data.value?.data.flatMap((d) => d.tasks.map((task) => task.task_name)) : [],
  )
  treatments.delete(treatment)
  return [
    ...[...cities].slice(0, ROWS_EACH).map((name) => ({ treatment, city: name })),
    ...[...treatments].slice(0, ROWS_EACH).map((name) => ({ treatment: name, city: city ?? null })),
  ].map((row) => ({ title: turnTitle(row), query: { treatment: row.treatment, city: row.city } }))
})
</script>

<template>
  <StateArt
    small
    :art="ArtSearch"
    :title="$t('waitlist.none.title')"
    :body="canWait ? $t('waitlist.none.body') : undefined"
  >
    <AppButton v-if="canWait" size="sm" class="w-full md:w-auto" @click="ask">
      {{ $t('waitlist.none.action') }}
    </AppButton>
  </StateArt>
  <section v-if="others.length" class="flex flex-col gap-3" aria-labelledby="other-seats">
    <h2 id="other-seats" class="type-label-strong text-secondary">{{ $t('waitlist.others') }}</h2>
    <ul class="grid gap-3 md:grid-cols-2">
      <li v-for="row in others" :key="row.title">
        <ListRow
          :icon="IconTooth"
          :title="row.title"
          :to="{ name: 'patient-doctors', query: row.query }"
        />
      </li>
    </ul>
  </section>
  <WaitSheet
    v-if="opened"
    :key="opened"
    v-model:open="asking"
    :what="what"
    :request="{
      treatment: search.treatment,
      city: search.city,
      university_id: search.university_id,
    }"
    @saved="router.push({ name: 'patient-bookings' })"
  />
</template>
