<script setup lang="ts">
/** A student in the search results (frame 04). The whole card opens the student's page. */
import { computed } from 'vue'
import type { Doctor } from '@/api/patient'
import { formatNumber } from '@/lib/format'
import { counted } from '@/lib/plural'
import { t } from '@/i18n'
import AppPill from '@/components/ui/AppPill.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import DoctorHeading from '@/components/patient/DoctorHeading.vue'
import IconCheck from '@/assets/figma/check.svg?component'

const props = defineProps<{ doctor: Doctor }>()

const more = computed(() => props.doctor.tasks_count - props.doctor.tasks.length)
const treatments = computed(() => {
  const names = props.doctor.tasks.map((task) => task.task_name).join(' · ')
  return more.value > 0 ? `${names} · ${t('doctors.more', { n: formatNumber(more.value) })}` : names
})
// The answer holds the first tasks only: with more of them the total of the seats isn't known.
const seats = computed(() =>
  more.value > 0
    ? t('doctors.seatsOpen')
    : counted(
        'seatsOpen',
        props.doctor.tasks.reduce((n, task) => n + task.seats_remaining, 0),
      ),
)
</script>

<template>
  <article
    class="relative flex min-w-0 flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card transition-colors hover:bg-mist-2"
  >
    <DoctorHeading
      :name="doctor.full_name"
      :university="doctor.university"
      :treatments="treatments"
    >
      <RouterLink
        :to="{ name: 'patient-doctor', params: { id: doctor.id } }"
        class="focus-visible:outline-none after:absolute after:inset-0 after:rounded-xl focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-(--focus-ring)"
      >
        {{ doctor.full_name }}
      </RouterLink>
    </DoctorHeading>
    <AppPill tone="succ" :dot="false" class="mt-auto self-start">
      <FigmaIcon :icon="IconCheck" class="size-3" />
      {{ seats }}
    </AppPill>
  </article>
</template>
