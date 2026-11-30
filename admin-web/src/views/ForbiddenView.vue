<script setup lang="ts">
import PageHeader from '@/components/ui/PageHeader.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import AppButton from '@/components/ui/AppButton.vue'
</script>

<template>
  <PageHeader :title="$t('pages.forbidden.title')" />
  <EmptyState :message="$t('pages.forbidden.body')">
    <template #action>
      <AppButton variant="secondary" :to="{ name: 'home' }">{{
        $t('pages.forbidden.action')
      }}</AppButton>
    </template>
  </EmptyState>
</template>
