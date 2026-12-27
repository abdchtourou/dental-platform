<script setup lang="ts">
/** Photos of a task (frames 24, 25): those on the server and those chosen now, and the tile to add more. */
import { onBeforeUnmount, reactive, ref, useId, watch } from 'vue'
import { TASK_IMAGE_TYPES, TASK_IMAGES_MAX, type TaskImage } from '@/api/student'
import { prepareTaskImage } from '@/lib/taskImage'
import { formatNumber } from '@/lib/format'
import { t } from '@/i18n'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import IconClose from '@/assets/figma/close.svg?component'
import IconImage from '@/assets/figma/image.svg?component'
import IconPlus from '@/assets/figma/plus.svg?component'

defineProps<{ disabled?: boolean }>()
const kept = defineModel<TaskImage[]>('kept', { required: true })
const added = defineModel<File[]>('added', { required: true })

const id = useId()
const input = ref<HTMLInputElement | null>(null)
const error = ref<string | null>(null)
const preparing = ref(false)

const previews = new Map<File, string>()
function preview(file: File): string {
  let url = previews.get(file)
  if (!url) previews.set(file, (url = URL.createObjectURL(file)))
  return url
}
watch(added, (files) => {
  for (const [file, url] of previews) {
    if (files.includes(file)) continue
    URL.revokeObjectURL(url)
    previews.delete(file)
  }
})
onBeforeUnmount(() => previews.forEach((url) => URL.revokeObjectURL(url)))

/** A photo that can't be shown leaves the icon of the design in its place. */
const broken = reactive(new Set<string>())
const total = () => kept.value.length + added.value.length

async function choose(event: Event) {
  const files = [...((event.target as HTMLInputElement).files ?? [])]
  if (input.value) input.value.value = ''
  error.value = null
  preparing.value = true
  for (const file of files) {
    if (total() >= TASK_IMAGES_MAX) {
      error.value = t('task.errors.tooMany')
      break
    }
    const image = await prepareTaskImage(file)
    if (image) added.value = [...added.value, image]
    else error.value = t('task.errors.image', { name: file.name })
  }
  preparing.value = false
}
const tileClass = 'relative grid h-26 place-items-center overflow-hidden rounded-md'
</script>

<template>
  <fieldset class="flex min-w-0 flex-col gap-1.5" :disabled="disabled">
    <legend class="mb-1.5 type-label text-secondary">{{ $t('task.images') }}</legend>
    <ul class="grid grid-cols-3 gap-2">
      <li
        v-for="(image, i) in [
          ...kept.map((k) => ({
            key: `k${k.id}`,
            url: k.url,
            remove: () => (kept = kept.filter((x) => x !== k)),
          })),
          ...added.map((f) => ({
            key: preview(f),
            url: preview(f),
            remove: () => (added = added.filter((x) => x !== f)),
          })),
        ]"
        :key="image.key"
        :class="[tileClass, 'bg-mist text-icon-brand']"
      >
        <FigmaIcon v-if="broken.has(image.url)" :icon="IconImage" />
        <img
          v-else
          :src="image.url"
          :alt="$t('task.image', { n: formatNumber(i + 1) })"
          class="absolute inset-0 size-full object-cover"
          @error="broken.add(image.url)"
        />
        <button
          type="button"
          class="focus-ring absolute end-0 top-0 grid size-10 cursor-pointer place-items-center"
          :aria-label="$t('task.removeImage', { n: formatNumber(i + 1) })"
          @click="image.remove()"
        >
          <span
            class="grid size-6 place-items-center rounded-full bg-surface text-primary shadow-card"
          >
            <FigmaIcon :icon="IconClose" class="size-3.5" />
          </span>
        </button>
      </li>
      <li v-if="kept.length + added.length < TASK_IMAGES_MAX">
        <label
          :for="id"
          :class="[
            tileClass,
            'cursor-pointer border border-dashed border-control bg-surface text-icon-brand transition-colors hover:bg-mist-2 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-(--focus-ring)',
          ]"
        >
          <span
            v-if="preparing"
            class="size-5 animate-spin rounded-full border-2 border-current border-e-transparent"
            aria-hidden="true"
          />
          <FigmaIcon v-else :icon="IconPlus" />
          <span class="sr-only">{{ $t('task.addImage') }}</span>
          <input
            :id="id"
            ref="input"
            type="file"
            multiple
            class="sr-only"
            :accept="TASK_IMAGE_TYPES.join(',')"
            :aria-describedby="`${id}-hint`"
            :disabled="preparing"
            @change="choose"
          />
        </label>
      </li>
    </ul>
    <p :id="`${id}-hint`" class="type-meta text-muted">
      {{ $t('task.imagesHint', { n: formatNumber(TASK_IMAGES_MAX) }) }}
    </p>
    <p v-if="error" class="type-meta text-error" role="alert">{{ error }}</p>
  </fieldset>
</template>
