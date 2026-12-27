<script setup lang="ts">
/** Asks before a condition leaves the medical file. Not in the frames: they only add conditions. */
import { useProfileUpdate } from '@/composables/useProfileUpdate'
import { errorMessage } from '@/lib/errorMessage'
import { withoutEntry, type FileEntry } from '@/lib/patientProfile'
import { t } from '@/i18n'
import AppButton from '@/components/ui/AppButton.vue'
import AppSheet from '@/components/ui/AppSheet.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const props = defineProps<{ entry: FileEntry }>()
const open = defineModel<boolean>('open', { required: true })

const remove = useProfileUpdate((patient) => withoutEntry(patient, props.entry), t('removal.done'))
function submit() {
  remove.mutate(undefined, { onSuccess: () => (open.value = false) })
}
</script>

<template>
  <AppSheet
    v-model:open="open"
    :title="$t('removal.title')"
    :description="$t('removal.body', { name: entry.text })"
  >
    <NoteBox v-if="remove.isError.value" tone="err" live>
      {{ errorMessage(remove.error.value) }}
    </NoteBox>
    <AppButton block variant="danger-soft" :loading="remove.isPending.value" @click="submit">
      {{ $t(remove.isPending.value ? 'removal.sending' : 'removal.confirm') }}
    </AppButton>
    <AppButton block variant="secondary" @click="open = false">
      {{ $t('booking.rejectSheet.cancel') }}
    </AppButton>
  </AppSheet>
</template>
