<script setup lang="ts">
/**
 * Page header (Figma frames 01, 17, 31): optional breadcrumb (12 px, link in brand underlined),
 * H1 26 px ExtraBold with an optional pill, 13 px muted description, and the action at the inline end.
 */
import type { RouteLocationRaw } from 'vue-router'

defineProps<{
  title: string
  description?: string
  breadcrumb?: { label: string; to?: RouteLocationRaw }[]
}>()
</script>

<template>
  <header class="flex flex-wrap items-end gap-3">
    <div class="flex min-w-[220px] flex-1 flex-col gap-1">
      <nav v-if="breadcrumb?.length" :aria-label="$t('common.breadcrumb')" class="type-meta">
        <ol class="flex flex-wrap items-center gap-1">
          <li v-for="(crumb, i) in breadcrumb" :key="i" class="flex items-center gap-1">
            <span v-if="i > 0" class="text-muted" aria-hidden="true">/</span>
            <RouterLink v-if="crumb.to" :to="crumb.to" class="focus-ring text-brand-text underline">
              {{ crumb.label }}
            </RouterLink>
            <span v-else class="text-muted" aria-current="page">{{ crumb.label }}</span>
          </li>
        </ol>
      </nav>
      <div class="flex flex-wrap items-center gap-2.5">
        <h1 class="type-page-title text-heading text-balance">{{ title }}</h1>
        <slot name="pill" />
      </div>
      <p v-if="description || $slots.description" class="type-supporting text-muted">
        <slot name="description">{{ description }}</slot>
      </p>
    </div>
    <div v-if="$slots.actions" class="flex shrink-0 items-center gap-2.5">
      <slot name="actions" />
    </div>
  </header>
</template>
