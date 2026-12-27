<script setup lang="ts">
/** The student's account (frames 09, 42). */
import { computed } from 'vue'
import { useSessionStore } from '@/stores/session'
import { useThemeStore } from '@/stores/theme'
import { useLogout } from '@/composables/useLogout'
import { useStudentCourses } from '@/composables/useStudentCourses'
import { useVerificationState } from '@/composables/useVerificationState'
import { formatNumber, formatPercent } from '@/lib/format'
import { counted } from '@/lib/plural'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import ListRow from '@/components/ui/ListRow.vue'
import TopBar from '@/components/ui/TopBar.vue'
import UserAvatar from '@/components/ui/UserAvatar.vue'
import { Moon } from 'lucide-vue-next'
import IconDoc from '@/assets/figma/doc.svg?component'
import IconLogout from '@/assets/figma/logout.svg?component'
import IconTooth from '@/assets/figma/tooth.svg?component'
import IconUser from '@/assets/figma/user.svg?component'

const session = useSessionStore()
const theme = useThemeStore()
const { loggingOut, logout } = useLogout()
const { state, tone } = useVerificationState()
const { courses, pending, error, done, required } = useStudentCourses()

const known = computed(() => !pending.value && !error.value)
const stats = computed(() => [
  { key: 'courses', value: known.value ? formatNumber(courses.value.length) : '—' },
  {
    key: 'tasks',
    value: known.value ? formatNumber(courses.value.flatMap((c) => c.tasks).length) : '—',
  },
  {
    key: 'progress',
    value: known.value && required.value ? formatPercent(done.value / required.value) : '—',
  },
])
const place = computed(() =>
  [session.student?.university?.name, session.student?.academic_year_label]
    .filter(Boolean)
    .join(' · '),
)
</script>

<template>
  <TopBar :title="$t('nav.account')" />
  <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
    <div class="flex min-w-0 flex-col gap-4">
      <section
        class="flex items-center gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
      >
        <UserAvatar />
        <div class="min-w-0 flex-1">
          <h2 class="type-notice-title break-words text-primary">
            {{ session.student?.full_name }}
          </h2>
          <p class="type-supporting text-secondary">
            <bdi dir="ltr">{{ session.student?.university_number }}</bdi>
          </p>
          <p class="type-supporting text-secondary">{{ place }}</p>
        </div>
        <AppPill :tone="tone">{{ $t(`account.status.${state}`) }}</AppPill>
      </section>
      <h2 class="type-label-strong text-secondary">{{ $t('account.summary') }}</h2>
      <dl class="grid grid-cols-3 gap-2">
        <div
          v-for="stat in stats"
          :key="stat.key"
          class="flex flex-col-reverse items-center gap-0.5 rounded-xl border border-soft bg-surface p-3 shadow-card"
        >
          <dt class="type-supporting text-secondary">{{ $t(`account.stats.${stat.key}`) }}</dt>
          <dd class="type-card-title text-heading">{{ stat.value }}</dd>
        </div>
      </dl>
    </div>
    <div class="flex min-w-0 flex-col gap-4">
      <h2 class="type-label-strong text-secondary">{{ $t('account.settings') }}</h2>
      <ListRow :icon="IconUser" :title="t('details.title')" :to="{ name: 'student-details' }" />
      <ListRow
        :icon="IconDoc"
        :title="t('documents.title')"
        :meta="t(`documents.row.${state}`)"
        :to="{ name: 'student-documents' }"
      />
      <ListRow
        :icon="IconTooth"
        :title="t('myCourses.title')"
        :meta="known ? counted('openCourses', courses.length) : undefined"
        :to="{ name: 'student-courses' }"
      />
      <label class="block cursor-pointer">
        <ListRow :icon="Moon" :title="t('account.dark')">
          <template #end>
            <input
              type="checkbox"
              class="me-1 size-5 accent-brand"
              :checked="theme.isDark"
              @change="theme.toggle()"
            />
          </template>
        </ListRow>
      </label>
      <AppButton block variant="danger-soft" :loading="loggingOut" @click="logout">
        <template #icon><FigmaIcon :icon="IconLogout" /></template>
        {{ $t(loggingOut ? 'account.loggingOut' : 'account.logout') }}
      </AppButton>
    </div>
  </div>
</template>
