<script setup lang="ts">
/** The patient's account and medical file (frame 24). */
import { computed, ref } from 'vue'
import { Moon, Trash2 } from 'lucide-vue-next'
import { useSessionStore } from '@/stores/session'
import { useThemeStore } from '@/stores/theme'
import { useLogout } from '@/composables/useLogout'
import { formatNumber } from '@/lib/format'
import { fileEntries, type FileEntry } from '@/lib/patientProfile'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import InfoRows from '@/components/ui/InfoRows.vue'
import ListRow from '@/components/ui/ListRow.vue'
import TopBar from '@/components/ui/TopBar.vue'
import UserAvatar from '@/components/ui/UserAvatar.vue'
import RemoveConditionSheet from './RemoveConditionSheet.vue'
import IconDoc from '@/assets/figma/doc.svg?component'
import IconLogout from '@/assets/figma/logout.svg?component'
import IconPhone from '@/assets/figma/phone.svg?component'
import IconPlus from '@/assets/figma/plus.svg?component'

const session = useSessionStore()
const theme = useThemeStore()
const { loggingOut, logout } = useLogout()

const patient = computed(() => session.patient)
const rows = computed(() => {
  const p = patient.value
  if (!p) return []
  return [
    { label: t('booking.name'), value: p.full_name },
    { label: t('patientFile.age'), value: t('booking.age', { n: formatNumber(p.age) }) },
    { label: t('patientFile.gender'), value: t(`booking.genders.${p.gender}`) },
    { label: t('booking.city'), value: p.city },
    { label: t('auth.email'), value: p.email, ltr: true },
  ]
})
const conditions = computed(() => (patient.value ? fileEntries(patient.value) : []))

/** Stays set while the sheet closes. */
const removed = ref<FileEntry | null>(null)
const removing = ref(false)
// A new number per opening, so that the sheet never shows an earlier error.
const asked = ref(0)
function askToRemove(entry: FileEntry) {
  removed.value = entry
  asked.value++
  removing.value = true
}
</script>

<template>
  <TopBar :title="$t('nav.account')" />
  <div v-if="patient" class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
    <div class="flex min-w-0 flex-col gap-4">
      <section
        class="flex items-center gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card"
      >
        <UserAvatar />
        <div class="min-w-0 flex-1">
          <h2 class="type-button break-words text-primary">{{ patient.full_name }}</h2>
          <p class="type-supporting text-secondary">{{ $t('patientAccount.status') }}</p>
        </div>
      </section>
      <div class="flex items-center justify-between gap-3">
        <h2 class="type-label-strong text-secondary">{{ $t('patientAccount.basics') }}</h2>
        <RouterLink
          :to="{ name: 'patient-details' }"
          :aria-label="$t('basics.title')"
          class="focus-ring -my-2.5 inline-flex items-center justify-end rounded-xs type-label-strong text-brand-text hover:underline md:my-0"
        >
          {{ $t('patientAccount.edit') }}
        </RouterLink>
      </div>
      <section class="rounded-xl border border-soft bg-surface p-4 shadow-card">
        <InfoRows :rows="rows" />
        <p class="mt-3 flex items-center gap-3 border-t border-soft pt-3">
          <FigmaIcon :icon="IconPhone" class="text-icon-brand" />
          <span class="sr-only">{{ $t('register.phone') }}</span>
          <bdi dir="ltr" class="min-w-0 type-supporting break-all text-primary">
            {{ patient.phone }}
          </bdi>
          <RouterLink
            :to="{ name: 'patient-phone' }"
            :aria-label="$t('phone.title')"
            class="focus-ring ms-auto inline-flex items-center justify-end rounded-xs type-label-strong text-brand-text hover:underline"
          >
            {{ $t('patientAccount.edit') }}
          </RouterLink>
        </p>
      </section>
    </div>
    <div class="flex min-w-0 flex-col gap-4">
      <div class="flex items-center justify-between gap-3">
        <h2 class="type-label-strong text-secondary">{{ $t('patientAccount.conditions') }}</h2>
        <AppButton size="sm" :to="{ name: 'patient-condition' }">
          <template #icon><FigmaIcon :icon="IconPlus" /></template>
          {{ $t('patientAccount.add') }}
        </AppButton>
      </div>
      <ul v-if="conditions.length" class="flex flex-col gap-4">
        <li
          v-for="condition in conditions"
          :key="condition.key"
          class="flex min-h-14.5 items-center gap-3 rounded-xl bg-mist-2 p-3"
        >
          <span
            class="grid size-8.5 shrink-0 place-items-center rounded-md bg-mist text-icon-brand"
          >
            <FigmaIcon :icon="IconDoc" />
          </span>
          <span class="min-w-0 flex-1 type-label break-words whitespace-pre-line text-primary">{{
            condition.text
          }}</span>
          <span class="shrink-0 type-supporting text-secondary">
            {{ $t('patientAccount.visible') }}
          </span>
          <button
            type="button"
            :aria-label="$t('removal.action', { name: condition.text })"
            class="focus-ring -my-1 -me-1 grid size-10 shrink-0 cursor-pointer place-items-center rounded-sm text-error hover:bg-error-surface"
            @click="askToRemove(condition)"
          >
            <Trash2 class="size-4.5" aria-hidden="true" />
          </button>
        </li>
      </ul>
      <p v-else class="rounded-xl bg-mist-2 p-4 type-supporting text-secondary">
        {{ $t('patientAccount.none') }}
      </p>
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
  <RemoveConditionSheet v-if="removed" :key="asked" v-model:open="removing" :entry="removed" />
</template>
