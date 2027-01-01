<script setup lang="ts">
/** The university document and its check (frames 10, 11, 45), with the upload when one is needed. */
import { computed, ref, watch } from 'vue'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { uploadDocument, type DocumentType } from '@/api/student'
import { isApiError } from '@/api/errors'
import { VERIFICATION_KEY } from '@/composables/useStudentStatus'
import { useVerificationState } from '@/composables/useVerificationState'
import { useToastStore } from '@/stores/toast'
import { documentError } from '@/lib/documentFile'
import { errorMessage } from '@/lib/errorMessage'
import { formatDate } from '@/lib/format'
import { rejectionReason } from '@/lib/verification'
import { t } from '@/i18n'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill from '@/components/ui/AppPill.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import ListRow from '@/components/ui/ListRow.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TopBar from '@/components/ui/TopBar.vue'
import DocumentFields from '@/components/student/DocumentFields.vue'
import IconClock from '@/assets/figma/clock.svg?component'
import IconDoc from '@/assets/figma/doc.svg?component'
import IconUpload from '@/assets/figma/upload.svg?component'

const queryClient = useQueryClient()
const toast = useToastStore()
const { state, tone, verification } = useVerificationState()

const latest = computed(
  () =>
    [...(verification.data.value?.requests ?? [])].sort((a, b) =>
      (b.submitted_at ?? '').localeCompare(a.submitted_at ?? ''),
    )[0],
)
const reason = computed(() => rejectionReason(verification.data.value?.rejection_reason))

const type = ref<DocumentType>('university_card')
const file = ref<File | null>(null)
const error = ref<string | null>(null)
watch(file, () => (error.value = null))

const upload = useMutation({
  mutationFn: (document: File) => uploadDocument(type.value, document),
  onSuccess: () => {
    file.value = null
    toast.success(t('verification.sent'))
    return queryClient.invalidateQueries({ queryKey: VERIFICATION_KEY })
  },
  onError: (e) => {
    error.value = errorMessage(e)
    // Already sent from another tab, or decided meanwhile: show the current state.
    if (isApiError(e) && e.isConflict) {
      void queryClient.invalidateQueries({ queryKey: VERIFICATION_KEY })
    }
  },
})
function submit() {
  error.value = documentError(file.value)
  if (!error.value && file.value) upload.mutate(file.value)
}
</script>

<template>
  <TopBar :title="$t('documents.title')" :back="{ name: 'student-account' }" />
  <p class="type-supporting text-secondary">{{ $t('documents.intro') }}</p>
  <ErrorState
    v-if="verification.isError.value"
    :error="verification.error.value"
    :retrying="verification.isFetching.value"
    @retry="verification.refetch()"
  />
  <SkeletonList v-else-if="verification.isPending.value" :count="1" />
  <form v-else class="flex flex-1 flex-col gap-4 md:flex-none" novalidate @submit.prevent="submit">
    <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
      <div class="flex min-w-0 flex-col gap-4">
        <ListRow
          v-if="latest"
          :icon="IconDoc"
          :title="t(`documents.types.${latest.document_type}`)"
          :meta="t('documents.sentAt', { date: formatDate(latest.submitted_at) })"
        >
          <template v-if="state !== 'missing'" #end>
            <AppPill :tone="tone">{{ $t(`documents.status.${state}`) }}</AppPill>
          </template>
        </ListRow>
        <ListRow v-else-if="state !== 'verified'" :icon="IconDoc" :title="t('documents.none')" />
        <NoteBox v-if="state === 'verified'" tone="ok">{{ $t('documents.verified') }}</NoteBox>
        <NoteBox v-else-if="state === 'pending'" tone="warn">
          <template #icon><FigmaIcon :icon="IconClock" /></template>
          {{ $t('documents.pending') }}
        </NoteBox>
        <template v-else-if="state === 'rejected'">
          <NoteBox tone="err">
            {{ reason ? $t('documents.rejected', { reason }) : $t('documents.rejectedNoReason') }}
          </NoteBox>
          <NoteBox>{{ $t('documents.resend') }}</NoteBox>
        </template>
      </div>
      <div v-if="verification.data.value?.can_submit" class="flex min-w-0 flex-col gap-4">
        <DocumentFields v-model:type="type" v-model:file="file" :error="error" />
      </div>
    </div>
    <ActionBar v-if="verification.data.value?.can_submit">
      <AppButton type="submit" block :loading="upload.isPending.value">
        <template #icon><FigmaIcon :icon="IconUpload" /></template>
        {{
          $t(
            upload.isPending.value
              ? 'documents.sending'
              : state === 'rejected'
                ? 'documents.sendAgain'
                : 'documents.send',
          )
        }}
      </AppButton>
    </ActionBar>
  </form>
</template>
