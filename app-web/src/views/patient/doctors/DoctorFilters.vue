<script setup lang="ts">
/** Filter box (frame 04): one choice per row; pressing the chosen one again removes it. */
import { computed } from 'vue'
import { useQuery } from '@tanstack/vue-query'
import { fetchDoctorFilters, type DoctorSearch } from '@/api/patient'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import IconFilter from '@/assets/figma/filter.svg?component'

const props = defineProps<{ search: DoctorSearch }>()
const emit = defineEmits<{ change: [Partial<DoctorSearch>] }>()

const filters = useQuery({ queryKey: ['patient', 'filters'], queryFn: fetchDoctorFilters })
const groups = computed(() => {
  const { treatments = [], universities = [], cities = [] } = filters.data.value ?? {}
  const plain = (all: string[]) => all.map((name) => ({ value: name, label: name }))
  return [
    { key: 'treatment' as const, options: plain(treatments) },
    {
      key: 'university_id' as const,
      options: universities.map((u) => ({ value: u.id, label: u.name })),
    },
    { key: 'city' as const, options: plain(cities) },
  ].filter((group) => group.options.length)
})
const active = computed(() => groups.value.some(({ key }) => props.search[key] !== undefined))
const clear = { treatment: undefined, university_id: undefined, city: undefined }
</script>

<template>
  <div
    v-if="filters.isPending.value"
    aria-hidden="true"
    class="h-40 animate-pulse rounded-xl bg-mist"
  />
  <section v-else-if="groups.length" class="flex flex-col gap-2 rounded-xl bg-mist p-3">
    <div class="flex min-h-5 items-center gap-2">
      <FigmaIcon :icon="IconFilter" class="text-icon-brand" />
      <h2 class="type-label-strong text-primary">{{ $t('doctors.filter') }}</h2>
      <button
        v-if="active"
        type="button"
        class="focus-ring -my-2.5 ms-auto rounded-xs md:my-0 type-label-strong text-brand-text hover:underline"
        @click="emit('change', clear)"
      >
        {{ $t('doctors.clear') }}
      </button>
    </div>
    <div
      v-for="group in groups"
      :key="group.key"
      role="group"
      :aria-label="$t(`doctors.groups.${group.key}`)"
      class="flex flex-wrap gap-2"
    >
      <button
        v-for="option in group.options"
        :key="option.value"
        type="button"
        :aria-pressed="search[group.key] === option.value"
        :class="[
          'focus-ring min-h-8 rounded-full border px-3 py-1 type-supporting transition-colors',
          search[group.key] === option.value
            ? 'border-brand bg-brand text-on-brand'
            : 'border-soft bg-surface text-primary hover:bg-mist-2',
        ]"
        @click="
          emit('change', {
            [group.key]: search[group.key] === option.value ? undefined : option.value,
          })
        "
      >
        {{ option.label }}
      </button>
    </div>
  </section>
</template>
