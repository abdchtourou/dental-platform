<script setup lang="ts">
/**
 * Add a university (Figma frames 11–12, PRD 02-UNI): name and city required, prefix ^[A-Z]{2,4}$ and
 * unique. The prefix error is shown as an error note, as in frame 12. After saving: the university
 * page on the courses tab.
 */
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { createUniversity } from '@/api/catalog'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { useToastStore } from '@/stores/toast'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const router = useRouter()
const queryClient = useQueryClient()
const toast = useToastStore()

const name = ref('')
const prefix = ref('')
const city = ref('')
const formError = ref<string | null>(null)
const errors = ref<Record<string, string>>({})

watch(open, (v) => {
  if (v) {
    name.value = ''
    prefix.value = ''
    city.value = ''
    formError.value = null
    errors.value = {}
  }
})

// Latin capitals only, as the backend expects.
watch(prefix, (v) => {
  const clean = v.toUpperCase().replace(/[^A-Z]/g, '')
  if (clean !== v) prefix.value = clean
})

const mutation = useMutation({
  mutationFn: createUniversity,
  onSuccess: async (university) => {
    await queryClient.invalidateQueries({ queryKey: ['universities'] })
    toast.success(t('universities.form.created'))
    open.value = false
    await router.push({ name: 'university', params: { id: university.id, tab: 'courses' } })
  },
  onError: (e) => {
    errors.value = fieldErrors(e)
    formError.value = Object.keys(errors.value).length ? null : errorMessage(e)
  },
})

const prefixInvalid = computed(() => !/^[A-Z]{2,4}$/.test(prefix.value))

function submit() {
  errors.value = {}
  formError.value = null
  if (!name.value.trim() || !city.value.trim()) {
    formError.value = t('universities.form.required')
    return
  }
  if (prefixInvalid.value) {
    formError.value = t('universities.form.prefixInvalid')
    return
  }
  mutation.mutate({ name: name.value.trim(), city: city.value.trim(), prefix: prefix.value })
}
</script>

<template>
  <AppModal
    v-model:open="open"
    :title="t('universities.form.title')"
    :persistent="mutation.isPending.value"
  >
    <form id="add-university" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('universities.form.name')"
        :error="errors.name"
      >
        <TextInput
          :id="id"
          v-model="name"
          :placeholder="t('universities.form.namePlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="255"
        />
      </FormField>
      <div class="grid gap-3 sm:grid-cols-2">
        <FormField
          v-slot="{ id, describedBy, invalid }"
          :label="t('universities.form.city')"
          :error="errors.city"
        >
          <TextInput
            :id="id"
            v-model="city"
            :placeholder="t('universities.form.cityPlaceholder')"
            :invalid="invalid"
            :aria-describedby="describedBy"
          />
        </FormField>
        <FormField
          v-slot="{ id, describedBy, invalid }"
          :label="t('universities.form.prefix')"
          :error="errors.prefix"
        >
          <TextInput
            :id="id"
            v-model="prefix"
            mono
            :placeholder="t('universities.form.prefixPlaceholder')"
            :invalid="invalid"
            :aria-describedby="describedBy"
            autocapitalize="characters"
            autocomplete="off"
            spellcheck="false"
            maxlength="4"
          />
        </FormField>
      </div>
      <p class="type-meta text-muted">{{ t('universities.form.prefixHint') }}</p>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </form>
    <template #footer>
      <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="open = false">
        {{ t('common.cancel') }}
      </AppButton>
      <AppButton type="submit" form="add-university" :loading="mutation.isPending.value">
        {{ t('universities.form.submit') }}
      </AppButton>
    </template>
  </AppModal>
</template>
