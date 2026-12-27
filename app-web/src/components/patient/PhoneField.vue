<script setup lang="ts">
/** The number a student calls after accepting a booking. */
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'

defineProps<{ error?: string; hint?: string }>()
const phone = defineModel<string>({ required: true })
</script>

<template>
  <FormField
    v-slot="{ id, describedBy, invalid }"
    :label="$t('register.phone')"
    :hint="hint"
    :error="error"
  >
    <TextInput
      :id="id"
      v-model="phone"
      type="tel"
      autocomplete="tel"
      maxlength="30"
      placeholder="09XX XXX XXX"
      ltr
      :invalid="invalid"
      :aria-describedby="describedBy"
    />
  </FormField>
</template>
