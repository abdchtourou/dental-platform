<script setup lang="ts">
/**
 * Main action of a page. Phones: stays above the tabs while the page scrolls. From 860 px: a line under
 * the content, as in the desktop frames.
 */
</script>

<template>
  <div
    class="sticky bottom-(--nav-height) z-20 -mx-5 mt-auto -mb-6 flex flex-col gap-2 border-t border-soft bg-paper px-5 pt-3 pb-4 sm:-mx-8 sm:px-8 md:static md:mx-0 md:mt-0 md:mb-0 md:px-0 md:pb-0"
  >
    <slot />
  </div>
</template>
