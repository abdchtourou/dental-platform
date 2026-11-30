<script setup lang="ts">
/**
 * New card tier (Figma frame 15, PRD 08-UNI): name, number of courses (1 → the university's courses),
 * price, office commission (< price), validity in days (default from the university settings).
 */
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQueryClient } from '@tanstack/vue-query'
import { catalogKeys, createTier, type University } from '@/api/catalog'
import { parseWholeNumber } from '@/lib/digits'
import { formatNumber } from '@/lib/format'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { useToastStore } from '@/stores/toast'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const props = defineProps<{ university: University }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const name = ref('')
const courseCount = ref('')
const price = ref('')
const commission = ref('')
const validity = ref('')
const formError = ref<string | null>(null)
const errors = ref<Record<string, string>>({})

watch(open, (v) => {
  if (!v) return
  name.value = ''
  courseCount.value = ''
  price.value = ''
  commission.value = ''
  validity.value = formatNumber(props.university.default_validity_days)
  formError.value = null
  errors.value = {}
})

/** Reformat money fields with Arabic-Indic digits and separators when leaving them. */
function reformat(which: 'price' | 'commission') {
  const field = which === 'price' ? price : commission
  const n = parseWholeNumber(field.value)
  if (n !== null) field.value = formatNumber(n)
}

const mutation = useMutation({
  mutationFn: () =>
    createTier(props.university.id, {
      name: name.value.trim(),
      course_count: parseWholeNumber(courseCount.value)!,
      price: parseWholeNumber(price.value)!,
      office_commission: parseWholeNumber(commission.value)!,
      validity_days: parseWholeNumber(validity.value)!,
    }),
  onSuccess: async () => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: catalogKeys.tiers(props.university.id) }),
      queryClient.invalidateQueries({ queryKey: ['universities'] }),
    ])
    toast.success(t('tiers.form.created'))
    open.value = false
  },
  onError: (e) => {
    errors.value = fieldErrors(e)
    formError.value = Object.keys(errors.value).length ? null : errorMessage(e)
  },
})

function submit() {
  formError.value = null
  errors.value = {}
  const count = parseWholeNumber(courseCount.value)
  const p = parseWholeNumber(price.value)
  const c = parseWholeNumber(commission.value)
  const v = parseWholeNumber(validity.value)
  const available = props.university.counts.courses
  if (
    !name.value.trim() ||
    count === null ||
    p === null ||
    c === null ||
    v === null ||
    p < 1 ||
    v < 1
  ) {
    formError.value = t('tiers.form.required')
  } else if (count < 1 || count > available) {
    formError.value = t('tiers.form.courseCountMax', { n: formatNumber(available) })
  } else if (c >= p) {
    formError.value = t('tiers.form.commissionLess')
  } else {
    mutation.mutate()
  }
}
</script>

<template>
  <AppModal
    v-model:open="open"
    :title="t('tiers.form.title', { university: university.name })"
    :persistent="mutation.isPending.value"
  >
    <form id="tier-form" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('tiers.form.name')"
        :error="errors.name"
      >
        <TextInput
          :id="id"
          v-model="name"
          :placeholder="t('tiers.form.namePlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="255"
        />
      </FormField>
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('tiers.form.courseCount')"
        :hint="t('tiers.form.courseCountHint', { n: formatNumber(university.counts.courses) })"
        :error="errors.course_count"
      >
        <TextInput
          :id="id"
          v-model="courseCount"
          inputmode="numeric"
          :invalid="invalid"
          :aria-describedby="describedBy"
        />
      </FormField>
      <div class="grid gap-3 sm:grid-cols-3">
        <FormField
          v-slot="{ id, describedBy, invalid }"
          :label="t('tiers.form.price')"
          :error="errors.price"
        >
          <TextInput
            :id="id"
            v-model="price"
            inputmode="numeric"
            :invalid="invalid"
            :aria-describedby="describedBy"
            @blur="reformat('price')"
          />
        </FormField>
        <FormField
          v-slot="{ id, describedBy, invalid }"
          :label="t('tiers.form.commission')"
          :error="errors.office_commission"
        >
          <TextInput
            :id="id"
            v-model="commission"
            inputmode="numeric"
            :invalid="invalid"
            :aria-describedby="describedBy"
            @blur="reformat('commission')"
          />
        </FormField>
        <FormField
          v-slot="{ id, describedBy, invalid }"
          :label="t('tiers.form.validity')"
          :error="errors.validity_days"
        >
          <TextInput
            :id="id"
            v-model="validity"
            inputmode="numeric"
            :invalid="invalid"
            :aria-describedby="describedBy"
          />
        </FormField>
      </div>
      <p class="type-meta text-muted">{{ t('tiers.form.note') }}</p>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </form>
    <template #footer>
      <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="open = false">
        {{ t('common.cancel') }}
      </AppButton>
      <AppButton type="submit" form="tier-form" :loading="mutation.isPending.value">
        {{ t('tiers.form.submit') }}
      </AppButton>
    </template>
  </AppModal>
</template>
