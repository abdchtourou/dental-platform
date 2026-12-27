<script setup lang="ts">
/** Round picture of a person: 46 px, always the same icon (the platform keeps no photos of people). */
import FigmaIcon from './FigmaIcon.vue'
import IconUser from '@/assets/figma/user.svg?component'
</script>

<template>
  <span class="grid size-11.5 shrink-0 place-items-center rounded-full bg-mist text-icon-brand">
    <FigmaIcon :icon="IconUser" />
  </span>
</template>
