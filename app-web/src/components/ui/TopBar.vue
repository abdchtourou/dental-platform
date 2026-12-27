<script setup lang="ts">
/** Title of a page (Figma «Mobile / Top bar»). `back`: the page this one belongs to; tab pages have none. */
import type { RouteLocationRaw } from 'vue-router'
import FigmaIcon from './FigmaIcon.vue'
import IconBack from '@/assets/figma/back.svg?component'

defineProps<{ title: string; back?: RouteLocationRaw }>()
</script>

<template>
  <header
    class="-mx-5 flex min-h-12.75 items-center gap-2 border-b border-soft px-5 py-2 sm:-mx-8 sm:px-8 md:mx-0 md:px-0 md:pb-4"
  >
    <RouterLink
      v-if="back"
      :to="back"
      :aria-label="$t('common.back')"
      class="focus-ring -ms-2 -my-1 grid size-10 shrink-0 place-items-center rounded-sm text-primary hover:bg-mist-2"
    >
      <FigmaIcon :icon="IconBack" />
    </RouterLink>
    <h1 class="min-w-0 flex-1 type-screen-title text-heading">{{ title }}</h1>
  </header>
</template>
