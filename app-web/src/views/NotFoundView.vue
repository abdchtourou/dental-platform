<script setup lang="ts">
import AuthLayout from '@/components/layout/AuthLayout.vue'
import AppButton from '@/components/ui/AppButton.vue'
</script>

<template>
  <AuthLayout :title="$t('pages.notFound.title')" :subtitle="$t('pages.notFound.body')">
    <AppButton block :to="{ name: 'welcome' }">{{ $t('pages.notFound.action') }}</AppButton>
  </AuthLayout>
</template>
