<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { ConfigProvider } from 'reka-ui'
import AppShell from '@/components/layout/AppShell.vue'
import ToastHost from '@/components/ui/ToastHost.vue'

const route = useRoute()
// Until the first navigation resolves there is no matched page: show nothing, not an empty shell.
const ready = computed(() => route.matched.length > 0)
const bare = computed(() => route.meta.bare === true)
</script>

<template>
  <ConfigProvider dir="rtl" locale="ar">
    <template v-if="ready">
      <RouterView v-if="bare" />
      <AppShell v-else>
        <RouterView />
      </AppShell>
    </template>
    <ToastHost />
  </ConfigProvider>
</template>
