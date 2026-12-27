<script setup lang="ts">
/** «كيف عرفت عن سين؟» on both sign-up pages. Optional: it never stops a registration. */
import { computed } from 'vue'
import { HEARD_FROM, type HeardFrom } from '@/lib/heardFrom'
import { t } from '@/i18n'
import FormField from '@/components/ui/FormField.vue'
import SelectInput from '@/components/ui/SelectInput.vue'

const model = defineModel<HeardFrom | undefined>()
const options = computed(() =>
  HEARD_FROM.map((value) => ({ value, label: t(`register.heardFrom.${value}`) })),
)
</script>

<template>
  <FormField v-slot="{ id, describedBy }" :label="$t('register.heard')" optional>
    <SelectInput
      :id="id"
      v-model="model as string | undefined"
      :options="options"
      :aria-describedby="describedBy"
    />
  </FormField>
</template>
