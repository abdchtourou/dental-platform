<script setup lang="ts">
/** Who treats: name, university and city, and an optional line of treatments (frames 04, 08). */
import type { University } from '@/api/patient'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import UserAvatar from '@/components/ui/UserAvatar.vue'
import IconTooth from '@/assets/figma/tooth.svg?component'
import IconUniversity from '@/assets/figma/university.svg?component'

defineProps<{ name: string; university: University; treatments?: string }>()
</script>

<template>
  <div class="flex items-center gap-3">
    <UserAvatar />
    <div class="min-w-0 flex-1">
      <h2 class="type-button break-words text-primary">
        <slot>{{ name }}</slot>
      </h2>
      <p class="mt-0.5 flex items-start gap-1.5 type-supporting text-secondary">
        <FigmaIcon :icon="IconUniversity" class="mt-0.75 size-3.5 text-icon-brand" />
        <span class="min-w-0 break-words">{{ university.name }} · {{ university.city }}</span>
      </p>
      <p v-if="treatments" class="mt-0.5 flex items-start gap-1.5 type-supporting text-secondary">
        <FigmaIcon :icon="IconTooth" class="mt-0.75 size-3.5 text-icon-brand" />
        <span class="min-w-0 break-words">{{ treatments }}</span>
      </p>
    </div>
  </div>
</template>
