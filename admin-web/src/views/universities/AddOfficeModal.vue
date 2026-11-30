<script setup lang="ts">
/**
 * Add a distribution office (Figma frame 16, PRD 02-OFF): name, university (one office belongs to one
 * university; the current one is preselected, none on the offices page), deal type as radio cards with
 * the explanation of each.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import {
  catalogKeys,
  createOffice,
  listUniversities,
  type DealType,
  type University,
} from '@/api/catalog'
import { errorMessage, fieldErrors } from '@/lib/errorMessage'
import { useToastStore } from '@/stores/toast'
import AppModal from '@/components/ui/AppModal.vue'
import AppButton from '@/components/ui/AppButton.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import RadioCards from '@/components/ui/RadioCards.vue'
import NoteBox from '@/components/ui/NoteBox.vue'

const props = defineProps<{ university?: University | null }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const queryClient = useQueryClient()
const toast = useToastStore()

const name = ref('')
const universityId = ref<string | undefined>(
  props.university ? String(props.university.id) : undefined,
)
const deal = ref<string | undefined>(undefined)
const formError = ref<string | null>(null)
const errors = ref<Record<string, string>>({})

const universities = useQuery({
  queryKey: catalogKeys.allUniversities,
  queryFn: () => listUniversities(1, 100),
  enabled: open,
})
const universityOptions = computed(() =>
  (universities.data.value?.data ?? (props.university ? [props.university] : [])).map((u) => ({
    value: String(u.id),
    label: u.name,
  })),
)
const dealOptions = computed(() => [
  {
    value: 'consignment',
    title: t('offices.deal.consignment'),
    description: t('offices.form.consignmentHint'),
  },
  {
    value: 'prepaid',
    title: t('offices.deal.prepaid'),
    description: t('offices.form.prepaidHint'),
  },
])

watch(open, (v) => {
  if (!v) return
  name.value = ''
  universityId.value = props.university ? String(props.university.id) : undefined
  deal.value = undefined
  formError.value = null
  errors.value = {}
})

const mutation = useMutation({
  mutationFn: () =>
    createOffice(Number(universityId.value), {
      name: name.value.trim(),
      deal_type: deal.value as DealType,
    }),
  onSuccess: async (office) => {
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: catalogKeys.offices(office.university_id) }),
      queryClient.invalidateQueries({ queryKey: ['universities'] }),
      queryClient.invalidateQueries({ queryKey: ['offices'] }),
    ])
    toast.success(t('offices.form.created'))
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
  if (!name.value.trim() || !deal.value || !universityId.value) {
    formError.value = t('offices.form.required')
    return
  }
  mutation.mutate()
}
</script>

<template>
  <AppModal
    v-model:open="open"
    :title="t('offices.form.title')"
    :persistent="mutation.isPending.value"
  >
    <form id="office-form" class="flex flex-col gap-4" novalidate @submit.prevent="submit">
      <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="t('offices.form.name')"
        :error="errors.name"
      >
        <TextInput
          :id="id"
          v-model="name"
          :placeholder="t('offices.form.namePlaceholder')"
          :invalid="invalid"
          :aria-describedby="describedBy"
          maxlength="255"
        />
      </FormField>
      <FormField v-slot="{ id }" :label="t('offices.form.university')">
        <SelectInput :id="id" v-model="universityId" :options="universityOptions" />
      </FormField>
      <div class="flex flex-col gap-1.5">
        <span class="type-label text-secondary">{{ t('offices.form.dealType') }}</span>
        <RadioCards
          v-model="deal"
          :options="dealOptions"
          :label="t('offices.form.dealType')"
          :invalid="!!errors.deal_type"
        />
      </div>
      <NoteBox v-if="formError" tone="err" live>{{ formError }}</NoteBox>
    </form>
    <template #footer>
      <AppButton variant="secondary" :disabled="mutation.isPending.value" @click="open = false">
        {{ t('common.cancel') }}
      </AppButton>
      <AppButton type="submit" form="office-form" :loading="mutation.isPending.value">
        {{ t('offices.form.submit') }}
      </AppButton>
    </template>
  </AppModal>
</template>
