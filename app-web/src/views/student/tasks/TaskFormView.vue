<script setup lang="ts">
/**
 * What patients read about a task (frames 24, 25, 49). Nothing typed is lost when saving fails: the reason
 * shows above the button, and trying again sends only what has not been saved yet.
 */
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import {
  addTaskImages,
  createTask,
  deleteTaskImage,
  fetchSubscription,
  TASK_DESCRIPTION_MAX,
  TASK_DESCRIPTION_MIN,
  updateTask,
  type TaskImage,
} from '@/api/student'
import { isApiError } from '@/api/errors'
import { useStudentStatus } from '@/composables/useStudentStatus'
import { useToastStore } from '@/stores/toast'
import { parseWholeNumber } from '@/lib/digits'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { formatNumber } from '@/lib/format'
import { t } from '@/i18n'
import ActionBar from '@/components/ui/ActionBar.vue'
import AppButton from '@/components/ui/AppButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import ErrorState from '@/components/ui/ErrorState.vue'
import FormField from '@/components/ui/FormField.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import SkeletonList from '@/components/ui/SkeletonList.vue'
import TextArea from '@/components/ui/TextArea.vue'
import TextInput from '@/components/ui/TextInput.vue'
import TopBar from '@/components/ui/TopBar.vue'
import TaskImages from './TaskImages.vue'

const route = useRoute()
const router = useRouter()
const queryClient = useQueryClient()
const toast = useToastStore()
const { verified } = useStudentStatus()

const subscriptionId = Number(route.params.subscription)
const definitionId = Number(route.params.definition)
const subscription = useQuery({
  queryKey: ['student', 'subscription', subscriptionId],
  queryFn: () => fetchSubscription(subscriptionId),
  enabled: verified,
})
const task = computed(() =>
  subscription.data.value?.tasks.find((x) => x.definition_id === definitionId),
)
const template = computed(() =>
  subscription.data.value?.available_templates.find((x) => x.id === definitionId),
)
const name = computed(() => task.value?.task_name ?? template.value?.task_name)
const cap = computed(() => task.value?.max_patients ?? template.value?.patients_per_task ?? 0)

const description = ref('')
const patients = ref('')
const kept = ref<TaskImage[]>([])
const added = ref<File[]>([])
/** Filled once: a later refresh of the data must not overwrite what is being typed. */
const filled = ref(false)
watch(
  () => subscription.data.value,
  (data) => {
    if (!data || filled.value) return
    filled.value = true
    if (!task.value) return
    description.value = task.value.description
    patients.value = formatNumber(task.value.required_patients)
    kept.value = [...task.value.images]
  },
  { immediate: true },
)

const errors = ref<{ description?: string; patients?: string }>({})
const failure = ref<string | null>(null)
// A corrected field loses its message at once.
watch(description, () => (errors.value.description = undefined))
watch(patients, () => (errors.value.patients = undefined))

function validate() {
  const length = description.value.trim().length
  const count = parseWholeNumber(patients.value)
  errors.value = {}
  if (length < TASK_DESCRIPTION_MIN) errors.value.description = t('task.errors.short')
  else if (length > TASK_DESCRIPTION_MAX) errors.value.description = t('task.errors.long')
  if (count === null || count < 1 || count > cap.value) {
    errors.value.patients = t('task.errors.patients', { n: formatNumber(cap.value) })
  }
  return Object.keys(errors.value).length === 0 && count !== null
    ? { description: description.value.trim(), required_patients: count }
    : null
}

/** Photos removed on the server so far, so a second try does not ask for them again. */
const removed = new Set<number>()
const save = useMutation({
  mutationFn: async (input: { description: string; required_patients: number }) => {
    const current = task.value
    if (!current) return createTask(subscriptionId, definitionId, input, added.value)
    await updateTask(current.id, input)
    for (const image of current.images) {
      if (removed.has(image.id) || kept.value.some((k) => k.id === image.id)) continue
      await deleteTaskImage(current.id, image.id)
      removed.add(image.id)
    }
    if (added.value.length) await addTaskImages(current.id, added.value)
  },
  onSuccess: () => {
    toast.success(t('task.saved'))
    return router.push({ name: 'student-tasks' })
  },
  onError: (e) => {
    const fields = fieldErrors(e)
    errors.value = { description: fields.description, patients: fields.required_patients }
    failure.value =
      isApiError(e) && e.isNetwork
        ? t('task.failed')
        : t('task.failedReason', { reason: errorMessage(e) })
  },
  onSettled: () => {
    void queryClient.invalidateQueries({ queryKey: ['student', 'subscription', subscriptionId] })
    void queryClient.invalidateQueries({ queryKey: ['student', 'subscriptions'] })
  },
})
function submit() {
  if (save.isPending.value) return
  failure.value = null
  const input = validate()
  if (input) save.mutate(input)
}
</script>

<template>
  <TopBar :title="$t('task.title')" :back="{ name: 'student-tasks' }" />
  <ErrorState
    v-if="subscription.isError.value && !filled"
    :error="subscription.error.value"
    :retrying="subscription.isFetching.value"
    @retry="subscription.refetch()"
  />
  <SkeletonList v-else-if="!filled" />
  <EmptyState v-else-if="!name" :message="$t('task.missing')" />
  <form v-else class="flex flex-1 flex-col gap-4 md:flex-none" novalidate @submit.prevent="submit">
    <div class="grid items-start gap-4 md:grid-cols-2 md:gap-6">
      <div class="flex min-w-0 flex-col gap-4">
        <h2 class="type-notice-title text-primary">{{ subscription.data.value?.course?.name }}</h2>
        <div class="flex items-center justify-between gap-3 rounded-md bg-mist p-3">
          <span class="type-body text-primary">{{ name }}</span>
          <span class="shrink-0 type-supporting text-secondary">
            {{ $t('task.cap', { n: formatNumber(cap) }) }}
          </span>
        </div>
        <FormField
          v-slot="{ id, describedBy, invalid }"
          :label="$t('task.description')"
          :error="errors.description"
        >
          <TextArea
            :id="id"
            v-model="description"
            :aria-describedby="describedBy"
            :invalid="invalid"
            :placeholder="$t('task.descriptionExample')"
          />
        </FormField>
      </div>
      <div class="flex min-w-0 flex-col gap-4">
        <TaskImages v-model:kept="kept" v-model:added="added" :disabled="save.isPending.value" />
        <FormField
          v-slot="{ id, describedBy, invalid }"
          :label="$t('task.patients', { n: formatNumber(cap) })"
          :error="errors.patients"
        >
          <TextInput
            :id="id"
            v-model="patients"
            :aria-describedby="describedBy"
            :invalid="invalid"
            :placeholder="formatNumber(cap)"
            inputmode="numeric"
            autocomplete="off"
          />
        </FormField>
        <NoteBox tone="warn">{{ $t('task.warning') }}</NoteBox>
      </div>
    </div>
    <ActionBar>
      <NoteBox v-if="failure" tone="err" live>{{ failure }}</NoteBox>
      <AppButton type="submit" block :loading="save.isPending.value">
        {{ $t(save.isPending.value ? 'task.saving' : failure ? 'common.retry' : 'task.save') }}
      </AppButton>
    </ActionBar>
  </form>
</template>
