<script setup lang="ts">
/** Error state for a failed load: an error note with the Arabic message and a retry button. */
import { computed } from 'vue'
import NoteBox from './NoteBox.vue'
import AppButton from './AppButton.vue'
import { errorMessage } from '@/lib/errorMessage'

const props = defineProps<{ error: unknown; retrying?: boolean }>()
defineEmits<{ retry: [] }>()

const message = computed(() => errorMessage(props.error))
</script>

<template>
  <NoteBox tone="err" :title="$t('states.errorTitle')" live>
    {{ message }}
    <template #action>
      <AppButton variant="secondary" size="sm" :loading="retrying" @click="$emit('retry')">
        {{ $t('common.retry') }}
      </AppButton>
    </template>
  </NoteBox>
</template>
