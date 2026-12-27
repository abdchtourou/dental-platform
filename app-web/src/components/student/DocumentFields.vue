<script setup lang="ts">
/** Kind of document + the file. Used at sign-up and when a document must be sent (again) from home. */
import { computed } from 'vue'
import { DOCUMENT_MIME_TYPES, type DocumentType } from '@/api/student'
import { t } from '@/i18n'
import FormField from '@/components/ui/FormField.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import FileUpload from '@/components/ui/FileUpload.vue'

defineProps<{ error?: string | null }>()
const type = defineModel<DocumentType>('type', { required: true })
const file = defineModel<File | null>('file', { required: true })

const options = computed(() =>
  (['university_card', 'registration_slip'] as const).map((value) => ({
    value,
    label: t(`document.types.${value}`),
  })),
)
</script>

<template>
  <FormField v-slot="{ id }" :label="$t('document.type')">
    <SelectInput
      :id="id"
      :model-value="type"
      :options="options"
      @update:model-value="type = $event as DocumentType"
    />
  </FormField>
  <FileUpload
    v-model="file"
    :label="$t('document.upload')"
    :hint="$t('document.hint')"
    :chosen-label="$t(`document.chosen.${type}`)"
    :accept="DOCUMENT_MIME_TYPES.join(',')"
    :error="error"
  />
</template>
