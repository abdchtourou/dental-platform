<script setup lang="ts">
/** Name, age, gender and city: the same fields at sign-up and in the medical file (frame 03). */
import { computed } from 'vue'
import { t } from '@/i18n'
import { cityOptions, type Basics } from '@/lib/patientProfile'
import FormField from '@/components/ui/FormField.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import TextInput from '@/components/ui/TextInput.vue'

defineProps<{ errors: Record<string, string> }>()
const form = defineModel<Basics>({ required: true })

const genders = ['male', 'female'].map((value) => ({ value, label: t(`booking.genders.${value}`) }))
const cities = computed(() => cityOptions(form.value.city))
</script>

<template>
  <FormField
    v-slot="{ id, describedBy, invalid }"
    :label="$t('booking.name')"
    :error="errors.full_name"
  >
    <TextInput
      :id="id"
      v-model="form.full_name"
      autocomplete="name"
      maxlength="255"
      :placeholder="$t('patientFile.namePlaceholder')"
      :invalid="invalid"
      :aria-describedby="describedBy"
    />
  </FormField>
  <div class="grid grid-cols-2 items-start gap-3">
    <FormField
      v-slot="{ id, describedBy, invalid }"
      :label="$t('patientFile.age')"
      :error="errors.age"
    >
      <TextInput
        :id="id"
        v-model="form.age"
        inputmode="numeric"
        autocomplete="off"
        maxlength="3"
        :placeholder="$t('patientFile.age')"
        :invalid="invalid"
        :aria-describedby="describedBy"
      />
    </FormField>
    <FormField
      v-slot="{ id, describedBy, invalid }"
      :label="$t('patientFile.gender')"
      :error="errors.gender"
    >
      <SelectInput
        :id="id"
        v-model="form.gender"
        :options="genders"
        :invalid="invalid"
        :aria-describedby="describedBy"
      />
    </FormField>
  </div>
  <FormField v-slot="{ id, describedBy, invalid }" :label="$t('booking.city')" :error="errors.city">
    <SelectInput
      :id="id"
      v-model="form.city"
      :options="cities"
      :placeholder="$t('patientFile.cityPlaceholder')"
      :invalid="invalid"
      :aria-describedby="describedBy"
    />
  </FormField>
</template>
