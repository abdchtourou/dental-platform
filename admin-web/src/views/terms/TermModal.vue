<script setup lang="ts">
/**
 * Add or edit a term. A new end date moves the end of the free courses already chosen, so the form says
 * how many. The dates of an ended term are fixed. The server checks overlaps; its answer shows under
 * the field it names, anything else in the note.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { createTerm, termKeys, termPatch, updateTerm, type Term } from '@/api/terms'
import { formatNumber } from '@/lib/format'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { useToastStore } from '@/stores/toast'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const props = defineProps<{ term: Term | null }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const name = ref('')
const starts = ref('')
const ends = ref('')
const errors = ref<Record<string, string>>({})
const formError = ref<string | null>(null)

watch(open, (v) => {
  if (!v) return
  errors.value = {}
  formError.value = null
  name.value = props.term?.name_ar ?? ''
  starts.value = props.term?.starts_on ?? ''
  ends.value = props.term?.ends_on ?? ''
})

const ended = computed(() => props.term?.state === 'ended')
const input = computed(() => ({
  name_ar: name.value.trim(),
  starts_on: starts.value,
  ends_on: ends.value,
}))
const patch = computed(() => (props.term ? termPatch(props.term, input.value) : {}))

const mutation = useMutation({
  mutationFn: () => (props.term ? updateTerm(props.term.id, patch.value) : createTerm(input.value)),
  onSuccess: async () => {
    toast.success(props.term ? t('terms.form.saved') : t('terms.form.created'))
    open.value = false
    // A student's profile shows when their free course ends.
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: termKeys.all }),
      queryClient.invalidateQueries({ queryKey: ['students'] }),
    ])
  },
  onError: (e) => {
    const fields = fieldErrors(e)
    if (Object.keys(fields).length) errors.value = fields
    else formError.value = errorMessage(e)
  },
})

function submit() {
  if (mutation.isPending.value) return
  formError.value = null
  const out: Record<string, string> = {}
  if (!input.value.name_ar) out.name_ar = t('terms.form.nameRequired')
  if (!starts.value) out.starts_on = t('terms.form.dateRequired')
  if (!ends.value) out.ends_on = t('terms.form.dateRequired')
  else if (starts.value && ends.value <= starts.value) out.ends_on = t('terms.form.endFirst')
  errors.value = out
  if (Object.keys(out).length) return
  if (props.term && !Object.keys(patch.value).length) {
    formError.value = t('terms.form.noChanges')
    return
  }
  mutation.mutate()
}
</script>

<template>
  <AppModal
    v-model:open="open"
    :title="term ? t('terms.form.editTitle', { name: term.name_ar }) : t('terms.form.createTitle')"
    :persistent="mutation.isPending.value"
  >
    <form id="term-form" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('terms.form.name')"
        :error="errors.name_ar"
      >
        <TextInput
          :id="id"
          v-model="name"
          :placeholder="t('terms.form.namePlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="100"
        />
      </FormField>
      <div class="grid gap-4 sm:grid-cols-2">
        <FormField
          v-slot="{ id, describedBy, invalid }"
          :label="t('terms.form.starts')"
          :error="errors.starts_on"
        >
          <TextInput
            :id="id"
            v-model="starts"
            type="date"
            :disabled="ended"
            :invalid="invalid"
            :aria-describedby="describedBy"
          />
        </FormField>
        <FormField
          v-slot="{ id, describedBy, invalid }"
          :label="t('terms.form.ends')"
          :error="errors.ends_on"
        >
          <TextInput
            :id="id"
            v-model="ends"
            type="date"
            :disabled="ended"
            :invalid="invalid"
            :aria-describedby="describedBy"
          />
        </FormField>
      </div>
      <NoteBox v-if="ended" tone="info">{{ t('terms.form.ended') }}</NoteBox>
      <NoteBox v-else-if="term && term.free_courses_count > 0 && patch.ends_on" tone="warn" live>
        {{ t('terms.form.moves', { n: formatNumber(term.free_courses_count) }) }}
      </NoteBox>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </form>
    <template #footer>
      <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="open = false">
        {{ t('common.cancel') }}
      </AppButton>
      <AppButton type="submit" form="term-form" :loading="mutation.isPending.value">
        {{ term ? t('terms.form.save') : t('terms.form.create') }}
      </AppButton>
    </template>
  </AppModal>
</template>
