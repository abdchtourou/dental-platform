<script setup lang="ts">
/**
 * Frame for the pages before sign-in (frame 01): the logo and its line above the content. Phones: right
 * on the paper background, as drawn. From 520 px: inside a white card in the middle of the page.
 * `pattern` adds the shapes at the bottom of the patient's frame on phones. `hideTitle` keeps the title for screen readers only, where the design draws none.
 */
import BrandLogo from './BrandLogo.vue'
import AuthPattern from '@/assets/figma/auth-pattern.svg?component'

defineProps<{ title: string; subtitle?: string; hideTitle?: boolean; pattern?: boolean }>()
</script>

<template>
  <main
    class="flex min-h-dvh flex-col items-center bg-paper px-5 pt-[calc(4rem+env(safe-area-inset-top))] pb-6 sm:justify-center sm:py-10"
  >
    <section
      class="flex w-full max-w-[440px] flex-col gap-4.5 sm:rounded-2xl sm:border sm:border-soft sm:bg-surface sm:px-8 sm:pt-4 sm:pb-8 sm:shadow-dialog"
    >
      <div class="flex flex-col items-center gap-2.5 px-2 pt-6 pb-2">
        <BrandLogo class="block h-24 w-[199px]" />
        <p class="text-center type-supporting text-muted">{{ $t('app.tagline') }}</p>
      </div>
      <header :class="hideTitle ? 'sr-only' : 'flex flex-col gap-1'">
        <h1 class="type-dialog-title text-heading">{{ title }}</h1>
        <p v-if="subtitle" class="type-supporting text-muted">{{ subtitle }}</p>
      </header>
      <slot />
    </section>
    <div v-if="pattern" class="-mx-5 mt-auto -mb-6 w-[calc(100%+2.5rem)] pt-8 sm:hidden">
      <AuthPattern aria-hidden="true" class="block h-auto w-full" />
    </div>
  </main>
</template>
