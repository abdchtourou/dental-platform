<script setup lang="ts">
/** Photos the student added to a task. One that can't be loaded is left out. */
import { computed, ref } from 'vue'
import type { DoctorTask } from '@/api/patient'
import { formatNumber } from '@/lib/format'

const props = defineProps<{ task: DoctorTask }>()
const broken = ref<number[]>([])
const photos = computed(() => props.task.images.filter((image) => !broken.value.includes(image.id)))
</script>

<template>
  <ul v-if="photos.length" class="flex flex-wrap gap-2">
    <li v-for="(photo, index) in photos" :key="photo.id">
      <a
        :href="photo.url"
        target="_blank"
        rel="noopener"
        class="focus-ring block size-16 overflow-hidden rounded-xs bg-mist"
      >
        <img
          :src="photo.url"
          :alt="$t('doctor.photo', { n: formatNumber(index + 1), task: task.task_name })"
          class="size-full object-cover"
          @error="broken.push(photo.id)"
        />
      </a>
    </li>
  </ul>
</template>
