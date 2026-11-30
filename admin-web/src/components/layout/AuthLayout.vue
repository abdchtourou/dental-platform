<script setup lang="ts">
/**
 * Frame for the sign-in screens (no Figma frame exists for them): the sidebar's logo and «ADMIN CONSOLE»
 * eyebrow above a white dialog-style card (radius 20, dialog shadow) on the paper background.
 */
import logoUrl from '@/assets/figma/logo.png'

defineProps<{ title: string; subtitle?: string; width?: number }>()
</script>

<template>
  <main class="flex min-h-dvh items-center justify-center bg-paper px-4 py-10">
    <div class="flex w-full flex-col items-center gap-6" :style="{ maxWidth: `${width ?? 440}px` }">
      <div class="flex flex-col items-center gap-1">
        <span
          role="img"
          :aria-label="$t('app.name')"
          class="brand-logo block h-16 w-[51px]"
          :style="{ '--logo-url': `url(${logoUrl})` }"
        />
        <span class="type-eyebrow text-muted" dir="ltr">{{ $t('app.consoleLabel') }}</span>
      </div>
      <section
        class="flex w-full flex-col gap-4 rounded-2xl border border-soft bg-surface px-6 py-6 shadow-dialog sm:px-8"
      >
        <header class="flex flex-col gap-1">
          <h1 class="type-dialog-title text-primary">{{ title }}</h1>
          <p v-if="subtitle" class="type-supporting text-muted">{{ subtitle }}</p>
        </header>
        <slot />
      </section>
    </div>
  </main>
</template>
