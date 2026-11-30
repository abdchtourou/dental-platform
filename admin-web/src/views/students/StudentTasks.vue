<script setup lang="ts">
/**
 * The student's tasks with their photos (backend fix #25), and photo removal (PRD 04-SUP: a photo that
 * shows a patient's face, personal data or abuse). Every role with `task_images.remove` may remove one:
 * a confirmation with a required reason (≥ 3 characters, the server's rule), DELETE
 * /admin/task-images/{id}, then the profile is refetched. A 404 means someone already removed it: the
 * dialog closes, a toast says so and the list refreshes.
 *
 * The photo `url` is a public link to the re-encoded image; it is used only as an <img> source with no
 * referrer, never fetched through the API client or logged.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { Trash2 } from 'lucide-vue-next'
import { removeTaskImage, studentKeys, type StudentTask, type TaskImage } from '@/api/students'
import { isApiError } from '@/api/errors'
import { useSessionStore } from '@/stores/session'
import { useToastStore } from '@/stores/toast'
import { formatNumber } from '@/lib/format'
import AppPill from '@/components/ui/AppPill.vue'
import AppModal from '@/components/ui/AppModal.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'

const REASON_MIN = 3

const props = defineProps<{ studentId: number; tasks: StudentTask[] }>()
const { t } = useI18n()
const session = useSessionStore()
const toast = useToastStore()
const queryClient = useQueryClient()
const canRemove = computed(() => session.can('task_images.remove'))

const zoomed = ref<{ task: StudentTask; image: TaskImage } | null>(null)
const zoomOpen = computed({
  get: () => zoomed.value !== null,
  set: (open) => {
    if (!open) zoomed.value = null
  },
})

const removing = ref<{ task: StudentTask; image: TaskImage } | null>(null)
const removeOpen = computed({
  get: () => removing.value !== null,
  set: (open) => {
    if (!open && !remove.isPending.value) removing.value = null
  },
})
function askRemove(task: StudentTask, image: TaskImage) {
  remove.reset()
  zoomed.value = null
  removing.value = { task, image }
}

async function refresh() {
  await queryClient.invalidateQueries({ queryKey: studentKeys.detail(props.studentId) })
}
const remove = useMutation({
  mutationFn: (reason: string) => removeTaskImage(removing.value!.image.id, reason),
  onSuccess: async () => {
    removing.value = null
    toast.success(t('students.tasks.removed'))
    await refresh()
  },
  onError: async (e) => {
    if (isApiError(e) && e.status === 404) {
      removing.value = null
      toast.warn(t('students.tasks.alreadyRemoved'))
      await refresh()
    }
  },
})
const removeError = computed(() =>
  remove.error.value && !(isApiError(remove.error.value) && remove.error.value.status === 404)
    ? remove.error.value
    : undefined,
)

function taskTitle(task: StudentTask) {
  return task.task_name ?? t('students.tasks.untitled')
}
</script>

<template>
  <section class="flex flex-col gap-3" :aria-labelledby="`tasks-title-${studentId}`">
    <h3 :id="`tasks-title-${studentId}`" class="type-section-title text-primary">
      {{ t('students.tasks.title') }}
    </h3>
    <p v-if="tasks.length === 0" class="type-supporting text-muted">
      {{ t('students.tasks.none') }}
    </p>
    <ul v-else class="flex flex-col gap-3">
      <li
        v-for="task in tasks"
        :key="task.id"
        class="flex flex-col gap-2.5 rounded-lg border border-soft p-3.5"
        :data-testid="`student-task-${task.id}`"
      >
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span class="flex min-w-0 flex-col gap-0.5">
            <span class="type-label-strong text-primary">{{ taskTitle(task) }}</span>
            <span class="type-meta text-muted">
              {{ task.course?.name ?? '—' }} ·
              {{
                t('students.tasks.patients', {
                  filled: formatNumber(task.filled_patients),
                  required: formatNumber(task.required_patients),
                })
              }}
            </span>
          </span>
          <AppPill :tone="task.status === 'open' ? 'succ' : 'neu'">
            {{ t(`students.tasks.status.${task.status}`) }}
          </AppPill>
        </div>
        <p v-if="task.images.length === 0" class="type-meta text-muted">
          {{ t('students.tasks.noPhotos') }}
        </p>
        <ul v-else class="flex flex-wrap gap-2.5" :aria-label="t('students.tasks.photos')">
          <li
            v-for="(image, i) in task.images"
            :key="image.id"
            class="relative"
            :data-testid="`task-image-${image.id}`"
          >
            <button
              type="button"
              class="focus-ring block rounded-md"
              :aria-label="
                t('students.tasks.zoom', { n: formatNumber(i + 1), task: taskTitle(task) })
              "
              @click="zoomed = { task, image }"
            >
              <img
                :src="image.url"
                alt=""
                referrerpolicy="no-referrer"
                loading="lazy"
                decoding="async"
                class="size-24 rounded-md border border-soft bg-mist-2 object-cover"
              />
            </button>
            <button
              v-if="canRemove"
              type="button"
              class="focus-ring absolute end-1 top-1 grid size-10 place-items-center rounded-sm bg-surface text-error shadow-card hover:bg-error-surface sm:size-8"
              :aria-label="
                t('students.tasks.remove', { n: formatNumber(i + 1), task: taskTitle(task) })
              "
              @click="askRemove(task, image)"
            >
              <Trash2 :size="16" :stroke-width="1.8" aria-hidden="true" />
            </button>
          </li>
        </ul>
      </li>
    </ul>

    <AppModal v-model:open="zoomOpen" :title="zoomed ? taskTitle(zoomed.task) : ''" :width="900">
      <img
        v-if="zoomed"
        :src="zoomed.image.url"
        :alt="t('students.tasks.photoOf', { task: taskTitle(zoomed.task) })"
        referrerpolicy="no-referrer"
        class="mx-auto max-h-[70dvh] max-w-full object-contain"
      />
    </AppModal>

    <ConfirmDialog
      v-if="canRemove"
      v-model:open="removeOpen"
      :title="t('students.tasks.removeTitle')"
      :confirm-label="t('students.tasks.removeConfirm')"
      tone="danger"
      :reason-label="t('students.tasks.reason')"
      :reason-min-length="REASON_MIN"
      :busy="remove.isPending.value"
      :error="removeError"
      @confirm="remove.mutate($event)"
    >
      <div class="flex items-start gap-3">
        <img
          v-if="removing"
          :src="removing.image.url"
          alt=""
          referrerpolicy="no-referrer"
          class="size-16 shrink-0 rounded-md border border-soft object-cover"
        />
        <p>
          {{ t('students.tasks.removeBody', { task: removing ? taskTitle(removing.task) : '' }) }}
        </p>
      </div>
    </ConfirmDialog>
  </section>
</template>
