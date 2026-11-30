<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { ConfigProvider } from 'reka-ui'
import AppShell from '@/components/layout/AppShell.vue'
import ToastHost from '@/components/ui/ToastHost.vue'

const route = useRoute()
const bare = computed(() => route.meta.bare === true)
</script>

<template>
  <ConfigProvider dir="rtl" locale="ar">
    <RouterView v-if="bare" />
    <AppShell v-else>
      <RouterView />
    </AppShell>
    <ToastHost />
  </ConfigProvider>
</template>
