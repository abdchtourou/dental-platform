<script setup lang="ts">
/** Privacy policy (frame 03.2). A first text: the final legal one must come from the administration. */
import { computed } from 'vue'
import { useSessionStore } from '@/stores/session'
import TopBar from '@/components/ui/TopBar.vue'

const session = useSessionStore()
const back = computed(() => ({
  name: session.patient?.medical_profile_completed ? 'patient-account' : 'patient-file',
}))
const sections = ['what', 'why', 'who', 'edit']
</script>

<template>
  <TopBar :title="$t('privacy.title')" :back="back" />
  <div class="flex max-w-[720px] flex-col gap-6">
    <section v-for="key in sections" :key="key" class="flex flex-col gap-1.5">
      <h2 class="type-label-strong text-primary">{{ $t(`privacy.${key}.title`) }}</h2>
      <p class="type-body text-secondary">{{ $t(`privacy.${key}.body`) }}</p>
    </section>
  </div>
</template>
