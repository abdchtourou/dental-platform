<script setup lang="ts">
/** «خذ دورك» (launch frame 09.1): the consent starts empty; the turn is not saved without it. */
import { computed, ref, watch } from 'vue'
import type { JoinWaitlist } from '@/api/patient'
import { useJoinWaitlist, useWaitlist } from '@/composables/useWaitlist'
import { useSessionStore } from '@/stores/session'
import { errorMessage } from '@/lib/errorMessage'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import AppSheet from '@/components/ui/AppSheet.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import OptionTile from '@/components/ui/OptionTile.vue'
import IconClock from '@/assets/figma/clock.svg?component'

const props = defineProps<{ what: string; request: JoinWaitlist }>()
const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ saved: [] }>()

const session = useSessionStore()
const { consented } = useWaitlist()
// Given once, it is not asked again.
const asks = !consented.value
const agreed = ref(false)
const missing = ref(false)
watch(agreed, () => (missing.value = false))

const description = computed(() =>
  // The isolates keep the number in one piece inside the Arabic sentence.
  t('waitlist.sheet.body', {
    what: props.what,
    phone: `\u2066${session.patient?.phone ?? ''}\u2069`,
  }),
)
const join = useJoinWaitlist({
  onSaved: () => {
    open.value = false
    emit('saved')
  },
})
function submit() {
  missing.value = asks && !agreed.value
  if (!missing.value) join.mutate({ ...props.request, whatsapp_consent: agreed.value })
}
</script>

<template>
  <AppSheet
    v-model:open="open"
    :title="$t('waitlist.sheet.title')"
    :description="description"
    tone="warn"
  >
    <template #icon><FigmaIcon :icon="IconClock" /></template>
    <OptionTile
      v-if="asks"
      v-model="agreed"
      value="whatsapp"
      :label="$t('waitlist.sheet.consent')"
    />
    <NoteBox v-if="missing || join.isError.value" tone="err" live>
      {{ missing ? $t('waitlist.sheet.missing') : errorMessage(join.error.value) }}
    </NoteBox>
    <AppButton block :loading="join.isPending.value" @click="submit">
      {{ $t(join.isPending.value ? 'waitlist.sheet.saving' : 'waitlist.sheet.save') }}
    </AppButton>
    <AppButton block variant="secondary" @click="open = false">
      {{ $t('waitlist.sheet.back') }}
    </AppButton>
  </AppSheet>
</template>
