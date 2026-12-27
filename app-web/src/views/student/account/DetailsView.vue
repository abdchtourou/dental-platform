<script setup lang="ts">
/** The student's data (frame 43). The server has no way to change it from here, so it is read only. */
import { computed } from 'vue'
import { useSessionStore } from '@/stores/session'
import { t } from '@/i18n'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import InfoRows from '@/components/ui/InfoRows.vue'
import TopBar from '@/components/ui/TopBar.vue'
import IconMail from '@/assets/figma/mail.svg?component'
import IconPhone from '@/assets/figma/phone.svg?component'

const session = useSessionStore()
const rows = computed(() => {
  const s = session.student
  return [
    { label: t('register.fullName'), value: s?.full_name ?? '—' },
    { label: t('register.universityNumber'), value: s?.university_number ?? '—', ltr: true },
    { label: t('register.year'), value: s?.academic_year_label ?? '—' },
    { label: t('register.university'), value: s?.university?.name ?? '—' },
    { label: t('register.faculty'), value: t('register.dentistry') },
  ]
})
const contact = computed(() => [
  { icon: IconPhone, label: t('register.phone'), value: session.student?.phone },
  { icon: IconMail, label: t('auth.email'), value: session.student?.email },
])
</script>

<template>
  <TopBar :title="$t('details.title')" :back="{ name: 'student-account' }" />
  <p class="type-supporting text-secondary">{{ $t('details.note') }}</p>
  <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
    <section class="flex min-w-0 flex-col gap-4">
      <h2 class="type-label-strong text-secondary">{{ $t('details.academic') }}</h2>
      <div class="rounded-xl border border-soft bg-surface p-4 shadow-card">
        <InfoRows :rows="rows" />
      </div>
    </section>
    <section class="flex min-w-0 flex-col gap-4">
      <h2 class="type-label-strong text-secondary">{{ $t('details.contact') }}</h2>
      <dl class="flex flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card">
        <div v-for="item in contact" :key="item.label" class="flex items-center gap-3">
          <dt class="order-2 shrink-0 text-icon-brand">
            <FigmaIcon :icon="item.icon" />
            <span class="sr-only">{{ item.label }}</span>
          </dt>
          <dd class="min-w-0 flex-1 type-supporting break-all text-primary">
            <bdi dir="ltr">{{ item.value ?? '—' }}</bdi>
          </dd>
        </div>
      </dl>
    </section>
  </div>
</template>
