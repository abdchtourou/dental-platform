<script setup lang="ts">
/** A failed load. No connection: the picture of frame 48. Anything else: the reason, with a retry. */
import { computed } from 'vue'
import NoteBox from './NoteBox.vue'
import AppButton from './AppButton.vue'
import StateArt from './StateArt.vue'
import { isApiError } from '@/api/errors'
import { errorMessage } from '@/lib/errorMessage'
import ArtOffline from '@/assets/figma/art-offline.svg?component'

const props = defineProps<{ error: unknown; retrying?: boolean }>()
defineEmits<{ retry: [] }>()

const offline = computed(() => isApiError(props.error) && props.error.isNetwork)
const message = computed(() => errorMessage(props.error))
</script>

<template>
  <div v-if="offline" role="alert">
    <StateArt
      :art="ArtOffline"
      :title="$t('states.offline.title')"
      :body="$t('states.offline.body')"
    >
      <AppButton size="sm" :loading="retrying" @click="$emit('retry')">
        {{ $t('common.retry') }}
      </AppButton>
    </StateArt>
  </div>
  <NoteBox v-else tone="err" :title="$t('states.errorTitle')" live>
    {{ message }}
    <template #action>
      <AppButton variant="secondary" size="sm" :loading="retrying" @click="$emit('retry')">
        {{ $t('common.retry') }}
      </AppButton>
    </template>
  </NoteBox>
</template>
