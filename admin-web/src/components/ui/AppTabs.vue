<script setup lang="ts">
/**
 * Tabs with counters (Figma frame 31, 215:12615): 28 px gap, 2 px brand underline on the active tab,
 * 14 px Medium secondary / Bold brand, counter 11 px muted after the label. Keyboard and ARIA by Reka.
 */
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui'
import { formatNumber } from '@/lib/format'

export interface TabItem {
  value: string
  label: string
  count?: number | null
}

defineProps<{ tabs: TabItem[]; label?: string }>()
const model = defineModel<string>({ required: true })
</script>

<template>
  <TabsRoot v-model="model" dir="rtl" activation-mode="manual">
    <TabsList :aria-label="label" class="relative flex gap-7 overflow-x-auto border-b border-soft">
      <TabsTrigger
        v-for="tab in tabs"
        :key="tab.value"
        :value="tab.value"
        class="focus-ring -mb-px flex shrink-0 items-start gap-1.5 border-b-2 border-transparent px-0.5 pb-3 type-tab text-secondary data-[state=active]:border-brand data-[state=active]:font-bold data-[state=active]:text-brand-text"
      >
        <span>{{ tab.label }}</span>
        <span
          v-if="tab.count !== undefined && tab.count !== null"
          class="pt-0.5 type-counter text-muted"
        >
          {{ formatNumber(tab.count) }}
        </span>
      </TabsTrigger>
    </TabsList>
    <TabsContent
      v-for="tab in tabs"
      :key="tab.value"
      :value="tab.value"
      class="pt-5 focus-visible:outline-none"
    >
      <slot :name="tab.value" />
    </TabsContent>
  </TabsRoot>
</template>
