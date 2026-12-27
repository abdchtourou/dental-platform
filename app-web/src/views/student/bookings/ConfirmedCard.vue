<script setup lang="ts">
/** A confirmed case with the patient's number, until it is marked as done (frames 36, 37). */
import { computed, ref } from 'vue'
import { useMutation } from '@tanstack/vue-query'
import { completeBooking, type Booking } from '@/api/student'
import { useRefreshBookings } from '@/composables/useBookings'
import { useToastStore } from '@/stores/toast'
import { errorMessage } from '@/lib/errorMessage'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import AppSheet from '@/components/ui/AppSheet.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import UserAvatar from '@/components/ui/UserAvatar.vue'
import PhoneRow from '@/components/ui/PhoneRow.vue'
import IconCheck from '@/assets/figma/check.svg?component'

const props = defineProps<{ booking: Booking }>()
const toast = useToastStore()
const refresh = useRefreshBookings()

const name = computed(() => props.booking.patient?.full_name ?? '')
const done = computed(() => props.booking.status === 'done')
const asking = ref(false)

const complete = useMutation({
  mutationFn: () => completeBooking(props.booking.id!),
  onSuccess: async () => {
    await refresh()
    asking.value = false
    toast.success(t('bookings.completed'))
  },
})
function ask() {
  complete.reset()
  asking.value = true
}
</script>

<template>
  <article class="flex flex-col gap-3 rounded-xl border border-soft bg-surface p-4 shadow-card">
    <div class="flex items-center gap-3">
      <UserAvatar />
      <div class="min-w-0 flex-1">
        <h2 class="type-notice-title">
          <RouterLink
            :to="{ name: 'student-booking', params: { id: booking.id } }"
            class="focus-ring rounded-xs text-primary hover:underline"
          >
            {{ name }}
          </RouterLink>
        </h2>
        <p class="type-supporting text-secondary">{{ booking.task?.task_name }}</p>
      </div>
      <AppPill :tone="done ? 'succ' : 'brand'">
        {{ $t(done ? 'bookings.done' : 'bookings.accepted') }}
      </AppPill>
    </div>
    <PhoneRow v-if="booking.patient?.phone" :phone="booking.patient.phone" :name="name" />
    <template v-if="!done">
      <AppButton size="sm" block @click="ask">
        <template #icon><FigmaIcon :icon="IconCheck" class="size-4.5" /></template>
        {{ $t('bookings.complete') }}
      </AppButton>
      <p class="type-supporting text-secondary">{{ $t('bookings.noCancel') }}</p>
      <AppSheet
        v-model:open="asking"
        :title="$t('bookings.completeTitle')"
        :description="$t('bookings.completeBody', { name })"
      >
        <NoteBox v-if="complete.isError.value" tone="err" live>
          {{ errorMessage(complete.error.value) }}
        </NoteBox>
        <AppButton block :loading="complete.isPending.value" @click="complete.mutate()">
          {{ $t(complete.isPending.value ? 'bookings.completing' : 'bookings.completeConfirm') }}
        </AppButton>
        <AppButton block variant="secondary" @click="asking = false">
          {{ $t('booking.rejectSheet.cancel') }}
        </AppButton>
      </AppSheet>
    </template>
  </article>
</template>
