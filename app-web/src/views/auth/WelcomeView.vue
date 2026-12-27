<script setup lang="ts">
/** First page: choose student or patient. Each role has its own sign-in. */
import { ChevronLeft, GraduationCap, UserRound } from 'lucide-vue-next'
import AuthLayout from '@/components/layout/AuthLayout.vue'

const choices = [
  { role: 'student', icon: GraduationCap },
  { role: 'patient', icon: UserRound },
] as const
</script>

<template>
  <AuthLayout :title="$t('welcome.title')" :subtitle="$t('welcome.subtitle')">
    <ul class="flex flex-col gap-3">
      <li v-for="choice in choices" :key="choice.role">
        <RouterLink
          :to="{ name: 'login', params: { role: choice.role } }"
          class="focus-ring flex items-center gap-3 rounded-lg border border-input bg-surface p-4 transition-colors hover:bg-mist-2"
        >
          <span class="grid size-11 shrink-0 place-items-center rounded-md bg-mist text-brand-text">
            <component :is="choice.icon" class="size-5" :stroke-width="1.8" aria-hidden="true" />
          </span>
          <span class="flex min-w-0 flex-1 flex-col">
            <span class="type-section-title text-heading">
              {{ $t(`welcome.${choice.role}.title`) }}
            </span>
            <span class="type-supporting text-muted">{{ $t(`welcome.${choice.role}.body`) }}</span>
          </span>
          <ChevronLeft class="size-5 shrink-0 text-icon-muted" aria-hidden="true" />
        </RouterLink>
      </li>
    </ul>
  </AuthLayout>
</template>
