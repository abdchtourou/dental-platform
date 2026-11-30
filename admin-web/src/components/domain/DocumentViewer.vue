<script setup lang="ts">
/**
 * Verification document (Figma frame 41: the dashed mist box above the student data).
 *
 * The `url` is a signed link valid 5 minutes that needs no token. It is used only as the `src` of a plain
 * <img> and as the `href` of a download link the browser opens in a new tab. It is never fetched through
 * the API client, never logged, stored or put in the app URL, and no Referer carries it
 * (`referrerpolicy="no-referrer"`, `rel="noopener noreferrer"`). The server answers images inline and
 * forces PDFs (and anything else) to download. The API says which it is (`document.kind`, backend
 * fix #12): an image is shown inline, a PDF or other file gets the download link straight away, and an
 * image that fails to load (expired or broken link) gets the download link and a refresh. When the link has expired or failed, «طلب رابط جديد» asks the parent to request the
 * detail again (one new audit entry, by the reviewer's choice).
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Download, RefreshCw, ZoomIn } from 'lucide-vue-next'
import AppButton from '@/components/ui/AppButton.vue'
import AppModal from '@/components/ui/AppModal.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import { formatClock } from '@/composables/useCountdown'
import { secondsUntil } from '@/lib/verification'

const props = defineProps<{
  url: string
  expiresAt: string
  name: string
  kind: 'image' | 'pdf' | 'other'
  refreshing?: boolean
}>()
const emit = defineEmits<{ refresh: [] }>()
const { t } = useI18n()

type LoadState = 'loading' | 'loaded' | 'failed'
const state = ref<LoadState>(props.kind === 'image' ? 'loading' : 'failed')
const zoomOpen = ref(false)

const now = ref(Date.now())
const timer = setInterval(() => (now.value = Date.now()), 1000)
onBeforeUnmount(() => clearInterval(timer))

const remaining = computed(() => secondsUntil(props.expiresAt, now.value))
const expired = computed(() => remaining.value <= 0)

watch(
  () => [props.url, props.kind],
  () => {
    state.value = props.kind === 'image' ? 'loading' : 'failed'
  },
)
watch(expired, (isExpired) => {
  if (isExpired) zoomOpen.value = false
})
</script>

<template>
  <div class="flex flex-col gap-2.5">
    <div
      class="relative grid min-h-[380px] place-items-center overflow-hidden rounded-xl border border-dashed border-input bg-mist-2 p-3"
    >
      <!-- The image stays visible after expiry (already loaded); zoom and download need a fresh link. -->
      <button
        v-if="state !== 'failed'"
        type="button"
        class="focus-ring group relative block max-h-[420px] rounded-md disabled:cursor-default"
        :aria-label="t('verifications.document.zoom')"
        :disabled="state !== 'loaded' || expired"
        @click="zoomOpen = true"
      >
        <img
          :src="url"
          :alt="t('verifications.document.label', { name })"
          referrerpolicy="no-referrer"
          decoding="async"
          class="max-h-[400px] max-w-full rounded-md object-contain"
          :class="{ 'opacity-0': state === 'loading' }"
          @load="state = 'loaded'"
          @error="state = 'failed'"
        />
        <span
          v-if="state === 'loaded' && !expired"
          class="absolute end-2 bottom-2 grid size-8 place-items-center rounded-xs bg-surface text-brand-text shadow-card"
          aria-hidden="true"
        >
          <ZoomIn :size="18" :stroke-width="1.8" />
        </span>
      </button>
      <p
        v-if="state === 'loading'"
        class="absolute inset-0 grid place-items-center type-supporting text-muted"
        role="status"
      >
        {{ t('verifications.document.loading') }}
      </p>
      <div v-if="state === 'failed'" class="flex flex-col items-center gap-3 p-4 text-center">
        <p class="type-supporting text-secondary" data-testid="document-not-image">
          {{
            kind === 'image'
              ? t('verifications.document.failed')
              : t(`verifications.document.notImage.${kind}`)
          }}
        </p>
        <div class="flex flex-wrap justify-center gap-2">
          <a
            v-if="!expired"
            :href="url"
            target="_blank"
            rel="noopener noreferrer"
            referrerpolicy="no-referrer"
            class="focus-ring inline-flex h-9 items-center gap-1.5 rounded-sm border border-input bg-surface px-3.5 type-button-sm text-primary hover:bg-mist-2"
          >
            <Download :size="16" :stroke-width="1.8" aria-hidden="true" />
            {{ t('verifications.document.download') }}
          </a>
          <AppButton
            v-if="kind === 'image' || expired"
            variant="soft"
            size="sm"
            :loading="refreshing"
            @click="emit('refresh')"
          >
            <template #icon
              ><RefreshCw :size="16" :stroke-width="1.8" aria-hidden="true"
            /></template>
            {{ t('verifications.document.refresh') }}
          </AppButton>
        </div>
        <p v-if="kind === 'image'" class="type-meta text-muted">
          {{ t('verifications.document.downloadHint') }}
        </p>
      </div>
    </div>

    <NoteBox v-if="expired && (state !== 'failed' || kind !== 'image')" tone="warn" live>
      {{ t('verifications.document.expired') }}
      <template #action>
        <AppButton variant="secondary" size="sm" :loading="refreshing" @click="emit('refresh')">
          {{ t('verifications.document.refresh') }}
        </AppButton>
      </template>
    </NoteBox>
    <i18n-t
      v-else-if="!expired"
      keypath="verifications.document.expiresIn"
      tag="p"
      class="type-meta text-muted"
    >
      <template #time
        ><bdi dir="ltr">{{ formatClock(remaining) }}</bdi></template
      >
    </i18n-t>

    <AppModal
      v-model:open="zoomOpen"
      :title="t('verifications.document.zoomTitle', { name })"
      :width="1100"
    >
      <img
        :src="url"
        :alt="t('verifications.document.label', { name })"
        referrerpolicy="no-referrer"
        class="mx-auto max-h-[75dvh] max-w-full object-contain"
      />
    </AppModal>
  </div>
</template>
